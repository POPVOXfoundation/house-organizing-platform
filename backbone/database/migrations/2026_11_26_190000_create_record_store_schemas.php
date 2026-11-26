<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Creates one PostgreSQL schema per record store: the House store and one
 * store per party. Running this migration from scratch resets the stores,
 * which is what `migrate:fresh` should do.
 */
return new class extends Migration
{
    public const STORES = ['house', 'party_d', 'party_r'];

    public function up(): void
    {
        foreach (self::STORES as $store) {
            $schema = DB::connection($store)->getConfig('search_path');
            DB::connection($store)->unprepared("DROP SCHEMA IF EXISTS {$schema} CASCADE; CREATE SCHEMA {$schema};");
        }
    }

    public function down(): void
    {
        foreach (self::STORES as $store) {
            $schema = DB::connection($store)->getConfig('search_path');
            DB::connection($store)->unprepared("DROP SCHEMA IF EXISTS {$schema} CASCADE;");
        }
    }
};
