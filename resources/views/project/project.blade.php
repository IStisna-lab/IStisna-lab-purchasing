@extends('layouts.app')

@section('title', 'Project')

@section('content')
    @include('partials.page_header', [
        'icon' => 'workspaces',
        'title' => 'Project',
        'subtitle' => 'Daftar project yang terbentuk otomatis dari order bertipe "Project".',
    ])

    <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm">
        @include('partials.flash')

        <div class="flex flex-col md:flex-row justify-between items-center gap-4 mb-6">
            <h2 class="text-xl font-semibold text-gray-700 w-full md:w-auto flex items-center gap-2">
                Daftar Project
                <span class="px-2.5 py-1 text-xs font-bold bg-blue-100 text-[#052659] rounded-full">{{ $projects->count() }} Project</span>
            </h2>

            @include('partials.search_filter', [
                'placeholder' => 'Cari nama project...',
            ])
        </div>

        @if ($projects->isEmpty())
            <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-10 text-center text-gray-500">
                <span class="material-symbols-outlined text-4xl text-gray-300">workspaces</span>
                <p class="mt-2 text-sm">Belum ada project. Project muncul otomatis dari order dengan jenis project "Project".</p>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($projects as $project)
                    <a href="{{ route('project.show', ['name' => $project->project_name]) }}"
                        class="group block rounded-xl border border-gray-200 bg-white p-5 hover:border-[#5482B4] hover:shadow-md transition-all duration-200">
                        <div class="flex items-start gap-3">
                            <div class="w-10 h-10 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-[20px]">folder_special</span>
                            </div>
                            <div class="min-w-0">
                                <h3 class="font-semibold text-gray-800 truncate group-hover:text-[#052659]">{{ $project->project_name }}</h3>
                                <p class="text-xs text-gray-500 mt-0.5">{{ $project->orders_count }} order</p>
                            </div>
                        </div>
                        @php
                            $cardEst = (float) ($project->total_est ?? 0);
                            $cardReal = (float) ($project->total_value ?? 0);
                            $cardSelisih = $cardReal - $cardEst;
                            $cardPrefix = $cardSelisih > 0 ? '+' : ($cardSelisih < 0 ? '-' : '');
                            $cardSelisihClass = $cardSelisih > 0
                                ? 'text-rose-700'
                                : ($cardSelisih < 0 ? 'text-emerald-700' : 'text-gray-600');
                        @endphp
                        <div class="mt-4 pt-4 border-t border-gray-100 space-y-1.5 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-400">Total Est.</span>
                                <span class="font-semibold text-gray-700 tabular-nums">Rp {{ number_format($cardEst, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-400">Total Real</span>
                                <span class="text-sm font-bold text-emerald-700 tabular-nums">Rp {{ number_format($cardReal, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-400">Selisih</span>
                                <span class="font-bold tabular-nums {{ $cardSelisihClass }}">{{ $cardPrefix }}Rp {{ number_format(abs($cardSelisih), 0, ',', '.') }}</span>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@endsection
