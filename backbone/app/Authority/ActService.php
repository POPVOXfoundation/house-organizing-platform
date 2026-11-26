<?php

namespace App\Authority;

use App\Ledger\EventDraft;
use App\Ledger\Hasher;
use App\Ledger\Ledger;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Accepts acts from people and turns the permitted ones into events.
 *
 * An act with one required signature is recorded at once. An act that
 * needs several signatures waits as a pending act until every required
 * party has signed the same version; only then is it recorded.
 */
class ActService
{
    public function __construct(
        protected ActRegistry $registry,
        protected AuthorityResolver $authority,
        protected Ledger $ledger,
    ) {}

    /**
     * @return array{status: 'recorded', event: LedgerEvent}|array{status: 'pending', pending: array}
     */
    public function submit(string $personId, string $typeName, array $payload, string $branch = Ledger::MAIN, ?CarbonImmutable $effectiveAt = null): array
    {
        $type = $this->registry->get($typeName);
        $payload = $this->validated($type, $payload);
        $store = $type->store($payload);
        $at = $this->effectiveAt($store, $branch, $effectiveAt);
        $context = new ActContext($branch, $at, $personId, $this->ledger, $this->authority);

        $type->check($payload, $context);
        $prepared = $type->prepare($payload, $context);

        $requirements = $type->requirements($prepared['payload']);
        $grant = $this->firstGrant($personId, $type, $requirements, $at, $branch)
            ?? throw new ActRejected($this->noAuthorityMessage($type, $requirements, $at), 'no_authority');

        $signedAt = Hasher::time(CarbonImmutable::now('UTC'));

        if (count($requirements) === 1) {
            return ['status' => 'recorded', 'event' => $this->record($type, $store, $branch, $at, $prepared, [$grant->toSignature($signedAt)], $grant)];
        }

        $pending = [
            'id' => (string) Str::uuid7(),
            'branch' => $branch,
            'act_type' => $type->name(),
            'object_id' => $type->objectId($prepared['payload']),
            'payload' => Hasher::canonical($prepared),
            'payload_hash' => hash('sha256', Hasher::canonical($prepared)),
            'effective_at' => $at->format('Y-m-d H:i:s.uP'),
            'required_capacities' => json_encode(array_map(fn ($r) => $r->toArray(), $requirements)),
            'signatures' => json_encode([$grant->toSignature($signedAt)]),
            'status' => 'awaiting_signatures',
            'event_id' => null,
            'created_at' => now(),
        ];
        DB::connection($store->connection())->table('pending_acts')->insert($pending);

        return ['status' => 'pending', 'pending' => $this->pendingView($store, $pending['id'])];
    }

    /**
     * Add a signature to a pending act. The signer must hold one of the
     * still-unsigned capacities as of the act's effective date.
     *
     * @return array{status: 'recorded', event: LedgerEvent}|array{status: 'pending', pending: array}
     */
    public function sign(string $personId, Store $store, string $pendingId, ?string $expectedPayloadHash = null): array
    {
        return DB::connection($store->connection())->transaction(function () use ($personId, $store, $pendingId, $expectedPayloadHash) {
            $db = DB::connection($store->connection());
            $row = $db->table('pending_acts')->where('id', $pendingId)->lockForUpdate()->first()
                ?? throw new ActRejected('No such pending act.', 'not_found');

            if ($row->status !== 'awaiting_signatures') {
                throw new ActRejected('This act is no longer awaiting signatures.', 'not_pending');
            }

            // Approval binds an exact version: a signer who reviewed a
            // different version cannot sign this one.
            if ($expectedPayloadHash !== null && ! hash_equals($row->payload_hash, $expectedPayloadHash)) {
                throw new ActRejected('The act has changed since you reviewed it.', 'version_mismatch');
            }
            if (hash('sha256', $row->payload) !== $row->payload_hash) {
                throw new ActRejected('The pending act does not match its recorded version.', 'integrity');
            }

            $type = $this->registry->get($row->act_type);
            $prepared = json_decode($row->payload, true);
            $at = CarbonImmutable::parse($row->effective_at)->utc();
            $signatures = json_decode($row->signatures, true);
            $requirements = $type->requirements($prepared['payload']);

            $signedKeys = array_map(fn ($s) => "{$s['capacity']}@{$s['office_id']}", $signatures);
            $open = array_values(array_filter($requirements, fn ($r) => ! in_array($r->key(), $signedKeys, true)));

            $grant = $this->firstGrant($personId, $type, $open, $at, $row->branch)
                ?? throw new ActRejected($this->noAuthorityMessage($type, $open, $at), 'no_authority');

            // Conditions are checked again at the final signature.
            $type->check($prepared['payload'], new ActContext($row->branch, $at, $personId, $this->ledger, $this->authority));

            $signatures[] = $grant->toSignature(Hasher::time(CarbonImmutable::now('UTC')));

            if (count($signatures) < count($requirements)) {
                $db->table('pending_acts')->where('id', $pendingId)->update(['signatures' => json_encode($signatures)]);

                return ['status' => 'pending', 'pending' => $this->pendingView($store, $pendingId)];
            }

            $initiator = $signatures[0];
            $initiatorGrant = new AuthorityGrant(
                $initiator['person_id'],
                new CapacityRequirement($initiator['capacity'], $initiator['office_id'], ''),
                $initiator['via'],
                $initiator['role_term_id'] ?? $initiator['delegation_id'],
            );
            $event = $this->record($type, $store, $row->branch, $at, $prepared, $signatures, $initiatorGrant, $pendingId);
            $db->table('pending_acts')->where('id', $pendingId)->update([
                'signatures' => json_encode($signatures), 'status' => 'recorded', 'event_id' => $event->id,
            ]);

            return ['status' => 'recorded', 'event' => $event];
        });
    }

