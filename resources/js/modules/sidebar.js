const NAV_RULES = [
    { href: '/dashboard', match: (path) => path.startsWith('/dashboard') },
    { href: '/order', match: (path) => path.startsWith('/order') },
    { href: '/cek-barang', match: (path) => path.startsWith('/cek-barang') },
    { href: '/serah-terima', match: (path) => path.startsWith('/serah-terima') },
    { href: '/project', match: (path) => path.startsWith('/project') },
    { href: '/supplier', match: (path) => path.startsWith('/supplier') },
    { href: '/user', match: (path) => path.startsWith('/user') },
    { href: '/custom-items', match: (path) => path.startsWith('/custom-items') },
];

/**
 * Sinkronkan menu aktif karena sidebar dipertahankan oleh Turbo
 * (data-turbo-permanent) sehingga class dari server tidak ikut berubah.
 */
export function syncSidebarActive() {
    const path = window.location.pathname;

    document.querySelectorAll('#app-sidebar a[href]').forEach((link) => {
        const rule = NAV_RULES.find((item) => item.href === link.getAttribute('href'));
        if (rule) {
            link.classList.toggle('active', rule.match(path));
        }
    });

    const onMasterPage = path.startsWith('/user') || path.startsWith('/custom-items') || path.startsWith('/supplier');
    const submenu = document.getElementById('submenu-master');
    const chevron = document.getElementById('master-chevron');
    if (submenu) submenu.classList.toggle('open', onMasterPage);
    if (chevron) chevron.classList.toggle('rotated', onMasterPage);
}

export function initSidebar() {
    // Clone Turbo tidak membawa posisi scroll, jadi simpan & pulihkan manual.
    const scrollArea = () => document.querySelector('#app-sidebar .sidebar-scroll');
    let sidebarScrollTop = 0;
    document.addEventListener('turbo:before-render', () => {
        sidebarScrollTop = scrollArea()?.scrollTop ?? 0;
    });
    document.addEventListener('turbo:load', () => {
        const area = scrollArea();
        if (area) area.scrollTop = sidebarScrollTop;
    });

    window.toggleMasterData = function () {
        const submenu = document.getElementById('submenu-master');
        const chevron = document.getElementById('master-chevron');
        if (submenu && chevron) {
            submenu.classList.toggle('open');
            chevron.classList.toggle('rotated');
        }
    };

    window.toggleSidebar = function () {
        document.getElementById('app-sidebar')?.classList.toggle('open');
        document.getElementById('mobile-overlay')?.classList.toggle('hidden');
    };

    window.closeSidebar = function () {
        document.getElementById('app-sidebar')?.classList.remove('open');
        document.getElementById('mobile-overlay')?.classList.add('hidden');
    };

    document.addEventListener('DOMContentLoaded', () => {
        const submenu = document.getElementById('submenu-master');
        const chevron = document.getElementById('master-chevron');
        if (submenu?.classList.contains('open') && chevron) chevron.classList.add('rotated');
    });

    // Delegasi agar tetap bekerja pada sidebar yang dipasang setelah login.
    document.addEventListener('click', (event) => {
        if (event.target.closest('#app-sidebar a')) {
            window.closeSidebar();
        }
    });
}
