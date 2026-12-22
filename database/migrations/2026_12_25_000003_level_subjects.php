<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner decision of 18 December 2026: class subject assignment belongs to a school's class level (Primary 1, set up
// by HQ) and never to a session. Every arm (Primary 1A, 1B) in every session inherits the level's subjects, so a
// school assigns them once. Teachers stay per arm (teaching). Existing per-session class subjects are copied to
// their school and level (a subject active in any arm stays active), then the per-session table is dropped.
// Backup before the dev run: storage/app/private/restore5ba71ea3eafd.sql.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('level_subjects', function (B $t) {
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('level')->constrained('catalog');
            $t->foreignId('subject')->constrained('catalog');
            $t->boolean('active')->default(true);
            $t->foreignId('assigned_by')->nullable()->constrained('users');
            $t->timestamp('assigned_at')->nullable();
            $t->primary(['unit_id', 'level', 'subject']);
        });
        DB::statement('insert into level_subjects (unit_id, level, subject, active, assigned_by, assigned_at)
            select c.unit_id, c.level, cs.subject, max(cs.active), max(cs.assigned_by), max(cs.assigned_at)
            from class_subjects cs join class_groups c on c.id = cs.class_id group by c.unit_id, c.level, cs.subject');
        Schema::drop('class_subjects');
    }

    public function down(): void
    {
        Schema::create('class_subjects', function (B $t) {
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('subject')->constrained('catalog');
            $t->boolean('active')->default(true);
            $t->foreignId('assigned_by')->nullable()->constrained('users');
            $t->timestamp('assigned_at')->nullable();
            $t->primary(['class_id', 'subject']);
        });
        DB::statement('insert into class_subjects (class_id, subject, active, assigned_by, assigned_at)
            select c.id, l.subject, l.active, l.assigned_by, l.assigned_at from level_subjects l join class_groups c on c.unit_id = l.unit_id and c.level = l.level');
        Schema::drop('level_subjects');
    }
};
