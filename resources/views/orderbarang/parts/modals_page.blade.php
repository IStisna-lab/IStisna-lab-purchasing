    <!-- FORM SELESAI CEK GUDANG -->
    @if (isset($order))
    <form id="finishGudangForm" method="POST" action="/order/{{ $order->id }}/finish-gudang" class="hidden">
        @csrf
    </form>

    <!-- FORM KIRIM KE GUDANG -->
    @if ($canKirimGudang)
    <form id="kirimGudangForm" method="POST" action="/order/{{ $order->id }}/submit-to-gudang" class="hidden">
        @csrf
    </form>
    @endif

    <!-- FORM APPROVE/REJECT PIC APPROVAL -->
    @if ($canActPicApproval)
    <form id="approvePicForm" method="POST" action="/order/{{ $order->id }}/pic-approve" class="hidden">
        @csrf
    </form>
    <form id="rejectPicForm" method="POST" action="/order/{{ $order->id }}/pic-reject" class="hidden">
        @csrf
    </form>
    @endif

    <!-- FORM APPROVE/REJECT PURCHASING -->
    @if ($canActPurchase)
    <form id="approvePurchasingForm" method="POST" action="/order/{{ $order->id }}/approve-purchasing" class="hidden">
        @csrf
    </form>
    <form id="rejectPurchasingForm" method="POST" action="/order/{{ $order->id }}/reject-purchasing" class="hidden">
        @csrf
        <input type="hidden" name="alasan" value="">
    </form>
    @if ($order->is_purchasing_approved == 1 && $order->status === 'Menunggu Purchasing')
    <form id="sendToFinanceForm" method="POST" action="/order/{{ $order->id }}/send-to-finance" class="hidden">
        @csrf
    </form>
    @endif
    @endif

    <!-- FORM APPROVE/REJECT FINANCE -->
    @if ($canActFinance)
    <form id="approveFinanceForm" method="POST" action="/order/{{ $order->id }}/approve-finance" class="hidden">
        @csrf
    </form>
    <form id="rejectFinanceForm" method="POST" action="/order/{{ $order->id }}/reject-finance" class="hidden">
        @csrf
        <input type="hidden" name="alasan" value="">
    </form>

    <!-- MODAL KONFIRMASI SETUJU KEUANGAN -->
    <div id="confirmApproveFinanceModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center hidden p-4" onclick="if(event.target === this) closeApproveFinanceModal()">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <div class="bg-gradient-to-r from-emerald-600 to-emerald-700 text-white px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <h3 class="font-semibold text-sm uppercase tracking-wider">Konfirmasi Persetujuan Keuangan</h3>
                </div>
                <button type="button" onclick="closeApproveFinanceModal()" class="text-white/80 hover:text-white transition-colors cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="p-6 space-y-3 text-sm text-gray-700">
                <p>Yakin ingin menyetujui order <strong class="font-mono text-[#052659]">{{ $order->no_order }}</strong>?</p>
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 flex items-center justify-between text-xs">
                    <span class="font-semibold text-emerald-900">Total Harga Real</span>
                    <span class="text-sm font-extrabold text-emerald-800 tabular-nums">
                        Rp {{ number_format((float) ($order->grand_total_deal ?? $order->grand_total ?? 0), 0, ',', '.') }}
                    </span>
                </div>
                <p class="text-xs text-gray-500">Setelah disetujui, order langsung dilanjutkan ke tahap Cek Kondisi Barang dan tidak dapat dibatalkan.</p>
            </div>
            <div class="flex items-center justify-end gap-2.5 px-6 py-4 bg-gray-50 border-t border-gray-100">
                <button type="button" onclick="closeApproveFinanceModal()"
                    class="px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg text-xs bg-white hover:bg-gray-50 transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="button" id="btnConfirmApproveFinance" onclick="confirmApproveFinance()"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs transition-colors shadow-sm cursor-pointer">
                    ✓ Ya, Setujui Order
                </button>
            </div>
        </div>
    </div>
    @endif

    @if ($canActPurchase || $canActFinance)
    <!-- MODAL TOLAK ORDER (PURCHASING / KEUANGAN) -->
    <div id="rejectOrderModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center hidden p-4" onclick="if(event.target === this) closeRejectOrderModal()">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <div class="bg-gradient-to-r from-red-500 to-red-600 text-white px-6 py-4 flex items-center justify-between">
                <h3 id="rejectOrderModalTitle" class="font-semibold text-sm">TOLAK ORDER</h3>
                <button type="button" onclick="closeRejectOrderModal()" class="text-white/80 hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="p-6 space-y-3">
                <label for="rejectOrderAlasan" class="block text-xs font-semibold text-gray-700">
                    Alasan Penolakan <span class="text-red-500">*</span>
                </label>
                <textarea id="rejectOrderAlasan" rows="3" maxlength="1000" required
                    placeholder="Tulis alasan penolakan order ini..."
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all duration-200"></textarea>
            </div>
            <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50">
                <button type="button" onclick="closeRejectOrderModal()"
                    class="px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg text-sm bg-white hover:bg-gray-50 transition-all duration-200">
                    Batal
                </button>
                <button type="button" onclick="submitRejectOrder()"
                    class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg text-sm transition-all duration-200 shadow-sm cursor-pointer">
                    Tolak Order
                </button>
            </div>
        </div>
    </div>
    @endif

    <!-- MODAL TOLAK ITEM (PURCHASING) -->
    @if ($gudangMode)
    <div id="gudangRejectModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center p-4 hidden">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <div class="bg-gradient-to-r from-red-500 to-red-600 text-white px-6 py-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-semibold text-sm">TOLAK ITEM - PURCHASING</h3>
                    <button type="button" onclick="closeGudangRejectModal()" class="text-white/80 hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>
            <div class="p-6 space-y-4">
                <p class="text-sm text-gray-600">
                    Masukkan alasan penolakan untuk item <span id="rejectItemName" class="font-semibold text-gray-900"></span>:
                </p>

                <div id="gudangAlasanRejectWrap">
                    <label for="gudangAlasanReject" class="block text-xs font-semibold text-gray-700 mb-1.5">
                        Alasan Penolakan <span class="text-red-500">*</span>
                    </label>
                    <textarea id="gudangAlasanReject" name="alasan" rows="3" required
                        placeholder="Tulis alasan penolakan item ini..."
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all duration-200"></textarea>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50">
                <button type="button" onclick="closeGudangRejectModal()"
                    class="px-4 py-2.5 border border-gray-300 text-gray-700 font-medium rounded-lg text-sm bg-white hover:bg-gray-50 transition-all duration-200">
                    Batal
                </button>
                <button type="button" onclick="submitRejectItem()"
                    class="px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg text-sm transition-all duration-200 shadow-sm">
                    Tolak Item
                </button>
            </div>
        </div>
    </div>

    @if (config('features.gudang_edit_item', false))
    <!-- MODAL EDIT ITEM KHUSUS GUDANG -->
    <div id="gudangEditItemModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-[999] flex items-center justify-center hidden p-4" onclick="if(event.target === this) closeGudangEditModal()">
        <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl overflow-hidden border border-slate-200">
            <div class="bg-gradient-to-r from-amber-600 to-orange-600 text-white px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4 text-amber-100" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="font-bold text-sm text-white leading-tight">Edit &amp; Sesuaikan Item (Gudang)</h3>
                        <p class="text-[11px] text-amber-100 font-medium truncate mt-0.5" id="gudangEditModalItemName">Nama Item</p>
                    </div>
                </div>
                <button type="button" onclick="closeGudangEditModal()" class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="p-6 space-y-4 max-h-[82vh] overflow-y-auto">
                <!-- Stok dari aplikasi inventory (read-only) -->
                <div class="bg-blue-50/80 border border-blue-200 rounded-xl px-4 py-2.5">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <svg class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                            <p class="text-xs text-blue-900 leading-snug">
                                Stok di aplikasi inventory:
                                <strong id="gudangEditInventoryStockValue" class="font-bold">-</strong>
                            </p>
                        </div>
                        <button type="button" onclick="refreshGudangEditInventoryStock()"
                            class="shrink-0 px-2.5 py-1 rounded-md bg-white border border-blue-200 text-[11px] font-semibold text-blue-700 hover:bg-blue-100/60 transition-colors cursor-pointer">
                            Ambil ulang
                        </button>
                    </div>
                    <div id="gudangEditInventorySuggestions" class="hidden mt-2 pt-2 border-t border-blue-200/70 text-[11px] space-y-1"></div>
                </div>

                <!-- Informasi Barang -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-3">
                        <div>
                            <label for="gudangEditItemName" class="block text-xs font-semibold text-slate-700 mb-1">
                                Nama Item / Brand <span class="text-red-500">*</span>
                            </label>
                            <input type="text" id="gudangEditItemName" maxlength="255" required
                                placeholder="Nama barang / brand..."
                                class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500 transition-all">
                        </div>
                        <div>
                            <label for="gudangEditSupplier" class="block text-xs font-semibold text-slate-700 mb-1">Supplier</label>
                            <textarea id="gudangEditSupplier" rows="2" maxlength="1000"
                                placeholder="Nama supplier dan/atau link produk..."
                                class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500 transition-all resize-none"></textarea>
                        </div>
                    </div>

                    <div class="flex flex-col">
                        <label for="gudangEditSpesifikasi" class="block text-xs font-semibold text-slate-700 mb-1">Spesifikasi Item</label>
                        <textarea id="gudangEditSpesifikasi" rows="5" maxlength="1000"
                            placeholder="Detail spesifikasi barang (opsional)..."
                            class="w-full flex-1 min-h-[106px] border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500 transition-all"></textarea>
                    </div>
                </div>

                <!-- Harga & Kuantitas -->
                <div class="bg-slate-50 border border-slate-200/90 rounded-xl p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-6">
                            <label for="gudangEditPrice" class="block text-xs font-semibold text-slate-700 mb-1">
                                Est. Harga Satuan (Rp) <span class="text-red-500">*</span>
                            </label>
                            <input type="number" id="gudangEditPrice" min="0" step="any" value="0"
                                oninput="calculateGudangEditTotal()"
                                class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-900 tabular-nums font-semibold focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500 transition-all">
                        </div>
                        <div class="sm:col-span-3">
                            <label for="gudangEditStokGudang" class="block text-xs font-semibold text-slate-700 mb-1">
                                Stok Gudang <span class="text-amber-600 font-normal">(Inventory)</span>
                            </label>
                            <input type="number" id="gudangEditStokGudang" min="0" value="0" readonly
                                class="w-full bg-slate-100 border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-600 tabular-nums font-semibold cursor-not-allowed">
                        </div>
                        <div class="sm:col-span-3">
                            <label for="gudangEditQty" class="block text-xs font-semibold text-slate-700 mb-1">
                                QTY Beli <span class="text-red-500">*</span>
                            </label>
                            <input type="number" id="gudangEditQty" min="1" value="1"
                                oninput="calculateGudangEditTotal()"
                                class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm tabular-nums font-bold text-blue-700 focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500 transition-all">
                        </div>
                    </div>

                    <div class="pt-2.5 border-t border-slate-200/80 flex items-center justify-between text-xs">
                        <span class="font-semibold text-slate-600">Total Estimasi (Est. Harga × QTY)</span>
                        <span id="gudangEditTotalDisplay" class="text-base font-extrabold text-amber-700 tabular-nums">Rp 0</span>
                    </div>
                </div>

                <!-- Alasan Perubahan -->
                <div>
                    <label for="gudangEditNote" class="block text-xs font-semibold text-slate-700 mb-1">
                        Alasan / Catatan Perubahan <span class="text-red-500">*</span>
                        <span class="text-slate-400 font-normal">(Tercatat pada riwayat)</span>
                    </label>
                    <textarea id="gudangEditNote" rows="2" maxlength="500" required
                        placeholder="Wajib diisi: jelaskan alasan penyesuaian..."
                        class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500 transition-all"></textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2.5 px-6 py-3.5 border-t border-slate-200 bg-slate-50">
                <button type="button" onclick="closeGudangEditModal()"
                    class="px-4 py-2 border border-slate-300 text-slate-700 font-semibold rounded-lg text-xs bg-white hover:bg-slate-100 transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="button" onclick="submitGudangEdit()"
                    class="px-5 py-2 bg-amber-600 hover:bg-amber-700 text-white font-semibold rounded-lg text-xs transition-colors shadow-sm cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </div>
    </div>
    @endif
    @endif
    @endif

    <!-- MODAL TAMBAH ITEM -->
    <div id="addItemModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center p-4 hidden">
        <div class="bg-white w-full max-w-lg rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <!-- Modal Header -->
            <div class="bg-gradient-to-r from-blue-600 to-blue-700 text-white px-6 py-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <svg id="addItemModalIcon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        <h3 id="addItemModalTitle" class="font-semibold text-sm">TAMBAH ITEM BARU</h3>
                    </div>
                    <button type="button" onclick="closeModal()" class="text-white/80 hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Modal Body -->
            <div class="p-5 sm:p-6 space-y-5 max-h-[80vh] overflow-y-auto">
                <!-- Nama Item -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Nama Item / Brand <span class="text-red-500">*</span>
                    </label>
                    <div id="modalItemNameWrap" class="relative">
                        <input type="text" id="modalItemName" autocomplete="off"
                            oninput="onModalItemNameInput()" onfocus="onModalItemNameInput()"
                            placeholder="Contoh: Kabel NYAF atau Dell OptiPlex 7080"
                            class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                        <div id="modalItemSuggestions"
                            class="hidden absolute left-0 right-0 top-full mt-1 bg-white border border-slate-200 rounded-xl shadow-lg max-h-56 overflow-y-auto z-50 divide-y divide-slate-100"></div>
                    </div>
                    <div id="modalItemInventoryHint"
                        class="hidden mt-1.5 text-[11px] text-blue-800 bg-blue-50 border border-blue-100 rounded-lg px-2.5 py-1.5"></div>
                </div>

                <!-- Supplier -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Supplier <span class="text-red-500">*</span>
                    </label>
                    <textarea id="modalSupplier" rows="2" oninput="updateSupplierPreview()"
                        placeholder="Nama supplier dan/atau link, contoh:&#10;Toko Sinar Jaya https://www.tokopedia.com/..."
                        class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 resize-y"></textarea>
                    <p class="mt-1.5 text-xs text-gray-400">
                        Bisa nama supplier, tempel link produk (Tokopedia, Shopee, dll.), atau keduanya. Link bisa diklik dan terbuka di tab baru.
                    </p>
                    <div id="modalSupplierPreview" class="hidden mt-2 text-xs bg-blue-50/60 border border-blue-100 rounded-lg px-3 py-2">
                        <span class="font-semibold text-blue-800">Pratinjau:</span>
                        <span id="modalSupplierPreviewContent" class="text-gray-700 break-all"></span>
                    </div>
                </div>

                <!-- Spesifikasi -->
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Spesifikasi <span class="text-red-500">*</span>
                    </label>
                    <textarea id="modalDescriptionAC" rows="3" placeholder="Contoh: Spesifikasi atau keterangan tambahan"
                        class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 resize-none"></textarea>
                </div>

                <!-- Harga, QTY, Satuan & Total -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Harga <span class="text-red-500">*</span>
                        </label>
                        <input type="text" inputmode="numeric" id="modalPrice" placeholder="8500000"
                            oninput="this.value = this.value.replace(/[^0-9]/g, ''); calculateModalTotal();"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            QTY <span class="text-red-500">*</span>
                        </label>
                        <input type="number" id="modalQty" min="1" value="1" placeholder="1"
                            oninput="this.value = this.value.replace(/[^0-9]/g, ''); calculateModalTotal();"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Satuan</label>
                        <input type="text" id="modalUnit" list="modalUnitOptions" maxlength="50" placeholder="pcs / meter"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                        <datalist id="modalUnitOptions">
                            <option value="pcs">
                            <option value="unit">
                            <option value="meter">
                            <option value="pack">
                            <option value="box">
                            <option value="set">
                            <option value="roll">
                            <option value="kg">
                            <option value="liter">
                        </datalist>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Total</label>
                        <div id="modalTotalDisplay"
                            class="w-full bg-blue-50 border border-blue-200 text-blue-700 text-center py-2.5 rounded-lg font-semibold text-sm">
                            Rp 0
                        </div>
                    </div>
                </div>

                <p class="text-xs text-gray-400">* Field wajib diisi</p>

                <!-- Buttons -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal()"
                        class="px-5 py-2.5 border border-gray-300 text-gray-700 font-medium rounded-lg text-sm bg-white hover:bg-gray-50 transition-all duration-200">
                        Batal
                    </button>
                    <button type="button" id="addItemModalSubmitBtn" onclick="submitModalItem()"
                        class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg text-sm transition-all duration-200 shadow-sm hover:shadow-md">
                        + Tambahkan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- FLOATING CARD DETAIL ITEM -->
    <div id="itemDetailModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-[999] flex items-center justify-center p-4 hidden transition-opacity duration-200" onclick="if(event.target === this) closeItemDetailModal()">
        <div id="itemDetailCard" class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden border border-slate-100 transform transition-all duration-200 scale-95 opacity-0">
            <!-- Header -->
            <div class="bg-gradient-to-r from-[#052659] to-[#0d1a3b] text-white px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-white/10 flex items-center justify-center">
                        <svg class="w-4 h-4 text-blue-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-sm tracking-wide text-white">Detail Item Barang</h3>
                        <p class="text-[11px] text-blue-200 font-medium" id="detailItemIndex">Item #</p>
                    </div>
                </div>
                <button type="button" onclick="closeItemDetailModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors cursor-pointer" title="Tutup">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Body -->
            <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
                <!-- Brand / Item Name -->
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Nama Barang / Brand</span>
                    <h4 id="detailItemName" class="text-lg font-bold text-slate-900 mt-0.5"></h4>
                </div>

                <!-- Grid Info: Supplier, Qty, Harga Satuan, Total -->
                <div class="grid grid-cols-2 gap-3">
                    <div class="bg-slate-50 border border-slate-100 rounded-xl p-3">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Supplier</span>
                        <span id="detailSupplier" class="text-sm font-semibold text-slate-800 mt-0.5 block break-all"></span>
                    </div>
                    <div class="bg-slate-50 border border-slate-100 rounded-xl p-3">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Jumlah (QTY)</span>
                        <span id="detailQty" class="text-sm font-bold text-slate-800 mt-0.5 block"></span>
                    </div>
                    <div id="detailPriceCard" class="bg-slate-50 border border-slate-100 rounded-xl p-3">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Estimasi Harga Satuan</span>
                        <span id="detailPrice" class="text-sm font-semibold text-slate-800 mt-0.5 block tabular-nums"></span>
                    </div>
                    <div id="detailTotalCard" class="bg-blue-50/70 border border-blue-100 rounded-xl p-3">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-blue-600 block">Total Estimasi</span>
                        <span id="detailTotal" class="text-sm font-extrabold text-blue-900 mt-0.5 block tabular-nums"></span>
                    </div>
                    <div class="bg-emerald-50/60 border border-emerald-100 rounded-xl p-3">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 block flex items-center justify-between">
                            <span>Harga Real Satuan</span>
                            <span class="text-[9px] bg-emerald-100 text-emerald-800 px-1.5 py-0.5 rounded font-bold">Purchasing</span>
                        </span>
                        <span id="detailHargaDeal" class="text-sm font-bold text-emerald-800 mt-0.5 block tabular-nums">-</span>
                    </div>
                    <div class="bg-emerald-50/80 border border-emerald-200 rounded-xl p-3">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-800 block">Total Real</span>
                        <span id="detailTotalDeal" class="text-sm font-extrabold text-emerald-950 mt-0.5 block tabular-nums">-</span>
                    </div>
                </div>

                <!-- Spesifikasi -->
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-1">Spesifikasi Lengkap</span>
                    <div id="detailSpesifikasi" class="text-xs text-slate-700 bg-slate-50 border border-slate-200/80 rounded-xl p-3.5 whitespace-pre-line leading-relaxed font-mono">
                    </div>
                </div>

                <!-- Status Gudang & Catatan Pengecekan -->
                <div id="detailGudangSection" class="border-t border-slate-100 pt-3 space-y-2 hidden">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Pengecekan Gudang</span>
                    <div id="detailGudangStatus" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold"></div>
                    <div id="detailGudangNoteWrapper" class="text-xs text-slate-600 bg-amber-50/60 border border-amber-200/60 rounded-lg p-2.5 hidden">
                        <span class="font-semibold text-amber-800">Catatan Gudang:</span>
                        <span id="detailGudangNote" class="text-slate-700 ml-1"></span>
                    </div>
                </div>

                <!-- Hasil Cek Fisik (jika ada) -->
                <div id="detailCekFisikSection" class="border-t border-slate-100 pt-3 space-y-2 hidden">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Hasil Cek Kondisi Fisik</span>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <div class="bg-slate-50 border border-slate-200/70 rounded-lg p-2 text-center">
                            <span class="text-[10px] text-slate-400 block font-medium">PIC</span>
                            <span id="detailKondisiPemesan" class="font-bold text-slate-700 mt-0.5 block"></span>
                        </div>
                        <div class="bg-slate-50 border border-slate-200/70 rounded-lg p-2 text-center">
                            <span class="text-[10px] text-slate-400 block font-medium">Purchasing</span>
                            <span id="detailKondisiPurchasing" class="font-bold text-slate-700 mt-0.5 block"></span>
                        </div>
                    </div>
                </div>

                <!-- Riwayat Penyesuaian & Perubahan (Gudang) -->
                <div id="detailHistorySection" class="border-t border-slate-100 pt-3 space-y-2 hidden">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700 block">Riwayat Penyesuaian Gudang</span>
                    <div id="detailHistoryList" class="space-y-2">
                        <!-- Diisi via JavaScript -->
                    </div>
                </div>

                <!-- Riwayat Perubahan & Harga Real (Purchasing) -->
                <div id="detailPurchasingHistorySection" class="border-t border-slate-100 pt-3 space-y-2 hidden">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 block">Riwayat Perubahan &amp; Harga Real Purchasing</span>
                    <div id="detailPurchasingHistoryList" class="space-y-2">
                        <!-- Diisi via JavaScript -->
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="flex items-center justify-end px-6 py-3.5 bg-slate-50 border-t border-slate-100">
                <button type="button" onclick="closeItemDetailModal()"
                    class="px-5 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold rounded-lg text-xs transition-colors cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL KONFIRMASI AKSI WORKFLOW (KIRIM / SELESAIKAN) -->
    <div id="confirmWorkflowActionModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center hidden p-4" onclick="if(event.target === this) closeWorkflowConfirmModal()">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <div class="bg-gradient-to-r from-[#052659] to-[#1e3a8a] text-white px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[20px] text-blue-200">help</span>
                    <h3 id="confirmWorkflowTitle" class="font-semibold text-sm uppercase tracking-wider">Konfirmasi Pengiriman</h3>
                </div>
                <button type="button" onclick="closeWorkflowConfirmModal()" class="text-white/80 hover:text-white transition-colors cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="p-6 space-y-2.5 text-sm text-gray-700">
                <p id="confirmWorkflowMessage" class="leading-relaxed">Yakin ingin melanjutkan tindakan ini?</p>
                <p class="text-xs text-gray-500">Pastikan seluruh data item, jumlah, dan harga sudah diperiksa sebelum dikirim.</p>
            </div>
            <div class="flex items-center justify-end gap-2.5 px-6 py-4 bg-gray-50 border-t border-gray-100">
                <button type="button" onclick="closeWorkflowConfirmModal()"
                    class="px-4 py-2 border border-gray-300 text-gray-700 font-medium rounded-lg text-xs bg-white hover:bg-gray-50 transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="button" id="confirmWorkflowSubmitBtn" onclick="executeWorkflowConfirm()"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs transition-colors shadow-sm cursor-pointer">
                    Ya, Lanjutkan
                </button>
            </div>
        </div>
    </div>

    @if ($gudangMode)
    <!-- MODAL EDIT & SETUJUI ITEM (PURCHASING & ADMIN) -->
    <div id="purchasingHargaDealModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[999] flex items-center justify-center hidden p-4" onclick="if(event.target === this) closeHargaDealModal()">
        <div class="bg-white w-full max-w-lg rounded-2xl shadow-xl overflow-hidden border border-gray-100">
            <!-- Modal Header -->
            <div class="bg-gradient-to-r from-blue-600 to-blue-700 text-white px-6 py-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        <h3 class="font-semibold text-sm uppercase tracking-wider">EDIT &amp; SETUJUI ITEM</h3>
                    </div>
                    <button type="button" onclick="closeHargaDealModal()" class="text-white/80 hover:text-white transition-colors cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Modal Body -->
            <div class="p-6 space-y-4 max-h-[80vh] overflow-y-auto">
                <!-- Nama Item -->
                <div>
                    <label for="dealInputItemName" class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Nama Item / Brand <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="dealInputItemName" maxlength="255" placeholder="Nama item atau brand"
                        class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                    <!-- Stok dari aplikasi inventory (read-only) -->
                    <div class="mt-2 bg-blue-50 border border-blue-100 rounded-lg px-3 py-2 text-xs text-blue-900">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-start gap-2 min-w-0">
                                <svg class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                </svg>
                                <p class="leading-snug">
                                    Stok inventory:
                                    <strong id="dealInventoryStockValue" class="font-bold">-</strong>
                                </p>
                            </div>
                            <button type="button" onclick="refreshDealInventoryStock()"
                                class="shrink-0 text-[11px] font-semibold text-blue-700 hover:text-blue-900 underline decoration-dotted cursor-pointer">
                                Ambil ulang
                            </button>
                        </div>
                        <div id="dealInventorySuggestions" class="hidden mt-1.5 pt-1.5 border-t border-blue-200/70 text-[11px] space-y-1"></div>
                    </div>
                </div>

                <!-- Supplier -->
                <div>
                    <label for="dealInputSupplier" class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Supplier
                    </label>
                    <textarea id="dealInputSupplier" rows="2" maxlength="1000" oninput="updateDealSupplierPreview()"
                        placeholder="Nama supplier dan/atau link, contoh:&#10;Toko Sinar Jaya https://www.tokopedia.com/..."
                        class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 resize-y"></textarea>
                    <p class="mt-1.5 text-xs text-gray-400">
                        Bisa nama supplier, tempel link produk (Tokopedia, Shopee, dll.), atau keduanya. Link bisa diklik dan terbuka di tab baru.
                    </p>
                    <div id="dealSupplierPreview" class="hidden mt-2 text-xs bg-blue-50/60 border border-blue-100 rounded-lg px-3 py-2">
                        <span class="font-semibold text-blue-800">Pratinjau:</span>
                        <span id="dealSupplierPreviewContent" class="text-gray-700 break-all"></span>
                    </div>
                </div>

                <!-- Spesifikasi -->
                <div>
                    <label for="dealInputSpesifikasi" class="block text-sm font-semibold text-gray-700 mb-1.5">
                        Spesifikasi
                    </label>
                    <textarea id="dealInputSpesifikasi" rows="2" maxlength="1000" placeholder="Contoh: Spesifikasi atau keterangan tambahan"
                        class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 resize-none"></textarea>
                </div>

                <!-- Stok Inventory (Read-only) & QTY -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="dealStokGudangInput" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Stok Inventory
                        </label>
                        <input type="number" id="dealStokGudangInput" min="0" value="0" readonly tabindex="-1"
                            class="w-full border border-gray-200 bg-gray-100 text-gray-600 cursor-not-allowed rounded-lg px-3.5 py-2.5 text-sm font-semibold">
                        <p class="mt-1 text-[11px] text-gray-400">Otomatis dari inventory (read-only)</p>
                    </div>
                    <div>
                        <label for="dealBuyQtyInput" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            QTY <span class="text-red-500">*</span>
                        </label>
                        <input type="number" id="dealBuyQtyInput" min="1" value="1" placeholder="1"
                            oninput="this.value = this.value.replace(/[^0-9]/g, ''); onDealQtyInput();"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm font-semibold text-gray-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                        <p class="mt-1 text-[11px] text-gray-400">Diajukan: <span id="dealModalQty" class="font-medium text-gray-600">1 Unit</span></p>
                    </div>
                </div>

                <!-- Harga Real & Total Real -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="dealInputHarga" class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Harga Real <span class="text-red-500">*</span>
                        </label>
                        <input type="text" inputmode="numeric" id="dealInputHarga" placeholder="15000000"
                            oninput="this.value = this.value.replace(/[^0-9]/g, ''); onDealInputPriceChange();"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm font-semibold text-emerald-800 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                        <p class="mt-1 text-[11px] text-gray-400">Est: <span id="dealModalEstPrice" class="font-medium text-gray-600">Rp 0</span></p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Total Real</label>
                        <div id="dealModalTotalPreview"
                            class="w-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-center py-2.5 rounded-lg font-semibold text-sm tabular-nums">
                            Rp 0
                        </div>
                    </div>
                </div>

                <!-- Catatan Penyesuaian (Opsional) -->
                <div>
                    <label for="dealAdjustNoteInput" class="block text-xs font-semibold text-gray-600 mb-1">
                        Catatan Perubahan <span class="text-gray-400 font-normal">(Opsional, tercatat di riwayat)</span>
                    </label>
                    <textarea id="dealAdjustNoteInput" rows="3" maxlength="1000"
                        placeholder="Catatan penyesuaian QTY / supplier / item (opsional)"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-xs focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 resize-y"></textarea>
                </div>

                <p class="text-xs text-gray-400">* Field wajib diisi</p>

                <!-- Buttons -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeHargaDealModal()"
                        class="px-5 py-2.5 border border-gray-300 text-gray-700 font-medium rounded-lg text-sm bg-white hover:bg-gray-50 transition-all duration-200 cursor-pointer">
                        Batal
                    </button>
                    <button type="button" id="btnSubmitHargaDeal" onclick="submitHargaDeal()"
                        class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-medium rounded-lg text-sm transition-all duration-200 shadow-sm hover:shadow-md cursor-pointer">
                        ✓ Simpan &amp; Setujui Item
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
