<?php

namespace App\Projections;

use App\Ledger\EventClass;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Read tables for the House store: who holds which role, delegations,
 * committees and jurisdiction, committee seats, bills and referrals.
 */
class HouseProjector implements Projector
{
    public const TABLES = [
        'congress_state', 'people', 'offices', 'role_terms', 'delegations', 'committees',
        'jurisdiction_entries', 'committee_seats', 'bills', 'referrals', 'committee_subcommittee_referrals',
        'committee_scheduled_meetings', 'committee_witnesses', 'committee_oversight_items',
        'committee_oversight_letters', 'committee_knowledge_entries',
        'election_results', 'calendar_events',
    ];

    public function supports(Store $store): bool
    {
        return $store === Store::House;
    }

    public function accepts(EventClass $class): bool
    {
        return $class->feedsState();
    }

    public function reset(Store $store, string $branch): void
    {
        foreach (self::TABLES as $table) {
            $this->db()->table($table)->where('branch', $branch)->delete();
        }
    }

    public function apply(LedgerEvent $event, string $branch): void
    {
        $p = $event->payload;

        match ($event->actionType) {
            'person.recorded' => $this->upsert('people', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'kind' => $p['kind'], 'name' => $p['name'],
                'party' => $p['party'] ?? null, 'state' => $p['state'] ?? null, 'district' => $p['district'] ?? null,
                'fictional' => (bool) ($p['fictional'] ?? false), 'attributes' => json_encode($p['attributes'] ?? []),
                'basis_event_id' => $event->id,
            ]),
            'office.recorded' => $this->upsert('offices', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'kind' => $p['kind'], 'name' => $p['name'],
                'parent_id' => $p['parent_id'] ?? null, 'attributes' => json_encode($p['attributes'] ?? []),
                'basis_event_id' => $event->id,
            ]),
            'role.term_began' => $this->db()->table('role_terms')->insert([
                'branch' => $branch, 'id' => $event->id, 'person_id' => $p['person_id'], 'office_id' => $p['office_id'],
                'capacity' => $p['capacity'], 'congress' => $event->congress,
                'starts_at' => $this->time($event->effectiveAt), 'ends_at' => isset($p['ends_at']) ? $p['ends_at'] : null,
                'basis_event_id' => $event->id,
            ]),
            'role.term_ended' => $this->db()->table('role_terms')
                ->where('branch', $branch)->where('person_id', $p['person_id'])->where('office_id', $p['office_id'])
                ->where('capacity', $p['capacity'])->whereNull('ends_at')
                ->update(['ends_at' => $this->time($event->effectiveAt)]),
            'congress.convened' => $this->upsert('congress_state', ['branch', 'congress'], [
                'branch' => $branch, 'congress' => $event->congress, 'convened_at' => $this->time($event->effectiveAt),
            ]),
            'rules.adopted' => $this->rulesAdopted($event, $branch),
            'committee.members_elected' => $this->membersElected($event, $branch),
            'committee.members_removed' => $this->db()->table('committee_seats')
                ->where('branch', $branch)->where('committee_id', $p['committee_id'])->where('congress', $event->congress)
                ->whereIn('person_id', $p['person_ids'])->whereNull('ended_at')
                ->update(['ended_at' => $this->time($event->effectiveAt)]),
            'subcommittee.established' => $this->upsert('committees', ['branch', 'id'], [
                'branch' => $branch, 'id' => $p['subcommittee_id'], 'parent_id' => $p['committee_id'], 'name' => $p['name'],
                'kind' => 'subcommittee', 'established_at' => $this->time($event->effectiveAt), 'abolished_at' => null,
                'attributes' => json_encode(['jurisdiction' => $p['jurisdiction'] ?? null]), 'basis_event_id' => $event->id,
            ]),
            'subcommittee.renamed' => $this->db()->table('committees')
                ->where('branch', $branch)->where('id', $p['subcommittee_id'])
                ->update(['name' => $p['name'], 'basis_event_id' => $event->id]),
            'subcommittee.abolished' => $this->db()->table('committees')
                ->where('branch', $branch)->where('id', $p['subcommittee_id'])
                ->update(['abolished_at' => $this->time($event->effectiveAt), 'basis_event_id' => $event->id]),
            'delegation.granted' => $this->db()->table('delegations')->insert([
                'branch' => $branch, 'id' => $event->objectId, 'grantor_person_id' => $event->actorPersonId,
                'grantor_capacity' => $event->actorCapacity, 'grantee_person_id' => $p['grantee_person_id'],
                'act_types' => json_encode($p['act_types']), 'scope' => json_encode($p['scope'] ?? []),
                'starts_at' => $this->time($event->effectiveAt), 'ends_at' => $p['ends_at'] ?? null, 'revoked_at' => null,
                'basis_event_id' => $event->id,
            ]),
            'delegation.revoked' => $this->db()->table('delegations')
                ->where('branch', $branch)->where('id', $p['delegation_id'])
                ->update(['revoked_at' => $this->time($event->effectiveAt)]),
            'bill.introduced' => $this->upsert('bills', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'congress' => $event->congress, 'number' => $p['number'],
                'title' => $p['title'], 'sponsor_person_id' => $p['sponsor_person_id'] ?? null,
                'version' => $event->objectVersion ?? 1, 'introduced_at' => $this->time($event->effectiveAt),
                'status' => 'introduced', 'basis_event_id' => $event->id,
            ]),
            'referral.made' => $this->referralMade($event, $branch),
            'subcommittee.referral_made' => $this->db()->table('committee_subcommittee_referrals')->insert([
                'branch' => $branch, 'event_id' => $event->id, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'], 'bill_id' => $p['bill_id'],
                'bill_version' => (int) ($p['bill_version'] ?? 1), 'note' => $p['note'] ?? null,
                'effective_at' => $this->time($event->effectiveAt),
            ]),
            'committee.meeting_published' => $this->upsert('committee_scheduled_meetings', ['branch', 'id'], [
                'branch' => $branch, 'id' => $p['meeting_id'] ?? $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'kind' => $p['kind'], 'title' => $p['title'],
                'scheduled_at' => $p['scheduled_at'], 'location' => $p['location'], 'status' => $p['status'] ?? 'noticed',
                'notice_published_at' => $p['notice_published_at'] ?? $this->time($event->effectiveAt),
                'rule_citation' => $p['rule_citation'] ?? 'House Rule XI, clause 2(g)(3)',
                'witnesses' => json_encode($p['witnesses'] ?? []), 'documents' => json_encode($p['documents'] ?? []),
                'summary' => $p['summary'] ?? null, 'basis_event_id' => $event->id,
            ]),
            'witness.recorded' => $this->upsert('committee_witnesses', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'name' => $p['name'], 'title' => $p['title'],
                'organization' => $p['organization'], 'category' => $p['category'], 'bio' => $p['bio'] ?? null,
                'topics' => json_encode($p['topics'] ?? []), 'appearances' => json_encode($p['appearances'] ?? []),
                'basis_event_id' => $event->id,
            ]),
            'oversight.item_observed' => $this->upsert('committee_oversight_items', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'kind' => $p['kind'],
                'source_system' => $p['source_system'], 'external_id' => $p['external_id'], 'title' => $p['title'],
                'agency_or_court' => $p['agency_or_court'], 'status' => $p['status'],
                'item_date' => $p['item_date'] ?? null, 'due_date' => $p['due_date'] ?? null,
                'url' => $p['url'] ?? null, 'summary' => $p['summary'] ?? null,
                'jurisdiction_citation' => $p['jurisdiction_citation'] ?? null,
                'metadata' => json_encode($p['metadata'] ?? []), 'basis_event_id' => $event->id,
            ]),
            'oversight.letter_recorded' => $this->upsert('committee_oversight_letters', ['branch', 'id'], [
                'branch' => $branch, 'id' => $p['letter_id'] ?? $event->objectId, 'committee_id' => $p['committee_id'],
                'subcommittee_id' => $p['subcommittee_id'] ?? null, 'subject' => $p['subject'],
                'recipient' => $p['recipient'], 'recipient_agency' => $p['recipient_agency'],
                'signatories' => json_encode($p['signatories'] ?? []), 'bipartisan' => (bool) ($p['bipartisan'] ?? false),
                'sent_on' => $p['sent_on'], 'due_on' => $p['due_on'] ?? null,
                'response_status' => $p['response_status'], 'responded_on' => $p['responded_on'] ?? null,
                'summary' => $p['summary'] ?? null, 'basis_event_id' => $event->id,
            ]),
            'knowledge.entry_recorded' => $this->upsert('committee_knowledge_entries', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'committee_id' => $p['committee_id'],
                'category' => $p['category'], 'title' => $p['title'], 'citation' => $p['citation'] ?? null,
                'summary' => $p['summary'], 'body' => $p['body'], 'tags' => json_encode($p['tags'] ?? []),
                'effective_date' => $p['effective_date'] ?? null, 'basis_event_id' => $event->id,
            ]),
            'election.result_reported' => $this->upsert('election_results', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'congress' => $event->congress,
                'state' => $p['state'], 'district' => $p['district'], 'status' => $p['status'],
                'winner_person_id' => $p['winner']['person_id'] ?? null, 'winner_name' => $p['winner']['name'] ?? null,
                'winner_party' => $p['winner']['party'] ?? null, 'winner_kind' => $p['winner']['kind'] ?? null,
                'incumbent_name' => $p['incumbent'] ?? null, 'incumbent_party' => $p['incumbent_party'] ?? null,
                'result_text' => $p['result_text'] ?? null, 'candidates' => json_encode($p['candidates'] ?? []),
                'effective_at' => $this->time($event->effectiveAt), 'basis_event_id' => $event->id,
            ]),
            'calendar.event_recorded' => $this->upsert('calendar_events', ['branch', 'id'], [
                'branch' => $branch, 'id' => $event->objectId, 'title' => $p['title'], 'category' => $p['category'],
                'starts_on' => $p['starts_on'], 'ends_on' => $p['ends_on'], 'status' => $p['status'] ?? null,
                'description' => $p['description'] ?? null, 'url' => $p['url'] ?? null, 'basis_event_id' => $event->id,
            ]),
            default => null,
        };
    }

    protected function rulesAdopted(LedgerEvent $event, string $branch): void
    {
        $p = $event->payload;
        $at = $this->time($event->effectiveAt);

        $this->upsert('congress_state', ['branch', 'congress'], [
            'branch' => $branch, 'congress' => $event->congress, 'rules_adopted_at' => $at, 'rules_version' => $p['rules_version'],
        ]);

        foreach ($p['committees'] ?? [] as $c) {
            $this->upsert('committees', ['branch', 'id'], [
                'branch' => $branch, 'id' => $c['id'], 'parent_id' => $c['parent_id'] ?? null, 'name' => $c['name'],
                'kind' => $c['kind'] ?? 'standing', 'established_at' => $at, 'abolished_at' => null,
                'attributes' => json_encode($c['attributes'] ?? []), 'basis_event_id' => $event->id,
            ]);
        }

        // Jurisdiction under earlier rules is superseded, not deleted.
        $this->db()->table('jurisdiction_entries')->where('branch', $branch)->whereNull('superseded_at')
            ->update(['superseded_at' => $at]);

        foreach ($p['jurisdiction'] ?? [] as $j) {
            $this->db()->table('jurisdiction_entries')->insert([
                'branch' => $branch, 'id' => $j['id'], 'committee_id' => $j['committee_id'], 'citation' => $j['citation'],
                'text' => $j['text'], 'rules_version' => $p['rules_version'], 'effective_at' => $at,
                'superseded_at' => null, 'basis_event_id' => $event->id,
            ]);
        }
    }

    protected function membersElected(LedgerEvent $event, string $branch): void
    {
        $p = $event->payload;
        foreach ($p['members'] as $m) {
            $this->upsert('committee_seats', ['branch', 'committee_id', 'person_id', 'congress'], [
                'branch' => $branch, 'committee_id' => $p['committee_id'], 'person_id' => $m['person_id'],
                'congress' => $event->congress, 'party' => $m['party'], 'rank' => $m['rank'] ?? null,
                'position' => $m['position'] ?? null, 'effective_at' => $this->time($event->effectiveAt),
                'ended_at' => null, 'basis_event_id' => $event->id,
            ]);
        }
    }

    protected function referralMade(LedgerEvent $event, string $branch): void
    {
        $p = $event->payload;
        $this->db()->table('referrals')->insert([
            'branch' => $branch, 'event_id' => $event->id, 'bill_id' => $p['bill_id'], 'bill_version' => $p['bill_version'],
            'committees' => json_encode($p['committees']), 'recommendation_event_id' => $p['recommendation_event_id'] ?? null,
            'departs_from_recommendation' => (bool) ($p['departs_from_recommendation'] ?? false),
            'departure_reason' => $p['departure_reason'] ?? null, 'effective_at' => $this->time($event->effectiveAt),
        ]);
        $this->db()->table('bills')->where('branch', $branch)->where('id', $p['bill_id'])->update(['status' => 'referred']);
    }

    protected function upsert(string $table, array $keys, array $values): void
    {
        $this->db()->table($table)->upsert([$values], $keys, array_diff(array_keys($values), $keys));
    }

    protected function time($time): string
    {
        return $time->format('Y-m-d H:i:s.uP');
    }

    protected function db(): Connection
    {
        return DB::connection(Store::House->connection());
    }
}
