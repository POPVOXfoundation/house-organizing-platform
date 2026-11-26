<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Read tables for the House store. Every row is computed from the event log
 * and carries the branch it was computed for, so the main line and each
 * scenario branch have their own current state. These tables can be dropped
 * and rebuilt from events at any time.
 */
return new class extends Migration
{
    protected $connection = 'house';

    public function up(): void
    {
        $schema = Schema::connection('house');

        $schema->create('congress_state', function (Blueprint $table) {
            $table->string('branch');
            $table->unsignedSmallInteger('congress');
            $table->timestampTz('convened_at', 6)->nullable();
            $table->timestampTz('rules_adopted_at', 6)->nullable();
            $table->string('rules_version')->nullable();
            $table->primary(['branch', 'congress']);
        });

        $schema->create('people', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('kind');
            $table->string('name');
            $table->string('party', 1)->nullable();
            $table->string('state', 2)->nullable();
            $table->string('district')->nullable();
            $table->boolean('fictional')->default(false);
            $table->jsonb('attributes');
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
        });

        $schema->create('offices', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('kind');
            $table->string('name');
            $table->string('parent_id')->nullable();
            $table->jsonb('attributes');
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
        });

        $schema->create('role_terms', function (Blueprint $table) {
            $table->string('branch');
            $table->uuid('id');
            $table->string('person_id');
            $table->string('office_id');
            $table->string('capacity');
            $table->unsignedSmallInteger('congress')->nullable();
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('ends_at', 6)->nullable();
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
            $table->index(['branch', 'person_id', 'capacity']);
        });

        $schema->create('delegations', function (Blueprint $table) {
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

        $schema->create('committees', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('parent_id')->nullable();
            $table->string('name');
            $table->string('kind');
            $table->timestampTz('established_at', 6)->nullable();
            $table->timestampTz('abolished_at', 6)->nullable();
            $table->jsonb('attributes');
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
        });

        $schema->create('jurisdiction_entries', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('committee_id');
            $table->string('citation');
            $table->text('text');
            $table->string('rules_version');
            $table->timestampTz('effective_at', 6);
            $table->timestampTz('superseded_at', 6)->nullable();
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id', 'rules_version']);
        });

        $schema->create('committee_seats', function (Blueprint $table) {
            $table->string('branch');
            $table->string('committee_id');
            $table->string('person_id');
            $table->unsignedSmallInteger('congress');
            $table->string('party', 1);
            $table->unsignedSmallInteger('rank')->nullable();
            $table->string('position')->nullable();
            $table->timestampTz('effective_at', 6);
            $table->timestampTz('ended_at', 6)->nullable();
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'committee_id', 'person_id', 'congress']);
        });

        $schema->create('bills', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->unsignedSmallInteger('congress');
            $table->string('number');
            $table->string('title');
            $table->string('sponsor_person_id')->nullable();
            $table->unsignedInteger('version');
            $table->timestampTz('introduced_at', 6);
            $table->string('status');
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
        });

        $schema->create('referrals', function (Blueprint $table) {
            $table->string('branch');
            $table->uuid('event_id');
            $table->string('bill_id');
            $table->unsignedInteger('bill_version');
            $table->jsonb('committees');
            $table->uuid('recommendation_event_id')->nullable();
            $table->boolean('departs_from_recommendation');
            $table->text('departure_reason')->nullable();
            $table->timestampTz('effective_at', 6);
            $table->primary(['branch', 'event_id']);
            $table->index(['branch', 'bill_id']);
        });
    }

    public function down(): void
    {
        // Dropping the schemas in the earlier migration removes these tables.
    }
};
