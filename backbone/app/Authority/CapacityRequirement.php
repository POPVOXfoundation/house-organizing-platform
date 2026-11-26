<?php

namespace App\Authority;

/**
 * One signature an act needs: a capacity, held in a particular office.
 * For example, "speaker" in the Office of the Speaker, or "chair" of the
 * Committee on Energy and Commerce.
 */
final class CapacityRequirement
{
    public function __construct(
        public readonly string $capacity,
        public readonly string $officeId,
        public readonly string $label,
    ) {}

    public function key(): string
    {
        return "{$this->capacity}@{$this->officeId}";
    }

    public function toArray(): array
    {
        return ['capacity' => $this->capacity, 'office_id' => $this->officeId, 'label' => $this->label];
    }
}
