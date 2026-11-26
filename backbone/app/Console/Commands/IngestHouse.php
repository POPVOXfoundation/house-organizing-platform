<?php

namespace App\Console\Commands;

use App\Ingest\HouseBaseline;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Illuminate\Console\Command;

/**
 * Loads (or refreshes) the real House record on the main line from the
 * seed files. Safe to run again: unchanged observations are skipped.
 */
class IngestHouse extends Command
{
    protected $signature = 'ingest:house {--only=* : Steps to run: offices, members, rules, seats, leaders, election, calendar}';

    protected $description = 'Record the real House record and 2026 election results as observations on the main line';

    public function handle(HouseBaseline $baseline, Ledger $ledger): int
    {
        $started = microtime(true);
        $counts = $baseline->load($this->option('only'));

        $this->table(['Step', 'Events appended'], collect($counts)->map(fn ($n, $step) => [$step, $n])->values());
        $check = $ledger->verify(Store::House);
        $this->info(sprintf('Main line verifies: %s (%d events) in %.1fs', $check['ok'] ? 'yes' : 'NO', $check['checked'], microtime(true) - $started));

        return $check['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
