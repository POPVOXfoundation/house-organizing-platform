<?php

namespace App\Ledger;

use App\Projections\ProjectorRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The only way anything is written to a store's event log.
 *
 * Appending assigns the next sequence number on the branch, chains the
 * event to the previous event's hash, signs it, and updates the read
 * tables in the same transaction. Nothing in the log is ever edited.
 */
class Ledger
{
    public const MAIN = 'main';

    public function __construct(protected ProjectorRegistry $projectors) {}

    public function append(Store $store, EventDraft $draft, string $branch = self::MAIN): LedgerEvent
    {
        $this->guardInvariants($store, $draft, $branch);

        return $this->db($store)->transaction(function () use ($store, $draft, $branch) {
            $db = $this->db($store);
            $db->select('select pg_advisory_xact_lock(hashtext(?))', ["{$store->value}:events:{$branch}"]);

            $branchRow = $db->table('branches')->where('name', $branch)->first()
                ?? throw new InvalidArgumentException("Unknown branch [{$branch}] in the {$store->value} store.");

            $head = $db->table('events')->where('branch', $branch)->orderByDesc('sequence')->first(['sequence', 'hash']);
            $sequence = $head ? $head->sequence + 1 : ((int) $branchRow->fork_sequence) + 1;
            $prevHash = $head?->hash ?? $branchRow->fork_hash ?? Hasher::GENESIS;

            $event = new LedgerEvent(
                store: $store,
                id: (string) Str::uuid7(),
                branch: $branch,
                sequence: $sequence,
                eventClass: $draft->eventClass,
                actionType: $draft->actionType,
                authorityDomain: $draft->authorityDomain,
                congress: $draft->congress,
                actorPersonId: $draft->actorPersonId,
                actorCapacity: $draft->actorCapacity,
                actorOfficeId: $draft->actorOfficeId,
                authorityBasis: $draft->authorityBasis,
                signatures: $draft->signatures,
                objectType: $draft->objectType,
                objectId: $draft->objectId,
                objectVersion: $draft->objectVersion,
                payload: $draft->payload,
                source: $draft->source,
                causes: $draft->causes,
                correctsEventId: $draft->correctsEventId,
                advisoryRefs: $draft->advisoryRefs,
                visibility: $draft->visibility,
                changesState: $draft->eventClass->isStateChangingAct(),
                effectiveAt: $draft->effectiveAt->utc(),
                recordedAt: CarbonImmutable::now('UTC'),
                schemaVersion: (int) config('ledger.schema_version'),
                prevHash: $prevHash,
                hash: '',
                signature: '',
                keyId: (string) config('ledger.key_id'),
            );

            $hash = Hasher::hash($prevHash, $event->hashedFields());
            $row = $event->hashedFields();
            // Bind full-precision timestamps; the default binding drops
            // microseconds, which would break the hash on verification.
            $row['effective_at'] = $event->effectiveAt->format('Y-m-d H:i:s.uP');
            $row['recorded_at'] = $event->recordedAt->format('Y-m-d H:i:s.uP');
            foreach (['authority_basis', 'signatures', 'payload', 'source', 'causes', 'advisory_refs'] as $json) {
                $row[$json] = $row[$json] === null ? null : Hasher::canonical($row[$json]);
            }
            $row += [
                'prev_hash' => $prevHash,
                'hash' => $hash,
                'signature' => Hasher::sign($hash),
                'key_id' => $event->keyId,
            ];

            $db->table('events')->insert($row);

            $recorded = LedgerEvent::fromRow($store, (object) $db->table('events')->where('id', $event->id)->first());
            $this->projectors->apply($recorded);

            return $recorded;
        });
    }

    /**
     * Rules that hold for every event, whatever code tries to write it.
     */
    protected function guardInvariants(Store $store, EventDraft $draft, string $branch): void
    {
        // Party work product never enters the House store.
        if ($store === Store::House && $draft->visibility === Visibility::Party) {
            throw new InvalidArgumentException('Party records cannot be written to the House store.');
        }

        if ($store !== Store::House && $draft->authorityDomain === AuthorityDomain::House && $draft->eventClass === EventClass::AuthorizedAct) {
            throw new InvalidArgumentException('House acts cannot be recorded in a party store.');
        }

        // An observation must say where it came from.
        if ($draft->eventClass === EventClass::SourceObservation && empty($draft->source['system'])) {
            throw new InvalidArgumentException('A source observation must name its source system.');
        }

        // Simulated sources may only write to scenario branches.
        if ($branch === self::MAIN && ($draft->source['simulated'] ?? false)) {
            throw new InvalidArgumentException('Simulated observations cannot be written to the main line.');
        }

        // Acts, drafts, recommendations and reviews are always attributable to
        // a named person. A machine is never recorded as the actor.
        $personal = [EventClass::AuthorizedAct, EventClass::OfficeLocalRecord, EventClass::ProfessionalRecommendation, EventClass::ReviewedEnrichment];
        if (in_array($draft->eventClass, $personal, true) && blank($draft->actorPersonId)) {
            throw new InvalidArgumentException("A {$draft->eventClass->value} must name the person who acted.");
        }

        if ($draft->eventClass === EventClass::MachineInference && $draft->actorPersonId !== null) {
            throw new InvalidArgumentException('A machine inference cannot be attributed to a person.');
        }
    }

