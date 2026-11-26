<?php

namespace App\Ledger;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the identical event-log tables in each record store.
 *
 * Every store (the House store and each party store) has its own branches,
 * its own append-only events table with its own hash chain, and its own
 * pending acts awaiting signatures. Nothing here is shared across stores.
 */
class EventLogSchema
{
    public static function create(string $connection): void
    {
        $schema = Schema::connection($connection);

        $schema->create('branches', function (Blueprint $table) {
            $table->string('name')->primary();
            $table->string('parent')->nullable();
            $table->unsignedBigInteger('fork_sequence')->nullable();
            $table->char('fork_hash', 64)->nullable();
            $table->string('purpose');
            $table->timestampTz('created_at');
        });

        $schema->create('events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('branch');
            $table->unsignedBigInteger('sequence');
            $table->string('event_class');
            $table->string('action_type');
            $table->string('authority_domain');
            $table->unsignedSmallInteger('congress')->nullable();

            // Who acted, in what capacity, and on what authority.
            $table->string('actor_person_id')->nullable();
            $table->string('actor_capacity')->nullable();
            $table->string('actor_office_id')->nullable();
            $table->jsonb('authority_basis');
            $table->jsonb('signatures');

            // What the event concerns.
            $table->string('object_type');
            $table->string('object_id');
            $table->unsignedInteger('object_version')->nullable();
            $table->jsonb('payload');

            // Where an observation came from.
            $table->jsonb('source')->nullable();

            // Links to causes, corrections and the advice an act relied on.
            $table->jsonb('causes');
            $table->uuid('corrects_event_id')->nullable();
            $table->jsonb('advisory_refs');

            $table->string('visibility');
            $table->boolean('changes_state');
            $table->timestampTz('effective_at', 6);
            $table->timestampTz('recorded_at', 6);
            $table->unsignedSmallInteger('schema_version');

            // Tamper evidence.
            $table->char('prev_hash', 64);
            $table->char('hash', 64);
            $table->string('signature');
            $table->string('key_id');

            $table->unique(['branch', 'sequence']);
            $table->index(['branch', 'object_type', 'object_id']);
            $table->index(['branch', 'action_type']);
        });

        $schema->create('pending_acts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('branch');
            $table->string('act_type');
            $table->string('object_id');
            // Stored as exact text so its hash can be checked byte for byte.
            $table->longText('payload');
            $table->char('payload_hash', 64);
            $table->timestampTz('effective_at', 6);
            $table->jsonb('required_capacities');
            $table->jsonb('signatures');
            $table->string('status');
            $table->uuid('event_id')->nullable();
            $table->timestampTz('created_at');
        });

        static::protectEvents($connection);

        DB::connection($connection)->table('branches')->insert([
            'name' => 'main',
            'parent' => null,
            'fork_sequence' => null,
            'fork_hash' => null,
            'purpose' => 'The record of what actually happened.',
            'created_at' => now(),
        ]);
    }

    /**
     * Database-level append-only rule: no event can be updated, no main-line
     * event can be deleted, and the table cannot be truncated. Scenario
     * branches can be removed as a unit, because they are not the record.
     */
    protected static function protectEvents(string $connection): void
    {
        $db = DB::connection($connection);
        $schema = $db->getConfig('search_path');

        $db->unprepared(<<<SQL
            CREATE FUNCTION {$schema}.forbid_event_mutation() RETURNS trigger AS \$\$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'Events are append-only: % cannot be updated', OLD.id;
                END IF;
                IF TG_OP = 'DELETE' AND OLD.branch = 'main' THEN
                    RAISE EXCEPTION 'Main-line events cannot be deleted: %', OLD.id;
                END IF;
                IF TG_OP = 'TRUNCATE' THEN
                    RAISE EXCEPTION 'The event log cannot be truncated';
                END IF;
                RETURN OLD;
            END;
            \$\$ LANGUAGE plpgsql;

            CREATE TRIGGER events_append_only
                BEFORE UPDATE OR DELETE ON {$schema}.events
                FOR EACH ROW EXECUTE FUNCTION {$schema}.forbid_event_mutation();

            CREATE TRIGGER events_no_truncate
                BEFORE TRUNCATE ON {$schema}.events
                FOR EACH STATEMENT EXECUTE FUNCTION {$schema}.forbid_event_mutation();
        SQL);
    }
}
