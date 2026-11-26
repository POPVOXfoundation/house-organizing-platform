<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;

/**
 * A committee renames one of its subcommittees. The subcommittee keeps its
 * permanent identifier, so its history stays linked.
 */
class SubcommitteeRenamed extends ActType
{
    public function name(): string
    {
        return 'subcommittee.renamed';
    }

    public function description(): string
    {
        return 'A committee renames a subcommittee; its permanent identifier does not change.';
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
            'name' => ['required', 'string', 'max:255'],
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
