<?php

namespace App\Ingest;

use App\Ledger\Store;
use App\Ledger\Visibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Populates simulated 120th Congress committee workbench data strictly on
 * a scenario branch (never on main). Institutional records, published hearings,
 * observed oversight feeds (Regs.gov, CourtListener, statutory reports due,
 * GAO), official committee letters, and shared knowledge go to Store::House.
 * Democratic (Majority) and Republican (Minority) contacts, draft meetings,
 * witness benches, party oversight letters, and strategy memos go exclusively
 * to Store::PartyD and Store::PartyR respectively.
 */
class CommitteeScenario
{
    /**
     * Domain profiles for all 23 House committees so every committee has
     * authentic agencies, rooms, statutes, regulatory dockets, cases, GAO
     * topics, witnesses, hearings, and bills in the 120th scenario.
     */
    protected const PROFILES = [
        'HSIF' => [
            'room' => '2123 Rayburn House Office Building',
            'majority_room' => '2125 Rayburn HOB',
            'minority_room' => '2322A Rayburn HOB',
            'agency' => 'Federal Communications Commission (FCC)',
            'agency_short' => 'FCC',
            'secondary_agency' => 'Department of Health and Human Services (HHS)',
            'secondary_short' => 'HHS / FDA',
            'court' => 'U.S. Court of Appeals for the D.C. Circuit',
            'statute' => '47 U.S.C. § 230 / Communications Act & Public Health Service Act',
            'reg_docket' => 'FCC-2026-0418',
            'reg_title' => 'AI-Generated Robocall Authentication & Spectrum Coordination Framework',
            'case_docket' => 'No. 26-1142 (D.C. Cir.)',
            'case_title' => 'Telecom Industry Ass\'n v. FCC (Broadband Pole Attachment & AI Routing Standards)',
            'gao_id' => 'GAO-27-107412',
            'gao_title' => 'FDA Medical Device AI Post-Market Surveillance: Gaps in Adverse Event Reporting',
            'report_title' => 'Annual National Broadband Map Accuracy & BEAD Deployment Audit',
            'report_statute' => 'Pub. L. 117-58, § 60102(j)',
            'bill_prefix' => 'H.R. 104',
            'bill_title' => 'American Health Data Interoperability and Clinical AI Transparency Act',
            'bill2_prefix' => 'H.R. 142',
            'bill2_title' => 'Grid Reliability and Interstate Transmission Modernization Act',
            'hearing_title' => 'Examining Clinical AI Oversight, FDA Review Capacity, and Patient Safety',
            'draft_d_hearing' => 'Lowering Prescription Drug Costs & PBM Transparency Enforcement in 2027',
            'draft_r_hearing' => 'Minority Request: Permitting Reform and Baseload Power Reliability for Data Centers',
            'topics' => ['Health Care & FDA', 'Telecommunications & Spectrum', 'Energy & Grid Reliability', 'Data Privacy & AI'],
        ],
        'HSHA' => [
            'room' => '1310 Longworth House Office Building',
            'majority_room' => '1309 Longworth HOB',
            'minority_room' => '1216 Longworth HOB',
            'agency' => 'House Chief Administrative Officer (CAO)',
            'agency_short' => 'House CAO',
            'secondary_agency' => 'U.S. Election Assistance Commission (EAC)',
            'secondary_short' => 'EAC / LOC',
            'court' => 'U.S. District Court for the District of Columbia',
            'statute' => '2 U.S.C. § 5501 / Help America Vote Act (HAVA)',
            'reg_docket' => 'EAC-2026-0019',
            'reg_title' => 'Voluntary Voting System Guidelines (VVSG 2.1) Cybersecurity Update',
            'case_docket' => 'No. 1:26-cv-02184 (D.D.C.)',
            'case_title' => 'Civic Tech Coalition v. Library of Congress (Bulk Legislative Data Access)',
            'gao_id' => 'GAO-27-107205',
            'gao_title' => 'Congressional Support Agencies: Modernizing AI Governance and Application Deployment',
            'report_title' => 'Semi-Annual CAO IT Modernization, Cybersecurity, and AI Sandbox Report',
            'report_statute' => 'Legislative Branch Appropriations Act, 2 U.S.C. § 5507',
            'bill_prefix' => 'H.R. 108',
            'bill_title' => 'Congressional Institutional AI Architecture and Modernization Act',
            'bill2_prefix' => 'H.R. 156',
            'bill2_title' => 'Legislative Data Standards and Open Clerk Records Act',
            'hearing_title' => 'Modernizing House Operations for the 120th Congress: CAO Leadership and App Deployment',
            'draft_d_hearing' => 'Evaluating CAO Candidate Qualifications and Institutional AI Standards',
            'draft_r_hearing' => 'Minority Request: Member Office Security, Franking Modernization, and Election Administration',
            'topics' => ['House Modernization', 'CAO Oversight', 'Election Administration', 'Library of Congress & GPO'],
        ],
        'HSJU' => [
            'room' => '2141 Rayburn House Office Building',
            'majority_room' => '2138 Rayburn HOB',
            'minority_room' => 'B-351 Rayburn HOB',
            'agency' => 'Department of Justice (DOJ)',
            'agency_short' => 'DOJ',
            'secondary_agency' => 'U.S. Copyright Office / USPTO',
            'secondary_short' => 'USPTO',
            'court' => 'Supreme Court of the United States',
            'statute' => '28 U.S.C. / Positive Law Codification & Administrative Procedure Act',
            'reg_docket' => 'USPTO-2026-0084',
            'reg_title' => 'Inventorship and Authorship Guidance for AI-Assisted Works and Patents',
            'case_docket' => 'No. 26-411 (U.S.)',
            'case_title' => 'United States v. Digital Platforms Corp. (Antitrust Remedies & Algorithmic Pricing)',
            'gao_id' => 'GAO-27-107519',
            'gao_title' => 'Federal Courts IT Modernization: PACER Access and Case Management Resilience',
            'report_title' => 'Office of Law Revision Counsel Positive Law Codification Progress Report',
            'report_statute' => '2 U.S.C. § 285b',
            'bill_prefix' => 'H.R. 112',
            'bill_title' => 'Title 55 Positive Law Codification and Legislative Drafting Modernization Act',
            'bill2_prefix' => 'H.R. 164',
            'bill2_title' => 'Federal Judicial Ethics and Electronic Docketing Transparency Act',
            'hearing_title' => 'Oversight of the Office of Law Revision Counsel and AI-Assisted Positive Law Codification',
            'draft_d_hearing' => 'Antitrust Enforcement in Cloud Compute and Frontier AI Markets',
            'draft_r_hearing' => 'Minority Request: Federal Agency Compliance with Loper Bright Administrative Standards',
            'topics' => ['Positive Law & OLRC', 'Antitrust & IP', 'Federal Courts', 'Constitutional & Administrative Law'],
        ],
        'HSGO' => [
            'room' => '2154 Rayburn House Office Building',
            'majority_room' => '2157 Rayburn HOB',
            'minority_room' => '2105 Rayburn HOB',
            'agency' => 'Office of Management and Budget (OMB)',
            'agency_short' => 'OMB',
            'secondary_agency' => 'General Services Administration (GSA)',
            'secondary_short' => 'GSA',
            'court' => 'U.S. Court of Appeals for the D.C. Circuit',
            'statute' => '5 U.S.C. § 552 (FOIA) / Inspector General Act',
            'reg_docket' => 'OMB-2026-0032',
            'reg_title' => 'Federal Acquisition Regulation (FAR) AI Risk Management & Vendor Lock-In Clauses',
            'case_docket' => 'No. 26-5089 (D.C. Cir.)',
            'case_title' => 'Government Accountability Project v. OMB (Agency AI Inventory FOIA Disclosure)',
            'gao_id' => 'GAO-27-107101',
            'gao_title' => 'High-Risk Series Update: Federal IT Acquisition and Improper Payment Controls',
            'report_title' => 'Annual Federal Agency AI Use-Case Inventory & Compliance Assessment',
            'report_statute' => 'Pub. L. 117-263, § 7225',
            'bill_prefix' => 'H.R. 119',
            'bill_title' => 'Federal Procurement Transparency and Open-Architecture AI Act',
            'bill2_prefix' => 'H.R. 171',
            'bill2_title' => 'Inspector General Independence and Real-Time Audit Reporting Act',
            'hearing_title' => 'GAO High-Risk List 2027: Federal Contracting, IT Legacy Systems, and AI Governance',
            'draft_d_hearing' => 'Reviewing Executive Branch AI Procurement Contracts and Data Safeguards',
            'draft_r_hearing' => 'Minority Request: Federal Real Property Utilization and Improper Payments Audit',
            'topics' => ['Federal Procurement', 'Inspectors General', 'OMB & Civil Service', 'FOIA & Government Data'],
        ],
        'HSAP' => [
            'room' => '2359 Rayburn House Office Building',
            'majority_room' => 'H-307 The Capitol',
            'minority_room' => '1036 Longworth HOB',
            'agency' => 'Office of Management and Budget (OMB)',
            'agency_short' => 'OMB',
            'secondary_agency' => 'Government Accountability Office (GAO) / CRS / CBO',
            'secondary_short' => 'Legislative Branch',
            'court' => 'U.S. Court of Federal Claims',
            'statute' => 'Impoundment Control Act (2 U.S.C. § 681) & Antideficiency Act',
            'reg_docket' => 'OMB-2026-0041',
            'reg_title' => 'Circular A-11 Budget Execution and Apportionment Reporting Standards',
            'case_docket' => 'No. 26-904C (Fed. Cl.)',
            'case_title' => 'State Highway Departments v. OMB (Apportionment Timing Under Continuing Resolutions)',
            'gao_id' => 'GAO-27-107601',
            'gao_title' => 'Continuing Resolutions: Operational Costs and Agency Contracting Delays Across FY26',
            'report_title' => 'Quarterly Apportionment & Unobligated Balances Report to Congress',
            'report_statute' => 'Consolidated Appropriations Act, § 204',
            'bill_prefix' => 'H.R. 125',
            'bill_title' => 'FY2027 Legislative Branch Appropriations and Institutional Capacity Act',
            'bill2_prefix' => 'H.R. 180',
            'bill2_title' => 'Real-Time Apportionment and Budget Execution Transparency Act',
            'hearing_title' => 'FY2027 Full-Year Appropriations Outlook and Legislative Branch Technology Investment',
            'draft_d_hearing' => 'Restoring Congressional Technical Capacity: 1% Legislative Branch Investment Case',
            'draft_r_hearing' => 'Minority Request: Spending Caps, Rescissions, and Unobligated Agency Balances',
            'topics' => ['FY27 Appropriations', 'Legislative Branch Funding', 'Budget Execution', 'Community Project Funding'],
        ],
        'HSBA' => [
            'room' => '2128 Rayburn House Office Building',
            'majority_room' => '2129 Rayburn HOB',
            'minority_room' => '4340 O\'Neill HOB',
            'agency' => 'Securities and Exchange Commission (SEC)',
            'agency_short' => 'SEC',
            'secondary_agency' => 'Federal Reserve / OCC / FDIC',
            'secondary_short' => 'Federal Reserve',
            'court' => 'U.S. Court of Appeals for the Fifth Circuit',
            'statute' => 'Dodd-Frank Act & Securities Exchange Act of 1934',
            'reg_docket' => 'SEC-2026-0215',
            'reg_title' => 'Algorithmic Trading Risk Controls and Predictive Data Analytics Disclosure',
            'case_docket' => 'No. 26-60218 (5th Cir.)',
            'case_title' => 'Regional Bankers Ass\'n v. FDIC (Capital Requirements & Stress Test Transparency)',
            'gao_id' => 'GAO-27-107330',
            'gao_title' => 'AI in Consumer Credit Underwriting: Fair Lending Supervision Across Banking Regulators',
            'report_title' => 'FSOC Annual Systemic Risk and Non-Bank Financial Intermediation Report',
            'report_statute' => '12 U.S.C. § 5322(a)(2)(N)',
            'bill_prefix' => 'H.R. 131',
            'bill_title' => 'Digital Payment Stablecoin Oversight and Consumer Protection Act',
            'bill2_prefix' => 'H.R. 188',
            'bill2_title' => 'Community Bank Regulatory Tailoring and Housing Supply Act',
            'hearing_title' => 'Oversight of Prudential Regulators: AI Underwriting, Market Structure, and Housing Credit',
            'draft_d_hearing' => 'Consumer Protection in AI Credit Scoring and Junk Fee Enforcement',
            'draft_r_hearing' => 'Minority Request: Capital Formation, Basel III Endgame, and Digital Asset Clarity',
            'topics' => ['Banking & Prudential Oversight', 'Capital Markets', 'Digital Assets', 'Housing Finance'],
        ],
        'HSSY' => [
            'room' => '2318 Rayburn House Office Building',
            'majority_room' => '2321 Rayburn HOB',
            'minority_room' => '394 Ford HOB',
            'agency' => 'National Institute of Standards and Technology (NIST)',
            'agency_short' => 'NIST',
            'secondary_agency' => 'National Science Foundation (NSF) / DOE Office of Science',
            'secondary_short' => 'NSF / NASA',
            'court' => 'U.S. Court of Appeals for the Federal Circuit',
            'statute' => 'CHIPS and Science Act (Pub. L. 117-167)',
            'reg_docket' => 'NIST-2026-0055',
            'reg_title' => 'AI Safety Evaluation Benchmarks and Frontier Model Testing Standards',
            'case_docket' => 'No. 26-1402 (Fed. Cir.)',
            'case_title' => 'University Research Consortium v. DOE (Federally Funded R&D Data Licensing)',
            'gao_id' => 'GAO-27-107488',
            'gao_title' => 'National AI Research Resource (NAIRR): Compute Allocation and Security Controls',
            'report_title' => 'CHIPS & Science Act R&D Authorization and Research Security Progress Report',
            'report_statute' => 'Pub. L. 117-167, § 10393',
            'bill_prefix' => 'H.R. 137',
            'bill_title' => 'NIST AI Evaluation Standards and National Compute Access Act',
            'bill2_prefix' => 'H.R. 193',
            'bill2_title' => 'Commercial Space Launch Licensing and NASA Artemis Accountability Act',
            'hearing_title' => 'Advancing NIST AI Evaluation Science and Federal Research Compute Infrastructure',
            'draft_d_hearing' => 'Scaling the National AI Research Resource and Open Scientific Benchmarks',
            'draft_r_hearing' => 'Minority Request: Research Security, DOE National Labs, and Commercial Space',
            'topics' => ['NIST & AI Standards', 'NSF & Basic Research', 'NASA & Space', 'DOE National Labs'],
        ],
    ];

