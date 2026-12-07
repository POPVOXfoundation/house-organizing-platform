@php
    $pubWitnesses = collect($witnesses['published']);
    $partyWitnesses = collect($witnesses['party_bench']);
    if (trim($witnessSearch) !== '') {
        $q = mb_strtolower(trim($witnessSearch));
        $filterFn = fn ($w) => str_contains(mb_strtolower(($w['name'] ?? '').' '.($w['organization'] ?? '').' '.implode(' ', $w['topics'] ?? [])), $q);
        $pubWitnesses = $pubWitnesses->filter($filterFn);
        $partyWitnesses = $partyWitnesses->filter($filterFn);
    }
@endphp

<div class="space-y-8">
    {{-- 1. Meeting Scheduler & Publisher --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Official Published Notices (House Store) --}}
        <section class="lg:col-span-2 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900">Published Committee Meetings &amp; Hearings</h2>
                    <p class="text-xs text-zinc-500">Public institutional schedule noticed under House Rule XI, clause 2(g)(3).</p>
                </div>
                <span class="text-xs font-mono text-zinc-500">store: house · public</span>
            </div>

            <div class="space-y-4">
                @forelse ($hearings['published'] as $mtg)
                    <article class="bg-white rounded-xl border border-stone-200 p-5 shadow-[0_1px_2px_rgba(0,0,0,0.03)] space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-[11px] font-semibold uppercase tracking-wide px-2 py-0.5 rounded bg-zinc-900 text-white">
                                    {{ str_replace('_', ' ', $mtg['kind']) }}
                                </span>
                                <span class="text-xs font-medium text-zinc-600">{{ $mtg['subcommittee_name'] }}</span>
                            </div>
                            <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200">
                                {{ $mtg['rule_citation'] ?? 'Noticed' }}
                            </span>
                        </div>

                        <h3 class="text-base font-semibold text-zinc-900">{{ $mtg['title'] }}</h3>

                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-zinc-600">
                            <span><strong>Scheduled:</strong> {{ \Carbon\Carbon::parse($mtg['scheduled_at'])->format('M j, Y · g:i A T') }}</span>
                            <span><strong>Location:</strong> {{ $mtg['location'] }}</span>
                        </div>

                        @if (! empty($mtg['summary']))
                            <p class="text-xs text-zinc-600 leading-relaxed">{{ $mtg['summary'] }}</p>
                        @endif

                        @if (! empty($mtg['witnesses']))
                            <div class="pt-2 border-t border-stone-100">
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 mb-1.5">Noticed Witness Panel</div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    @foreach ($mtg['witnesses'] as $w)
                                        <div class="text-xs rounded-lg bg-stone-50 border border-stone-200/70 px-3 py-2">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-semibold text-zinc-900">{{ $w['name'] }}</span>
                                                <span class="text-[10px] uppercase font-semibold px-1.5 py-0.5 rounded {{ ($w['invited_by'] ?? '') === 'minority' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800' }}">
                                                    {{ $w['invited_by'] ?? 'panel' }}
                                                </span>
                                            </div>
                                            <div class="text-[11px] text-zinc-500 mt-0.5">{{ $w['role'] ?? '' }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if (! empty($mtg['documents']))
                            <div class="pt-2 border-t border-stone-100 flex flex-wrap gap-2">
                                @foreach ($mtg['documents'] as $doc)
                                    <span class="inline-flex items-center gap-1.5 text-[11px] px-2.5 py-1 rounded-md bg-stone-100 text-zinc-700 border border-stone-200">
                                        📄 {{ $doc['title'] }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="bg-white rounded-xl border border-dashed border-stone-300 p-6 text-xs text-zinc-600 space-y-1">
                        <div class="font-semibold text-zinc-800">No 120th Congress hearings noticed yet</div>
                        <p>Official hearing and markup notices publish into the <code class="font-mono">house</code> store under House Rule XI, clause 2(g)(3) once the committee organizes in January 2027.</p>
                    </div>
                @endforelse
            </div>
        </section>

        {{-- Party-Isolated Hearing Pipeline --}}
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900">
                        {{ $isMajority ? 'Majority Draft Schedule' : 'Minority Hearing Requests' }}
                    </h2>
                    <p class="text-xs text-zinc-500">
                        {{ $isMajority ? 'Pre-notice drafts kept private in party_d until published.' : 'Rule XI cl. 2(j)(1) requests kept private in party_r.' }}
                    </p>
                </div>
                <span class="text-[11px] font-mono px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200' }}">
                    {{ $perspective['party_store'] }}
                </span>
            </div>

            <div class="space-y-3">
                @forelse ($hearings['party_drafts'] as $draft)
                    <div class="rounded-xl border p-4 space-y-2 {{ $isMajority ? 'bg-blue-50/40 border-blue-200' : 'bg-red-50/40 border-red-200' }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-200/70 text-blue-950' : 'bg-red-200/70 text-red-950' }}">
                                {{ str_replace('_', ' ', $draft['status']) }}
                            </span>
                            @if (! empty($draft['target_date']))
                                <span class="text-xs font-mono text-zinc-600">Target: {{ $draft['target_date'] }}</span>
                            @endif
                        </div>
                        <h3 class="text-sm font-semibold text-zinc-900">{{ $draft['title'] }}</h3>
                        <div class="text-xs text-zinc-600">{{ $draft['subcommittee_name'] }}</div>
                        @if (! empty($draft['notes']))
                            <p class="text-xs text-zinc-600 leading-relaxed pt-1 border-t border-black/5">{{ $draft['notes'] }}</p>
                        @endif
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed p-5 text-xs space-y-1 {{ $isMajority ? 'bg-blue-50/30 border-blue-200 text-blue-950' : 'bg-red-50/30 border-red-200 text-red-950' }}">
                        <div class="font-semibold">{{ $isMajority ? 'No Majority draft hearings yet' : 'No Minority hearing requests yet' }}</div>
                        <p class="opacity-80 leading-relaxed">
                            {{ $isMajority ? 'Pre-notice hearing plans live privately in party_d until formally noticed to the House store.' : 'Rule XI cl. 2(j)(1) minority witness day requests and hearing proposals live privately in party_r.' }}
                        </p>
                    </div>
                @endforelse
            </div>
        </section>
    </div>

    {{-- 2. Witness Directory (Published + Party Bench) --}}
    <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
        <div class="px-5 py-4 border-b border-stone-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-stone-50/70">
            <div>
                <h2 class="text-base font-semibold text-zinc-900">Witness Directory</h2>
                <p class="text-xs text-zinc-600 mt-0.5">
                    Published hearing witness archive (<code class="font-mono">house</code>) alongside {{ $perspective['party_name'] }} vetted witness bench (<code class="font-mono">{{ $perspective['party_store'] }}</code>).
                </p>
            </div>
            <div class="w-full sm:w-64">
                <input
                    type="search"
                    wire:model.live.debounce.150ms="witnessSearch"
                    placeholder="Filter witnesses or topics..."
                    class="w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs focus:border-zinc-900 focus:outline-none"
                />
            </div>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            @if ($partyWitnesses->isEmpty() && $pubWitnesses->isEmpty())
                <div class="md:col-span-2 rounded-xl border border-dashed border-stone-300 p-6 text-xs text-zinc-600 space-y-1">
                    <div class="font-semibold text-zinc-800">No 120th witnesses recorded yet</div>
                    <p>Published hearing witnesses populate into the <code class="font-mono">house</code> store from official hearing records, while each party’s vetted witness bench stays isolated in <code class="font-mono">{{ $perspective['party_store'] }}</code>.</p>
                </div>
            @endif
            {{-- Party Bench Cards First --}}
            @foreach ($partyWitnesses as $w)
                <div class="rounded-xl border p-4 space-y-2 {{ $isMajority ? 'bg-blue-50/40 border-blue-200' : 'bg-red-50/40 border-red-200' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-200/70 text-blue-950' : 'bg-red-200/70 text-red-950' }}">
                            {{ $perspective['party_store'] }} · {{ str_replace('_', ' ', $w['status']) }}
                        </span>
                        <span class="text-[11px] text-zinc-500 capitalize">{{ str_replace('_', ' ', $w['category']) }}</span>
                    </div>
                    <div>
                        <div class="text-sm font-semibold text-zinc-900">{{ $w['name'] }}</div>
                        <div class="text-xs text-zinc-600">{{ $w['title'] }} · {{ $w['organization'] }}</div>
                    </div>
                    @if (! empty($w['notes']))
                        <p class="text-xs text-zinc-600">{{ $w['notes'] }}</p>
                    @endif
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        @foreach ($w['topics'] as $topic)
                            <span class="text-[11px] px-2 py-0.5 rounded bg-white/80 border border-black/10 text-zinc-700">{{ $topic }}</span>
                        @endforeach
                    </div>
                </div>
            @endforeach

            {{-- Published Institutional Witnesses --}}
            @foreach ($pubWitnesses as $w)
                <div class="rounded-xl border border-stone-200 bg-white p-4 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-stone-100 text-zinc-700">
                            house · published witness
                        </span>
                        <span class="text-[11px] text-zinc-500 capitalize">{{ str_replace('_', ' ', $w['category']) }}</span>
                    </div>
                    <div>
                        <div class="text-sm font-semibold text-zinc-900">{{ $w['name'] }}</div>
                        <div class="text-xs text-zinc-600">{{ $w['title'] }} · {{ $w['organization'] }}</div>
                    </div>
                    @if (! empty($w['bio']))
                        <p class="text-xs text-zinc-600">{{ $w['bio'] }}</p>
                    @endif
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        @foreach ($w['topics'] as $topic)
                            <span class="text-[11px] px-2 py-0.5 rounded bg-stone-100 text-zinc-700">{{ $topic }}</span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </section>
</div>
