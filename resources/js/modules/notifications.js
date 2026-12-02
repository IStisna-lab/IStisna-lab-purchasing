import * as Turbo from '@hotwired/turbo';

const POLL_INTERVAL_MS = 10000;

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, (s) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[s]));
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function typeMeta(type) {
    switch (type) {
        case 'order_rejected':
            return { icon: 'cancel', cls: 'bg-red-100 text-red-600' };
        case 'order_done':
        case 'arrival_checked':
        case 'handover_confirmed':
            return { icon: 'task_alt', cls: 'bg-emerald-100 text-emerald-600' };
        case 'harga_deal':
            return { icon: 'payments', cls: 'bg-emerald-100 text-emerald-700' };
        case 'gudang_adjusted':
        case 'gudang_edited':
            return { icon: 'edit_note', cls: 'bg-amber-100 text-amber-700' };
        case 'waiting_finance':
            return { icon: 'account_balance', cls: 'bg-purple-100 text-purple-600' };
        case 'waiting_purchasing':
        case 'waiting_purchasing_final':
        case 'purchasing_approved':
            return { icon: 'shopping_cart', cls: 'bg-blue-100 text-blue-600' };
        default:
            return { icon: 'notifications', cls: 'bg-indigo-100 text-indigo-600' };
    }
}

