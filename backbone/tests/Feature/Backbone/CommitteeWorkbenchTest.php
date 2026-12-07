<?php

use App\Authority\ActRejected;
use App\Authority\ActService;
use App\Ingest\CommitteeScenario;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Illuminate\Support\Facades\DB;
use Tests\Support\World;

beforeEach(fn () => World::build());

test('committee chair can establish, refer a bill to, and abolish a subcommittee while Speaker cannot', function () {
    $acts = app(ActService::class);

    // First, Speaker refers the bill to full committee HSIF.
    $acts->submit(World::SPEAKER, 'referral.made', [
        'bill_id' => World::BILL,
        'bill_version' => 1,
        'committees' => [['committee_id' => 'HSIF', 'referral_type' => 'primary']],
    ], World::BRANCH, World::january());

    // Chair establishes a subcommittee.
    $acts->submit(World::CHAIR, 'subcommittee.established', [
        'congress' => 120,
        'committee_id' => 'HSIF',
        'subcommittee_id' => 'HSIF14',
        'name' => 'Subcommittee on Health',
    ], World::BRANCH, World::january()->addHour());

    // Speaker cannot refer a bill to a subcommittee (committee authority only).
    expect(fn () => $acts->submit(World::SPEAKER, 'subcommittee.referral_made', [
        'committee_id' => 'HSIF',
        'subcommittee_id' => 'HSIF14',
        'bill_id' => World::BILL,
        'bill_version' => 1,
    ], World::BRANCH, World::january()->addHours(2)))->toThrow(ActRejected::class, 'No authority');

    // Chair refers the bill to the subcommittee.
    $subRef = $acts->submit(World::CHAIR, 'subcommittee.referral_made', [
        'committee_id' => 'HSIF',
        'subcommittee_id' => 'HSIF14',
        'bill_id' => World::BILL,
        'bill_version' => 1,
        'note' => 'For health hearing',
    ], World::BRANCH, World::january()->addHours(2));

    expect($subRef['status'])->toBe('recorded')
        ->and(DB::connection('house')->table('committee_subcommittee_referrals')->where('branch', World::BRANCH)->count())->toBe(1);

    // Chair can abolish the subcommittee.
    $acts->submit(World::CHAIR, 'subcommittee.abolished', [
        'congress' => 120,
        'committee_id' => 'HSIF',
        'subcommittee_id' => 'HSIF14',
        'reason' => 'Consolidated',
    ], World::BRANCH, World::january()->addHours(3));

    expect(DB::connection('house')->table('committees')->where('branch', World::BRANCH)->where('id', 'HSIF14')->value('abolished_at'))
        ->not->toBeNull();
});

test('committee chair can publish a hearing notice and record an official oversight letter', function () {
    $acts = app(ActService::class);

    $meeting = $acts->submit(World::CHAIR, 'committee.meeting_published', [
        'congress' => 120,
        'committee_id' => 'HSIF',
        'kind' => 'hearing',
        'title' => 'Clinical AI Oversight Hearing',
        'scheduled_at' => '2027-02-04T15:00:00Z',
        'location' => '2123 Rayburn HOB',
    ], World::BRANCH, World::january());

    $letter = $acts->submit(World::CHAIR, 'oversight.letter_recorded', [
        'congress' => 120,
        'committee_id' => 'HSIF',
        'subject' => 'FDA Post-Market AI Surveillance Data Request',
        'recipient' => 'Commissioner of Food and Drugs',
        'recipient_agency' => 'FDA',
        'signatories' => ['Chair'],
        'bipartisan' => true,
        'sent_on' => '2027-01-15',
        'due_on' => '2027-01-29',
        'response_status' => 'awaiting_response',
    ], World::BRANCH, World::january()->addHour());

    expect($meeting['status'])->toBe('recorded')
        ->and($letter['status'])->toBe('recorded')
        ->and(DB::connection('house')->table('committee_scheduled_meetings')->where('branch', World::BRANCH)->count())->toBe(1)
        ->and(DB::connection('house')->table('committee_oversight_letters')->where('branch', World::BRANCH)->count())->toBe(1);
});

test('party oversight letters stay isolated in their party store', function () {
    $acts = app(ActService::class);

    $event = $acts->submit(World::CHAIR, 'party.oversight_letter_recorded', [
        'party' => 'D',
        'congress' => 120,
        'committee_id' => 'HSIF',
        'subject' => 'Majority Draft Inquiry',
        'recipient' => 'Agency Counsel',
        'recipient_agency' => 'FCC',
        'signatories' => ['Chair'],
        'response_status' => 'draft',
    ], World::BRANCH, World::january())['event'];

    expect($event->store)->toBe(Store::PartyD)
        ->and(DB::connection('party_d')->table('party_oversight_letters')->where('branch', World::BRANCH)->count())->toBe(1)
        ->and(DB::connection('party_r')->table('party_oversight_letters')->where('branch', World::BRANCH)->count())->toBe(0)
        ->and(DB::connection('house')->table('committee_oversight_letters')->where('branch', World::BRANCH)->count())->toBe(0);
});

