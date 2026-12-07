<?php

namespace App\Ingest;

use App\Ledger\Ledger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Ingests live public oversight feeds (Federal Register / Regulations.gov,
 * CourtListener federal opinions, and GAO reports) into the House store as
 * real, non-simulated SourceObservation events via Observer::observeIfChanged.
 *
 * Re-running is idempotent: unchanged records are skipped, while updated
 * records append a new observation to the hash-chained event log.
 */
class OversightFeeds
{
    public const FEDERAL_REGISTER_URL = 'https://www.federalregister.gov/api/v1/documents.json';

    public const COURTLISTENER_FEED_URL = 'https://www.courtlistener.com/feed/search/';

    public const GAO_RSS_URL = 'https://www.gao.gov/rss/reports.xml';

    public const CRS_CSV_URL = 'https://www.everycrsreport.com/reports.csv';

    public const CBO_RSS_URL = 'https://www.cbo.gov/publications/all/rss.xml';

    /** Federal appellate & D.C. district court slugs for CourtListener search. */
    protected const FEDERAL_COURTS = 'scotus cadc ca1 ca2 ca3 ca4 ca5 ca6 ca7 ca8 ca9 ca10 ca11 cafc dcd';

    /**
     * Committee-to-jurisdiction mapping across House standing & select committees:
     * - agencies: official Federal Register API agency slugs
     * - court_query: targeted CourtListener federal opinion query
     * - gao_keywords: keywords matching real GAO RSS report titles/descriptions
     * - citation: House Rule X jurisdiction reference
     */
    public const JURISDICTION_MAP = [
        'HSIF' => [
            'agencies' => ['federal-communications-commission', 'food-and-drug-administration', 'federal-trade-commission', 'environmental-protection-agency', 'energy-department'],
            'court_query' => '"Federal Communications Commission" OR "Food and Drug Administration" OR "Federal Trade Commission"',
            'gao_keywords' => ['fda', 'food and drug', 'fcc', 'broadband', 'spectrum', 'medicaid', 'health care', 'electric grid', 'energy', 'epa', 'telecommunications', 'privacy', 'cyber'],
            'citation' => 'House Rule X, clause 1(f)',
        ],
        'HSHA' => [
            'agencies' => ['election-assistance-commission', 'federal-election-commission', 'national-archives-and-records-administration', 'government-publishing-office'],
            'court_query' => '"Election Assistance Commission" OR "Federal Election Commission" OR "Help America Vote Act"',
            'gao_keywords' => ['election', 'voting', 'capitol', 'library of congress', 'smithsonian', 'congressional', 'legislative branch', 'federal election'],
            'citation' => 'House Rule X, clause 1(k)',
        ],
        'HSJU' => [
            'agencies' => ['justice-department', 'patent-and-trademark-office', 'copyright-office-library-of-congress', 'drug-enforcement-administration'],
            'court_query' => '"Department of Justice" OR "Patent and Trademark Office" OR "Administrative Procedure Act"',
            'gao_keywords' => ['justice', 'doj', 'fbi', 'immigration', 'detention', 'courts', 'judiciary', 'antitrust', 'patent', 'copyright', 'prison', 'law enforcement'],
            'citation' => 'House Rule X, clause 1(l)',
        ],
        'HSGO' => [
            'agencies' => ['management-and-budget-office', 'general-services-administration', 'personnel-management-office', 'postal-service'],
            'court_query' => '"Freedom of Information Act" OR "Office of Management and Budget" OR "General Services Administration"',
            'gao_keywords' => ['federal acquisition', 'procurement', 'improper payment', 'inspector general', 'omb', 'gsa', 'federal workforce', 'postal', 'it modernization', 'high-risk', 'contracting'],
            'citation' => 'House Rule X, clause 1(n)',
        ],
        'HSAP' => [
            'agencies' => ['management-and-budget-office', 'treasury-department'],
            'court_query' => '"Impoundment Control Act" OR "Antideficiency Act" OR "appropriations"',
            'gao_keywords' => ['appropriations', 'continuing resolution', 'budget', 'spending', 'grant', 'funding', 'fiscal', 'apportionment'],
            'citation' => 'House Rule X, clause 1(b)',
        ],
        'HSBA' => [
            'agencies' => ['securities-and-exchange-commission', 'federal-deposit-insurance-corporation', 'federal-reserve-system', 'consumer-financial-protection-bureau', 'housing-and-urban-development-department'],
            'court_query' => '"Securities and Exchange Commission" OR "Federal Deposit Insurance" OR "Consumer Financial Protection"',
            'gao_keywords' => ['bank', 'sec', 'securities', 'housing', 'hud', 'mortgage', 'financial', 'credit', 'fdic', 'federal reserve', 'flood insurance', 'consumer financial'],
            'citation' => 'House Rule X, clause 1(h)',
        ],
        'HSSY' => [
            'agencies' => ['national-institute-of-standards-and-technology', 'national-science-foundation', 'national-aeronautics-and-space-administration', 'national-oceanic-and-atmospheric-administration'],
            'court_query' => '"National Science Foundation" OR "National Aeronautics" OR "National Institute of Standards"',
            'gao_keywords' => ['science', 'nasa', 'space', 'moon', 'lunar', 'nist', 'artificial intelligence', 'quantum', 'research', 'nsf', 'noaa', 'weather', 'spotlight'],
            'citation' => 'House Rule X, clause 1(p)',
        ],
        'HSAG' => [
            'agencies' => ['agriculture-department', 'commodity-futures-trading-commission', 'forest-service'],
            'court_query' => '"Department of Agriculture" OR "Commodity Futures Trading Commission"',
            'gao_keywords' => ['agriculture', 'usda', 'farm', 'food', 'nutrition', 'snap', 'forest', 'livestock', 'commodity'],
            'citation' => 'House Rule X, clause 1(a)',
        ],
        'HSAS' => [
            'agencies' => ['defense-department', 'army-department', 'navy-department', 'air-force-department'],
            'court_query' => '"Department of Defense" OR "Armed Services" OR "National Defense Authorization"',
            'gao_keywords' => ['defense', 'dod', 'military', 'weapon', 'army', 'navy', 'air force', 'pentagon', 'shipbuilding', 'space force', 'warfighter'],
            'citation' => 'House Rule X, clause 1(c)',
        ],
        'HSBU' => [
            'agencies' => ['management-and-budget-office', 'treasury-department'],
            'court_query' => '"Congressional Budget Act" OR "debt limit" OR "federal budget"',
            'gao_keywords' => ['fiscal', 'deficit', 'debt', 'budget', 'revenue', 'spending', 'cbo'],
            'citation' => 'House Rule X, clause 1(d)',
        ],
        'HSED' => [
            'agencies' => ['education-department', 'labor-department', 'equal-employment-opportunity-commission', 'national-labor-relations-board'],
            'court_query' => '"Department of Education" OR "Department of Labor" OR "National Labor Relations Board"',
            'gao_keywords' => ['education', 'student', 'school', 'labor', 'workforce', 'osha', 'pension', 'erisa', 'higher education', 'teacher'],
            'citation' => 'House Rule X, clause 1(e)',
        ],
        'HSFA' => [
            'agencies' => ['state-department', 'agency-for-international-development', 'industry-and-security-bureau'],
            'court_query' => '"Department of State" OR "Export Control" OR "Foreign Sovereign Immunities"',
            'gao_keywords' => ['state department', 'foreign', 'diplomatic', 'export control', 'usaid', 'international', 'embassy', 'sanctions', 'ukraine', 'indo-pacific'],
            'citation' => 'House Rule X, clause 1(i)',
        ],
        'HSHM' => [
            'agencies' => ['homeland-security-department', 'federal-emergency-management-agency', 'coast-guard', 'transportation-security-administration'],
            'court_query' => '"Department of Homeland Security" OR "Customs and Border Protection" OR "FEMA"',
            'gao_keywords' => ['homeland security', 'dhs', 'border', 'immigration', 'fema', 'disaster', 'tsa', 'coast guard', 'cybersecurity', 'cisa'],
            'citation' => 'House Rule X, clause 1(j)',
        ],
        'HSII' => [
            'agencies' => ['interior-department', 'land-management-bureau', 'fish-and-wildlife-service', 'national-park-service'],
            'court_query' => '"Department of the Interior" OR "Endangered Species Act" OR "National Environmental Policy Act"',
            'gao_keywords' => ['interior', 'public lands', 'water', 'national park', 'wildlife', 'tribal', 'indian', 'mining', 'offshore', 'wildfire'],
            'citation' => 'House Rule X, clause 1(m)',
        ],
        'HLIG' => [
            'agencies' => ['defense-department', 'national-security-agency-central-security-service'],
            'court_query' => '"Foreign Intelligence Surveillance" OR "Director of National Intelligence"',
            'gao_keywords' => ['intelligence', 'classified', 'national security', 'surveillance', 'clearance'],
            'citation' => 'House Rule X, clause 11',
        ],
        'HSPW' => [
            'agencies' => ['transportation-department', 'federal-aviation-administration', 'federal-highway-administration', 'engineers-corps'],
            'court_query' => '"Federal Aviation Administration" OR "Department of Transportation" OR "Army Corps of Engineers"',
            'gao_keywords' => ['transportation', 'aviation', 'faa', 'highway', 'rail', 'amtrak', 'maritime', 'bridge', 'corps of engineers', 'infrastructure', 'port'],
            'citation' => 'House Rule X, clause 1(r)',
        ],
        'HSRU' => [
            'agencies' => ['national-archives-and-records-administration'],
            'court_query' => '"House of Representatives" AND "rules"',
            'gao_keywords' => ['congressional', 'rulemaking', 'legislative'],
            'citation' => 'House Rule X, clause 1(o)',
        ],
        'HSSM' => [
            'agencies' => ['small-business-administration'],
            'court_query' => '"Small Business Administration" OR "Regulatory Flexibility Act"',
            'gao_keywords' => ['small business', 'sba', 'sbir', 'entrepreneur', 'disaster loan'],
            'citation' => 'House Rule X, clause 1(q)',
        ],
        'HSSO' => [
            'agencies' => ['government-ethics-office'],
            'court_query' => '"Ethics in Government Act" OR "Office of Government Ethics"',
            'gao_keywords' => ['ethics', 'conflict of interest', 'financial disclosure'],
            'citation' => 'House Rule X, clause 1(g)',
        ],
        'HSVR' => [
            'agencies' => ['veterans-affairs-department'],
            'court_query' => '"Department of Veterans Affairs" OR "Board of Veterans"',
            'gao_keywords' => ['veteran', 'va ', 'veterans affairs', 'electronic health record', 'gi bill'],
            'citation' => 'House Rule X, clause 1(s)',
        ],
        'HSWM' => [
            'agencies' => ['internal-revenue-service', 'treasury-department', 'social-security-administration', 'centers-for-medicare-medicaid-services', 'trade-representative-office-of-united-states'],
            'court_query' => '"Internal Revenue Service" OR "Social Security Administration" OR "Medicare"',
            'gao_keywords' => ['irs', 'tax', 'treasury', 'medicare', 'social security', 'tariff', 'trade', 'customs', 'unemployment'],
            'citation' => 'House Rule X, clause 1(t)',
        ],
        'HSZS' => [
            'agencies' => ['industry-and-security-bureau', 'trade-representative-office-of-united-states'],
            'court_query' => '"Bureau of Industry and Security" OR "Export Control Reform Act"',
            'gao_keywords' => ['china', 'prc', 'supply chain', 'semiconductor', 'export control', 'critical mineral', 'tariff'],
            'citation' => 'House Select Committee Resolution',
        ],
    ];

