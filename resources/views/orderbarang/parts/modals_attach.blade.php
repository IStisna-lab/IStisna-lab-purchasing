{{-- Lampiran Preview Modal --}}
        @if (!$isReadOnly || $hasAttachments)
            <div id="attachmentModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-blue-100/40" onclick="closeAttachmentModal()"></div>
                <div class="relative bg-white rounded-3xl shadow-2xl shadow-blue-900/20 border border-white/60 w-full max-w-6xl max-h-[92vh] flex flex-col overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-blue-50 bg-gradient-to-r from-white via-blue-50/60 to-white">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="w-11 h-11 rounded-xl bg-gradient-to-br from-[#5482B4] to-[#052659] text-white flex items-center justify-center shadow-lg shadow-blue-200/70 flex-shrink-0">
                                <span id="attachmentModalExt" class="text-xs font-bold uppercase"></span>
                            </span>
                            <div class="min-w-0">
                                <h3 id="attachmentModalName" class="text-sm font-bold text-gray-800 truncate"></h3>
                                <p class="text-[11px] text-gray-400 mt-0.5 flex items-center gap-2">
                                    <span id="attachmentModalSize"></span>
                                    <span class="text-blue-200">•</span>
                                    <span id="attachmentCounter" class="font-semibold text-[#5482B4]"></span>
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 flex-shrink-0">
                            <button type="button" onclick="navigateAttachment(-1)" id="attachmentPrevHeader"
                                class="hidden w-9 h-9 rounded-full border border-blue-100 bg-white text-[#052659] hover:bg-[#052659] hover:text-white transition-all duration-200 flex items-center justify-center shadow-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                                </svg>
                            </button>
                            <button type="button" onclick="navigateAttachment(1)" id="attachmentNextHeader"
                                class="hidden w-9 h-9 rounded-full border border-blue-100 bg-white text-[#052659] hover:bg-[#052659] hover:text-white transition-all duration-200 flex items-center justify-center shadow-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                                </svg>
                            </button>
                            <button type="button" onclick="closeAttachmentModal()"
                                class="w-9 h-9 rounded-full border border-blue-100 bg-white text-gray-500 hover:text-white hover:bg-[#052659] transition-all duration-200 flex items-center justify-center shadow-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div class="relative flex-1 flex items-stretch bg-gradient-to-b from-blue-50/70 to-slate-100/60 overflow-hidden">
                        <button id="attachmentPrev" type="button" onclick="navigateAttachment(-1)"
                            class="hidden absolute left-3 top-1/2 -translate-y-1/2 z-20 w-11 h-11 rounded-full bg-white/95 hover:bg-white shadow-lg shadow-blue-900/10 border border-blue-100 text-[#052659] hover:text-blue-600 flex items-center justify-center transition-all duration-200 hover:scale-105">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                            </svg>
                        </button>
                        <div id="attachmentModalBody" class="flex-1 overflow-auto p-6 flex items-center justify-center"></div>
                        <button id="attachmentNext" type="button" onclick="navigateAttachment(1)"
                            class="hidden absolute right-3 top-1/2 -translate-y-1/2 z-20 w-11 h-11 rounded-full bg-white/95 hover:bg-white shadow-lg shadow-blue-900/10 border border-blue-100 text-[#052659] hover:text-blue-600 flex items-center justify-center transition-all duration-200 hover:scale-105">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        @endif