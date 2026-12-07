@php
    $summary = $roster['summary'];
    $firstPartyKey = $isMajority ? 'democratic' : 'republican';
    $secondPartyKey = $isMajority ? 'republican' : 'democratic';
    $partyBlocks = [
        [
            'key' => $firstPartyKey,
            'label' => $firstPartyKey === 'democratic' ? 'Democratic Roster (120th Majority)' : 'Republican Roster (120th Minority)',
            'members' => $roster[$firstPartyKey],
            'isD' => $firstPartyKey === 'democratic',
            'active' => true,
        ],
        [
            'key' => $secondPartyKey,
            'label' => $secondPartyKey === 'democratic' ? 'Democratic Roster (120th Majority)' : 'Republican Roster (120th Minority)',
            'members' => $roster[$secondPartyKey],
            'isD' => $secondPartyKey === 'democratic',
            'active' => false,
        ],
    ];
@endphp

<div class="space-y-6">
    {{-- Transition Impact Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-stone-200 p-4">
            <div class="text-xs font-medium text-zinc-500">119th Committee Size</div>
            <div class="mt-1 text-2xl font-semibold text-zinc-900 tabular-nums">{{ $summary['total_119'] }}</div>
            <div class="mt-1 text-xs text-zinc-500">{{ $summary['d_119'] }} Democrats · {{ $summary['r_119'] }} Republicans</div>
        </div>
        <div class="bg-white rounded-xl border border-blue-200/80 p-4">
            <div class="text-xs font-medium text-blue-800">Democratic Transition (120th)</div>
            <div class="mt-1 text-2xl font-semibold text-blue-950 tabular-nums">
                {{ $summary['d_returning'] }} returning
            </div>
            <div class="mt-1 text-xs text-blue-700">
                {{ $summary['d_departing'] }} open/departing · Senior: {{ $summary['d_senior_returning'] ?? 'TBD' }}
            </div>
        </div>
        <div class="bg-white rounded-xl border border-red-200/80 p-4">
            <div class="text-xs font-medium text-red-800">Republican Transition (120th)</div>
            <div class="mt-1 text-2xl font-semibold text-red-950 tabular-nums">
                {{ $summary['r_returning'] }} returning
            </div>
            <div class="mt-1 text-xs text-red-700">
                {{ $summary['r_departing'] }} open/departing · Senior: {{ $summary['r_senior_returning'] ?? 'TBD' }}
            </div>
        </div>
        <div class="bg-white rounded-xl border border-stone-200 p-4">
            <div class="text-xs font-medium text-zinc-500">120th Party Ratio Status</div>
            @if ($summary['ratio_agreed'])
                <div class="mt-1 text-2xl font-semibold text-zinc-900 tabular-nums">
                    {{ $summary['ratio_agreed']['D'] }}D – {{ $summary['ratio_agreed']['R'] }}R
                </div>
                <div class="mt-1 text-xs text-emerald-700">Agreed by both leaders</div>
            @else
                <div class="mt-1 text-lg font-semibold text-zinc-900">Pending Negotiation</div>
                <div class="mt-1 text-xs text-zinc-500">Requires 2-leader signature (<code class="font-mono">ratio.agreed</code>)</div>
            @endif
        </div>
    </div>

    {{-- Party Seniority Tables (Active View Party First) --}}
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        @foreach ($partyBlocks as $block)
            <section class="bg-white rounded-xl border {{ $block['active'] ? ($block['isD'] ? 'border-blue-300 ring-1 ring-blue-100' : 'border-red-300 ring-1 ring-red-100') : 'border-stone-200' }} overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="px-5 py-3.5 border-b border-stone-200 flex items-center justify-between {{ $block['isD'] ? 'bg-blue-50/60' : 'bg-red-50/60' }}">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full {{ $block['isD'] ? 'bg-blue-700' : 'bg-red-700' }}"></span>
                        <h3 class="text-sm font-semibold text-zinc-900">{{ $block['label'] }}</h3>
                    </div>
                    <span class="text-xs font-mono text-zinc-600">{{ count($block['members']) }} seats (119th)</span>
                </div>

                @if (empty($block['members']))
                    <div class="p-6 text-sm text-zinc-500">No observed 119th seats for this party on this committee.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-stone-50 text-zinc-500 border-b border-stone-200">
                                <tr>
                                    <th class="py-2.5 px-4 font-semibold">119th</th>
                                    <th class="py-2.5 px-3 font-semibold">120th Proj.</th>
                                    <th class="py-2.5 px-3 font-semibold">Member</th>
                                    <th class="py-2.5 px-4 font-semibold text-right">2026 Election</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                @foreach ($block['members'] as $m)
                                    <tr class="{{ $m['election_status'] !== 'returning' ? 'bg-stone-50/60 text-zinc-500' : 'hover:bg-stone-50/50' }}">
                                        <td class="py-2.5 px-4 font-mono tabular-nums text-zinc-500">
                                            #{{ $m['rank_119'] ?? '—' }}
                                        </td>
                                        <td class="py-2.5 px-3 font-mono tabular-nums font-semibold {{ $m['projected_rank_120'] ? 'text-zinc-900' : 'text-zinc-400' }}">
                                            {{ $m['projected_rank_120'] ? '#'.$m['projected_rank_120'] : '—' }}
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <div class="font-semibold {{ $m['election_status'] === 'returning' ? 'text-zinc-900' : 'text-zinc-500 line-through' }}">
                                                {{ $m['name'] }}
                                            </div>
                                            <div class="text-[11px] text-zinc-500">
                                                {{ $m['state'] }}-{{ $m['district'] }}
                                                @if ($m['position_119'] && $m['position_119'] !== 'member')
                                                    · <span class="font-medium text-zinc-700 capitalize">{{ str_replace('_', ' ', $m['position_119']) }} (119th)</span>
                                                @endif
                                                @if ($m['house_terms'])
                                                    · {{ $m['house_terms'] }} {{ Str::plural('term', $m['house_terms']) }}
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-4 text-right">
                                            @if ($m['election_status'] === 'returning')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">
                                                    Returning
                                                </span>
                                            @elseif ($m['election_status'] === 'uncalled')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-800 border border-amber-200">
                                                    Uncalled
                                                </span>
                                            @else
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-stone-200/80 text-zinc-700" title="{{ $m['election_note'] }}">
                                                    Departing
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
</div>
