<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('actor', 150);
            $t->string('action', 60)->index();
            $t->string('subject_type', 60)->nullable();
            $t->string('subject_id', 60)->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('status', 20)->default('berhasil');
            $t->string('previous_hash', 64)->nullable();
            $t->string('row_hash', 64);
            $t->dateTime('created_at')->index();
            $t->index(['subject_type', 'subject_id']);
        });
        Schema::create('system_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key', 80)->unique();
            $t->text('value')->nullable();
            $t->boolean('is_encrypted')->default(false);
            $t->foreignId('updated_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('ai_model_settings', function (Blueprint $t) {
            $t->id();
            $t->string('task', 30);
            $t->string('name', 80);
            $t->string('label', 150);
            $t->string('license', 80)->nullable();
            $t->string('source')->nullable();
            $t->unsignedInteger('size_mb')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->boolean('is_default')->default(false);
            $t->timestamps();
            $t->unique(['task', 'name']);
        });
        Schema::create('model_evaluations', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('task', 30);
            $t->foreignId('evidence_id')->nullable()->constrained('evidences');
            $t->string('model', 100);
            $t->string('model_version', 100)->nullable();
            $t->string('dataset', 150);
            $t->string('dataset_version', 50);
            $t->json('parameters')->nullable();
            $t->json('metrics');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('service_health_logs', function (Blueprint $t) {
            $t->id();
            $t->string('service', 30);
            $t->string('status', 20);
            $t->unsignedInteger('latency_ms')->nullable();
            $t->string('message', 300)->nullable();
            $t->timestamps();
            $t->index(['service', 'created_at']);
        });
        Schema::create('backup_logs', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('operation', 20);
            $t->string('status', 20);
            $t->string('file_name')->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->string('sha256', 64)->nullable();
            $t->boolean('includes_evidence')->default(false);
            $t->json('details')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestamps();
        });
        Schema::create('privacy_requests', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('registration_id')->constrained('user_registrations');
            $t->string('type', 30);
            $t->text('message');
            $t->string('status', 20)->default('baru')->index();
            $t->text('response')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users');
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->unique();
            $t->text('connection');
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['failed_jobs', 'jobs', 'privacy_requests', 'backup_logs', 'service_health_logs', 'model_evaluations', 'ai_model_settings', 'system_settings', 'audit_logs', 'notifications'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
