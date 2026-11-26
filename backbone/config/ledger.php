<?php

return [
    /*
    | Signing key for the event log's tamper evidence. This is a POPVOX
    | reference key for the demonstration only. Under the Legislative Supply
    | Chain specification, keys that sign official acts must belong to the
    | House, not to an outside developer.
    */
    'signing_key' => env('LEDGER_SIGNING_KEY', hash('sha256', (string) env('APP_KEY').'|ledger-reference')),
    'key_id' => env('LEDGER_KEY_ID', 'popvox-reference-demo-1'),
    'schema_version' => 1,
];
