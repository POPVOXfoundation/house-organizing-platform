<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;

/**
 * A committee abolishes one of its subcommittees under its own rules.
 */
class SubcommitteeAbolished extends ActType
{
    public function name(): string
    {
        return 'subcommittee.abolished';
    }

    public function description(): string
    {
        return 'A committee abolishes one of its subcommittees under the committee\'s rules.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Committee;
    }

    public function authority(): array
    {
        return ['kind' => 'rule', 'citation' => 'Rules of the committee, adopted under House Rule XI, clause 1(a)'];
    }

    public function objectType(): string
    {
        return 'committee';
    }

    public function objectId(array $payload): string
    {
        return $payload['subcommittee_id'];
    }

    public function rules(): array
    {
        return [
            'congress' => ['required', 'integer'],
            'committee_id' => ['required', 'string'],
            'subcommittee_id' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement('chair', "committee:{$payload['committee_id']}", "the chair of committee {$payload['committee_id']}")];
    }

    public function check(array $payload, ActContext $context): void
    {
        $sub = $context->table('committees')->where('id', $payload['subcommittee_id'])->first();
        if (! $sub || $sub->parent_id !== $payload['committee_id'] || $sub->abolished_at !== null) {
            throw new ActRejected('That is not a current subcommittee of this committee.', 'unknown_committee');
        }
    }
}
