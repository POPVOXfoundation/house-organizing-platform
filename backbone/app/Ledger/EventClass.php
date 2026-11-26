<?php

namespace App\Ledger;

/**
 * The six event classes from the Legislative Supply Chain specification.
 * Only an authorized institutional act changes state by itself. A source
 * observation records an act performed elsewhere (for example, a House vote
 * recorded by the Clerk); read tables reflect the observed act, but the
 * observation is never treated as the act.
 */
enum EventClass: string
{
    case OfficeLocalRecord = 'office_local_record';
    case AuthorizedAct = 'authorized_act';
    case SourceObservation = 'source_observation';
    case MachineInference = 'machine_inference';
    case ReviewedEnrichment = 'reviewed_enrichment';
    case ProfessionalRecommendation = 'professional_recommendation';

    /** Classes whose events may be reflected in institutional state. */
    public function feedsState(): bool
    {
        return in_array($this, [self::AuthorizedAct, self::SourceObservation], true);
    }

    /** Whether the event itself is the act that changed state. */
    public function isStateChangingAct(): bool
    {
        return $this === self::AuthorizedAct;
    }
}
