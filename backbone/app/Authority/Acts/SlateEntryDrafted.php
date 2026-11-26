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
 * Party leadership places a Member on its draft committee slate. A draft
 * is not an assignment: it lives only in that party's store and changes
 * nothing in the House record.
 */
class SlateEntryDrafted extends ActType
{
    public function name(): string
    {
        return 'slate.entry_drafted';
    }

    public function description(): string
    {
        return 'Party leadership places one of its Members on its draft committee slate. A draft changes nothing in the House record.';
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
        return ['kind' => 'party_rule', 'citation' => 'Party rules on committee assignments (Steering Committee process)'];
    }

    public function delegableCapacity(): ?string
    {
        return 'party_leader';
    }

    public function objectType(): string
    {
        return 'slate_entry';
    }

    public function objectId(array $payload): string
    {
        return $payload['entry_id'];
    }

    public function rules(): array
    {
        return [
            'party' => ['required', 'in:D,R'],
            'congress' => ['required', 'integer'],
            'committee_id' => ['required', 'string'],
            'person_id' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function requirements(array $payload): array
    {
        return [new CapacityRequirement('party_leader', "party:{$payload['party']}", "the {$payload['party']} party leader, or leadership staff under the leader's delegation")];
    }

    public function check(array $payload, ActContext $context): void
    {
        $person = $context->table('people')->where('id', $payload['person_id'])->first()
            ?? throw new ActRejected('That Member is not in the record.', 'unknown_person');
        if ($person->party !== $payload['party']) {
            throw new ActRejected('A party can only place its own Members on its slate.', 'wrong_party');
        }
        if (! $context->table('committees')->where('id', $payload['committee_id'])->exists()) {
            throw new ActRejected('That committee is not in the record.', 'unknown_committee');
        }
    }

    public function prepare(array $payload, ActContext $context): array
    {
        $payload['entry_id'] = 'slate-'.Str::lower(Str::random(10));

        return ['payload' => $payload, 'object_version' => null, 'congress' => (int) $payload['congress'], 'advisory_refs' => [], 'causes' => []];
    }
}