export function initNotifications() {
    if (window.__notifModuleInitialized) return;
    window.__notifModuleInitialized = true;

    let initialized = false;
    let lastSeenId = 0;
    let currentItems = [];
    let currentUnreadCount = 0;
    let isFetching = false;

    const getEls = () => ({
        wrapper: document.getElementById('notif-wrapper'),
        bellBtn: document.getElementById('notif-bell-btn'),
        badge: document.getElementById('notif-badge'),
        dropdown: document.getElementById('notif-dropdown'),
        headerCount: document.getElementById('notif-header-count'),
        readAllBtn: document.getElementById('notif-read-all-btn'),
        list: document.getElementById('notif-list'),
        toastContainer: document.getElementById('notif-toast-container'),
    });

    function updateBadges(unreadCount) {
        currentUnreadCount = unreadCount;
        const { badge, headerCount, readAllBtn } = getEls();

        if (badge) {
            if (unreadCount > 0) {
                badge.textContent = unreadCount > 9 ? '9+' : String(unreadCount);
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }
        }

        if (headerCount) {
            if (unreadCount > 0) {
                headerCount.textContent = `${unreadCount} baru`;
                headerCount.classList.remove('hidden');
            } else {
                headerCount.classList.add('hidden');
            }
        }

        if (readAllBtn) {
            readAllBtn.classList.toggle('hidden', unreadCount <= 0);
        }
    }

    function renderList(items) {
        const { list } = getEls();
        if (!list) return;

        if (!items || items.length === 0) {
            list.innerHTML = `
                <div class="px-4 py-10 text-center">
                    <span class="material-symbols-outlined text-3xl text-slate-300 block mb-1">notifications_off</span>
                    <p class="text-xs text-slate-400">Belum ada notifikasi.</p>
                </div>
            `;
            return;
        }

        list.innerHTML = items.map((item) => {
            const meta = typeMeta(item.type);
            const unreadCls = item.is_read ? 'bg-white hover:bg-slate-50' : 'bg-blue-50/60 hover:bg-blue-50';
            const dot = item.is_read
                ? ''
                : '<span class="w-2 h-2 rounded-full bg-blue-600 flex-shrink-0 mt-1.5"></span>';

            return `
                <button type="button" data-notif-id="${item.id}" data-notif-url="${escapeHtml(item.url || '/order')}"
                    class="notif-item-btn w-full text-left px-4 py-3 flex items-start gap-3 transition-colors cursor-pointer ${unreadCls}">
                    <span class="w-8 h-8 rounded-lg ${meta.cls} flex items-center justify-center flex-shrink-0 mt-0.5">
                        <span class="material-symbols-outlined text-[18px]">${meta.icon}</span>
                    </span>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-xs font-bold text-slate-800 leading-snug">${escapeHtml(item.title)}</p>
                            ${dot}
                        </div>
                        <p class="text-[11px] text-slate-600 mt-0.5 line-clamp-2 leading-relaxed">${escapeHtml(item.message)}</p>
                        <p class="text-[10px] text-slate-400 mt-1">${escapeHtml(item.created_at_human || '')}</p>
                    </div>
                </button>
            `;
        }).join('');
    }

    function showToast(item) {
        const { toastContainer } = getEls();
        if (!toastContainer) return;

        const meta = typeMeta(item.type);
        const toast = document.createElement('div');
        toast.className = 'pointer-events-auto bg-white border border-slate-200 rounded-xl shadow-xl p-3.5 flex items-start gap-3 transition-all duration-200 translate-y-2 opacity-0 cursor-pointer hover:border-blue-300';
        toast.innerHTML = `
            <span class="w-8 h-8 rounded-lg ${meta.cls} flex items-center justify-center flex-shrink-0">
                <span class="material-symbols-outlined text-[18px]">${meta.icon}</span>
            </span>
            <div class="flex-1 min-w-0">
                <p class="text-xs font-bold text-slate-900 truncate">${escapeHtml(item.title)}</p>
                <p class="text-[11px] text-slate-600 mt-0.5 line-clamp-2">${escapeHtml(item.message)}</p>
            </div>
            <button type="button" class="notif-toast-close text-slate-400 hover:text-slate-600 p-0.5 cursor-pointer" aria-label="Tutup">
                <span class="material-symbols-outlined text-base">close</span>
            </button>
        `;

        toast.addEventListener('click', (e) => {
            if (e.target.closest('.notif-toast-close')) {
                e.stopPropagation();
                toast.remove();
                return;
            }
            toast.remove();
            openNotification(item.id, item.url || '/order');
        });

        toastContainer.appendChild(toast);
        requestAnimationFrame(() => {
            toast.classList.remove('translate-y-2', 'opacity-0');
        });

        setTimeout(() => {
            toast.classList.add('opacity-0', 'translate-y-2');
            setTimeout(() => toast.remove(), 200);
        }, 6000);
    }

    function closeDropdown() {
        const { dropdown, bellBtn } = getEls();
        if (dropdown) dropdown.classList.add('hidden');
        if (bellBtn) bellBtn.setAttribute('aria-expanded', 'false');
    }

    async function markAsRead(id) {
        try {
            const res = await fetch(`/notifications/${encodeURIComponent(id)}/read`, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            if (res.ok) {
                const json = await res.json().catch(() => null);
                currentItems = currentItems.map((it) => (String(it.id) === String(id) ? { ...it, is_read: true } : it));
                updateBadges(json?.unread_count ?? Math.max(0, currentUnreadCount - 1));
                renderList(currentItems);
            }
        } catch (e) {}
    }

    async function openNotification(id, url) {
        closeDropdown();
        await markAsRead(id);
        if (url) {
            Turbo.visit(url);
        }
    }

    async function markAllAsRead() {
        try {
            const res = await fetch('/notifications/read-all', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            if (res.ok) {
                currentItems = currentItems.map((it) => ({ ...it, is_read: true }));
                updateBadges(0);
                renderList(currentItems);
            }
        } catch (e) {}
    }

    async function fetchNotifications({ notifyNew = false } = {}) {
        const { bellBtn } = getEls();
        if (!bellBtn || isFetching) return;
        isFetching = true;

        try {
            const res = await fetch('/notifications', {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            if (!res.ok) return;

            const data = await res.json();
            const items = Array.isArray(data.items) ? data.items : [];
            const unreadCount = Number(data.unread_count) || 0;
            const latestId = Number(data.latest_id) || 0;

            if (initialized && notifyNew) {
                const newItems = items.filter((it) => !it.is_read && Number(it.id) > lastSeenId);
                newItems.slice(0, 3).reverse().forEach((it) => showToast(it));
            }

            if (latestId > lastSeenId) {
                lastSeenId = latestId;
            }
            initialized = true;
            currentItems = items;

            updateBadges(unreadCount);
            renderList(items);
        } catch (e) {
            // Abaikan error jaringan sementara saat polling
        } finally {
            isFetching = false;
        }
    }

    document.addEventListener('click', (event) => {
        const { wrapper, dropdown, bellBtn } = getEls();
        if (!wrapper) return;

        if (event.target.closest('#notif-bell-btn')) {
            if (!dropdown) return;
            const willOpen = dropdown.classList.contains('hidden');
            dropdown.classList.toggle('hidden', !willOpen);
            if (bellBtn) bellBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                fetchNotifications({ notifyNew: false });
            }
            return;
        }

        if (event.target.closest('#notif-read-all-btn')) {
            markAllAsRead();
            return;
        }

        const itemBtn = event.target.closest('.notif-item-btn');
        if (itemBtn) {
            const id = itemBtn.getAttribute('data-notif-id');
            const url = itemBtn.getAttribute('data-notif-url');
            if (id) openNotification(id, url);
            return;
        }

        if (!event.target.closest('#notif-wrapper')) {
            closeDropdown();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeDropdown();
        }
    });

    document.addEventListener('turbo:load', () => {
        closeDropdown();
        fetchNotifications({ notifyNew: true });
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            fetchNotifications({ notifyNew: true });
        }
    });

    window.addEventListener('focus', () => {
        fetchNotifications({ notifyNew: true });
    });

    setInterval(() => {
        if (document.visibilityState === 'visible') {
            fetchNotifications({ notifyNew: true });
        }
    }, POLL_INTERVAL_MS);

    fetchNotifications({ notifyNew: false });
}
