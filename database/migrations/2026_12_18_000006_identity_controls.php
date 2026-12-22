<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (B $t) {
            $t->boolean('active')->default(true);
            $t->unsignedInteger('position')->default(0);
        });
        Schema::create('external_references', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('issuer')->constrained('catalog');
            $t->string('reference', 80);
            $t->unique(['issuer', 'reference']);
            $t->unique(['issuer', 'person_id']);
        });
        Schema::table('registry_files', function (B $t) {
            $t->foreignId('qualification_id')->nullable()->constrained('qualifications');
            $t->foreignId('appointment_id')->nullable()->constrained('appointments');
            $t->foreignId('movement_id')->nullable()->constrained('movements');
        });
    }
};
