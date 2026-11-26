<?php

namespace App\Authority;

use App\Ledger\Ledger;
use App\Ledger\LedgerEvent;
use App\Ledger\Store;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * What an act type can consult when checking an act: the branch, the
 * moment the act takes effect, and the House record as of that branch.
 */
final class ActContext
{
    public function __construct(
        public readonly string $branch,
        public readonly CarbonImmutable $effectiveAt,
        public readonly string $submitterPersonId,
        public readonly Ledger $ledger,
        public readonly AuthorityResolver $authority,
    ) {}

    public function house(): Connection
    {
        return DB::connection(Store::House->connection());
    }

    public function table(string $table)
    {
        return $this->house()->table($table)->where('branch', $this->branch);
    }

    public function event(string $id): ?LedgerEvent
    {
        return $this->ledger->find(Store::House, $id);
    }

    public function at(): string
    {
        return $this->effectiveAt->format('Y-m-d H:i:s.uP');
    }
}
