<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Read tables for committee workbench tools across the House store
 * (institutional records, published hearings, observed oversight feeds,
 * shared knowledge base) and each party store (party-isolated contacts,
 * draft hearings, witness benches, party oversight letters, and memos).
 */
return new class extends Migration
{
    public function up(): void
    {
        $house = Schema::connection('house');

        $house->create('committee_subcommittee_referrals', function (Blueprint $table) {
            $table->string('branch');
            $table->uuid('event_id');
            $table->string('committee_id');
            $table->string('subcommittee_id');
            $table->string('bill_id');
            $table->unsignedInteger('bill_version');
            $table->text('note')->nullable();
            $table->timestampTz('effective_at', 6);
            $table->primary(['branch', 'event_id']);
            $table->index(['branch', 'committee_id']);
            $table->index(['branch', 'bill_id']);
        });

        $house->create('committee_scheduled_meetings', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('committee_id');
            $table->string('subcommittee_id')->nullable();
            $table->string('kind');
            $table->string('title');
            $table->timestampTz('scheduled_at', 6);
            $table->string('location');
            $table->string('status');
            $table->timestampTz('notice_published_at', 6)->nullable();
            $table->string('rule_citation')->nullable();
            $table->jsonb('witnesses');
            $table->jsonb('documents');
            $table->text('summary')->nullable();
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
            $table->index(['branch', 'committee_id']);
        });

        $house->create('committee_witnesses', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('committee_id');
            $table->string('subcommittee_id')->nullable();
            $table->string('name');
            $table->string('title');
            $table->string('organization');
            $table->string('category');
            $table->text('bio')->nullable();
            $table->jsonb('topics');
            $table->jsonb('appearances');
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
            $table->index(['branch', 'committee_id']);
        });

        $house->create('committee_oversight_items', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('committee_id');
            $table->string('subcommittee_id')->nullable();
            $table->string('kind');
            $table->string('source_system');
            $table->string('external_id');
            $table->string('title');
            $table->string('agency_or_court');
            $table->string('status');
            $table->date('item_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('url')->nullable();
            $table->text('summary')->nullable();
            $table->string('jurisdiction_citation')->nullable();
            $table->jsonb('metadata');
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
            $table->index(['branch', 'committee_id', 'kind']);
        });

        $house->create('committee_oversight_letters', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('committee_id');
            $table->string('subcommittee_id')->nullable();
            $table->string('subject');
            $table->string('recipient');
            $table->string('recipient_agency');
            $table->jsonb('signatories');
            $table->boolean('bipartisan')->default(false);
            $table->date('sent_on');
            $table->date('due_on')->nullable();
            $table->string('response_status');
            $table->date('responded_on')->nullable();
            $table->text('summary')->nullable();
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
            $table->index(['branch', 'committee_id']);
        });

        $house->create('committee_knowledge_entries', function (Blueprint $table) {
            $table->string('branch');
            $table->string('id');
            $table->string('committee_id');
            $table->string('category');
            $table->string('title');
            $table->string('citation')->nullable();
            $table->text('summary');
            $table->text('body');
            $table->jsonb('tags');
            $table->date('effective_date')->nullable();
            $table->uuid('basis_event_id');
            $table->primary(['branch', 'id']);
            $table->index(['branch', 'committee_id']);
        });

        foreach (['party_d', 'party_r'] as $store) {
            $party = Schema::connection($store);

            $party->create('committee_contacts', function (Blueprint $table) {
                $table->string('branch');
                $table->string('id');
                $table->string('committee_id');
                $table->string('subcommittee_id')->nullable();
                $table->string('name');
                $table->string('role_title');
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->string('room')->nullable();
                $table->string('portfolio')->nullable();
                $table->uuid('basis_event_id');
                $table->primary(['branch', 'id']);
                $table->index(['branch', 'committee_id']);
            });

            $party->create('party_meetings', function (Blueprint $table) {
                $table->string('branch');
                $table->string('id');
                $table->string('committee_id');
                $table->string('subcommittee_id')->nullable();
                $table->string('kind');
                $table->string('title');
                $table->date('target_date')->nullable();
                $table->string('status');
                $table->text('notes')->nullable();
                $table->uuid('basis_event_id');
                $table->primary(['branch', 'id']);
                $table->index(['branch', 'committee_id']);
            });

            $party->create('party_witnesses', function (Blueprint $table) {
                $table->string('branch');
                $table->string('id');
                $table->string('committee_id');
                $table->string('subcommittee_id')->nullable();
                $table->string('name');
                $table->string('title');
                $table->string('organization');
                $table->string('category');
                $table->string('status');
                $table->jsonb('topics');
                $table->text('notes')->nullable();
                $table->uuid('basis_event_id');
                $table->primary(['branch', 'id']);
                $table->index(['branch', 'committee_id']);
            });

            $party->create('party_oversight_letters', function (Blueprint $table) {
                $table->string('branch');
                $table->string('id');
                $table->string('committee_id');
                $table->string('subcommittee_id')->nullable();
                $table->string('subject');
                $table->string('recipient');
                $table->string('recipient_agency');
                $table->jsonb('signatories');
                $table->date('sent_on')->nullable();
                $table->date('due_on')->nullable();
                $table->string('response_status');
                $table->date('responded_on')->nullable();
                $table->text('summary')->nullable();
                $table->uuid('basis_event_id');
                $table->primary(['branch', 'id']);
                $table->index(['branch', 'committee_id']);
            });

            $party->create('party_knowledge_entries', function (Blueprint $table) {
                $table->string('branch');
                $table->string('id');
                $table->string('committee_id');
                $table->string('category');
                $table->string('title');
                $table->text('summary');
                $table->text('body');
                $table->jsonb('tags');
                $table->uuid('basis_event_id');
                $table->primary(['branch', 'id']);
                $table->index(['branch', 'committee_id']);
            });
        }
    }

    public function down(): void
    {
        $house = Schema::connection('house');
        foreach (['committee_subcommittee_referrals', 'committee_scheduled_meetings', 'committee_witnesses', 'committee_oversight_items', 'committee_oversight_letters', 'committee_knowledge_entries'] as $table) {
            $house->dropIfExists($table);
        }

        foreach (['party_d', 'party_r'] as $store) {
            $party = Schema::connection($store);
            foreach (['committee_contacts', 'party_meetings', 'party_witnesses', 'party_oversight_letters', 'party_knowledge_entries'] as $table) {
                $party->dropIfExists($table);
            }
        }
    }
};
