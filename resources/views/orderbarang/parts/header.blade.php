        {{-- CONTEXTUAL HEADER BAR --}}
        @php
            $headerBg = match(true) {
                !isset($order) => 'linear-gradient(135deg, #052659 0%, #5482B4 100%)',
                $order->status === 'Draft' => 'linear-gradient(135deg, #78350f 0%, #b45309 100%)',
                $order->status === 'Ditolak' => 'linear-gradient(135deg, #7f1d1d 0%, #dc2626 100%)',
                $order->status === 'Selesai' => 'linear-gradient(135deg, #064e3b 0%, #059669 100%)',
                $order->status === 'Barang Sampai' => 'linear-gradient(135deg, #0c4a6e 0%, #0284c7 100%)',
                str_starts_with($order->status, 'Menunggu Gudang') => 'linear-gradient(135deg, #312e81 0%, #4f46e5 100%)',
                str_starts_with($order->status, 'Menunggu Purchasing') => 'linear-gradient(135deg, #1e3a5f 0%, #2563eb 100%)',
                str_starts_with($order->status, 'Menunggu Keuangan') => 'linear-gradient(135deg, #4c1d95 0%, #7c3aed 100%)',
                default => 'linear-gradient(135deg, #052659 0%, #5482B4 100%)',
            };
        @endphp
        <div class="mb-6 rounded-2xl overflow-hidden shadow-sm" style="background: {{ $headerBg }};">
            <div class="px-6 py-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                {{-- Left: Back + Title --}}
                <div class="flex items-center gap-4">
                    <a href="/order"
                        class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white/15 text-white hover:bg-white/25 transition-all duration-200 backdrop-blur-sm flex-shrink-0 border border-white/15">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                        </svg>
                    </a>
                    <div>
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h1 class="text-xl font-bold text-white tracking-tight">
                                {{ isset($order) ? ($isReadOnly ? 'Detail Order' : 'Edit Order') : 'Order Baru' }}
                            </h1>
                            @if (isset($order))
                                @php
                                    $statusPill = match($order->status) {
                                        'Draft' => 'bg-white/15 text-white border-white/20',
                                        'Ditolak' => 'bg-rose-400/25 text-rose-100 border-rose-300/30',
                                        'Selesai' => 'bg-emerald-400/25 text-emerald-100 border-emerald-300/30',
                                        'Barang Sampai' => 'bg-sky-400/25 text-sky-100 border-sky-300/30',
                                        default => 'bg-white/20 text-white border-white/25',
                                    };
                                @endphp
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full border {{ $statusPill }}">
                                    <span class="w-1.5 h-1.5 rounded-full bg-current animate-pulse"></span>
                                    {{ $order->status }}
                                </span>
                            @endif
                        </div>
                        @if (isset($order))
                            <p class="text-white/75 text-sm mt-0.5 font-mono">{{ $order->no_order }}</p>
                        @endif
                    </div>
                </div>

                {{-- Right: Action Buttons (Edit/Simpan + Workflow) --}}
                <div class="flex items-center gap-2 flex-wrap">
                    @if ($isReadOnly && isset($order))
                        @php
                            $canOpenCek = (bool) $authUser?->hasRole('admin')
                                || ($authUser?->hasRole('purchase') && $authUser->matchesBranch($order->branch()))
                                || ($authUser?->hasRole('pic') && $order->ordered_by === auth()->id());
                            $canOpenSerahTerima = $canOpenCek;
                            $isOrderReadyForCek = in_array($order->status, [\App\Models\Order::STATUS_DONE, \App\Models\Order::STATUS_ARRIVED], true);
                        @endphp
                        @if ($isOrderReadyForCek && $canOpenCek && ! $order->isArrivalFullyChecked())
                            <a href="/cek-barang/{{ $order->id }}"
                                class="inline-flex items-center gap-1.5 px-4 py-2 bg-white text-[#052659] hover:bg-sky-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm">
                                <span class="material-symbols-outlined text-[17px] leading-none text-sky-600">fact_check</span>
                                Cek Kondisi Barang
                            </a>
                        @elseif ($isOrderReadyForCek && $canOpenSerahTerima && $order->isArrivalFullyChecked() && ! $order->isHandedOver())
                            <a href="/serah-terima/{{ $order->id }}"
                                class="inline-flex items-center gap-1.5 px-4 py-2 bg-white text-[#052659] hover:bg-emerald-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm">
                                <span class="material-symbols-outlined text-[17px] leading-none text-emerald-600">inventory</span>
                                Serah Terima
                            </a>
                        @endif
                        <a href="{{ route('order.print', $order->id) }}" target="_blank"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white/15 text-white hover:bg-white/25 text-sm font-semibold rounded-xl transition-all duration-200 backdrop-blur-sm border border-white/20">
                            <span class="material-symbols-outlined text-[17px] leading-none">print</span>
                            Cetak Order
                        </a>
                    @endif
                    @if ($canEditView && isset($order) && (! $authUser?->hasRole('purchase') || $authUser?->hasRole('admin')))
                        <a href="/order/{{ $order->id }}/edit"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-white/15 text-white hover:bg-white/25 text-sm font-semibold rounded-xl transition-all duration-200 backdrop-blur-sm border border-white/20">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            Edit Order
                        </a>
                    @endif

                    @if ($canEdit)
                        <button type="submit" name="action" value="draft" form="orderForm"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-800 hover:bg-gray-100 text-sm font-semibold rounded-xl transition-all duration-200 shadow-sm cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
                            </svg>
                            Simpan
                        </button>
                        @if (!isset($order))
                            <button type="button" name="action" value="submit"
                                id="btnSaveAndSendGudang" disabled
                                onclick="openWorkflowConfirmModal({ title: 'Kirim Order ke PIC Approval', message: 'Yakin ingin menyimpan dan langsung mengirim order ini ke PIC Approval?', confirmText: 'Ya, Simpan & Kirim', formId: 'orderForm', submitAction: 'submit' })"
                                title="Lengkapi dulu semua field wajib dan tambahkan minimal 1 item."
                                class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-500 hover:bg-emerald-600 text-white text-sm font-semibold rounded-xl transition-all duration-200 shadow-sm disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-emerald-500 cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                                Simpan & Kirim ke PIC Approval
                            </button>
                        @endif
                        @if (isset($order))
                            <a href="/order/{{ $order->id }}/show"
                                class="inline-flex items-center gap-1.5 px-4 py-2 text-white bg-white/15 hover:bg-white/25 text-sm font-semibold rounded-xl transition-all duration-200 backdrop-blur-sm border border-white/20">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                                Batal Edit
                            </a>
                        @endif
                        <button type="button" onclick="resetForm()"
                            class="inline-flex items-center gap-2 px-4 py-2 text-white bg-rose-500/85 hover:bg-rose-600 text-sm font-semibold rounded-xl transition-all duration-200 shadow-sm border border-rose-300/30 cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            Reset Form
                        </button>
                    @endif

                    @if (isset($order))
                        @if ($canKirimGudang)
                            <button type="button"
                                onclick="openWorkflowConfirmModal({ title: 'Kirim Order ke PIC Approval', message: 'Yakin ingin mengirim order {{ $order->no_order }} ke PIC Approval untuk disetujui?', confirmText: 'Ya, Kirim ke PIC Approval', formId: 'kirimGudangForm' })"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-white text-[#052659] hover:bg-slate-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                                Kirim ke PIC Approval
                            </button>
                        @endif

                        @if ($canActPicApproval)
                            <button type="button"
                                onclick="openWorkflowConfirmModal({ title: 'Setujui Order (PIC Approval)', message: 'Yakin ingin menyetujui order {{ $order->no_order }} dan meneruskannya ke Purchasing?', confirmText: 'Ya, Setujui & Kirim', formId: 'approvePicForm' })"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-white text-[#052659] hover:bg-slate-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                                Setuju &amp; Kirim ke Purchasing
                            </button>
                            <button type="button"
                                onclick="openWorkflowConfirmModal({ title: 'Tolak Order (PIC Approval)', message: 'Yakin ingin menolak order {{ $order->no_order }}?', confirmText: 'Ya, Tolak Order', formId: 'rejectPicForm' })"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-rose-500/85 text-white hover:bg-rose-600 text-sm font-semibold rounded-xl transition-all duration-200 shadow-sm border border-rose-300/30 cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                                Tolak
                            </button>
                        @endif

                        @if ($canActPurchase)
                            @if ($order->status === 'Menunggu Purchasing (Final)')
                                <button type="button"
                                    onclick="openWorkflowConfirmModal({ title: 'Selesaikan Order', message: 'Yakin ingin menyelesaikan order {{ $order->no_order }}?', confirmText: 'Ya, Selesaikan Order', formId: 'approvePurchasingForm' })"
                                    class="inline-flex items-center gap-2 px-4 py-2 bg-white text-[#052659] hover:bg-slate-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                    Selesaikan Order
                                </button>
                            @elseif($order->is_purchasing_approved == 0)
                                <button type="button"
                                    onclick="openWorkflowConfirmModal({ title: 'Setuju & Kirim ke Keuangan', message: 'Yakin seluruh harga real & item pada order {{ $order->no_order }} sudah sesuai dan siap dikirim ke Keuangan?', confirmText: 'Ya, Setuju & Kirim', formId: 'approvePurchasingForm' })"
                                    class="purchasing-deal-gate-btn inline-flex items-center gap-2 px-4 py-2 bg-white text-[#052659] hover:bg-slate-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                    Setuju &amp; Kirim ke Keuangan
                                </button>
                                <button type="button" onclick="openRejectOrderModal('purchasing')"
                                    class="inline-flex items-center gap-2 px-4 py-2 bg-rose-500/85 text-white hover:bg-rose-600 text-sm font-semibold rounded-xl transition-all duration-200 shadow-sm border border-rose-300/30 cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                    Tolak
                                </button>
                            @elseif($order->is_purchasing_approved == 1)
                                <button type="button"
                                    onclick="openWorkflowConfirmModal({ title: 'Kirim Order ke Keuangan', message: 'Yakin ingin mengirim order {{ $order->no_order }} ke Keuangan untuk persetujuan?', confirmText: 'Ya, Kirim ke Keuangan', formId: 'sendToFinanceForm' })"
                                    class="purchasing-deal-gate-btn inline-flex items-center gap-2 px-4 py-2 bg-white text-[#052659] hover:bg-slate-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                                    </svg>
                                    Kirim ke Keuangan
                                </button>
                            @endif
                        @endif

                        @if ($canActFinance)
                            <button type="button" onclick="openApproveFinanceModal()"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-white text-[#052659] hover:bg-slate-50 text-sm font-bold rounded-xl transition-all duration-200 shadow-sm cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                                Setuju
                            </button>
                            <button type="button" onclick="openRejectOrderModal('finance')"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-rose-500/85 text-white hover:bg-rose-600 text-sm font-semibold rounded-xl transition-all duration-200 shadow-sm border border-rose-300/30 cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                                Tidak Setuju
                            </button>
                        @endif

                    @endif
                </div>
            </div>
        </div>
