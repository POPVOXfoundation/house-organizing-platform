<?php

namespace App\Ingest;

use App\Ledger\AuthorityDomain;
use App\Ledger\EventClass;
use App\Ledger\EventDraft;
use App\Ledger\Ledger;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use App\Ledger\Visibility;
use Carbon\CarbonImmutable;

/**
 * Records what a source reports: for example, the Clerk's record that the
 * House elected Members to a committee. The observation is not the act; it
 * names the act, who performed it, and the authority, as the source reports.
 *
 * Observations enter only through server-side ingest code, never through
 * the public API. A simulated source (the demo's Clerk feed) can write only
 * to scenario branches; the ledger refuses it on the main line.
 */
class Observer
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * @param  array{system: string, url?: string, retrieved_at?: string, record_id?: string, simulated?: bool, note?: string}  $source
     * @param  array{performed_by?: string, citation?: string}  $observedAct
     */
    public function observe(
        string $actionType,
        string $objectType,
        string $objectId,
        array $payload,
        array $source,
        CarbonImmutable $effectiveAt,
        array $observedAct = [],
        string $branch = Ledger::MAIN,
        ?int $congress = null,
        ?int $objectVersion = null,
        Visibility $visibility = Visibility::Public,
        Store $store = Store::House,
    ): LedgerEvent {
        return $this->ledger->append($store, new EventDraft(
            eventClass: EventClass::SourceObservation,
            actionType: $actionType,
            authorityDomain: AuthorityDomain::House,
            objectType: $objectType,
            objectId: $objectId,
            payload: $payload,
            visibility: $visibility,
            effectiveAt: $effectiveAt,
            authorityBasis: ['kind' => 'observed', 'performed_by' => $observedAct['performed_by'] ?? null, 'citation' => $observedAct['citation'] ?? null],
            congress: $congress,
            objectVersion: $objectVersion,
            source: $source + ['retrieved_at' => $source['retrieved_at'] ?? now()->toIso8601String()],
        ), $branch);
    }
}
