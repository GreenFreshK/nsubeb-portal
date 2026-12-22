<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_changes', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('classification_id')->nullable()->constrained();
            $t->foreignId('operation')->nullable()->constrained('catalog');
            $t->timestamp('changed');
            $t->index(['unit_id', 'changed']);
        });
        Schema::create('planned_moves', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('parent_id')->constrained('units');
            $t->foreignId('previous')->constrained('units');
            $t->foreignId('officer')->constrained('users');
            $t->foreignId('approver')->nullable()->constrained('users');
            $t->date('effective');
            $t->string('reason');
            $t->string('state');
            $t->boolean('pending')->nullable();
            $t->unique(['unit_id', 'pending']);
            $t->timestamps();
        });
        Schema::table('print_versions', fn (B $t) => $t->json('layout')->nullable());
        Schema::table('people', fn (B $t) => $t->index(['kind', 'archived_at', 'surname', 'first_name', 'id'], 'directory_order'));
    }

    public function down(): void
    {
        Schema::table('people', fn (B $t) => $t->dropIndex('directory_order'));
        Schema::table('print_versions', fn (B $t) => $t->dropColumn('layout'));
        Schema::drop('planned_moves');
        Schema::drop('school_changes');
    }
};
