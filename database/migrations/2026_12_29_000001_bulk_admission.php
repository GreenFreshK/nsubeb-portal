<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Bulk learner admission (owner request, 19 December 2026). Additive only.
// - A learner is admitted with names, gender and religion; the date of birth is added later, so it may be empty.
// - ai_providers holds the AI service headquarters chose, with its key encrypted.
// - Head teachers and EMIS officers may admit learners, each only inside the office or school of their assignment.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (B $t) {
            $t->date('birth')->nullable()->change();
            $t->foreignId('religion')->nullable()->after('gender')->constrained('catalog');
        });
        Schema::create('ai_providers', function (B $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('model', 120);
            $t->text('secret')->nullable();
            $t->string('hint', 8)->nullable();
            $t->json('models')->nullable();
            $t->boolean('active')->default(false);
            $t->dateTime('tested_at')->nullable();
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
        });
        foreach (DB::table('roles')->whereIn('code', ['head-teacher', 'emis-officer'])->pluck('id') as $role) {
            foreach (DB::table('permissions')->whereIn('code', ['learner.view', 'learner.create', 'learner.enrol'])->pluck('id') as $permission) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_providers');
        Schema::table('people', fn (B $t) => $t->dropConstrainedForeignId('religion'));
    }
};
