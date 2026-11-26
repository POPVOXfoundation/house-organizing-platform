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

    /** A party's drafts are office-local records; its decisions are party acts. */
    public function accepts(EventClass $class): bool
    {
        return in_array($class, [EventClass::OfficeLocalRecord, EventClass::AuthorizedAct], true);
    }

    public function reset(Store $store, string $branch): void
    {
        foreach (['slate_entries', 'delegations'] as $table) {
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
            default => null,
        };
    }

    protected function db(Store $store): Connection
    {
        return DB::connection($store->connection());
    }
}
