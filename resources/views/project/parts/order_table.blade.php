<div class="overflow-x-auto">
    <table class="w-full text-left border-collapse text-sm">
        <thead>
            <tr class="border-b border-gray-200 bg-[#052659] text-white">
                <th class="p-3 font-semibold rounded-tl-lg">No</th>
                <th class="p-3 font-semibold">No. Order</th>
                <th class="p-3 font-semibold">Status</th>
                <th class="p-3 font-semibold">PIC</th>
                <th class="p-3 font-semibold">Harga Real</th>
                <th class="p-3 font-semibold rounded-tr-lg text-center">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tableOrders as $key => $item)
                @php
                    $hasReal = $item->grand_total_deal !== null;
                    $rowReal = $hasReal ? (float) $item->grand_total_deal : null;
                @endphp
                <tr class="border-b border-gray-100 hover:bg-gray-50">
                    <td class="p-3 text-gray-700">{{ $tableOrders->firstItem() + $key }}</td>
                    <td class="p-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <button type="button"
                                onclick="toggleProjectOrderItems({{ $item->id }})"
                                aria-expanded="false"
                                id="btn-toggle-items-{{ $item->id }}"
                                class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-slate-100 hover:bg-blue-100 text-slate-600 hover:text-[#052659] transition-colors cursor-pointer shrink-0"
                                title="Lihat daftar item ({{ $item->items->count() }} item)">
                                <span id="icon-toggle-items-{{ $item->id }}" class="material-symbols-outlined text-[18px] transition-transform duration-200">keyboard_arrow_down</span>
                            </button>
                            <a href="/order/{{ $item->id }}/show" class="text-[#5482B4] hover:text-[#052659] font-semibold hover:underline">
                                {{ $item->no_order }}
                            </a>
                            <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-slate-100 text-slate-600 tabular-nums">
                                {{ $item->items->count() }} item
                            </span>
                            @php $notice = $changeNotices[$item->id] ?? null; @endphp
                            @if ($notice)
                                <a href="/order/{{ $item->id }}/show"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-bold rounded-full bg-amber-100 text-amber-900 border border-amber-300"
                                    title="{{ $notice['count'] }} perubahan oleh {{ implode(' & ', $notice['roles']) }}{{ !empty($notice['last_note']) ? ' — '.$notice['last_note'] : '' }}">
                                    <span class="material-symbols-outlined text-xs leading-none text-amber-700">notifications_active</span>
                                    <span>Diubah {{ implode(' & ', $notice['roles']) }}</span>
                                    <span class="px-1.5 rounded-full bg-amber-500 text-white tabular-nums">{{ $notice['count'] }}</span>
                                </a>
                            @endif
                        </div>
                    </td>
                    <td class="p-3 text-gray-600">{{ $item->status }}</td>
                    <td class="p-3 text-gray-600">{{ $item->orderer->full_name ?? '-' }}</td>
                    <td class="p-3 font-medium tabular-nums whitespace-nowrap">
                        @if ($hasReal)
                            <span class="font-bold text-emerald-700">Rp {{ number_format($rowReal, 0, ',', '.') }}</span>
                        @else
                            <span class="text-slate-400">-</span>
                        @endif
                    </td>
                    <td class="p-3 text-center">
                        <a href="/order/{{ $item->id }}/show"
                            class="inline-flex items-center justify-center w-7 h-7 rounded-md bg-[#052659]/5 text-[#5482B4] hover:bg-[#052659]/10 transition-colors"
                            title="Lihat Detail">
                            <span class="material-symbols-outlined text-base">visibility</span>
                        </a>
                    </td>
                </tr>
                <tr id="project-order-items-{{ $item->id }}" class="hidden bg-slate-50/80">
                    <td colspan="6" class="px-6 py-3.5 border-b border-slate-200">
                        @if ($item->items->isEmpty())
                            <p class="text-xs text-slate-500 italic">Belum ada item pada order ini.</p>
                        @else
                            <div class="rounded-lg border border-slate-200 overflow-x-auto bg-white">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-[#162b5d] text-white">
                                            <th class="px-3 py-2 font-semibold w-10 text-center">No</th>
                                            <th class="px-3 py-2 font-semibold">Nama Item &amp; Spesifikasi</th>
                                            <th class="px-3 py-2 font-semibold">Supplier</th>
                                            <th class="px-3 py-2 font-semibold text-center w-16">Qty</th>
                                            <th class="px-3 py-2 font-semibold text-right whitespace-nowrap">Sub Total Real</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($item->items as $itemIdx => $orderItem)
                                            @php
                                                $itemHasReal = $orderItem->harga_deal !== null || $orderItem->total_deal !== null;
                                                $itemReal = $itemHasReal
                                                    ? (float) ($orderItem->total_deal ?? ((float) $orderItem->harga_deal * (int) $orderItem->qty))
                                                    : null;
                                            @endphp
                                            <tr class="hover:bg-slate-50">
                                                <td class="px-3 py-2 text-center text-slate-500">{{ $itemIdx + 1 }}</td>
                                                <td class="px-3 py-2">
                                                    <div class="font-semibold text-slate-800">{{ $orderItem->item_name }}</div>
                                                    @if ($orderItem->spesifikasi)
                                                        <div class="text-[11px] text-slate-400">{{ $orderItem->spesifikasi }}</div>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-2 text-slate-600">{{ $orderItem->supplier ?: '-' }}</td>
                                                <td class="px-3 py-2 text-center font-semibold text-slate-700 tabular-nums">{{ (int) $orderItem->qty }}</td>
                                                <td class="px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap">
                                                    @if ($itemReal !== null)
                                                        <span class="text-emerald-700">Rp {{ number_format($itemReal, 0, ',', '.') }}</span>
                                                    @else
                                                        <span class="text-slate-400">-</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="p-4 text-center text-gray-500">{{ $emptyMessage ?? 'Belum ada order untuk project ini.' }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
