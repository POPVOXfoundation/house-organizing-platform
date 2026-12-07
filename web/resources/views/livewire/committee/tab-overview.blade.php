<div class="space-y-8">
    {{-- 1. Authority & Institutional Action Matrix --}}
    <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
        <div class="px-5 py-4 border-b border-stone-200 flex flex-wrap items-center justify-between gap-2 bg-stone-50/70">
            <div>
                <h2 class="text-base font-semibold text-zinc-900">Committee Actions &amp; Authority Boundaries</h2>
                <p class="text-xs text-zinc-600 mt-0.5">
                    Every institutional act is enforced by the backbone against House Rules and the active office role. Public explorer is read-only.
                </p>
            </div>
            <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full {{ $isMajority ? 'bg-blue-100 text-blue-900' : 'bg-red-100 text-red-900' }}">
                {{ $isMajority ? 'Chair Controls Active (Demo Preview)' : 'Minority View · Chair Acts Read-Only' }}
            </span>
        </div>
        <div class="divide-y divide-stone-100">
            @foreach ($perspective['actions'] as $action)
                <div class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="space-y-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-zinc-900">{{ $action['label'] }}</span>
                            <code class="text-[11px] font-mono px-1.5 py-0.5 rounded bg-stone-100 text-zinc-600">{{ $action['act_type'] }}</code>
                            <span class="text-[11px] font-mono px-1.5 py-0.5 rounded {{ $action['store'] === 'house' ? 'bg-slate-100 text-slate-700' : ($isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200') }}">
                                store: {{ $action['store'] }}
                            </span>
                        </div>
                        <div class="text-xs text-zinc-500">
                            {{ $action['authority_citation'] }}
                            @if ($action['delegable_by'])
                                · <span class="text-zinc-700">Delegable by {{ $action['delegable_by'] }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="shrink-0 flex items-center gap-2">
                        @if ($action['authorized_in_view'])
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                                Authorized in {{ $perspective['party_name'] }} View
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-stone-100 text-zinc-600 border border-stone-200">
                                <span>Locked · Majority Chair Only</span>
                            </span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- 2. Subcommittees & Subcommittee Contacts --}}
        <section class="lg:col-span-2 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900">Subcommittees</h2>
                    <p class="text-xs text-zinc-500">Permanent House identifiers preserve history across renames and Congresses.</p>
                </div>
                <span class="text-xs font-mono text-zinc-500">store: house</span>
            </div>

            @if (empty($workbench['subcommittees']))
                <div class="bg-white rounded-xl border border-stone-200 p-6 text-sm text-zinc-600">
                    This committee operates at the full-committee level without standing subcommittees in the current record.
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    @foreach ($workbench['subcommittees'] as $sub)
                        <div class="bg-white rounded-xl border border-stone-200 p-4 flex flex-col justify-between shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-stone-100 text-zinc-700 border border-stone-200">
                                        {{ $sub['id'] }}
                                    </span>
                                    <span class="text-xs text-zinc-500">
                                        {{ $sub['referred_bill_count'] }} {{ Str::plural('bill', $sub['referred_bill_count']) }} referred
                                    </span>
                                </div>
                                <h3 class="mt-2.5 text-sm font-semibold text-zinc-900 leading-snug">
                                    {{ $sub['name'] }}
                                </h3>
                                @if (! empty($sub['jurisdiction']))
                                    <p class="mt-1.5 text-xs text-zinc-600">{{ $sub['jurisdiction'] }}</p>
                                @endif
                            </div>

                            @if (! empty($sub['contacts']))
                                <div class="mt-3 pt-2.5 border-t border-stone-100">
                                    @foreach ($sub['contacts'] as $contact)
                                        <div class="text-xs">
                                            <span class="font-medium {{ $isMajority ? 'text-blue-900' : 'text-red-900' }}">{{ $contact['name'] }}</span>
                                            <span class="text-zinc-500"> · {{ $contact['role_title'] }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- 3. Party-Isolated Staff Contacts Directory --}}
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900">
                        {{ $isMajority ? 'Majority Staff Contacts' : 'Minority Staff Contacts' }}
                    </h2>
                    <p class="text-xs text-zinc-500">Isolated in {{ $perspective['party_store'] }} (invisible to {{ $perspective['inaccessible_store'] }}).</p>
                </div>
                <span class="text-[11px] font-mono px-2 py-0.5 rounded {{ $isMajority ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-red-50 text-red-800 border border-red-200' }}">
                    {{ $perspective['party_store'] }}
                </span>
            </div>

            <div class="space-y-3">
                @forelse ($workbench['contacts'] as $contact)
                    <div class="rounded-xl border p-4 {{ $isMajority ? 'bg-blue-50/40 border-blue-200/80' : 'bg-red-50/40 border-red-200/80' }}">
                        <div class="text-sm font-semibold text-zinc-900">{{ $contact['name'] }}</div>
                        <div class="text-xs font-medium {{ $isMajority ? 'text-blue-800' : 'text-red-800' }} mt-0.5">
                            {{ $contact['role_title'] }}
                        </div>
                        @if (! empty($contact['portfolio']))
                            <p class="text-xs text-zinc-600 mt-1.5">{{ $contact['portfolio'] }}</p>
                        @endif
                        <div class="mt-2.5 pt-2 border-t border-black/5 space-y-0.5 text-[11px] text-zinc-600 font-mono">
                            @if (! empty($contact['room']))
                                <div>Room: {{ $contact['room'] }}</div>
                            @endif
                            @if (! empty($contact['phone']))
                                <div>Phone: {{ $contact['phone'] }}</div>
                            @endif
                            @if (! empty($contact['email']))
                                <div class="truncate">{{ $contact['email'] }}</div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed p-5 text-xs space-y-1.5 {{ $isMajority ? 'bg-blue-50/30 border-blue-200 text-blue-950' : 'bg-red-50/30 border-red-200 text-red-950' }}">
                        <div class="font-semibold">No 120th staff contacts entered yet</div>
                        <p class="opacity-80 leading-relaxed">
                            Populated by the incoming {{ $isMajority ? 'Chair’s' : 'Ranking Member’s' }} office inside the isolated <code class="font-mono">{{ $perspective['party_store'] }}</code> store once committee staff are appointed.
                        </p>
                    </div>
                @endforelse
            </div>
        </section>
    </div>

    {{-- 4. Bills Referred to Committee & Subcommittees (+ AI Routing Advice) --}}
    <section class="bg-white rounded-xl border border-stone-200 overflow-hidden shadow-[0_1px_2px_rgba(0,0,0,0.03)]">
        <div class="px-5 py-4 border-b border-stone-200 flex flex-wrap items-center justify-between gap-2 bg-stone-50/70">
            <div>
                <h2 class="text-base font-semibold text-zinc-900">Bills Referred to Committee &amp; Subcommittees</h2>
                <p class="text-xs text-zinc-600 mt-0.5">
                    Tracks official Speaker referrals (Rule XII), Chair subcommittee referrals (Rule XI), and clearly separated AI routing advice.
                </p>
            </div>
            <span class="text-xs font-mono text-zinc-500">{{ count($workbench['bills']) }} bills on scenario branch</span>
        </div>

        <div class="divide-y divide-stone-100">
            @forelse ($workbench['bills'] as $bill)
                <div class="p-5 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-zinc-900 text-white">
                                    {{ $bill['number'] }}
                                </span>
                                <span class="text-xs font-medium px-2 py-0.5 rounded bg-stone-100 text-zinc-700 capitalize">
                                    {{ $bill['referral_type'] }} referral
                                </span>
                                <span class="text-xs text-zinc-500">v{{ $bill['version'] }}</span>
                            </div>
                            <h3 class="mt-1.5 text-sm font-semibold text-zinc-900">{{ $bill['title'] }}</h3>
                        </div>

                        <div class="text-right">
                            @if (! empty($bill['subcommittee_referrals']))
                                @foreach ($bill['subcommittee_referrals'] as $sr)
                                    <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        Referred to {{ $sr['subcommittee_id'] }} · {{ $sr['subcommittee_name'] }}
                                    </span>
                                @endforeach
                            @else
                                <span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200">
                                    Pending Chair Subcommittee Referral
                                </span>
                            @endif
                        </div>
                    </div>

                    {{-- Source-grounded AI Machine Inference (Advice Only) --}}
                    @if (! empty($bill['ai_advice']))
                        @foreach ($bill['ai_advice'] as $advice)
                            @php
                                $rawSources = $advice['run']['sources'] ?? [];
                                $sourceLabels = array_map(function ($src) {
                                    if (is_string($src) || is_numeric($src)) {
                                        return (string) $src;
                                    }
                                    if (is_array($src)) {
                                        return (string) ($src['citation'] ?? $src['title'] ?? $src['rules_version'] ?? $src['name'] ?? $src['system'] ?? $src['kind'] ?? $src['id'] ?? json_encode($src));
                                    }
                                    return '';
                                }, is_array($rawSources) ? $rawSources : [$rawSources]);
                                $sourceLabels = array_values(array_filter($sourceLabels));

                                $rawUncertainty = $advice['run']['uncertainty'] ?? 'noted';
                                $uncertaintyLabel = is_array($rawUncertainty)
                                    ? (string) ($rawUncertainty['note'] ?? $rawUncertainty['level'] ?? json_encode($rawUncertainty))
                                    : (string) $rawUncertainty;

                                $output = is_array($advice['output'] ?? null) ? $advice['output'] : [];
                                $suggestedName = $output['suggested_subcommittee_name'] ?? $output['primary_committee'] ?? null;
                                $suggestedId = $output['suggested_subcommittee_id'] ?? null;
                                $rationale = $output['rationale'] ?? $output['summary'] ?? null;
                            @endphp
                            <div class="rounded-lg border border-amber-200 bg-amber-50/60 px-4 py-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold uppercase tracking-wider text-[10px] px-2 py-0.5 rounded bg-amber-200/80 text-amber-950">
                                            AI Advice Only · Never Changes State
                                        </span>
                                        <span class="font-mono text-[11px] text-amber-900">
                                            {{ $advice['run']['provider'] ?? 'model' }}/{{ $advice['run']['model'] ?? ($advice['run']['method'] ?? 'computed') }}
                                        </span>
                                    </div>
                                    <span class="text-[11px] text-amber-800">
                                        Confidence: {{ isset($output['confidence']) && is_numeric($output['confidence']) ? round((float) $output['confidence'] * 100).'%' : 'n/a' }}
                                    </span>
                                </div>
                                @if ($suggestedName || $rationale)
                                    <p class="mt-1.5 text-amber-950">
                                        @if ($suggestedName)
                                            <strong>Suggested routing:</strong> {{ $suggestedName }}@if ($suggestedId) ({{ $suggestedId }})@endif
                                            @if ($rationale) — @endif
                                        @endif
                                        {{ $rationale ?? '' }}
                                    </p>
                                @endif
                                <div class="mt-1 text-[11px] text-amber-800/90">
                                    Sources: {{ $sourceLabels !== [] ? implode(', ', $sourceLabels) : 'recorded in event log' }} · Uncertainty: {{ $uncertaintyLabel }}
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>
            @empty
                <div class="p-6 text-xs text-zinc-600 space-y-1">
                    <div class="font-semibold text-zinc-800">No 120th Congress bills referred yet</div>
                    <p>Bills populate automatically from the Clerk’s legislative feed after the 120th Congress convenes and adopts House Rules on January 3, 2027.</p>
                </div>
            @endforelse
        </div>
    </section>
</div>