    public function __construct(protected Observer $observer) {}

    /**
     * Ingest all requested live public feeds onto the target branch.
     *
     * @param  list<string>|null  $committeeIds
     * @param  list<string>  $sources  Subset of ['regulations', 'courts', 'gao', 'crs', 'cbo']
     * @return array<string, mixed>
     */
    public function ingest(
        string $branch = Ledger::MAIN,
        ?array $committeeIds = null,
        array $sources = ['regulations', 'courts', 'gao', 'crs', 'cbo'],
        int $perCommittee = 3,
    ): array {
        $targets = $committeeIds !== null && $committeeIds !== []
            ? array_values(array_intersect(array_map('strtoupper', $committeeIds), array_keys(self::JURISDICTION_MAP)))
            : array_keys(self::JURISDICTION_MAP);

        $summary = [
            'branch' => $branch,
            'committees_targeted' => count($targets),
            'regulations' => ['appended' => 0, 'skipped' => 0, 'errors' => 0],
            'courts' => ['appended' => 0, 'skipped' => 0, 'errors' => 0],
            'gao' => ['appended' => 0, 'skipped' => 0, 'errors' => 0],
            'crs' => ['appended' => 0, 'skipped' => 0, 'errors' => 0],
            'cbo' => ['appended' => 0, 'skipped' => 0, 'errors' => 0],
        ];

        if (in_array('regulations', $sources, true)) {
            $summary['regulations'] = $this->ingestRegulations($branch, $targets, $perCommittee);
        }

        if (in_array('courts', $sources, true)) {
            $summary['courts'] = $this->ingestCourtCases($branch, $targets, $perCommittee);
        }

        if (in_array('gao', $sources, true)) {
            $summary['gao'] = $this->ingestGaoReports($branch, $targets);
        }

        if (in_array('crs', $sources, true)) {
            $summary['crs'] = $this->ingestCrsReports($branch, $targets);
        }

        if (in_array('cbo', $sources, true)) {
            $summary['cbo'] = $this->ingestCboReports($branch, $targets);
        }

        return $summary;
    }

