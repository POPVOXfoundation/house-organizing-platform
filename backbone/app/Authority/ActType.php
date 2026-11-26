<?php

namespace App\Authority;

use App\Ledger\AuthorityDomain;
use App\Ledger\EventClass;
use App\Ledger\Store;
use App\Ledger\Visibility;

/**
 * One kind of act the institution recognizes.
 *
 * Every act type declares, in code that anyone can read: the rule that
 * gives it authority, whose signatures it needs, whether those can be
 * delegated, which store records it, who may see it, and what must be true
 * before it can take effect. The registry of act types is the backbone's
 * contract with every front end.
 */
abstract class ActType
{
    abstract public function name(): string;

    abstract public function description(): string;

    abstract public function domain(): AuthorityDomain;

    /** The rule, statute or practice that gives the act its authority. */
    abstract public function authority(): array;

    /** @return list<CapacityRequirement> */
    abstract public function requirements(array $payload): array;

    abstract public function objectType(): string;

    abstract public function objectId(array $payload): string;

    /** Laravel validation rules for the payload. */
    abstract public function rules(): array;

    public function eventClass(): EventClass
    {
        return EventClass::AuthorizedAct;
    }

    public function visibility(): Visibility
    {
        return Visibility::Public;
    }

    /** Visibility can depend on the payload, such as a party's own delegation. */
    public function visibilityFor(array $payload): Visibility
    {
        return $this->visibility();
    }

    public function store(array $payload): Store
    {
        return Store::House;
    }

    /**
     * The capacity whose holder may delegate this act, or null if the act
     * cannot be delegated.
     */
    public function delegableCapacity(): ?string
    {
        return null;
    }

    public function delegable(): bool
    {
        return $this->delegableCapacity() !== null;
    }

    /** Conditions in the record that must hold when the act takes effect. */
    public function check(array $payload, ActContext $context): void {}

    /**
     * Final payload, version, congress and advice relied on. Act types may
     * derive fields here, such as whether a referral departs from advice.
     *
     * @return array{payload: array, object_version: ?int, congress: ?int, advisory_refs: array, causes: array}
     */
    public function prepare(array $payload, ActContext $context): array
    {
        return [
            'payload' => $payload,
            'object_version' => null,
            'congress' => $payload['congress'] ?? null,
            'advisory_refs' => [],
            'causes' => [],
        ];
    }

    public function describe(): array
    {
        return [
            'name' => $this->name(),
            'description' => $this->description(),
            'event_class' => $this->eventClass()->value,
            'authority_domain' => $this->domain()->value,
            'authority' => $this->authority(),
            'visibility' => $this->visibility()->value,
            'delegable' => $this->delegable(),
            'delegable_by' => $this->delegableCapacity(),
            'object_type' => $this->objectType(),
            'payload_rules' => $this->rules(),
        ];
    }
}
