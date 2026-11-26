<?php

namespace App\Projections;

use App\Ledger\EventClass;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;

/**
 * Computes read tables from events. Read tables are disposable: they can be
 * dropped and rebuilt from the event log at any time.
 */
interface Projector
{
    public function supports(Store $store): bool;

    /** Which classes of event this projector reflects. */
    public function accepts(EventClass $class): bool;

    /** Apply one event to the read tables computed for $branch. */
    public function apply(LedgerEvent $event, string $branch): void;

    /** Remove everything computed for $branch. */
    public function reset(Store $store, string $branch): void;
}
