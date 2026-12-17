<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
        });

        Schema::create('installations', function (Blueprint $table) {
            $table->smallInteger('id')->primary();
            $table->string('timezone')->nullable();
            $table->string('external_url')->nullable();
            $table->timestampTz('installed_at')->nullable();
        });
        DB::table('installations')->insert(['id' => 1]);

        Schema::create('workers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_local')->default(false);
            $table->string('key_hash', 64)->unique();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX one_local_worker ON workers (is_local) WHERE is_local');
    }

    public function down(): void
    {
        Schema::dropIfExists('workers');
        Schema::dropIfExists('installations');
        Schema::table('users', fn(Blueprint $table) => $table->dropColumn('is_admin'));
    }
};
