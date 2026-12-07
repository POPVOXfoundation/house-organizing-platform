<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use App\Ledger\EventClass;
use App\Ledger\Store;
use App\Ledger\Visibility;
use Illuminate\Support\Str;

/**
 * Records a party-side oversight letter (e.g., Majority draft inquiry or
 * Minority Ranking Member oversight letter) inside that party's isolated store.
 */
class PartyOversightLetterRecorded extends ActType
{
    public function name(): string
    {
        return 'party.oversight_letter_recorded';
    }

    public function description(): string
    {
        return 'Committee majority or minority leadership records a party-side oversight letter in its isolated party store.';
    }

    public function eventClass(): EventClass
    {
        return EventClass::OfficeLocalRecord;
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Party;
    }

    public function visibility(): Visibility
    {
        return Visibility::Party;
    }

    public function store(array $payload): Store
    {
        return Store::forParty($payload['party']);
    }

    public function authority(): array
    {
        return ['kind' => 'practice', 'citation' => 'Committee party oversight correspondence (stored in party record)'];
    }

    public function objectType(): string
    {
        return 'party_oversight_letter';
    }

    public function objectId(array $payload): string
    {
        return $payload['letter_id'];
    }

    public function rules(): array
    {
        return [
            'party' => ['required', 'in:D,R'],
            'congress' => ['required', 'integer'],
            'committee_id' => ['required', 'string'],
            'subcommittee_id' => ['nullable', 'string'],
            'subject' => ['required', 'string', 'max:500'],
            'recipient' => ['required', 'string', 'max:255'],
            'recipient_agency' => ['required', 'string', 'max:255'],
            'signatories' => ['required', 'array', 'min:1'],
            'sent_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date'],
            'response_status' => ['required', 'in:draft,awaiting_response,partial_response,received,overdue'],
            'responded_on' => ['nullable', 'date'],
            'summary' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function requirements(array $payload): array
    {
        $capacity = $payload['party'] === 'D' ? 'chair' : 'ranking_member';

        return [new CapacityRequirement($capacity, "committee:{$payload['committee_id']}", "committee {$payload['committee_id']} {$payload['party']} leadership")];
    }

    public function check(array $payload, ActContext $context): void
    {
        if (! $context->table('committees')->where('id', $payload['committee_id'])->exists()) {
            throw new ActRejected('That committee is not in the record.', 'unknown_committee');
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $payload['letter_id'] ??= 'pltr-'.Str::lower(Str::random(10));

        return [
            'payload' => $payload,
            'object_version' => null,
            'congress' => (int) $payload['congress'],
            'advisory_refs' => [],
            'causes' => [],
        ];
    }
}
