<?php

use App\Ingest\Analyst;
use App\Ingest\Observer;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\World;

beforeEach(fn () => World::build());

test('the hash chain verifies on the main line and on a scenario branch', function () {
    $ledger = app(Ledger::class);

    expect($ledger->verify(Store::House)['ok'])->toBeTrue()
        ->and($ledger->verify(Store::House, World::BRANCH)['ok'])->toBeTrue()
        ->and($ledger->verify(Store::House)['checked'])->toBeGreaterThan(5);
});

test('the database refuses to update an event or delete a main-line event', function () {
    $id = DB::connection('house')->table('events')->where('branch', 'main')->value('id');

    expect(fn () => DB::connection('house')->transaction(
        fn () => DB::connection('house')->table('events')->where('id', $id)->update(['payload' => '{}'])
    ))->toThrow(QueryException::class, 'append-only');

    expect(fn () => DB::connection('house')->transaction(
        fn () => DB::connection('house')->table('events')->where('id', $id)->delete()
    ))->toThrow(QueryException::class, 'cannot be deleted');
});

test('a silent edit breaks the chain and verification names the event', function () {
    $db = DB::connection('house');
    $target = $db->table('events')->where('branch', 'main')->orderBy('sequence')->skip(2)->first();

    // Simulate an edit that bypasses the database rule.
    $db->statement('ALTER TABLE events DISABLE TRIGGER events_append_only');
    $db->table('events')->where('id', $target->id)->update(['payload' => json_encode(['name' => 'Tampered'])]);
    $db->statement('ALTER TABLE events ENABLE TRIGGER events_append_only');

    $report = app(Ledger::class)->verify(Store::House);

    expect($report['ok'])->toBeFalse()
        ->and($report['failure']['event_id'])->toBe($target->id)
        ->and($report['failure']['problem'])->toBe('event contents do not match their hash');
});

test('a simulated source cannot write to the main line', function () {
    app(Observer::class)->observe('person.recorded', 'person', 'persona:x', ['kind' => 'staff', 'name' => 'X'],
        ['system' => 'simulated-clerk-feed', 'simulated' => true], CarbonImmutable::now());
})->throws(InvalidArgumentException::class, 'Simulated observations cannot be written to the main line');

test('scenario events never appear in the main line record', function () {
    expect(DB::connection('house')->table('bills')->where('branch', 'main')->count())->toBe(0)
        ->and(DB::connection('house')->table('bills')->where('branch', World::BRANCH)->count())->toBe(1)
        ->and(DB::connection('house')->table('people')->where('branch', 'main')->where('fictional', true)->count())->toBe(0);
});

test('a scenario branch inherits the main line up to its fork, then diverges', function () {
    $ledger = app(Ledger::class);
    $branchPeople = DB::connection('house')->table('people')->where('branch', World::BRANCH)->count();
    $mainPeople = DB::connection('house')->table('people')->where('branch', 'main')->count();

    // Five Members from the main line plus three fictional staff personas.
    expect($mainPeople)->toBe(5)->and($branchPeople)->toBe(8);

    // A later main-line event does not leak into the forked scenario.
    app(Observer::class)->observe('person.recorded', 'person', 'bioguide:N000001', ['kind' => 'member', 'name' => 'New', 'party' => 'D'],
        ['system' => 'test-fixture'], CarbonImmutable::now());
    expect(DB::connection('house')->table('people')->where('branch', World::BRANCH)->count())->toBe(8);

    // Rebuilding the scenario from its events gives the same state.
    $ledger->rebuildProjections(Store::House, World::BRANCH);
    expect(DB::connection('house')->table('people')->where('branch', World::BRANCH)->count())->toBe(8);
});

test('a scenario branch can be removed as a unit, leaving the main line intact', function () {
    $ledger = app(Ledger::class);
    $mainBefore = DB::connection('house')->table('events')->where('branch', 'main')->count();

    $ledger->removeBranch(Store::House, World::BRANCH);

    expect(DB::connection('house')->table('events')->where('branch', World::BRANCH)->count())->toBe(0)
        ->and(DB::connection('house')->table('events')->where('branch', 'main')->count())->toBe($mainBefore)
        ->and($ledger->verify(Store::House)['ok'])->toBeTrue();
});

test('a machine inference is recorded as advice and never changes the record', function () {
    $event = app(Analyst::class)->record('jurisdiction.analyzed', 'bill', World::BILL, 1,
        ['suggested' => [['committee_id' => 'HSJU', 'referral_type' => 'primary']]],
        ['method' => 'model', 'provider' => 'example', 'model' => 'example-model', 'inputs' => ['bill_version' => 1], 'sources' => ['House Rule X'], 'uncertainty' => 0.4],
        World::january(), World::BRANCH, 120);

    expect($event->changesState)->toBeFalse()
        ->and($event->actorPersonId)->toBeNull()
        ->and(DB::connection('house')->table('referrals')->count())->toBe(0)
        ->and(DB::connection('house')->table('bills')->where('branch', World::BRANCH)->value('status'))->toBe('introduced');
});

test('an analysis must say whether it came from a model or a computation', function () {
    app(Analyst::class)->record('x', 'bill', World::BILL, 1, [], ['inputs' => [], 'sources' => []], World::january(), World::BRANCH);
})->throws(InvalidArgumentException::class);

test('payloads with empty objects and nested values verify after storage', function () {
    app(Observer::class)->observe('person.recorded', 'person', 'bioguide:E000001',
        ['kind' => 'member', 'name' => 'Empty Social', 'attributes' => ['social' => (object) [], 'terms' => 3, 'share' => 0.5, 'tags' => []]],
        ['system' => 'test-fixture'], CarbonImmutable::now());

    expect(app(Ledger::class)->verify(Store::House)['ok'])->toBeTrue();
});
