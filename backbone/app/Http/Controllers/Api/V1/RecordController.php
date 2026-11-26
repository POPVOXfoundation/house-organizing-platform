<?php

namespace App\Http\Controllers\Api\V1;

use App\Authority\AuthorityResolver;
use App\Ledger\Ledger;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The House record as computed from events: people, committees, bills and
 * the state of each Congress. Every row names the event it rests on.
 */
class RecordController extends Controller
{
    public function people(Request $request): JsonResponse
    {
        $branch = $this->branch($request);
        $q = $this->house('people', $branch)->orderBy('name');
        foreach (['party', 'state', 'kind'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }

        return response()->json(['data' => $q->get()->map(fn ($p) => $this->personRow($p)), 'meta' => ['branch' => $branch]]);
    }

    public function person(Request $request, string $id): JsonResponse
    {
        $branch = $this->branch($request);
        $p = $this->house('people', $branch)->where('id', $id)->first() ?? throw new NotFoundHttpException;

        return response()->json(['data' => $this->personRow($p) + [
            'roles' => $this->house('role_terms', $branch)->where('person_id', $id)->orderBy('starts_at')->get(),
            'committee_seats' => $this->house('committee_seats', $branch)->where('person_id', $id)->whereNull('ended_at')->get(),
        ], 'meta' => ['branch' => $branch]]);
    }

    public function committees(Request $request): JsonResponse
    {
        $branch = $this->branch($request);
        $rows = $this->house('committees', $branch)->whereNull('abolished_at')->orderBy('id')->get();

        return response()->json(['data' => $rows->map(fn ($c) => $this->committeeRow($c)), 'meta' => ['branch' => $branch]]);
    }

    public function committee(Request $request, string $id): JsonResponse
    {
        $branch = $this->branch($request);
        $c = $this->house('committees', $branch)->where('id', $id)->first() ?? throw new NotFoundHttpException;

        return response()->json(['data' => $this->committeeRow($c) + [
            'subcommittees' => $this->house('committees', $branch)->where('parent_id', $id)->whereNull('abolished_at')->orderBy('id')->get()
                ->map(fn ($s) => $this->committeeRow($s)),
            'jurisdiction' => $this->house('jurisdiction_entries', $branch)->where('committee_id', $id)->whereNull('superseded_at')->orderBy('id')->get(),
            'seats' => $this->house('committee_seats', $branch)->where('committee_id', $id)->whereNull('ended_at')
                ->orderBy('party')->orderBy('rank')->get(),
            'leadership' => $this->house('role_terms', $branch)->where('office_id', "committee:{$id}")->whereNull('ends_at')->get(),
        ], 'meta' => ['branch' => $branch]]);
    }

    public function bills(Request $request): JsonResponse
    {
        $branch = $this->branch($request);
        $q = $this->house('bills', $branch)->orderBy('introduced_at');
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }

        return response()->json(['data' => $q->get(), 'meta' => ['branch' => $branch]]);
    }

    /**
     * A bill with its referrals, and the advice on it that this viewer may
     * see. Advice is labeled by class so it is never mistaken for an act.
     */
    public function bill(Request $request, string $id, Ledger $ledger): JsonResponse
    {
        $branch = $this->branch($request);
        $bill = $this->house('bills', $branch)->where('id', $id)->first() ?? throw new NotFoundHttpException;
        $viewer = $this->viewer($request);

        $advice = array_values(array_map(fn (LedgerEvent $e) => $e->toArray(), array_filter(
            $ledger->stream(Store::House, $branch),
            fn (LedgerEvent $e) => $e->objectId === $id && ! $e->changesState
                && in_array($e->eventClass->value, ['machine_inference', 'professional_recommendation'], true)
                && $viewer->canRead($e, $branch),
        )));

        return response()->json(['data' => (array) $bill + [
            'referrals' => $this->house('referrals', $branch)->where('bill_id', $id)->orderBy('effective_at')->get()
                ->map(fn ($r) => array_merge((array) $r, ['committees' => self::json($r->committees)])),
            'advice' => $advice,
        ], 'meta' => ['branch' => $branch]]);
    }

    public function congress(Request $request, int $congress): JsonResponse
    {
        $branch = $this->branch($request);
        $state = $this->house('congress_state', $branch)->where('congress', $congress)->first();

        return response()->json(['data' => [
            'congress' => $congress,
            'convened_at' => $state?->convened_at,
            'rules_adopted_at' => $state?->rules_adopted_at,
            'rules_version' => $state?->rules_version,
            'speaker' => app(AuthorityResolver::class)->holder('speaker', 'office:speaker', $this->branchNow($branch), $branch),
        ], 'meta' => ['branch' => $branch]]);
    }

    /** The viewer's own person record, roles, and which stores they can read. */
    public function me(Request $request): JsonResponse
    {
        $branch = $this->branch($request);
        $viewer = $this->viewer($request);

        return response()->json(['data' => [
            'person_id' => $viewer->personId,
            'offices' => $viewer->offices($branch),
            'readable_stores' => array_values(array_map(fn (Store $s) => $s->value, array_filter(Store::cases(), fn ($s) => $viewer->canReadStore($s, $branch)))),
        ], 'meta' => ['branch' => $branch]]);
    }

    /**
     * Delegations are internal: a viewer sees those they granted or
     * received, and those of offices where they hold a role.
     */
    public function delegations(Request $request): JsonResponse
    {
        $branch = $this->branch($request);
        $viewer = $this->viewer($request);
        $person = $viewer->personId ?? throw new NotFoundHttpException;

        $rows = collect();
        foreach (Store::cases() as $store) {
            if (! $viewer->canReadStore($store, $branch)) {
                continue;
            }
            $rows = $rows->concat(DB::connection($store->connection())->table('delegations')->where('branch', $branch)
                ->where(fn ($q) => $q->where('grantor_person_id', $person)->orWhere('grantee_person_id', $person))
                ->get()->map(fn ($d) => array_merge((array) $d, ['store' => $store->value, 'act_types' => self::json($d->act_types), 'scope' => self::json($d->scope)])));
        }

        return response()->json(['data' => $rows->values(), 'meta' => ['branch' => $branch]]);
    }

    /**
     * The present moment on a branch. A scenario branch runs on a simulated
     * clock, so its present is its latest event if that is later than now.
     */
    protected function branchNow(string $branch): CarbonImmutable
    {
        $latest = DB::connection('house')->table('events')->where('branch', $branch)->max('effective_at');

        return $latest ? CarbonImmutable::now('UTC')->max(CarbonImmutable::parse($latest)) : CarbonImmutable::now('UTC');
    }

    protected function house(string $table, string $branch)
    {
        return DB::connection('house')->table($table)->where('branch', $branch);
    }

    protected function personRow(object $p): array
    {
        return array_merge((array) $p, ['attributes' => self::json($p->attributes)]);
    }

    protected function committeeRow(object $c): array
    {
        return array_merge((array) $c, ['attributes' => self::json($c->attributes)]);
    }
}
