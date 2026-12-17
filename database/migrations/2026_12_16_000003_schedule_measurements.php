<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->timestampTz('next_run_at')->nullable()->index();
        });

        Schema::create('runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('revision');
            $table->timestampTz('scheduled_at');
            $table->foreignId('worker_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('deadline');
            $table->uuid('lease_id')->nullable();
            $table->timestampTz('lease_until')->nullable();
            $table->unique(['monitor_id', 'revision', 'scheduled_at', 'worker_id']);
            $table->index(['worker_id', 'deadline']);
            $table->index(['monitor_id', 'revision', 'worker_id', 'scheduled_at']);
        });

        Schema::create('results', function (Blueprint $table) {
            $table->foreignId('run_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestampTz('received_at');
            $table->integer('duration_ms');
            $table->smallInteger('http_code')->nullable();
            $table->bigInteger('expires_at')->nullable();
            $table->string('error', 32)->nullable();
            $table->string('status', 16);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('results');
        Schema::dropIfExists('runs');
        Schema::table('monitors', fn(Blueprint $table) => $table->dropColumn('next_run_at'));
    }
};
