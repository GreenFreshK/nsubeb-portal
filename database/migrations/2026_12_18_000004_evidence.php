<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog', function (B $t) {
            $t->foreignId('document_id')->nullable()->constrained('catalog');
            $t->string('applies_to', 16)->nullable();
            $t->boolean('confidential')->default(true);
        });
        Schema::table('teaching', function (B $t) {
            $t->date('ended')->nullable();
            $t->string('slot')->nullable()->change();
        });
        Schema::create('secondary_postings', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('posting')->constrained('catalog');
            $t->foreignId('officer')->constrained('users');
            $t->date('starts');
            $t->date('ends');
            $t->string('reason');
            $t->index(['person_id', 'unit_id', 'starts']);
        });
    }
};
