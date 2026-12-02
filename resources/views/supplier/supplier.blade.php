@extends('layouts.app')

@section('title', 'Data Supplier')

@section('content')
            <!-- Judul Halaman -->
            @include('partials.page_header', [
                'icon' => 'local_shipping',
                'title' => 'Data Supplier',
                'subtitle' => 'Kelola daftar supplier Anda di halaman ini.',
            ])

            @php
                $supplierActions = null;
                if (auth()->user()?->hasAnyRole(['admin', 'pic', 'purchase'])) {
                    $perPageOptions = collect([5, 10, 25, 50])->map(fn ($n) =>
                        '<option value="' . $n . '"' . (request('per_page', 10) == $n ? ' selected' : '') . '>' . $n . '</option>'
                    )->implode('');
                    $supplierActions = '<label for="per-page" class="text-xs text-gray-500 font-medium whitespace-nowrap ml-1">Per hal.</label>'
                        . '<select name="per_page" id="per-page" onchange="this.form.submit()" class="px-2.5 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-lg focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 cursor-pointer">' . $perPageOptions . '</select>'
                        . '<button type="button" onclick="document.getElementById(\'modal-tambah\').classList.remove(\'hidden\')" class="bg-[#5482B4] hover:bg-[#052659] text-white px-4 py-2 rounded-lg text-sm font-medium transition-all w-full md:w-auto whitespace-nowrap">+ Tambah Supplier</button>';
                }
            @endphp

            <!-- Kotak Konten (Card) -->
            <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm">

                @include('partials.flash')

                <!-- Bagian atas tabel: Judul, Search Bar & Tombol Tambah -->
                <div class="flex flex-col md:flex-row justify-between items-center gap-4 mb-6">
                    <h2 class="text-xl font-semibold text-gray-700 w-full md:w-auto flex items-center gap-2">
                        Daftar Supplier
                        <span class="px-2.5 py-1 text-xs font-bold bg-blue-100 text-[#052659] rounded-full">{{ $suppliers->total() }} Supplier</span>
                    </h2>

                    @include('partials.search_filter', [
                        'placeholder' => 'Cari supplier, kontak, alamat...',
                        'filters' => [
                            [
                                'name' => 'filter',
                                'options' => [
                                    ['value' => 'terbaru', 'label' => 'Terbaru', 'selected' => request('filter') == 'terbaru'],
                                    ['value' => 'terlama', 'label' => 'Terlama', 'selected' => request('filter') == 'terlama'],
                                    ['value' => 'nama', 'label' => 'Nama A-Z', 'selected' => request('filter') == 'nama'],
                                    ['value' => 'nama_desc', 'label' => 'Nama Z-A', 'selected' => request('filter') == 'nama_desc'],
                                ],
                            ],
                        ],
                        'actions' => $supplierActions,
                    ])
                </div>

                <!-- Modal Tambah Supplier -->
                <div id="modal-tambah" role="dialog" aria-modal="true" aria-labelledby="modal-tambah-title" class="hidden fixed inset-0 z-50 flex items-center justify-center pointer-events-none">
                    <!-- Kotak Modal -->
                    <div class="bg-white w-full max-w-md rounded-xl shadow-xl z-10 overflow-hidden transform transition-all text-left pointer-events-auto">
                        <form action="/supplier" method="POST">
                            @csrf
                            
                            <!-- Header Modal -->
                            <div class="flex justify-between items-center px-6 py-4 rounded-t-xl" style="background: linear-gradient(to right, #052659, #5482B4);">
                                <h3 id="modal-tambah-title" class="font-semibold text-white flex items-center gap-2">
                                    <span class="material-symbols-outlined text-white/80 text-xl">info</span>
                                    Tambah Supplier Baru
                                </h3>
                                <button type="button" onclick="document.getElementById('modal-tambah').classList.add('hidden')" class="text-white/70 hover:text-white transition-colors">
                                    <span class="material-symbols-outlined">close</span>
                                </button>
                            </div>
                            
                            <!-- Body Modal (Isi Form) -->
                            <div class="p-6 flex flex-col gap-4">
                                <div>
                                    <label class="block text-sm text-gray-600 mb-1">Nama Supplier <span class="text-red-500">*</span></label>
                                    <input type="text" name="nama_supplier" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>
                                <div>
                                    <label class="block text-sm text-gray-600 mb-1">Contact Person</label>
                                    <input type="text" name="contact_person" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>
                                <div>
                                    <label class="block text-sm text-gray-600 mb-1">Telepon / WA</label>
                                    <input type="text" name="telepon" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>
                                <div>
                                    <label class="block text-sm text-gray-600 mb-1">Alamat Lengkap</label>
                                    <textarea name="alamat" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"></textarea>
                                </div>
                            </div>
                            
                            <!-- Footer Modal (Tombol) -->
                            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3 bg-gray-50">
                                <button type="button" onclick="document.getElementById('modal-tambah').classList.add('hidden')" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-sm font-medium transition-colors">
                                    Batal
                                </button>
                                <button type="submit" class="px-4 py-2 bg-[#5482B4] hover:bg-[#052659] text-white rounded-lg text-sm font-medium transition-colors">
                                    Simpan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel Sederhana -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-center">
                        <thead>
                            <tr class="border-b border-gray-200 bg-[#052659] text-white text-sm">
                                <th class="p-3 font-semibold rounded-tl-lg">No</th>
                                <th class="p-3 font-semibold">Nama Supplier</th>
                                <th class="p-3 font-semibold">Contact Person</th>
                                <th class="p-3 font-semibold">Telepon / WA</th>
                                <th class="p-3 font-semibold">Email</th>
                                <th class="p-3 font-semibold">Alamat</th>
                                <th class="p-3 font-semibold rounded-tr-lg text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($suppliers as $key => $item)
                            <tr class="border-b border-gray-100 hover:bg-gray-50 bg-white">
                                <td class="p-3 text-gray-700">{{ $suppliers->firstItem() + $key }}</td>
                                <td class="p-3 text-gray-700 font-medium">{{ $item->nama_supplier }}</td>
                                <td class="p-3 text-gray-500">{{ $item->contact_person ?? '-' }}</td>
                                <td class="p-3 text-gray-500">{{ $item->telepon ?? '-' }}</td>
                                <td class="p-3 text-gray-500">{{ $item->email ?? '-' }}</td>
                                <td class="p-3 text-gray-500">{{ $item->alamat ?? '-' }}</td>
                                <td class="p-3 text-center flex justify-center gap-2">
