<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use App\Ledger\EventClass;
use App\Ledger\Visibility;

/**
 * The Parliamentarian's professional recommendation on referring a bill.
 * It is advice to the Speaker and never changes the record by itself.
 */
class ReferralRecommended extends ActType
{
    use ReferralRules;

    public function name(): string
    {
        return 'referral.recommended';
    }

    public function description(): string
    {
        return 'The Parliamentarian recommends committees for an introduced bill. This is advice; only the Speaker refers.';
    }

    public function eventClass(): EventClass
    {
        return EventClass::ProfessionalRecommendation;
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Professional;
    }

    public function visibility(): Visibility
    {
        return Visibility::Advisory;
    }

    public function authority(): array
    {
        return ['kind' => 'practice', 'citation' => 'Advice of the Parliamentarian to the Speaker on referral under House Rule XII, clause 2'];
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
            'rationale' => ['required', 'string'],
            'alternatives' => ['nullable', 'string'],
            'analysis_event_ids' => ['nullable', 'array'],
            'analysis_event_ids.*' => ['uuid'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement('parliamentarian', 'office:parliamentarian', 'the Parliamentarian')];
    }

    public function check(array $payload, ActContext $context): void
    {
        $this->checkBillAndCommittees($payload, $context);

        foreach ($payload['analysis_event_ids'] ?? [] as $id) {
            $event = $context->event($id);
            if (! $event || $event->eventClass !== EventClass::MachineInference || $event->objectId !== $payload['bill_id'] || $event->objectVersion !== (int) $payload['bill_version']) {
                throw new ActRejected('Each cited analysis must be a machine analysis of this exact bill version.', 'invalid_reference');
            }
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $bill = $context->table('bills')->where('id', $payload['bill_id'])->first();
        $refs = array_map(fn ($id) => ['event_id' => $id, 'kind' => 'machine_inference', 'disposition' => 'considered'], $payload['analysis_event_ids'] ?? []);

        return [
            'payload' => $payload,
            'object_version' => (int) $payload['bill_version'],
            'congress' => (int) $bill->congress,
            'advisory_refs' => $refs,
            'causes' => [],
        ];
    }
}
