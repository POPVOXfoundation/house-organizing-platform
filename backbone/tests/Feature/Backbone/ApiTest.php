<?php

use App\Authority\ActService;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Support\World;

beforeEach(fn () => World::build());

function actingAsPerson(string $personId): void
{
    Sanctum::actingAs(User::factory()->create(['person_id' => $personId]));
}

function seedAdviceAndAgreements(): array
{
    $acts = app(ActService::class);
    $rec = $acts->submit(World::PARLIAMENTARIAN, 'referral.recommended', [
        'bill_id' => World::BILL, 'bill_version' => 1, 'rationale' => 'Rule X 1(f)',
        'committees' => [['committee_id' => 'HSIF', 'referral_type' => 'primary']],
    ], World::BRANCH, World::january())['event'];
    $acts->submit(World::SPEAKER, 'delegation.granted', [
        'grantor_capacity' => 'speaker', 'grantor_office_id' => 'office:speaker',
        'grantee_person_id' => World::SPEAKER_STAFF, 'act_types' => ['referral.made'], 'purpose' => 'Routine referrals',
    ], World::BRANCH, World::january());
    $acts->submit(World::D_LEADER, 'slate.entry_drafted', [
        'party' => 'D', 'congress' => 120, 'committee_id' => 'HSIF', 'person_id' => World::MEMBER_D,
    ], World::BRANCH, World::january());

    return ['recommendation' => $rec];
}

test('the act type registry describes each act and its authority', function () {
    $types = collect($this->getJson('/api/v1/act-types')->assertOk()->json('data'))->keyBy('name');

    expect($types)->toHaveCount(13)
        ->and($types['referral.made']['authority']['citation'])->toBe('House Rule XII, clause 2')
        ->and($types['referral.made']['delegable_by'])->toBe('speaker')
        ->and($types['referral.recommended']['event_class'])->toBe('professional_recommendation')
        ->and($types['ratio.agreed']['delegable'])->toBeFalse();
});

test('an anonymous viewer sees only the public record', function () {
    seedAdviceAndAgreements();

    $events = collect($this->getJson('/api/v1/stores/house/events?branch='.World::BRANCH)->assertOk()->json('data'));

    expect($events->pluck('visibility')->unique()->values()->all())->toBe(['public'])
        ->and($events->where('action_type', 'referral.recommended'))->toBeEmpty()
        ->and($events->where('action_type', 'delegation.granted'))->toBeEmpty();

    $this->getJson('/api/v1/stores/party_d/events?branch='.World::BRANCH)->assertNotFound();
});

test('advice on a bill is visible to people with institutional roles, labeled as advice', function () {
    seedAdviceAndAgreements();

    expect($this->getJson('/api/v1/bills/'.World::BILL.'?branch='.World::BRANCH)->json('data.advice'))->toBeEmpty();

    actingAsPerson(World::SPEAKER_STAFF);
    $advice = $this->getJson('/api/v1/bills/'.World::BILL.'?branch='.World::BRANCH)->assertOk()->json('data.advice');

    expect($advice)->toHaveCount(1)
        ->and($advice[0]['event_class'])->toBe('professional_recommendation')
        ->and($advice[0]['changes_state'])->toBeFalse();
});

test('a party store is readable only by that party\'s leadership and staff', function () {
    seedAdviceAndAgreements();
    $url = '/api/v1/stores/party_d/events?branch='.World::BRANCH;

    actingAsPerson(World::R_LEADER);
    $this->getJson($url)->assertNotFound();

    actingAsPerson(World::D_STAFF);
    expect($this->getJson($url)->assertOk()->json('data'))->toHaveCount(1);
});

test('delegations are internal to the people and office involved', function () {
    seedAdviceAndAgreements();

    actingAsPerson(World::SPEAKER_STAFF);
    expect($this->getJson('/api/v1/delegations?branch='.World::BRANCH)->assertOk()->json('data'))->toHaveCount(1);

    actingAsPerson(World::MEMBER_D);
    expect($this->getJson('/api/v1/delegations?branch='.World::BRANCH)->assertOk()->json('data'))->toBeEmpty();
});

test('acts are submitted through the API and refusals explain why', function () {
    actingAsPerson(World::MEMBER_D);
    $this->postJson('/api/v1/acts', [
        'act_type' => 'referral.made', 'branch' => World::BRANCH, 'effective_at' => World::january()->toIso8601String(),
        'payload' => ['bill_id' => World::BILL, 'bill_version' => 1, 'committees' => [['committee_id' => 'HSIF', 'referral_type' => 'primary']]],
    ])->assertStatus(422)->assertJsonPath('reason', 'no_authority');

    actingAsPerson(World::SPEAKER);
    $this->postJson('/api/v1/acts', [
        'act_type' => 'referral.made', 'branch' => World::BRANCH, 'effective_at' => World::january()->toIso8601String(),
        'payload' => ['bill_id' => World::BILL, 'bill_version' => 1, 'committees' => [['committee_id' => 'HSIF', 'referral_type' => 'primary']]],
    ])->assertCreated()->assertJsonPath('data.actor_capacity', 'speaker')->assertJsonPath('data.changes_state', true);

    expect($this->getJson('/api/v1/bills/'.World::BILL.'?branch='.World::BRANCH)->json('data.status'))->toBe('referred');
});

test('writes require a login linked to a person', function () {
    $this->postJson('/api/v1/acts', ['act_type' => 'referral.made', 'payload' => []])->assertUnauthorized();
});

test('a two-signature act moves from pending to recorded through the API', function () {
    actingAsPerson(World::D_LEADER);
    $pending = $this->postJson('/api/v1/acts', [
        'act_type' => 'ratio.agreed', 'branch' => World::BRANCH, 'effective_at' => World::january()->toIso8601String(),
        'payload' => ['congress' => 120, 'committee_id' => 'HSIF', 'seats' => ['D' => 30, 'R' => 24]],
    ])->assertStatus(202)->json('data');

    actingAsPerson(World::MEMBER_D);
    $this->getJson("/api/v1/stores/house/pending-acts/{$pending['id']}?branch=".World::BRANCH)->assertNotFound();

    actingAsPerson(World::R_LEADER);
    $this->postJson("/api/v1/stores/house/pending-acts/{$pending['id']}/signatures", ['payload_hash' => $pending['payload_hash']])
        ->assertCreated()->assertJsonCount(2, 'data.signatures');

    // The agreement is controlled: the two leadership offices see it; the public does not.
    $this->getJson('/api/v1/stores/house/events?action_type=ratio.agreed&branch='.World::BRANCH)->assertJsonCount(1, 'data');
    auth('sanctum')->forgetUser();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/stores/house/events?action_type=ratio.agreed&branch='.World::BRANCH)->assertJsonCount(0, 'data');
});

test('the ledger verifies through the API', function () {
    $this->getJson('/api/v1/stores/house/verify?branch='.World::BRANCH)->assertOk()->assertJsonPath('data.ok', true);
});