    public function pendingView(Store $store, string $id): array
    {
        $row = DB::connection($store->connection())->table('pending_acts')->where('id', $id)->first();
        $prepared = json_decode($row->payload, true);

        return [
            'id' => $row->id,
            'store' => $store->value,
            'branch' => $row->branch,
            'act_type' => $row->act_type,
            'object_id' => $row->object_id,
            'payload' => $prepared['payload'],
            'payload_hash' => $row->payload_hash,
            'effective_at' => Hasher::time(CarbonImmutable::parse($row->effective_at)),
            'required_signatures' => json_decode($row->required_capacities, true),
            'signatures' => json_decode($row->signatures, true),
            'status' => $row->status,
            'event_id' => $row->event_id,
        ];
    }

    protected function record(ActType $type, Store $store, string $branch, CarbonImmutable $at, array $prepared, array $signatures, AuthorityGrant $actor, ?string $pendingId = null): LedgerEvent
    {
        $authority = $type->authority();
        if ($actor->via === 'delegation') {
            $authority['delegation_id'] = $actor->basisId;
        }
        if ($pendingId) {
            $authority['pending_act_id'] = $pendingId;
        }

        return $this->ledger->append($store, new EventDraft(
            eventClass: $type->eventClass(),
            actionType: $type->name(),
            authorityDomain: $type->domain(),
            objectType: $type->objectType(),
            objectId: $type->objectId($prepared['payload']),
            payload: $prepared['payload'],
            visibility: $type->visibilityFor($prepared['payload']),
            effectiveAt: $at,
            authorityBasis: $authority,
            congress: $prepared['congress'],
            actorPersonId: $actor->personId,
            actorCapacity: $actor->requirement->capacity,
            actorOfficeId: $actor->requirement->officeId,
            signatures: $signatures,
            objectVersion: $prepared['object_version'],
            causes: $prepared['causes'],
            advisoryRefs: $prepared['advisory_refs'],
        ), $branch);
    }

    protected function firstGrant(string $personId, ActType $type, array $requirements, CarbonImmutable $at, string $branch): ?AuthorityGrant
    {
        foreach ($requirements as $requirement) {
            if ($grant = $this->authority->resolve($personId, $requirement, $type->name(), $type->delegable(), $at, $branch)) {
                return $grant;
            }
        }

        return null;
    }

    protected function validated(ActType $type, array $payload): array
    {
        $validator = Validator::make($payload, $type->rules());
        if ($validator->fails()) {
            throw new ActRejected($validator->errors()->first(), 'invalid_payload');
        }

        return $validator->validated();
    }

    /**
     * On the main line, an act takes effect when it is submitted. Scenario
     * branches run on a simulated clock, so the caller supplies the moment,
     * which may not run backward past the branch's latest act.
     */
    protected function effectiveAt(Store $store, string $branch, ?CarbonImmutable $requested): CarbonImmutable
    {
        if (! $this->ledger->branchExists($store, $branch)) {
            throw new ActRejected("Unknown branch [{$branch}].", 'unknown_branch');
        }

        if ($branch === Ledger::MAIN || $requested === null) {
            return CarbonImmutable::now('UTC');
        }

        $latest = DB::connection($store->connection())->table('events')
            ->where('branch', $branch)->where('event_class', 'authorized_act')->max('effective_at');
        if ($latest && $requested->lt(CarbonImmutable::parse($latest))) {
            throw new ActRejected('A scenario act cannot take effect before the latest act on its branch.', 'clock');
        }

        return $requested->utc();
    }

    protected function noAuthorityMessage(ActType $type, array $requirements, CarbonImmutable $at): string
    {
        $needed = implode(' or ', array_map(fn ($r) => $r->label, $requirements));

        return "No authority for {$type->name()} as of {$at->toDateString()}: it requires {$needed}.";
    }
}
