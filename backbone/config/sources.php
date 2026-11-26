<?php

return [
    /*
    | Where the ingest commands read seed files built by data/scripts/build_seed.py.
    */
    'seed_path' => env('SEED_PATH', base_path('../data/seed')),
    'manifest_path' => env('SOURCE_MANIFEST_PATH', base_path('../data/sources/manifest.json')),
];