    /** Concise domain metadata for the remaining 16 committees. */
    protected const EXTRA_PROFILES = [
        'HSAG' => ['agency' => 'U.S. Department of Agriculture (USDA)', 'short' => 'USDA', 'room' => '1300 Longworth HOB', 'topic' => 'Farm Bill, Nutrition & Commodity Markets', 'statute' => '7 U.S.C. / Agricultural Act', 'court' => 'Eighth Circuit'],
        'HSAS' => ['agency' => 'Department of Defense (DoD)', 'short' => 'DoD', 'room' => '2118 Rayburn HOB', 'topic' => 'NDAA, Defense Acquisition & AI Autonomy', 'statute' => '10 U.S.C. / FY27 NDAA', 'court' => 'D.C. Circuit'],
        'HSBU' => ['agency' => 'Congressional Budget Office (CBO) & OMB', 'short' => 'CBO / OMB', 'room' => '210 Cannon HOB', 'topic' => 'Budget Resolution, Fiscal Trajectory & Scoring', 'statute' => 'Congressional Budget Act of 1974', 'court' => 'D.C. Circuit'],
        'HSED' => ['agency' => 'Department of Education & Department of Labor', 'short' => 'ED / DOL', 'room' => '2175 Rayburn HOB', 'topic' => 'Workforce Retraining, Higher Ed & ERISA', 'statute' => 'Higher Education Act & WIOA', 'court' => 'D.C. Circuit'],
        'HSFA' => ['agency' => 'Department of State & USAID', 'short' => 'State Dept.', 'room' => '2172 Rayburn HOB', 'topic' => 'Export Controls, Foreign Assistance & Treaties', 'statute' => 'Export Control Reform Act (50 U.S.C. § 4801)', 'court' => 'D.C. Circuit'],
        'HSHM' => ['agency' => 'Department of Homeland Security (DHS / CISA)', 'short' => 'DHS / CISA', 'room' => '310 Cannon HOB', 'topic' => 'Critical Infrastructure Cyber, Border & FEMA', 'statute' => 'Homeland Security Act & CIRCIA', 'court' => 'D.C. Circuit'],
        'HSII' => ['agency' => 'Department of the Interior (DOI)', 'short' => 'DOI', 'room' => '1324 Longworth HOB', 'topic' => 'Public Lands, Water, Minerals & Tribal Affairs', 'statute' => 'NEPA & Federal Land Policy Act', 'court' => 'Ninth Circuit'],
        'HLIG' => ['agency' => 'Office of the Director of National Intelligence (ODNI)', 'short' => 'ODNI', 'room' => 'HVC-304 The Capitol', 'topic' => 'Intelligence Authorization, FISA & AI Collection', 'statute' => 'National Security Act of 1947', 'court' => 'FISC / D.C. Circuit'],
        'HSPW' => ['agency' => 'Department of Transportation (DOT / FAA)', 'short' => 'DOT / FAA', 'room' => '2167 Rayburn HOB', 'topic' => 'Surface Transportation, Aviation & Water Resources', 'statute' => 'FAA Reauthorization Act & IIJA', 'court' => 'D.C. Circuit'],
        'HSRU' => ['agency' => 'House Floor & Legislative Process', 'short' => 'House Rules', 'room' => 'H-313 The Capitol', 'topic' => 'Special Rules, H.Res.5 Package & Floor Procedure', 'statute' => 'House Rules X–XXIX', 'court' => 'D.C. Circuit'],
        'HSSM' => ['agency' => 'Small Business Administration (SBA)', 'short' => 'SBA', 'room' => '2360 Rayburn HOB', 'topic' => '7(a) Lending, SBIR/STTR & Regulatory Flexibility', 'statute' => 'Small Business Act (15 U.S.C. § 631)', 'court' => 'D.C. Circuit'],
        'HSSO' => ['agency' => 'House Committee on Ethics', 'short' => 'Ethics', 'room' => '1015 Longworth HOB', 'topic' => 'House Gift Rule, Financial Disclosure & AI Guidance', 'statute' => 'House Rule XXV & Ethics in Government Act', 'court' => 'D.C. Circuit'],
        'HSVR' => ['agency' => 'Department of Veterans Affairs (VA)', 'short' => 'VA', 'room' => '360 Cannon HOB', 'topic' => 'VA Electronic Health Record, Benefits & Care', 'statute' => '38 U.S.C. / PACT Act', 'court' => 'Federal Circuit'],
        'HSWM' => ['agency' => 'Department of the Treasury (IRS & USTR)', 'short' => 'Treasury / IRS', 'room' => '1100 Longworth HOB', 'topic' => 'Tax Policy, Trade, Medicare & Social Security', 'statute' => 'Internal Revenue Code (Title 26)', 'court' => 'Tax Court / D.C. Circuit'],
        'HSZS' => ['agency' => 'Commerce BIS / USTR / DoD', 'short' => 'BIS / USTR', 'room' => 'HVC-210 The Capitol', 'topic' => 'Strategic Tech Competition, Compute & Supply Chains', 'statute' => 'H.Res. 11 & Export Control Reform Act', 'court' => 'D.C. Circuit'],
        'HSQJ' => ['agency' => 'U.S. Capitol Police & Archival Records', 'short' => 'Capitol Security', 'room' => 'HVC-215 The Capitol', 'topic' => 'Capitol Security Records & Archival Continuity', 'statute' => 'House Select Subcommittee Resolution', 'court' => 'D.C. Circuit'],
    ];

