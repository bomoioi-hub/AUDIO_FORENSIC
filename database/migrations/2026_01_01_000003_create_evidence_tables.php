<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidences', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('evidence_number', 30)->unique();
            $t->foreignId('case_id')->constrained();
            $t->foreignId('uploaded_by')->nullable()->constrained('users');
            $t->string('uploader_name', 150);
            $t->string('uploader_institution', 200);
            $t->string('source', 300)->nullable();
            $t->text('description')->nullable();
            $t->string('condition', 300)->nullable();
            $t->string('integrity_status', 20)->default('verified')->index();
            $t->timestamp('last_verified_at')->nullable();
            $t->boolean('legal_hold')->default(false);
            $t->string('legal_hold_reason', 300)->nullable();
            $t->date('retention_until')->nullable()->index();
            $t->timestamp('purged_at')->nullable();
            $t->foreignId('purged_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('evidence_files', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('evidence_id')->unique()->constrained('evidences');
            $t->string('original_name');
            $t->string('stored_path');
            $t->string('extension', 10);
            $t->string('mime_type', 100);
            $t->unsignedBigInteger('size');
            $t->decimal('duration', 12, 3);
            $t->unsignedInteger('sample_rate')->nullable();
            $t->unsignedSmallInteger('bit_depth')->nullable();
            $t->unsignedSmallInteger('channels')->nullable();
            $t->string('codec', 40)->nullable();
            $t->string('container', 80)->nullable();
            $t->unsignedInteger('bitrate')->nullable();
            $t->string('sha256', 64)->index();
            $t->string('sha512', 128);
            $t->timestamps();
        });
        Schema::create('evidence_derivatives', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->string('type', 30);
            $t->string('label', 200);
            $t->string('stored_path');
            $t->string('mime_type', 100);
            $t->unsignedBigInteger('size');
            $t->decimal('duration', 12, 3)->nullable();
            $t->string('sha256', 64);
            $t->string('source_sha256', 64);
            $t->string('method', 200)->nullable();
            $t->json('parameters')->nullable();
            $t->json('versions')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['evidence_id', 'type']);
        });
        Schema::create('evidence_hashes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->string('context', 30);
            $t->string('sha256', 64)->nullable();
            $t->string('sha512', 128)->nullable();
            $t->boolean('matched');
            $t->foreignId('computed_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('evidence_custody_logs', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('case_id')->constrained();
            $t->foreignId('evidence_id')->nullable()->constrained('evidences');
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('actor_name', 150);
            $t->string('actor_institution', 200)->nullable();
            $t->string('activity', 40)->index();
            $t->string('purpose', 300)->nullable();
            $t->string('handed_by', 150)->nullable();
            $t->string('received_by', 150)->nullable();
            $t->string('hash_before', 64)->nullable();
            $t->string('hash_after', 64)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('corrects_id')->nullable()->constrained('evidence_custody_logs');
            $t->dateTime('occurred_at');
            $t->string('previous_hash', 64)->nullable();
            $t->string('row_hash', 64);
            $t->timestamps();
        });
        Schema::create('analysis_jobs', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->string('type', 30);
            $t->string('status', 20)->index();
            $t->string('current_stage', 40)->nullable();
            $t->decimal('progress', 5, 4)->nullable();
            $t->json('stages');
            $t->json('options');
            $t->uuid('remote_job_id')->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->string('error_code', 50)->nullable();
            $t->string('error_message', 500)->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['evidence_id', 'type']);
        });
        Schema::create('analysis_parameters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained();
            $t->string('module', 40);
            $t->json('parameters');
            $t->json('versions')->nullable();
            $t->timestamps();
        });
        Schema::create('analysis_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('analysis_job_id')->constrained();
            $t->string('module', 40);
            $t->text('method')->nullable();
            $t->text('limitations')->nullable();
            $t->longText('data');
            $t->boolean('is_current')->default(true);
            $t->timestamps();
            $t->index(['evidence_id', 'module', 'is_current']);
        });
        Schema::create('audio_processing_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('analysis_job_id')->constrained();
            $t->string('stage', 40);
            $t->string('status', 20);
            $t->string('message', 500)->nullable();
            $t->decimal('elapsed_seconds', 12, 3)->nullable();
            $t->timestamps();
        });
        Schema::create('audio_metadata', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->unique()->constrained('evidences');
            $t->string('container', 80)->nullable();
            $t->string('codec', 40)->nullable();
            $t->unsignedInteger('sample_rate')->nullable();
            $t->unsignedSmallInteger('channels')->nullable();
            $t->unsignedInteger('bit_rate')->nullable();
            $t->unsignedSmallInteger('bit_depth')->nullable();
            $t->decimal('duration', 12, 3)->nullable();
            $t->string('encoder')->nullable();
            $t->string('creation_time', 100)->nullable();
            $t->string('modification_time', 100)->nullable();
            $t->json('device')->nullable();
            $t->json('application')->nullable();
            $t->json('tags')->nullable();
            $t->longText('raw')->nullable();
            $t->timestamps();
        });
        Schema::create('manipulation_findings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evidence_id')->constrained('evidences');
            $t->foreignId('analysis_result_id')->constrained();
            $t->string('type', 40);
            $t->string('label', 150);
            $t->decimal('start_time', 12, 3)->nullable();
            $t->decimal('end_time', 12, 3)->nullable();
            $t->string('category', 20)->index();
            $t->text('method');
            $t->json('parameters')->nullable();
            $t->json('evidence')->nullable();
            $t->text('limitations');
            $t->text('examiner_note')->nullable();
            $t->string('examiner_category', 20)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users');
            $t->timestamp('reviewed_at')->nullable();
            $t->boolean('is_current')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['manipulation_findings', 'audio_metadata', 'audio_processing_logs', 'analysis_results', 'analysis_parameters', 'analysis_jobs', 'evidence_custody_logs', 'evidence_hashes', 'evidence_derivatives', 'evidence_files', 'evidences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
