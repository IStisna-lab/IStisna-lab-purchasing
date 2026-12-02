{{-- SEARCH & FILTER — form pencarian standar.
     Argumen: $filters (array [name => [options]]), $placeholder, $actions (HTML tambahan), $q (nama key pencarian). --}}
@php
    $filters ??= [];
    $placeholder ??= 'Cari...';
    $actions ??= null;
    $q ??= 'q';
@endphp
<form action="" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
    @foreach ($filters as $filter)
        <select name="{{ $filter['name'] }}" onchange="this.form.submit()"
            class="px-3 py-2 bg-gray-50 border border-gray-300 text-gray-700 text-sm rounded-lg sm:rounded-r-none focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 cursor-pointer">
            @foreach ($filter['options'] as $opt)
                <option value="{{ $opt['value'] }}" {{ !empty($opt['selected']) ? 'selected' : '' }}>{{ $opt['label'] }}
                </option>
            @endforeach
        </select>
    @endforeach
    <div class="flex flex-1">
        <input type="text" name="{{ $q }}" placeholder="{{ $placeholder }}" value="{{ request($q) }}"
            class="flex-1 px-4 py-2 border border-gray-300 sm:border-l-0 sm:rounded-l-none rounded-lg focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 text-sm bg-white" />
        <button type="submit"
            class="inline-flex items-center gap-2 bg-[#5482B4] hover:bg-[#052659] transition-colors text-white text-sm font-medium py-2 px-5 rounded-lg sm:rounded-l-none border border-[#5482B4]">
            <span class="hidden sm:inline">Cari</span>
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
        </button>
    </div>
    @if ($actions)
        <div class="flex flex-col md:flex-row items-stretch md:items-center gap-3 w-full md:w-auto">
            {!! $actions !!}
        </div>
    @endif
</form>
