<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;

/**
 * A committee establishes a subcommittee under its own rules.
 */
class SubcommitteeEstablished extends ActType
{
    public function name(): string
    {
        return 'subcommittee.established';
    }

    public function description(): string
    {
        return 'A committee establishes a subcommittee, with its name and jurisdiction, under the committee\'s rules.';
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
            'subcommittee_id' => ['required', 'string', 'regex:/^[A-Z]{4}[0-9]{2}$/'],
            'name' => ['required', 'string', 'max:255'],
            'jurisdiction' => ['nullable', 'string'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement('chair', "committee:{$payload['committee_id']}", "the chair of committee {$payload['committee_id']}")];
    }

    public function check(array $payload, ActContext $context): void
    {
        $committee = $context->table('committees')->where('id', $payload['committee_id'])->first();
        if (! $committee || $committee->kind === 'subcommittee' || $committee->abolished_at !== null) {
            throw new ActRejected('The parent committee is not a current full committee in the record.', 'unknown_committee');
        }
        if ($context->table('committees')->where('id', $payload['subcommittee_id'])->whereNull('abolished_at')->exists()) {
            throw new ActRejected('A current committee already has that identifier.', 'duplicate');
        }
    }
}
