@extends('layouts.app')

@section('title', 'Data User')

@section('content')
            <!-- Judul Halaman -->
            @include('partials.page_header', [
                'icon' => 'group',
                'title' => 'Data User',
                'subtitle' => 'Kelola daftar pengguna (user) di halaman ini.',
            ])

            <!-- Kotak Konten (Card) -->
            <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm">

                @include('partials.flash')

                <!-- Bagian atas tabel: Judul, Search Bar & Tombol Tambah -->
                <div class="flex flex-col md:flex-row justify-between items-center gap-4 mb-6">
                    <h2 class="text-xl font-semibold text-gray-700 w-full md:w-auto">Daftar User</h2>

                    @include('partials.search_filter', [
                        'placeholder' => 'Cari nama, username atau role...',
                        'filters' => [
                            [
                                'name' => 'filter',
                                'options' => [
                                    ['value' => 'terbaru', 'label' => 'Terbaru', 'selected' => request('filter') == 'terbaru'],
                                    ['value' => 'terlama', 'label' => 'Terlama', 'selected' => request('filter') == 'terlama'],
                                ],
                            ],
                        ],
                        'actions' => auth()->user()?->hasRole('admin')
                            ? '<button type="button" onclick="document.getElementById(\'modal-add-user\').classList.remove(\'hidden\')" class="bg-[#052659] hover:bg-[#5482B4] text-white px-4 py-2 rounded-lg text-sm font-semibold transition-all w-full md:w-auto whitespace-nowrap cursor-pointer inline-flex items-center justify-center gap-1.5 shadow-sm"><span class="material-symbols-outlined text-[18px]">person_add</span>Tambah User</button>'
                            : null,
                    ])
                </div>

                @if (auth()->user()?->hasRole('admin'))
                    <!-- Modal Tambah User -->
                    <div id="modal-add-user" role="dialog" aria-modal="true" aria-labelledby="modal-add-user-title"
                        class="hidden fixed inset-0 z-50 flex items-center justify-center text-left p-4">
                        <div class="absolute inset-0 bg-black/40 backdrop-blur-[1px]"
                            onclick="document.getElementById('modal-add-user').classList.add('hidden')">
                        </div>
                        <div class="bg-white w-full max-w-md rounded-xl shadow-xl z-10 overflow-hidden transform transition-all">
                            <form action="{{ route('user.store') }}" method="POST">
                                @csrf
                                <div class="flex justify-between items-center px-6 py-4 rounded-t-xl" style="background: linear-gradient(to right, #052659, #5482B4);">
                                    <h3 id="modal-add-user-title" class="font-semibold text-white flex items-center gap-2">
                                        <span class="material-symbols-outlined text-white/80 text-xl">person_add</span>
                                        Tambah User
                                    </h3>
                                    <button type="button" onclick="document.getElementById('modal-add-user').classList.add('hidden')" class="text-white/70 hover:text-white transition-colors cursor-pointer">
                                        <span class="material-symbols-outlined">close</span>
                                    </button>
                                </div>
                                <div class="p-6 flex flex-col gap-4 text-left">
                                    <div>
                                        <label for="add-user-nik" class="block text-sm font-medium text-gray-700 mb-1">
                                            NIK <span class="text-red-500">*</span>
                                        </label>
                                        <input type="text" id="add-user-nik" name="id_number" value="{{ old('id_number') }}" required
                                            placeholder="Contoh: 003.1.0590.13"
                                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                        <p class="text-[11px] text-gray-400 mt-1">Jika NIK terdaftar di API Karyawan, nama &amp; posisi otomatis disinkronkan.</p>
                                    </div>
                                    <div>
                                        <label for="add-user-name" class="block text-sm font-medium text-gray-700 mb-1">
                                            Nama Lengkap
                                        </label>
                                        <input type="text" id="add-user-name" name="full_name" value="{{ old('full_name') }}"
                                            placeholder="Wajib diisi jika NIK belum ada di API"
                                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label for="add-user-position" class="block text-sm font-medium text-gray-700 mb-1">
                                            Posisi <span class="text-xs text-gray-400 font-normal">(Opsional)</span>
                                        </label>
                                        <input type="text" id="add-user-position" name="position_name" value="{{ old('position_name') }}"
                                            placeholder="Contoh: Staff Purchasing"
                                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label for="add-user-branch" class="block text-sm font-medium text-gray-700 mb-1">
                                            Cabang / Perusahaan
                                        </label>
                                        <select id="add-user-branch" name="branch"
                                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                            <option value="bandung" @selected(old('branch', 'bandung') === 'bandung')>Bandung (PT. Techno Multi Utama)</option>
                                            <option value="jakarta" @selected(old('branch') === 'jakarta')>Jakarta (Selain PT. Techno Multi Utama)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1.5">
                                            Role <span class="text-red-500">*</span>
                                            <span class="text-[11px] text-gray-400 font-normal">(Bisa pilih lebih dari satu)</span>
                                        </label>
                                        @php
                                            $oldRoles = (array) old('roles', ['pic']);
                                        @endphp
                                        <div class="grid grid-cols-2 gap-2">
                                            @foreach (\App\Models\User::ROLE_LABELS as $rKey => $rLabel)
                                                <label class="flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 hover:bg-blue-50/50 text-xs font-semibold text-gray-700 cursor-pointer">
                                                    <input type="checkbox" name="roles[]" value="{{ $rKey }}"
                                                        @checked(in_array($rKey, $oldRoles, true))
                                                        class="w-4 h-4 rounded text-[#052659] focus:ring-blue-500 cursor-pointer">
                                                    <span>{{ $rLabel }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                                <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3 bg-gray-50">
                                    <button type="button"
                                        onclick="document.getElementById('modal-add-user').classList.add('hidden')"
                                        class="px-4 py-2 bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-sm font-medium transition-colors cursor-pointer">
                                        Batal
                                    </button>
                                    <button type="submit"
                                        class="px-4 py-2 bg-[#052659] hover:bg-[#5482B4] text-white rounded-lg text-sm font-medium transition-colors cursor-pointer">
                                        Simpan User
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif

                <!-- Tabel Sederhana -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-center">
                        <thead>
                            <tr class="border-b border-gray-200 bg-[#052659] text-white text-sm">
                                <th class="font-semibold rounded-tl-lg p-3">No</th>
                                <th class="p-3 font-semibold text-left">Nama Lengkap</th>
                                <th class="p-3 font-semibold">NIK</th>
                                <th class="p-3 font-semibold">Cabang</th>
                                <th class="p-3 font-semibold">Role</th>
                                @if (auth()->user()?->hasRole('admin'))
                                    <th class="p-3 font-semibold rounded-tr-lg text-center">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $key => $item)
                                <tr class="border-b border-gray-100 hover:bg-gray-50 bg-white">
                                    <td class="p-3 text-gray-700">{{ $users->firstItem() + $key }}</td>
                                    <td class="p-3 text-left">
                                        <div class="text-gray-800 font-semibold">{{ $item->full_name }}</div>
                                        @if ($item->position_name)
                                            <div class="text-xs text-gray-400">{{ $item->position_name }}</div>
                                        @endif
                                    </td>
                                    <td class="p-3 text-gray-500 font-mono text-xs">{{ $item->id_number }}</td>
                                    <td class="p-3">
                                        @php $isBandungUser = $item->branch() === 'bandung'; @endphp
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $isBandungUser ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-cyan-50 text-cyan-700 border-cyan-200' }}"
                                            title="{{ $item->company_name ?: ($isBandungUser ? 'PT. Techno Multi Utama' : 'Cabang Jakarta') }}">
                                            {{ $item->branchLabel() }}
                                        </span>
                                    </td>
                                    <td class="p-3">
                                        <div class="flex flex-wrap items-center justify-center gap-1">
                                            @foreach ($item->roleList() as $roleItem)
                                                @php
                                                    $roleBadgeClass = match ($roleItem) {
                                                        'admin' => 'bg-purple-50 text-purple-700 border-purple-200',
                                                        'purchase' => 'bg-blue-50 text-blue-700 border-blue-200',
                                                        'keuangan' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                                        'gudang' => 'bg-amber-50 text-amber-700 border-amber-200',
                                                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                                                    };
                                                @endphp
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $roleBadgeClass }}">
                                                    {{ \App\Models\User::ROLE_LABELS[$roleItem] ?? ucfirst($roleItem) }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </td>
                                    @if (auth()->user()?->hasRole('admin'))
                                        <td class="p-3 text-center flex justify-center gap-2">
                                            <button type="button"
                                                onclick="document.getElementById('modal-edit-{{ $item->id }}').classList.remove('hidden')"
                                                class="text-blue-600 hover:text-blue-800 inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-blue-50 hover:bg-blue-100 transition-colors text-xs font-semibold cursor-pointer"
                                                title="Edit User &amp; Role">
                                                <span class="material-symbols-outlined text-sm">edit</span>
                                                Edit
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach

                            @if ($users->isEmpty())
                                <tr>
                                    <td colspan="6" class="p-4 text-center text-gray-500">Belum ada data.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

                @if (auth()->user()?->hasRole('admin'))
                    @foreach ($users as $item)
                        @include('partials.modal_edit_user', compact('item'))
                    @endforeach
                @endif

                {{-- Pagination --}}
                @include('partials.pagination', ['paginator' => $users])
            </div>
@endsection
