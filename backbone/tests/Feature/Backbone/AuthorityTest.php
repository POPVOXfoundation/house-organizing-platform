<?php

use App\Authority\ActRejected;
use App\Authority\ActService;
use App\Ingest\Observer;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Illuminate\Support\Facades\DB;
use Tests\Support\World;

beforeEach(fn () => World::build());

function acts(): ActService
{
    return app(ActService::class);
}

function referral(array $overrides = []): array
{
    return array_merge([
        'bill_id' => World::BILL,
        'bill_version' => 1,
        'committees' => [['committee_id' => 'HSIF', 'referral_type' => 'primary']],
    ], $overrides);
}

test('the Speaker can refer a bill once the House has convened and adopted its rules', function () {
    $result = acts()->submit(World::SPEAKER, 'referral.made', referral(), World::BRANCH, World::january());

    expect($result['status'])->toBe('recorded')
        ->and($result['event']->changesState)->toBeTrue()
        ->and($result['event']->actorCapacity)->toBe('speaker')
        ->and($result['event']->authorityBasis['citation'])->toBe('House Rule XII, clause 2')
        ->and(DB::connection('house')->table('referrals')->where('branch', World::BRANCH)->count())->toBe(1);
});

test('nothing can be referred before the 120th Congress convenes', function () {
    acts()->submit(World::SPEAKER, 'referral.made', referral(), World::BRANCH, World::convenesAt()->subDay());
})->throws(ActRejected::class, 'have not been adopted as of 2027-01-02');

test('authority is checked as of the effective date, not as of today', function () {
    // The Speaker's term ends (in the scenario) on January 20.
    $end = World::convenesAt()->addDays(17);
    app(Observer::class)->observe('role.term_ended', 'role_term', 'speaker-120',
        ['person_id' => World::SPEAKER, 'office_id' => 'office:speaker', 'capacity' => 'speaker'],
        ['system' => 'simulated-clerk-feed', 'simulated' => true], $end, branch: World::BRANCH, congress: 120);

    // An act dated during the term is accepted; one dated after it is not.
    expect(acts()->submit(World::SPEAKER, 'referral.made', referral(), World::BRANCH, $end->subDays(3))['status'])->toBe('recorded');
    expect(fn () => acts()->submit(World::SPEAKER, 'referral.made', referral(), World::BRANCH, $end->addDay()))
        ->toThrow(ActRejected::class, 'No authority for referral.made as of 2027-01-21');
});

test('a referral before the rules are adopted is refused even by the Speaker', function () {
    // After the Speaker's election (one hour after convening) but before the rules (two hours).
    acts()->submit(World::SPEAKER, 'referral.made', referral(), World::BRANCH, World::convenesAt()->addMinutes(90));
})->throws(ActRejected::class, 'have not been adopted');

test('a Member without the role cannot refer', function () {
    acts()->submit(World::MEMBER_D, 'referral.made', referral(), World::BRANCH, World::january());
})->throws(ActRejected::class, 'No authority');

test('staff can refer under a delegation, and the event cites it', function () {
    $grant = acts()->submit(World::SPEAKER, 'delegation.granted', [
        'grantor_capacity' => 'speaker',
        'grantor_office_id' => 'office:speaker',
        'grantee_person_id' => World::SPEAKER_STAFF,
        'act_types' => ['referral.made'],
        'purpose' => 'Routine referrals',
    ], World::BRANCH, World::january());

    $event = acts()->submit(World::SPEAKER_STAFF, 'referral.made', referral(), World::BRANCH, World::january()->addHour())['event'];

    expect($grant['event']->visibility->value)->toBe('internal')
        ->and($event->actorPersonId)->toBe(World::SPEAKER_STAFF)
        ->and($event->signatures[0]['via'])->toBe('delegation')
        ->and($event->signatures[0]['delegated_by'])->toBe(World::SPEAKER)
        ->and($event->authorityBasis['delegation_id'])->toBe($grant['event']->objectId);
});

test('a revoked delegation no longer gives authority', function () {
    $id = acts()->submit(World::SPEAKER, 'delegation.granted', [
        'grantor_capacity' => 'speaker', 'grantor_office_id' => 'office:speaker',
        'grantee_person_id' => World::SPEAKER_STAFF, 'act_types' => ['referral.made'], 'purpose' => 'Routine referrals',
    ], World::BRANCH, World::january())['event']->objectId;

    acts()->submit(World::SPEAKER, 'delegation.revoked', ['delegation_id' => $id, 'grantor_office_id' => 'office:speaker'], World::BRANCH, World::january()->addHour());

    acts()->submit(World::SPEAKER_STAFF, 'referral.made', referral(), World::BRANCH, World::january()->addHours(2));
})->throws(ActRejected::class, 'No authority');

