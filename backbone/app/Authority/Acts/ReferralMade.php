<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use App\Ledger\EventClass;

/**
 * The Speaker refers an introduced bill to committee. This is the
 * authorized act; the Parliamentarian's recommendation and any machine
 * analysis are advice it may follow or depart from, with a reason.
 */
class ReferralMade extends ActType
{
    use ReferralRules;

    public function name(): string
    {
        return 'referral.made';
    }

    public function description(): string
    {
        return 'The Speaker, or staff under the Speaker\'s delegation, refers a bill to committee.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::House;
    }

    public function authority(): array
    {
        return ['kind' => 'rule', 'citation' => 'House Rule XII, clause 2'];
    }

    public function delegableCapacity(): ?string
    {
        return 'speaker';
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
        return $this->referralRules() + [
            'recommendation_event_id' => ['nullable', 'uuid'],
            'departure_reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement('speaker', 'office:speaker', 'the Speaker, or staff under the Speaker\'s delegation')];
    }

    public function check(array $payload, ActContext $context): void
    {
        $bill = $this->checkBillAndCommittees($payload, $context);

        $state = $context->table('congress_state')->where('congress', $bill->congress)->first();
        if (! $state || $state->rules_adopted_at === null || $context->effectiveAt->lt($state->rules_adopted_at)) {
            throw new ActRejected("The rules of the {$bill->congress}th Congress have not been adopted as of {$context->effectiveAt->toDateString()}.", 'rules_not_adopted');
        }

        $recommendation = $this->recommendation($payload, $context);
        if ($recommendation && $this->departs($payload, $recommendation) && blank($payload['departure_reason'] ?? null)) {
            throw new ActRejected('This referral departs from the Parliamentarian\'s recommendation, so it needs a stated reason.', 'departure_reason_required');
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $bill = $context->table('bills')->where('id', $payload['bill_id'])->first();
        $recommendation = $this->recommendation($payload, $context);
        $departs = $recommendation ? $this->departs($payload, $recommendation) : false;
        $payload['departs_from_recommendation'] = $departs;

        $refs = $recommendation ? [[
            'event_id' => $recommendation->id,
            'kind' => 'professional_recommendation',
            'disposition' => $departs ? 'departed' : 'followed',
            'reason' => $departs ? $payload['departure_reason'] : null,
        ]] : [];

        return [
            'payload' => $payload,
            'object_version' => (int) $payload['bill_version'],
            'congress' => (int) $bill->congress,
            'advisory_refs' => $refs,
            'causes' => [],
        ];
    }

    protected function recommendation(array $payload, ActContext $context)
    {
        if (empty($payload['recommendation_event_id'])) {
            return null;
        }

        $event = $context->event($payload['recommendation_event_id']);
        if (! $event || $event->eventClass !== EventClass::ProfessionalRecommendation || $event->actionType !== 'referral.recommended'
            || $event->objectId !== $payload['bill_id'] || $event->objectVersion !== (int) $payload['bill_version']) {
            throw new ActRejected('The cited recommendation is not a Parliamentarian recommendation on this exact bill version.', 'invalid_reference');
        }

        return $event;
    }

    protected function departs(array $payload, $recommendation): bool
    {
        return $this->referralShape($payload['committees']) !== $this->referralShape($recommendation->payload['committees']);
    }
}
