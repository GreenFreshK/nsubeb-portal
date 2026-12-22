<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_history', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('parent_id')->nullable()->constrained('units');
            $t->foreignId('officer')->nullable()->constrained('users');
            $t->string('name');
            $t->timestamp('effective');
            $t->string('reason');
            $t->index(['unit_id', 'effective']);
        });
        DB::statement("insert into unit_history(unit_id,parent_id,name,effective,reason) select id,parent_id,name,coalesce(created_at,current_timestamp),'Baseline' from units");
        Schema::table('catalog', function (B $t) {
            $t->foreignId('review_role')->nullable()->constrained('roles');
            $t->foreignId('approval_role')->nullable()->constrained('roles');
            $t->foreignId('receipt_role')->nullable()->constrained('roles');
        });
    }
};
