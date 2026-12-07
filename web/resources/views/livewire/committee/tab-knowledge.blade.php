@php
    $instEntries = collect($kb['institutional']);
    $partyMemos = collect($kb['party_memos']);
    if (trim($knowledgeSearch) !== '') {
        $q = mb_strtolower(trim($knowledgeSearch));
        $match = fn ($item) => str_contains(mb_strtolower(($item['title'] ?? '').' '.($item['summary'] ?? '').' '.($item['body'] ?? '')), $q);
        $instEntries = $instEntries->filter($match);
        $partyMemos = $partyMemos->filter($match);
    }
@endphp

<div class="space-y-6">
    <div class="bg-white rounded-xl border border-stone-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-base font-semibold text-zinc-900">Committee Knowledge Base</h2>
            <p class="text-xs text-zinc-600 mt-0.5">
                Shared institutional rules and precedents (<code class="font-mono">house</code>) alongside {{ $perspective['party_name'] }} organizing playbooks (<code class="font-mono">{{ $perspective['party_store'] }}</code>).
            </p>
        </div>
        <div class="w-full sm:w-72">
            <input
                type="search"
                wire:model.live.debounce.150ms="knowledgeSearch"
                placeholder="Search rules, memos, precedents..."
                class="w-full rounded-lg border border-stone-300 bg-stone-50 px-3 py-1.5 text-sm focus:bg-white focus:border-zinc-900 focus:outline-none"
            />
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Party-Isolated Organizing Memos --}}
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-zinc-900">
                    {{ $isMajority ? 'Majority Playbooks & Transition Memos' : 'Minority Playbooks & Continuity Memos' }}
                </h3>
                <span class="text-[11px] font-mono px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200' }}">
                    {{ $perspective['party_store'] }} only
                </span>
            </div>

            @foreach ($partyMemos as $memo)
                <article class="rounded-xl border p-5 space-y-3 {{ $isMajority ? 'bg-blue-50/40 border-blue-200' : 'bg-red-50/40 border-red-200' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-200/80 text-blue-950' : 'bg-red-200/80 text-red-950' }}">
                            {{ $memo['category'] }}
                        </span>
                        <span class="text-[11px] font-mono text-zinc-500">event: {{ substr($memo['basis_event_id'], 0, 8) }}</span>
                    </div>
                    <h4 class="text-base font-semibold text-zinc-900">{{ $memo['title'] }}</h4>
                    <p class="text-xs font-medium text-zinc-700">{{ $memo['summary'] }}</p>
                    <div class="text-xs text-zinc-700 whitespace-pre-line leading-relaxed pt-2 border-t border-black/5">{{ $memo['body'] }}</div>
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        @foreach ($memo['tags'] as $tag)
                            <span class="text-[11px] px-2 py-0.5 rounded bg-white/80 border border-black/10 text-zinc-700">{{ $tag }}</span>
                        @endforeach
                    </div>
                </article>
            @endforeach
        </section>

        {{-- Institutional Rules & Shared Knowledge --}}
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-zinc-900">Shared Institutional Rules &amp; Precedents</h3>
                <span class="text-[11px] font-mono px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">
                    house · public
                </span>
            </div>

            @foreach ($instEntries as $entry)
                <article class="bg-white rounded-xl border border-stone-200 p-5 space-y-3 shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-stone-100 text-zinc-700">
                            {{ $entry['category'] }}
                        </span>
                        @if (! empty($entry['citation']))
                            <span class="text-[11px] font-mono text-zinc-500">{{ $entry['citation'] }}</span>
                        @endif
                    </div>
                    <h4 class="text-base font-semibold text-zinc-900">{{ $entry['title'] }}</h4>
                    <p class="text-xs font-medium text-zinc-700">{{ $entry['summary'] }}</p>
                    <div class="text-xs text-zinc-600 whitespace-pre-line leading-relaxed pt-2 border-t border-stone-100">{{ $entry['body'] }}</div>
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        @foreach ($entry['tags'] as $tag)
                            <span class="text-[11px] px-2 py-0.5 rounded bg-stone-100 text-zinc-700">{{ $tag }}</span>
                        @endforeach
                    </div>
                </article>
            @endforeach
        </section>
    </div>
</div>
