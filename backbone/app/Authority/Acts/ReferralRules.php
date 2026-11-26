<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;

/**
 * Checks shared by the referral recommendation and the referral itself.
 */
trait ReferralRules
{
    protected function referralRules(): array
    {
        return [
            'bill_id' => ['required', 'string'],
            'bill_version' => ['required', 'integer', 'min:1'],
            'committees' => ['required', 'array', 'min:1'],
            'committees.*.committee_id' => ['required', 'string'],
            'committees.*.referral_type' => ['required', 'in:primary,additional,sequential'],
            'committees.*.provisions' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** The bill must exist, and the act must name its current version. */
    protected function checkBillAndCommittees(array $payload, ActContext $context): object
    {
        $bill = $context->table('bills')->where('id', $payload['bill_id'])->first()
            ?? throw new ActRejected('The bill is not in the record.', 'unknown_bill');

        if ((int) $bill->version !== (int) $payload['bill_version']) {
            throw new ActRejected("The act names version {$payload['bill_version']}, but the current version is {$bill->version}.", 'version_mismatch');
        }

        $primaries = 0;
        foreach ($payload['committees'] as $c) {
            $committee = $context->table('committees')->where('id', $c['committee_id'])->first();
            if (! $committee || $committee->kind === 'subcommittee' || $committee->abolished_at !== null) {
                throw new ActRejected("[{$c['committee_id']}] is not a current full committee.", 'unknown_committee');
            }
            $primaries += $c['referral_type'] === 'primary' ? 1 : 0;
        }
        if ($primaries !== 1) {
            throw new ActRejected('A referral names exactly one primary committee.', 'invalid_referral');
        }

        return $bill;
    }

    /** A comparable form of a committee list, ignoring order. */
    protected function referralShape(array $committees): array
    {
        $shape = array_map(fn ($c) => $c['committee_id'].':'.$c['referral_type'], $committees);
        sort($shape);

        return $shape;
    }
}
