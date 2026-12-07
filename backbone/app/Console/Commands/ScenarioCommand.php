<?php

namespace App\Console\Commands;

use App\Ingest\Scenario;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Illuminate\Console\Command;

/**
 * Start, advance or reset the simulated 120th Congress scenario.
 */
class ScenarioCommand extends Command
{
    protected $signature = 'scenario {action : start, advance or reset} {step? : For advance: opening-day or committee-workbench} {--branch=120-organizing}';

    protected $description = 'Manage the simulated 120th Congress scenario branch';

    public function handle(Scenario $scenario, Ledger $ledger): int
    {
        $branch = $this->option('branch');
        $result = match ($this->argument('action')) {
            'start' => $scenario->start($branch),
            'advance' => $scenario->advance((string) $this->argument('step'), $branch),
            'reset' => tap(['reset' => $branch], fn () => $scenario->reset($branch)),
            default => null,
        };

        if ($result === null) {
            $this->error('Action must be start, advance or reset.');

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        if ($this->argument('action') !== 'reset') {
            foreach (Store::cases() as $store) {
                $check = $ledger->verify($store, $branch);
                $this->info("{$store->value}/{$branch} verifies: ".($check['ok'] ? 'yes' : 'NO')." ({$check['checked']} events on the branch)");
            }
        }

        return self::SUCCESS;
    }
}