test('delegated authority cannot be delegated again', function () {
    acts()->submit(World::SPEAKER, 'delegation.granted', [
        'grantor_capacity' => 'speaker', 'grantor_office_id' => 'office:speaker',
        'grantee_person_id' => World::SPEAKER_STAFF, 'act_types' => ['referral.made'], 'purpose' => 'Routine referrals',
    ], World::BRANCH, World::january());

    acts()->submit(World::SPEAKER_STAFF, 'delegation.granted', [
        'grantor_capacity' => 'speaker', 'grantor_office_id' => 'office:speaker',
        'grantee_person_id' => World::D_STAFF, 'act_types' => ['referral.made'], 'purpose' => 'Passing it on',
    ], World::BRANCH, World::january()->addHour());
})->throws(ActRejected::class, 'No authority for delegation.granted');

test('an act that cannot be delegated is refused in a delegation', function () {
    acts()->submit(World::SPEAKER, 'delegation.granted', [
        'grantor_capacity' => 'speaker', 'grantor_office_id' => 'office:speaker',
        'grantee_person_id' => World::SPEAKER_STAFF, 'act_types' => ['ratio.agreed'], 'purpose' => 'x',
    ], World::BRANCH, World::january());
})->throws(ActRejected::class, 'cannot be delegated');

test('the Parliamentarian recommends but the recommendation changes nothing', function () {
    $rec = acts()->submit(World::PARLIAMENTARIAN, 'referral.recommended', referral(['rationale' => 'Biomedical research, Rule X 1(f)']), World::BRANCH, World::january())['event'];

    expect($rec->eventClass->value)->toBe('professional_recommendation')
        ->and($rec->changesState)->toBeFalse()
        ->and($rec->visibility->value)->toBe('advisory')
        ->and(DB::connection('house')->table('referrals')->count())->toBe(0);
});

test('the Parliamentarian cannot make the referral', function () {
    acts()->submit(World::PARLIAMENTARIAN, 'referral.made', referral(), World::BRANCH, World::january());
})->throws(ActRejected::class, 'No authority');

test('following a recommendation is recorded as followed', function () {
    $rec = acts()->submit(World::PARLIAMENTARIAN, 'referral.recommended', referral(['rationale' => 'Rule X 1(f)']), World::BRANCH, World::january())['event'];
    $event = acts()->submit(World::SPEAKER, 'referral.made', referral(['recommendation_event_id' => $rec->id]), World::BRANCH, World::january()->addHour())['event'];

    expect($event->advisoryRefs[0])->toMatchArray(['event_id' => $rec->id, 'disposition' => 'followed'])
        ->and($event->payload['departs_from_recommendation'])->toBeFalse();
});

test('departing from a recommendation requires a reason, which is recorded', function () {
    $rec = acts()->submit(World::PARLIAMENTARIAN, 'referral.recommended', referral(['rationale' => 'Rule X 1(f)']), World::BRANCH, World::january())['event'];
    $judiciary = ['committees' => [['committee_id' => 'HSJU', 'referral_type' => 'primary']], 'recommendation_event_id' => $rec->id];

    expect(fn () => acts()->submit(World::SPEAKER, 'referral.made', referral($judiciary), World::BRANCH, World::january()->addHour()))
        ->toThrow(ActRejected::class, 'needs a stated reason');

    $event = acts()->submit(World::SPEAKER, 'referral.made', referral($judiciary + ['departure_reason' => 'Primarily amends Title 18']), World::BRANCH, World::january()->addHour())['event'];

    expect($event->advisoryRefs[0]['disposition'])->toBe('departed')
        ->and($event->advisoryRefs[0]['reason'])->toBe('Primarily amends Title 18')
        ->and(DB::connection('house')->table('referrals')->value('departs_from_recommendation'))->toBeTrue();
});

test('an act on an outdated bill version is refused', function () {
    acts()->submit(World::SPEAKER, 'referral.made', referral(['bill_version' => 2]), World::BRANCH, World::january());
})->throws(ActRejected::class, 'current version is 1');

test('a committee ratio takes effect only when both leaders have signed the same version', function () {
    $ratio = ['congress' => 120, 'committee_id' => 'HSIF', 'seats' => ['D' => 30, 'R' => 24]];

    $first = acts()->submit(World::D_LEADER, 'ratio.agreed', $ratio, World::BRANCH, World::january());
    expect($first['status'])->toBe('pending')
        ->and(DB::connection('house')->table('events')->where('action_type', 'ratio.agreed')->count())->toBe(0);

    // The same leader cannot sign twice for the other party.
    expect(fn () => acts()->sign(World::D_LEADER, Store::House, $first['pending']['id']))->toThrow(ActRejected::class, 'No authority');

    // A signer who reviewed a different version cannot sign this one.
    expect(fn () => acts()->sign(World::R_LEADER, Store::House, $first['pending']['id'], str_repeat('0', 64)))->toThrow(ActRejected::class, 'changed since you reviewed it');

    $done = acts()->sign(World::R_LEADER, Store::House, $first['pending']['id'], $first['pending']['payload_hash']);
    expect($done['status'])->toBe('recorded')
        ->and($done['event']->signatures)->toHaveCount(2)
        ->and($done['event']->visibility->value)->toBe('controlled');
});

