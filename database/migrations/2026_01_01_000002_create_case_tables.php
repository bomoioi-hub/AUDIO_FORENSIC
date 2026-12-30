<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $t) {
            $t->id();
            $t->string('prefix', 10);
            $t->unsignedSmallInteger('year');
            $t->unsignedInteger('last_value')->default(0);
            $t->timestamps();
            $t->unique(['prefix', 'year']);
        });
        Schema::create('upload_sessions', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('owner_hash', 64)->index();
            $t->string('original_name');
            $t->unsignedBigInteger('size');
            $t->unsignedInteger('chunk_count');
            $t->unsignedInteger('received_chunks')->default(0);
            $t->string('status', 20)->default('uploading')->index();
            $t->string('error', 300)->nullable();
            $t->json('probe')->nullable();
            $t->dateTime('expires_at')->index();
            $t->timestamps();
        });
        Schema::create('applicants', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->foreignId('institution_id')->nullable()->constrained();
            $t->string('full_name', 150);
            // Salinan apa adanya dari formulir; tidak berubah saat data master institusi disunting.
            $t->string('institution_name', 200);
            $t->timestamps();
        });
        Schema::create('user_registrations', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('registration_number', 30)->unique();
            $t->foreignId('applicant_id')->constrained();
            $t->string('examination_type', 40);
            $t->boolean('is_demo')->default(false);
            $t->string('ip_address', 45)->nullable();
            $t->dateTime('submitted_at')->index();
            $t->timestamps();
        });
        Schema::create('registration_consents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registration_id')->constrained('user_registrations');
            $t->string('type', 40);
            $t->text('statement');
            $t->string('policy_version', 20);
            $t->string('ip_address', 45)->nullable();
            $t->dateTime('accepted_at');
            $t->timestamps();
            $t->unique(['registration_id', 'type']);
        });
        Schema::create('registration_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registration_id')->constrained('user_registrations');
            $t->string('code_hash');
            $t->unsignedInteger('failed_attempts')->default(0);
            $t->timestamp('locked_until')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('issued_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('cases', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('case_number', 30)->unique();
            $t->foreignId('registration_id')->unique()->constrained('user_registrations');
            $t->foreignId('applicant_id')->constrained();
            $t->string('title', 200);
            $t->text('description')->nullable();
            $t->text('purpose')->nullable();
            $t->string('confidentiality', 20)->default('rahasia')->index();
            $t->string('priority', 20)->default('normal')->index();
            $t->string('status', 30)->index();
            $t->text('notes')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamp('examined_at')->nullable();
            $t->timestamp('results_released_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('case_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('role', 20);
            $t->foreignId('assigned_by')->nullable()->constrained('users');
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'ended_at']);
        });
        Schema::create('case_status_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained();
            $t->string('from_status', 30)->nullable();
            $t->string('to_status', 30);
            $t->string('note', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['case_status_histories', 'case_assignments', 'cases', 'registration_access_tokens', 'registration_consents', 'user_registrations', 'applicants', 'upload_sessions', 'number_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
