<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->string('key_hash', 64)->nullable()->change();
            $table->string('pairing_hash', 64)->nullable()->unique();
            $table->timestampTz('pairing_expires_at')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->string('version', 32)->nullable();
        });
    }

    public function down(): void
    {
        DB::statement("UPDATE workers SET key_hash = 'revoked-' || id WHERE key_hash IS NULL");
        Schema::table('workers', function (Blueprint $table) {
            $table->string('key_hash', 64)->nullable(false)->change();
            $table->dropColumn(['pairing_hash', 'pairing_expires_at', 'last_seen_at', 'version']);
        });
    }
};
