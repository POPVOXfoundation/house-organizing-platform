<?php

namespace App\Ledger;

use Carbon\CarbonInterface;

/**
 * Canonical hashing for the event chain. Each event's hash covers its own
 * fields and the previous event's hash, so changing any recorded event
 * breaks every hash after it.
 */
final class Hasher
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public static function hash(string $prevHash, array $fields): string
    {
        return hash('sha256', $prevHash."\n".self::canonical($fields));
    }

    public static function sign(string $hash): string
    {
        return hash_hmac('sha256', $hash, config('ledger.signing_key'));
    }

    public static function canonical(mixed $value): string
    {
        // Normalize through JSON first, the way the database will return the
        // value: objects become arrays, so an empty object and an empty list
        // hash the same before and after storage.
        $value = json_decode(json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return json_encode(
            self::sortKeys($value),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
        );
    }

    public static function time(CarbonInterface $time): string
    {
        return $time->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sortKeys(...), $value);
    }
}
