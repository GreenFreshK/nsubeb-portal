<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog', function (B $t) {
            $t->foreignId('target_id')->nullable()->constrained('catalog');
        });
        Schema::table('placements', function (B $t) {
            $t->foreignId('progression')->nullable()->constrained('catalog');
            $t->json('definition')->nullable();
        });
        Schema::table('qualifications', function (B $t) {
            $t->foreignId('verified_by')->nullable()->constrained('users');
            $t->timestamp('verified_at')->nullable();
        });
        Schema::create('class_subjects', function (B $t) {
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('subject')->constrained('catalog');
            $t->primary(['class_id', 'subject']);
        });
        DB::statement('insert into class_subjects(class_id,subject) select distinct class_id,subject from teaching where subject is not null');
    }
};
