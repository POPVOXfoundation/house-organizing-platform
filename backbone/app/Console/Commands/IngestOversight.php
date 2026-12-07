<?php

namespace App\Console\Commands;

use App\Ingest\OversightFeeds;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Illuminate\Console\Command;

/**
 * Ingest live public oversight feeds (Federal Register / Regulations.gov,
 * CourtListener federal opinions, and GAO reports) into the House store as
 * real, non-simulated SourceObservation events. Safe to rerun idempotently.
 */
class IngestOversight extends Command
{
    protected $signature = 'ingest:oversight
        {--branch=120-organizing : Target ledger branch (e.g. main or 120-organizing)}
        {--committee=* : Optional committee IDs (e.g. --committee=HSIF --committee=HSJU); defaults to all mapped committees}
        {--source=all : Feed subset: all, regulations, courts, gao, crs, or cbo}
        {--per-committee=3 : Max items per committee for Federal Register and CourtListener}';

    protected $description = 'Ingest live Federal Register/Regs.gov, CourtListener, GAO, CRS, and CBO oversight feeds into the House ledger';

    public function handle(OversightFeeds $feeds, Ledger $ledger): int
    {
        $branch = (string) $this->option('branch');
        if (! $ledger->branchExists(Store::House, $branch)) {
            $this->error("Branch [{$branch}] does not exist in the House store.");

            return self::FAILURE;
        }

        $sourceOpt = strtolower((string) $this->option('source'));
        $sources = match ($sourceOpt) {
            'all' => ['regulations', 'courts', 'gao', 'crs', 'cbo'],
            'regulations', 'courts', 'gao', 'crs', 'cbo' => [$sourceOpt],
            default => null,
        };

        if ($sources === null) {
            $this->error('Invalid --source option. Use all, regulations, courts, gao, crs, or cbo.');

            return self::FAILURE;
        }

        $committees = array_values(array_filter((array) $this->option('committee')));
        $perCommittee = max(1, (int) $this->option('per-committee'));

        $this->info("Ingesting live oversight feeds onto house/{$branch}...");
        $summary = $feeds->ingest($branch, $committees ?: null, $sources, $perCommittee);

        $this->line(json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $check = $ledger->verify(Store::House, $branch);
        $this->info("house/{$branch} verifies: ".($check['ok'] ? 'yes' : 'NO')." ({$check['checked']} events on the branch)");

        return $check['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
