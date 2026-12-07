<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;

/**
 * A committee chair refers a bill already referred to the full committee
 * down to one of its active subcommittees.
 */
class SubcommitteeReferralMade extends ActType
{
    public function name(): string
    {
        return 'subcommittee.referral_made';
    }

    public function description(): string
    {
        return 'A committee chair, or delegated committee staff, refers a bill to one of the committee\'s subcommittees.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Committee;
    }

    public function authority(): array
    {
        return ['kind' => 'rule', 'citation' => 'Rules of the committee on subcommittee referrals, adopted under House Rule XI, clause 1(a)'];
    }

    public function delegableCapacity(): ?string
    {
        return 'chair';
    }

    public function objectType(): string
    {
        return 'bill';
    }

    public function objectId(array $payload): string
    {
        return $payload['bill_id'];
    }

    public function rules(): array
    {
        return [
            'committee_id' => ['required', 'string'],
            'subcommittee_id' => ['required', 'string'],
            'bill_id' => ['required', 'string'],
            'bill_version' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement('chair', "committee:{$payload['committee_id']}", "the chair of committee {$payload['committee_id']}, or committee staff under the chair's delegation")];
    }

    public function check(array $payload, ActContext $context): void
    {
        $sub = $context->table('committees')->where('id', $payload['subcommittee_id'])->first();
        if (! $sub || $sub->parent_id !== $payload['committee_id'] || $sub->abolished_at !== null) {
            throw new ActRejected('That is not a current subcommittee of this committee.', 'unknown_committee');
        }

        $bill = $context->table('bills')->where('id', $payload['bill_id'])->first()
            ?? throw new ActRejected('That bill is not in the record.', 'unknown_bill');

        if ((int) $bill->version !== (int) $payload['bill_version']) {
            throw new ActRejected("This referral targets version {$payload['bill_version']}, but the current version is {$bill->version}.", 'version_mismatch');
        }

        $referredToFull = $context->table('referrals')
            ->where('bill_id', $payload['bill_id'])
            ->get()
            ->contains(function ($r) use ($payload) {
                $committees = json_decode($r->committees, true) ?? [];

                return collect($committees)->contains('committee_id', $payload['committee_id']);
            });

        if (! $referredToFull) {
            throw new ActRejected("Bill [{$payload['bill_id']}] has not been referred to committee [{$payload['committee_id']}].", 'not_referred_to_committee');
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $bill = $context->table('bills')->where('id', $payload['bill_id'])->first();

        return [
            'payload' => $payload,
            'object_version' => (int) $payload['bill_version'],
            'congress' => (int) $bill->congress,
            'advisory_refs' => [],
            'causes' => [],
        ];
    }
}
