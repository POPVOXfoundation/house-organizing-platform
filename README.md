# House Organizing Platform (demonstration)

A POPVOX Foundation demonstration of Institutional AI for the organizing period of the 120th Congress. It shows how shared, source-grounded records could help the House organize under a new majority while every decision stays with the person who holds the authority for it.

This is a demonstration, not a system of record. Anything that has not happened in the real world is recorded on a separate, labeled scenario branch.

The full design is in the project specification (a shared Claude doc: *120th Congress Organizing Platform — Demo Specification*).

## Layout

| Folder | What it is |
| --- | --- |
| `backbone/` | Laravel application with no user interface. Owns the record stores, the event log, the access policy and the versioned API. This is the part that could be handed to the House. |
| `web/` | Laravel and Livewire front end. Reads and writes only through the backbone API. |
| `data/seed/` | Seed data, such as the announced 2026–2027 House calendar. |

## Principles the backbone enforces

- **Only authorized acts change the record.** Machine analysis, professional recommendations and drafts are kept as their own record types and can never change institutional state.
- **Every act is attributable.** Each act records the person, the capacity they acted in, the rule that gives the act its authority, the exact version of what it acted on, and any delegation used.
- **Authority is checked as of the act's effective date.** For example, nothing can be referred before the House convenes and adopts its rules.
- **Acts performed elsewhere arrive only as observations.** A House vote is recorded from the Clerk's record, never pressed as a button.
- **Party records stay out of the House record.** Each party has its own store (PostgreSQL schema). Stores are named by party, not by majority or minority, because party records stay with the party when control changes.
- **The event log is append-only and tamper-evident.** The database refuses edits, and each event carries the hash of the one before it. The demonstration signs events with a POPVOX reference key; production keys must belong to the House.
- **Simulation is a branch.** The simulated 120th Congress forks from the real record and can be removed as a unit.

## Running the backbone locally

Requires PHP 8.4, Composer and PostgreSQL 16.

```bash
cd backbone
composer install
cp .env.example .env && php artisan key:generate
createdb organizing_backbone && createdb organizing_backbone_test
php artisan migrate
php artisan test
```

## Loading the record

The real House record goes on the main line; the simulated 120th Congress goes on a scenario branch.

```bash
# 1. Download sources into data/sources/raw/ (see data/sources/manifest.json for addresses),
#    then build the seed files:
cd data && python3 -I scripts/parse_wiki_results.py sources/raw/wiki-2026-house.json sources/raw/parsed-2026.json
python3 -I scripts/build_seed.py

# 2. Record the real House record and 2026 results as observations (safe to rerun):
cd ../backbone && php artisan ingest:house

# 3. Start the simulated scenario, advance Opening Day and the Committee Workbench, and ingest live public oversight feeds:
php artisan scenario start
php artisan scenario advance opening-day
php artisan scenario advance committee-workbench
php artisan ingest:oversight --branch=120-organizing
php artisan scenario reset
```

`php artisan ingest:oversight` pulls live, non-simulated public records (zero API keys required) from the **Federal Register / Regulations.gov API**, **CourtListener** federal opinions, **GAO.gov**, **CRS** (`EveryCRSReport.com` → `Congress.gov`), and **CBO.gov** into `house` via `App\Ingest\Observer`. It is idempotent and safe to run on a daily schedule.

Sources: the POPVOX members API (CongressLink), the open congress-legislators dataset, GPO's House Manual for the 119th Congress (Rule X), Wikipedia's compilation of 2026 House results (citing AP), Federal Register / Regulations.gov, CourtListener, GAO, CRS, and CBO. Members-elect without Bioguide IDs get provisional identifiers (`provisional:<state>-<name>`).

The full test suite includes slow tests that load the real record. For a quick run: `php artisan test --exclude-group=slow`.

## Running the public Committee Workbench (`web/`)

The `web/` application is a zero-login, zero-data-retention public explorer (stateless cookie sessions / file cache) that talks strictly to the backbone HTTP API and supports toggling Democratic (Majority / Chair) vs. Republican (Minority / Ranking Member) views for any committee.

```bash
cd web
composer install
cp .env.example .env && php artisan key:generate
npm install && npm run build
# Point BACKBONE_URL in .env to your backbone API (default: http://127.0.0.1:8001)
php artisan serve --port=8000
```

## Deploying on Laravel Forge (2 sites from this monorepo)

1. **Backbone API site** (root directory `/backbone/public`, PostgreSQL 16 database `organizing_backbone`):
   - Configure `DB_CONNECTION=pgsql`, `DB_DATABASE=organizing_backbone`, `APP_URL`, and `APP_KEY`.
   - Initial one-time setup (SSH or Forge Command):
     ```bash
     cd backbone && php artisan migrate --force && php artisan ingest:house
     php artisan scenario start
     php artisan scenario advance opening-day
     php artisan scenario advance committee-workbench
     php artisan ingest:oversight --branch=120-organizing
     ```
   - Subsequent deploy script (idempotent):
     ```bash
     cd backbone && composer install --no-dev --optimize-autoloader
     php artisan migrate --force
     php artisan ingest:oversight --branch=120-organizing
     ```
   - Optional daily Forge scheduler cron: `cd /home/forge/<site>/backbone && php artisan ingest:oversight --branch=120-organizing`.
2. **Public Web UI site** (root directory `/web/public`, no database required):
   - Set `SESSION_DRIVER=cookie`, `CACHE_STORE=file`, `BACKBONE_URL=https://<your-backbone-domain>`, `BACKBONE_BRANCH=120-organizing`.
   - Deploy commands:
     ```bash
     cd web && composer install --no-dev --optimize-autoloader
     npm ci && npm run build
     php artisan config:cache && php artisan route:cache && php artisan view:cache
     ```

## API

Version 1 is served under `/api/v1`. Its resources are institutional records and acts, not interface views. `GET /api/v1/act-types` lists every act the backbone accepts, with its authority, required signatures and whether it can be delegated. Public scenario committee views are served at `GET /api/v1/committees/overview` and `GET /api/v1/committees/{id}/workbench?branch=120-organizing&view=D|R` (party views on `main` require authenticated party membership).

## License

Apache License 2.0. Open code does not imply open data: access to records is governed separately from the software license.
