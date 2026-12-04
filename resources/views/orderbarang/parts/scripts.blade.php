@push('scripts')
    <script>
        var orderNumberPreviews = @json($orderNumberPreviews ?? null);

        (function() {
            // Inisialisasi tampilan field Jenis/Nama Project (skip di halaman read-only).
            // Nilai input sudah di-render server-side, jadi tidak perlu disalin dari dataset.
            @if (!$isReadOnly)
                if (typeof toggleProjectFields === 'function') {
                    toggleProjectFields();
                }
                if (typeof syncDeliverDateMin === 'function') {
                    syncDeliverDateMin();
                }
                if (typeof initSaveAndSendListeners === 'function') {
                    initSaveAndSendListeners();
                }
            @endif
        })();

        function setDeliverTo(kota) {
            document.getElementById('deliverToInput').value = kota;
            const buttons = document.querySelectorAll('[onclick^="setDeliverTo"]');
            buttons.forEach(btn => {
                const city = btn.getAttribute('onclick').match(/'([^']+)'/)[1];
                if (city === kota) {
                    btn.classList.add('bg-white', 'text-gray-900', 'shadow-sm');
                    btn.classList.remove('text-gray-600', 'hover:text-gray-900', 'hover:bg-white/50');
                } else {
                    btn.classList.remove('bg-white', 'text-gray-900', 'shadow-sm');
                    btn.classList.add('text-gray-600', 'hover:text-gray-900', 'hover:bg-white/50');
                }
            });
            if (typeof updateSaveAndSendState === 'function') {
                updateSaveAndSendState();
            }
        }

        // ===== Jenis Project & Nama Project =====
        // - Maintenance: "Nama Project" dipilih dari daftar project bertipe "Project" (select-only).
        // - Project: dropdown pilih project yang sudah ada atau ketik nama project baru.
        // - Jenis lain (Asset Kantor, RND, Lainnya): ketik nama project manual di kolom sebelah kanan.
        function toggleProjectFields() {
            const typeEl = document.getElementById('projectTypeInput');
            const nameSelectWrap = document.getElementById('projectNameSelectWrap');
            const nameSelect = document.getElementById('projectNameSelect');
            const nameProjectWrap = document.getElementById('projectNameProjectWrap');
            const nameProjectSelect = document.getElementById('projectNameProjectSelect');
            const nameInput = document.getElementById('projectNameInput');
            if (!typeEl) return;

            const isMaintenance = typeEl.value === 'Maintenance';
            const isProject = typeEl.value === 'Project';
            const isManual = !isMaintenance && !isProject;

            if (nameSelectWrap) {
                nameSelectWrap.classList.toggle('hidden', !isMaintenance);
            }
            if (nameSelect) {
                nameSelect.disabled = !isMaintenance;
                nameSelect.required = isMaintenance;
                if (nameSelect.tomselect) {
                    if (isMaintenance) nameSelect.tomselect.enable();
                    else nameSelect.tomselect.disable();
                }
            }
            if (nameProjectWrap) {
                nameProjectWrap.classList.toggle('hidden', !isProject);
            }
            if (nameProjectSelect) {
                nameProjectSelect.disabled = !isProject;
                nameProjectSelect.required = isProject;
                if (nameProjectSelect.tomselect) {
                    if (isProject) nameProjectSelect.tomselect.enable();
                    else nameProjectSelect.tomselect.disable();
                }
            }
            if (nameInput) {
                nameInput.classList.toggle('hidden', !isManual);
                nameInput.disabled = !isManual;
                nameInput.required = isManual;
            }
            const noOrderInput = document.getElementById('noOrderPreviewInput');
            if (noOrderInput && orderNumberPreviews && typeEl.value && orderNumberPreviews[typeEl.value]) {
                noOrderInput.value = orderNumberPreviews[typeEl.value];
            }
            if (typeof updateSaveAndSendState === 'function') {
                updateSaveAndSendState();
            }
        }

        var todayDateStr = '{{ \Carbon\Carbon::now()->format('Y-m-d') }}';

        function syncDeliverDateMin() {
            const reqInput = document.getElementById('requestDateInput');
            const delivInput = document.getElementById('deliverDateInput');
            if (!delivInput) return;

            const reqVal = reqInput?.value || '';
            delivInput.min = (reqVal && reqVal > todayDateStr) ? reqVal : todayDateStr;
        }

        function updateSaveAndSendState() {
            const btn = document.getElementById('btnSaveAndSendGudang');
            if (!btn) return;
            const form = document.getElementById('orderForm');
            if (!form) return;

            syncDeliverDateMin();

            const projectType = document.getElementById('projectTypeInput')?.value?.trim() || '';

            const nameSelect = document.getElementById('projectNameSelect');
            const nameProjectSelect = document.getElementById('projectNameProjectSelect');
            const nameInput = document.getElementById('projectNameInput');
            const activeNameEl = (nameSelect && !nameSelect.disabled)
                ? nameSelect
                : ((nameProjectSelect && !nameProjectSelect.disabled) ? nameProjectSelect : nameInput);
            const projectNameOk = !!activeNameEl && activeNameEl.value.trim() !== '';

            const reqDate = form.querySelector('input[name="request_date"]')?.value || '';
            const delivDate = form.querySelector('input[name="deliver_date"]')?.value || '';
            const isNewOrderForm = {{ isset($order) ? 'false' : 'true' }};
            const reqDateOk = !isNewOrderForm || reqDate >= todayDateStr;
            const datesOk = reqDate !== '' && reqDateOk && delivDate !== '' && delivDate >= todayDateStr && delivDate >= reqDate;

            const deliverToOk = (document.getElementById('deliverToInput')?.value?.trim() || '') !== '';
            const addressOk = (form.querySelector('input[name="address"]')?.value?.trim() || '') !== '';
            const picOk = (document.getElementById('picApprovedSelect')?.value?.trim() || '') !== '';

            const tbody = document.getElementById('orderItemsTableBody');
            const itemCount = tbody ? tbody.querySelectorAll('tr:not(#emptyItemRow):not([style*="display: none"])').length : 0;

            const isReady = projectType !== '' && projectNameOk && datesOk && deliverToOk && addressOk && picOk && itemCount > 0;
            btn.disabled = !isReady;
            btn.title = isReady
                ? 'Simpan order dan langsung kirim ke Gudang'
                : 'Lengkapi dulu semua field wajib dan tambahkan minimal 1 item.';
        }

        function initSaveAndSendListeners() {
            const form = document.getElementById('orderForm');
            if (!form) return;
            if (window.__orderSaveSendHandler) {
                form.removeEventListener('input', window.__orderSaveSendHandler);
                form.removeEventListener('change', window.__orderSaveSendHandler);
            }
            window.__orderSaveSendHandler = function() {
                updateSaveAndSendState();
            };
            form.addEventListener('input', window.__orderSaveSendHandler);
            form.addEventListener('change', window.__orderSaveSendHandler);
            updateSaveAndSendState();
        }

        // ===== Cek Gudang Per Item & Detail State =====
        // Gunakan var (bukan let) agar aman dieksekusi ulang oleh Turbo.
        var orderId = {{ isset($order) ? $order->id : 'null' }};
        var isReadOnly = {{ $isReadOnly ? 'true' : 'false' }};
        var gudangMode = {{ $gudangMode ? 'true' : 'false' }};
        var hideEstimasi = {{ ($hideEstimasi ?? false) ? 'true' : 'false' }};
        var gudangEditItemEnabled = {{ config('features.gudang_edit_item', false) ? 'true' : 'false' }};
        var canInputDeal = {{ (($matchesOrderBranch ?? true) && auth()->user()?->hasAnyRole(['purchase', 'admin']) && ($isReadOnly ?? false) && isset($order) && in_array($order->status, \App\Models\Order::DEAL_EDITABLE_STATUSES, true) && (int) $order->is_purchasing_approved === 0) ? 'true' : 'false' }};
        var rejectItemId = null;
        var rejectRowTd = null;

        var activeDealItemId = null;
        var activeDealTr = null;
        var activeDealQty = 1;
        var activeDealOrigQty = 1;
        var activeDealEstPrice = 0;
        var activeDealWarehouseId = '';

        var activeRejectOrderTarget = null;

        function openRejectOrderModal(target) {
            activeRejectOrderTarget = target;
            const titleEl = document.getElementById('rejectOrderModalTitle');
            const textarea = document.getElementById('rejectOrderAlasan');
            if (titleEl) {
                titleEl.innerText = target === 'finance' ? 'TOLAK ORDER - KEUANGAN' : 'TOLAK ORDER - PURCHASING';
            }
            if (textarea) {
                textarea.value = '';
            }
            const modal = document.getElementById('rejectOrderModal');
            if (modal) {
                modal.classList.remove('hidden');
                if (textarea) setTimeout(() => textarea.focus(), 50);
            }
        }

        function closeRejectOrderModal() {
            const modal = document.getElementById('rejectOrderModal');
            if (modal) modal.classList.add('hidden');
        }

        function submitRejectOrder() {
            const textarea = document.getElementById('rejectOrderAlasan');
            const alasan = textarea ? textarea.value.trim() : '';
            if (!alasan) {
                alert('Alasan penolakan wajib diisi.');
                if (textarea) textarea.focus();
                return;
            }
            const formId = activeRejectOrderTarget === 'finance' ? 'rejectFinanceForm' : 'rejectPurchasingForm';
            const form = document.getElementById(formId);
            if (!form) return;
            const input = form.querySelector('input[name="alasan"]');
            if (input) input.value = alasan;
            closeRejectOrderModal();
            form.submit();
        }

        function openApproveFinanceModal() {
            const modal = document.getElementById('confirmApproveFinanceModal');
            if (modal) modal.classList.remove('hidden');
        }

        function closeApproveFinanceModal() {
            const modal = document.getElementById('confirmApproveFinanceModal');
            if (modal) modal.classList.add('hidden');
        }

        function confirmApproveFinance() {
            const form = document.getElementById('approveFinanceForm');
            if (!form) return;
            const btn = document.getElementById('btnConfirmApproveFinance');
            if (btn) btn.disabled = true;
            form.submit();
        }

        var pendingWorkflowConfirm = null;

        function openWorkflowConfirmModal(opts) {
            const modal = document.getElementById('confirmWorkflowActionModal');
            if (!modal || !opts || !opts.formId) return;

            pendingWorkflowConfirm = opts;
            const titleEl = document.getElementById('confirmWorkflowTitle');
            const msgEl = document.getElementById('confirmWorkflowMessage');
            const submitBtn = document.getElementById('confirmWorkflowSubmitBtn');

            if (titleEl) titleEl.textContent = opts.title || 'Konfirmasi Pengiriman';
            if (msgEl) msgEl.textContent = opts.message || 'Yakin ingin melanjutkan tindakan ini?';
            if (submitBtn) {
                submitBtn.textContent = opts.confirmText || 'Ya, Lanjutkan';
                submitBtn.disabled = false;
            }

            modal.classList.remove('hidden');
        }

        function closeWorkflowConfirmModal() {
            const modal = document.getElementById('confirmWorkflowActionModal');
            if (modal) modal.classList.add('hidden');
            pendingWorkflowConfirm = null;
        }

        function executeWorkflowConfirm() {
            if (!pendingWorkflowConfirm || !pendingWorkflowConfirm.formId) return;
            const form = document.getElementById(pendingWorkflowConfirm.formId);
            if (!form) return;

            const submitBtn = document.getElementById('confirmWorkflowSubmitBtn');
            if (submitBtn) submitBtn.disabled = true;

            if (pendingWorkflowConfirm.submitAction) {
                let actionInput = form.querySelector('input[type="hidden"][data-workflow-action="1"]');
                if (!actionInput) {
                    actionInput = document.createElement('input');
                    actionInput.type = 'hidden';
                    actionInput.name = 'action';
                    actionInput.setAttribute('data-workflow-action', '1');
                    form.appendChild(actionInput);
                }
                actionInput.value = pendingWorkflowConfirm.submitAction;
            }

            closeWorkflowConfirmModal();
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        function hasHargaDeal(item) {
            return !!(item && item.harga_deal !== undefined && item.harga_deal !== null && item.harga_deal !== '' && !isNaN(parseFloat(item.harga_deal)) && parseFloat(item.harga_deal) >= 0);
        }

        function renderHargaDealCell(item) {
            if (hasHargaDeal(item)) {
                return `<span class="font-bold text-emerald-700 tabular-nums">${formatRupiah(parseFloat(item.harga_deal))}</span>`;
            }

            return `<span class="text-gray-400 italic text-xs">-</span>`;
        }

        function renderTotalCell(item, totalEst, qty) {
            if (hasHargaDeal(item)) {
                const totalDeal = (item.total_deal !== undefined && item.total_deal !== null && item.total_deal !== '') ? parseFloat(item.total_deal) : (parseFloat(item.harga_deal) * qty);
                const estHtml = hideEstimasi
                    ? ''
                    : `<div class="text-[10px] text-slate-400 line-through tabular-nums font-normal whitespace-nowrap">Est: ${formatRupiah(totalEst)}</div>`;
                return `
                    <div class="font-bold text-emerald-800 tabular-nums whitespace-nowrap">${formatRupiah(totalDeal)}</div>
                    ${estHtml}
                `;
            }
            return `<span class="font-semibold text-slate-800 tabular-nums whitespace-nowrap">${formatRupiah(totalEst)}</span>`;
        }

        function renderQtyCell(qty, stokGudang) {
            const s = parseInt(stokGudang) || 0;
            return `
                <div class="inline-flex flex-col items-center justify-center gap-1">
                    <span class="inline-flex items-center justify-center min-w-[2.25rem] px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 font-bold text-xs tabular-nums border border-slate-200/80">${qty}</span>
                    ${s > 0 ? `<span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200/80 text-[10px] font-bold whitespace-nowrap">Stok: ${s}</span>` : ''}
                </div>
            `;
        }

        function recalculateTotals() {
            let totalEst = 0;
            let totalDeal = 0;
            let hasAnyDeal = false;

            const tbody = document.getElementById('orderItemsTableBody');
            if (tbody) {
                tbody.querySelectorAll('tr:not(#emptyItemRow)').forEach(tr => {
                    if (tr.dataset.itemJson) {
                        try {
                            const it = JSON.parse(tr.dataset.itemJson);
                            const q = parseInt(it.qty) || 0;
                            const p = parseFloat(it.price) || 0;
                            const tot = parseFloat(it.total) || (p * q);
                            totalEst += tot;

                            if (hasHargaDeal(it)) {
                                const hd = parseFloat(it.harga_deal);
                                const totD = (it.total_deal !== undefined && it.total_deal !== null && it.total_deal !== '') ? parseFloat(it.total_deal) : (hd * q);
                                totalDeal += totD;
                                hasAnyDeal = true;
                            }
                        } catch (e) {}
                    }
                });
            }

            const subtotalEstEl = document.getElementById('subtotalA');
            if (subtotalEstEl) subtotalEstEl.innerText = formatRupiah(totalEst);

            const totalDealEl = document.getElementById('totalDealA');
            if (totalDealEl) {
                totalDealEl.innerText = hasAnyDeal ? formatRupiah(totalDeal) : '-';
            }

            updatePurchasingActionState();
        }

        function updatePurchasingActionState() {
            const btns = document.querySelectorAll('.purchasing-deal-gate-btn');
            if (!btns.length) return;

            const tbody = document.getElementById('orderItemsTableBody');
            const rows = tbody ? Array.from(tbody.querySelectorAll('tr:not(#emptyItemRow)')) : [];
            let approvedCount = 0;
            const ready = rows.length > 0 && rows.every(tr => {
                if (!tr.dataset.itemJson) return false;
                try {
                    const item = JSON.parse(tr.dataset.itemJson);
                    const gStatus = Number(item.is_gudang_approved) || 0;
                    if (gStatus === 2) {
                        return true;
                    }
                    if (gStatus === 1) {
                        approvedCount++;
                        return hasHargaDeal(item);
                    }
                    return false;
                } catch (e) {
                    return false;
                }
            }) && approvedCount > 0;

            btns.forEach(btn => {
                btn.disabled = !ready;
                btn.title = ready
                    ? ''
                    : 'Cek semua item (setujui/tolak) dan isi harga real untuk semua item yang disetujui.';
            });
        }

        function getDealEffectiveBuyQty() {
            return parseInt(document.getElementById('dealBuyQtyInput')?.value) || 0;
        }

        function onDealQtyInput() {
            activeDealQty = getDealEffectiveBuyQty();
            onDealInputPriceChange();
        }

        function updateDealSupplierPreview() {
            const box = document.getElementById('dealSupplierPreview');
            const content = document.getElementById('dealSupplierPreviewContent');
            if (!box || !content) return;
            const val = (document.getElementById('dealInputSupplier')?.value || '').trim();
            const hasLink = val.split(/\s+/).some(t => supplierUrl(t.replace(/[.,;)]+$/, '')));
            box.classList.toggle('hidden', !hasLink);
            content.innerHTML = hasLink ? supplierDetailHtml(val) : '';
        }

        function openHargaDealModal(btn, itemId) {
            const tr = btn.closest('tr');
            if (!tr) return;
            activeDealItemId = itemId;
            activeDealTr = tr;

            let item = null;
            if (tr.dataset.itemJson) {
                try {
                    item = JSON.parse(tr.dataset.itemJson);
                } catch (e) {}
            }
            if (!item) return;

            const currentQty = parseInt(item.qty) || 1;
            activeDealOrigQty = parseInt(item.original_qty) || currentQty;
            activeDealQty = currentQty;
            activeDealEstPrice = parseFloat(item.price) || 0;
            activeDealWarehouseId = item.inventory_warehouse_id || '';

            const itemNameInput = document.getElementById('dealInputItemName');
            if (itemNameInput) itemNameInput.value = item.item_name || '';
            const supplierInput = document.getElementById('dealInputSupplier');
            if (supplierInput) supplierInput.value = (item.supplier && item.supplier !== '-') ? item.supplier : '';
            const spekInput = document.getElementById('dealInputSpesifikasi');
            if (spekInput) spekInput.value = item.spesifikasi || '';
            const hargaInput = document.getElementById('dealInputHarga');
            if (hargaInput) {
                hargaInput.value = hasHargaDeal(item) ? Math.round(parseFloat(item.harga_deal)) : '';
            }
            const buyInput = document.getElementById('dealBuyQtyInput');
            if (buyInput) buyInput.value = currentQty;
            const stok = parseInt(item.stok_gudang) || 0;
            const stokInput = document.getElementById('dealStokGudangInput');
            if (stokInput) stokInput.value = stok;

            const estEl = document.getElementById('dealModalEstPrice');
            if (estEl) estEl.innerText = formatRupiah(activeDealEstPrice);
            const qtyEl = document.getElementById('dealModalQty');
            if (qtyEl) qtyEl.innerText = activeDealOrigQty + ' Unit';

            const noteInput = document.getElementById('dealAdjustNoteInput');
            if (noteInput) noteInput.value = '';

            updateDealSupplierPreview();
            onDealInputPriceChange();

            const modal = document.getElementById('purchasingHargaDealModal');
            if (modal) modal.classList.remove('hidden');

            const alreadyAdjusted = stok > 0 || (item.original_qty && Number(item.original_qty) !== currentQty);
            const allowAutoAdjust = Number(item.is_gudang_approved) !== 1 && !alreadyAdjusted;
            loadDealInventoryStock(item.item_name || '', false, allowAutoAdjust, activeDealWarehouseId);
        }

        function closeHargaDealModal() {
            const modal = document.getElementById('purchasingHargaDealModal');
            if (modal) modal.classList.add('hidden');
        }

        function onDealInputPriceChange() {
            const input = document.getElementById('dealInputHarga');
            const preview = document.getElementById('dealModalTotalPreview');
            const raw = (input?.value ?? '').trim();
            if (raw === '') {
                if (preview) preview.innerText = 'Rp 0';
                return;
            }
            const price = parseFloat(raw) || 0;
            const effectiveQty = getDealEffectiveBuyQty();
            const total = price * effectiveQty;
            if (preview) preview.innerText = formatRupiah(total);
        }

        async function submitHargaDeal() {
            const itemNameVal = (document.getElementById('dealInputItemName')?.value || '').trim();
            const supplierVal = (document.getElementById('dealInputSupplier')?.value || '').trim();
            const spesifikasiVal = (document.getElementById('dealInputSpesifikasi')?.value || '').trim();
            const rawHarga = (document.getElementById('dealInputHarga')?.value ?? '').trim();
            const price = parseFloat(rawHarga);
            const buyQty = parseInt(document.getElementById('dealBuyQtyInput')?.value);
            const stokGudang = parseInt(document.getElementById('dealStokGudangInput')?.value) || 0;
            const noteVal = (document.getElementById('dealAdjustNoteInput')?.value || '').trim();

            if (!itemNameVal) {
                alert('Nama item / brand wajib diisi!');
                document.getElementById('dealInputItemName')?.focus();
                return;
            }
            if (rawHarga === '' || isNaN(price) || price < 0) {
                alert('Harga real wajib diisi angka valid (minimal 0)!');
                document.getElementById('dealInputHarga')?.focus();
                return;
            }
            if (!buyQty || buyQty < 1) {
                alert('QTY wajib diisi minimal 1!');
                document.getElementById('dealBuyQtyInput')?.focus();
                return;
            }

            const payload = {
                item_name: itemNameVal,
                supplier: supplierVal,
                spesifikasi: spesifikasiVal,
                harga_deal: price,
                qty: buyQty,
                stok_gudang: stokGudang,
                note: noteVal
            };

            const btn = document.getElementById('btnSubmitHargaDeal');
            if (btn) btn.disabled = true;

            try {
                const res = await postGudang('/order/' + orderId + '/items/' + activeDealItemId + '/harga-deal', payload);

                closeHargaDealModal();

                if (activeDealTr) {
                    let item = {};
                    if (activeDealTr.dataset.itemJson) {
                        try {
                            item = JSON.parse(activeDealTr.dataset.itemJson);
                        } catch (e) {}
                    }
                    const serverItem = res && res.item ? res.item : null;
                    const finalName = serverItem?.item_name ?? itemNameVal;
                    const finalSupplier = serverItem ? (serverItem.supplier || '') : supplierVal;
                    const finalSpec = serverItem ? (serverItem.spesifikasi || '') : spesifikasiVal;
                    const finalQty = serverItem ? (parseInt(serverItem.qty) || buyQty) : buyQty;
                    const finalStok = serverItem ? (parseInt(serverItem.stok_gudang) || 0) : (parseInt(item.stok_gudang) || 0);
                    const finalTotal = serverItem ? parseFloat(serverItem.total) : ((parseFloat(item.price) || activeDealEstPrice) * finalQty);
                    const finalTotalDeal = (serverItem && serverItem.total_deal !== undefined && serverItem.total_deal !== null)
                        ? parseFloat(serverItem.total_deal)
                        : (price * finalQty);

                    item.item_name = finalName;
                    item.supplier = finalSupplier;
                    item.spesifikasi = finalSpec;
                    item.harga_deal = price;
                    item.qty = finalQty;
                    item.stok_gudang = finalStok;
                    item.original_qty = serverItem?.original_qty || item.original_qty || activeDealOrigQty;
                    item.total = finalTotal;
                    item.total_deal = finalTotalDeal;
                    item.is_gudang_approved = 1;
                    item.gudang_approval_note = serverItem?.gudang_approval_note || noteVal || item.gudang_approval_note || '';
                    if (serverItem && Array.isArray(serverItem.histories)) {
                        item.histories = serverItem.histories;
                    }
                    activeDealTr.dataset.itemJson = JSON.stringify(item);

                    // Update sel nama, supplier, spesifikasi, qty, harga real, total, dan aksi
                    const nameSpan = activeDealTr.querySelector('[data-cell="name"]');
                    if (nameSpan) {
                        nameSpan.innerText = finalName;
                    }
                    const supplierTd = activeDealTr.querySelector('[data-cell="supplier"]');
                    if (supplierTd) {
                        supplierTd.innerHTML = supplierCellHtml(finalSupplier);
                    }
                    const specTd = activeDealTr.querySelector('[data-cell="spec"]');
                    if (specTd) {
                        const div = specTd.querySelector('div');
                        if (div) div.innerText = finalSpec || '-';
                        else specTd.innerText = finalSpec || '-';
                        specTd.setAttribute('title', finalSpec || '-');
                    }
                    const qtyTd = activeDealTr.querySelector('[data-cell="qty"]');
                    if (qtyTd) {
                        qtyTd.innerHTML = renderQtyCell(finalQty, finalStok);
                    }
                    const unitTd = activeDealTr.querySelector('[data-cell="unit"]');
                    if (unitTd && item.unit !== undefined) {
                        unitTd.innerText = item.unit || '-';
                    }
                    const dealTd = activeDealTr.querySelector('[data-cell="deal"]');
                    if (dealTd) {
                        dealTd.innerHTML = renderHargaDealCell(item);
                    }
                    const totalTd = activeDealTr.querySelector('[data-cell="total"]');
                    if (totalTd) {
                        totalTd.innerHTML = renderTotalCell(item, finalTotal, finalQty);
                    }
                    const aksiTd = activeDealTr.querySelector('[data-aksi]');
                    if (aksiTd && gudangMode) {
                        const dealEditBtnHtml = (canInputDeal && item.id > 0)
                            ? '<button type="button" onclick="openHargaDealModal(this, ' + parseInt(item.id) +
                              ')" title="Edit & Setujui Item (Stok, Supplier, Harga Real)" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 transition-colors cursor-pointer">' +
                              '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>' +
                              '</button>'
                            : '';
                        const detailIconBtn =
                            '<button type="button" onclick="openItemCardDetailFromButton(this)" title="Lihat Detail Item" class="inline-flex items-center justify-center w-8 h-8 text-blue-600 hover:text-blue-800 bg-blue-50/70 hover:bg-blue-100 border border-blue-200/60 rounded-lg transition-colors cursor-pointer">' +
                            '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>' +
                            '</button>';
                        const undoBtnHtml = (canInputDeal && item.id > 0)
                            ? '<button type="button" onclick="undoItemApproval(this, ' + parseInt(item.id) +
                              ')" title="Batalkan Persetujuan (Undo)" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-300 transition-colors cursor-pointer">' +
                              '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>' +
                              '</button>'
                            : '';
                        aksiTd.innerHTML =
                            '<div class="inline-flex items-center justify-center gap-1.5">' +
                            '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold text-xs">✓ Disetujui</span>' +
                            dealEditBtnHtml +
                            undoBtnHtml +
                            detailIconBtn +
                            '</div>';
                    }

                    recalculateTotals();
                }

                alert('Perubahan & persetujuan item berhasil disimpan!');
            } catch (e) {
                alert('Gagal menyimpan perubahan item: ' + e.message);
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        async function undoItemApproval(btn, itemId) {
            if (!confirm('Batalkan persetujuan item ini?')) return;
            const tr = btn ? btn.closest('tr') : null;
            if (btn) btn.disabled = true;

            try {
                const res = await postGudang('/order/' + orderId + '/items/' + parseInt(itemId) + '/undo-approve', {});
                const item = res.item || {};
                if (tr) {
                    tr.dataset.item = JSON.stringify(item);
                    const aksiTd = tr.querySelector('[data-aksi]');
                    if (aksiTd) {
                        const dealEditBtnHtml = (canInputDeal && item.id > 0)
                            ? '<button type="button" onclick="openHargaDealModal(this, ' + parseInt(item.id) +
                              ')" title="Edit Supplier & Harga Real" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 transition-colors cursor-pointer">' +
                              '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>' +
                              '</button>'
                            : '';
                        const detailIconBtn =
                            '<button type="button" onclick="openItemCardDetailFromButton(this)" title="Lihat Detail Item" class="inline-flex items-center justify-center w-8 h-8 text-blue-600 hover:text-blue-800 bg-blue-50/70 hover:bg-blue-100 border border-blue-200/60 rounded-lg transition-colors cursor-pointer">' +
                            '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>' +
                            '</button>';
                        aksiTd.innerHTML =
                            '<div class="inline-flex items-center justify-center gap-1.5">' +
                            dealEditBtnHtml +
                            '<button type="button" onclick="openRejectItemModal(this, ' + parseInt(item.id || itemId) +
                            ')" title="Tolak" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 font-bold text-sm transition-colors cursor-pointer">✗</button>' +
                            detailIconBtn +
                            '</div>';
                    }
                    recalculateTotals();
                }
            } catch (e) {
                alert('Gagal membatalkan persetujuan item: ' + e.message);
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        async function postGudang(url, data) {
            const formData = new FormData();
            formData.append('_token', document.querySelector('#orderForm input[name="_token"]').value);
            Object.keys(data || {}).forEach(k => formData.append(k, data[k]));
            const res = await fetch(url, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const json = await res.json().catch(() => null);
            if (!res.ok || !json || !json.success) {
                const errMsg = (json && json.message) ? json.message : ('Terjadi kesalahan pada server (Status ' + res
                    .status + ').');
                throw new Error(errMsg);
            }
            return json;
        }

        // ===== STOK DARI APLIKASI INVENTORY (read-only) =====
        var ORDER_DELIVER_TO = @json(isset($order) ? ($order->branch() ?? '') : '');

        async function fetchInventoryStock(name, fresh, warehouseId) {
            if (!name || name === '-') return null;
            try {
                const targetWarehouse = (warehouseId !== undefined && warehouseId !== null && String(warehouseId).trim() !== '')
                    ? String(warehouseId).trim()
                    : ORDER_DELIVER_TO;
                const url = '/inventory/stock?name=' + encodeURIComponent(name)
                    + (targetWarehouse ? '&warehouse=' + encodeURIComponent(targetWarehouse) : '')
                    + (fresh ? '&fresh=1' : '');
                const res = await fetch(url, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                if (!res.ok) return null;
                return await res.json();
            } catch (e) {
                return null;
            }
        }

        window.__invSuggestions = window.__invSuggestions || { approve: [], edit: [], catalog: [] };

        function formatInventoryItemText(item, orderOrigQty) {
            const stock = parseInt(item.stock) || 0;
            const unit = item.unit || 'unit';
            const cat = item.category_name ? ` (${item.category_name})` : '';
            let warehouseInfo = '';
            if (Array.isArray(item.warehouses) && item.warehouses.length > 1) {
                warehouseInfo = ' [' + item.warehouses.map(w => `${w.warehouse_name}: ${parseInt(w.stock) || 0}`).join(', ') + ']';
            } else if (item.warehouse_name) {
                warehouseInfo = ` [${item.warehouse_name}]`;
            }
            let otherInfo = '';
            if (Array.isArray(item.other_warehouses) && item.other_warehouses.length > 0) {
                otherInfo = ' · Gudang lain: ' + item.other_warehouses.map(w => `${w.warehouse_name}: ${parseInt(w.stock) || 0}`).join(', ');
            }
            if (orderOrigQty && stock >= orderOrigQty) {
                return `${stock} ${unit}${cat}${warehouseInfo} — stok gudang mencukupi pesanan (${orderOrigQty} unit)${otherInfo}`;
            }
            if (stock > 0) {
                const low = item.is_low_stock ? ` · stok menipis (min. ${item.minimum_stock})` : '';
                return `${stock} ${unit}${cat}${warehouseInfo} — barang sudah ada di gudang${low}${otherInfo}`;
            }
            return `0 ${unit}${cat}${warehouseInfo} — stok kosong${otherInfo}`;
        }

        function renderInventoryStockStatus(valueEl, json) {
            if (!valueEl) return;
            if (!json) {
                valueEl.innerText = 'tidak tersedia (isi manual)';
                return;
            }
            if (!json.enabled) {
                valueEl.innerText = 'integrasi nonaktif (isi manual)';
                return;
            }
            if (json.unreachable) {
                valueEl.innerText = 'gagal terhubung ke DB inventory (isi manual)';
                return;
            }
            if (!json.found || !json.item) {
                valueEl.innerText = 'tidak ditemukan di inventory (isi manual)';
                return;
            }
            valueEl.innerText = formatInventoryItemText(json.item, null);
        }

        function renderInventorySuggestions(containerEl, suggestions, mode) {
            if (!containerEl) return;
            window.__invSuggestions[mode] = Array.isArray(suggestions) ? suggestions : [];
            if (!suggestions || suggestions.length === 0) {
                containerEl.classList.add('hidden');
                containerEl.innerHTML = '';
                return;
            }

            const chips = suggestions.map((it, idx) => {
                const stock = parseInt(it.stock) || 0;
                const unit = it.unit || 'unit';
                const cat = it.category_name ? ` · ${escapeHtml(it.category_name)}` : '';
                const wh = it.warehouse_name ? ` · ${escapeHtml(it.warehouse_name)}` : '';
                return `
                    <button type="button" onclick="applyInventorySuggestion(${idx}, '${mode}')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white hover:bg-blue-100 border border-blue-200 text-blue-900 font-medium transition-colors cursor-pointer">
                        <span class="font-semibold">${escapeHtml(it.name)}</span>
                        <span class="text-blue-700">(${stock} ${escapeHtml(unit)}${cat}${wh})</span>
                        <span class="text-blue-600 font-bold underline">Pakai</span>
                    </button>
                `;
            }).join(' ');

            containerEl.innerHTML = `<span class="text-blue-800 font-semibold block">Mungkin maksud Anda:</span><div class="flex flex-wrap gap-1.5">${chips}</div>`;
            containerEl.classList.remove('hidden');
        }

        function applyInventorySuggestion(index, mode) {
            const list = window.__invSuggestions[mode] || [];
            const item = list[index];
            if (!item) return;

            const stock = parseInt(item.stock) || 0;

            if (mode === 'deal') {
                activeDealWarehouseId = item.warehouse_id || activeDealWarehouseId;
                const itemNameInput = document.getElementById('dealInputItemName');
                if (itemNameInput) itemNameInput.value = item.name;
                const valueEl = document.getElementById('dealInventoryStockValue');
                const orig = activeDealOrigQty || 1;
                if (valueEl) valueEl.innerText = formatInventoryItemText(item, orig);
                const sugEl = document.getElementById('dealInventorySuggestions');
                if (sugEl) { sugEl.classList.add('hidden'); sugEl.innerHTML = ''; }

                const stokInput = document.getElementById('dealStokGudangInput');
                const buyInput = document.getElementById('dealBuyQtyInput');
                if (stokInput) stokInput.value = stock;
                const adjusted = Math.max(1, orig - stock);
                if (buyInput) buyInput.value = adjusted;
                activeDealQty = parseInt(buyInput?.value) || 1;
                onDealInputPriceChange();
            } else {
                activeEditItemWarehouseId = item.warehouse_id || activeEditItemWarehouseId;
                const nameInput = document.getElementById('gudangEditItemName');
                if (nameInput) nameInput.value = item.name;
                const valueEl = document.getElementById('gudangEditInventoryStockValue');
                const orig = activeEditItemOriginalQty || 1;
                if (valueEl) valueEl.innerText = formatInventoryItemText(item, orig);
                const sugEl = document.getElementById('gudangEditInventorySuggestions');
                if (sugEl) { sugEl.classList.add('hidden'); sugEl.innerHTML = ''; }

                const stokInput = document.getElementById('gudangEditStokGudang');
                const qtyInput = document.getElementById('gudangEditQty');
                const prevStok = parseInt(stokInput?.value) || 0;
                const currentQty = parseInt(qtyInput?.value) || orig;
                if (stokInput) {
                    stokInput.value = stock;
                }
                if (qtyInput && stock > 0) {
                    qtyInput.value = Math.max(1, currentQty - (stock - prevStok));
                }
                calculateGudangEditTotal();
            }
        }

        async function loadDealInventoryStock(name, fresh, allowAutoAdjust, warehouseId) {
            const expectedId = activeDealItemId;
            const valueEl = document.getElementById('dealInventoryStockValue');
            const sugEl = document.getElementById('dealInventorySuggestions');
            if (valueEl) valueEl.innerText = 'memuat...';
            if (sugEl) { sugEl.classList.add('hidden'); sugEl.innerHTML = ''; }

            const json = await fetchInventoryStock(name, fresh, warehouseId);
            if (activeDealItemId !== expectedId) return;

            renderInventoryStockStatus(valueEl, json);

            if (!json || !json.enabled) return;
            if (!json.found || !json.item) {
                renderInventorySuggestions(sugEl, json.suggestions || [], 'deal');
                return;
            }

            const stock = parseInt(json.item.stock) || 0;
            const orig = activeDealOrigQty || 1;
            if (valueEl) {
                valueEl.innerText = formatInventoryItemText(json.item, orig);
            }

            const stokInput = document.getElementById('dealStokGudangInput');
            if (stokInput) stokInput.value = stock;

            if (!allowAutoAdjust) return;

            const buyInput = document.getElementById('dealBuyQtyInput');
            const adjusted = Math.max(1, orig - stock);
            if (buyInput) buyInput.value = adjusted;
            activeDealQty = parseInt(buyInput?.value) || 1;
            onDealInputPriceChange();
        }

        function markRowRejectedInDom(tr, displayNote) {
            if (!tr) return;
            if (tr.dataset.itemJson) {
                try {
                    const itemObj = JSON.parse(tr.dataset.itemJson);
                    itemObj.is_gudang_approved = 2;
                    itemObj.gudang_approval_note = displayNote;
                    tr.dataset.itemJson = JSON.stringify(itemObj);
                } catch (e) {}
            }
            const aksiTd = tr.querySelector('[data-aksi]');
            if (aksiTd) {
                const detailBtnHtml =
                    '<button type="button" onclick="openItemCardDetailFromButton(this)" title="Lihat Detail Item" class="inline-flex items-center justify-center w-8 h-8 text-blue-600 hover:text-blue-800 bg-blue-50/70 hover:bg-blue-100 border border-blue-200/60 rounded-lg transition-colors cursor-pointer">' +
                    '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>' +
                    '</button>';
                aksiTd.innerHTML =
                    '<div class="inline-flex items-center justify-center gap-1.5">' +
                    '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-xs" title="' +
                    escapeHtml(displayNote) + '">✗ Ditolak</span>' +
                    detailBtnHtml +
                    '</div>';
            }
        }

        function refreshDealInventoryStock() {
            const name = (document.getElementById('dealInputItemName')?.value || '').trim();
            loadDealInventoryStock(name, true, true, activeDealWarehouseId);
        }

        // ===== EDIT ITEM GUDANG =====
        var activeEditItemId = null;
        var activeEditTr = null;

        function calculateGudangEditTotal() {
            const price = parseFloat(document.getElementById('gudangEditPrice')?.value) || 0;
            const qty = parseInt(document.getElementById('gudangEditQty')?.value) || 0;
            const display = document.getElementById('gudangEditTotalDisplay');
            if (display) display.innerText = formatRupiah(Math.round(price * qty));
        }

        var activeEditItemOriginalQty = 1;
        var activeEditItemWarehouseId = '';

        function openGudangEditModal(btn, itemId) {
            const tr = btn.closest('tr');
            if (!tr) return;
            activeEditItemId = itemId;
            activeEditTr = tr;

            let item = null;
            if (tr.dataset.itemJson) {
                try {
                    item = JSON.parse(tr.dataset.itemJson);
                } catch (e) {}
            }
            if (!item) return;

            activeEditItemOriginalQty = parseInt(item.qty) || 1;
            activeEditItemWarehouseId = item.inventory_warehouse_id || '';

            const nameEl = document.getElementById('gudangEditModalItemName');
            if (nameEl) nameEl.innerText = item.item_name || '-';
            const itemNameInput = document.getElementById('gudangEditItemName');
            if (itemNameInput) itemNameInput.value = item.item_name || '';
            const supplierInput = document.getElementById('gudangEditSupplier');
            if (supplierInput) supplierInput.value = (item.supplier && item.supplier !== '-') ? item.supplier : '';
            const priceInput = document.getElementById('gudangEditPrice');
            if (priceInput) priceInput.value = item.price !== undefined && item.price !== null ? parseFloat(item.price) : 0;
            const stokInput = document.getElementById('gudangEditStokGudang');
            if (stokInput) stokInput.value = item.stok_gudang || 0;
            const qtyInput = document.getElementById('gudangEditQty');
            if (qtyInput) qtyInput.value = item.qty || 1;
            const spekInput = document.getElementById('gudangEditSpesifikasi');
            if (spekInput) spekInput.value = item.spesifikasi || '';
            const noteInput = document.getElementById('gudangEditNote');
            if (noteInput) noteInput.value = '';
            calculateGudangEditTotal();

            const modal = document.getElementById('gudangEditItemModal');
            if (modal) modal.classList.remove('hidden');

            syncGudangEditInventoryStock(item.item_name || '', false, false, activeEditItemWarehouseId);
        }

        function closeGudangEditModal() {
            const modal = document.getElementById('gudangEditItemModal');
            if (modal) modal.classList.add('hidden');
        }

        async function syncGudangEditInventoryStock(name, fresh, force, warehouseId) {
            const expectedId = activeEditItemId;
            const valueEl = document.getElementById('gudangEditInventoryStockValue');
            const sugEl = document.getElementById('gudangEditInventorySuggestions');
            if (valueEl) valueEl.innerText = 'memuat...';
            if (sugEl) { sugEl.classList.add('hidden'); sugEl.innerHTML = ''; }

            const json = await fetchInventoryStock(name, fresh, warehouseId);
            if (activeEditItemId !== expectedId) return;

            renderInventoryStockStatus(valueEl, json);

            if (!json || !json.enabled) return;
            if (!json.found || !json.item) {
                renderInventorySuggestions(sugEl, json.suggestions || [], 'edit');
                return;
            }

            const stock = parseInt(json.item.stock) || 0;
            const orig = activeEditItemOriginalQty || 1;
            if (valueEl) {
                valueEl.innerText = formatInventoryItemText(json.item, orig);
            }

            const stokInput = document.getElementById('gudangEditStokGudang');
            const qtyInput = document.getElementById('gudangEditQty');
            const prevStok = parseInt(stokInput?.value) || 0;
            const currentQty = parseInt(qtyInput?.value) || orig;
            if (stokInput) {
                stokInput.value = stock;
            }
            if (qtyInput && stock > 0) {
                qtyInput.value = Math.max(1, currentQty - (stock - prevStok));
            }
            calculateGudangEditTotal();
        }

        function refreshGudangEditInventoryStock() {
            const name = (document.getElementById('gudangEditItemName')?.value || document.getElementById('gudangEditModalItemName')?.innerText || '').trim();
            syncGudangEditInventoryStock(name, true, true, activeEditItemWarehouseId);
        }

        async function submitGudangEdit() {
            const itemName = document.getElementById('gudangEditItemName')?.value.trim() || '';
            const supplier = document.getElementById('gudangEditSupplier')?.value.trim() || '';
            const priceRaw = document.getElementById('gudangEditPrice')?.value;
            const price = parseFloat(priceRaw);
            const qty = parseInt(document.getElementById('gudangEditQty').value);
            const stokGudang = parseInt(document.getElementById('gudangEditStokGudang').value) || 0;
            const spesifikasi = document.getElementById('gudangEditSpesifikasi').value.trim();
            const note = document.getElementById('gudangEditNote').value.trim();

            if (!itemName) {
                alert('Nama item wajib diisi.');
                return;
            }
            if (isNaN(price) || price < 0) {
                alert('Est. harga satuan wajib diisi angka valid (minimal 0).');
                return;
            }
            if (!qty || qty <= 0) {
                alert('QTY butuh dibeli harus minimal 1.');
                return;
            }
            if (!note) {
                alert('Alasan / catatan perubahan wajib diisi untuk rekam riwayat.');
                return;
            }

            const payload = {
                item_name: itemName,
                supplier: supplier,
                price: price,
                qty: qty,
                stok_gudang: stokGudang,
                spesifikasi: spesifikasi,
                note: note
            };

            try {
                const res = await postGudang('/order/' + orderId + '/items/' + activeEditItemId + '/gudang-edit', payload);
                closeGudangEditModal();

                if (activeEditTr) {
                    let item = {};
                    if (activeEditTr.dataset.itemJson) {
                        try {
                            item = JSON.parse(activeEditTr.dataset.itemJson);
                        } catch (e) {}
                    }
                    const serverItem = res && res.item ? res.item : null;
                    const oldQty = parseInt(item.qty) || 0;
                    const oldPrice = parseFloat(item.price) || 0;
                    const oldTotal = parseFloat(item.total) || (oldPrice * oldQty);
                    const finalName = serverItem?.item_name ?? itemName;
                    const finalSupplier = serverItem ? (serverItem.supplier || '') : supplier;
                    const finalSpec = serverItem ? (serverItem.spesifikasi || '') : spesifikasi;
                    const finalPrice = serverItem ? (parseFloat(serverItem.price) || 0) : price;
                    const finalQty = serverItem ? (parseInt(serverItem.qty) || qty) : qty;
                    const finalStok = serverItem ? (parseInt(serverItem.stok_gudang) || 0) : stokGudang;
                    const newTotal = serverItem ? (parseFloat(serverItem.total) || (finalPrice * finalQty)) : (finalPrice * finalQty);

                    item.item_name = finalName;
                    item.supplier = finalSupplier;
                    item.spesifikasi = finalSpec;
                    item.price = finalPrice;
                    item.qty = finalQty;
                    item.stok_gudang = finalStok;
                    item.total = newTotal;

                    item.histories = item.histories || [];
                    item.histories.unshift({
                        created_at: new Date().toISOString(),
                        user_name: '{{ auth()->user()->full_name ?? (auth()->user()->name ?? 'Gudang') }}',
                        old_qty: oldQty,
                        new_qty: finalQty,
                        stok_gudang: finalStok,
                        old_price: oldPrice,
                        new_price: finalPrice,
                        old_total: oldTotal,
                        new_total: newTotal,
                        note: note
                    });
                    activeEditTr.dataset.itemJson = JSON.stringify(item);

                    const nameSpan = activeEditTr.querySelector('[data-cell="name"]');
                    if (nameSpan) {
                        nameSpan.innerText = finalName;
                    }

                    const supplierTd = activeEditTr.querySelector('[data-cell="supplier"]');
                    if (supplierTd) {
                        supplierTd.innerHTML = supplierCellHtml(finalSupplier);
                    }

                    const specTd = activeEditTr.querySelector('[data-cell="spec"]');
                    if (specTd) {
                        const div = specTd.querySelector('div');
                        if (div) div.innerText = finalSpec || '-';
                        else specTd.innerText = finalSpec || '-';
                        specTd.setAttribute('title', finalSpec || '-');
                    }

                    const priceTd = activeEditTr.querySelector('[data-cell="price"]');
                    if (priceTd) {
                        priceTd.innerText = formatRupiah(finalPrice);
                    }

                    const qtyTd = activeEditTr.querySelector('[data-cell="qty"]');
                    if (qtyTd) {
                        qtyTd.innerHTML = renderQtyCell(finalQty, finalStok);
                    }
                    const totalTd = activeEditTr.querySelector('[data-cell="total"]');
                    if (totalTd) {
                        totalTd.innerHTML = renderTotalCell(item, newTotal, finalQty);
                    }

                    recalculateTotals();
                }

                alert('Perubahan item berhasil disimpan dan dicatat dalam history.');
            } catch (e) {
                alert('Gagal menyimpan perubahan: ' + e.message);
            }
        }

        function openRejectItemModal(btn, itemId) {
            rejectItemId = itemId;
            rejectRowTd = btn.closest('td');
            const tr = btn.closest('tr');
            let rowName = tr?.querySelectorAll('td')[1]?.innerText?.trim() || '';
            if (tr?.dataset.itemJson) {
                try {
                    const parsed = JSON.parse(tr.dataset.itemJson);
                    if (parsed?.item_name) rowName = parsed.item_name;
                } catch (e) {}
            }
            document.getElementById('rejectItemName').innerText = rowName;

            const textarea = document.getElementById('gudangAlasanReject');
            if (textarea) {
                textarea.value = '';
                setTimeout(() => textarea.focus(), 50);
            }

            document.getElementById('gudangRejectModal').classList.remove('hidden');
        }

        function closeGudangRejectModal() {
            document.getElementById('gudangRejectModal').classList.add('hidden');
        }

        async function submitRejectItem() {
            const textarea = document.getElementById('gudangAlasanReject');
            const alasan = textarea ? textarea.value.trim() : '';

            if (!alasan) {
                alert('Tulis alasan penolakan terlebih dahulu.');
                if (textarea) textarea.focus();
                return;
            }

            try {
                const result = await postGudang('/order/' + orderId + '/items/' + rejectItemId + '/gudang-reject', {
                    alasan: alasan
                });

                // Item terakhir yang ditolak membuat order langsung berstatus
                // Ditolak, jadi tampilan "Menunggu Gudang" sudah tidak berlaku.
                if (result && result.order_rejected) {
                    closeGudangRejectModal();
                    alert('Semua item sudah ditolak. Order ini berstatus Ditolak.');
                    window.location.href = '/order';
                    return;
                }
                if (rejectRowTd) {
                    markRowRejectedInDom(rejectRowTd.closest('tr'), alasan);
                }
                closeGudangRejectModal();
                recalculateTotals();
            } catch (e) {
                alert('Gagal menolak item: ' + e.message);
            }
        }

        var currentModalSection = 'A';

        function formatRupiah(angka) {
            return 'Rp ' + angka.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }

        // Escape nilai teks sebelum disisipkan ke HTML (mencegah XSS)
        function escapeHtml(str) {
            return String(str ?? '').replace(/[&<>"']/g, s => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            } [s]));
        }

        // Escape nilai teks sebelum disisipkan ke atribut event handler onclick
        function escapeJsAttr(str) {
            return escapeHtml(String(str ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'")
                .replace(/\r/g, '\\r').replace(/\n/g, '\\n'));
        }

        // Supplier boleh berupa nama toko atau tautan (Tokopedia/Shopee, dsb.).
        function supplierUrl(value) {
            const s = String(value ?? '').trim();
            if (!s || /\s/.test(s)) return null;
            if (/^https?:\/\//i.test(s)) return s;
            if (/^(www\.[a-z0-9-]+(\.[a-z0-9-]+)+|[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,})([\/:?#]|$)/i.test(s)) {
                return 'https://' + s;
            }
            return null;
        }

        // Ubah teks supplier (bebas, bisa berisi nama + link) menjadi HTML aman:
        // setiap tautan menjadi link yang terbuka di tab baru.
        function linkifySupplier(value, linkClass) {
            const s = String(value ?? '').trim();
            if (!s) return '-';
            return s.split(/(\s+)/).map(part => {
                if (!part) return '';
                if (/^\s+$/.test(part)) return part.includes('\n') ? '<br>' : escapeHtml(part);
                const core = part.replace(/[.,;)]+$/, '');
                const trail = part.slice(core.length);
                const href = supplierUrl(core);
                if (!href) return escapeHtml(part);
                return '<a href="' + escapeHtml(href) + '" target="_blank" rel="noopener noreferrer" ' +
                    'onclick="event.stopPropagation()" class="' + linkClass + '" title="Buka di tab baru">' +
                    escapeHtml(core) + '</a>' + escapeHtml(trail);
            }).join('');
        }

        function supplierCellHtml(value) {
            const s = String(value ?? '').trim();
            if (!s) return '<span class="text-slate-400 italic text-xs">-</span>';
            const tokens = s.split(/(\s+)/);
            const htmlParts = tokens.map(part => {
                if (!part) return '';
                if (/^\s+$/.test(part)) return part.includes('\n') ? '<br>' : escapeHtml(part);
                const core = part.replace(/[.,;)]+$/, '');
                const trail = part.slice(core.length);
                const href = supplierUrl(core);
                if (!href) return '<span class="font-medium text-slate-700">' + escapeHtml(part) + '</span>';
                let label = core.replace(/^https?:\/\/(www\.)?/i, '');
                if (label.length > 26) {
                    label = label.slice(0, 24) + '…';
                }
                return '<a href="' + escapeHtml(href) + '" target="_blank" rel="noopener noreferrer" ' +
                    'onclick="event.stopPropagation()" ' +
                    'class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 text-blue-600 hover:bg-blue-100 hover:text-blue-800 border border-blue-200/70 text-xs font-semibold transition-colors max-w-[200px] truncate align-middle" ' +
                    'title="Buka link: ' + escapeHtml(core) + '">' +
                    '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>' +
                    '<span class="truncate">' + escapeHtml(label) + '</span>' +
                    '</a>' + escapeHtml(trail);
            });
            return '<div class="max-w-[220px] leading-snug space-y-0.5" title="' + escapeHtml(s) + '">' + htmlParts.join('') + '</div>';
        }

        function supplierDetailHtml(value) {
            return linkifySupplier(value, 'text-blue-600 hover:underline break-all');
        }

        function updateSupplierPreview() {
            const box = document.getElementById('modalSupplierPreview');
            const content = document.getElementById('modalSupplierPreviewContent');
            if (!box || !content) return;
            const val = getSupplierValue().trim();
            const hasLink = val.split(/\s+/).some(t => supplierUrl(t.replace(/[.,;)]+$/, '')));
            box.classList.toggle('hidden', !hasLink);
            content.innerHTML = hasLink ? supplierDetailHtml(val) : '';
        }

        function calculateModalTotal() {
            const price = parseFloat(document.getElementById('modalPrice').value) || 0;
            const qty = parseInt(document.getElementById('modalQty').value) || 0;
            const total = price * qty;
            document.getElementById('modalTotalDisplay').innerText = formatRupiah(total);
        }

        function getSupplierValue() {
            const el = document.getElementById('modalSupplier');
            if (el && el.tomselect) {
                return el.tomselect.getValue() || '';
            }
            return el ? el.value : '';
        }

        function setSupplierValue(value) {
            const el = document.getElementById('modalSupplier');
            if (el && el.tomselect) {
                el.tomselect.clear();
                if (value && value !== '-') {
                    el.tomselect.addOption({
                        value: value,
                        text: value
                    });
                    el.tomselect.setValue(value, true);
                }
            } else if (el) {
                el.value = (value && value !== '-') ? value : '';
            }
            updateSupplierPreview();
        }

        function setItemModalMode(isEdit) {
            const titleEl = document.getElementById('addItemModalTitle');
            const submitBtn = document.getElementById('addItemModalSubmitBtn');
            const iconEl = document.getElementById('addItemModalIcon');
            if (titleEl) {
                titleEl.innerText = isEdit ? 'EDIT ITEM' : 'TAMBAH ITEM BARU';
            }
            if (submitBtn) {
                submitBtn.innerText = isEdit ? 'Simpan Perubahan' : '+ Tambahkan';
            }
            if (iconEl) {
                iconEl.innerHTML = isEdit
                    ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>'
                    : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>';
            }
        }

        var catalogDebounceTimer = null;

        function hideCatalogSuggestions() {
            const box = document.getElementById('modalItemSuggestions');
            if (box) {
                box.classList.add('hidden');
                box.innerHTML = '';
            }
        }

        var modalSelectedWarehouseId = '';

        function onModalItemNameInput() {
            modalSelectedWarehouseId = '';
            const input = document.getElementById('modalItemName');
            const box = document.getElementById('modalItemSuggestions');
            if (!input || !box) return;

            const q = input.value.trim();
            if (catalogDebounceTimer) clearTimeout(catalogDebounceTimer);

            catalogDebounceTimer = setTimeout(async () => {
                try {
                    const res = await fetch('/inventory/catalog?q=' + encodeURIComponent(q) + '&fresh=1', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (!Array.isArray(data.items) || data.items.length === 0) {
                        hideCatalogSuggestions();
                        return;
                    }

                    window.__invSuggestions.catalog = data.items;
                    box.innerHTML = data.items.map((it, idx) => {
                        const isCustom = it.source === 'custom';
                        const stock = parseInt(it.stock) || 0;
                        const unit = it.unit || 'unit';
                        const catBadge = it.category_name
                            ? `<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold">${escapeHtml(it.category_name)}</span>`
                            : (isCustom
                                ? `<span class="px-1.5 py-0.5 rounded bg-violet-100 text-violet-700 text-[10px] font-semibold">Belum Masuk Gudang</span>`
                                : '');
                        const whId = (it.warehouse_id || '').toLowerCase();
                        const whClass = whId === 'jakarta'
                            ? 'bg-emerald-100 text-emerald-700'
                            : (whId === 'bandung' ? 'bg-sky-100 text-sky-700' : 'bg-indigo-100 text-indigo-700');
                        const whPrefix = isCustom ? 'Masuk ' : 'Dari ';
                        const whBadge = it.warehouse_name
                            ? `<span class="px-1.5 py-0.5 rounded ${whClass} text-[10px] font-semibold">${whPrefix}${escapeHtml(it.warehouse_name)}</span>`
                            : '';
                        const stockBadge = isCustom
                            ? `<span class="${it.warehouse_name ? 'text-emerald-700' : 'text-slate-500'} font-medium">${it.warehouse_name ? 'Tercatat masuk ' + escapeHtml(it.warehouse_name) : 'Kategori & gudang ditentukan saat Serah Terima'}</span>`
                            : (it.is_low_stock
                                ? `<span class="text-amber-700 font-semibold">Stok: ${stock} ${escapeHtml(unit)} (Menipis)</span>`
                                : `<span class="${stock > 0 ? 'text-emerald-700' : 'text-slate-400'} font-semibold">Stok: ${stock} ${escapeHtml(unit)}</span>`);

                        return `
                            <button type="button" onmousedown="event.preventDefault(); selectCatalogSuggestion(${idx})"
                                class="w-full text-left px-3.5 py-2.5 hover:bg-blue-50/70 transition-colors flex items-center justify-between gap-2 cursor-pointer">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-xs font-bold text-slate-800">${escapeHtml(it.name)}</span>
                                        ${catBadge}
                                        ${whBadge}
                                    </div>
                                    <div class="text-[11px] mt-0.5 flex items-center gap-2">
                                        ${stockBadge}
                                    </div>
                                </div>
                                <span class="text-[11px] font-semibold text-blue-600 shrink-0">Pilih</span>
                            </button>
                        `;
                    }).join('');
                    box.classList.remove('hidden');
                } catch (e) {
                    hideCatalogSuggestions();
                }
            }, 200);
        }

        function selectCatalogSuggestion(index) {
            const item = (window.__invSuggestions.catalog || [])[index];
            if (!item) return;

            modalSelectedWarehouseId = item.warehouse_id || '';

            const nameInput = document.getElementById('modalItemName');
            if (nameInput) nameInput.value = item.name;

            const unitInput = document.getElementById('modalUnit');
            if (unitInput) unitInput.value = item.unit || '';

            const hintEl = document.getElementById('modalItemInventoryHint');
            if (hintEl) {
                if (item.source === 'custom') {
                    const metaParts = [
                        item.category_name || '',
                        item.warehouse_name ? 'Masuk ' + item.warehouse_name : 'Kategori & gudang ditentukan saat Serah Terima'
                    ].filter(Boolean);
                    hintEl.innerText = metaParts.join(' · ');
                } else {
                    hintEl.innerText = 'Dari Inventory: ' + formatInventoryItemText(item, null);
                }
                hintEl.classList.remove('hidden');
            }

            hideCatalogSuggestions();
        }

        if (!window.__catalogOutsideClickAttached) {
            window.__catalogOutsideClickAttached = true;
            document.addEventListener('click', (e) => {
                if (!e.target.closest('#modalItemNameWrap')) {
                    hideCatalogSuggestions();
                }
            });
        }

        function openModal() {
            setItemModalMode(false);
            modalSelectedWarehouseId = '';
            document.getElementById('modalItemName').value = '';
            setSupplierValue('');
            document.getElementById('modalDescriptionAC').value = '';
            document.getElementById('modalPrice').value = '';
            document.getElementById('modalQty').value = '1';
            const unitEl = document.getElementById('modalUnit');
            if (unitEl) unitEl.value = '';
            document.getElementById('modalTotalDisplay').innerText = 'Rp 0';
            hideCatalogSuggestions();
            const hintEl = document.getElementById('modalItemInventoryHint');
            if (hintEl) { hintEl.classList.add('hidden'); hintEl.innerText = ''; }

            if (editingRow) {
                editingRow.style.display = '';
                editingRow = null;
            }

            document.getElementById('addItemModal').classList.remove('hidden');
        }

        var editingRow = null;
        var editingRowSection = null;
        var editingRowTotal = 0;

        function closeModal() {
            document.getElementById('addItemModal').classList.add('hidden');
            hideCatalogSuggestions();
            if (editingRow) {
                editingRow.style.display = '';
                editingRow = null;
            }
            setItemModalMode(false);
        }

        var totals = {
            A: 0
        };

        function reindexRows() {
            const tbody = document.getElementById('orderItemsTableBody');
            if (!tbody) return;
            const isReadOnly = {{ $isReadOnly ? 'true' : 'false' }};
            const rows = tbody.querySelectorAll('tr:not(#emptyItemRow):not([style*="display: none"])');
            rows.forEach((row, index) => {
                const noTd = row.querySelector('[data-cell="no"]') || row.querySelector('td:first-child');
                if (noTd) {
                    noTd.innerText = index + 1;
                }
            });
            if (rows.length === 0 && !isReadOnly) {
                showEmptyRow();
            }
        }

        function showEmptyRow() {
            const tbody = document.getElementById('orderItemsTableBody');
            if (tbody && !document.getElementById('emptyItemRow')) {
                const tr = document.createElement('tr');
                tr.id = 'emptyItemRow';
                tr.innerHTML = `
                    <td colspan="9" class="px-6 py-8 text-center text-sm text-gray-400">
                        Belum ada item. Klik <span class="font-semibold text-blue-600">+ Tambah Item</span> untuk menambahkan barang.
                    </td>
                `;
                tbody.appendChild(tr);
            }
        }

        async function submitPurchasingAddItem(payload) {
            const btn = document.getElementById('addItemModalSubmitBtn');
            if (btn) btn.disabled = true;

            try {
                const res = await postGudang('/order/' + orderId + '/items/purchasing-add', payload);
                if (res && res.item) {
                    submitModalItem(true, res.item);
                    recalculateTotals();
                } else {
                    closeModal();
                }
                alert('Item berhasil ditambahkan!');
            } catch (e) {
                alert('Gagal menambahkan item: ' + e.message);
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        function submitModalItem(isFromDB = false, gudangItem = null) {
            const itemName = (isFromDB && gudangItem && gudangItem.item_name !== undefined)
                ? String(gudangItem.item_name || '').trim()
                : document.getElementById('modalItemName').value.trim();
            const supplier = (isFromDB && gudangItem && gudangItem.supplier !== undefined)
                ? String(gudangItem.supplier || '').trim()
                : (getSupplierValue() || '').trim();
            const spesifikasi = (isFromDB && gudangItem && gudangItem.spesifikasi !== undefined)
                ? String(gudangItem.spesifikasi || '').trim()
                : document.getElementById('modalDescriptionAC').value.trim();
            const price = (isFromDB && gudangItem && gudangItem.price !== undefined)
                ? (parseFloat(gudangItem.price) || 0)
                : (parseFloat(document.getElementById('modalPrice').value) || 0);
            const qty = (isFromDB && gudangItem && gudangItem.qty !== undefined)
                ? (parseInt(gudangItem.qty) || 0)
                : (parseInt(document.getElementById('modalQty').value) || 0);
            const unit = (isFromDB && gudangItem && gudangItem.unit !== undefined)
                ? String(gudangItem.unit || '').trim()
                : ((document.getElementById('modalUnit')?.value || '').trim());
            const total = price * qty;

            if (!isFromDB) {
                if (!itemName || !supplier || !spesifikasi || price <= 0 || qty <= 0) {
                    alert('Nama Item, Supplier, Spesifikasi, Harga, dan QTY wajib diisi dengan benar!');
                    return;
                }

                if (isReadOnly && gudangMode && orderId) {
                    submitPurchasingAddItem({
                        item_name: itemName,
                        supplier: supplier,
                        spesifikasi: spesifikasi,
                        price: price,
                        qty: qty,
                        unit: unit || '',
                        inventory_warehouse_id: modalSelectedWarehouseId || ''
                    });
                    return;
                }
            }

            let prevItem = null;
            const rowToReplace = editingRow;
            if (editingRow) {
                if (editingRow.dataset.itemJson) {
                    try {
                        prevItem = JSON.parse(editingRow.dataset.itemJson);
                    } catch (e) {
                        prevItem = null;
                    }
                }
                totals[editingRowSection] -= editingRowTotal;
                editingRow = null;
            }

            const tbody = document.getElementById('orderItemsTableBody');
            if (tbody) {
                const emptyState = document.getElementById('emptyItemRow');
                if (emptyState) emptyState.remove();

                const tr = document.createElement('tr');
                tr.className = 'hover:bg-gray-50/50 transition-colors duration-150';

                const itemObj = gudangItem || Object.assign({}, prevItem || {}, {
                    item_name: itemName,
                    supplier: supplier,
                    spesifikasi: spesifikasi,
                    price: price,
                    qty: qty,
                    unit: unit || null,
                    total: total,
                    section: currentModalSection,
                    inventory_warehouse_id: modalSelectedWarehouseId || null
                });
                if (hasHargaDeal(itemObj)) {
                    itemObj.total_deal = parseFloat(itemObj.harga_deal) * qty;
                }
                tr.dataset.itemJson = JSON.stringify(itemObj);

                const detailIconBtn =
                    '<button type="button" onclick="openItemCardDetailFromButton(this)" title="Lihat Detail Item" class="inline-flex items-center justify-center w-8 h-8 text-blue-600 hover:text-blue-800 bg-blue-50/70 hover:bg-blue-100 border border-blue-200/60 rounded-lg transition-colors cursor-pointer">' +
                    '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>' +
                    '</button>';

                const gStatus = gudangItem ? (Number(gudangItem.is_gudang_approved) || 0) : 0;

                let aksiHtml;
                if (gudangMode && gudangItem) {
                    const dealEditBtnHtml = (canInputDeal && gudangItem.id > 0)
                        ? '<button type="button" onclick="openHargaDealModal(this, ' + parseInt(gudangItem.id) +
                          ')" title="Edit Supplier & Harga Real" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 transition-colors cursor-pointer">' +
                          '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>' +
                          '</button>'
                        : '';
                    if (gStatus === 2) {
                        aksiHtml =
                            '<div class="inline-flex items-center justify-center gap-1.5">' +
                            '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 font-semibold text-xs">✗ Ditolak</span>' +
                            detailIconBtn +
                            '</div>';
                    } else if (gStatus === 1) {
                        const undoBtnHtml = (canInputDeal && gudangItem.id > 0)
                            ? '<button type="button" onclick="undoItemApproval(this, ' + parseInt(gudangItem.id) +
                              ')" title="Batalkan Persetujuan (Undo)" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-300 transition-colors cursor-pointer">' +
                              '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>' +
                              '</button>'
                            : '';
                        aksiHtml =
                            '<div class="inline-flex items-center justify-center gap-1.5">' +
                            '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold text-xs">✓ Disetujui</span>' +
                            dealEditBtnHtml +
                            undoBtnHtml +
                            detailIconBtn +
                            '</div>';
                    } else {
                        aksiHtml =
                            '<div class="inline-flex items-center justify-center gap-1.5">' +
                            dealEditBtnHtml +
                            '<button type="button" onclick="openRejectItemModal(this, ' + parseInt(gudangItem.id) +
                            ')" title="Tolak" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 font-bold text-sm transition-colors cursor-pointer">✗</button>' +
                            detailIconBtn +
                            '</div>';
                    }
                } else if (isReadOnly) {
                    if (canInputDeal && itemObj.id > 0) {
                        aksiHtml =
                            '<div class="inline-flex items-center justify-center gap-1.5">' +
                            '<button type="button" onclick="openHargaDealModal(this, ' + parseInt(itemObj.id) +
                            ')" title="Edit Supplier & Harga Real" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 transition-colors cursor-pointer">' +
                            '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>' +
                            '</button>' +
                            detailIconBtn +
                            '</div>';
                    } else {
                        aksiHtml =
                            '<button type="button" onclick="openItemCardDetailFromButton(this)" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-blue-600 bg-blue-50 hover:bg-blue-100 hover:text-blue-700 rounded-lg transition-colors border border-blue-200/60 shadow-2xs cursor-pointer">' +
                            '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>' +
                            '<span>Detail</span>' +
                            '</button>';
                    }
                } else {
                    const jsArgs = [itemName, supplier, spesifikasi].map(v => "'" + escapeJsAttr(v) + "'").join(', ');
                    aksiHtml =
                        '<div class="inline-flex items-center justify-center gap-1.5">' +
                        '<button type="button" onclick="editRow(this, \'' + currentModalSection + '\', ' + jsArgs +
                        ', ' + price + ', ' + qty + ', ' + total +
                        ')" class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-amber-600 bg-amber-50/70 hover:bg-amber-100 border border-amber-200/70 transition-colors cursor-pointer" title="Edit Item">' +
                        '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>' +
                        '</button>' +
                        '<button type="button" onclick="deleteRow(this, \'' + currentModalSection + '\', ' + total +
                        ')" class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-rose-600 bg-rose-50/70 hover:bg-rose-100 border border-rose-200/70 transition-colors cursor-pointer" title="Hapus Item">' +
                        '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>' +
                        '</button>' +
                        detailIconBtn +
                        '</div>';
                }

                tr.innerHTML = `
                    <td class="px-3.5 py-3.5 text-xs font-semibold text-slate-400 text-center align-middle tabular-nums" data-cell="no">1</td>
                    <td class="px-4 py-3.5 text-sm font-medium text-slate-900 align-middle">
                        <div class="flex flex-col items-start gap-1">
                            <button type="button" onclick="openItemCardDetailFromButton(this)" class="text-left font-semibold text-slate-800 hover:text-blue-600 hover:underline cursor-pointer inline-flex items-center gap-1.5 group leading-snug" title="Klik untuk lihat detail lengkap">
                                <span data-cell="name">${escapeHtml(itemName)}</span>
                                <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-blue-600 opacity-0 group-hover:opacity-100 transition-opacity flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                            </button>
                            ${(itemObj.original_qty && itemObj.original_qty != qty) ? `<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">Disesuaikan dari ${itemObj.original_qty} unit</span>` : ''}
                            ${itemObj.inventory_warehouse_id ? `<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200">Gudang ${escapeHtml(itemObj.inventory_warehouse_id.charAt(0).toUpperCase() + itemObj.inventory_warehouse_id.slice(1))}</span>` : ''}
                        </div>
                    </td>
                    <td class="px-4 py-3.5 text-xs text-slate-600 align-middle" data-cell="supplier">${supplierCellHtml(supplier)}</td>
                    <td class="px-4 py-3.5 text-xs text-slate-600 max-w-[220px] align-middle" data-cell="spec" title="${escapeJsAttr(spesifikasi || '-')}">
                        <div class="line-clamp-2 leading-relaxed break-words">${escapeHtml(spesifikasi || '-')}</div>
                    </td>
                    ${hideEstimasi ? '' : `<td class="px-4 py-3.5 text-sm font-medium text-slate-700 text-right tabular-nums whitespace-nowrap align-middle" data-cell="price">${formatRupiah(price)}</td>`}
                    <td class="px-4 py-3.5 text-sm text-right whitespace-nowrap align-middle" data-cell="deal">${renderHargaDealCell(itemObj)}</td>
                    <td class="px-3.5 py-3.5 text-sm text-slate-900 text-center align-middle" data-cell="qty">
                        ${renderQtyCell(qty, itemObj.stok_gudang)}
                    </td>
                    <td class="px-3.5 py-3.5 text-xs font-medium text-slate-700 text-center whitespace-nowrap align-middle" data-cell="unit">${escapeHtml(itemObj.unit || '-')}</td>
                    <td class="px-4 py-3.5 text-sm font-semibold text-slate-900 text-right tabular-nums whitespace-nowrap align-middle" data-cell="total">${renderTotalCell(itemObj, total, qty)}</td>
                    <td class="px-4 py-3.5 text-center whitespace-nowrap align-middle" data-aksi>${aksiHtml}</td>
                `;

                if (rowToReplace && rowToReplace.parentNode === tbody) {
                    tbody.replaceChild(tr, rowToReplace);
                } else {
                    if (rowToReplace) rowToReplace.remove();
                    tbody.appendChild(tr);
                }
                reindexRows();

                totals[currentModalSection] += total;
                recalculateTotals();
                if (typeof updateSaveAndSendState === 'function') {
                    updateSaveAndSendState();
                }
            }

            closeModal();
        }

        function deleteRow(btn, section, rowTotal) {
            if (confirm('Yakin ingin menghapus item ini?')) {
                const tr = btn.closest('tr');
                tr.remove();
                totals[section] -= rowTotal;
                recalculateTotals();
                reindexRows();
                if (typeof updateSaveAndSendState === 'function') {
                    updateSaveAndSendState();
                }
            }
        }

        function editRow(btn, section, name, supplier, spesifikasi, price, qty, rowTotal) {
            setItemModalMode(true);
            const tr = btn.closest('tr');
            let item = null;
            if (tr && tr.dataset.itemJson) {
                try {
                    item = JSON.parse(tr.dataset.itemJson);
                } catch (e) {
                    item = null;
                }
            }

            const resolvedName = item ? (item.item_name ?? name) : name;
            const resolvedSupplier = item ? (item.supplier ?? supplier) : supplier;
            const resolvedSpesifikasi = item ? (item.spesifikasi ?? spesifikasi) : spesifikasi;
            const resolvedPrice = item ? (parseFloat(item.price) || price) : price;
            const resolvedQty = item ? (parseInt(item.qty) || qty) : qty;
            modalSelectedWarehouseId = item ? (item.inventory_warehouse_id || '') : '';

            document.getElementById('modalItemName').value = resolvedName;
            setSupplierValue(resolvedSupplier);
            document.getElementById('modalDescriptionAC').value = (resolvedSpesifikasi === '-' ? '' : resolvedSpesifikasi);
            document.getElementById('modalPrice').value = resolvedPrice;
            document.getElementById('modalQty').value = resolvedQty;
            const unitEl = document.getElementById('modalUnit');
            if (unitEl) unitEl.value = item ? (item.unit || '') : '';
            calculateModalTotal();

            editingRow = tr;
            editingRowSection = section;
            editingRowTotal = rowTotal;
            editingRow.style.display = 'none';

            document.getElementById('addItemModal').classList.remove('hidden');
        }

        function prepareItemsData() {
            let itemsDataList = [];
            const tbody = document.getElementById('orderItemsTableBody');
            if (!tbody) return;

            const rows = tbody.querySelectorAll('tr:not(#emptyItemRow):not([style*="display: none"])');

            for (let i = 0; i < rows.length; i++) {
                const cells = rows[i].querySelectorAll('td');
                if (cells.length < 7) continue;

                // Utamakan data dari dataset JSON. innerText sel item name bisa
                // mengandung badge "Disesuaikan dari N", dan sel supplier bisa
                // berisi tautan, sehingga membaca dari cell berisiko merusak data.
                let item = null;
                if (rows[i].dataset.itemJson) {
                    try {
                        item = JSON.parse(rows[i].dataset.itemJson);
                    } catch (e) {
                        item = null;
                    }
                }

                const itemName = item ? (item.item_name || '') : cells[1].innerText.trim();
                const supplier = item ? (item.supplier || '') : cells[2].innerText.trim();
                const spesifikasi = item ? (item.spesifikasi || '') : cells[3].innerText.trim();
                const price = item
                    ? (parseFloat(item.price) || 0)
                    : (parseFloat(cells[4].innerText.replace(/[^0-9]/g, '')) || 0);
                const qty = item
                    ? (parseInt(item.qty) || 0)
                    : (parseInt(cells[5].innerText) || 0);
                const total = item
                    ? (parseFloat(item.total) || price * qty)
                    : (parseFloat(cells[6].innerText.replace(/[^0-9]/g, '')) || 0);

                itemsDataList.push({
                    id: item ? (item.id || null) : null,
                    section: 'A',
                    item_name: itemName,
                    supplier: supplier,
                    spesifikasi: spesifikasi,
                    price: price,
                    qty: qty,
                    unit: item ? (item.unit || null) : null,
                    total: total,
                    inventory_warehouse_id: item ? (item.inventory_warehouse_id || null) : null,
                    harga_deal: item ? (item.harga_deal || null) : null,
                    total_deal: item ? (item.total_deal || null) : null
                });
            }

            document.getElementById('itemsDataInput').value = JSON.stringify(itemsDataList);
        }

        @if (isset($order) && $order->items && $order->items->count() > 0)
            (function() {
                // Idempoten: bersihkan tabel dulu agar tidak dobel saat halaman
                // dipulihkan dari cache Turbo.
                const tbody = document.getElementById('orderItemsTableBody');
                if (tbody) tbody.innerHTML = '';
                totals = {
                    A: 0
                };

                @php
                    $resolvedOrderItemUnits = \App\Models\OrderItem::resolveUnitsFor($order->items);
                    foreach ($order->items as $it) {
                        if (empty($it->unit) && isset($resolvedOrderItemUnits[$it->id])) {
                            $it->unit = $resolvedOrderItemUnits[$it->id];
                        }
                    }
                @endphp
                const items = @json($order->items);
                items.forEach(item => {
                    currentModalSection = 'A';
                    document.getElementById('modalItemName').value = item.item_name || '-';
                    setSupplierValue(item.supplier || '-');
                    document.getElementById('modalDescriptionAC').value = item.spesifikasi || '-';
                    document.getElementById('modalPrice').value = parseInt(item.price);
                    document.getElementById('modalQty').value = item.qty;
                    submitModalItem(true, item);
                });
                recalculateTotals();
            })();
        @endif

        function updateAttachmentCount() {
            const input = document.getElementById('attachment');
            const countEl = document.getElementById('attachmentCount');
            if (!countEl) return;
            const pending = input && input.files ? input.files.length : 0;
            countEl.textContent = attachmentSavedCount + pending;
        }

        var pendingAttachmentFiles = new DataTransfer();

        function showSelectedFiles(input, skipAppend = false) {
            if (!input) return;

            if (!skipAppend) {
                const newlyPicked = Array.from(input.files || []);
                let limitReached = false;

                newlyPicked.forEach(file => {
                    const isDuplicate = Array.from(pendingAttachmentFiles.files).some(
                        existing => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified
                    );
                    if (isDuplicate) return;
                    if (pendingAttachmentFiles.items.length >= 10) {
                        limitReached = true;
                        return;
                    }
                    pendingAttachmentFiles.items.add(file);
                });

                if (limitReached) {
                    alert('Maksimal 10 lampiran yang dapat diunggah sekaligus.');
                }

                input.files = pendingAttachmentFiles.files;
            }

            const files = input.files;
            const fileList = document.getElementById('selectedFilesList');
            const fileContent = document.getElementById('selectedFilesContent');
            const emptyAttachment = document.getElementById('emptyAttachment');

            if (files && files.length > 0) {
                fileList.classList.remove('hidden');
                if (emptyAttachment) emptyAttachment.classList.add('hidden');

                fileContent.innerHTML = '';
                for (let i = 0; i < files.length; i++) {
                    const file = files[i];
                    const fileSize = (file.size / 1024).toFixed(1);
                    const div = document.createElement('div');
                    div.className =
                        'flex items-center justify-between gap-2 p-2 rounded-lg hover:bg-white transition-colors cursor-pointer';
                    div.innerHTML = `
                        <div class="flex items-center gap-2.5 flex-1 min-w-0" onclick="openAttachmentModal(${attachmentSavedCount + i})">
                            <span class="w-8 h-8 rounded-md bg-blue-50 text-[#5482B4] flex items-center justify-center flex-shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-gray-700 truncate">${escapeHtml(file.name)}</p>
                                <p class="text-[10px] text-gray-400">${fileSize} KB</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-0.5 flex-shrink-0">
                            <button type="button" onclick="event.stopPropagation(); openAttachmentModal(${attachmentSavedCount + i})" class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#5482B4] hover:text-[#052659] px-2 py-1 rounded-md hover:bg-blue-50 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                Lihat
                            </button>
                            <button type="button" onclick="event.stopPropagation(); removeSelectedFile(${i})" class="flex-shrink-0 text-red-400 hover:text-red-600 p-1 rounded-md hover:bg-red-50 transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    `;
                    fileContent.appendChild(div);
                }
                syncPendingBlobFiles();
            } else {
                fileList.classList.add('hidden');
                if (emptyAttachment) emptyAttachment.classList.remove('hidden');
                syncPendingBlobFiles();
            }
            updateAttachmentCount();
        }

        function clearSelectedFiles() {
            const input = document.getElementById('attachment');
            const fileList = document.getElementById('selectedFilesList');
            const emptyAttachment = document.getElementById('emptyAttachment');

            pendingAttachmentFiles = new DataTransfer();
            if (input) input.value = '';
            if (fileList) fileList.classList.add('hidden');
            if (emptyAttachment) emptyAttachment.classList.remove('hidden');
            syncPendingBlobFiles();
            updateAttachmentCount();
        }

        function removeSelectedFile(index) {
            const input = document.getElementById('attachment');
            const dt = new DataTransfer();
            const files = pendingAttachmentFiles.files;

            for (let i = 0; i < files.length; i++) {
                if (i !== index) {
                    dt.items.add(files[i]);
                }
            }

            pendingAttachmentFiles = dt;
            if (input) {
                input.files = pendingAttachmentFiles.files;
                showSelectedFiles(input, true);
            }
        }

        function syncRemoveAttachmentRow(checkbox) {
            const row = checkbox?.closest('[data-attachment-row]');
            if (row) {
                row.classList.toggle('bg-red-50/60', checkbox.checked);
                row.classList.toggle('border-red-200', checkbox.checked);
                row.classList.toggle('opacity-75', checkbox.checked);
            }

            const allBoxes = document.querySelectorAll('.remove-attachment-checkbox');
            const selectAll = document.getElementById('selectAllRemoveAttachments');
            if (selectAll && allBoxes.length > 0) {
                selectAll.checked = Array.from(allBoxes).every(cb => cb.checked);
            }
        }

        function toggleAllRemoveAttachments(masterCheckbox) {
            const checked = !!masterCheckbox?.checked;
            document.querySelectorAll('.remove-attachment-checkbox').forEach(cb => {
                cb.checked = checked;
                syncRemoveAttachmentRow(cb);
            });
        }

        function resetForm() {
            @if (isset($order))
                if (confirm('Yakin ingin mereset perubahan ke data sebelum diedit?')) {
                    window.location.reload();
                }
                return;
            @endif

            if (confirm('Yakin ingin mereset seluruh form? Semua data yang belum disimpan akan hilang.')) {
                const inputsToClear = document.querySelectorAll(
                    '#orderForm input[type="text"]:not([readonly]), #orderForm input[type="date"]:not([readonly]), #orderForm input[type="number"]:not([readonly])'
                );
                inputsToClear.forEach(input => {
                    input.value = '';
                });

                if (typeof setDeliverTo === 'function') {
                    setDeliverTo('Bandung');
                }

                const tbody = document.getElementById('orderItemsTableBody');
                if (tbody) {
                    tbody.innerHTML = '';
                    showEmptyRow();
                }

                totals = {
                    A: 0
                };
                document.getElementById('subtotalA').innerText = 'Rp 0';
                if (typeof clearSelectedFiles === 'function') {
                    clearSelectedFiles();
                }
                if (typeof updateSaveAndSendState === 'function') {
                    updateSaveAndSendState();
                }
            }
        }

        // ===== FITUR CARD MELAYANG DETAIL ITEM =====
        function openItemCardDetailFromButton(btn) {
            const tr = btn.closest('tr');
            if (!tr) return;
            let item = null;
            if (tr.dataset.itemJson) {
                try {
                    item = JSON.parse(tr.dataset.itemJson);
                } catch (e) {
                    item = null;
                }
            }
            if (!item) {
                const cells = tr.querySelectorAll('td');
                if (cells.length >= 7) {
                    item = {
                        item_name: cells[1].innerText.trim(),
                        supplier: cells[2].innerText.trim(),
                        spesifikasi: cells[3].getAttribute('title') || cells[3].innerText.trim(),
                        price: parseFloat((tr.querySelector('[data-cell="price"]')?.innerText || cells[4].innerText).replace(/[^0-9]/g, '')) || 0,
                        qty: parseInt(tr.querySelector('[data-cell="qty"]')?.innerText || cells[6]?.innerText || cells[5]?.innerText) || 0,
                        total: parseFloat((tr.querySelector('[data-cell="total"]')?.innerText || cells[7]?.innerText || cells[6]?.innerText).replace(/[^0-9]/g, '')) || 0
                    };
                }
            }
            if (!item) return;
            const index = (tr.querySelector('[data-cell="no"]') || tr.querySelector('td:first-child'))?.innerText?.trim() || '1';
            renderAndShowItemDetailCard(item, index);
        }

        function renderAndShowItemDetailCard(item, index) {
            const modal = document.getElementById('itemDetailModal');
            const card = document.getElementById('itemDetailCard');
            if (!modal || !card) return;

            document.getElementById('detailItemIndex').innerText = 'Item #' + index;
            document.getElementById('detailItemName').innerText = item.item_name || '-';
            document.getElementById('detailSupplier').innerHTML = supplierDetailHtml(item.supplier);
            const qtyText = (item.qty || 0) + ' Unit' + (item.stok_gudang > 0 ? ` (Stok Gudang: ${item.stok_gudang})` : '');
            document.getElementById('detailQty').innerText = qtyText;
            document.getElementById('detailPrice').innerText = formatRupiah(item.price || 0);
            document.getElementById('detailTotal').innerText = formatRupiah(item.total || ((item.price || 0) * (item.qty ||
                0)));
            const priceCard = document.getElementById('detailPriceCard');
            const totalCard = document.getElementById('detailTotalCard');
            if (priceCard) priceCard.classList.toggle('hidden', !!hideEstimasi);
            if (totalCard) totalCard.classList.toggle('hidden', !!hideEstimasi);

            const hargaDealEl = document.getElementById('detailHargaDeal');
            const totalDealEl = document.getElementById('detailTotalDeal');
            if (hargaDealEl) {
                if (hasHargaDeal(item)) {
                    hargaDealEl.innerText = formatRupiah(item.harga_deal);
                    hargaDealEl.className = 'text-sm font-bold text-emerald-800 mt-0.5 block tabular-nums';
                } else {
                    hargaDealEl.innerText = 'Belum Ditentukan';
                    hargaDealEl.className = 'text-xs text-slate-400 italic mt-1 block';
                }
            }
            if (totalDealEl) {
                const qVal = parseInt(item.qty) || 0;
                if (hasHargaDeal(item)) {
                    const hdVal = parseFloat(item.harga_deal);
                    const totDealVal = (item.total_deal !== undefined && item.total_deal !== null && item.total_deal !== '') ? parseFloat(item.total_deal) : (hdVal * qVal);
                    totalDealEl.innerText = formatRupiah(totDealVal);
                    totalDealEl.className = 'text-sm font-extrabold text-emerald-950 mt-0.5 block tabular-nums';
                } else {
                    totalDealEl.innerText = '-';
                    totalDealEl.className = 'text-sm font-semibold text-slate-400 mt-0.5 block';
                }
            }

            document.getElementById('detailSpesifikasi').innerText = item.spesifikasi || '-';

            // Status Gudang
            const gudangSection = document.getElementById('detailGudangSection');
            const gudangStatusEl = document.getElementById('detailGudangStatus');
            const gudangNoteWrapper = document.getElementById('detailGudangNoteWrapper');
            const gudangNoteEl = document.getElementById('detailGudangNote');

            if (item.is_gudang_approved !== undefined && item.is_gudang_approved !== null) {
                gudangSection.classList.remove('hidden');
                const gStatus = Number(item.is_gudang_approved);
                if (gStatus === 1) {
                    gudangStatusEl.className =
                        'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-green-50 text-green-700 border border-green-200';
                    gudangStatusEl.innerHTML = '✓ Disetujui Purchasing';
                } else if (gStatus === 2) {
                    gudangStatusEl.className =
                        'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
                    gudangStatusEl.innerHTML = '✗ Ditolak Purchasing';
                } else {
                    gudangStatusEl.className =
                        'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200';
                    gudangStatusEl.innerHTML = '⏳ Menunggu Pengecekan Purchasing';
                }

                if (item.gudang_approval_note && item.gudang_approval_note !== 'Barang tersedia') {
                    gudangNoteWrapper.classList.remove('hidden');
                    gudangNoteEl.innerText = item.gudang_approval_note;
                } else {
                    gudangNoteWrapper.classList.add('hidden');
                }
            } else {
                gudangSection.classList.add('hidden');
            }

            // Hasil Cek Fisik (jika order sudah Selesai / dicek)
            const fisikSection = document.getElementById('detailCekFisikSection');
            if (item.kondisi_pemesan || item.kondisi_purchasing) {
                fisikSection.classList.remove('hidden');
                const pemesanEl = document.getElementById('detailKondisiPemesan');
                const purchasingEl = document.getElementById('detailKondisiPurchasing');
                if (pemesanEl) pemesanEl.innerText = item.kondisi_pemesan || '-';
                if (purchasingEl) purchasingEl.innerText = item.kondisi_purchasing || '-';
            } else {
                fisikSection.classList.add('hidden');
            }

            // Helper format tanggal riwayat
            const formatHistDate = (raw) => {
                if (!raw) return '-';
                try {
                    const d = new Date(raw);
                    return d.toLocaleDateString('id-ID', {
                            day: 'numeric',
                            month: 'short',
                            year: 'numeric'
                        }) +
                        ', ' + d.toLocaleTimeString('id-ID', {
                            hour: '2-digit',
                            minute: '2-digit'
                        });
                } catch (e) {
                    return String(raw);
                }
            };

            const allHistories = (item.histories && item.histories.length > 0) ? [...item.histories] : [];
            const isGudangAction = (act) => !act || act === 'penyesuaian_gudang' || act === 'edit_gudang';
            const gudangHistories = allHistories.filter(h => isGudangAction(h.action));
            const purchasingHistories = allHistories.filter(h => !isGudangAction(h.action));

            // 1. Riwayat Penyesuaian (Gudang) — hanya ditampilkan jika Gudang melakukan perubahan/penyesuaian
            const historySection = document.getElementById('detailHistorySection');
            const historyList = document.getElementById('detailHistoryList');
            if (historySection && historyList) {
                const gList = [...gudangHistories];

                // Fallback hanya bila memang ada penyesuaian stok gudang atau perubahan QTY dari original_qty
                const hasActualGudangAdjustment = Number(item.stok_gudang) > 0 ||
                    (item.original_qty && Number(item.original_qty) !== Number(item.qty) && purchasingHistories.length === 0);
                if (gList.length === 0 && hasActualGudangAdjustment) {
                    gList.push({
                        created_at: item.gudang_approved_at || null,
                        user_name: 'Gudang',
                        old_qty: item.original_qty || item.qty,
                        new_qty: item.qty,
                        stok_gudang: item.stok_gudang || 0,
                        note: item.gudang_approval_note || 'Penyesuaian stok gudang'
                    });
                }

                if (gList.length > 0) {
                    historySection.classList.remove('hidden');
                    historyList.innerHTML = gList.map(h => {
                        const dateStr = formatHistDate(h.created_at);
                        const userName = h.user_name || (h.user && (h.user.full_name || h.user.name)) || 'Gudang';
                        return `
                            <div class="bg-amber-50/70 border border-amber-200/80 rounded-xl p-3 text-xs space-y-1.5">
                                <div class="flex items-center justify-between text-amber-950">
                                    <span class="font-bold flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-amber-500 inline-block"></span>
                                        <span>${escapeHtml(userName)}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-amber-200/80 text-[10px] font-bold text-amber-900 uppercase">Gudang</span>
                                    </span>
                                    <span class="text-[11px] text-amber-800 font-mono">🕒 ${escapeHtml(dateStr)}</span>
                                </div>
                                <div class="text-slate-800 font-medium">
                                    QTY: <span class="line-through text-slate-400 font-normal">${h.old_qty ?? '-'}</span>
                                    ➔ <span class="text-blue-700 font-bold">${h.new_qty ?? '-'} Unit</span>
                                    ${h.stok_gudang ? `<span class="ml-1.5 text-emerald-700 font-semibold">(Stok Gudang: ${h.stok_gudang})</span>` : ''}
                                </div>
                                ${h.note ? `<div class="text-slate-600 bg-white/80 rounded-lg p-2 border border-amber-100 text-[11px] italic">"${escapeHtml(h.note)}"</div>` : ''}
                            </div>
                        `;
                    }).join('');
                } else {
                    historySection.classList.add('hidden');
                    historyList.innerHTML = '';
                }
            }

            // 2. Riwayat Perubahan & Deal (Purchasing) — hanya ditampilkan jika ada perubahan oleh Purchasing
            const purHistorySection = document.getElementById('detailPurchasingHistorySection');
            const purHistoryList = document.getElementById('detailPurchasingHistoryList');
            if (purHistorySection && purHistoryList) {
                if (purchasingHistories.length > 0) {
                    purHistorySection.classList.remove('hidden');
                    purHistoryList.innerHTML = purchasingHistories.map(h => {
                        const dateStr = formatHistDate(h.created_at);
                        const roleBadge = h.action === 'edit_pic' ? 'Pemesan' : (h.action === 'edit_admin' ? 'Admin' : 'Purchasing');
                        const actionLabel = h.action === 'harga_deal_purchasing' ? 'Harga Real' : 'Edit Order';
                        const userName = h.user_name || (h.user && (h.user.full_name || h.user.name)) || roleBadge;
                        const qtyChanged = h.old_qty !== undefined && h.new_qty !== undefined && Number(h.old_qty) !== Number(h.new_qty);
                        const priceChanged = h.old_price !== undefined && h.new_price !== undefined && Math.abs(Number(h.old_price) - Number(h.new_price)) >= 0.01;
                        return `
                            <div class="bg-emerald-50/70 border border-emerald-200/80 rounded-xl p-3 text-xs space-y-1.5">
                                <div class="flex items-center justify-between text-emerald-950">
                                    <span class="font-bold flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 inline-block"></span>
                                        <span>${escapeHtml(userName)}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-200/80 text-[10px] font-bold text-emerald-900 uppercase">${escapeHtml(roleBadge)} • ${escapeHtml(actionLabel)}</span>
                                    </span>
                                    <span class="text-[11px] text-emerald-800 font-mono">🕒 ${escapeHtml(dateStr)}</span>
                                </div>
                                ${qtyChanged ? `
                                <div class="text-slate-800 font-medium">
                                    QTY: <span class="line-through text-slate-400 font-normal">${h.old_qty ?? '-'}</span>
                                    ➔ <span class="text-emerald-700 font-bold">${h.new_qty ?? '-'} Unit</span>
                                </div>` : ''}
                                ${priceChanged ? `
                                <div class="text-slate-800 font-medium">
                                    Harga: <span class="line-through text-slate-400 font-normal">${formatRupiah(Number(h.old_price) || 0)}</span>
                                    ➔ <span class="text-emerald-700 font-bold">${formatRupiah(Number(h.new_price) || 0)}</span>
                                </div>` : ''}
                                ${h.note ? `<div class="text-slate-600 bg-white/80 rounded-lg p-2 border border-emerald-100 text-[11px] italic">"${escapeHtml(h.note)}"</div>` : ''}
                            </div>
                        `;
                    }).join('');
                } else {
                    purHistorySection.classList.add('hidden');
                    purHistoryList.innerHTML = '';
                }
            }

            modal.classList.remove('hidden');
            requestAnimationFrame(() => {
                card.classList.remove('scale-95', 'opacity-0');
                card.classList.add('scale-100', 'opacity-100');
            });
        }

        function closeItemDetailModal() {
            const modal = document.getElementById('itemDetailModal');
            const card = document.getElementById('itemDetailCard');
            if (!modal || !card) return;
            card.classList.remove('scale-100', 'opacity-100');
            card.classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                modal.classList.add('hidden');
            }, 150);
        }

        if (!window._itemDetailEscHandlerAttached) {
            window._itemDetailEscHandlerAttached = true;
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    closeItemDetailModal();
                }
            });
        }
    </script>
@endpush
