@if ($paginator->hasPages())
<div class="mt-6 flex flex-col md:flex-row justify-between items-center gap-4">
    <nav class="flex justify-center items-center gap-2" aria-label="Pagination">
        <a class="flex w-10 h-10 justify-center items-center rounded-full border border-gray-200 bg-white text-black hover:border-gray-300 {{ $paginator->onFirstPage() ? 'opacity-50 cursor-not-allowed pointer-events-none' : '' }}"
            href="{{ $paginator->previousPageUrl() }}" title="Previous Page">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" /></svg>
        </a>

        @if ($paginator->lastPage() > 1)
            @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
                @if ($page == $paginator->currentPage())
                    <a class="hidden md:flex w-10 h-10 justify-center items-center rounded-full border border-[#5482B4] bg-[#5482B4] text-white pointer-events-none"
                        href="#" aria-current="page" title="Page {{ $page }}">{{ $page }}</a>
                @else
                    <a class="hidden md:flex w-10 h-10 justify-center items-center rounded-full border border-gray-200 bg-white text-black hover:border-gray-300"
                        href="{{ $url }}" title="Page {{ $page }}">{{ $page }}</a>
                @endif
            @endforeach
        @else
            <a class="hidden md:flex w-10 h-10 justify-center items-center rounded-full border border-[#5482B4] bg-[#5482B4] text-white pointer-events-none"
                href="#" aria-current="page" title="Page 1">1</a>
        @endif

        <a class="flex w-10 h-10 justify-center items-center rounded-full border border-gray-200 bg-white text-black hover:border-gray-300 {{ !$paginator->hasMorePages() ? 'opacity-50 cursor-not-allowed pointer-events-none' : '' }}"
            href="{{ $paginator->nextPageUrl() }}" title="Next Page">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" /></svg>
        </a>
    </nav>

    <form action="{{ url()->current() }}" method="GET" class="flex items-center gap-2">
        @foreach (request()->except('page') as $key => $value)
            @if (is_array($value))
                @foreach ($value as $v)
                    <input type="hidden" name="{{ $key }}[]" value="{{ $v }}">
                @endforeach
            @elseif (!is_null($value))
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach
        <label for="page" class="text-sm font-medium text-gray-700">Go to page:</label>
        <input type="number" name="page" id="page" min="1" max="{{ max(1, $paginator->lastPage()) }}" value="{{ $paginator->currentPage() }}"
            class="w-16 border border-gray-300 rounded-lg px-2 py-1.5 text-sm text-center focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 bg-white">
        <button type="submit" class="bg-[#5482B4] hover:bg-[#052659] text-white px-4 py-1.5 rounded-lg text-sm font-medium transition-all">Go</button>
    </form>
</div>
@endif