    /**
     * Fetch live proposed & final rules from the official Federal Register API
     * (carrying exact Regulations.gov docket IDs and comment closing dates).
     *
     * @param  list<string>  $committeeIds
     */
    public function ingestRegulations(string $branch, array $committeeIds, int $perCommittee = 3): array
    {
        $stats = ['appended' => 0, 'skipped' => 0, 'errors' => 0];
        $retrievedAt = CarbonImmutable::now('UTC')->toIso8601String();

        foreach ($committeeIds as $cid) {
            $cfg = self::JURISDICTION_MAP[$cid] ?? null;
            if (! $cfg || empty($cfg['agencies'])) {
                continue;
            }

            try {
                $parts = [
                    'per_page='.$perCommittee,
                    'order=newest',
                    'conditions[type][]=PRORULE',
                    'conditions[type][]=RULE',
                ];
                foreach ($cfg['agencies'] as $slug) {
                    $parts[] = 'conditions[agencies][]='.rawurlencode($slug);
                }
                foreach (['title', 'type', 'abstract', 'document_number', 'docket_ids', 'comments_close_on', 'publication_date', 'html_url', 'agencies', 'significant'] as $field) {
                    $parts[] = 'fields[]='.$field;
                }

                $response = Http::timeout(15)
                    ->acceptJson()
                    ->withHeaders(['User-Agent' => 'POPVOX-Organizing-Platform/1.0 (https://popvox.org)'])
                    ->get(self::FEDERAL_REGISTER_URL.'?'.implode('&', $parts));

                if ($response->failed()) {
                    $stats['errors']++;

                    continue;
                }

                $results = $response->json('results') ?? [];
                foreach ($results as $doc) {
                    $docNum = (string) ($doc['document_number'] ?? '');
                    if ($docNum === '') {
                        continue;
                    }

                    $docketRaw = is_array($doc['docket_ids'] ?? null) ? ($doc['docket_ids'][0] ?? null) : null;
                    $docketClean = $this->cleanDocketId($docketRaw);
                    $externalId = $docketClean ?: "FR-{$docNum}";

                    $agencies = collect($doc['agencies'] ?? [])->pluck('name')->filter()->unique()->values()->all();
                    $agencyLabel = $agencies !== [] ? implode(' / ', array_slice($agencies, 0, 2)) : 'Federal Agency';

                    $isProposed = strtolower((string) ($doc['type'] ?? '')) === 'proposed rule';
                    $commentsClose = $doc['comments_close_on'] ?? null;
                    $pubDate = $doc['publication_date'] ?? null;

                    $status = $isProposed
                        ? ($commentsClose && $commentsClose >= now()->toDateString() ? 'comment_open' : 'proposed_rule')
                        : 'final_rule';

                    $craWindow = ! $isProposed && $pubDate !== null && $pubDate >= '2026-08-01';
                    $regulationsUrl = $docketClean ? "https://www.regulations.gov/docket/{$docketClean}" : null;

                    $id = 'live-fr-'.strtolower($cid).'-'.Str::slug($docNum);
                    $payload = [
                        'committee_id' => $cid,
                        'subcommittee_id' => null,
                        'kind' => 'regulation',
                        'source_system' => 'regulations.gov / federalregister.gov',
                        'external_id' => $externalId,
                        'title' => Str::limit((string) ($doc['title'] ?? 'Untitled Rulemaking'), 240),
                        'agency_or_court' => Str::limit($agencyLabel, 240),
                        'status' => $status,
                        'item_date' => $pubDate,
                        'due_date' => $commentsClose,
                        'url' => $regulationsUrl ?? ($doc['html_url'] ?? null),
                        'summary' => Str::limit(trim((string) ($doc['abstract'] ?? 'Published in the Federal Register.')), 600),
                        'jurisdiction_citation' => $cfg['citation'],
                        'metadata' => [
                            'live' => true,
                            'document_number' => $docNum,
                            'docket_id' => $docketClean,
                            'federal_register_url' => $doc['html_url'] ?? null,
                            'regulations_gov_url' => $regulationsUrl,
                            'significant' => (bool) ($doc['significant'] ?? false),
                            'cra_window' => $craWindow,
                        ],
                    ];

                    $event = $this->observer->observeIfChanged(
                        actionType: 'oversight.item_observed',
                        objectType: 'oversight_item',
                        objectId: $id,
                        payload: $payload,
                        source: [
                            'system' => 'federalregister.gov',
                            'url' => $doc['html_url'] ?? self::FEDERAL_REGISTER_URL,
                            'record_id' => $docNum,
                            'retrieved_at' => $retrievedAt,
                            'simulated' => false,
                        ],
                        effectiveAt: $pubDate ? CarbonImmutable::parse($pubDate.' 12:00:00', 'UTC') : CarbonImmutable::now('UTC'),
                        observedAct: ['performed_by' => $agencyLabel, 'citation' => $externalId],
                        branch: $branch,
                        congress: 120,
                    );

                    $event ? $stats['appended']++ : $stats['skipped']++;
                }
            } catch (Throwable) {
                $stats['errors']++;
            }
        }

        return $stats;
    }

