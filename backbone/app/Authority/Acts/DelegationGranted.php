<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRegistry;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\AuthorityResolver;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use App\Ledger\Store;
use App\Ledger\Visibility;
use Illuminate\Support\Str;

/**
 * An official lets a named person act under the official's authority, for
 * named act types, until a stated time or until revoked. Delegated
 * authority cannot be delegated again.
 */
class DelegationGranted extends ActType
{
    public function name(): string
    {
        return 'delegation.granted';
    }

    public function description(): string
    {
        return 'An official lets a named person act under the official\'s authority for named act types.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Office;
    }

    public function authority(): array
    {
        return ['kind' => 'practice', 'citation' => 'Delegation by the official who holds the authority', 'note' => 'Delegated authority cannot be delegated again.'];
    }

    public function visibility(): Visibility
    {
        return Visibility::Internal;
    }

    public function visibilityFor(array $payload): Visibility
    {
        return $this->store($payload) === Store::House ? Visibility::Internal : Visibility::Party;
    }

    public function store(array $payload): Store
    {
        return AuthorityResolver::delegationStore($payload['grantor_office_id']);
    }

    public function objectType(): string
    {
        return 'delegation';
    }

    public function objectId(array $payload): string
    {
        return $payload['delegation_id'];
    }

    public function rules(): array
    {
        return [
            'grantor_capacity' => ['required', 'string'],
            'grantor_office_id' => ['required', 'string'],
            'grantee_person_id' => ['required', 'string'],
            'act_types' => ['required', 'array', 'min:1'],
            'act_types.*' => ['string'],
            'purpose' => ['required', 'string', 'max:500'],
            'ends_at' => ['nullable', 'date'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement($payload['grantor_capacity'], $payload['grantor_office_id'], "the {$payload['grantor_capacity']} of {$payload['grantor_office_id']}, acting directly")];
    }

    public function check(array $payload, ActContext $context): void
    {
        if ($payload['grantee_person_id'] === $context->submitterPersonId) {
            throw new ActRejected('An official cannot delegate to themselves.', 'invalid_delegation');
        }

        if (! $context->table('people')->where('id', $payload['grantee_person_id'])->exists()) {
            throw new ActRejected('The person receiving the delegation is not in the record.', 'unknown_person');
        }

        $registry = app(ActRegistry::class);
        foreach ($payload['act_types'] as $name) {
            if (! $registry->has($name)) {
                throw new ActRejected("Unknown act type [{$name}].", 'unknown_act_type');
            }
            if ($registry->get($name)->delegableCapacity() !== $payload['grantor_capacity']) {
                throw new ActRejected("[{$name}] cannot be delegated by a {$payload['grantor_capacity']}.", 'not_delegable');
            }
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $payload['delegation_id'] = 'dlg-'.Str::lower(Str::random(10));
        $payload['scope'] = ['office_id' => $payload['grantor_office_id']];

        return ['payload' => $payload, 'object_version' => null, 'congress' => null, 'advisory_refs' => [], 'causes' => []];
    }
}
