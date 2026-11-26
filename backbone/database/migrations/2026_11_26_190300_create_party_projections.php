<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Read tables inside each party store. Each party's tables live only in
 * that party's schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['party_d', 'party_r'] as $store) {
            Schema::connection($store)->create('slate_entries', function (Blueprint $table) {
                $table->string('branch');
                $table->string('id');
                $table->unsignedSmallInteger('congress');
                $table->string('committee_id');
                $table->string('person_id');
                $table->string('status');
                $table->text('note')->nullable();
                $table->uuid('basis_event_id');
                $table->primary(['branch', 'id']);
            });

            // A party's delegations of party authority, such as a leader
            // letting staff draft the slate, stay in the party's own store.
            Schema::connection($store)->create('delegations', function (Blueprint $table) {
                $table->string('branch');
                $table->string('id');
                $table->string('grantor_person_id');
                $table->string('grantor_capacity');
                $table->string('grantee_person_id');
                $table->jsonb('act_types');
                $table->jsonb('scope');
                $table->timestampTz('starts_at', 6);
                $table->timestampTz('ends_at', 6)->nullable();
                $table->timestampTz('revoked_at', 6)->nullable();
                $table->uuid('basis_event_id');
                $table->primary(['branch', 'id']);
            });
        }
    }

    public function down(): void
    {
        // Dropping the schemas in the earlier migration removes these tables.
    }
};
