# Working in this repository

Read `README.md` first. The project specification is a shared Claude doc titled "120th Congress Organizing Platform — Demo Specification".

- `backbone/` and `web/` are separate Laravel applications. The web app must never read the backbone's database or models; it uses the backbone API only.
- Never write to the event log except through `App\Ledger\Ledger::append`. Never add code that updates or deletes events; the database refuses it.
- A user changes the record only by submitting an act type registered in `AppServiceProvider`. A new kind of act is a new `ActType` class that declares its authority, required signatures, store and visibility.
- Observations from sources enter only through `App\Ingest\Observer`. Simulated sources may write only to scenario branches.
- Party records go only to the party stores. Machine analysis goes only through `App\Ingest\Analyst`.
- Run `php artisan test` in `backbone/` before finishing any change.
