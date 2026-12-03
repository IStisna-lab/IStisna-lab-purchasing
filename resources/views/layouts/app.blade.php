<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    @if (request()->routeIs('order.create', 'order.edit', 'order.show', 'order.cekbarang.form'))
        {{-- Halaman berisi state dinamis (item, total, TomSelect) tidak disimpan di cache Turbo. --}}
        <meta name="turbo-cache-control" content="no-cache" />
    @endif
    <title>@yield('title', 'Purchasing')</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' rx='5' fill='%23122653'/%3E%3Cpath fill='%23ffffff' d='M12 3l8 4v10l-8 4-8-4V7l8-4zm0 2.2L6 8.2v7.6l6 3 6-3V8.2l-6-3zm-1 3.1l3.5 1.75-3.5 1.75-3.5-1.75L11 8.3z'/%3E%3C/svg%3E" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:FILL@0;1&display=swap" rel="stylesheet" />
    @stack('styles')
</head>
<body class="overflow-hidden">
    @include('partials.navbar')
    <div id="mobile-overlay" class="mobile-overlay hidden fixed inset-0 z-30 bg-slate-950/45 backdrop-blur-sm" onclick="window.closeSidebar && window.closeSidebar()"></div>
    <div class="pt-[64px] flex h-screen overflow-hidden">
        @include('partials.sidebar')
        <main id="app-content" class="app-main flex-1 p-4 sm:p-7 overflow-y-auto overflow-x-hidden w-full">
            @yield('content')
        </main>
    </div>
    <div id="notif-toast-container" data-turbo-permanent class="fixed bottom-5 right-5 z-[60] flex flex-col gap-2 max-w-sm w-[calc(100vw-2.5rem)] pointer-events-none"></div>
    @stack('scripts')
</body>
</html>
