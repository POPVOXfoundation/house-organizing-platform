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

# 3. Start the simulated scenario, and play Opening Day when the demo needs it:
php artisan scenario start
php artisan scenario advance opening-day
php artisan scenario reset
```

Sources: the POPVOX members API (CongressLink), the open congress-legislators dataset, GPO's House Manual for the 119th Congress (Rule X), and Wikipedia's compilation of 2026 House results, which cites AP. Members-elect without Bioguide IDs get provisional identifiers (`provisional:<state>-<name>`).

The full test suite includes slow tests that load the real record. For a quick run: `php artisan test --exclude-group=slow`.

## API

Version 1 is served under `/api/v1`. Its resources are institutional records and acts, not interface views. `GET /api/v1/act-types` lists every act the backbone accepts, with its authority, required signatures and whether it can be delegated.

## License

Apache License 2.0. Open code does not imply open data: access to records is governed separately from the software license.
