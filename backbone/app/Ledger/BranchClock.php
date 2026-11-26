<?php

namespace App\Ledger;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The present moment on a branch. The main line runs on real time. A
 * scenario branch runs on a simulated clock, so its present is its latest
 * event if that is later than now.
 */
class BranchClock
{
    public static function now(string $branch, Store $store = Store::House): CarbonImmutable
    {
        $now = CarbonImmutable::now('UTC');
        if ($branch === Ledger::MAIN) {
            return $now;
        }

        $latest = DB::connection($store->connection())->table('events')->where('branch', $branch)->max('effective_at');

        return $latest ? $now->max(CarbonImmutable::parse($latest)->utc()) : $now;
    }

    /** Constrain a role_terms query to terms current at the branch's present. */
    public static function current($query, string $branch)
    {
        $at = self::now($branch)->format('Y-m-d H:i:s.uP');

        return $query->where('starts_at', '<=', $at)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }
}
