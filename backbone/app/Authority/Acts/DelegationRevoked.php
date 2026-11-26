<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\AuthorityResolver;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use App\Ledger\Store;
use App\Ledger\Visibility;
use Illuminate\Support\Facades\DB;

/**
 * The holder of an authority withdraws a delegation of it.
 */
class DelegationRevoked extends ActType
{
    public function name(): string
    {
        return 'delegation.revoked';
    }

    public function description(): string
    {
        return 'The holder of an authority withdraws a delegation of it.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Office;
    }

    public function authority(): array
    {
        return ['kind' => 'practice', 'citation' => 'Revocation by the official who holds the authority'];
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
            'delegation_id' => ['required', 'string'],
            'grantor_office_id' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement($payload['grantor_capacity'], $payload['grantor_office_id'], "the {$payload['grantor_capacity']} of {$payload['grantor_office_id']}")];
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $delegation = $this->delegation($payload, $context);
        $payload['grantor_capacity'] = $delegation->grantor_capacity;

        return ['payload' => $payload, 'object_version' => null, 'congress' => null, 'advisory_refs' => [], 'causes' => [$delegation->basis_event_id]];
    }

    public function check(array $payload, ActContext $context): void
    {
        $delegation = $this->delegation($payload, $context);
        if ($delegation->revoked_at !== null) {
            throw new ActRejected('This delegation has already been revoked.', 'already_revoked');
        }
    }

    protected function delegation(array $payload, ActContext $context): object
    {
        $store = AuthorityResolver::delegationStore($payload['grantor_office_id']);

        return DB::connection($store->connection())->table('delegations')
            ->where('branch', $context->branch)->where('id', $payload['delegation_id'])->first()
            ?? throw new ActRejected('No such delegation.', 'not_found');
    }
}