test('a draft slate entry goes only to the party store and changes nothing in the House record', function () {
    $houseBefore = DB::connection('house')->table('events')->count();

    $draft = acts()->submit(World::D_LEADER, 'slate.entry_drafted', [
        'party' => 'D', 'congress' => 120, 'committee_id' => 'HSIF', 'person_id' => World::MEMBER_D,
    ], World::BRANCH, World::january())['event'];

    expect($draft->store)->toBe(Store::PartyD)
        ->and($draft->eventClass->value)->toBe('office_local_record')
        ->and(DB::connection('house')->table('events')->count())->toBe($houseBefore)
        ->and(DB::connection('party_d')->table('slate_entries')->where('branch', World::BRANCH)->count())->toBe(1)
        ->and(DB::connection('party_r')->table('events')->count())->toBe(0)
        ->and(DB::connection('house')->table('committee_seats')->count())->toBe(0);
});

test('a party cannot slate the other party\'s Members, and the other leader cannot draft its slate', function () {
    expect(fn () => acts()->submit(World::D_LEADER, 'slate.entry_drafted', [
        'party' => 'D', 'congress' => 120, 'committee_id' => 'HSIF', 'person_id' => World::MEMBER_R,
    ], World::BRANCH, World::january()))->toThrow(ActRejected::class, 'own Members');

    expect(fn () => acts()->submit(World::R_LEADER, 'slate.entry_drafted', [
        'party' => 'D', 'congress' => 120, 'committee_id' => 'HSIF', 'person_id' => World::MEMBER_D,
    ], World::BRANCH, World::january()))->toThrow(ActRejected::class, 'No authority');
});

test('a party delegation to its staff is recorded in the party store, not the House store', function () {
    $grant = acts()->submit(World::D_LEADER, 'delegation.granted', [
        'grantor_capacity' => 'party_leader', 'grantor_office_id' => 'party:D',
        'grantee_person_id' => World::D_STAFF, 'act_types' => ['slate.entry_drafted'], 'purpose' => 'Slate drafting',
    ], World::BRANCH, World::january())['event'];

    $draft = acts()->submit(World::D_STAFF, 'slate.entry_drafted', [
        'party' => 'D', 'congress' => 120, 'committee_id' => 'HSIF', 'person_id' => World::MEMBER_D,
    ], World::BRANCH, World::january()->addHour())['event'];

    expect($grant->store)->toBe(Store::PartyD)
        ->and($grant->visibility->value)->toBe('party')
        ->and(DB::connection('house')->table('delegations')->count())->toBe(0)
        ->and($draft->signatures[0]['via'])->toBe('delegation');
});

test('the committee chair can establish and rename a subcommittee, keeping its identifier', function () {
    acts()->submit(World::CHAIR, 'subcommittee.established', [
        'congress' => 120, 'committee_id' => 'HSIF', 'subcommittee_id' => 'HSIF14', 'name' => 'Subcommittee on Health',
    ], World::BRANCH, World::january());
    acts()->submit(World::CHAIR, 'subcommittee.renamed', [
        'congress' => 120, 'committee_id' => 'HSIF', 'subcommittee_id' => 'HSIF14', 'name' => 'Subcommittee on Health and Biomedical Research',
    ], World::BRANCH, World::january()->addHour());

    $row = DB::connection('house')->table('committees')->where('branch', World::BRANCH)->where('id', 'HSIF14')->first();
    expect($row->name)->toBe('Subcommittee on Health and Biomedical Research')->and($row->parent_id)->toBe('HSIF');
});

test('the Speaker cannot act for a committee', function () {
    acts()->submit(World::SPEAKER, 'subcommittee.established', [
        'congress' => 120, 'committee_id' => 'HSIF', 'subcommittee_id' => 'HSIF15', 'name' => 'X',
    ], World::BRANCH, World::january());
})->throws(ActRejected::class, 'No authority');

test('on a scenario branch the simulated clock cannot run backward', function () {
    acts()->submit(World::SPEAKER, 'referral.made', referral(), World::BRANCH, World::january()->addDay());
    acts()->submit(World::CHAIR, 'subcommittee.established', [
        'congress' => 120, 'committee_id' => 'HSIF', 'subcommittee_id' => 'HSIF16', 'name' => 'X',
    ], World::BRANCH, World::january());
})->throws(ActRejected::class, 'cannot take effect before');

test('every store still verifies after a full set of acts', function () {
    acts()->submit(World::SPEAKER, 'referral.made', referral(), World::BRANCH, World::january());
    acts()->submit(World::D_LEADER, 'slate.entry_drafted', ['party' => 'D', 'congress' => 120, 'committee_id' => 'HSIF', 'person_id' => World::MEMBER_D], World::BRANCH, World::january());

    $ledger = app(Ledger::class);
    foreach (Store::cases() as $store) {
        expect($ledger->verify($store, World::BRANCH)['ok'])->toBeTrue();
    }
});
