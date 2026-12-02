@extends('layouts.app')

@section('title', 'Barang Manual')

@section('content')
    @include('partials.hero_header', [
        'icon' => 'inventory',
        'title' => 'Barang Manual',
        'subtitle' => 'Kelola daftar barang hasil input manual untuk autocomplete form order',
    ])

    @include('partials.flash')

    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm mb-5">
        @include('partials.search_filter', [
            'placeholder' => 'Cari nama barang, supplier, spesifikasi...',
        ])
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if ($items->isEmpty())
            <div class="p-14 text-center">
                <span class="material-symbols-outlined text-5xl text-gray-300 mb-3 block">inventory</span>
                <p class="text-sm text-gray-400">Belum ada barang manual yang tercatat.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Nama Barang</th>
                            <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Supplier Terakhir</th>
                            <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Spesifikasi</th>
                            <th class="px-5 py-3.5 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider">Est. Harga</th>
                            <th class="px-5 py-3.5 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">Dipakai</th>
                            <th class="px-5 py-3.5 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider w-40">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($items as $item)
                            <tr class="hover:bg-gray-50/70 transition-colors">
                                <td class="px-5 py-3.5 font-semibold text-gray-800">{{ $item->name }}</td>
                                <td class="px-5 py-3.5 text-gray-600 max-w-[200px] truncate">{{ $item->last_supplier ?: '-' }}</td>
                                <td class="px-5 py-3.5 text-gray-500 max-w-[240px] truncate">{{ $item->last_spesifikasi ?: '-' }}</td>
                                <td class="px-5 py-3.5 text-right tabular-nums text-gray-700 font-medium">
                                    {{ $item->last_price !== null ? 'Rp ' . number_format((float) $item->last_price, 0, ',', '.') : '-' }}
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-violet-50 text-violet-700 border border-violet-200 tabular-nums">
                                        {{ $item->usage_count }}x
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                            onclick='openEditCustomItemModal(@json($item))'
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 cursor-pointer">
                                            <span class="material-symbols-outlined text-[15px]">edit</span>
                                            Edit
                                        </button>
                                        <form action="{{ route('custom-items.destroy', $item->id) }}" method="POST"
                                            onsubmit="return confirm('Hapus barang manual ini dari daftar autocomplete?');">
                                            @csrf
                                            <button type="submit"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 cursor-pointer">
                                                <span class="material-symbols-outlined text-[15px]">delete</span>
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($items->hasPages())
                <div class="px-5 py-4 border-t border-gray-100">
                    {{ $items->links() }}
                </div>
            @endif
        @endif
    </div>

    {{-- Modal Edit Barang Manual --}}
    <div id="editCustomItemModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden">
            <div class="px-6 py-4 bg-[#052659] text-white flex items-center justify-between">
                <h3 class="text-sm font-bold uppercase tracking-wider">Edit Barang Manual</h3>
                <button type="button" onclick="closeEditCustomItemModal()" class="text-white/70 hover:text-white cursor-pointer">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <form id="editCustomItemForm" method="POST" class="p-6 space-y-4">
                @csrf
                <div>
                    <label for="editCustomName" class="block text-xs font-semibold text-gray-600 mb-1">Nama Barang</label>
                    <input type="text" name="name" id="editCustomName" required maxlength="255"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label for="editCustomSupplier" class="block text-xs font-semibold text-gray-600 mb-1">Supplier Terakhir</label>
                    <input type="text" name="last_supplier" id="editCustomSupplier" maxlength="500"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label for="editCustomSpecs" class="block text-xs font-semibold text-gray-600 mb-1">Spesifikasi</label>
                    <input type="text" name="last_spesifikasi" id="editCustomSpecs" maxlength="500"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label for="editCustomPrice" class="block text-xs font-semibold text-gray-600 mb-1">Estimasi Harga (Rp)</label>
                    <input type="number" name="last_price" id="editCustomPrice" min="0" step="1"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeEditCustomItemModal()"
                        class="px-4 py-2 rounded-lg text-xs font-semibold bg-gray-100 text-gray-700 hover:bg-gray-200 cursor-pointer">
                        Batal
                    </button>
                    <button type="submit"
                        class="px-4 py-2 rounded-lg text-xs font-semibold bg-[#052659] text-white hover:bg-blue-900 cursor-pointer">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openEditCustomItemModal(item) {
            const modal = document.getElementById('editCustomItemModal');
            const form = document.getElementById('editCustomItemForm');
            form.action = '/custom-items/' + item.id + '/update';
            document.getElementById('editCustomName').value = item.name || '';
            document.getElementById('editCustomSupplier').value = item.last_supplier || '';
            document.getElementById('editCustomSpecs').value = item.last_spesifikasi || '';
            document.getElementById('editCustomPrice').value = item.last_price !== null ? Math.round(item.last_price) : '';
            modal.classList.remove('hidden');
        }

        function closeEditCustomItemModal() {
            document.getElementById('editCustomItemModal').classList.add('hidden');
        }
    </script>
@endsection
