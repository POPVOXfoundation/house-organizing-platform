<?php

namespace App\Ledger;

use Carbon\CarbonImmutable;

/**
 * An event before it is appended. Only the Ledger turns a draft into a
 * recorded event, assigning its sequence, hashes and signature.
 */
final class EventDraft
{
    public function __construct(
        public EventClass $eventClass,
        public string $actionType,
        public AuthorityDomain $authorityDomain,
        public string $objectType,
        public string $objectId,
        public array $payload,
        public Visibility $visibility,
        public CarbonImmutable $effectiveAt,
        public array $authorityBasis = [],
        public ?int $congress = null,
        public ?string $actorPersonId = null,
        public ?string $actorCapacity = null,
        public ?string $actorOfficeId = null,
        public array $signatures = [],
        public ?int $objectVersion = null,
        public ?array $source = null,
        public array $causes = [],
        public ?string $correctsEventId = null,
        public array $advisoryRefs = [],
    ) {}
}
