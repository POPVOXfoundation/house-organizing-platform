<?php

use Illuminate\Support\Facades\Http;

function fakeBackboneResponses(): void
{
    Http::fake([
        '*/api/v1/committees/overview*' => Http::response([
            'data' => [
                [
                    'id' => 'HSIF',
                    'name' => 'Committee on Energy and Commerce',
                    'kind' => 'standing',
                    'url' => 'https://energycommerce.house.gov/',
                    'subcommittee_count' => 6,
                    'seats_119' => ['total' => 54, 'D' => 24, 'R' => 30, 'D_returning' => 20, 'R_returning' => 25],
                ],
                [
                    'id' => 'HSHA',
                    'name' => 'Committee on House Administration',
                    'kind' => 'standing',
                    'url' => 'https://cha.house.gov/',
                    'subcommittee_count' => 3,
                    'seats_119' => ['total' => 12, 'D' => 4, 'R' => 8, 'D_returning' => 4, 'R_returning' => 6],
                ],
            ],
            'meta' => ['branch' => '120-organizing', 'committee_count' => 2],
        ]),
        '*/api/v1/committees/HSIF/workbench*view=R*' => Http::response(sampleWorkbenchPayload('R')),
        '*/api/v1/committees/HSIF/workbench*' => Http::response(sampleWorkbenchPayload('D')),
    ]);
}

function sampleWorkbenchPayload(string $party): array
{
    $isD = $party === 'D';
    $store = $isD ? 'party_d' : 'party_r';
    $other = $isD ? 'party_r' : 'party_d';

    return [
        'data' => [
            'committee' => [
                'id' => 'HSIF',
                'name' => 'Committee on Energy and Commerce',
                'kind' => 'standing',
                'url' => 'https://energycommerce.house.gov/',
                'established_at' => '2025-01-03T23:00:00Z',
                'basis_event_id' => '01900000-0000-7000-8000-000000000001',
            ],
            'perspective' => [
                'party' => $party,
                'party_name' => $isD ? 'Democratic' : 'Republican',
                'status' => $isD ? 'majority' : 'minority',
                'role_label' => $isD ? 'Majority · Chair Workspace' : 'Minority · Ranking Member Workspace',
                'party_store' => $store,
                'inaccessible_store' => $other,
                'can_exercise_chair_acts' => $isD,
                'read_only_public_demo' => true,
                'authority_summary' => $isD ? 'Majority Chair workspace.' : 'Minority Ranking Member workspace.',
                'actions' => [
                    [
                        'act_type' => 'subcommittee.established',
                        'label' => 'Establish Subcommittee',
                        'store' => 'house',
                        'authority_citation' => 'House Rule XI, clause 1(a)',
                        'delegable_by' => null,
                        'authorized_in_view' => $isD,
                        'view_note' => 'Chair only',
                    ],
                ],
            ],
            'subcommittees' => [
                [
                    'id' => 'HSIF14',
                    'name' => 'Subcommittee on Health',
                    'jurisdiction' => 'Public health and FDA',
                    'established_at' => '2025-01-13T23:00:00Z',
                    'basis_event_id' => '01900000-0000-7000-8000-000000000002',
                    'referred_bill_count' => 1,
                    'contacts' => [],
                ],
            ],
            'contacts' => [
                [
                    'id' => 'c1',
                    'subcommittee_id' => null,
                    'name' => $isD ? 'Jordan Alvarez (fictional)' : 'Caleb Thornton (fictional)',
                    'role_title' => $isD ? 'Majority Staff Director' : 'Minority Staff Director',
                    'email' => 'demo@example.com',
                    'phone' => '(202) 555-0101',
                    'room' => '2125 Rayburn HOB',
                    'portfolio' => 'Operations',
                    'store' => $store,
                    'visibility' => 'party',
                ],
            ],
            'bills' => [
                [
                    'id' => '120-hr-104',
                    'congress' => 120,
                    'number' => 'H.R. 104',
                    'title' => 'Clinical AI Transparency Act',
                    'version' => 1,
                    'status' => 'referred',
                    'introduced_at' => '2027-01-12T19:00:00Z',
                    'referral_type' => 'primary',
                    'referral_event_id' => '01900000-0000-7000-8000-000000000009',
                    'referred_at' => '2027-01-12T19:10:00Z',
                    'subcommittee_referrals' => [],
                    'ai_advice' => [
                        [
                            'event_id' => '01900000-0000-7000-8000-000000000010',
                            'event_class' => 'machine_inference',
                            'changes_state' => false,
                            'output' => ['suggested_subcommittee_name' => 'Subcommittee on Health', 'rationale' => 'Matches Rule X', 'confidence' => 0.9],
                            'run' => ['provider' => 'anthropic', 'model' => 'claude-sonnet', 'sources' => [['citation' => 'Rule X 1(f)']], 'uncertainty' => ['level' => 'low']],
                        ],
                    ],
                ],
            ],
            'jurisdiction' => [
                [
                    'id' => 'HSIF-1',
                    'citation' => 'House Rule X, clause 1(f)(1)',
                    'text' => 'Biomedical research and development.',
                    'rules_version' => 'H.Res.5-120 (simulated)',
                    'basis_event_id' => '01900000-0000-7000-8000-000000000003',
                ],
            ],
            'roster' => [
                'democratic' => [],
                'republican' => [],
                'summary' => [
                    'total_119' => 54, 'd_119' => 24, 'r_119' => 30,
                    'd_returning' => 20, 'd_departing' => 4,
                    'r_returning' => 25, 'r_departing' => 5,
                    'd_senior_returning' => 'Frank Pallone',
                    'r_senior_returning' => 'Brett Guthrie',
                    'ratio_agreed' => null,
                ],
            ],
            'hearings' => ['published' => [], 'party_drafts' => []],
            'witnesses' => ['published' => [], 'party_bench' => []],
            'oversight' => [
                'regulations' => [],
                'court_cases' => [],
                'reports_due' => [],
                'gao_reports' => [],
                'crs_reports' => [],
                'cbo_reports' => [],
                'letters' => ['committee' => [], 'party' => []],
            ],
            'knowledge_base' => ['institutional' => [], 'party_memos' => []],
            'ledger_verification' => [
                'house' => ['ok' => true, 'checked' => 921],
                'party' => ['ok' => true, 'checked' => 156],
            ],
        ],
        'meta' => [
            'branch' => '120-organizing',
            'view' => $party,
            'stores_read' => ['house', $store],
            'store_excluded' => $other,
        ],
    ];
}

test('public committee directory renders without login', function () {
    fakeBackboneResponses();

    $this->get('/committees')
        ->assertOk()
        ->assertSee('Committee on Energy and Commerce')
        ->assertSee('Committee on House Administration')
        ->assertSee('Public Read-Only Explorer');
});

test('public committee workbench shows isolated D Majority and R Minority views', function () {
    fakeBackboneResponses();

    $this->get('/committees/HSIF?view=D')
        ->assertOk()
        ->assertSee('Committee on Energy and Commerce')
        ->assertSee('Majority · Chair Workspace')
        ->assertSee('Jordan Alvarez (fictional)')
        ->assertSee('party_d')
        ->assertDontSee('Caleb Thornton (fictional)');

    $this->get('/committees/HSIF?view=R')
        ->assertOk()
        ->assertSee('Minority · Ranking Member Workspace')
        ->assertSee('Caleb Thornton (fictional)')
        ->assertSee('Locked · Majority Chair Only')
        ->assertDontSee('Jordan Alvarez (fictional)');
});