    public function __construct(
        protected Observer $observer,
        protected Analyst $analyst,
    ) {}

    public function populate(string $branch): array
    {
        $house = DB::connection('house');
        $committees = $house->table('committees')
            ->where('branch', $branch)
            ->whereNull('parent_id')
            ->whereNull('abolished_at')
            ->orderBy('id')
            ->get();

        $subcommitteesByParent = $house->table('committees')
            ->where('branch', $branch)
            ->whereNotNull('parent_id')
            ->whereNull('abolished_at')
            ->orderBy('id')
            ->get()
            ->groupBy('parent_id');

        $simHouse = ['system' => 'simulated-committee-feed', 'simulated' => true, 'note' => 'Simulated 120th Congress committee workbench data. Not a record of real events.'];
        $simD = ['system' => 'simulated-party-d-workspace', 'simulated' => true, 'note' => 'Simulated Democratic (Majority) committee workspace. Stored strictly in party_d.'];
        $simR = ['system' => 'simulated-party-r-workspace', 'simulated' => true, 'note' => 'Simulated Republican (Minority) committee workspace. Stored strictly in party_r.'];

        $baseTime = CarbonImmutable::parse('2027-01-12 14:00:00', 'America/New_York')->utc();
        $counts = ['house' => 0, 'party_d' => 0, 'party_r' => 0, 'analyses' => 0];
        $idx = 0;

        foreach ($committees as $committee) {
            $cid = $committee->id;
            $idx++;
            $profile = $this->profileFor($cid, $committee->name, $idx);
            $subs = $subcommitteesByParent->get($cid, collect())->values();
            $primarySub = $subs->get(0);
            $secondSub = $subs->get(1) ?? $primarySub;

            // 1. Sample 120th Bills referred to full committee + subcommittee referral + AI advice
            $bill1Id = "120-hr-".(100 + ($idx * 3));
            $bill2Id = "120-hr-".(101 + ($idx * 3));

            $this->observer->observe('bill.introduced', 'bill', $bill1Id, [
                'number' => $profile['bill_prefix'],
                'title' => $profile['bill_title'],
                'sponsor_person_id' => null,
            ], $simHouse, $baseTime->addMinutes($idx), ['performed_by' => 'Office of the Clerk', 'citation' => 'House Rule XII (simulated)'], $branch, 120, 1);
            $counts['house']++;

            $this->observer->observe('referral.made', 'bill', $bill1Id, [
                'bill_id' => $bill1Id,
                'bill_version' => 1,
                'committees' => [['committee_id' => $cid, 'referral_type' => 'primary']],
                'departs_from_recommendation' => false,
            ], $simHouse, $baseTime->addMinutes($idx + 10), ['performed_by' => 'Office of the Speaker', 'citation' => 'House Rule XII, clause 2 (simulated)'], $branch, 120, 1);
            $counts['house']++;

            if ($primarySub) {
                $this->observer->observe('subcommittee.referral_made', 'bill', $bill1Id, [
                    'committee_id' => $cid,
                    'subcommittee_id' => $primarySub->id,
                    'bill_id' => $bill1Id,
                    'bill_version' => 1,
                    'note' => "Referred by Chair to {$primarySub->name} for hearing and markup consideration.",
                ], $simHouse, $baseTime->addDays(1)->addMinutes($idx), ['performed_by' => "committee:{$cid}", 'citation' => 'Committee Rules under House Rule XI, cl. 1(a) (simulated)'], $branch, 120, 1);
                $counts['house']++;

                // Source-grounded AI machine inference on subcommittee routing (advice only)
                $this->analyst->record(
                    actionType: 'subcommittee.referral_analysis',
                    objectType: 'bill',
                    objectId: $bill1Id,
                    objectVersion: 1,
                    output: [
                        'committee_id' => $cid,
                        'suggested_subcommittee_id' => $primarySub->id,
                        'suggested_subcommittee_name' => $primarySub->name,
                        'rationale' => "Matches {$committee->name} jurisdiction under {$profile['statute']} and aligns with {$primarySub->name} oversight portfolio.",
                        'confidence' => 0.89,
                    ],
                    run: [
                        'method' => 'model',
                        'provider' => 'anthropic',
                        'model' => 'claude-sonnet-4',
                        'prompt_version' => 'committee-routing-v1',
                        'inputs' => ['bill_id' => $bill1Id, 'bill_version' => 1, 'committee_id' => $cid],
                        'sources' => ['H.Res.5-120 (simulated)', '119th Committee Precedents'],
                        'uncertainty' => 'medium-low (cross-subcommittee provisions may warrant joint hearing)',
                    ],
                    at: $baseTime->addMinutes($idx + 15),
                    branch: $branch,
                    congress: 120,
                );
                $counts['analyses']++;
            }

            // Second bill: referred to full committee, pending subcommittee assignment
            $this->observer->observe('bill.introduced', 'bill', $bill2Id, [
                'number' => $profile['bill2_prefix'],
                'title' => $profile['bill2_title'],
                'sponsor_person_id' => null,
            ], $simHouse, $baseTime->addDays(2)->addMinutes($idx), ['performed_by' => 'Office of the Clerk', 'citation' => 'House Rule XII (simulated)'], $branch, 120, 1);
            $counts['house']++;

            $this->observer->observe('referral.made', 'bill', $bill2Id, [
                'bill_id' => $bill2Id,
                'bill_version' => 1,
                'committees' => [['committee_id' => $cid, 'referral_type' => 'primary']],
                'departs_from_recommendation' => false,
            ], $simHouse, $baseTime->addDays(2)->addMinutes($idx + 10), ['performed_by' => 'Office of the Speaker', 'citation' => 'House Rule XII, clause 2 (simulated)'], $branch, 120, 1);
            $counts['house']++;

            // 2. Published Committee Meetings (House store)
            $orgMeetingId = strtolower($cid).'-org-120';
            $this->observer->observe('committee.meeting_published', 'committee_meeting', $orgMeetingId, [
                'meeting_id' => $orgMeetingId,
                'committee_id' => $cid,
                'subcommittee_id' => null,
                'kind' => 'organizational_meeting',
                'title' => "120th Congress Organizational Meeting: Adoption of {$committee->name} Rules & Oversight Plan",
                'scheduled_at' => '2027-01-21T10:00:00-05:00',
                'location' => $profile['room'],
                'status' => 'noticed',
                'notice_published_at' => '2027-01-13T16:00:00-05:00',
                'rule_citation' => 'House Rule XI, clause 2(a) & 2(g)(3)',
                'witnesses' => [],
                'documents' => [
                    ['title' => 'Draft Committee Rules for the 120th Congress', 'type' => 'committee_rules'],
                    ['title' => 'Proposed Subcommittee Structure & Ratios', 'type' => 'resolution'],
                    ['title' => '120th Congress Authorization & Oversight Plan Draft', 'type' => 'oversight_plan'],
                ],
                'summary' => 'Formal organizational meeting to adopt committee rules, establish subcommittees, and approve the biennial oversight plan.',
            ], $simHouse, $baseTime->addDays(1), ['performed_by' => "committee:{$cid}", 'citation' => 'House Rule XI, clause 2(g)(3) (simulated)'], $branch, 120);
            $counts['house']++;

            $hearingId = strtolower($cid).'-hrg-120-01';
            $this->observer->observe('committee.meeting_published', 'committee_meeting', $hearingId, [
                'meeting_id' => $hearingId,
                'committee_id' => $cid,
                'subcommittee_id' => $primarySub?->id,
                'kind' => 'hearing',
                'title' => $profile['hearing_title'],
                'scheduled_at' => '2027-02-04T10:00:00-05:00',
                'location' => $profile['room'],
                'status' => 'noticed',
                'notice_published_at' => '2027-01-26T14:30:00-05:00',
                'rule_citation' => 'House Rule XI, clause 2(g)(3) (7-day notice satisfied)',
                'witnesses' => [
                    ['name' => 'Dr. Elena Vance (fictional)', 'role' => "Senior Director, {$profile['agency_short']}", 'invited_by' => 'majority'],
                    ['name' => 'Marcus Lin (fictional)', 'role' => 'Managing Director, Government Accountability Office', 'invited_by' => 'majority'],
                    ['name' => 'Hon. Patricia Alvarez (fictional)', 'role' => 'Former Deputy Administrator & Policy Fellow', 'invited_by' => 'minority'],
                ],
                'documents' => [
                    ['title' => 'Hearing Memorandum & Background Brief', 'type' => 'memo'],
                    ['title' => 'Witness Truth-in-Testimony Disclosures', 'type' => 'disclosure'],
                ],
                'summary' => "Full oversight hearing examining agency execution, statutory deadlines, and emerging AI impacts under {$profile['statute']}.",
            ], $simHouse, $baseTime->addDays(4), ['performed_by' => "committee:{$cid}", 'citation' => 'House Rule XI, clause 2(g)(3) (simulated)'], $branch, 120);
            $counts['house']++;

            // 3. Published Witness Directory (House store)
            $witnesses = [
                [
                    'id' => strtolower($cid).'-wit-1',
                    'name' => 'Dr. Elena Vance (fictional)',
                    'title' => 'Acting Deputy Director for Policy & Compliance',
                    'organization' => $profile['agency'],
                    'category' => 'agency',
                    'bio' => "Career senior executive overseeing regulatory implementation and statutory reporting at {$profile['agency_short']}.",
                    'topics' => [$profile['topics'][0], 'Statutory Compliance'],
                    'appearances' => [['congress' => 120, 'hearing' => $profile['hearing_title'], 'date' => '2027-02-04']],
                ],
                [
                    'id' => strtolower($cid).'-wit-2',
                    'name' => 'Marcus Lin (fictional)',
                    'title' => 'Director, Oversight & Program Evaluation Team',
                    'organization' => 'U.S. Government Accountability Office (GAO)',
                    'category' => 'agency',
                    'bio' => "Lead GAO audit director tracking open priority recommendations and agency IT execution under {$committee->name} jurisdiction.",
                    'topics' => [$profile['topics'][1] ?? $profile['topics'][0], 'GAO Audits'],
                    'appearances' => [['congress' => 119, 'hearing' => 'Annual Agency Accountability Review', 'date' => '2026-05-14']],
                ],
                [
                    'id' => strtolower($cid).'-wit-3',
                    'name' => 'Prof. Samuel Okafor (fictional)',
                    'title' => 'Professor of Administrative Law & Institutional Governance',
                    'organization' => 'Center for Public Law & Technology',
                    'category' => 'academic',
                    'bio' => "Nonpartisan legal scholar specializing in {$profile['statute']} and congressional oversight authorities.",
                    'topics' => [$profile['topics'][0], 'Administrative Law'],
                    'appearances' => [['congress' => 119, 'hearing' => 'Statutory Authority After Loper Bright', 'date' => '2025-11-18']],
                ],
            ];
            foreach ($witnesses as $w) {
                $this->observer->observe('witness.recorded', 'witness', $w['id'], $w + [
                    'committee_id' => $cid,
                    'subcommittee_id' => $primarySub?->id,
                ], $simHouse, $baseTime->addDays(2), ['performed_by' => "committee:{$cid}", 'citation' => 'Published committee witness archive (simulated)'], $branch, 120);
                $counts['house']++;
            }

            // 4. Observed Oversight Feeds (Regs.gov, CourtListener, Reports Due, GAO)
            $oversightItems = [
                [
                    'id' => strtolower($cid).'-reg-1',
                    'kind' => 'regulation',
                    'source_system' => 'regulations.gov',
                    'external_id' => $profile['reg_docket'],
                    'title' => $profile['reg_title'],
                    'agency_or_court' => $profile['agency'],
                    'status' => 'comment_open',
                    'item_date' => '2026-12-18',
                    'due_date' => '2027-02-18',
                    'url' => 'https://www.regulations.gov',
                    'summary' => "Notice of Proposed Rulemaking open for public comment; implicates {$committee->name} statutory authority under {$profile['statute']}.",
                    'jurisdiction_citation' => 'House Rule X, clause 1',
                    'metadata' => ['rin' => '2027-'.str_pad((string) $idx, 4, '0', STR_PAD_LEFT), 'significant' => true, 'cra_window' => true],
                ],
                [
                    'id' => strtolower($cid).'-reg-2',
                    'kind' => 'regulation',
                    'source_system' => 'regulations.gov',
                    'external_id' => strtoupper($cid).'-FINAL-2026',
                    'title' => "{$profile['secondary_short']} Final Rule on Automated Reporting and Compliance Audits",
                    'agency_or_court' => $profile['secondary_agency'],
                    'status' => 'final_rule',
                    'item_date' => '2026-11-24',
                    'due_date' => '2027-03-15',
                    'url' => 'https://www.regulations.gov',
                    'summary' => 'Final rule within the 60-legislative-day Congressional Review Act (CRA) lookback window for the 120th Congress.',
                    'jurisdiction_citation' => '5 U.S.C. § 801 (CRA lookback)',
                    'metadata' => ['significant' => true, 'cra_window' => true],
                ],
                [
                    'id' => strtolower($cid).'-case-1',
                    'kind' => 'court_case',
                    'source_system' => 'courtlistener',
                    'external_id' => $profile['case_docket'],
                    'title' => $profile['case_title'],
                    'agency_or_court' => $profile['court'],
                    'status' => 'briefing',
                    'item_date' => '2026-12-22',
                    'due_date' => '2027-02-28',
                    'url' => 'https://www.courtlistener.com',
                    'summary' => "Appellate challenge testing agency statutory interpretation under {$profile['statute']}; oral argument anticipated Q1 2027.",
                    'jurisdiction_citation' => $profile['statute'],
                    'metadata' => ['posture' => 'Merits briefing', 'precedential' => true],
                ],
                [
                    'id' => strtolower($cid).'-rpt-1',
                    'kind' => 'report_due',
                    'source_system' => 'statutory-reports',
                    'external_id' => $profile['report_statute'],
                    'title' => $profile['report_title'],
                    'agency_or_court' => $profile['agency'],
                    'status' => 'due_soon',
                    'item_date' => '2026-01-15',
                    'due_date' => '2027-01-31',
                    'url' => null,
                    'summary' => "Mandated annual report to {$committee->name} required by {$profile['report_statute']}.",
                    'jurisdiction_citation' => $profile['report_statute'],
                    'metadata' => ['frequency' => 'Annual', 'last_received' => '2026-02-09'],
                ],
                [
                    'id' => strtolower($cid).'-rpt-2',
                    'kind' => 'report_due',
                    'source_system' => 'statutory-reports',
                    'external_id' => 'Pub. L. 118-31, § 904',
                    'title' => "{$profile['secondary_short']} Biennial AI & Cybersecurity Risk Compliance Report",
                    'agency_or_court' => $profile['secondary_agency'],
                    'status' => 'overdue',
                    'item_date' => '2025-12-01',
                    'due_date' => '2026-12-15',
                    'url' => null,
                    'summary' => 'Report passed its statutory delivery deadline; flagged for follow-up oversight letter.',
                    'jurisdiction_citation' => 'Pub. L. 118-31, § 904',
                    'metadata' => ['frequency' => 'Biennial', 'days_overdue' => 28],
                ],
                [
                    'id' => strtolower($cid).'-gao-1',
                    'kind' => 'gao_report',
                    'source_system' => 'gao.gov',
                    'external_id' => $profile['gao_id'],
                    'title' => $profile['gao_title'],
                    'agency_or_court' => 'Government Accountability Office (GAO)',
                    'status' => 'open_recommendations',
                    'item_date' => '2026-12-10',
                    'due_date' => null,
                    'url' => 'https://www.gao.gov',
                    'summary' => "Identifies 4 open priority recommendations for {$profile['agency_short']} requiring legislative or oversight follow-up in the 120th Congress.",
                    'jurisdiction_citation' => 'House Rule X, clause 2',
                    'metadata' => ['open_recommendations' => 4, 'priority_recommendations' => 2],
                ],
            ];
            foreach ($oversightItems as $item) {
                $this->observer->observe('oversight.item_observed', 'oversight_item', $item['id'], $item + [
                    'committee_id' => $cid,
                    'subcommittee_id' => $primarySub?->id,
                ], $simHouse, $baseTime->addDays(3), ['performed_by' => $item['source_system'], 'citation' => $item['external_id']], $branch, 120);
                $counts['house']++;
            }

            // 5. Official Bipartisan / Full-Committee Oversight Letter (House store)
            $houseLetterId = strtolower($cid).'-hltr-1';
            $this->observer->observe('oversight.letter_recorded', 'oversight_letter', $houseLetterId, [
                'letter_id' => $houseLetterId,
                'committee_id' => $cid,
                'subcommittee_id' => $primarySub?->id,
                'subject' => "Bipartisan Request for Overdue Statutory Report & Implementation Briefing ({$profile['agency_short']})",
                'recipient' => "Head of {$profile['agency_short']}",
                'recipient_agency' => $profile['agency'],
                'signatories' => ['Chair (120th Majority)', 'Ranking Member (120th Minority)'],
                'bipartisan' => true,
                'sent_on' => '2027-01-14',
                'due_on' => '2027-01-28',
                'response_status' => 'awaiting_response',
                'responded_on' => null,
                'summary' => "Joint Chair and Ranking Member letter requesting delivery of overdue statutory compliance data and an agency staff briefing ahead of February hearings.",
            ], $simHouse, $baseTime->addDays(2), ['performed_by' => "committee:{$cid}", 'citation' => 'House Rule X, clause 2 (simulated)'], $branch, 120);
            $counts['house']++;

            // 6. Shared Institutional Knowledge Base (House store)
            $kbEntries = [
                [
                    'id' => strtolower($cid).'-kb-rules',
                    'category' => 'rules',
                    'title' => "{$committee->name} Rules & House Rule XI Compliance Guide",
                    'citation' => 'House Rule XI, clauses 1–2',
                    'summary' => 'Core procedural deadlines for organizational meetings, 7-day hearing notice, 24-hour amendment/markup text availability, and minority witness day rights.',
                    'body' => "Under House Rule XI, clause 2(a), the committee adopts written rules at its open organizational meeting. Key institutional guardrails enforced by the backbone:\n\n• Hearing Notice (Rule XI, cl. 2(g)(3)): Public announcement at least 1 week in advance (unless Chair with Ranking Member concurrence or majority vote waives).\n• Minority Witness Day (Rule XI, cl. 2(j)(1)): Upon demand by a majority of minority members before the completion of a hearing, the minority is entitled to call witnesses on at least one day of the hearing.\n• Supplemental/Minority Views (Rule XI, cl. 2(l)): Members have at least 2 additional calendar days after approval to file supplemental, minority, additional, or dissenting views.",
                    'tags' => ['Rule XI', 'Hearings', 'Minority Rights', 'Organizing'],
                    'effective_date' => '2027-01-03',
                ],
                [
                    'id' => strtolower($cid).'-kb-cra',
                    'category' => 'authority',
                    'title' => '120th Congress CRA Lookback & Statutory Oversight Checklist',
                    'citation' => '5 U.S.C. § 801–808; House Rule X, cl. 2',
                    'summary' => 'Tracks late-119th final rules within the Congressional Review Act lookback window and biennial Oversight Plan requirements due March 1.',
                    'body' => "Every standing committee must adopt its Authorization and Oversight Plan by March 1 of the first session of a Congress (House Rule X, cl. 2(d)) and submit it to Oversight and Government Reform and House Administration.\n\nThis committee's primary agency footprint ({$profile['agency']} and {$profile['secondary_agency']}) includes rules finalized in late 2026 that fall within the 120th Congress CRA lookback period.",
                    'tags' => ['Rule X', 'Oversight Plan', 'CRA', $profile['agency_short']],
                    'effective_date' => '2027-01-03',
                ],
            ];
            foreach ($kbEntries as $kb) {
                $this->observer->observe('knowledge.entry_recorded', 'knowledge_entry', $kb['id'], $kb + [
                    'committee_id' => $cid,
                ], $simHouse, $baseTime->addDays(1), ['performed_by' => "committee:{$cid}", 'citation' => $kb['citation']], $branch, 120);
                $counts['house']++;
            }

            // =========================================================================
            // 7. DEMOCRATIC (MAJORITY) ISOLATED PARTY STORE — Store::PartyD ONLY
            // =========================================================================
            $dContacts = [
                [
                    'id' => strtolower($cid).'-d-staff-1',
                    'subcommittee_id' => null,
                    'name' => 'Jordan Alvarez (fictional)',
                    'role_title' => 'Majority Staff Director',
                    'email' => strtolower($cid).'.majority.director@demo.house.example',
                    'phone' => '(202) 555-0101',
                    'room' => $profile['majority_room'],
                    'portfolio' => 'Full Committee Operations, Rules Package & Chair Priorities',
                ],
                [
                    'id' => strtolower($cid).'-d-staff-2',
                    'subcommittee_id' => null,
                    'name' => 'Priya Nair (fictional)',
                    'role_title' => 'Majority Oversight & Investigations Counsel',
                    'email' => strtolower($cid).'.majority.oversight@demo.house.example',
                    'phone' => '(202) 555-0102',
                    'room' => $profile['majority_room'],
                    'portfolio' => "Agency Oversight ({$profile['agency_short']}), GAO Follow-Up & Subpoena/Letter Tracking",
                ],
                [
                    'id' => strtolower($cid).'-d-staff-3',
                    'subcommittee_id' => $primarySub?->id,
                    'name' => 'Devon Brooks (fictional)',
                    'role_title' => $primarySub ? "Subcommittee Clerk — {$primarySub->name}" : 'Chief Legislative Clerk',
                    'email' => strtolower($cid).'.majority.clerk@demo.house.example',
                    'phone' => '(202) 555-0103',
                    'room' => $profile['majority_room'],
                    'portfolio' => 'Subcommittee Referrals, Hearing Notices & Markup Logistics',
                ],
            ];
            foreach ($dContacts as $c) {
                $this->observer->observe('committee.contact_recorded', 'committee_contact', $c['id'], $c + ['committee_id' => $cid], $simD, $baseTime, ['performed_by' => 'party:D', 'citation' => 'Majority committee staffing roster (simulated)'], $branch, 120, null, Visibility::Party, Store::PartyD);
                $counts['party_d']++;
            }

            $this->observer->observe('party.meeting_drafted', 'party_meeting', strtolower($cid).'-d-mtg-1', [
                'committee_id' => $cid,
                'subcommittee_id' => $secondSub?->id,
                'kind' => 'hearing',
                'title' => $profile['draft_d_hearing'],
                'target_date' => '2027-02-18',
                'status' => 'draft_notice',
                'notes' => 'Pre-notice Majority draft (stored in party_d only). Pending Chair sign-off before publishing 7-day notice to House store under Rule XI, cl. 2(g)(3).',
            ], $simD, $baseTime->addDays(2), ['performed_by' => 'party:D', 'citation' => 'Majority hearing calendar draft'], $branch, 120, null, Visibility::Party, Store::PartyD);
            $counts['party_d']++;

            $this->observer->observe('party.witness_recorded', 'party_witness', strtolower($cid).'-d-wit-1', [
                'committee_id' => $cid,
                'subcommittee_id' => $primarySub?->id,
                'name' => 'Dr. Maya Chen (fictional)',
                'title' => 'Executive Director, Public Interest Standards Institute',
                'organization' => 'Public Interest Standards Institute',
                'category' => 'civil_society',
                'status' => 'vetted',
                'topics' => [$profile['topics'][0], 'Consumer & Public Safeguards'],
                'notes' => 'Strong empirical testimony on agency enforcement capacity; vetted for February oversight panel.',
            ], $simD, $baseTime->addDays(2), ['performed_by' => 'party:D', 'citation' => 'Majority witness bench'], $branch, 120, null, Visibility::Party, Store::PartyD);
            $counts['party_d']++;

            $this->observer->observe('party.oversight_letter_recorded', 'party_oversight_letter', strtolower($cid).'-d-ltr-1', [
                'letter_id' => strtolower($cid).'-d-ltr-1',
                'committee_id' => $cid,
                'subcommittee_id' => $primarySub?->id,
                'subject' => "Majority Chair Inquiry: {$profile['agency_short']} Staffing, AI Contracting & Rulemaking Timeline",
                'recipient' => "Office of Congressional Affairs, {$profile['agency_short']}",
                'recipient_agency' => $profile['agency'],
                'signatories' => ['Chair (Majority)', 'Subcommittee Chair (Majority)'],
                'sent_on' => '2027-01-16',
                'due_on' => '2027-02-02',
                'response_status' => 'partial_response',
                'responded_on' => '2027-01-24',
                'summary' => 'Agency produced initial briefing memo; follow-up requested on contracting schedules and unredacted compliance metrics.',
            ], $simD, $baseTime->addDays(3), ['performed_by' => 'party:D', 'citation' => 'Majority oversight tracker'], $branch, 120, null, Visibility::Party, Store::PartyD);
            $counts['party_d']++;

            $this->observer->observe('party.knowledge_recorded', 'party_knowledge_entry', strtolower($cid).'-d-kb-1', [
                'committee_id' => $cid,
                'category' => 'transition',
                'title' => "Majority Organizing Playbook: Taking the Gavel on {$committee->name}",
                'summary' => 'Democratic majority transition checklist covering Chair delegations, subcommittee realignment, staff onboarding, and first-60-days legislative sequence.',
                'body' => "Confidential to Democratic committee workspace (party_d store).\n\n1. Confirm 120th ratio agreement and new Democratic freshman seats.\n2. Finalize Committee Rules draft before the organizational meeting (Rule XI, cl. 2(a)).\n3. Issue Chair delegations to the Committee Clerk for routine subcommittee referrals and 7-day hearing notice filings.\n4. Lock Q1 oversight hearing calendar and March 1 Authorization & Oversight Plan milestones.",
                'tags' => ['Majority Transition', 'Chair Authority', 'Organizing'],
            ], $simD, $baseTime->addDays(1), ['performed_by' => 'party:D', 'citation' => 'Democratic committee workspace'], $branch, 120, null, Visibility::Party, Store::PartyD);
            $counts['party_d']++;

            // =========================================================================
            // 8. REPUBLICAN (MINORITY) ISOLATED PARTY STORE — Store::PartyR ONLY
            // =========================================================================
            $rContacts = [
                [
                    'id' => strtolower($cid).'-r-staff-1',
                    'subcommittee_id' => null,
                    'name' => 'Caleb Thornton (fictional)',
                    'role_title' => 'Minority Staff Director',
                    'email' => strtolower($cid).'.minority.director@demo.house.example',
                    'phone' => '(202) 555-0201',
                    'room' => $profile['minority_room'],
                    'portfolio' => 'Ranking Member Strategy, Minority Rules Amendments & Staffing',
                ],
                [
                    'id' => strtolower($cid).'-r-staff-2',
                    'subcommittee_id' => null,
                    'name' => 'Hannah Mercer (fictional)',
                    'role_title' => 'Minority Chief Oversight Counsel',
                    'email' => strtolower($cid).'.minority.oversight@demo.house.example',
                    'phone' => '(202) 555-0202',
                    'room' => $profile['minority_room'],
                    'portfolio' => "Regulatory Cost Oversight ({$profile['agency_short']}), Minority Letters & Rule XI Rights",
                ],
                [
                    'id' => strtolower($cid).'-r-staff-3',
                    'subcommittee_id' => $primarySub?->id,
                    'name' => 'Trevor Grant (fictional)',
                    'role_title' => $primarySub ? "Minority Lead — {$primarySub->name}" : 'Minority Legislative Director',
                    'email' => strtolower($cid).'.minority.lead@demo.house.example',
                    'phone' => '(202) 555-0203',
                    'room' => $profile['minority_room'],
                    'portfolio' => 'Minority Witness Invitations, Amendments & Minority Views',
                ],
            ];
            foreach ($rContacts as $c) {
                $this->observer->observe('committee.contact_recorded', 'committee_contact', $c['id'], $c + ['committee_id' => $cid], $simR, $baseTime, ['performed_by' => 'party:R', 'citation' => 'Minority committee staffing roster (simulated)'], $branch, 120, null, Visibility::Party, Store::PartyR);
                $counts['party_r']++;
            }

            $this->observer->observe('party.meeting_drafted', 'party_meeting', strtolower($cid).'-r-mtg-1', [
                'committee_id' => $cid,
                'subcommittee_id' => $primarySub?->id,
                'kind' => 'hearing',
                'title' => $profile['draft_r_hearing'],
                'target_date' => '2027-02-24',
                'status' => 'minority_request',
                'notes' => 'Prepared for Rule XI, cl. 2(j)(1) Minority Witness Day demand or Ranking Member hearing request (isolated in party_r store).',
            ], $simR, $baseTime->addDays(2), ['performed_by' => 'party:R', 'citation' => 'Minority hearing strategy'], $branch, 120, null, Visibility::Party, Store::PartyR);
            $counts['party_r']++;

            $this->observer->observe('party.witness_recorded', 'party_witness', strtolower($cid).'-r-wit-1', [
                'committee_id' => $cid,
                'subcommittee_id' => $primarySub?->id,
                'name' => 'Hon. Patricia Alvarez (fictional)',
                'title' => 'Senior Fellow & Former Deputy Administrator',
                'organization' => 'American Regulatory Reform Foundation',
                'category' => 'former_official',
                'status' => 'minority_requested',
                'topics' => [$profile['topics'][0], 'Regulatory Impact & Statutory Limits'],
                'notes' => 'Selected as Minority witness under Rule XI, cl. 2(j)(1) for the February 4 full-committee hearing.',
            ], $simR, $baseTime->addDays(2), ['performed_by' => 'party:R', 'citation' => 'Minority witness bench'], $branch, 120, null, Visibility::Party, Store::PartyR);
            $counts['party_r']++;

            $this->observer->observe('party.oversight_letter_recorded', 'party_oversight_letter', strtolower($cid).'-r-ltr-1', [
                'letter_id' => strtolower($cid).'-r-ltr-1',
                'committee_id' => $cid,
                'subcommittee_id' => $primarySub?->id,
                'subject' => "Ranking Member Request: Economic Cost Analysis & Statutory Basis for {$profile['reg_docket']}",
                'recipient' => "General Counsel, {$profile['agency_short']}",
                'recipient_agency' => $profile['agency'],
                'signatories' => ['Ranking Member (Minority)', 'Subcommittee Ranking Member (Minority)'],
                'sent_on' => '2027-01-15',
                'due_on' => '2027-01-29',
                'response_status' => 'awaiting_response',
                'responded_on' => null,
                'summary' => 'Minority oversight letter requesting cost-benefit modeling, statutory authority justification under Loper Bright, and public comment summary.',
            ], $simR, $baseTime->addDays(3), ['performed_by' => 'party:R', 'citation' => 'Minority oversight tracker'], $branch, 120, null, Visibility::Party, Store::PartyR);
            $counts['party_r']++;

            $this->observer->observe('party.knowledge_recorded', 'party_knowledge_entry', strtolower($cid).'-r-kb-1', [
                'committee_id' => $cid,
                'category' => 'transition',
                'title' => "Minority Organizing Playbook: Ranking Member Rights on {$committee->name}",
                'summary' => 'Republican minority transition guide covering archive retention from the 119th Congress, Rule XI minority protections, and oversight coordination.',
                'body' => "Confidential to Republican committee workspace (party_r store).\n\n1. Preserve 119th Congress Republican committee records safely inside party_r (unaffected by change in House control).\n2. Review Majority draft Committee Rules for subpoena consultation, 7-day notice waivers, and minority staff budget share (House Rule X, cl. 9(a)(2)).\n3. Coordinate Rule XI, cl. 2(j)(1) minority witness requests and Rule XI, cl. 2(l) minority views calendar.\n4. Track agency regulatory actions and GAO open recommendations independently.",
                'tags' => ['Minority Transition', 'Rule XI Protections', '119th Continuity'],
            ], $simR, $baseTime->addDays(1), ['performed_by' => 'party:R', 'citation' => 'Republican committee workspace'], $branch, 120, null, Visibility::Party, Store::PartyR);
            $counts['party_r']++;
        }

        return $counts;
    }

