<?php

namespace App\Ingest;

use App\Ledger\Ledger;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Loads the real House record onto the main line as source observations:
 * offices, the Members of the 119th Congress, the 119th rules and Rule X
 * jurisdiction, committees and seats, and the 2026 election results for the
 * 120th Congress. Every observation names its source, as recorded in
 * data/sources/manifest.json, and nothing is recorded twice unchanged.
 *
 * Members-elect without Bioguide IDs get provisional identifiers. When the
 * Bioguide ID is assigned, a later observation links the two; the
 * provisional record is never rewritten.
 */
class HouseBaseline
{
    /** Noon Eastern on January 3: when a Congress begins and ends. */
    public const CONGRESS_119_START = '2025-01-03 12:00:00';

    public const CONGRESS_120_START = '2027-01-03 12:00:00';

    protected array $manifest;

    protected array $counts = [];

    public function __construct(protected Observer $observer)
    {
        $path = config('sources.manifest_path');
        $this->manifest = is_file($path) ? json_decode(file_get_contents($path), true)['sources'] : [];
    }

    /** @return array<string, int> number of events appended, by step */
    public function load(array $only = []): array
    {
        $steps = ['offices', 'members', 'rules', 'seats', 'leaders', 'election', 'calendar'];
        foreach ($steps as $step) {
            if ($only === [] || in_array($step, $only, true)) {
                $this->counts[$step] = 0;
                $this->{$step}();
            }
        }

        return $this->counts;
    }

    protected function offices(): void
    {
        $offices = [
            ['house', 'chamber', 'House of Representatives'],
            ['office:speaker', 'leadership', 'Office of the Speaker'],
            ['office:clerk', 'officer', 'Office of the Clerk'],
            ['office:parliamentarian', 'officer', 'Office of the Parliamentarian'],
            ['party:D', 'party', 'House Democratic Caucus'],
            ['party:R', 'party', 'House Republican Conference'],
        ];
        foreach ($this->seed('committees-119.json') as $c) {
            $offices[] = ["committee:{$c['id']}", $c['kind'] === 'subcommittee' ? 'subcommittee' : 'committee', $c['name']];
        }
        foreach ($offices as [$id, $kind, $name]) {
            $this->observe('office.recorded', 'office', $id, ['kind' => $kind, 'name' => $name], 'public-record',
                CarbonImmutable::parse(self::CONGRESS_119_START, 'America/New_York'));
        }
    }

    protected function members(): void
    {
        foreach ($this->seed('members-119.json') as $m) {
            $id = "bioguide:{$m['bioguide_id']}";
            $sourceKey = in_array('popvox-members', $m['sources'], true) ? 'popvox-members.json' : 'legislators-current.json';
            $this->observe('person.recorded', 'person', $id, [
                'kind' => 'member',
                'name' => $m['name'],
                'party' => $m['party'],
                'state' => $m['state'],
                'district' => (string) $m['district'],
                'attributes' => [
                    'bioguide_id' => $m['bioguide_id'],
                    'first_name' => $m['first_name'],
                    'last_name' => $m['last_name'],
                    'title' => $m['title'],
                    'photo_url' => $m['photo_url'],
                    'official_url' => $m['official_url'],
                    'first_house_term_start' => $m['first_house_term_start'],
                    'house_terms' => $m['house_terms'],
                    'social' => $m['social'] ?: (object) [],
                    'source_note' => $m['source_note'] ?? null,
                ],
            ], $sourceKey, CarbonImmutable::parse($m['current_term_start'] ?? '2025-01-03', 'America/New_York'));

            $this->observe('role.term_began', 'role_term', "{$id}:member:119", [
                'person_id' => $id, 'office_id' => 'house', 'capacity' => 'member',
                'ends_at' => CarbonImmutable::parse(self::CONGRESS_120_START, 'America/New_York')->utc()->toIso8601String(),
            ], $sourceKey, CarbonImmutable::parse(($m['current_term_start'] ?? '2025-01-03').' 12:00:00', 'America/New_York'),
                ['performed_by' => 'Voters of '.$m['state'], 'citation' => 'U.S. Constitution, Article I, section 2'], 119);
        }
    }