@if (auth()->user()?->hasAnyRole(['admin', 'pic', 'purchase']))
                                        <button onclick="document.getElementById('modal-edit-{{ $item->id }}').classList.remove('hidden')"
                                            class="text-blue-500 hover:text-blue-700 flex items-center justify-center p-1 rounded-md bg-blue-50 hover:bg-blue-100 transition-colors" title="Edit">
                                            <span class="material-symbols-outlined text-sm">edit</span>
                                        </button>
                                        <form action="/supplier/{{ $item->id }}/delete" method="POST" class="m-0"
                                                onsubmit="return confirm('Hapus supplier ini? Supplier yang sudah dipakai pesanan akan otomatis nonaktif, bukan terhapus permanen.')">
                                            @csrf
                                            <button type="submit"
                                                class="text-red-500 hover:text-red-700 flex items-center justify-center p-1 rounded-md bg-red-50 hover:bg-red-100 transition-colors" title="Hapus">
                                                <span class="material-symbols-outlined text-sm">delete</span>
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-gray-300 text-xs">—</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach

                            @if($suppliers->isEmpty())
                            <tr>
                                <td colspan="7" class="p-4 text-center text-gray-500">Belum ada data.</td>
                            </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

                @if (auth()->user()?->hasAnyRole(['admin', 'pic', 'purchase']))
                    @foreach ($suppliers as $item)
                        @include('partials.modal_edit_supplier', compact('item'))
                    @endforeach
                @endif

                {{-- Pagination --}}
                @include('partials.pagination', ['paginator' => $suppliers])
            </div>
@endsection
