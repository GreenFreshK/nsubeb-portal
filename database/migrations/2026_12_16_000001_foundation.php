<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['lgas', 'classifications', 'employment_categories', 'roles', 'permissions'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('code', 64)->unique();
                $t->string('name', 120);
                $t->timestamps();
            });
        }
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('code', 32)->unique();
            $t->string('name', 120);
            $t->enum('kind', ['hq', 'department', 'unit', 'lgea', 'school']);
            $t->foreignId('parent_id')->nullable()->constrained('units');
            $t->foreignId('lga_id')->nullable()->constrained();
            $t->foreignId('classification_id')->nullable()->constrained();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['parent_id', 'kind', 'active']);
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('email')->unique();
            $t->string('password');
            $t->rememberToken();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('permission_role', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained();
            $t->foreignId('permission_id')->constrained();
            $t->primary(['role_id', 'permission_id']);
        });
        Schema::create('assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('role_id')->constrained();
            $t->foreignId('unit_id')->constrained();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'role_id', 'unit_id']);
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('action', 64);
            $t->json('details');
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }
};
