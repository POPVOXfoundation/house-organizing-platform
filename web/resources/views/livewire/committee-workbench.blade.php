<div class="min-h-screen flex flex-col">
    {{-- Top Institutional Bar --}}
    <header class="bg-white border-b border-stone-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4 py-3.5">
                {{-- Brand & Committee Switcher --}}
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('committees.index', ['view' => $view]) }}" wire:navigate class="flex items-center gap-2.5 group">
                        <div class="w-8 h-8 rounded-lg bg-zinc-900 text-white flex items-center justify-center font-semibold text-xs tracking-tight">
                            120
                        </div>
                        <div class="hidden sm:block">
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-zinc-500">
                                POPVOX Foundation · Institutional AI
                            </div>
                            <div class="text-sm font-semibold text-zinc-900 group-hover:underline leading-tight">
                                Committee Workbench
                            </div>
                        </div>
                    </a>

                    <span class="text-stone-300 hidden sm:inline">/</span>

                    {{-- Quick Committee Selector (all 23 committees) --}}
                    @if (! empty($allCommittees))
                        <div class="flex items-center gap-2">
                            <label for="committee-switcher" class="sr-only">Switch Committee</label>
                            <select
                                id="committee-switcher"
                                wire:change="switchCommittee($event.target.value)"
                                class="max-w-[260px] sm:max-w-[340px] rounded-lg border border-stone-300 bg-stone-50 px-3 py-1.5 text-sm font-medium text-zinc-900 focus:border-zinc-900 focus:bg-white focus:outline-none cursor-pointer"
                            >
                                @foreach ($allCommittees as $c)
                                    <option value="{{ $c['id'] }}" @selected($c['id'] === $committeeId)>
                                        {{ $c['id'] }} — {{ $c['name'] }}
                                    </option>
                                @endforeach
                            </select>
                            <a
                                href="{{ route('committees.index', ['view' => $view]) }}"
                                wire:navigate
                                class="hidden md:inline-flex items-center px-2.5 py-1.5 rounded-lg border border-stone-200 text-xs font-medium text-zinc-600 hover:bg-stone-100 hover:text-zinc-900 transition"
                            >
                                All {{ count($allCommittees) }}
                            </a>
                        </div>
                    @endif
                </div>

                {{-- D / R Majority-Minority View Switcher --}}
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

    @if ($error || ! $workbench)
        <main class="max-w-4xl mx-auto px-4 py-12 w-full">
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-6 text-sm text-amber-950">
                <h2 class="font-semibold text-base">Unable to load committee workbench</h2>
                <p class="mt-2">{{ $error ?? 'No committee data returned from the backbone API.' }}</p>
                <a href="{{ route('committees.index') }}" wire:navigate class="inline-block mt-4 text-xs font-semibold underline">
                    Return to Committee Directory
                </a>
            </div>
        </main>
    @else
        @php
            $committee = $workbench['committee'];
            $perspective = $workbench['perspective'];
            $roster = $workbench['roster'];
            $oversight = $workbench['oversight'];
            $hearings = $workbench['hearings'];
            $witnesses = $workbench['witnesses'];
            $kb = $workbench['knowledge_base'];
            $verify = $workbench['ledger_verification'];

            $oversightCount = count($oversight['regulations'])
                + count($oversight['court_cases'])
                + count($oversight['reports_due'])
                + count($oversight['gao_reports'])
                + count($oversight['crs_reports'] ?? [])
                + count($oversight['cbo_reports'] ?? [])
                + count($oversight['letters']['committee'])
                + count($oversight['letters']['party']);

            $hearingCount = count($hearings['published']) + count($hearings['party_drafts']);
            $kbCount = count($kb['institutional']) + count($kb['party_memos']);
        @endphp

        {{-- Store Isolation & Provenance Trust Strip --}}
        <div class="{{ $isMajority ? 'bg-blue-950 text-blue-50' : 'bg-red-950 text-red-50' }} border-b border-black/10">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span class="font-semibold tracking-wide uppercase text-[11px] px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-800 text-blue-100' : 'bg-red-800 text-red-100' }}">
                        {{ $perspective['role_label'] }}
                    </span>
                    <span class="opacity-90">
                        Public Read-Only Explorer · No Login · Zero Data Retention
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 font-mono text-[11px]">
                    <span>
                        Stores: <strong>house</strong> + <strong>{{ $perspective['party_store'] }}</strong>
                        <span class="opacity-70">({{ $perspective['inaccessible_store'] }} excluded)</span>
                    </span>
                    @if (($verify['house']['ok'] ?? false) && ($verify['party']['ok'] ?? false))
                        <span class="inline-flex items-center gap-1 text-emerald-300">
                            <span>●</span>
                            Ledger verified ({{ $verify['house']['checked'] }} house · {{ $verify['party']['checked'] }} {{ $perspective['party_store'] }})
                        </span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Committee Hero Banner + Navigation Tabs --}}
        <section class="bg-white border-b border-stone-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pb-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">
                                {{ $committee['id'] }}
                            </span>
                            <span class="text-xs text-zinc-500 capitalize">
                                {{ str_replace('_', ' ', $committee['kind']) }} Committee · 120th Congress Scenario
                            </span>
                            @if (! empty($committee['url']))
                                <a href="{{ $committee['url'] }}" target="_blank" rel="noopener" class="text-xs text-zinc-500 hover:text-zinc-900 underline">
                                    Official House Site ↗
                                </a>
                            @endif
                        </div>
                        <h1 class="mt-2 text-2xl sm:text-3xl font-semibold text-zinc-900 tracking-tight">
                            {{ $committee['name'] }}
                        </h1>
                        <p class="mt-2 text-sm text-zinc-600 max-w-3xl leading-relaxed">
                            {{ $perspective['authority_summary'] }}
                        </p>
                    </div>

                    {{-- Quick Transition Stat Pills --}}
                    <div class="grid grid-cols-3 gap-2.5 shrink-0">
                        <div class="rounded-lg border border-stone-200 bg-stone-50 px-3.5 py-2.5 text-center">
                            <div class="text-lg font-semibold text-zinc-900 tabular-nums">{{ count($workbench['subcommittees']) }}</div>
                            <div class="text-[11px] text-zinc-500">Subcommittees</div>
                        </div>
                        <div class="rounded-lg border border-blue-200/80 bg-blue-50/50 px-3.5 py-2.5 text-center">
                            <div class="text-lg font-semibold text-blue-900 tabular-nums">
                                {{ $roster['summary']['d_returning'] }}<span class="text-xs font-normal text-blue-700">/{{ $roster['summary']['d_119'] }}</span>
                            </div>
                            <div class="text-[11px] text-blue-800">D Returning</div>
                        </div>
                        <div class="rounded-lg border border-red-200/80 bg-red-50/50 px-3.5 py-2.5 text-center">
                            <div class="text-lg font-semibold text-red-900 tabular-nums">
                                {{ $roster['summary']['r_returning'] }}<span class="text-xs font-normal text-red-700">/{{ $roster['summary']['r_119'] }}</span>
                            </div>
                            <div class="text-[11px] text-red-800">R Returning</div>
                        </div>
                    </div>
                </div>

                {{-- 6 Workbench Section Tabs --}}
                <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="Committee tools">
                    @php
                        $tabs = [
                            ['id' => 'overview', 'label' => 'Actions & Subcommittees', 'count' => count($workbench['subcommittees'])],
                            ['id' => 'roster', 'label' => 'Rosters & Seniority', 'count' => $roster['summary']['total_119']],
                            ['id' => 'jurisdiction', 'label' => 'Rule X Jurisdiction', 'count' => count($workbench['jurisdiction'])],
                            ['id' => 'hearings', 'label' => 'Hearings & Witnesses', 'count' => $hearingCount],
                            ['id' => 'oversight', 'label' => 'Oversight Hub', 'count' => $oversightCount],
                            ['id' => 'knowledge', 'label' => 'Knowledge Base', 'count' => $kbCount],
                        ];
                    @endphp
                    @foreach ($tabs as $t)
                        @php $active = $tab === $t['id']; @endphp
                        <button
                            type="button"
                            wire:click="setTab('{{ $t['id'] }}')"
                            class="whitespace-nowrap px-3.5 py-2.5 text-sm font-medium border-b-2 transition inline-flex items-center gap-2 cursor-pointer {{ $active
                                ? ($isMajority ? 'border-blue-700 text-blue-900' : 'border-red-700 text-red-900')
                                : 'border-transparent text-zinc-500 hover:text-zinc-900 hover:border-stone-300' }}"
                        >
                            <span>{{ $t['label'] }}</span>
                            <span class="text-[11px] font-mono px-1.5 py-0.5 rounded-full {{ $active ? 'bg-stone-200/80 text-zinc-900' : 'bg-stone-100 text-zinc-500' }}">
                                {{ $t['count'] }}
                            </span>
                        </button>
                    @endforeach
                </nav>
            </div>
        </section>

        {{-- Active Tab Content --}}
        <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-7">
            @if ($tab === 'overview')
                @include('livewire.committee.tab-overview')
            @elseif ($tab === 'roster')
                @include('livewire.committee.tab-roster')
            @elseif ($tab === 'jurisdiction')
                @include('livewire.committee.tab-jurisdiction')
            @elseif ($tab === 'hearings')
                @include('livewire.committee.tab-hearings')
            @elseif ($tab === 'oversight')
                @include('livewire.committee.tab-oversight')
            @elseif ($tab === 'knowledge')
                @include('livewire.committee.tab-knowledge')
            @endif
        </main>

        {{-- Institutional Footer --}}
        <footer class="border-t border-stone-200 bg-white mt-auto">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500">
                <div>
                    POPVOX Foundation · Apache 2.0 Reference Architecture · Real 119th House record &amp; 2026 election results paired with simulated 120th organizing scenario (<code class="font-mono">{{ $meta['branch'] ?? '120-organizing' }}</code>).
                </div>
                <div>
                    Read-only public demonstration · No login · No user data retained
                </div>
            </div>
        </footer>
    @endif
</div>
