<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->json('content');
            $t->boolean('is_default')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('report_number', 30)->unique();
            $t->foreignId('case_id')->constrained();
            $t->foreignId('template_id')->nullable()->constrained('report_templates');
            $t->string('status', 20)->default('draf')->index();
            $t->unsignedSmallInteger('version')->default(1);
            $t->longText('content');
            $t->timestamp('conclusion_confirmed_at')->nullable();
            $t->foreignId('conclusion_confirmed_by')->nullable()->constrained('users');
            $t->string('issue_place', 100)->nullable();
            $t->date('issue_date')->nullable();
            $t->string('signature_method', 20)->default('manual');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoke_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('report_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_id')->constrained();
            $t->unsignedSmallInteger('version');
            $t->string('stored_path');
            $t->string('sha256', 64)->index();
            $t->unsignedBigInteger('size');
            $t->longText('content');
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['report_id', 'version']);
        });
        Schema::create('report_approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->unsignedSmallInteger('version');
            $t->string('stage', 20);
            $t->string('decision', 20);
            $t->text('note')->nullable();
            $t->timestamps();
        });
        Schema::create('review_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained();
            $t->foreignId('report_id')->nullable()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->text('note');
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('report_signatures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->unsignedSmallInteger('version');
            $t->string('role', 20);
            $t->string('name', 150);
            $t->string('position', 150)->nullable();
            $t->string('method', 20);
            $t->string('image_path')->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('report_verifications', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('report_id')->constrained();
            $t->foreignId('report_version_id')->nullable()->constrained();
            $t->string('status', 20)->default('valid');
            $t->unsignedInteger('check_count')->default(0);
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['report_verifications', 'report_signatures', 'review_notes', 'report_approvals', 'report_versions', 'reports', 'report_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
