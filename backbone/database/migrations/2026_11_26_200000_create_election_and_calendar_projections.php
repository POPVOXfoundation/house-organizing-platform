<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Read tables for election results and the House calendar, computed from
 * observations like everything else in the House store.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('house');

        $schema->create('election_results', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->unsignedSmallInteger('congress');
            $table->string('state', 2);
            $table->string('district');
            $table->string('status');
            $table->string('winner_person_id')->nullable();
            $table->string('winner_name')->nullable();
            $table->string('winner_party', 1)->nullable();
            $table->string('winner_kind')->nullable();
            $table->string('incumbent_name')->nullable();
            $table->string('incumbent_party', 1)->nullable();
            $table->text('result_text')->nullable();
            $table->jsonb('candidates');
            $table->timestampTz('effective_at', 6);
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
        });

        $schema->create('calendar_events', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('title');
            $table->string('category');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status')->nullable();
            $table->text('description')->nullable();
            $table->string('url')->nullable();
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
        });
    }

    public function down(): void
    {
        // Dropping the schemas in the earlier migration removes these tables.
    }
};