    /**
     * Fork a scenario branch from the current head of its parent.
     */
    public function createBranch(Store $store, string $name, string $purpose, string $parent = self::MAIN): void
    {
        if ($name === self::MAIN || ! preg_match('/^[a-z0-9][a-z0-9-]{1,62}$/', $name)) {
            throw new InvalidArgumentException("Invalid branch name [{$name}].");
        }

        $this->db($store)->transaction(function () use ($store, $name, $purpose, $parent) {
            $db = $this->db($store);
            $parentRow = $db->table('branches')->where('name', $parent)->first()
                ?? throw new InvalidArgumentException("Unknown parent branch [{$parent}].");
            $head = $db->table('events')->where('branch', $parent)->orderByDesc('sequence')->first(['sequence', 'hash']);

            $db->table('branches')->insert([
                'name' => $name,
                'parent' => $parent,
                'fork_sequence' => $head->sequence ?? $parentRow->fork_sequence ?? 0,
                'fork_hash' => $head->hash ?? $parentRow->fork_hash ?? Hasher::GENESIS,
                'purpose' => $purpose,
                'created_at' => now(),
            ]);
        });

        $this->projectors->rebuild($store, $name, $this->stream($store, $name));
    }

    /**
     * Remove a scenario branch and everything computed from it. The main
     * line can never be removed; the database refuses.
     */
    public function removeBranch(Store $store, string $name): void
    {
        if ($name === self::MAIN) {
            throw new InvalidArgumentException('The main line cannot be removed.');
        }

        $this->db($store)->transaction(function () use ($store, $name) {
            $db = $this->db($store);
            if ($db->table('branches')->where('parent', $name)->exists()) {
                throw new InvalidArgumentException("Branch [{$name}] has branches forked from it.");
            }
            $db->table('events')->where('branch', $name)->delete();
            $db->table('pending_acts')->where('branch', $name)->delete();
            $this->projectors->reset($store, $name);
            $db->table('branches')->where('name', $name)->delete();
        });
    }

    /** Recompute a branch's read tables from its events. */
    public function rebuildProjections(Store $store, string $branch = self::MAIN): void
    {
        $this->db($store)->transaction(fn () => $this->projectors->rebuild($store, $branch, $this->stream($store, $branch)));
    }

    public function branchExists(Store $store, string $branch): bool
    {
        return $this->db($store)->table('branches')->where('name', $branch)->exists();
    }

    /**
     * Every event that makes up a branch's history: its parent's history up
     * to the fork, then its own events.
     *
     * @return list<LedgerEvent>
     */
    public function stream(Store $store, string $branch = self::MAIN): array
    {
        $db = $this->db($store);
        $branchRow = $db->table('branches')->where('name', $branch)->first()
            ?? throw new InvalidArgumentException("Unknown branch [{$branch}].");

        $inherited = [];
        if ($branchRow->parent !== null) {
            $inherited = array_values(array_filter(
                $this->stream($store, $branchRow->parent),
                fn (LedgerEvent $e) => $e->sequence <= (int) $branchRow->fork_sequence,
            ));
        }

        $own = $db->table('events')->where('branch', $branch)->orderBy('sequence')->get()
            ->map(fn ($row) => LedgerEvent::fromRow($store, $row))->all();

        return [...$inherited, ...$own];
    }

    public function find(Store $store, string $eventId): ?LedgerEvent
    {
        $row = $this->db($store)->table('events')->where('id', $eventId)->first();

        return $row ? LedgerEvent::fromRow($store, $row) : null;
    }

    /**
     * Recompute every hash and signature on a branch's own events.
     *
     * @return array{ok: bool, store: string, branch: string, checked: int, failure: ?array}
     */
    public function verify(Store $store, string $branch = self::MAIN): array
    {
        $db = $this->db($store);
        $branchRow = $db->table('branches')->where('name', $branch)->first()
            ?? throw new InvalidArgumentException("Unknown branch [{$branch}].");

        $expectedPrev = $branchRow->fork_hash ?? Hasher::GENESIS;
        $expectedSequence = ((int) $branchRow->fork_sequence) + 1;
        $checked = 0;

        foreach ($db->table('events')->where('branch', $branch)->orderBy('sequence')->cursor() as $row) {
            $event = LedgerEvent::fromRow($store, $row);
            $problem = match (true) {
                $event->sequence !== $expectedSequence => 'sequence gap',
                $event->prevHash !== $expectedPrev => 'previous hash does not match',
                Hasher::hash($event->prevHash, $event->hashedFields()) !== $event->hash => 'event contents do not match their hash',
                ! hash_equals(Hasher::sign($event->hash), $event->signature) => 'signature does not match',
                default => null,
            };

            if ($problem !== null) {
                return [
                    'ok' => false, 'store' => $store->value, 'branch' => $branch, 'checked' => $checked,
                    'failure' => ['event_id' => $event->id, 'sequence' => $event->sequence, 'problem' => $problem],
                ];
            }

            $expectedPrev = $event->hash;
            $expectedSequence++;
            $checked++;
        }

        return ['ok' => true, 'store' => $store->value, 'branch' => $branch, 'checked' => $checked, 'failure' => null];
    }

    protected function db(Store $store)
    {
        return DB::connection($store->connection());
    }
}