    protected function rules(): void
    {
        $committees = array_values(array_filter($this->seed('committees-119.json'), fn ($c) => $c['parent_id'] === null));
        $jurisdiction = $this->seed('rule-x-jurisdiction-119.json');
        $adopted = CarbonImmutable::parse('2025-01-03 18:00:00', 'America/New_York');

        $this->observe('congress.convened', 'congress', '119', [], 'public-record',
            CarbonImmutable::parse(self::CONGRESS_119_START, 'America/New_York'), ['performed_by' => 'House of Representatives', 'citation' => 'U.S. Constitution, 20th Amendment'], 119);

        $this->observe('rules.adopted', 'rules', 'rules-119', [
            'rules_version' => 'H.Res.5-119',
            'committees' => array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'kind' => $c['kind'], 'attributes' => ['url' => $c['url']]], $committees),
            'jurisdiction' => $jurisdiction,
        ], 'hman-119-pg463.htm', $adopted, ['performed_by' => 'House of Representatives', 'citation' => 'H. Res. 5, 119th Congress'], 119);

        foreach ($this->seed('committees-119.json') as $c) {
            if ($c['parent_id'] === null) {
                continue;
            }
            $this->observe('subcommittee.established', 'committee', $c['id'], [
                'congress' => 119, 'committee_id' => $c['parent_id'], 'subcommittee_id' => $c['id'], 'name' => $c['name'],
            ], 'committees-current.json', $adopted->addDays(10), ['performed_by' => "committee:{$c['parent_id']}", 'citation' => 'Rules of the committee'], 119);
        }
    }

    /**
     * Committee seats as observed in the current rosters. The sources do not
     * give the date each seat began, so seats are recorded as observed on
     * the retrieval date, not backdated.
     */
    protected function seats(): void
    {
        $observedOn = $this->retrievedAt('popvox-members.json');
        $byCommittee = [];
        foreach ($this->seed('committee-seats-119.json') as $s) {
            $byCommittee[$s['committee_id']][] = $s;
        }
        $members = collect($this->seed('members-119.json'))->keyBy('bioguide_id');

        foreach ($byCommittee as $committeeId => $seats) {
            usort($seats, fn ($a, $b) => [$a['party'], $a['rank'] ?? 999] <=> [$b['party'], $b['rank'] ?? 999]);
            $this->observe('committee.members_elected', 'committee_roster', "{$committeeId}:119", [
                'committee_id' => $committeeId,
                'observed_roster' => true,
                'members' => array_map(fn ($s) => [
                    'person_id' => "bioguide:{$s['bioguide_id']}",
                    'party' => $s['party'] ?? $members[$s['bioguide_id']]['party'] ?? null,
                    'rank' => $s['rank'],
                    'position' => $this->position($s['position']),
                ], $seats),
            ], 'popvox-members.json', $observedOn, ['performed_by' => 'House of Representatives', 'citation' => 'House Rule X, clause 5'], 119);

            foreach ($seats as $s) {
                $capacity = match ($this->position($s['position'])) {
                    'chair' => 'chair', 'ranking_member' => 'ranking_member', default => null,
                };
                if ($capacity) {
                    $this->observe('role.term_began', 'role_term', "bioguide:{$s['bioguide_id']}:{$capacity}:{$committeeId}:119", [
                        'person_id' => "bioguide:{$s['bioguide_id']}", 'office_id' => "committee:{$committeeId}", 'capacity' => $capacity,
                        'ends_at' => CarbonImmutable::parse(self::CONGRESS_120_START, 'America/New_York')->utc()->toIso8601String(),
                    ], 'popvox-members.json', $observedOn, ['performed_by' => 'House of Representatives', 'citation' => 'House Rule X, clause 5'], 119);
                }
            }
        }
    }

    protected function leaders(): void
    {
        $end = CarbonImmutable::parse(self::CONGRESS_120_START, 'America/New_York')->utc()->toIso8601String();
        $this->observe('role.term_began', 'role_term', 'bioguide:J000299:speaker:119', [
            'person_id' => 'bioguide:J000299', 'office_id' => 'office:speaker', 'capacity' => 'speaker', 'ends_at' => $end,
        ], 'public-record', CarbonImmutable::parse('2025-01-03 15:00:00', 'America/New_York'),
            ['performed_by' => 'House of Representatives', 'citation' => 'Election of the Speaker, January 3, 2025'], 119);

        foreach ([['bioguide:J000294', 'party:D', '2023-01-03'], ['bioguide:J000299', 'party:R', '2023-10-25']] as [$person, $office, $since]) {
            $this->observe('role.term_began', 'role_term', "{$person}:party_leader:{$office}", [
                'person_id' => $person, 'office_id' => $office, 'capacity' => 'party_leader',
            ], 'public-record', CarbonImmutable::parse("{$since} 12:00:00", 'America/New_York'),
                ['performed_by' => $office, 'citation' => 'Party rules']);
        }
    }

    protected function election(): void
    {
        $reported = $this->retrievedAt('wiki-2026-house.json');

        foreach ($this->seed('election-2026.json') as $r) {
            $w = $r['winner'];
            if ($w && $w['bioguide_id'] === null) {
                // A Member-elect who does not yet have a Bioguide ID.
                $this->observe('person.recorded', 'person', $w['person_id'], [
                    'kind' => 'member_elect', 'name' => $w['name'], 'party' => $w['party'],
                    'state' => $r['state'], 'district' => (string) $r['district'],
                    'attributes' => ['identifier_status' => 'provisional', 'bioguide_id' => null],
                ], 'wiki-2026-house.json', $reported);
            }

            $kind = ! $w ? null : ($w['returning'] ? 'returning' : ($w['former_member'] ? 'former_member' : 'new'));
            $this->observe('election.result_reported', 'election_result', "2026:{$r['state']}-{$r['district']}", [
                'state' => $r['state'],
                'district' => (string) $r['district'],
                'status' => $r['status'],
                'winner' => $w ? ['person_id' => $w['person_id'], 'name' => $w['name'], 'party' => $w['party'], 'percent' => $w['percent'], 'kind' => $kind] : null,
                'incumbent' => $r['incumbent'],
                'incumbent_party' => $r['incumbent_party'],
                'result_text' => $r['result_text'],
                'candidates' => $r['candidates'],
            ], 'wiki-2026-house.json', CarbonImmutable::parse('2026-11-03 20:00:00', 'America/New_York'),
                ['performed_by' => "Voters of {$r['state']}", 'citation' => 'Results as compiled by Wikipedia, citing AP'], 120);
        }
    }

    protected function calendar(): void
    {
        $path = config('sources.seed_path').'/house-calendar-2026-2027.ics';
        foreach (IcsReader::events($path) as $e) {
            $this->observe('calendar.event_recorded', 'calendar_event', $e['uid'], [
                'title' => $e['summary'],
                'category' => match (true) {
                    str_contains(strtolower($e['summary']), 'votes') => 'session',
                    ($e['categories'] ?? '') === 'RETREAT' => 'event',
                    default => 'holiday',
                },
                'starts_on' => $e['start'], 'ends_on' => $e['end'],
                'status' => $e['status'] ?? null, 'description' => $e['description'] ?? null, 'url' => $e['url'] ?? null,
            ], 'house-calendar', CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC'));
        }
    }

    protected function observe(string $action, string $type, string $id, array $payload, string $sourceKey, CarbonImmutable $at, array $act = [], ?int $congress = null): void
    {
        $event = $this->observer->observeIfChanged($action, $type, $id, $payload, $this->source($sourceKey), $at->utc(), $act, Ledger::MAIN, $congress);
        if ($event) {
            $this->counts[array_key_last($this->counts)]++;
        }
    }

    protected function source(string $key): array
    {
        return match ($key) {
            'public-record' => ['system' => 'public-record', 'note' => 'Widely reported public fact, entered by hand'],
            'house-calendar' => ['system' => 'announced-house-calendar', 'note' => 'Announced 2026-2027 House calendar, supplied by POPVOX Foundation', 'file' => 'data/seed/house-calendar-2026-2027.ics'],
            default => array_filter([
                'system' => $key,
                'title' => $this->manifest[$key]['title'] ?? null,
                'url' => $this->manifest[$key]['url'] ?? null,
                'retrieved_at' => $this->manifest[$key]['retrieved_at'] ?? null,
                'sha256' => $this->manifest[$key]['sha256'] ?? null,
                'kind' => $this->manifest[$key]['kind'] ?? null,
            ]),
        };
    }

    protected function retrievedAt(string $key): CarbonImmutable
    {
        return CarbonImmutable::parse(($this->manifest[$key]['retrieved_at'] ?? 'today').' 12:00:00', 'America/New_York');
    }

    protected function position(?string $position): string
    {
        return match (strtolower((string) $position)) {
            'chair', 'chairman', 'chairwoman' => 'chair',
            'ranking member' => 'ranking_member',
            'vice chair', 'vice chairman', 'vice chairwoman' => 'vice_chair',
            default => 'member',
        };
    }

    protected function seed(string $file): array
    {
        $path = config('sources.seed_path').'/'.$file;
        if (! is_file($path)) {
            throw new RuntimeException("Seed file not found: {$path}. Run data/scripts/build_seed.py first.");
        }

        return json_decode(file_get_contents($path), true);
    }
}
