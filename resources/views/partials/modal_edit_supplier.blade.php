<div id="modal-edit-{{ $item->id }}" role="dialog" aria-modal="true" aria-labelledby="modal-edit-{{ $item->id }}-title" class="hidden fixed inset-0 z-50 flex items-center justify-center text-left pointer-events-none">
    <div class="bg-white w-full max-w-md rounded-xl shadow-xl z-10 overflow-hidden transform transition-all pointer-events-auto">
        <form action="/supplier/{{ $item->id }}/update" method="POST">
            @csrf
            <div class="flex justify-between items-center px-6 py-4 rounded-t-xl" style="background: linear-gradient(to right, #052659, #5482B4);">
                <h3 id="modal-edit-{{ $item->id }}-title" class="font-semibold text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-white/80 text-xl">edit</span>
                    Edit Supplier
                </h3>
                <button type="button" onclick="document.getElementById('modal-edit-{{ $item->id }}').classList.add('hidden')" class="text-white/70 hover:text-white transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="p-6 flex flex-col gap-4 text-left">
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Nama Supplier <span class="text-red-500">*</span></label>
                    <input type="text" name="nama_supplier" value="{{ $item->nama_supplier }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Contact Person</label>
                    <input type="text" name="contact_person" value="{{ $item->contact_person }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Telepon / WA</label>
                    <input type="text" name="telepon" value="{{ $item->telepon }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Email</label>
                    <input type="email" name="email" value="{{ $item->email }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm text-gray-600 mb-1">Alamat Lengkap</label>
                    <textarea name="alamat" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500">{{ $item->alamat }}</textarea>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3 bg-gray-50">
                <button type="button" onclick="document.getElementById('modal-edit-{{ $item->id }}').classList.add('hidden')" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-sm font-medium transition-colors">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 bg-[#5482B4] hover:bg-[#052659] text-white rounded-lg text-sm font-medium transition-colors">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
