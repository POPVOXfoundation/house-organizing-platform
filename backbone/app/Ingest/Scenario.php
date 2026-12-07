<?php

namespace App\Ingest;

use App\Ledger\Ledger;
use App\Ledger\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The simulated 120th Congress. Everything here happens on a scenario
 * branch, from simulated sources, and never touches the main line.
 *
 * The scenario does not perform anyone's acts. It supplies what a real
 * deployment would observe from elsewhere: fictional staff in their roles,
 * and the Clerk's record of Opening Day. Acts (slates, ratios, referrals)
 * are left to the people using the demo.
 */
class Scenario
{
    public const DEFAULT = '120-organizing';

    /** Fictional staff. Names describe the role so no one mistakes them for real people. */
    public const PERSONAS = [
        ['persona:speaker-floor-director', "Speaker's Floor Director (fictional)", 'office:speaker', 'staff'],
        ['persona:speaker-referral-staff', "Speaker's Referral Staff (fictional)", 'office:speaker', 'staff'],
        ['persona:parliamentarian', 'Parliamentarian (fictional)', 'office:parliamentarian', 'parliamentarian'],
        ['persona:parliamentarian-staff', "Parliamentarian's Staff (fictional)", 'office:parliamentarian', 'staff'],
        ['persona:clerk-staff', "Clerk's Legislative Staff (fictional)", 'office:clerk', 'staff'],
        ['persona:dem-steering-staff', 'Democratic Steering Staff (fictional)', 'party:D', 'staff'],
        ['persona:gop-steering-staff', 'Republican Steering Staff (fictional)', 'party:R', 'staff'],
        ['persona:hsif-clerk', 'Energy and Commerce Committee Clerk (fictional)', 'committee:HSIF', 'clerk'],
    ];

    public function __construct(
        protected Ledger $ledger,
        protected Observer $observer,
        protected CommitteeScenario $committeeScenario,
    ) {}

    public function start(string $name = self::DEFAULT): array
    {
        foreach (Store::cases() as $store) {
            if ($this->ledger->branchExists($store, $name)) {
                throw new InvalidArgumentException("Scenario [{$name}] already exists. Reset it first.");
            }
        }
        foreach (Store::cases() as $store) {
            $this->ledger->createBranch($store, $name, 'Simulated 120th Congress organizing period. Not a record of real events.');
        }

        $now = CarbonImmutable::now('UTC');
        foreach (self::PERSONAS as [$id, $label, $office, $capacity]) {
            $this->observer->observe('person.recorded', 'person', $id,
                ['kind' => 'staff', 'name' => $label, 'fictional' => true, 'attributes' => ['persona' => true]],
                $this->source('demo-personnel-roster'), $now, branch: $name);
            $this->observer->observe('role.term_began', 'role_term', "{$id}:{$capacity}:{$office}",
                ['person_id' => $id, 'office_id' => $office, 'capacity' => $capacity],
                $this->source('demo-personnel-roster'), $now, ['performed_by' => $office, 'citation' => 'Staff appointment (simulated)'], $name);
        }

        return ['branch' => $name, 'personas' => count(self::PERSONAS)];
    }

    /**
     * Play the simulated Clerk feed for one step of the timeline.
     */
    public function advance(string $step, string $name = self::DEFAULT): array
    {
        if (! $this->ledger->branchExists(Store::House, $name)) {
            throw new InvalidArgumentException("Scenario [{$name}] does not exist. Start it first.");
        }

        return match ($step) {
            'opening-day' => $this->openingDay($name),
            'committee-workbench' => $this->committeeScenario->populate($name),
            default => throw new InvalidArgumentException("Unknown scenario step [{$step}]. Known steps: opening-day, committee-workbench."),
        };
    }

    public function reset(string $name = self::DEFAULT): void
    {
        foreach (Store::cases() as $store) {
            if ($this->ledger->branchExists($store, $name)) {
                $this->ledger->removeBranch($store, $name);
            }
        }
    }

    /**
     * January 3, 2027, as the Clerk would record it: the House convenes,
     * Members-elect begin their terms, the House elects a Speaker and adopts
     * its rules. In this simulation the Democratic leader is elected Speaker
     * and the rules carry Rule X forward unchanged; both are assumptions.
     */
    protected function openingDay(string $branch): array
    {
        $noon = CarbonImmutable::parse('2027-01-03 12:00:00', 'America/New_York')->utc();
        $sim = $this->source('simulated-clerk-feed');
        $house = DB::connection('house');
        $count = 0;

        $this->observer->observe('congress.convened', 'congress', '120', [], $sim, $noon,
            ['performed_by' => 'House of Representatives', 'citation' => 'U.S. Constitution, 20th Amendment'], $branch, 120);
        $count++;

        $winners = $house->table('election_results')->where('branch', $branch)->whereNotNull('winner_person_id')->get();
        foreach ($winners as $w) {
            $this->observer->observe('role.term_began', 'role_term', "{$w->winner_person_id}:member:120",
                ['person_id' => $w->winner_person_id, 'office_id' => 'house', 'capacity' => 'member',
                    'ends_at' => CarbonImmutable::parse('2029-01-03 12:00:00', 'America/New_York')->utc()->toIso8601String()],
                $sim, $noon->addMinutes(30), ['performed_by' => 'House of Representatives', 'citation' => 'Oath of office (simulated)'], $branch, 120);
            $count++;
        }

        $leader = $house->table('role_terms')->where('branch', $branch)->where('office_id', 'party:D')
            ->where('capacity', 'party_leader')->whereNull('ends_at')->value('person_id');
        $this->observer->observe('role.term_began', 'role_term', "{$leader}:speaker:120",
            ['person_id' => $leader, 'office_id' => 'office:speaker', 'capacity' => 'speaker'],
            $sim, $noon->addHours(3), ['performed_by' => 'House of Representatives', 'citation' => 'Election of the Speaker (simulated)'], $branch, 120);
        $count++;

        $rules119 = $house->table('events')->where('branch', 'main')->where('action_type', 'rules.adopted')
            ->where('object_id', 'rules-119')->orderByDesc('sequence')->value('payload');
        $payload = json_decode($rules119, true);
        $payload['rules_version'] = 'H.Res.5-120 (simulated)';
        $payload['note'] = 'Simulated: Rule X carried forward from the 119th Congress unchanged.';
        $this->observer->observe('rules.adopted', 'rules', 'rules-120', $payload, $sim, $noon->addHours(6),
            ['performed_by' => 'House of Representatives', 'citation' => 'H. Res. 5, 120th Congress (simulated)'], $branch, 120);
        $count++;

        return ['step' => 'opening-day', 'events' => $count, 'members_sworn' => $winners->count(), 'speaker' => $leader];
    }

    protected function source(string $system): array
    {
        return ['system' => $system, 'simulated' => true, 'note' => 'Simulated for the 120th Congress demonstration. Not a record of real events.'];
    }
}
