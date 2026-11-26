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
use InvalidArgumentException;

/**
 * Records machine analysis as advice. A machine inference names its model,
 * inputs, sources and uncertainty; it is never attributed to a person and
 * can never change the record. Computed checks (counts and rule checks)
 * use the same path but are labeled as computed, not as AI.
 */
class Analyst
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * @param  array{method: 'model'|'computed', provider?: string, model?: string, model_version?: string, prompt_version?: string, inputs: array, sources: array, uncertainty?: string|float}  $run
     */
    public function record(
        string $actionType,
        string $objectType,
        string $objectId,
        ?int $objectVersion,
        array $output,
        array $run,
        CarbonImmutable $at,
        string $branch = Ledger::MAIN,
        ?int $congress = null,
        Store $store = Store::House,
    ): LedgerEvent {
        if (! in_array($run['method'] ?? null, ['model', 'computed'], true)) {
            throw new InvalidArgumentException('An analysis must say whether it came from a model or a computation.');
        }
        if ($run['method'] === 'model' && (empty($run['model']) || empty($run['provider']))) {
            throw new InvalidArgumentException('A model analysis must name its provider and model.');
        }
        if (! isset($run['inputs'], $run['sources'])) {
            throw new InvalidArgumentException('An analysis must record its inputs and sources.');
        }

        return $this->ledger->append($store, new EventDraft(
            eventClass: EventClass::MachineInference,
            actionType: $actionType,
            authorityDomain: AuthorityDomain::Analysis,
            objectType: $objectType,
            objectId: $objectId,
            payload: ['output' => $output, 'run' => $run],
            visibility: $store === Store::House ? Visibility::Advisory : Visibility::Party,
            effectiveAt: $at,
            authorityBasis: ['kind' => 'none', 'note' => 'Advice only. A machine analysis has no authority.'],
            congress: $congress,
            objectVersion: $objectVersion,
        ), $branch);
    }
}
