<?php

namespace App\Projections;

use App\Ledger\EventClass;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Read tables inside each party store: that party's draft committee slate.
 * These tables never exist in the House store.
 */
class PartyProjector implements Projector
{
    public function supports(Store $store): bool
    {
        return $store !== Store::House;
    }

    /** A party's drafts are office-local records; its decisions are party acts; simulated feeds enter as observations. */
    public function accepts(EventClass $class): bool
    {
        return in_array($class, [EventClass::OfficeLocalRecord, EventClass::AuthorizedAct, EventClass::SourceObservation], true);
    }

    public function reset(Store $store, string $branch): void
    {
        foreach ([
            'slate_entries', 'delegations', 'committee_contacts', 'party_meetings',
            'party_witnesses', 'party_oversight_letters', 'party_knowledge_entries',
        ] as $table) {
            $this->db($store)->table($table)->where('branch', $branch)->delete();
        }
    }

    public function apply(LedgerEvent $event, string $branch): void
    {
        $p = $event->payload;
        $db = $this->db($event->store);

        match ($event->actionType) {
            'slate.entry_drafted' => $db->table('slate_entries')->upsert([[
                'branch' => $branch, 'id' => $event->objectId, 'congress' => $event->congress,
                'committee_id' => $p['committee_id'], 'person_id' => $p['person_id'], 'status' => 'drafted',
                'note' => $p['note'] ?? null, 'basis_event_id' => $event->id,
            ]], ['branch', 'id'], ['status', 'note', 'basis_event_id']),
            'slate.entry_withdrawn' => $db->table('slate_entries')->where('branch', $branch)->where('id', $p['entry_id'])
                ->update(['status' => 'withdrawn', 'basis_event_id' => $event->id]),
            'delegation.granted' => $db->table('delegations')->insert([
                'branch' => $branch, 'id' => $event->objectId, 'grantor_person_id' => $event->actorPersonId,
                'grantor_capacity' => $event->actorCapacity, 'grantee_person_id' => $p['grantee_person_id'],
                'act_types' => json_encode($p['act_types']), 'scope' => json_encode($p['scope'] ?? []),
                'starts_at' => $event->effectiveAt->format('Y-m-d H:i:s.uP'), 'ends_at' => $p['ends_at'] ?? null,
                'revoked_at' => null, 'basis_event_id' => $event->id,
            ]),
            'delegation.revoked' => $db->table('delegations')->where('branch', $branch)->where('id', $p['delegation_id'])
                ->update(['revoked_at' => $event->effectiveAt->format('Y-m-d H:i:s.uP')]),
            'committee.contact_recorded' => $db->table('committee_contacts')->upsert([[
                'branch' => $branch, 'id' => $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'name' => $p['name'],
                'role_title' => $p['role_title'], 'email' => $p['email'] ?? null,
                'phone' => $p['phone'] ?? null, 'room' => $p['room'] ?? null,
                'portfolio' => $p['portfolio'] ?? null, 'basis_event_id' => $event->id,
            ]], ['branch', 'id'], ['name', 'role_title', 'email', 'phone', 'room', 'portfolio', 'basis_event_id']),
            'party.meeting_drafted' => $db->table('party_meetings')->upsert([[
                'branch' => $branch, 'id' => $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'kind' => $p['kind'], 'title' => $p['title'],
                'target_date' => $p['target_date'] ?? null, 'status' => $p['status'],
                'notes' => $p['notes'] ?? null, 'basis_event_id' => $event->id,
            ]], ['branch', 'id'], ['kind', 'title', 'target_date', 'status', 'notes', 'basis_event_id']),
            'party.witness_recorded' => $db->table('party_witnesses')->upsert([[
                'branch' => $branch, 'id' => $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'name' => $p['name'], 'title' => $p['title'],
                'organization' => $p['organization'], 'category' => $p['category'], 'status' => $p['status'],
                'topics' => json_encode($p['topics'] ?? []), 'notes' => $p['notes'] ?? null,
                'basis_event_id' => $event->id,
            ]], ['branch', 'id'], ['name', 'title', 'organization', 'category', 'status', 'topics', 'notes', 'basis_event_id']),
            'party.oversight_letter_recorded' => $db->table('party_oversight_letters')->upsert([[
                'branch' => $branch, 'id' => $p['letter_id'] ?? $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'subject' => $p['subject'],
                'recipient' => $p['recipient'], 'recipient_agency' => $p['recipient_agency'],
                'signatories' => json_encode($p['signatories'] ?? []), 'sent_on' => $p['sent_on'] ?? null,
                'due_on' => $p['due_on'] ?? null, 'response_status' => $p['response_status'],
                'responded_on' => $p['responded_on'] ?? null, 'summary' => $p['summary'] ?? null,
                'basis_event_id' => $event->id,
            ]], ['branch', 'id'], ['subject', 'recipient', 'recipient_agency', 'signatories', 'sent_on', 'due_on', 'response_status', 'responded_on', 'summary', 'basis_event_id']),
            'party.knowledge_recorded' => $db->table('party_knowledge_entries')->upsert([[
                'branch' => $branch, 'id' => $event->objectId, 'committee_id' => $p['committee_id'],
                'category' => $p['category'], 'title' => $p['title'], 'summary' => $p['summary'],
                'body' => $p['body'], 'tags' => json_encode($p['tags'] ?? []), 'basis_event_id' => $event->id,
            ]], ['branch', 'id'], ['category', 'title', 'summary', 'body', 'tags', 'basis_event_id']),
            default => null,
        };
    }

    protected function db(Store $store): Connection
    {
        return DB::connection($store->connection());
    }
}
