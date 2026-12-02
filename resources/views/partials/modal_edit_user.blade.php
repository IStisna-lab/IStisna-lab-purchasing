<div id="modal-edit-{{ $item->id }}" role="dialog" aria-modal="true" aria-labelledby="modal-edit-{{ $item->id }}-title"
    class="hidden fixed inset-0 z-50 flex items-center justify-center text-left">
    <div class="absolute inset-0 bg-black/40"
        onclick="document.getElementById('modal-edit-{{ $item->id }}').classList.add('hidden')">
    </div>
    <div class="bg-white w-full max-w-md rounded-xl shadow-xl z-10 overflow-hidden transform transition-all">
        <form action="/user/{{ $item->id }}/update" method="POST">
            @csrf
            <div class="flex justify-between items-center px-6 py-4 rounded-t-xl" style="background: linear-gradient(to right, #052659, #5482B4);">
                <h3 id="modal-edit-{{ $item->id }}-title" class="font-semibold text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-white/80 text-xl">edit</span>
                    Edit User
                </h3>
                <button type="button" onclick="document.getElementById('modal-edit-{{ $item->id }}').classList.add('hidden')" class="text-white/70 hover:text-white transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="p-6 flex flex-col gap-4 text-left">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Nama Lengkap <span class="text-red-500">*</span>
                    </label>
                    <input type="text" name="full_name" value="{{ $item->full_name }}" required
                        class="w-full border border-gray-300 bg-white rounded-lg px-3 py-2 text-sm text-gray-800 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        NIK <span class="text-red-500">*</span>
                    </label>
                    <input type="text" name="id_number" value="{{ $item->id_number }}" required
                        class="w-full border border-gray-300 bg-white rounded-lg px-3 py-2 text-sm text-gray-800 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Posisi <span class="text-xs text-gray-400 font-normal">(Opsional)</span>
                    </label>
                    <input type="text" name="position_name" value="{{ $item->position_name }}"
                        placeholder="Posisi / jabatan"
                        class="w-full border border-gray-300 bg-white rounded-lg px-3 py-2 text-sm text-gray-800 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Cabang / Perusahaan
                    </label>
                    <select name="branch"
                        class="w-full border border-gray-300 bg-white rounded-lg px-3 py-2 text-sm text-gray-800 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                        <option value="bandung" @selected($item->branch() === 'bandung')>Bandung (PT. Techno Multi Utama)</option>
                        <option value="jakarta" @selected($item->branch() === 'jakarta')>Jakarta (Selain PT. Techno Multi Utama)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">
                        Role <span class="text-red-500">*</span>
                        <span class="text-[11px] text-gray-400 font-normal">(Bisa pilih lebih dari satu)</span>
                    </label>
                    @php
                        $itemRoles = $item->roleList();
                    @endphp
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (\App\Models\User::ROLE_LABELS as $rKey => $rLabel)
                            <label class="flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 hover:bg-blue-50/50 text-xs font-semibold text-gray-700 cursor-pointer">
                                <input type="checkbox" name="roles[]" value="{{ $rKey }}"
                                    @checked(in_array($rKey, $itemRoles, true))
                                    class="w-4 h-4 rounded text-[#052659] focus:ring-blue-500 cursor-pointer">
                                <span>{{ $rLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3 bg-gray-50">
                <button type="button"
                    onclick="document.getElementById('modal-edit-{{ $item->id }}').classList.add('hidden')"
                    class="px-4 py-2 bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-sm font-medium transition-colors">
                    Batal
                </button>
                <button type="submit"
                    class="px-4 py-2 bg-[#5482B4] hover:bg-[#052659] text-white rounded-lg text-sm font-medium transition-colors">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
