@php
    $crsReports = $oversight['crs_reports'] ?? [];
    $cboReports = $oversight['cbo_reports'] ?? [];
    $filters = [
        'all' => 'All Oversight',
        'regulations' => 'Regs.gov ('.count($oversight['regulations']).')',
        'court_cases' => 'CourtListener ('.count($oversight['court_cases']).')',
        'gao_reports' => 'GAO ('.count($oversight['gao_reports']).')',
        'crs_reports' => 'CRS ('.count($crsReports).')',
        'cbo_reports' => 'CBO ('.count($cboReports).')',
        'reports_due' => 'Reports Due ('.count($oversight['reports_due']).')',
        'letters' => 'Letter Tracker ('.(count($oversight['letters']['committee']) + count($oversight['letters']['party'])).')',
    ];
    $show = fn (string $section) => $oversightFilter === 'all' || $oversightFilter === $section;
@endphp

<div class="space-y-6">
    {{-- Sub-filter Pills --}}
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($filters as $key => $label)
            <button
                type="button"
                wire:click="setOversightFilter('{{ $key }}')"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer {{ $oversightFilter === $key
                    ? 'bg-zinc-900 text-white'
                    : 'bg-white border border-stone-200 text-zinc-600 hover:text-zinc-900 hover:border-stone-300' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- 1. Oversight Letter Tracker (Committee Official vs. Party-Isolated) --}}
    @if ($show('letters'))
        <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
            <div class="px-5 py-4 border-b border-stone-200 bg-stone-50/70 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900">Oversight Letter Tracker</h2>
                    <p class="text-xs text-zinc-600 mt-0.5">
                        Registers letters requesting agency information, due dates, and whether/when responses arrive — separating official full-committee letters (<code class="font-mono">house</code>) from {{ $perspective['party_name'] }} correspondence (<code class="font-mono">{{ $perspective['party_store'] }}</code>).
                    </p>
                </div>
            </div>

            <div class="divide-y divide-stone-100">
                @if (empty($oversight['letters']['party']) && empty($oversight['letters']['committee']))
                    <div class="p-6 text-xs text-zinc-600 space-y-1">
                        <div class="font-semibold text-zinc-800">No 120th Congress oversight letters logged yet</div>
                        <p>Official bipartisan and full-committee letters record in the <code class="font-mono">house</code> store; {{ $perspective['party_name'] }} oversight letters and response tracking stay isolated in <code class="font-mono">{{ $perspective['party_store'] }}</code>.</p>
                    </div>
                @endif
                {{-- Party-Isolated Letters First --}}
                @foreach ($oversight['letters']['party'] as $ltr)
                    <div class="p-5 {{ $isMajority ? 'bg-blue-50/30' : 'bg-red-50/30' }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-200/80 text-blue-950' : 'bg-red-200/80 text-red-950' }}">
                                        {{ $perspective['party_store'] }} · {{ $isMajority ? 'Majority Letter' : 'Minority Letter' }}
                                    </span>
                                    <span class="text-xs text-zinc-500">{{ $ltr['recipient_agency'] }}</span>
                                </div>
                                <h3 class="text-sm font-semibold text-zinc-900">{{ $ltr['subject'] }}</h3>
                                <p class="text-xs text-zinc-600">{{ $ltr['summary'] }}</p>
                                <div class="text-[11px] text-zinc-500 pt-1">
                                    <strong>To:</strong> {{ $ltr['recipient'] }} ·
                                    <strong>Signatories:</strong> {{ implode(', ', $ltr['signatories'] ?? []) }}
                                </div>
                            </div>
                            <div class="shrink-0 text-right space-y-1">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ match ($ltr['response_status']) {
                                    'received' => 'bg-emerald-50 text-emerald-800 border border-emerald-200',
                                    'partial_response' => 'bg-blue-50 text-blue-800 border border-blue-200',
                                    'overdue' => 'bg-red-100 text-red-900 border border-red-300',
                                    default => 'bg-amber-50 text-amber-900 border border-amber-200',
                                } }}">
                                    {{ ucwords(str_replace('_', ' ', $ltr['response_status'])) }}
                                </span>
                                <div class="text-[11px] font-mono text-zinc-500">
                                    Sent: {{ $ltr['sent_on'] ?? 'Draft' }}
                                    @if ($ltr['due_on']) · Due: {{ $ltr['due_on'] }} @endif
                                </div>
                                @if ($ltr['responded_on'])
                                    <div class="text-[11px] font-mono text-emerald-700">Response: {{ $ltr['responded_on'] }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach

                {{-- Official Committee Letters (House Store) --}}
                @foreach ($oversight['letters']['committee'] as $ltr)
                    <div class="p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-stone-200 text-zinc-800">
                                        house · {{ $ltr['bipartisan'] ? 'Bipartisan Committee Letter' : 'Full Committee Letter' }}
                                    </span>
                                    <span class="text-xs text-zinc-500">{{ $ltr['recipient_agency'] }}</span>
                                </div>
                                <h3 class="text-sm font-semibold text-zinc-900">{{ $ltr['subject'] }}</h3>
                                <p class="text-xs text-zinc-600">{{ $ltr['summary'] }}</p>
                                <div class="text-[11px] text-zinc-500 pt-1">
                                    <strong>To:</strong> {{ $ltr['recipient'] }} ·
                                    <strong>Signatories:</strong> {{ implode(', ', $ltr['signatories'] ?? []) }}
                                </div>
                            </div>
                            <div class="shrink-0 text-right space-y-1">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-900 border border-amber-200">
                                    {{ ucwords(str_replace('_', ' ', $ltr['response_status'])) }}
                                </span>
                                <div class="text-[11px] font-mono text-zinc-500">
                                    Sent: {{ $ltr['sent_on'] }} @if ($ltr['due_on']) · Due: {{ $ltr['due_on'] }} @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- 2. Regs.gov Regulatory Actions Feed --}}
        @if ($show('regulations'))
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">Regs.gov / Federal Register Feed</h3>
                        <p class="text-[11px] text-zinc-500">Proposed &amp; final rules in committee jurisdiction</p>
                    </div>
                    <span class="text-[11px] font-mono text-zinc-500">federalregister.gov</span>
                </div>
                <div class="divide-y divide-stone-100">
                    @foreach ($oversight['regulations'] as $reg)
                        @php $isLive = (bool) ($reg['live'] ?? ($reg['metadata']['live'] ?? false)); @endphp
                        <div class="p-4 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs font-semibold text-zinc-800">{{ $reg['external_id'] }}</span>
                                    @if ($isLive)
                                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Live
                                        </span>
                                    @else
                                        <span class="text-[10px] font-medium px-1.5 py-0.5 rounded bg-stone-100 text-zinc-500">Sample</span>
                                    @endif
                                </div>
                                <div class="flex items-center gap-1.5">
                                    @if (! empty($reg['metadata']['significant']))
                                        <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200">Significant</span>
                                    @endif
                                    @if (! empty($reg['metadata']['cra_window']))
                                        <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-purple-50 text-purple-800 border border-purple-200">CRA Lookback</span>
                                    @endif
                                    <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded bg-stone-100 text-zinc-700">
                                        {{ str_replace('_', ' ', $reg['status']) }}
                                    </span>
                                </div>
                            </div>
                            <div class="text-sm font-semibold text-zinc-900">
                                @if (! empty($reg['url']))
                                    <a href="{{ $reg['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $reg['title'] }}</a>
                                @else
                                    {{ $reg['title'] }}
                                @endif
                            </div>
                            <div class="text-xs text-zinc-500">{{ $reg['agency_or_court'] }}</div>
                            <p class="text-xs text-zinc-600 leading-relaxed">{{ $reg['summary'] }}</p>
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                                <span class="font-mono text-zinc-500">
                                    Published: {{ $reg['item_date'] }} @if ($reg['due_date']) · Comments close: {{ $reg['due_date'] }} @endif
                                </span>
                                <div class="flex items-center gap-3">
                                    @if (! empty($reg['metadata']['regulations_gov_url']))
                                        <a href="{{ $reg['metadata']['regulations_gov_url'] }}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">Regulations.gov ↗</a>
                                    @endif
                                    @if (! empty($reg['metadata']['federal_register_url']))
                                        <a href="{{ $reg['metadata']['federal_register_url'] }}" target="_blank" rel="noopener" class="font-medium text-zinc-600 hover:text-zinc-900 hover:underline">Federal Register ↗</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="p-5 text-xs text-zinc-500">
                            Mandated executive branch reporting deadlines populate from the Clerk’s <em>Reports to Be Made to Congress</em> (H. Doc. 119-4) once ingested for this committee.
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        {{-- 3. CourtListener Judicial Feed --}}
        @if ($show('court_cases'))
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">CourtListener Case Feed</h3>
                        <p class="text-[11px] text-zinc-500">Federal litigation affecting committee statutes</p>
                    </div>
                    <span class="text-[11px] font-mono text-zinc-500">courtlistener.com</span>
                </div>
                <div class="divide-y divide-stone-100">
                    @foreach ($oversight['court_cases'] as $case)
                        @php $isLive = (bool) ($case['live'] ?? ($case['metadata']['live'] ?? false)); @endphp
                        <div class="p-4 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs font-semibold text-zinc-800">{{ $case['external_id'] }}</span>
                                    @if ($isLive)
                                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Live
                                        </span>
                                    @else
                                        <span class="text-[10px] font-medium px-1.5 py-0.5 rounded bg-stone-100 text-zinc-500">Sample</span>
                                    @endif
                                </div>
                                <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200">
                                    {{ str_replace('_', ' ', $case['status']) }}
                                </span>
                            </div>
                            <div class="text-sm font-semibold text-zinc-900">
                                @if (! empty($case['url']))
                                    <a href="{{ $case['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $case['title'] }}</a>
                                @else
                                    {{ $case['title'] }}
                                @endif
                            </div>
                            <div class="text-xs text-zinc-500">{{ $case['agency_or_court'] }}</div>
                            <p class="text-xs text-zinc-600 leading-relaxed">{{ $case['summary'] }}</p>
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                                <span class="text-zinc-500">
                                    <strong>Jurisdiction:</strong> {{ $case['jurisdiction_citation'] }} · Filed: <span class="font-mono">{{ $case['item_date'] }}</span>
                                </span>
                                @if (! empty($case['url']))
                                    <a href="{{ $case['url'] }}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">CourtListener ↗</a>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-5 text-xs text-zinc-500">
                            Mandated executive branch reporting deadlines populate from the Clerk’s <em>Reports to Be Made to Congress</em> (H. Doc. 119-4) once ingested for this committee.
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        {{-- 4. Statutory Reports Due Tracker --}}
        @if ($show('reports_due'))
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">Statutory Reports Due</h3>
                        <p class="text-[11px] text-zinc-500">Mandated executive branch reports owed to the committee</p>
                    </div>
                    <span class="text-[11px] font-mono text-zinc-500">statutory-reports</span>
                </div>
                <div class="divide-y divide-stone-100">
                    @forelse ($oversight['reports_due'] as $rpt)
                        <div class="p-4 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs text-zinc-700">{{ $rpt['external_id'] }}</span>
                                    <span class="text-[10px] font-medium px-1.5 py-0.5 rounded bg-stone-100 text-zinc-500">Scenario</span>
                                </div>
                                <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded {{ $rpt['status'] === 'overdue' ? 'bg-red-100 text-red-900 border border-red-300' : 'bg-amber-50 text-amber-900 border border-amber-200' }}">
                                    {{ str_replace('_', ' ', $rpt['status']) }}
                                </span>
                            </div>
                            <div class="text-sm font-semibold text-zinc-900">{{ $rpt['title'] }}</div>
                            <div class="text-xs text-zinc-500">{{ $rpt['agency_or_court'] }}</div>
                            <p class="text-xs text-zinc-600">{{ $rpt['summary'] }}</p>
                            <div class="text-[11px] font-mono text-zinc-500 pt-1">
                                Due: {{ $rpt['due_date'] }} · Frequency: {{ $rpt['metadata']['frequency'] ?? 'Mandated' }}
                            </div>
                        </div>
                    @empty
                        <div class="p-5 text-xs text-zinc-500">
                            Mandated executive branch reporting deadlines populate from the Clerk’s <em>Reports to Be Made to Congress</em> (H. Doc. 119-4) once ingested for this committee.
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        {{-- 5. GAO Reports in Jurisdiction --}}
        @if ($show('gao_reports'))
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">GAO Reports in Jurisdiction</h3>
                        <p class="text-[11px] text-zinc-500">Audits &amp; recommendations mapped to committee scope</p>
                    </div>
                    <span class="text-[11px] font-mono text-zinc-500">gao.gov</span>
                </div>
                <div class="divide-y divide-stone-100">
                    @foreach ($oversight['gao_reports'] as $gao)
                        @php $isLive = (bool) ($gao['live'] ?? ($gao['metadata']['live'] ?? false)); @endphp
                        <div class="p-4 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs font-semibold text-zinc-800">{{ $gao['external_id'] }}</span>
                                    @if ($isLive)
                                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Live
                                        </span>
                                    @else
                                        <span class="text-[10px] font-medium px-1.5 py-0.5 rounded bg-stone-100 text-zinc-500">Sample</span>
                                    @endif
                                </div>
                                @if (! empty($gao['metadata']['open_recommendations']))
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        {{ $gao['metadata']['open_recommendations'] }} Open Recs ({{ $gao['metadata']['priority_recommendations'] ?? 0 }} Priority)
                                    </span>
                                @elseif (! empty($gao['metadata']['matched_keywords']))
                                    <span class="text-[10px] font-medium px-2 py-0.5 rounded bg-stone-100 text-zinc-600">
                                        Matched: {{ implode(', ', array_slice($gao['metadata']['matched_keywords'], 0, 2)) }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-sm font-semibold text-zinc-900">
                                @if (! empty($gao['url']))
                                    <a href="{{ $gao['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $gao['title'] }}</a>
                                @else
                                    {{ $gao['title'] }}
                                @endif
                            </div>
                            <p class="text-xs text-zinc-600 leading-relaxed">{{ $gao['summary'] }}</p>
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                                <span class="font-mono text-zinc-500">
                                    Issued: {{ $gao['item_date'] }} · {{ $gao['jurisdiction_citation'] }}
                                </span>
                                @if (! empty($gao['url']))
                                    <a href="{{ $gao['url'] }}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">GAO Report ↗</a>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-5 text-xs text-zinc-500">
                            Mandated executive branch reporting deadlines populate from the Clerk’s <em>Reports to Be Made to Congress</em> (H. Doc. 119-4) once ingested for this committee.
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        {{-- 6. CRS Reports in Jurisdiction --}}
        @if ($show('crs_reports'))
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">CRS Reports in Jurisdiction</h3>
                        <p class="text-[11px] text-zinc-500">Congressional Research Service reports, In Focus &amp; Legal Sidebars</p>
                    </div>
                    <span class="text-[11px] font-mono text-zinc-500">congress.gov / crs</span>
                </div>
                <div class="divide-y divide-stone-100">
                    @forelse ($crsReports as $crs)
                        @php $isLive = (bool) ($crs['live'] ?? ($crs['metadata']['live'] ?? false)); @endphp
                        <div class="p-4 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs font-semibold text-zinc-800">{{ $crs['external_id'] }}</span>
                                    @if ($isLive)
                                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Live
                                        </span>
                                    @endif
                                </div>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200">
                                    {{ $crs['metadata']['product_type'] ?? 'CRS Report' }}
                                </span>
                            </div>
                            <div class="text-sm font-semibold text-zinc-900">
                                @if (! empty($crs['url']))
                                    <a href="{{ $crs['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $crs['title'] }}</a>
                                @else
                                    {{ $crs['title'] }}
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                                <span class="font-mono text-zinc-500">
                                    Updated: {{ $crs['item_date'] }}
                                    @if (! empty($crs['metadata']['matched_keywords']))
                                        · Matched: {{ implode(', ', array_slice($crs['metadata']['matched_keywords'], 0, 2)) }}
                                    @endif
                                </span>
                                <div class="flex items-center gap-3">
                                    @if (! empty($crs['metadata']['congress_gov_url']))
                                        <a href="{{ $crs['metadata']['congress_gov_url'] }}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">Congress.gov ↗</a>
                                    @endif
                                    @if (! empty($crs['metadata']['everycrsreport_url']))
                                        <a href="{{ $crs['metadata']['everycrsreport_url'] }}" target="_blank" rel="noopener" class="font-medium text-zinc-600 hover:text-zinc-900 hover:underline">EveryCRSReport ↗</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="p-5 text-xs text-zinc-500">No recent CRS reports matched this committee's keywords yet.</div>
                    @endforelse
                </div>
            </section>
        @endif

        {{-- 7. CBO Reports & Cost Estimates --}}
        @if ($show('cbo_reports'))
            <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                <div class="px-5 py-3.5 border-b border-stone-200 bg-stone-50/70 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">CBO Reports &amp; Cost Estimates</h3>
                        <p class="text-[11px] text-zinc-500">Congressional Budget Office analyses &amp; bill scores</p>
                    </div>
                    <span class="text-[11px] font-mono text-zinc-500">cbo.gov</span>
                </div>
                <div class="divide-y divide-stone-100">
                    @forelse ($cboReports as $cbo)
                        @php $isLive = (bool) ($cbo['live'] ?? ($cbo['metadata']['live'] ?? false)); @endphp
                        <div class="p-4 space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-xs font-semibold text-zinc-800">{{ $cbo['external_id'] }}</span>
                                    @if ($isLive)
                                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Live
                                        </span>
                                    @endif
                                </div>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded {{ ($cbo['status'] ?? '') === 'cost_estimate' ? 'bg-teal-50 text-teal-800 border border-teal-200' : 'bg-stone-100 text-zinc-700' }}">
                                    {{ $cbo['metadata']['publication_type'] ?? 'CBO Analysis' }}
                                </span>
                            </div>
                            <div class="text-sm font-semibold text-zinc-900">
                                @if (! empty($cbo['url']))
                                    <a href="{{ $cbo['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $cbo['title'] }}</a>
                                @else
                                    {{ $cbo['title'] }}
                                @endif
                            </div>
                            @if (! empty($cbo['summary']))
                                <p class="text-xs text-zinc-600 leading-relaxed">{{ $cbo['summary'] }}</p>
                            @endif
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                                <span class="font-mono text-zinc-500">
                                    Published: {{ $cbo['item_date'] }} · {{ $cbo['jurisdiction_citation'] }}
                                </span>
                                @if (! empty($cbo['url']))
                                    <a href="{{ $cbo['url'] }}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline">CBO.gov ↗</a>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-5 text-xs text-zinc-500">No recent CBO publications matched this committee's keywords yet.</div>
                    @endforelse
                </div>
            </section>
        @endif
    </div>
</div>