    protected function profileFor(string $cid, string $name, int $idx): array
    {
        if (isset(self::PROFILES[$cid])) {
            return self::PROFILES[$cid];
        }

        $extra = self::EXTRA_PROFILES[$cid] ?? [
            'agency' => 'Relevant Executive Agency',
            'short' => 'Agency',
            'room' => '2100 Rayburn HOB',
            'topic' => 'Core Statutory Jurisdiction',
            'statute' => 'House Rule X',
            'court' => 'D.C. Circuit',
        ];

        $num = 200 + ($idx * 4);

        return [
            'room' => $extra['room'],
            'majority_room' => $extra['room'].' (Majority Suite)',
            'minority_room' => $extra['room'].' (Minority Suite)',
            'agency' => $extra['agency'],
            'agency_short' => $extra['short'],
            'secondary_agency' => 'Office of Inspector General — '.$extra['short'],
            'secondary_short' => $extra['short'].' OIG',
            'court' => "U.S. Court of Appeals for the {$extra['court']}",
            'statute' => $extra['statute'],
            'reg_docket' => "{$cid}-2026-0".str_pad((string) $idx, 3, '0', STR_PAD_LEFT),
            'reg_title' => "{$extra['short']} Proposed Rule on Modernized Compliance & Digital Reporting",
            'case_docket' => "No. 26-".(1100 + $idx)." ({$extra['court']})",
            'case_title' => "Coalition for {$extra['short']} Oversight v. {$extra['short']} (Statutory Scope Review)",
            'gao_id' => 'GAO-27-107'.str_pad((string) (200 + $idx), 3, '0', STR_PAD_LEFT),
            'gao_title' => "{$extra['short']} Program Execution & AI Readiness: Open Priority Recommendations",
            'report_title' => "Annual {$extra['short']} Performance, Staffing, and Statutory Compliance Report",
            'report_statute' => $extra['statute'],
            'bill_prefix' => "H.R. {$num}",
            'bill_title' => "{$extra['short']} Modernization, Accountability, and Data Transparency Act",
            'bill2_prefix' => 'H.R. '.($num + 1),
            'bill2_title' => "120th Congress {$extra['short']} Reauthorization and Oversight Act",
            'hearing_title' => "Oversight of {$extra['agency']}: 120th Congress Priorities and Statutory Compliance",
            'draft_d_hearing' => "Examining Service Delivery, Modernization, and Public Accountability at {$extra['short']}",
            'draft_r_hearing' => "Minority Request: Regulatory Burden and Fiscal Oversight at {$extra['short']}",
            'topics' => [$extra['topic'], "{$extra['short']} Oversight", 'Statutory Compliance'],
        ];
    }
}