test('committee workbench API returns isolated D vs R views on scenario branches and refuses anonymous party views on main', function () {
    app(CommitteeScenario::class)->populate(World::BRANCH);

    // Verify all three stores still pass cryptographic chain verification.
    $ledger = app(Ledger::class);
    foreach (Store::cases() as $store) {
        expect($ledger->verify($store, World::BRANCH)['ok'])->toBeTrue();
    }

    // Overview lists full committees.
    $overview = $this->getJson('/api/v1/committees/overview?branch='.World::BRANCH)
        ->assertOk()
        ->json('data');
    expect(collect($overview)->pluck('id'))->toContain('HSIF');

    // By default (public mode), simulated/fictional records are excluded.
    $realOnly = $this->getJson('/api/v1/committees/HSIF/workbench?branch='.World::BRANCH.'&view=D')
        ->assertOk()
        ->json('data');
    expect($realOnly['contacts'])->toBeEmpty()
        ->and($realOnly['bills'])->toBeEmpty()
        ->and($realOnly['hearings']['published'])->toBeEmpty()
        ->and($realOnly['witnesses']['published'])->toBeEmpty()
        ->and($realOnly['oversight']['letters']['committee'])->toBeEmpty()
        ->and($realOnly['oversight']['letters']['party'])->toBeEmpty();

    // Democratic (Majority) view with include_simulated=1 reads house + party_d only.
    $d = $this->getJson('/api/v1/committees/HSIF/workbench?branch='.World::BRANCH.'&view=D&include_simulated=1')
        ->assertOk()
        ->json();

    expect($d['data']['perspective']['party'])->toBe('D')
        ->and($d['data']['perspective']['status'])->toBe('majority')
        ->and($d['data']['perspective']['can_exercise_chair_acts'])->toBeTrue()
        ->and($d['meta']['stores_read'])->toBe(['house', 'party_d'])
        ->and($d['meta']['store_excluded'])->toBe('party_r')
        ->and($d['data']['contacts'])->not->toBeEmpty()
        ->and($d['data']['contacts'][0]['store'])->toBe('party_d')
        ->and($d['data']['oversight']['regulations'])->not->toBeEmpty()
        ->and($d['data']['oversight']['court_cases'])->not->toBeEmpty()
        ->and($d['data']['oversight']['reports_due'])->not->toBeEmpty()
        ->and($d['data']['oversight']['gao_reports'])->not->toBeEmpty()
        ->and($d['data']['oversight']['letters']['party'][0]['store'])->toBe('party_d')
        ->and($d['data']['hearings']['party_drafts'][0]['store'])->toBe('party_d')
        ->and($d['data']['knowledge_base']['party_memos'][0]['store'])->toBe('party_d');

    // Republican (Minority) view with include_simulated=1 reads house + party_r only and marks Chair acts read-only.
    $r = $this->getJson('/api/v1/committees/HSIF/workbench?branch='.World::BRANCH.'&view=R&include_simulated=1')
        ->assertOk()
        ->json();

    expect($r['data']['perspective']['party'])->toBe('R')
        ->and($r['data']['perspective']['status'])->toBe('minority')
        ->and($r['data']['perspective']['can_exercise_chair_acts'])->toBeFalse()
        ->and($r['meta']['stores_read'])->toBe(['house', 'party_r'])
        ->and($r['meta']['store_excluded'])->toBe('party_d')
        ->and($r['data']['contacts'][0]['store'])->toBe('party_r')
        ->and($r['data']['oversight']['letters']['party'][0]['store'])->toBe('party_r')
        ->and($r['data']['hearings']['party_drafts'][0]['store'])->toBe('party_r')
        ->and($r['data']['knowledge_base']['party_memos'][0]['store'])->toBe('party_r');

    // D and R contacts/letters are completely distinct.
    expect($d['data']['contacts'][0]['name'])->not->toBe($r['data']['contacts'][0]['name']);

    // Anonymous party workbench access on main is strictly refused.
    $this->getJson('/api/v1/committees/HSIF/workbench?branch=main&view=D')->assertForbidden();
});

test('roster shows each 119th member once even when 120th seats also exist', function () {
    $observer = app(\App\Ingest\Observer::class);
    $now = \Carbon\CarbonImmutable::parse('2027-01-10T12:00:00Z');
    foreach ([119, 120] as $congress) {
        $observer->observe('committee.members_elected', 'committee_roster', "HSIF:{$congress}", [
            'committee_id' => 'HSIF',
            'members' => [
                ['person_id' => World::MEMBER_D, 'party' => 'D', 'rank' => 1, 'position' => $congress === 119 ? 'ranking_member' : 'chair'],
                ['person_id' => World::MEMBER_R, 'party' => 'R', 'rank' => 1, 'position' => $congress === 119 ? 'chair' : 'ranking_member'],
            ],
        ], ['system' => 'simulated-clerk-feed', 'simulated' => true], $now->addMinutes($congress), [], World::BRANCH, $congress);
    }

    $roster = $this->getJson('/api/v1/committees/HSIF/workbench?branch='.World::BRANCH.'&view=D')
        ->assertOk()
        ->json('data.roster');

    expect($roster['democratic'])->toHaveCount(1)
        ->and($roster['republican'])->toHaveCount(1)
        ->and($roster['republican'][0]['position_119'])->toBe('chair');
});