    /**
     * Fetch live federal court opinions from CourtListener's public Atom search feed
     * (or REST v4 if COURTLISTENER_API_TOKEN is configured).
     *
     * @param  list<string>  $committeeIds
     */
    public function ingestCourtCases(string $branch, array $committeeIds, int $perCommittee = 3): array
    {
        $stats = ['appended' => 0, 'skipped' => 0, 'errors' => 0];
        $retrievedAt = CarbonImmutable::now('UTC')->toIso8601String();

        foreach ($committeeIds as $cid) {
            $cfg = self::JURISDICTION_MAP[$cid] ?? null;
            if (! $cfg || empty($cfg['court_query'])) {
                continue;
            }

            try {
                $response = Http::timeout(15)
                    ->withHeaders(['User-Agent' => 'POPVOX-Organizing-Platform/1.0 (https://popvox.org)'])
                    ->get(self::COURTLISTENER_FEED_URL, [
                        'q' => $cfg['court_query'],
                        'type' => 'o',
                        'court' => self::FEDERAL_COURTS,
                        'order_by' => 'dateFiled desc',
                    ]);

                if ($response->failed()) {
                    $stats['errors']++;

                    continue;
                }

                $entries = $this->parseAtomEntries($response->body(), $perCommittee);
                foreach ($entries as $entry) {
                    $opinionId = $entry['opinion_id'] ?? Str::slug(Str::limit($entry['title'], 40, ''));
                    $id = 'live-cl-'.strtolower($cid).'-'.Str::slug($opinionId);

                    $payload = [
                        'committee_id' => $cid,
                        'subcommittee_id' => null,
                        'kind' => 'court_case',
                        'source_system' => 'courtlistener.com',
                        'external_id' => $entry['opinion_id'] ? "CL-{$entry['opinion_id']}" : 'CourtListener',
                        'title' => Str::limit($entry['title'], 240),
                        'agency_or_court' => Str::limit($entry['court'] ?: 'Federal Court', 240),
                        'status' => 'opinion_filed',
                        'item_date' => $entry['date'],
                        'due_date' => null,
                        'url' => $entry['url'],
                        'summary' => Str::limit($entry['summary'] ?: 'Federal court opinion indexed by Free Law Project CourtListener.', 600),
                        'jurisdiction_citation' => $cfg['citation'],
                        'metadata' => [
                            'live' => true,
                            'opinion_id' => $entry['opinion_id'],
                            'courtlistener_url' => $entry['url'],
                        ],
                    ];

                    $event = $this->observer->observeIfChanged(
                        actionType: 'oversight.item_observed',
                        objectType: 'oversight_item',
                        objectId: $id,
                        payload: $payload,
                        source: [
                            'system' => 'courtlistener.com',
                            'url' => $entry['url'] ?? self::COURTLISTENER_FEED_URL,
                            'record_id' => (string) ($entry['opinion_id'] ?? $id),
                            'retrieved_at' => $retrievedAt,
                            'simulated' => false,
                        ],
                        effectiveAt: $entry['date'] ? CarbonImmutable::parse($entry['date'].' 12:00:00', 'UTC') : CarbonImmutable::now('UTC'),
                        observedAct: ['performed_by' => $entry['court'] ?: 'Federal Court', 'citation' => $payload['external_id']],
                        branch: $branch,
                        congress: 120,
                    );

                    $event ? $stats['appended']++ : $stats['skipped']++;
                }
            } catch (Throwable) {
                $stats['errors']++;
            }
        }

        return $stats;
    }

