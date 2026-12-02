<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0" /><title>Login · Purchasing</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:FILL@0;1&display=swap" rel="stylesheet">
</head>
<body class="min-h-screen bg-slate-50 flex items-center justify-center p-0 sm:p-6">
    <div class="w-full min-h-screen sm:min-h-0 sm:max-w-6xl sm:h-[680px] bg-white sm:rounded-[28px] overflow-hidden shadow-[0_24px_80px_rgba(25,40,80,.14)] grid lg:grid-cols-[1.05fr_.95fr]">
        <section class="login-bg login-grid relative hidden lg:flex flex-col justify-between p-12 xl:p-16 text-white overflow-hidden" style="background-color:#0b1736;background-image:linear-gradient(rgba(255,255,255,.055) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.055) 1px,transparent 1px),radial-gradient(circle at 15% 15%,#273f85 0,#111e4b 42%,#080f2c 100%);background-size:38px 38px,38px 38px,cover;">
            <div class="absolute -right-24 -top-24 w-80 h-80 rounded-full border-[34px] border-white/[.07]"></div><div class="absolute -left-28 -bottom-28 w-96 h-96 rounded-full border-[46px] border-white/[.05]"></div>
            <div class="relative z-10 flex items-center gap-3"><span class="flex items-center justify-center w-11 h-11 rounded-2xl bg-white/15 border border-white/20"><span class="material-symbols-outlined text-2xl">inventory_2</span></span><span class="font-extrabold tracking-[.18em] uppercase">Purchasing<span class="text-blue-300">.</span></span></div>
            <div class="relative z-10 max-w-md"><div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-white/[.09] border border-white/10 text-[11px] font-semibold text-blue-100 mb-6"><span class="w-1.5 h-1.5 rounded-full bg-emerald-300"></span> Procurement workspace</div><h1 class="text-4xl xl:text-5xl font-extrabold leading-[1.08] tracking-tight">Satu ruang kerja untuk pengadaan yang lebih terarah.</h1><p class="text-blue-100/70 text-sm leading-7 mt-6 max-w-sm">Kelola permintaan barang, alur persetujuan, supplier, dan proses operasional dalam satu platform terintegrasi.</p><div class="flex items-center gap-6 mt-9 text-xs font-semibold text-blue-100/80"><span class="flex items-center gap-2"><span class="material-symbols-outlined text-[17px] text-blue-300">verified</span>Terintegrasi</span><span class="flex items-center gap-2"><span class="material-symbols-outlined text-[17px] text-blue-300">shield</span>Aman</span></div></div>
            <p class="relative z-10 text-[10px] uppercase tracking-[.18em] text-blue-200/45">Power Supply · Internal System</p>
        </section>
        <section class="flex items-center justify-center p-6 sm:p-10 lg:p-14 relative">
            <div class="w-full max-w-md">
                <div class="lg:hidden flex items-center gap-3 mb-12"><span class="flex items-center justify-center w-10 h-10 rounded-xl bg-brand-700 text-white"><span class="material-symbols-outlined">inventory_2</span></span><span class="font-extrabold tracking-[.15em] uppercase text-brand-950">Purchasing<span class="text-brand-500">.</span></span></div>
                <div class="mb-9"><h2 class="text-3xl font-extrabold tracking-tight text-slate-900">Selamat datang kembali</h2><p class="text-sm text-slate-600 mt-2">Masuk menggunakan NIK Anda untuk melanjutkan.</p></div>
                @if (session('error')) <div class="mb-5 p-3.5 rounded-xl bg-red-50 border border-red-100 text-red-700 text-sm flex items-start gap-3"><span class="material-symbols-outlined text-[19px]">error</span><span class="font-medium">{{ session('error') }}</span></div> @endif
                @if (session('status')) <div class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 text-sm flex items-start gap-3"><span class="material-symbols-outlined text-[19px]">check_circle</span><span class="font-medium">{{ session('status') }}</span></div> @endif
                <form action="{{ url('/login') }}" method="POST" class="space-y-6">@csrf
                    <div><label class="block text-xs font-bold uppercase tracking-wide text-slate-600 mb-2">Nomor Induk Karyawan (NIK)</label><div class="relative"><span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-slate-500 text-[20px]">badge</span><input type="text" name="username" value="{{ old('username') }}" placeholder="Masukkan NIK Anda" required autofocus class="w-full pl-12 pr-4 py-3.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-900 placeholder:text-slate-500 focus:bg-white" /></div></div>
                    <label class="flex items-center gap-2.5 cursor-pointer group"><input type="checkbox" name="remember" class="w-4 h-4 rounded border-slate-300 text-brand-700 focus:ring-brand-500"><span class="text-sm text-slate-500 group-hover:text-slate-900">Ingat saya di perangkat ini</span></label>
                    <button type="submit" class="w-full flex items-center justify-center gap-2 py-3.5 rounded-xl bg-brand-900 hover:bg-brand-700 text-white text-sm font-bold shadow-lg shadow-brand-900/20 hover:-translate-y-0.5">Masuk ke sistem <span class="material-symbols-outlined text-[19px]">arrow_forward</span></button>
                </form>
                <div class="mt-9 pt-6 border-t border-slate-100 flex items-start gap-3 text-xs text-slate-600"><span class="material-symbols-outlined text-[17px]">info</span><p>Akun dikelola oleh Administrator melalui data pegawai.</p></div>
                <p class="text-center text-[10px] text-slate-600 mt-10">&copy; {{ date('Y') }} Power Supply. All rights reserved.</p>
            </div>
        </section>
    </div>
</body>
</html>
