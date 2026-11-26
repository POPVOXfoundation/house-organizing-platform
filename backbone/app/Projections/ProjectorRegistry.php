<?php

namespace App\Projections;

use App\Ledger\LedgerEvent;
use App\Ledger\Store;

/**
 * Sends events to the projectors for their store.
 *
 * Each projector declares which event classes it reflects. The House
 * projector reflects only authorized acts and source observations, so
 * machine inferences, professional recommendations and reviewed enrichments
 * are kept in the log but can never change the House's read tables.
 */
class ProjectorRegistry
{
    /** @param list<Projector> $projectors */
    public function __construct(protected array $projectors) {}

    public function apply(LedgerEvent $event, ?string $branch = null): void
    {
        foreach ($this->for($event->store) as $projector) {
            if ($projector->accepts($event->eventClass)) {
                $projector->apply($event, $branch ?? $event->branch);
            }
        }
    }

    /** @param iterable<LedgerEvent> $events */
    public function rebuild(Store $store, string $branch, iterable $events): void
    {
        $this->reset($store, $branch);
        foreach ($events as $event) {
            $this->apply($event, $branch);
        }
    }

    public function reset(Store $store, string $branch): void
    {
        foreach ($this->for($store) as $projector) {
            $projector->reset($store, $branch);
        }
    }

    /** @return list<Projector> */
    protected function for(Store $store): array
    {
        return array_values(array_filter($this->projectors, fn (Projector $p) => $p->supports($store)));
    }
}
