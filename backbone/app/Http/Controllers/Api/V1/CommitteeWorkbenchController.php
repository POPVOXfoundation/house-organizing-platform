<?php

namespace App\Http\Controllers\Api\V1;

use App\Authority\ActRegistry;
use App\Ledger\Ledger;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Read-only Committee Workbench API for the public 120th Congress explorer.
 *
 * On scenario branches (e.g. 120-organizing), callers may toggle view=D
 * (Majority / Chair workspace reading house + party_d) or view=R (Minority /
 * Ranking Member workspace reading house + party_r). The opposing party store
 * is never queried. On the real main line, party stores remain strictly
 * inaccessible to anonymous viewers.
 */
class CommitteeWorkbenchController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $branch = $this->branch($request);
        $house = DB::connection('house');

        $committees = $house->table('committees')
            ->where('branch', $branch)
            ->whereNull('parent_id')
            ->whereNull('abolished_at')
            ->orderBy('name')
            ->get();

        $subCounts = $house->table('committees')
            ->where('branch', $branch)
            ->whereNotNull('parent_id')
            ->whereNull('abolished_at')
            ->selectRaw('parent_id, count(*) as total')
            ->groupBy('parent_id')
            ->pluck('total', 'parent_id');

        $seats = $house->table('committee_seats')
            ->where('branch', $branch)
            ->where('congress', 119)
            ->whereNull('ended_at')
            ->get()
            ->groupBy('committee_id');

        $returningIds = $house->table('election_results')
            ->where('branch', $branch)
            ->whereNotNull('winner_person_id')
            ->pluck('winner_person_id')
            ->flip();

        $data = $committees->map(function ($c) use ($subCounts, $seats, $returningIds) {
            $cSeats = $seats->get($c->id, collect());
            $dSeats = $cSeats->where('party', 'D');
            $rSeats = $cSeats->where('party', 'R');

            return [
                'id' => $c->id,
                'name' => $c->name,
                'kind' => $c->kind,
                'url' => self::json($c->attributes)['url'] ?? null,
                'subcommittee_count' => (int) ($subCounts[$c->id] ?? 0),
                'seats_119' => [
                    'total' => $cSeats->count(),
                    'D' => $dSeats->count(),
                    'R' => $rSeats->count(),
                    'D_returning' => $dSeats->filter(fn ($s) => $returningIds->has($s->person_id))->count(),
                    'R_returning' => $rSeats->filter(fn ($s) => $returningIds->has($s->person_id))->count(),
                ],
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'meta' => ['branch' => $branch, 'committee_count' => $data->count()],
        ]);
    }

    public function show(Request $request, string $id, Ledger $ledger, ActRegistry $acts): JsonResponse
    {
        $branch = $this->branch($request);
        $party = strtoupper((string) $request->query('view', 'D'));
        if (! in_array($party, ['D', 'R'], true)) {
            abort(422, 'The view parameter must be D or R.');
        }

        $partyStore = Store::forParty($party);
        $otherPartyStore = $party === 'D' ? Store::PartyR : Store::PartyD;

        // Real main line strictly enforces authenticated party membership.
        if ($branch === Ledger::MAIN) {
            $viewer = $this->viewer($request);
            if (! $viewer->canReadStore($partyStore, $branch)) {
                throw new AccessDeniedHttpException('Party views on the main line require an authenticated role in that party.');
            }
        }

        $house = DB::connection('house');
        $partyDb = DB::connection($partyStore->connection());
        $includeSimulated = filter_var($request->query('include_simulated', false), FILTER_VALIDATE_BOOLEAN);

        $simulatedHouseIds = $includeSimulated
            ? collect()
            : $house->table('events')
                ->where('branch', $branch)
                ->whereRaw("COALESCE((source->>'simulated')::boolean, false) = true")
                ->pluck('id')
                ->flip();

        $simulatedPartyIds = $includeSimulated
            ? collect()
            : $partyDb->table('events')
                ->where('branch', $branch)
                ->whereRaw("COALESCE((source->>'simulated')::boolean, false) = true")
                ->pluck('id')
                ->flip();

        $isRealHouse = fn (?string $eventId): bool => $includeSimulated || ($eventId !== null && ! $simulatedHouseIds->has($eventId));
        $isRealParty = fn (?string $eventId): bool => $includeSimulated || ($eventId !== null && ! $simulatedPartyIds->has($eventId));

        $committee = $house->table('committees')
            ->where('branch', $branch)
            ->where('id', $id)
            ->whereNull('parent_id')
            ->first() ?? throw new NotFoundHttpException("Unknown full committee [{$id}].");

        $isMajority = $party === 'D';

        // 1. Subcommittees & Party Contacts
        $subcommitteesRaw = $house->table('committees')
            ->where('branch', $branch)
            ->where('parent_id', $id)
            ->whereNull('abolished_at')
            ->orderBy('id')
            ->get();

        $contacts = $partyDb->table('committee_contacts')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderBy('id')
            ->get()
            ->filter(fn ($c) => $isRealParty($c->basis_event_id))
            ->map(fn ($c) => (array) $c + ['store' => $partyStore->value, 'visibility' => 'party'])
            ->values();

        // 2. Bills, Full-Committee Referrals, Subcommittee Referrals, and AI Advice
        $referrals = $house->table('referrals')
            ->where('branch', $branch)
            ->orderByDesc('effective_at')
            ->get()
            ->filter(function ($r) use ($id, $isRealHouse) {
                if (! $isRealHouse($r->event_id)) {
                    return false;
                }
                $list = self::json($r->committees) ?? [];

                return collect($list)->contains('committee_id', $id);
            })
            ->values();

        $billIds = $referrals->pluck('bill_id')->unique()->values()->all();
        $billsById = $billIds === []
            ? collect()
            : $house->table('bills')
                ->where('branch', $branch)
                ->whereIn('id', $billIds)
                ->get()
                ->filter(fn ($b) => $isRealHouse($b->basis_event_id))
                ->keyBy('id');
        $billIds = $billsById->keys()->all();

        $subReferrals = $house->table('committee_subcommittee_referrals')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderByDesc('effective_at')
            ->get()
            ->filter(fn ($sr) => $isRealHouse($sr->event_id))
            ->values();

        $subNameById = $subcommitteesRaw->pluck('name', 'id');

        // Pull machine inferences (advice) for these bills from the House event log
        $aiAdviceByBill = collect();
        if ($billIds !== []) {
            $aiAdviceByBill = collect($ledger->stream(Store::House, $branch))
                ->filter(fn (LedgerEvent $e) => $e->eventClass->value === 'machine_inference'
                    && $e->objectType === 'bill'
                    && in_array($e->objectId, $billIds, true))
                ->groupBy(fn (LedgerEvent $e) => $e->objectId)
                ->map(fn ($group) => $group->map(fn (LedgerEvent $e) => [
                    'event_id' => $e->id,
                    'event_class' => $e->eventClass->value,
                    'changes_state' => $e->changesState,
                    'action_type' => $e->actionType,
                    'authority_basis' => $e->authorityBasis,
                    'output' => $e->payload['output'] ?? null,
                    'run' => $e->payload['run'] ?? null,
                    'effective_at' => $e->effectiveAt->toIso8601String(),
                ])->values());
        }

        $bills = $referrals->map(function ($r) use ($billsById, $id, $subReferrals, $subNameById, $aiAdviceByBill) {
            $bill = $billsById->get($r->bill_id);
            if (! $bill) {
                return null;
            }
            $entry = collect(self::json($r->committees) ?? [])->firstWhere('committee_id', $id);
            $billSubs = $subReferrals->where('bill_id', $r->bill_id)->map(fn ($sr) => [
                'event_id' => $sr->event_id,
                'subcommittee_id' => $sr->subcommittee_id,
                'subcommittee_name' => $subNameById[$sr->subcommittee_id] ?? $sr->subcommittee_id,
                'note' => $sr->note,
                'effective_at' => $sr->effective_at,
            ])->values();

            return [
                'id' => $bill->id,
                'congress' => (int) $bill->congress,
                'number' => $bill->number,
                'title' => $bill->title,
                'version' => (int) $bill->version,
                'status' => $bill->status,
                'introduced_at' => $bill->introduced_at,
                'referral_type' => $entry['referral_type'] ?? 'primary',
                'referral_event_id' => $r->event_id,
                'referred_at' => $r->effective_at,
                'subcommittee_referrals' => $billSubs,
                'ai_advice' => $aiAdviceByBill->get($bill->id, collect())->all(),
            ];
        })->filter()->values();

        $subcommittees = $subcommitteesRaw->map(function ($s) use ($subReferrals, $contacts) {
            $attrs = self::json($s->attributes) ?? [];

            return [
                'id' => $s->id,
                'name' => $s->name,
                'jurisdiction' => $attrs['jurisdiction'] ?? null,
                'established_at' => $s->established_at,
                'basis_event_id' => $s->basis_event_id,
                'referred_bill_count' => $subReferrals->where('subcommittee_id', $s->id)->count(),
                'contacts' => $contacts->where('subcommittee_id', $s->id)->values()->all(),
            ];
        })->values();

        // 3. Rule X Jurisdiction Guide (use real 119th Rules baseline when excluding simulated rules)
        $jurisdictionQuery = $house->table('jurisdiction_entries')
            ->where('branch', $includeSimulated ? $branch : Ledger::MAIN)
            ->where('committee_id', $id)
            ->whereNull('superseded_at')
            ->orderBy('id')
            ->get();
        if ($jurisdictionQuery->isEmpty() && ! $includeSimulated) {
            $jurisdictionQuery = $house->table('jurisdiction_entries')
                ->where('branch', $branch)
                ->where('committee_id', $id)
                ->whereNull('superseded_at')
                ->orderBy('id')
                ->get();
        }
        $jurisdiction = $jurisdictionQuery->values();

        // 4. Committee Roster, Seniority & 2026 Election Transition Impact
        $roster = $this->buildRoster($house, $branch, $id);

        // 5. Hearing Tools (Published House meetings + Party-isolated drafts)
        $publishedMeetings = $house->table('committee_scheduled_meetings')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderBy('scheduled_at')
            ->get()
            ->filter(fn ($m) => $isRealHouse($m->basis_event_id))
            ->map(fn ($m) => [
                'id' => $m->id,
                'subcommittee_id' => $m->subcommittee_id,
                'subcommittee_name' => $m->subcommittee_id ? ($subNameById[$m->subcommittee_id] ?? $m->subcommittee_id) : 'Full Committee',
                'kind' => $m->kind,
                'title' => $m->title,
                'scheduled_at' => $m->scheduled_at,
                'location' => $m->location,
                'status' => $m->status,
                'notice_published_at' => $m->notice_published_at,
                'rule_citation' => $m->rule_citation,
                'witnesses' => self::json($m->witnesses) ?? [],
                'documents' => self::json($m->documents) ?? [],
                'summary' => $m->summary,
                'basis_event_id' => $m->basis_event_id,
                'store' => Store::House->value,
                'visibility' => 'public',
            ])->values();

        $partyMeetings = $partyDb->table('party_meetings')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderBy('target_date')
            ->get()
            ->filter(fn ($m) => $isRealParty($m->basis_event_id))
            ->map(fn ($m) => [
                'id' => $m->id,
                'subcommittee_id' => $m->subcommittee_id,
                'subcommittee_name' => $m->subcommittee_id ? ($subNameById[$m->subcommittee_id] ?? $m->subcommittee_id) : 'Full Committee',
                'kind' => $m->kind,
                'title' => $m->title,
                'target_date' => $m->target_date,
                'status' => $m->status,
                'notes' => $m->notes,
                'basis_event_id' => $m->basis_event_id,
                'store' => $partyStore->value,
                'visibility' => 'party',
            ])->values();

        // 6. Witness Directory (Published House witnesses + Party-isolated witness bench)
        $publishedWitnesses = $house->table('committee_witnesses')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderBy('name')
            ->get()
            ->filter(fn ($w) => $isRealHouse($w->basis_event_id))
            ->map(fn ($w) => [
                'id' => $w->id,
                'subcommittee_id' => $w->subcommittee_id,
                'name' => $w->name,
                'title' => $w->title,
                'organization' => $w->organization,
                'category' => $w->category,
                'bio' => $w->bio,
                'topics' => self::json($w->topics) ?? [],
                'appearances' => self::json($w->appearances) ?? [],
                'basis_event_id' => $w->basis_event_id,
                'store' => Store::House->value,
                'visibility' => 'public',
            ])->values();

        $partyWitnesses = $partyDb->table('party_witnesses')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderBy('name')
            ->get()
            ->filter(fn ($w) => $isRealParty($w->basis_event_id))
            ->map(fn ($w) => [
                'id' => $w->id,
                'subcommittee_id' => $w->subcommittee_id,
                'name' => $w->name,
                'title' => $w->title,
                'organization' => $w->organization,
                'category' => $w->category,
                'status' => $w->status,
                'topics' => self::json($w->topics) ?? [],
                'notes' => $w->notes,
                'basis_event_id' => $w->basis_event_id,
                'store' => $partyStore->value,
                'visibility' => 'party',
            ])->values();

        // 7. Oversight Feeds & Letters (live real observations only unless include_simulated=true)
        $oversightItems = $house->table('committee_oversight_items')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderByDesc('item_date')
            ->get()
            ->filter(fn ($item) => $isRealHouse($item->basis_event_id))
            ->map(function ($item) {
                $metadata = self::json($item->metadata) ?? [];

                return [
                    'id' => $item->id,
                    'kind' => $item->kind,
                    'source_system' => $item->source_system,
                    'external_id' => $item->external_id,
                    'title' => $item->title,
                    'agency_or_court' => $item->agency_or_court,
                    'status' => $item->status,
                    'item_date' => $item->item_date,
                    'due_date' => $item->due_date,
                    'url' => $item->url,
                    'summary' => $item->summary,
                    'jurisdiction_citation' => $item->jurisdiction_citation,
                    'live' => (bool) ($metadata['live'] ?? false),
                    'metadata' => $metadata,
                    'basis_event_id' => $item->basis_event_id,
                    'store' => Store::House->value,
                ];
            });

        $selectFeed = function (string $kind) use ($oversightItems, $includeSimulated) {
            $subset = $oversightItems->where('kind', $kind);
            $live = $subset->where('live', true);
            if (in_array($kind, ['gao_report', 'crs_report', 'cbo_report'], true)) {
                $live = $live->filter(function (array $item) {
                    $kws = $item['metadata']['matched_keywords'] ?? [];
                    if ($kws === []) {
                        return true;
                    }

                    return \App\Ingest\OversightFeeds::matchedKeywords($item['title'].' '.($item['summary'] ?? ''), $kws) !== [];
                })->take(4);
            }

            if (! $includeSimulated) {
                return $live->values();
            }

            return ($live->isNotEmpty() ? $live : $subset)->values();
        };

        $committeeLetters = $house->table('committee_oversight_letters')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderByDesc('sent_on')
            ->get()
            ->filter(fn ($l) => $isRealHouse($l->basis_event_id))
            ->map(fn ($l) => [
                'id' => $l->id,
                'subject' => $l->subject,
                'recipient' => $l->recipient,
                'recipient_agency' => $l->recipient_agency,
                'signatories' => self::json($l->signatories) ?? [],
                'bipartisan' => (bool) $l->bipartisan,
                'sent_on' => $l->sent_on,
                'due_on' => $l->due_on,
                'response_status' => $l->response_status,
                'responded_on' => $l->responded_on,
                'summary' => $l->summary,
                'basis_event_id' => $l->basis_event_id,
                'store' => Store::House->value,
                'visibility' => 'public',
            ])->values();

        $partyLetters = $partyDb->table('party_oversight_letters')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderByDesc('sent_on')
            ->get()
            ->filter(fn ($l) => $isRealParty($l->basis_event_id))
            ->map(fn ($l) => [
                'id' => $l->id,
                'subject' => $l->subject,
                'recipient' => $l->recipient,
                'recipient_agency' => $l->recipient_agency,
                'signatories' => self::json($l->signatories) ?? [],
                'bipartisan' => false,
                'sent_on' => $l->sent_on,
                'due_on' => $l->due_on,
                'response_status' => $l->response_status,
                'responded_on' => $l->responded_on,
                'summary' => $l->summary,
                'basis_event_id' => $l->basis_event_id,
                'store' => $partyStore->value,
                'visibility' => 'party',
            ])->values();

        // 8. Knowledge Base (Shared institutional entries + Party-isolated memos)
        $institutionalKb = $house->table('committee_knowledge_entries')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderBy('id')
            ->get()
            ->map(fn ($k) => [
                'id' => $k->id,
                'category' => $k->category,
                'title' => $k->title,
                'citation' => $k->citation,
                'summary' => $k->summary,
                'body' => $k->body,
                'tags' => self::json($k->tags) ?? [],
                'effective_date' => $k->effective_date,
                'basis_event_id' => $k->basis_event_id,
                'store' => Store::House->value,
                'visibility' => 'public',
            ])->values();

        $partyKb = $partyDb->table('party_knowledge_entries')
            ->where('branch', $branch)
            ->where('committee_id', $id)
            ->orderBy('id')
            ->get()
            ->map(fn ($k) => [
                'id' => $k->id,
                'category' => $k->category,
                'title' => $k->title,
                'summary' => $k->summary,
                'body' => $k->body,
                'tags' => self::json($k->tags) ?? [],
                'basis_event_id' => $k->basis_event_id,
                'store' => $partyStore->value,
                'visibility' => 'party',
            ])->values();

        // 9. Authority Matrix for this View (explicitly grounded in ActRegistry)
        $authorityActions = $this->authorityMatrix($acts, $isMajority, $partyStore);

        return response()->json([
            'data' => [
                'committee' => [
                    'id' => $committee->id,
                    'name' => $committee->name,
                    'kind' => $committee->kind,
                    'url' => self::json($committee->attributes)['url'] ?? null,
                    'established_at' => $committee->established_at,
                    'basis_event_id' => $committee->basis_event_id,
                ],
                'perspective' => [
                    'party' => $party,
                    'party_name' => $party === 'D' ? 'Democratic' : 'Republican',
                    'status' => $isMajority ? 'majority' : 'minority',
                    'role_label' => $isMajority ? 'Majority · Chair Workspace' : 'Minority · Ranking Member Workspace',
                    'party_store' => $partyStore->value,
                    'inaccessible_store' => $otherPartyStore->value,
                    'can_exercise_chair_acts' => $isMajority,
                    'read_only_public_demo' => true,
                    'authority_summary' => $isMajority
                        ? 'Chair holds institutional authority to establish/rename subcommittees, refer bills to subcommittees, and notice hearings (Rule XI). Majority drafts, staff contacts, witness bench, and strategy memos stay isolated in party_d.'
                        : 'Chair-only institutional acts are read-only in Minority view. Ranking Member exercises Rule XI cl. 2(j)(1) minority witness rights and Rule XI cl. 2(l) minority views; Minority staff, witnesses, oversight letters, and 119th archives stay isolated in party_r.',
                    'actions' => $authorityActions,
                ],
                'subcommittees' => $subcommittees,
                'contacts' => $contacts,
                'bills' => $bills,
                'jurisdiction' => $jurisdiction,
                'roster' => $roster,
                'hearings' => [
                    'published' => $publishedMeetings,
                    'party_drafts' => $partyMeetings,
                ],
                'witnesses' => [
                    'published' => $publishedWitnesses,
                    'party_bench' => $partyWitnesses,
                ],
                'oversight' => [
                    'regulations' => $selectFeed('regulation'),
                    'court_cases' => $selectFeed('court_case'),
                    'reports_due' => $selectFeed('report_due'),
                    'gao_reports' => $selectFeed('gao_report'),
                    'crs_reports' => $selectFeed('crs_report'),
                    'cbo_reports' => $selectFeed('cbo_report'),
                    'letters' => [
                        'committee' => $committeeLetters,
                        'party' => $partyLetters,
                    ],
                ],
                'knowledge_base' => [
                    'institutional' => $institutionalKb,
                    'party_memos' => $partyKb,
                ],
                'ledger_verification' => [
                    'house' => $ledger->verify(Store::House, $branch),
                    'party' => $ledger->verify($partyStore, $branch),
                ],
            ],
            'meta' => [
                'branch' => $branch,
                'simulated_scenario' => $branch !== Ledger::MAIN,
                'view' => $party,
                'stores_read' => [Store::House->value, $partyStore->value],
                'store_excluded' => $otherPartyStore->value,
                'data_retention' => 'none (public read-only explorer)',
            ],
        ]);
    }

    protected function buildRoster($house, string $branch, string $committeeId): array
    {
        $seats = $house->table('committee_seats')
            ->where('branch', $branch)
            ->where('committee_id', $committeeId)
            ->where('congress', 119)
            ->whereNull('ended_at')
            ->orderBy('party')
            ->orderBy('rank')
            ->get()
            ->unique('person_id')
            ->values();

        $personIds = $seats->pluck('person_id')->unique()->values()->all();
        $people = $personIds === []
            ? collect()
            : $house->table('people')->where('branch', $branch)->whereIn('id', $personIds)->get()->keyBy('id');

        $elections = $house->table('election_results')->where('branch', $branch)->get();
        $wonByPerson = $elections->whereNotNull('winner_person_id')->keyBy('winner_person_id');
        $byDistrict = $elections->keyBy(fn ($e) => $e->state.'-'.$e->district);

        $buildPartyList = function (string $party) use ($seats, $people, $wonByPerson, $byDistrict) {
            $returningRank = 0;

            return $seats->where('party', $party)->sortBy('rank')->values()->map(function ($s) use ($people, $wonByPerson, $byDistrict, &$returningRank) {
                $person = $people->get($s->person_id);
                $attrs = $person ? (self::json($person->attributes) ?? []) : [];

                $won = $wonByPerson->has($s->person_id);
                $districtKey = $person && $person->state !== null && $person->district !== null
                    ? $person->state.'-'.$person->district
                    : null;
                $race = $districtKey ? $byDistrict->get($districtKey) : null;

                if ($won) {
                    $status = 'returning';
                    $note = 'Re-elected to 120th Congress';
                    $returningRank++;
                } elseif ($race && $race->status === 'uncalled') {
                    $status = 'uncalled';
                    $note = 'Race not yet called';
                } elseif ($race && $race->winner_name) {
                    $status = 'not_returning';
                    $note = "Seat won by {$race->winner_name} ({$race->winner_party})";
                } else {
                    $status = 'not_returning';
                    $note = 'Not returning in 120th Congress';
                }

                return [
                    'person_id' => $s->person_id,
                    'name' => $person?->name ?? $s->person_id,
                    'party' => $s->party,
                    'state' => $person?->state,
                    'district' => $person?->district,
                    'rank_119' => $s->rank !== null ? (int) $s->rank : null,
                    'position_119' => $s->position,
                    'photo_url' => $attrs['photo_url'] ?? null,
                    'house_terms' => $attrs['house_terms'] ?? null,
                    'election_status' => $status,
                    'election_note' => $note,
                    'projected_rank_120' => $status === 'returning' ? $returningRank : null,
                    'basis_event_id' => $s->basis_event_id,
                ];
            })->values();
        };

        $dList = $buildPartyList('D');
        $rList = $buildPartyList('R');

        $ratioEvent = $house->table('events')
            ->where('branch', $branch)
            ->where('action_type', 'ratio.agreed')
            ->where('object_id', "ratio:120:{$committeeId}")
            ->orderByDesc('sequence')
            ->first();

        return [
            'democratic' => $dList->all(),
            'republican' => $rList->all(),
            'summary' => [
                'total_119' => $dList->count() + $rList->count(),
                'd_119' => $dList->count(),
                'r_119' => $rList->count(),
                'd_returning' => $dList->where('election_status', 'returning')->count(),
                'd_departing' => $dList->where('election_status', 'not_returning')->count(),
                'r_returning' => $rList->where('election_status', 'returning')->count(),
                'r_departing' => $rList->where('election_status', 'not_returning')->count(),
                'd_senior_returning' => $dList->firstWhere('election_status', 'returning')['name'] ?? null,
                'r_senior_returning' => $rList->firstWhere('election_status', 'returning')['name'] ?? null,
                'ratio_agreed' => $ratioEvent ? (self::json($ratioEvent->payload)['seats'] ?? null) : null,
            ],
        ];
    }

    protected function authorityMatrix(ActRegistry $acts, bool $isMajority, Store $partyStore): array
    {
        $chairActs = [
            'subcommittee.established' => 'Establish Subcommittee',
            'subcommittee.renamed' => 'Rename Subcommittee',
            'subcommittee.abolished' => 'Abolish Subcommittee',
            'subcommittee.referral_made' => 'Refer Bill to Subcommittee',
            'committee.meeting_published' => 'Publish Hearing / Markup Notice',
            'oversight.letter_recorded' => 'Record Official Full-Committee Letter',
        ];

        $rows = [];
        foreach ($chairActs as $name => $label) {
            if (! $acts->has($name)) {
                continue;
            }
            $act = $acts->get($name);
            $rows[] = [
                'act_type' => $name,
                'label' => $label,
                'store' => Store::House->value,
                'authority_citation' => $act->authority()['citation'] ?? '',
                'delegable_by' => $act->delegableCapacity(),
                'authorized_in_view' => $isMajority,
                'view_note' => $isMajority
                    ? 'Authorized for Committee Chair in production (read-only in public explorer).'
                    : 'Majority Chair authority only — read-only in Minority view.',
            ];
        }

        if ($acts->has('party.oversight_letter_recorded')) {
            $act = $acts->get('party.oversight_letter_recorded');
            $rows[] = [
                'act_type' => 'party.oversight_letter_recorded',
                'label' => $isMajority ? 'Log Majority Party Oversight Letter' : 'Log Minority Ranking Member Oversight Letter',
                'store' => $partyStore->value,
                'authority_citation' => $act->authority()['citation'] ?? '',
                'delegable_by' => null,
                'authorized_in_view' => true,
                'view_note' => "Recorded exclusively in {$partyStore->value}; never enters the House store or opposing party store.",
            ];
        }

        return $rows;
    }
}
