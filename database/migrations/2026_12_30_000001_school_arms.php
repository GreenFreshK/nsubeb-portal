<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Arms of a school's classes (owner decision, 19 December 2026). Additive only.
// The school registers them once for each class level and they stay across sessions; class_groups.arm says which arm a
// session's class is. Classes that already exist become registered arms.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_arms', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('level')->constrained('catalog');
            $t->string('arm', 64);
            $t->foreignId('officer')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['unit_id', 'level', 'arm']);
        });
        Schema::table('class_groups', fn (B $t) => $t->foreignId('arm')->nullable()->after('name')->constrained('school_arms')->nullOnDelete());
        foreach (DB::table('class_groups as c')->join('catalog as l', 'l.id', 'c.level')->get(['c.id', 'c.unit_id', 'c.level', 'c.name', 'l.name as level_name']) as $c) {
            $arm = trim(stripos($c->name, $c->level_name) === 0 ? substr($c->name, strlen($c->level_name)) : $c->name);
            if ($arm !== '') {
                $key = ['unit_id' => $c->unit_id, 'level' => $c->level, 'arm' => $arm];
                DB::table('school_arms')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
                DB::table('class_groups')->where('id', $c->id)->update(['arm' => DB::table('school_arms')->where($key)->value('id')]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('class_groups', fn (B $t) => $t->dropConstrainedForeignId('arm'));
        Schema::dropIfExists('school_arms');
    }
};
