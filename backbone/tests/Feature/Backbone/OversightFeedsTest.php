<?php

use App\Ingest\CommitteeScenario;
use App\Ingest\OversightFeeds;
use App\Ledger\Ledger;
use App\Ledger\Store;
use Illuminate\Support\Facades\Http;
use Tests\Support\World;

beforeEach(fn () => World::build());

test('live oversight feeds ingest Federal Register, CourtListener, and GAO records idempotently as real observations', function () {
    Http::fake([
        'www.federalregister.gov/api/v1/documents.json*' => Http::response([
            'results' => [
                [
                    'title' => 'Administrative Detention of Tobacco Products',
                    'type' => 'Proposed Rule',
                    'abstract' => 'FDA proposes administrative detention standards.',
                    'document_number' => '2026-24659',
                    'docket_ids' => ['Docket No. FDA-2026-N-3565'],
                    'comments_close_on' => '2027-02-02',
                    'publication_date' => '2026-12-04',
                    'html_url' => 'https://www.federalregister.gov/documents/2026/12/04/2026-24659/test',
                    'agencies' => [['name' => 'Food and Drug Administration']],
                    'significant' => true,
                ],
            ],
        ]),
        'www.courtlistener.com/feed/search/*' => Http::response(<<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
  <title>CourtListener Search</title>
  <entry>
    <title>American Broadcasting Companies v. FCC</title>
    <link href="https://www.courtlistener.com/opinion/11072590/abc-v-fcc/" rel="alternate"/>
    <published>2026-11-25T00:00:00-08:00</published>
    <author><name>U.S. Court of Appeals for the D.C. Circuit</name></author>
    <summary type="html">&lt;p&gt;Review of Federal Communications Commission licensing order.&lt;/p&gt;</summary>
  </entry>
</feed>
XML),
        'www.gao.gov/rss/reports.xml' => Http::response(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0">
  <channel>
    <title>GAO Reports</title>
    <item>
      <title>FDA Oversight: Strengthening Medical Device Cybersecurity</title>
      <link>https://www.gao.gov/products/gao-27-109111</link>
      <description>GAO found gaps in FDA post-market medical device oversight.</description>
      <pubDate>Fri, 04 Dec 2026 10:00:00 -0500</pubDate>
    </item>
  </channel>
</rss>
XML),
        'www.everycrsreport.com/reports.csv' => Http::response(<<<'CSV'
number,url,sha1,latestPubDate,title,latestPDF,latestHTML
IF12426,reports/IF12426.json,abc123,2026-12-04,"Broadband Deployment and FCC Spectrum Policy: Considerations for Congress",files/2026-12-04_IF12426.pdf,files/2026-12-04_IF12426.html
CSV),
        'www.cbo.gov/publications/all/rss.xml' => Http::response(<<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<rss version="2.0">
  <channel>
    <title>CBO Publications</title>
    <item>
      <title>Geothermal Energy as a Source of Electric Power</title>
      <link>https://www.cbo.gov/publication/62616</link>
      <description>Analysis of federal energy policy and electric grid deployment.</description>
      <pubDate>Thu, 03 Dec 2026 12:00:00 -0500</pubDate>
    </item>
  </channel>
</rss>
XML),
    ]);

    // Populate simulated fallback items first, then ingest live feeds.
    app(CommitteeScenario::class)->populate(World::BRANCH);

    $feeds = app(OversightFeeds::class);
    $first = $feeds->ingest(World::BRANCH, ['HSIF']);

    expect($first['regulations']['appended'])->toBe(1)
        ->and($first['courts']['appended'])->toBe(1)
        ->and($first['gao']['appended'])->toBe(1)
        ->and($first['crs']['appended'])->toBe(1)
        ->and($first['cbo']['appended'])->toBe(1);

    // Re-running is idempotent: zero duplicates appended.
    $second = $feeds->ingest(World::BRANCH, ['HSIF']);
    expect($second['regulations']['appended'])->toBe(0)
        ->and($second['regulations']['skipped'])->toBe(1)
        ->and($second['courts']['appended'])->toBe(0)
        ->and($second['gao']['appended'])->toBe(0)
        ->and($second['crs']['appended'])->toBe(0)
        ->and($second['cbo']['appended'])->toBe(0);

    // Real non-simulated observations can also be written directly onto main.
    $onMain = $feeds->ingest(Ledger::MAIN, ['HSIF']);
    expect($onMain['regulations']['appended'])->toBe(1)
        ->and($onMain['crs']['appended'])->toBe(1)
        ->and($onMain['cbo']['appended'])->toBe(1)
        ->and(app(Ledger::class)->verify(Store::House, Ledger::MAIN)['ok'])->toBeTrue();

    // Workbench API prioritizes live records over simulated placeholders for HSIF.
    $workbench = $this->getJson('/api/v1/committees/HSIF/workbench?branch='.World::BRANCH.'&view=D')
        ->assertOk()
        ->json('data.oversight');

    expect($workbench['regulations'])->toHaveCount(1)
        ->and($workbench['regulations'][0]['live'])->toBeTrue()
        ->and($workbench['regulations'][0]['external_id'])->toBe('FDA-2026-N-3565')
        ->and($workbench['regulations'][0]['url'])->toBe('https://www.regulations.gov/docket/FDA-2026-N-3565')
        ->and($workbench['court_cases'][0]['live'])->toBeTrue()
        ->and($workbench['court_cases'][0]['external_id'])->toBe('CL-11072590')
        ->and($workbench['gao_reports'][0]['live'])->toBeTrue()
        ->and($workbench['gao_reports'][0]['external_id'])->toBe('GAO-27-109111')
        ->and($workbench['crs_reports'][0]['live'])->toBeTrue()
        ->and($workbench['crs_reports'][0]['external_id'])->toBe('IF12426')
        ->and($workbench['crs_reports'][0]['url'])->toBe('https://www.congress.gov/crs-product/IF12426')
        ->and($workbench['cbo_reports'][0]['live'])->toBeTrue()
        ->and($workbench['cbo_reports'][0]['external_id'])->toBe('CBO-62616')
        ->and($workbench['cbo_reports'][0]['url'])->toBe('https://www.cbo.gov/publication/62616');
});
