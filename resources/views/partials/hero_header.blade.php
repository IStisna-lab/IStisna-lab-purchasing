<div class="page-hero mb-7">
    <div class="relative z-10 px-5 sm:px-7 py-5 sm:py-6 flex flex-col md:flex-row md:items-center md:justify-between gap-5">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-white/[.14] border border-white/[.16] flex items-center justify-center backdrop-blur-sm shadow-inner"><span class="material-symbols-outlined text-white text-[25px]">{{ $icon }}</span></div>
            <div><div class="text-[10px] uppercase tracking-[.16em] text-blue-200/80 font-bold mb-1">Workspace</div><h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-tight">{{ $title }}</h1><p class="text-blue-100/75 text-xs sm:text-sm mt-1">{{ $subtitle }}</p></div>
        </div>
        @if (isset($action) && $action) {!! $action !!} @endif
    </div>
</div>
