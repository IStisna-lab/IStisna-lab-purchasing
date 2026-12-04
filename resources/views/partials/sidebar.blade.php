@php $authUser = auth()->user(); @endphp
<aside id="app-sidebar" data-turbo-permanent class="desktop-sidebar w-[264px] flex flex-col justify-between h-full flex-shrink-0 bg-[#0d1a3b] border-r border-white/[.06]">
    <div class="flex-1 px-3 pt-6 pb-2 overflow-y-auto sidebar-scroll">
        <div class="px-3 mb-3 text-[10px] font-bold tracking-[.16em] uppercase text-slate-500">Menu utama</div>
        <nav class="flex flex-col gap-1">
            <a href="/dashboard" class="sidebar-item sidebar-animate {{ request()->is('dashboard') ? 'active' : '' }}"><span class="icon-badge bg-blue-400/10"><span class="material-symbols-outlined text-[19px] text-blue-300">dashboard</span></span><span>Dashboard</span></a>
            <a href="/order" class="sidebar-item sidebar-animate {{ request()->is('order*') ? 'active' : '' }}"><span class="icon-badge bg-indigo-400/10"><span class="material-symbols-outlined text-[19px] text-indigo-300">edit_document</span></span><span>Order Barang</span></a>
            @if ($authUser?->hasAnyRole(['admin', 'pic', 'purchase', 'gudang', 'keuangan']))
                <a href="/cek-barang" class="sidebar-item sidebar-animate {{ request()->is('cek-barang*') ? 'active' : '' }}"><span class="icon-badge bg-violet-400/10"><span class="material-symbols-outlined text-[19px] text-violet-300">inventory_2</span></span><span>Cek Kondisi</span></a>
            @endif
            @if ($authUser?->hasAnyRole(['admin', 'purchase', 'pic', 'gudang', 'keuangan']))
                <a href="/serah-terima" class="sidebar-item sidebar-animate {{ request()->is('serah-terima*') ? 'active' : '' }}"><span class="icon-badge bg-amber-400/10"><span class="material-symbols-outlined text-[19px] text-amber-300">assignment</span></span><span>Serah Terima</span></a>
            @endif
            <a href="/project" class="sidebar-item sidebar-animate {{ request()->is('project*') ? 'active' : '' }}"><span class="icon-badge bg-teal-400/10"><span class="material-symbols-outlined text-[19px] text-teal-300">workspaces</span></span><span>Project</span></a>
            <div class="sidebar-separator my-3"></div>
            @if ($authUser?->hasAnyRole(['admin', 'purchase']))
                <div class="sidebar-animate">
                    <div class="px-3 mb-3 text-[10px] font-bold tracking-[.16em] uppercase text-slate-500">{{ $authUser?->hasRole('admin') ? 'Administrator' : 'Master Data' }}</div>
                    <button onclick="toggleMasterData()" class="sidebar-item w-full justify-between cursor-pointer">
                        <span class="flex items-center gap-3"><span class="icon-badge bg-yellow-400/10"><span class="material-symbols-outlined text-[19px] text-yellow-300">folder_open</span></span>Master Data</span>
                        <span id="master-chevron" class="material-symbols-outlined text-[18px] text-slate-500 dropdown-chevron">keyboard_arrow_down</span>
                    </button>
                    <div id="submenu-master" class="sidebar-dropdown-content mt-1 {{ request()->is('user*') || request()->is('custom-items*') || request()->is('supplier*') ? 'open' : '' }}">
                        @if ($authUser?->hasRole('admin'))
                            <a href="/user" class="sidebar-sub-item {{ request()->is('user*') ? 'active' : '' }}"><span class="inline-block w-1.5 h-1.5 rounded-full bg-current mr-2.5 align-middle"></span>Data User</a>
                            <a href="/custom-items" class="sidebar-sub-item {{ request()->is('custom-items*') ? 'active' : '' }}"><span class="inline-block w-1.5 h-1.5 rounded-full bg-current mr-2.5 align-middle"></span>Barang Manual</a>
                        @endif
                        <a href="/supplier" class="sidebar-sub-item {{ request()->is('supplier*') ? 'active' : '' }}"><span class="inline-block w-1.5 h-1.5 rounded-full bg-current mr-2.5 align-middle"></span>Data Supplier</a>
                    </div>
                </div>
            @endif
        </nav>
    </div>
    <div class="px-4 pb-5 pt-4 border-t border-white/[.06]">
        <div class="flex items-center gap-3 px-2 mb-4">
            <div class="w-8 h-8 rounded-lg bg-white/[.08] flex items-center justify-center text-xs font-bold text-slate-300">{{ strtoupper(substr($authUser->full_name ?? 'U', 0, 1)) }}</div>
            <div class="min-w-0"><div class="text-xs font-semibold text-slate-200 truncate">{{ $authUser->full_name ?? 'User' }}</div><div class="text-[10px] text-slate-500">{{ $authUser?->roleLabels() ?: 'User' }}</div></div>
        </div>
        <form action="{{ route('logout') }}" method="POST" id="logout-form">@csrf<button type="button" onclick="if(confirm('Yakin ingin logout?')) document.getElementById('logout-form').submit();" class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-red-300 bg-red-400/[.08] border border-red-300/10 hover:bg-red-400/[.16] font-semibold text-xs"><span class="material-symbols-outlined text-[18px]">logout</span>Keluar dari sistem</button></form>
        <div class="text-center text-[9px] text-slate-600 font-medium tracking-[.15em] mt-4">PURCHASING · v2.0.0</div>
    </div>
</aside>
