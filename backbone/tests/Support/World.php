<?php

namespace Tests\Support;

use App\Ingest\Observer;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Carbon\CarbonImmutable;

/**
 * A small test record: two parties, two committees, a few Members, and a
 * scenario branch in which the 120th Congress convenes, elects a Speaker,
 * adopts its rules and receives a bill.
 *
 * Real-world facts go on the main line with a real-looking source.
 * Anything that has not happened (the 120th Congress, staff personas) goes
 * on the scenario branch from a simulated source.
 */
class World
{
    public const BRANCH = 'sim';

    public const SPEAKER = 'bioguide:S000001';

    public const D_LEADER = self::SPEAKER;

    public const R_LEADER = 'bioguide:R000001';

    public const CHAIR = 'bioguide:C000001';

    public const MEMBER_D = 'bioguide:D000002';

    public const MEMBER_R = 'bioguide:R000002';

    public const PARLIAMENTARIAN = 'persona:parliamentarian';

    public const SPEAKER_STAFF = 'persona:speaker-floor-staff';

    public const D_STAFF = 'persona:d-leadership-staff';

    public const BILL = 'hr-120-1';

    public static function convenesAt(): CarbonImmutable
    {
        return CarbonImmutable::parse('2027-01-03 12:00:00', 'America/New_York')->utc();
    }

    public static function build(): void
    {
        $o = app(Observer::class);
        $ledger = app(Ledger::class);
        $real = ['system' => 'test-fixture', 'url' => 'https://clerk.house.gov/'];
        $sim = ['system' => 'simulated-clerk-feed', 'simulated' => true];
        $past = CarbonImmutable::parse('2026-11-20 12:00:00')->utc();

        foreach ([
            ['office:speaker', 'leadership', 'Office of the Speaker'],
            ['office:parliamentarian', 'officer', 'Office of the Parliamentarian'],
            ['party:D', 'party', 'House Democratic Caucus'],
            ['party:R', 'party', 'House Republican Conference'],
            ['committee:HSIF', 'committee', 'Committee on Energy and Commerce'],
            ['committee:HSJU', 'committee', 'Committee on the Judiciary'],
        ] as [$id, $kind, $name]) {
            $o->observe('office.recorded', 'office', $id, ['kind' => $kind, 'name' => $name], $real, $past);
        }

        foreach ([
            [self::SPEAKER, 'D', 'NY', '8', 'Leader D'],
            [self::R_LEADER, 'R', 'LA', '4', 'Leader R'],
            [self::CHAIR, 'D', 'NJ', '6', 'Chair D'],
            [self::MEMBER_D, 'D', 'CA', '12', 'Member D'],
            [self::MEMBER_R, 'R', 'TX', '2', 'Member R'],
        ] as [$id, $party, $state, $district, $name]) {
            $o->observe('person.recorded', 'person', $id, ['kind' => 'member', 'name' => $name, 'party' => $party, 'state' => $state, 'district' => $district], $real, $past);
        }

        // Party leaders are chosen by their caucuses: a public fact.
        foreach ([[self::D_LEADER, 'party:D'], [self::R_LEADER, 'party:R']] as [$person, $office]) {
            $o->observe('role.term_began', 'role_term', "{$office}:leader", ['person_id' => $person, 'office_id' => $office, 'capacity' => 'party_leader'], $real, $past, ['performed_by' => $office, 'citation' => 'Party rules']);
        }

        $ledger->createBranch(Store::House, self::BRANCH, 'Test scenario for the 120th Congress');
        foreach ([Store::PartyD, Store::PartyR] as $store) {
            $ledger->createBranch($store, self::BRANCH, 'Test scenario for the 120th Congress');
        }

        $b = self::BRANCH;
        foreach ([
            [self::PARLIAMENTARIAN, 'Parliamentarian (fictional)'],
            [self::SPEAKER_STAFF, 'Speaker floor staff (fictional)'],
            [self::D_STAFF, 'Democratic leadership staff (fictional)'],
        ] as [$id, $name]) {
            $o->observe('person.recorded', 'person', $id, ['kind' => 'staff', 'name' => $name, 'fictional' => true], $sim, $past, branch: $b);
        }
        $o->observe('role.term_began', 'role_term', 'parl', ['person_id' => self::PARLIAMENTARIAN, 'office_id' => 'office:parliamentarian', 'capacity' => 'parliamentarian'], $sim, $past, branch: $b);
        $o->observe('role.term_began', 'role_term', 'spk-staff', ['person_id' => self::SPEAKER_STAFF, 'office_id' => 'office:speaker', 'capacity' => 'staff'], $sim, $past, branch: $b);
        $o->observe('role.term_began', 'role_term', 'd-staff', ['person_id' => self::D_STAFF, 'office_id' => 'party:D', 'capacity' => 'staff'], $sim, $past, branch: $b);

        $jan3 = self::convenesAt();
        $o->observe('congress.convened', 'congress', '120', [], $sim, $jan3, ['performed_by' => 'House of Representatives'], $b, 120);
        $o->observe('role.term_began', 'role_term', 'speaker-120', ['person_id' => self::SPEAKER, 'office_id' => 'office:speaker', 'capacity' => 'speaker'], $sim, $jan3->addHour(), ['performed_by' => 'House of Representatives', 'citation' => 'Election of the Speaker'], $b, 120);
        $o->observe('rules.adopted', 'rules', 'rules-120', [
            'rules_version' => 'H.Res.5-120',
            'committees' => [
                ['id' => 'HSIF', 'name' => 'Committee on Energy and Commerce'],
                ['id' => 'HSJU', 'name' => 'Committee on the Judiciary'],
            ],
            'jurisdiction' => [
                ['id' => 'HSIF-1', 'committee_id' => 'HSIF', 'citation' => 'Rule X, clause 1(f)(1)', 'text' => 'Biomedical research and development.'],
                ['id' => 'HSJU-1', 'committee_id' => 'HSJU', 'citation' => 'Rule X, clause 1(l)(1)', 'text' => 'The judiciary and judicial proceedings, civil and criminal.'],
            ],
        ], $sim, $jan3->addHours(2), ['performed_by' => 'House of Representatives', 'citation' => 'H. Res. 5'], $b, 120);
        $o->observe('role.term_began', 'role_term', 'hsif-chair', ['person_id' => self::CHAIR, 'office_id' => 'committee:HSIF', 'capacity' => 'chair'], $sim, $jan3->addHours(3), ['performed_by' => 'House of Representatives', 'citation' => 'House Rule X, clause 5'], $b, 120);
        $o->observe('bill.introduced', 'bill', self::BILL, ['number' => 'H.R. 1', 'title' => 'A test bill', 'sponsor_person_id' => self::MEMBER_D], $sim, $jan3->addDays(6), ['performed_by' => 'Clerk of the House'], $b, 120, 1);
    }

    /** A moment after everything in the fixture has happened. */
    public static function january(): CarbonImmutable
    {
        return self::convenesAt()->addDays(10);
    }
}
