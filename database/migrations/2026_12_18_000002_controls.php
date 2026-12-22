<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registry_views', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->string('kind', 15);
            $t->string('title', 120);
            $t->json('widgets');
            $t->json('columns');
            $t->string('chart', 12);
            $t->unsignedSmallInteger('period');
            $t->unique(['kind', 'unit_id']);
        });
        Schema::create('registry_changes', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('officer')->constrained('users');
            $t->date('effective');
            $t->string('event', 32);
            $t->string('reason');
            $t->json('snapshot');
            $t->timestamps();
        });
        Schema::table('people', fn (B $t) => $t->timestamp('archived_at')->nullable());
        Schema::table('enrolments', fn (B $t) => $t->date('closed_on')->nullable());
    }
};
