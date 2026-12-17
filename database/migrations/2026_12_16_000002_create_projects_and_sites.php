<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['editor', 'viewer']);
            $table->primary(['project_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('project_worker', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'worker_id']);
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('url');
            $table->boolean('paused')->default(false);
            $table->timestamps();
        });

        Schema::create('site_worker', function (Blueprint $table) {
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained()->cascadeOnDelete();
            $table->primary(['site_id', 'worker_id']);
        });

        Schema::create('monitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['http', 'tls']);
            $table->boolean('enabled');
            $table->integer('interval_seconds');
            $table->integer('timeout_seconds');
            $table->bigInteger('revision')->default(1);
            $table->unique(['site_id', 'type']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['monitors', 'site_worker', 'sites', 'project_worker', 'project_user', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