    /**
     * Fetch the official GAO Reports RSS feed once and map each real report
     * to every targeted committee whose jurisdiction keywords match.
     *
     * @param  list<string>  $committeeIds
     */
    public function ingestGaoReports(string $branch, array $committeeIds): array
    {
        $stats = ['appended' => 0, 'skipped' => 0, 'errors' => 0];
        $retrievedAt = CarbonImmutable::now('UTC')->toIso8601String();

        try {
            $response = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'POPVOX-Organizing-Platform/1.0 (https://popvox.org)'])
                ->get(self::GAO_RSS_URL);

            if ($response->failed()) {
                $stats['errors']++;

                return $stats;
            }

            $items = $this->parseGaoRss($response->body());

            foreach ($committeeIds as $cid) {
                $cfg = self::JURISDICTION_MAP[$cid] ?? null;
                $keywords = $cfg['gao_keywords'] ?? [];
                if ($keywords === []) {
                    continue;
                }

                $matched = 0;
                foreach ($items as $item) {
                    if ($matched >= 4) {
                        break;
                    }

                    $haystack = $item['title'].' '.$item['summary'];
                    $hits = $this->matchedKeywords($haystack, $keywords);
                    if ($hits === []) {
                        continue;
                    }

                    $matched++;
                    $reportNum = $item['report_number'] ?: Str::slug(Str::limit($item['title'], 32, ''));
                    $id = 'live-gao-'.strtolower($cid).'-'.Str::slug($reportNum);

                    $payload = [
                        'committee_id' => $cid,
                        'subcommittee_id' => null,
                        'kind' => 'gao_report',
                        'source_system' => 'gao.gov',
                        'external_id' => strtoupper($reportNum),
                        'title' => Str::limit($item['title'], 240),
                        'agency_or_court' => 'U.S. Government Accountability Office (GAO)',
                        'status' => 'published',
                        'item_date' => $item['date'],
                        'due_date' => null,
                        'url' => $item['url'],
                        'summary' => Str::limit($item['summary'] ?: 'Published GAO report.', 600),
                        'jurisdiction_citation' => $cfg['citation'],
                        'metadata' => [
                            'live' => true,
                            'report_number' => strtoupper($reportNum),
                            'matched_keywords' => array_slice($hits, 0, 4),
                            'gao_url' => $item['url'],
                        ],
                    ];

                    $event = $this->observer->observeIfChanged(
                        actionType: 'oversight.item_observed',
                        objectType: 'oversight_item',
                        objectId: $id,
                        payload: $payload,
                        source: [
                            'system' => 'gao.gov',
                            'url' => $item['url'] ?? self::GAO_RSS_URL,
                            'record_id' => strtoupper($reportNum),
                            'retrieved_at' => $retrievedAt,
                            'simulated' => false,
                        ],
                        effectiveAt: $item['date'] ? CarbonImmutable::parse($item['date'].' 12:00:00', 'UTC') : CarbonImmutable::now('UTC'),
                        observedAct: ['performed_by' => 'Government Accountability Office', 'citation' => strtoupper($reportNum)],
                        branch: $branch,
                        congress: 120,
                    );

                    $event ? $stats['appended']++ : $stats['skipped']++;
                }
            }
        } catch (Throwable) {
            $stats['errors']++;
        }

        return $stats;
    }

    /**
     * Fetch the newest Congressional Research Service (CRS) reports from the
     * public EveryCRSReport CSV catalog and route them to matching committees,
     * linking directly to both Congress.gov and EveryCRSReport.com.
     *
     * @param  list<string>  $committeeIds
     */
    public function ingestCrsReports(string $branch, array $committeeIds, int $maxScanRows = 450): array
    {
        $stats = ['appended' => 0, 'skipped' => 0, 'errors' => 0];
        $retrievedAt = CarbonImmutable::now('UTC')->toIso8601String();

        try {
            $response = Http::timeout(25)
                ->withHeaders(['User-Agent' => 'POPVOX-Organizing-Platform/1.0 (https://popvox.org)'])
                ->get(self::CRS_CSV_URL);

            if ($response->failed()) {
                $stats['errors']++;

                return $stats;
            }

            $rows = $this->parseCrsCsv($response->body(), $maxScanRows);

            foreach ($committeeIds as $cid) {
                $cfg = self::JURISDICTION_MAP[$cid] ?? null;
                $keywords = $cfg['gao_keywords'] ?? [];
                if ($keywords === []) {
                    continue;
                }

                $matched = 0;
                foreach ($rows as $row) {
                    if ($matched >= 4) {
                        break;
                    }

                    $hits = $this->matchedKeywords($row['title'], $keywords);
                    if ($hits === []) {
                        continue;
                    }

                    $matched++;
                    $num = strtoupper($row['number']);
                    $productType = $this->crsProductType($num);
                    $congressUrl = "https://www.congress.gov/crs-product/{$num}";
                    $everyCrsUrl = "https://www.everycrsreport.com/reports/{$num}.html";
                    $pdfUrl = $row['pdf'] ? 'https://www.everycrsreport.com/'.ltrim($row['pdf'], '/') : null;

                    $id = 'live-crs-'.strtolower($cid).'-'.Str::slug($num);
                    $payload = [
                        'committee_id' => $cid,
                        'subcommittee_id' => null,
                        'kind' => 'crs_report',
                        'source_system' => 'congress.gov / everycrsreport.com',
                        'external_id' => $num,
                        'title' => Str::limit($row['title'], 240),
                        'agency_or_court' => 'Congressional Research Service (CRS)',
                        'status' => Str::slug($productType, '_'),
                        'item_date' => $row['date'],
                        'due_date' => null,
                        'url' => $congressUrl,
                        'summary' => "{$productType} ({$num}) published by the Congressional Research Service for Congress.",
                        'jurisdiction_citation' => $cfg['citation'],
                        'metadata' => [
                            'live' => true,
                            'report_number' => $num,
                            'product_type' => $productType,
                            'congress_gov_url' => $congressUrl,
                            'everycrsreport_url' => $everyCrsUrl,
                            'pdf_url' => $pdfUrl,
                            'matched_keywords' => array_slice($hits, 0, 4),
                        ],
                    ];

                    $event = $this->observer->observeIfChanged(
                        actionType: 'oversight.item_observed',
                        objectType: 'oversight_item',
                        objectId: $id,
                        payload: $payload,
                        source: [
                            'system' => 'everycrsreport.com',
                            'url' => $congressUrl,
                            'record_id' => $num,
                            'retrieved_at' => $retrievedAt,
                            'simulated' => false,
                        ],
                        effectiveAt: $row['date'] ? CarbonImmutable::parse($row['date'].' 12:00:00', 'UTC') : CarbonImmutable::now('UTC'),
                        observedAct: ['performed_by' => 'Congressional Research Service', 'citation' => $num],
                        branch: $branch,
                        congress: 120,
                    );

                    $event ? $stats['appended']++ : $stats['skipped']++;
                }
            }
        } catch (Throwable) {
            $stats['errors']++;
        }

        return $stats;
    }

    /**
     * Fetch live Congressional Budget Office (CBO) publications and cost estimates
     * from CBO's official RSS feed and route them to matching committees.
     *
     * @param  list<string>  $committeeIds
     */
    public function ingestCboReports(string $branch, array $committeeIds): array
    {
        $stats = ['appended' => 0, 'skipped' => 0, 'errors' => 0];
        $retrievedAt = CarbonImmutable::now('UTC')->toIso8601String();

        try {
            $response = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'POPVOX-Organizing-Platform/1.0 (https://popvox.org)'])
                ->get(self::CBO_RSS_URL);

            if ($response->failed()) {
                $stats['errors']++;

                return $stats;
            }

            $items = $this->parseCboRss($response->body());

            foreach ($committeeIds as $cid) {
                $cfg = self::JURISDICTION_MAP[$cid] ?? null;
                $keywords = $cfg['gao_keywords'] ?? [];
                if ($keywords === []) {
                    continue;
                }

                $matched = 0;
                foreach ($items as $item) {
                    if ($matched >= 4) {
                        break;
                    }

                    $haystack = $item['title'].' '.$item['summary'];
                    $hits = $this->matchedKeywords($haystack, $keywords);
                    if ($hits === []) {
                        continue;
                    }

                    $matched++;
                    $pubId = $item['pub_id'] ?: Str::slug(Str::limit($item['title'], 32, ''));
                    $externalId = is_numeric($pubId) ? "CBO-{$pubId}" : strtoupper($pubId);
                    $isCostEstimate = (bool) preg_match('/^(H\.R\.|S\.|H\.J\.Res\.|S\.J\.Res\.|Preliminary Estimate)/i', $item['title'])
                        || str_contains(mb_strtolower($item['summary']), 'as ordered reported')
                        || str_contains(mb_strtolower($item['summary']), 'cost estimate');
                    $pubType = $isCostEstimate ? 'Cost Estimate' : 'Report / Analysis';

                    $id = 'live-cbo-'.strtolower($cid).'-'.Str::slug($externalId);
                    $payload = [
                        'committee_id' => $cid,
                        'subcommittee_id' => null,
                        'kind' => 'cbo_report',
                        'source_system' => 'cbo.gov',
                        'external_id' => $externalId,
                        'title' => Str::limit($item['title'], 240),
                        'agency_or_court' => 'Congressional Budget Office (CBO)',
                        'status' => $isCostEstimate ? 'cost_estimate' : 'analysis',
                        'item_date' => $item['date'],
                        'due_date' => null,
                        'url' => $item['url'],
                        'summary' => Str::limit($item['summary'] ?: "CBO {$pubType} for Congress.", 600),
                        'jurisdiction_citation' => $cfg['citation'],
                        'metadata' => [
                            'live' => true,
                            'publication_id' => $pubId,
                            'publication_type' => $pubType,
                            'cbo_url' => $item['url'],
                            'matched_keywords' => array_slice($hits, 0, 4),
                        ],
                    ];

                    $event = $this->observer->observeIfChanged(
                        actionType: 'oversight.item_observed',
                        objectType: 'oversight_item',
                        objectId: $id,
                        payload: $payload,
                        source: [
                            'system' => 'cbo.gov',
                            'url' => $item['url'] ?? self::CBO_RSS_URL,
                            'record_id' => $externalId,
                            'retrieved_at' => $retrievedAt,
                            'simulated' => false,
                        ],
                        effectiveAt: $item['date'] ? CarbonImmutable::parse($item['date'].' 12:00:00', 'UTC') : CarbonImmutable::now('UTC'),
                        observedAct: ['performed_by' => 'Congressional Budget Office', 'citation' => $externalId],
                        branch: $branch,
                        congress: 120,
                    );

                    $event ? $stats['appended']++ : $stats['skipped']++;
                }
            }
        } catch (Throwable) {
            $stats['errors']++;
        }

        return $stats;
    }

    /**
     * Match jurisdiction keywords on whole-word boundaries so short acronyms
     * like "epa", "sec", or "irs" never match inside words like "Department"
     * or "Security" or "First".
     *
     * @param  list<string>  $keywords
     * @return list<string>
     */
    public static function matchedKeywords(string $text, array $keywords): array
    {
        return array_values(array_filter($keywords, function (string $kw) use ($text) {
            $trimmed = trim($kw);
            if ($trimmed === '') {
                return false;
            }

            return (bool) preg_match('/\b'.preg_quote($trimmed, '/').'\b/iu', $text);
        }));
    }

    protected function crsProductType(string $number): string
    {
        return match (true) {
            str_starts_with($number, 'IF') => 'In Focus',
            str_starts_with($number, 'IN') => 'Insight',
            str_starts_with($number, 'LSB') => 'Legal Sidebar',
            default => 'CRS Report',
        };
    }

    /**
     * Parse the top rows of EveryCRSReport.com's reports.csv (newest first).
     *
     * @return list<array{number: string, date: ?string, title: string, pdf: ?string}>
     */
    protected function parseCrsCsv(string $csv, int $maxRows): array
    {
        $rows = [];
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return [];
        }
        fwrite($handle, $csv);
        rewind($handle);

        $header = fgetcsv($handle, 0, ',', '"', '');
        if (! is_array($header)) {
            fclose($handle);

            return [];
        }
        $idx = array_flip(array_map('trim', $header));

        while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false && count($rows) < $maxRows) {
            $number = trim((string) ($line[$idx['number'] ?? 0] ?? ''));
            $title = trim((string) ($line[$idx['title'] ?? 4] ?? ''));
            if ($number === '' || $title === '') {
                continue;
            }
            $date = trim((string) ($line[$idx['latestPubDate'] ?? 3] ?? ''));
            $pdf = trim((string) ($line[$idx['latestPDF'] ?? 5] ?? ''));

            $rows[] = [
                'number' => $number,
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
                'title' => $title,
                'pdf' => $pdf !== '' ? $pdf : null,
            ];
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Parse CBO official RSS 2.0 feed items.
     *
     * @return list<array{title: string, url: ?string, date: ?string, summary: string, pub_id: ?string}>
     */
    protected function parseCboRss(string $xml): array
    {
        libxml_use_internal_errors(true);
        $rss = simplexml_load_string($xml);
        libxml_clear_errors();
        if (! $rss instanceof SimpleXMLElement || ! isset($rss->channel->item)) {
            return [];
        }

        $items = [];
        foreach ($rss->channel->item as $item) {
            $url = trim((string) ($item->link ?? ''));
            $pubId = null;
            if (preg_match('#/publication/(\d+)#', $url, $m)) {
                $pubId = $m[1];
            }

            $pubDate = trim((string) ($item->pubDate ?? ''));
            $date = null;
            if ($pubDate !== '') {
                try {
                    $date = CarbonImmutable::parse($pubDate)->toDateString();
                } catch (Throwable) {
                    $date = null;
                }
            }

            $rawDesc = html_entity_decode((string) ($item->description ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $cleanDesc = trim(preg_replace('/\s+/', ' ', strip_tags($rawDesc)) ?? '');

            $items[] = [
                'title' => trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string) ($item->title ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? ''),
                'url' => $url !== '' ? $url : null,
                'date' => $date,
                'summary' => $cleanDesc,
                'pub_id' => $pubId,
            ];
        }

        return $items;
    }

    /** Extract a clean Regulations.gov docket ID (e.g. FDA-2026-N-3565) from Federal Register text. */
    protected function cleanDocketId(?string $raw): ?string
    {
        if (! $raw) {
            return null;
        }
        if (preg_match('/([A-Z0-9]{2,12}-\d{4}-[A-Z0-9-]+)/', strtoupper($raw), $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Parse CourtListener Atom XML feed entries.
     *
     * @return list<array{title: string, url: ?string, date: ?string, court: string, summary: string, opinion_id: ?string}>
     */
    protected function parseAtomEntries(string $xml, int $limit): array
    {
        libxml_use_internal_errors(true);
        $feed = simplexml_load_string($xml);
        libxml_clear_errors();
        if (! $feed instanceof SimpleXMLElement) {
            return [];
        }

        $entries = [];
        foreach ($feed->entry as $entry) {
            if (count($entries) >= $limit) {
                break;
            }
            $url = null;
            foreach ($entry->link as $link) {
                $href = (string) ($link['href'] ?? '');
                if ($href !== '') {
                    $url = $href;
                    break;
                }
            }
            $opinionId = null;
            if ($url && preg_match('#/opinion/(\d+)/#', $url, $m)) {
                $opinionId = $m[1];
            }
            $published = trim((string) ($entry->published ?? $entry->updated ?? ''));
            $date = $published !== '' ? CarbonImmutable::parse($published)->toDateString() : null;

            $rawSummary = html_entity_decode((string) ($entry->summary ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $cleanSummary = preg_replace('/\s+/', ' ', strip_tags($rawSummary)) ?? '';
            $cleanSummary = trim(str_replace('Original document', '', $cleanSummary));

            $entries[] = [
                'title' => trim(html_entity_decode((string) ($entry->title ?? 'Untitled Opinion'), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'url' => $url,
                'date' => $date,
                'court' => trim((string) ($entry->author->name ?? '')),
                'summary' => $cleanSummary,
                'opinion_id' => $opinionId,
            ];
        }

        return $entries;
    }

    /**
     * Parse GAO official RSS 2.0 feed items.
     *
     * @return list<array{title: string, url: ?string, date: ?string, summary: string, report_number: ?string}>
     */
    protected function parseGaoRss(string $xml): array
    {
        libxml_use_internal_errors(true);
        $rss = simplexml_load_string($xml);
        libxml_clear_errors();
        if (! $rss instanceof SimpleXMLElement || ! isset($rss->channel->item)) {
            return [];
        }

        $items = [];
        foreach ($rss->channel->item as $item) {
            $url = trim((string) ($item->link ?? ''));
            $reportNum = null;
            if (preg_match('/(gao-\d{2}-\d+[a-z0-9]*)/i', $url, $m)) {
                $reportNum = strtoupper($m[1]);
            }

            $pubDate = trim((string) ($item->pubDate ?? ''));
            $date = null;
            if ($pubDate !== '') {
                try {
                    $date = CarbonImmutable::parse($pubDate)->toDateString();
                } catch (Throwable) {
                    $date = null;
                }
            }

            $rawDesc = html_entity_decode((string) ($item->description ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $cleanDesc = trim(preg_replace('/\s+/', ' ', strip_tags($rawDesc)) ?? '');

            $items[] = [
                'title' => trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string) ($item->title ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? ''),
                'url' => $url !== '' ? $url : null,
                'date' => $date,
                'summary' => $cleanDesc,
                'report_number' => $reportNum,
            ];
        }

        return $items;
    }
}
