<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use App\Ledger\Visibility;

/**
 * The two party leaders agree on a committee's party ratio. It takes effect
 * only when both have signed the same version. It is an agreement between
 * the parties, not one party's work product, so it is kept in the House
 * store as a controlled record seen only by the two leadership offices.
 */
class RatioAgreed extends ActType
{
    public function name(): string
    {
        return 'ratio.agreed';
    }

    public function description(): string
    {
        return 'Both party leaders agree on the number of seats each party holds on a committee.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Party;
    }

    public function visibility(): Visibility
    {
        return Visibility::Controlled;
    }

    public function authority(): array
    {
        return ['kind' => 'practice', 'citation' => 'Agreement between the majority and minority leaders on committee ratios', 'signatures_required' => 2];
    }

    public function objectType(): string
    {
        return 'committee_ratio';
    }

    public function objectId(array $payload): string
    {
        return "ratio:{$payload['congress']}:{$payload['committee_id']}";
    }

    public function rules(): array
    {
        return [
            'congress' => ['required', 'integer'],
            'committee_id' => ['required', 'string'],
            'seats' => ['required', 'array'],
            'seats.D' => ['required', 'integer', 'min:0'],
            'seats.R' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [
            new CapacityRequirement('party_leader', 'party:D', 'the Democratic leader'),
            new CapacityRequirement('party_leader', 'party:R', 'the Republican leader'),
        ];
    }

    public function check(array $payload, ActContext $context): void
    {
        $committee = $context->table('committees')->where('id', $payload['committee_id'])->first();
        if (! $committee || $committee->kind === 'subcommittee') {
            throw new ActRejected('Ratios are agreed for full committees in the record.', 'unknown_committee');
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $payload['recipient_offices'] = ['party:D', 'party:R'];
        $prior = $context->house()->table('events')->where('branch', $context->branch)
            ->where('action_type', $this->name())->where('object_id', $this->objectId($payload))->count();

        return ['payload' => $payload, 'object_version' => $prior + 1, 'congress' => (int) $payload['congress'], 'advisory_refs' => [], 'causes' => []];
    }
}
