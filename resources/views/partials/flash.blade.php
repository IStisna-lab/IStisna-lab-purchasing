{{-- Notifikasi sukses / error / validasi.
     data-turbo-temporary: jangan simpan notifikasi di snapshot cache Turbo agar
     tidak muncul lagi saat tombol back/forward ditekan. --}}
@if (session('success'))
    <div data-turbo-temporary class="mb-4 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-medium flex items-start gap-3" role="alert">
        <span class="material-symbols-outlined text-emerald-500 text-[20px] mt-0.5">check_circle</span>
        <span>{{ session('success') }}</span>
    </div>
@elseif (session('warning'))
    <div data-turbo-temporary class="mb-4 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-medium flex items-start gap-3" role="alert">
        <span class="material-symbols-outlined text-amber-500 text-[20px] mt-0.5">warning</span>
        <span>{{ session('warning') }}</span>
    </div>
@elseif (session('error'))
    <div data-turbo-temporary class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium flex items-start gap-3" role="alert">
        <span class="material-symbols-outlined text-red-500 text-[20px] mt-0.5">error</span>
        <span>{{ session('error') }}</span>
    </div>
@endif

@if ($errors->any())
    <div data-turbo-temporary class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium flex items-start gap-3" role="alert">
        <span class="material-symbols-outlined text-red-500 text-[20px] mt-0.5">warning</span>
        <div>
            <p class="font-semibold mb-1">Periksa kembali data berikut:</p>
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
