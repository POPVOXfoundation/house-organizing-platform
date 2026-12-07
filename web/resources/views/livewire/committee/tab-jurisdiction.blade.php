@php
    $entries = collect($workbench['jurisdiction']);
    if (trim($jurisdictionSearch) !== '') {
        $q = mb_strtolower(trim($jurisdictionSearch));
        $entries = $entries->filter(fn ($j) => str_contains(mb_strtolower($j['text'] ?? ''), $q) || str_contains(mb_strtolower($j['citation'] ?? ''), $q));
    }
@endphp

<div class="space-y-5">
    <div class="bg-white rounded-xl border border-stone-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-base font-semibold text-zinc-900">House Rule X Jurisdiction Guide</h2>
            <p class="text-xs text-zinc-600 mt-0.5">
                Official subject-matter jurisdiction sourced from the GPO House Manual and versioned against the adopted Rules package.
            </p>
        </div>
        <div class="w-full sm:w-72">
            <input
                type="search"
                wire:model.live.debounce.150ms="jurisdictionSearch"
                placeholder="Search jurisdiction clauses..."
                class="w-full rounded-lg border border-stone-300 bg-stone-50 px-3 py-1.5 text-sm focus:bg-white focus:border-zinc-900 focus:outline-none"
            />
        </div>
    </div>

    @if ($entries->isEmpty())
        <div class="bg-white rounded-xl border border-stone-200 p-8 text-center text-sm text-zinc-500">
            @if (count($workbench['jurisdiction']) === 0)
                Jurisdiction for this select or special committee is established by its authorizing House resolution rather than standing Rule X, clause 1.
            @else
                No jurisdiction entries match "{{ $jurisdictionSearch }}".
            @endif
        </div>
    @else
        <div class="bg-white rounded-xl border border-stone-200 divide-y divide-stone-100 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
            @foreach ($entries as $entry)
                <div class="p-5 flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-800 border border-stone-200">
                                {{ $entry['citation'] }}
                            </span>
                            <span class="text-[11px] font-mono text-zinc-500">{{ $entry['rules_version'] }}</span>
                        </div>
                        <p class="text-sm text-zinc-900 leading-relaxed">{{ $entry['text'] }}</p>
                    </div>
                    <div class="shrink-0 text-[11px] font-mono text-zinc-400">
                        event: {{ substr($entry['basis_event_id'], 0, 8) }}
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
