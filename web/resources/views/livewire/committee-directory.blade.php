@php
    $isMajority = $view === 'D';
@endphp

<div class="min-h-screen flex flex-col">
    {{-- Institutional Header --}}
    <header class="bg-white border-b border-stone-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4 py-4">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-zinc-900 text-white flex items-center justify-center font-semibold text-sm tracking-tight">
                        120
                    </div>
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">
                            POPVOX Foundation · Institutional AI Demonstration
                        </div>
                        <h1 class="text-lg font-semibold text-zinc-900 tracking-tight leading-tight">
                            120th Congress House Committee Workbench
                        </h1>
                    </div>
                </div>

                {{-- D / R View Toggle --}}
                <div class="inline-flex items-center rounded-lg border border-stone-200 bg-stone-100 p-1">
                    <button
                        type="button"
                        wire:click="setView('D')"
                        class="px-3 py-1.5 text-xs font-semibold rounded-md transition cursor-pointer {{ $isMajority ? 'bg-blue-700 text-white shadow-xs' : 'text-zinc-600 hover:text-zinc-900' }}"
                    >
                        D · Majority (Chair)
                    </button>
                    <button
                        type="button"
                        wire:click="setView('R')"
                        class="px-3 py-1.5 text-xs font-semibold rounded-md transition cursor-pointer {{ ! $isMajority ? 'bg-red-700 text-white shadow-xs' : 'text-zinc-600 hover:text-zinc-900' }}"
                    >
                        R · Minority (Ranking Member)
                    </button>
                </div>
            </div>
        </div>
    </header>

    {{-- Gift-Rule & Architecture Notice --}}
    <div class="bg-stone-100 border-b border-stone-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-600">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                <span class="inline-flex items-center gap-1.5 font-medium text-zinc-800">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    Public Read-Only Explorer · No Login · Zero Data Retention
                </span>
                <span>Scenario branch: <code class="font-mono text-zinc-800">{{ $meta['branch'] ?? '120-organizing' }}</code></span>
            </div>
            <div>
                Default open perspective:
                <span class="font-semibold {{ $isMajority ? 'text-blue-700' : 'text-red-700' }}">
                    {{ $isMajority ? 'Democratic Majority (house + party_d)' : 'Republican Minority (house + party_r)' }}
                </span>
            </div>
        </div>
    </div>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
            <div>
                <h2 class="text-2xl font-semibold text-zinc-900 tracking-tight">Select a House Committee</h2>
                <p class="text-sm text-zinc-600 mt-1 max-w-2xl">
                    Explore any of the {{ count($committees) }} standing and select committees using real 119th Congress rosters,
                    House Rule X jurisdictions, 2026 election results, and simulated 120th organizing tools with strict House vs. party store isolation.
                </p>
            </div>
            <div class="w-full sm:w-72">
                <input
                    type="search"
                    wire:model.live.debounce.150ms="search"
                    placeholder="Filter committees (e.g. Energy, HSIF)..."
                    class="w-full rounded-lg border border-stone-300 bg-white px-3.5 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none"
                />
            </div>
        </div>

        @if ($error)
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-950">
                <div class="font-semibold">Backbone API unavailable</div>
                <p class="mt-1 text-amber-900">{{ $error }}</p>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($committees as $committee)
                    <div class="bg-white rounded-xl border border-stone-200 hover:border-stone-400 transition p-5 flex flex-col justify-between shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">
                                    {{ $committee['id'] }}
                                </span>
                                <span class="text-xs text-zinc-500">
                                    {{ $committee['subcommittee_count'] }} {{ Str::plural('subcommittee', $committee['subcommittee_count']) }}
                                </span>
                            </div>

                            <h3 class="mt-3 text-base font-semibold text-zinc-900 leading-snug">
                                <a href="{{ route('committees.show', ['committee' => $committee['id'], 'view' => $view]) }}" wire:navigate class="hover:underline">
                                    {{ $committee['name'] }}
                                </a>
                            </h3>

                            @php $seats = $committee['seats_119'] ?? []; @endphp
                            @if (($seats['total'] ?? 0) > 0)
                                <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
                                    <div class="rounded-lg bg-blue-50/70 border border-blue-100 px-2.5 py-2">
                                        <div class="font-semibold text-blue-900">D · {{ $seats['D_returning'] ?? 0 }}/{{ $seats['D'] ?? 0 }}</div>
                                        <div class="text-blue-700/80 text-[11px]">returning in 120th</div>
                                    </div>
                                    <div class="rounded-lg bg-red-50/70 border border-red-100 px-2.5 py-2">
                                        <div class="font-semibold text-red-900">R · {{ $seats['R_returning'] ?? 0 }}/{{ $seats['R'] ?? 0 }}</div>
                                        <div class="text-red-700/80 text-[11px]">returning in 120th</div>
                                    </div>
                                </div>
                            @else
                                <div class="mt-4 text-xs text-zinc-500 bg-stone-50 border border-stone-200/80 rounded-lg px-2.5 py-2">
                                    Select committee / 120th roster pending appointment
                                </div>
                            @endif
                        </div>

                        <div class="mt-5 pt-3 border-t border-stone-100 flex items-center gap-2">
                            <a
                                href="{{ route('committees.show', ['committee' => $committee['id'], 'view' => 'D']) }}"
                                wire:navigate
                                class="flex-1 text-center text-xs font-semibold px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-blue-800 hover:bg-blue-700 hover:text-white transition"
                            >
                                D Majority View
                            </a>
                            <a
                                href="{{ route('committees.show', ['committee' => $committee['id'], 'view' => 'R']) }}"
                                wire:navigate
                                class="flex-1 text-center text-xs font-semibold px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 text-red-800 hover:bg-red-700 hover:text-white transition"
                            >
                                R Minority View
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </main>
</div>
