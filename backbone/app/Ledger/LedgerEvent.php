<?php

namespace App\Ledger;

use Carbon\CarbonImmutable;

/**
 * A recorded event, read back from a store.
 */
final class LedgerEvent
{
    public function __construct(
        public readonly Store $store,
        public readonly string $id,
        public readonly string $branch,
        public readonly int $sequence,
        public readonly EventClass $eventClass,
        public readonly string $actionType,
        public readonly AuthorityDomain $authorityDomain,
        public readonly ?int $congress,
        public readonly ?string $actorPersonId,
        public readonly ?string $actorCapacity,
        public readonly ?string $actorOfficeId,
        public readonly array $authorityBasis,
        public readonly array $signatures,
        public readonly string $objectType,
        public readonly string $objectId,
        public readonly ?int $objectVersion,
        public readonly array $payload,
        public readonly ?array $source,
        public readonly array $causes,
        public readonly ?string $correctsEventId,
        public readonly array $advisoryRefs,
        public readonly Visibility $visibility,
        public readonly bool $changesState,
        public readonly CarbonImmutable $effectiveAt,
        public readonly CarbonImmutable $recordedAt,
        public readonly int $schemaVersion,
        public readonly string $prevHash,
        public readonly string $hash,
        public readonly string $signature,
        public readonly string $keyId,
    ) {}

    public static function fromRow(Store $store, object $row): self
    {
        $json = fn ($value) => $value === null ? null : (is_array($value) ? $value : json_decode($value, true));

        return new self(
            store: $store,
            id: $row->id,
            branch: $row->branch,
            sequence: (int) $row->sequence,
            eventClass: EventClass::from($row->event_class),
            actionType: $row->action_type,
            authorityDomain: AuthorityDomain::from($row->authority_domain),
            congress: $row->congress === null ? null : (int) $row->congress,
            actorPersonId: $row->actor_person_id,
            actorCapacity: $row->actor_capacity,
            actorOfficeId: $row->actor_office_id,
            authorityBasis: $json($row->authority_basis) ?? [],
            signatures: $json($row->signatures) ?? [],
            objectType: $row->object_type,
            objectId: $row->object_id,
            objectVersion: $row->object_version === null ? null : (int) $row->object_version,
            payload: $json($row->payload) ?? [],
            source: $json($row->source),
            causes: $json($row->causes) ?? [],
            correctsEventId: $row->corrects_event_id,
            advisoryRefs: $json($row->advisory_refs) ?? [],
            visibility: Visibility::from($row->visibility),
            changesState: (bool) $row->changes_state,
            effectiveAt: CarbonImmutable::parse($row->effective_at)->utc(),
            recordedAt: CarbonImmutable::parse($row->recorded_at)->utc(),
            schemaVersion: (int) $row->schema_version,
            prevHash: $row->prev_hash,
            hash: $row->hash,
            signature: $row->signature,
            keyId: $row->key_id,
        );
    }

    /** The fields covered by the hash, in the form they were hashed. */
    public function hashedFields(): array
    {
        return [
            'id' => $this->id,
            'branch' => $this->branch,
            'sequence' => $this->sequence,
            'event_class' => $this->eventClass->value,
            'action_type' => $this->actionType,
            'authority_domain' => $this->authorityDomain->value,
            'congress' => $this->congress,
            'actor_person_id' => $this->actorPersonId,
            'actor_capacity' => $this->actorCapacity,
            'actor_office_id' => $this->actorOfficeId,
            'authority_basis' => $this->authorityBasis,
            'signatures' => $this->signatures,
            'object_type' => $this->objectType,
            'object_id' => $this->objectId,
            'object_version' => $this->objectVersion,
            'payload' => $this->payload,
            'source' => $this->source,
            'causes' => $this->causes,
            'corrects_event_id' => $this->correctsEventId,
            'advisory_refs' => $this->advisoryRefs,
            'visibility' => $this->visibility->value,
            'changes_state' => $this->changesState,
            'effective_at' => Hasher::time($this->effectiveAt),
            'recorded_at' => Hasher::time($this->recordedAt),
            'schema_version' => $this->schemaVersion,
        ];
    }

    public function toArray(): array
    {
        return $this->hashedFields() + [
            'store' => $this->store->value,
            'prev_hash' => $this->prevHash,
            'hash' => $this->hash,
            'signature' => $this->signature,
            'key_id' => $this->keyId,
        ];
    }
}
