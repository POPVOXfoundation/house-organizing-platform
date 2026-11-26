<?php

use App\Authority\ActService;
use App\Authority\AuthorityResolver;
use App\Ingest\HouseBaseline;
use App\Ingest\Scenario;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
| Loads the real seed files (data/seed) and the simulated scenario. These
| are slow, so they are grouped: skip them with --exclude-group=slow.
*/
beforeEach(fn () => app(HouseBaseline::class)->load());

test('the real record loads, verifies, reproduces the reported totals, and reloads as a no-op', function () {
    $house = DB::connection('house');
    expect(app(Ledger::class)->verify(Store::House)['ok'])->toBeTrue();

    // 2026 results for the 435 voting seats.
    $voting = $house->table('election_results')->where('branch', 'main')->whereNotIn('state', ['AS', 'DC', 'GU', 'MP', 'VI', 'PR']);
    expect((clone $voting)->count())->toBe(435)
        ->and((clone $voting)->where('winner_party', 'D')->count())->toBe(259)
        ->and((clone $voting)->where('winner_party', 'R')->count())->toBe(173)
        ->and((clone $voting)->whereNull('winner_person_id')->count())->toBe(3);

    // Members-elect without Bioguide IDs carry provisional identifiers.
    $elect = $house->table('people')->where('branch', 'main')->where('kind', 'member_elect')->get();
    expect($elect)->not->toBeEmpty()
        ->and($elect->every(fn ($p) => str_starts_with($p->id, 'provisional:')))->toBeTrue();

    // Loading again appends nothing.
    expect(array_sum(app(HouseBaseline::class)->load()))->toBe(0);
})->group('slow');

test('the scenario organizes before Opening Day and plays Opening Day only on its branch', function () {
    $scenario = app(Scenario::class);
    $scenario->start('test-120');
    $resolver = app(AuthorityResolver::class);

    // In December the 119th Speaker still serves; no 120th Speaker exists.
    expect($resolver->holder('speaker', 'office:speaker', CarbonImmutable::parse('2026-12-01'), 'test-120'))->toBe('bioguide:J000299');

    // A party can slate a Member-elect who has no Bioguide ID yet.
    $memberElect = DB::connection('house')->table('people')->where('branch', 'test-120')
        ->where('kind', 'member_elect')->where('party', 'D')->value('id');
    $draft = app(ActService::class)->submit('bioguide:J000294', 'slate.entry_drafted', [
        'party' => 'D', 'congress' => 120, 'committee_id' => 'HSIF', 'person_id' => $memberElect,
    ], 'test-120', CarbonImmutable::parse('2026-12-01 12:00:00'))['event'];
    expect($draft->store)->toBe(Store::PartyD)->and($draft->payload['person_id'])->toStartWith('provisional:');

    $result = $scenario->advance('opening-day', 'test-120');
    $speakers = fn ($branch) => DB::connection('house')->table('role_terms')->where('branch', $branch)
        ->where('capacity', 'speaker')->where('congress', 120)->count();

    expect($result['members_sworn'])->toBe(437)
        ->and($speakers('test-120'))->toBe(1)
        ->and($speakers('main'))->toBe(0)
        ->and($resolver->holder('speaker', 'office:speaker', CarbonImmutable::parse('2027-01-04'), 'test-120'))->toBe('bioguide:J000294')
        ->and(DB::connection('house')->table('congress_state')->where('branch', 'main')->where('congress', 120)->exists())->toBeFalse()
        ->and(app(Ledger::class)->verify(Store::House, 'test-120')['ok'])->toBeTrue();
})->group('slow');
