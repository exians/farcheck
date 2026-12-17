<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->string('summary', 16)->nullable();
            $table->timestampTz('summary_at')->nullable();
            $table->timestampTz('fresh_until')->nullable();
            $table->jsonb('failures')->default('{}');
            $table->bigInteger('history_revision')->nullable();
        });

        Schema::table('runs', function (Blueprint $table) {
            $table->boolean('pending')->default(false);
            $table->index('scheduled_at');
        });
        DB::statement('CREATE INDEX pending_cycles ON runs (monitor_id, revision, scheduled_at) WHERE pending');
        // Подхватываем текущий цикл без генерации инцидентов за прошлые месяцы.
        DB::statement('UPDATE runs r SET pending = true FROM monitors m
            WHERE r.monitor_id = m.id AND r.revision = m.revision AND r.deadline > CURRENT_TIMESTAMP');

        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('monitor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('site_name');
            $table->string('type', 8);
            $table->timestampTz('started_at');
            $table->timestampTz('confirmed_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('end_reason')->nullable();
            $table->string('scope', 16);
            $table->jsonb('affected');
            $table->index(['project_id', 'id']);
            $table->index(['site_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX one_open_incident ON incidents (monitor_id) WHERE ended_at IS NULL');

        Schema::create('incident_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->index()->constrained()->cascadeOnDelete();
            $table->timestampTz('occurred_at');
            $table->string('reason');
            $table->string('scope', 16);
            $table->jsonb('affected');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_transitions');
        Schema::dropIfExists('incidents');
        Schema::table('runs', function (Blueprint $table) {
            $table->dropIndex(['scheduled_at']);
            $table->dropColumn('pending');
        });
        Schema::table('monitors', fn(Blueprint $table) => $table->dropColumn([
            'summary', 'summary_at', 'fresh_until', 'failures', 'history_revision',
        ]));
    }
};
