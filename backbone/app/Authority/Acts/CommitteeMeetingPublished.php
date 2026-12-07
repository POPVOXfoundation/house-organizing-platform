<?php

namespace App\Authority\Acts;

use App\Authority\ActContext;
use App\Authority\ActRejected;
use App\Authority\ActType;
use App\Authority\CapacityRequirement;
use App\Ledger\AuthorityDomain;
use Illuminate\Support\Str;

/**
 * A committee chair publishes official notice of a committee or subcommittee
 * hearing, markup, or business meeting under House Rule XI, clause 2(g)(3).
 */
class CommitteeMeetingPublished extends ActType
{
    public function name(): string
    {
        return 'committee.meeting_published';
    }

    public function description(): string
    {
        return 'A committee chair, or delegated clerk, publishes official notice of a hearing, markup, or business meeting.';
    }

    public function domain(): AuthorityDomain
    {
        return AuthorityDomain::Committee;
    }

    public function authority(): array
    {
        return ['kind' => 'rule', 'citation' => 'House Rule XI, clause 2(g)(3) (public announcement of committee meetings)'];
    }

    public function delegableCapacity(): ?string
    {
        return 'chair';
    }

    public function objectType(): string
    {
        return 'committee_meeting';
    }

    public function objectId(array $payload): string
    {
        return $payload['meeting_id'];
    }

    public function rules(): array
    {
        return [
            'congress' => ['required', 'integer'],
            'committee_id' => ['required', 'string'],
            'subcommittee_id' => ['nullable', 'string'],
            'kind' => ['required', 'in:hearing,markup,business_meeting,organizational_meeting'],
            'title' => ['required', 'string', 'max:500'],
            'scheduled_at' => ['required', 'date'],
            'location' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'witnesses' => ['nullable', 'array'],
            'documents' => ['nullable', 'array'],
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
        if (! empty($payload['subcommittee_id'])) {
            $sub = $context->table('committees')->where('id', $payload['subcommittee_id'])->first();
            if (! $sub || $sub->parent_id !== $payload['committee_id'] || $sub->abolished_at !== null) {
                throw new ActRejected('That is not a current subcommittee of this committee.', 'unknown_committee');
            }
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $payload['meeting_id'] ??= 'mtg-'.Str::lower(Str::random(10));
        $payload['status'] = 'noticed';
        $payload['notice_published_at'] = $context->effectiveAt->toIso8601String();
        $payload['rule_citation'] = 'House Rule XI, clause 2(g)(3)';

        return [
            'payload' => $payload,
            'object_version' => 1,
            'congress' => (int) $payload['congress'],
            'advisory_refs' => [],
            'causes' => [],
        ];
    }
}
