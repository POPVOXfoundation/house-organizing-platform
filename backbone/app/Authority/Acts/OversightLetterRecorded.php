<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use Illuminate\Support\Str;

/**
 * Records an official committee oversight letter in the House record,
 * tracking requests for information and whether/when responses arrive.
 */
class OversightLetterRecorded extends ActType
{
    public function name(): string
    {
        return 'oversight.letter_recorded';
    }

    public function description(): string
    {
        return 'A committee chair records an official committee oversight letter requesting information and tracks its response.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Committee;
    }

    public function authority(): array
    {
        return ['kind' => 'rule', 'citation' => 'House Rule X, clause 2 (general oversight responsibilities)'];
    }

    public function delegableCapacity(): ?string
    {
        return 'chair';
    }

    public function objectType(): string
    {
        return 'oversight_letter';
    }

    public function objectId(array $payload): string
    {
        return $payload['letter_id'];
    }

    public function rules(): array
    {
        return [
            'congress' => ['required', 'integer'],
            'committee_id' => ['required', 'string'],
            'subcommittee_id' => ['nullable', 'string'],
            'subject' => ['required', 'string', 'max:500'],
            'recipient' => ['required', 'string', 'max:255'],
            'recipient_agency' => ['required', 'string', 'max:255'],
            'signatories' => ['required', 'array', 'min:1'],
            'bipartisan' => ['nullable', 'boolean'],
            'sent_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date'],
            'response_status' => ['required', 'in:awaiting_response,partial_response,received,overdue'],
            'responded_on' => ['nullable', 'date'],
            'summary' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement('chair', "committee:{$payload['committee_id']}", "the chair of committee {$payload['committee_id']}, or committee staff under the chair's delegation")];
    }

    public function check(array $payload, ActContext $context): void
    {
        $committee = $context->table('committees')->where('id', $payload['committee_id'])->first();
        if (! $committee || $committee->kind === 'subcommittee' || $committee->abolished_at !== null) {
            throw new ActRejected('That is not a current full committee.', 'unknown_committee');
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $payload['letter_id'] ??= 'ltr-'.Str::lower(Str::random(10));

        return [
            'payload' => $payload,
            'object_version' => null,
            'congress' => (int) $payload['congress'],
            'advisory_refs' => [],
            'causes' => [],
        ];
    }
}
