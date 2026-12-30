<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Semua foreign key memakai RESTRICT (bawaan). Tidak ada cascade delete terhadap data pemeriksaan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('name', 200)->unique();
            $t->string('type', 40)->default('lainnya')->index();
            $t->string('address', 500)->nullable();
            $t->boolean('is_active')->default(true)->index();
            $t->timestamps();
        });
        Schema::create('institution_settings', function (Blueprint $t) {
            $t->id();
            $t->string('name', 200);
            $t->string('address', 500)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('phone', 50)->nullable();
            $t->string('website', 150)->nullable();
            $t->string('issue_place', 100)->nullable();
            $t->string('leader_name', 150)->nullable();
            $t->string('leader_position', 150)->nullable();
            $t->string('logo_path')->nullable();
            $t->string('favicon_path')->nullable();
            $t->string('stamp_path')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->string('name', 150);
            $t->string('email', 150)->unique();
            $t->string('password');
            $t->string('position', 150)->nullable();
            $t->foreignId('institution_id')->nullable()->constrained();
            $t->boolean('is_active')->default(true)->index();
            $t->boolean('is_demo')->default(false);
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->string('signature_path')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->string('last_login_ip', 45)->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->text('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 50)->unique();
            $t->string('label', 100);
            $t->string('description', 300)->nullable();
            $t->boolean('is_system')->default(false);
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('label', 120);
            $t->string('group', 60)->index();
            $t->timestamps();
        });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained();
            $t->foreignId('permission_id')->constrained();
            $t->primary(['role_id', 'permission_id']);
        });
        Schema::create('user_roles', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained();
            $t->foreignId('role_id')->constrained();
            $t->primary(['user_id', 'role_id']);
        });
    }

    public function down(): void
    {
        foreach (['user_roles', 'role_permissions', 'permissions', 'roles', 'personal_access_tokens', 'password_reset_tokens', 'users', 'institution_settings', 'institutions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
