<nav id="app-navbar" data-turbo-permanent class="bg-[#0b1736] text-white px-4 sm:px-7 flex items-center justify-between shadow-[0_4px_20px_rgba(8,15,44,.18)] fixed w-full top-0 z-50 h-[64px]">
    <div class="flex items-center gap-3">
        <button type="button" class="md:hidden inline-flex items-center justify-center w-9 h-9 rounded-xl text-slate-300 hover:bg-white/10 hover:text-white" onclick="window.toggleSidebar && window.toggleSidebar()" aria-label="Buka menu">
            <span class="material-symbols-outlined">menu</span>
        </button>
        <a href="/dashboard" class="flex items-center gap-3 group">
            <span class="flex items-center justify-center w-9 h-9 rounded-xl bg-gradient-to-br from-[#7898f3] to-[#3457a6] shadow-lg shadow-blue-950/30">
                <span class="material-symbols-outlined text-[21px] text-white" style="font-variation-settings:'FILL' 1">inventory_2</span>
            </span>
            <span class="hidden sm:block text-[15px] font-extrabold tracking-[.17em] uppercase">Purchasing<span class="text-[#91aaff]">.</span></span>
        </a>
    </div>
    <div class="flex items-center gap-2 sm:gap-4">
        <div id="notif-wrapper" class="relative">
            <button type="button" id="notif-bell-btn"
                aria-label="Notifikasi" aria-expanded="false"
                class="relative inline-flex items-center justify-center w-9 h-9 rounded-xl text-slate-300 hover:bg-white/10 hover:text-white transition-colors cursor-pointer">
                <span class="material-symbols-outlined text-[22px]">notifications</span>
                <span id="notif-badge"
                    class="hidden absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold leading-[18px] text-center shadow-sm ring-2 ring-[#0b1736]">0</span>
            </button>

            <div id="notif-dropdown"
                class="hidden fixed sm:absolute inset-x-3 sm:inset-x-auto sm:right-0 top-[68px] sm:top-auto sm:mt-2.5 w-auto sm:w-96 bg-white text-slate-800 rounded-2xl shadow-2xl border border-slate-200 overflow-hidden z-50">
                <div class="px-4 py-3 bg-[#052659] text-white flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider">Notifikasi</span>
                        <span id="notif-header-count" class="hidden px-2 py-0.5 rounded-full bg-white/20 text-[11px] font-bold tabular-nums">0</span>
                    </div>
                    <button type="button" id="notif-read-all-btn"
                        class="hidden text-[11px] font-semibold text-blue-200 hover:text-white transition-colors cursor-pointer">
                        Tandai semua dibaca
                    </button>
                </div>
                <div id="notif-list" class="max-h-96 overflow-y-auto divide-y divide-slate-100">
                    <div class="px-4 py-8 text-center text-xs text-slate-400">
                        Memuat notifikasi...
                    </div>
                </div>
            </div>
        </div>

        @php
            $navUser = auth()->user();
            $loginAtRaw = session('logged_in_at');
            $loginAtLabel = $loginAtRaw
                ? \Carbon\Carbon::parse($loginAtRaw)->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB'
                : now()->timezone('Asia/Jakarta')->format('d M Y');
            $navRoleLabels = $navUser?->roleLabels() ?: 'User';
            $navPos = trim((string) ($navUser?->position_name ?? ''));
            $roleLowerList = $navUser
                ? array_map(fn (string $r) => mb_strtolower(\App\Models\User::ROLE_LABELS[$r] ?? $r), $navUser->roleList())
                : [];
            $showNavPosition = $navPos !== '' && ! in_array(mb_strtolower($navPos), $roleLowerList, true);
        @endphp
        <div class="flex items-center gap-3 pl-2 sm:pl-4 sm:border-l sm:border-white/10">
            <div class="hidden sm:block text-right">
                <div class="text-[13px] font-semibold text-white leading-tight">{{ $navUser->full_name ?? 'User' }}</div>
                <div class="text-[10px] font-medium text-slate-400 mt-1">
                    {{ $navRoleLabels }}@if($showNavPosition) · {{ $navPos }}@endif · Login {{ $loginAtLabel }}
                </div>
            </div>
            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#91aaff] to-[#4c69c1] flex items-center justify-center text-white font-bold text-sm shadow-md" title="{{ $navUser->full_name ?? 'User' }}">
                {{ strtoupper(substr($navUser->full_name ?? 'U', 0, 1)) }}
            </div>
        </div>
    </div>
</nav>
