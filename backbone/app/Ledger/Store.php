<?php

namespace App\Ledger;

/**
 * The separate record stores. The House store is the institutional record.
 * Each party store holds one party's work product. Stores are named by
 * party, not by majority or minority, because party records stay with the
 * party when control of the House changes.
 */
enum Store: string
{
    case House = 'house';
    case PartyD = 'party_d';
    case PartyR = 'party_r';

    public static function forParty(string $party): self
    {
        return match (strtoupper($party)) {
            'D' => self::PartyD,
            'R' => self::PartyR,
            default => throw new \InvalidArgumentException("No party store for party [{$party}]."),
        };
    }

    public function party(): ?string
    {
        return match ($this) {
            self::PartyD => 'D',
            self::PartyR => 'R',
            self::House => null,
        };
    }

    public function connection(): string
    {
        return $this->value;
    }
}
