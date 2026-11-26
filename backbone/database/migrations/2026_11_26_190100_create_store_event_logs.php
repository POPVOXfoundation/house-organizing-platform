<?php

use App\Ledger\EventLogSchema;
use Illuminate\Database\Migrations\Migration;

/**
 * Gives every record store its own append-only event log.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['house', 'party_d', 'party_r'] as $store) {
            EventLogSchema::create($store);
        }
    }

    public function down(): void
    {
        // Dropping the schemas in the earlier migration removes these tables.
    }
};
