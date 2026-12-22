<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classifications', function (B $t) {
            $t->boolean('active')->default(true);
            $t->unsignedInteger('position')->default(0);
        });
        Schema::create('catalog', function (B $t) {
            $t->id();
            $t->string('type', 32);
            $t->string('code', 64)->unique();
            $t->string('name', 120);
            $t->foreignId('parent_id')->nullable()->constrained('catalog');
            $t->unsignedInteger('position')->default(0);
            $t->boolean('active')->default(true);
            $t->boolean('eligible')->default(false);
            $t->unsignedInteger('days')->nullable();
            $t->date('starts')->nullable();
            $t->date('ends')->nullable();
            $t->string('format')->nullable();
            $t->boolean('mandatory')->default(false);
            $t->index(['type', 'active', 'position']);
        });
        Schema::table('units', fn (B $t) => $t->foreignId('subtype_id')->nullable()->constrained('catalog'));
        Schema::create('school_profiles', function (B $t) {
            $t->foreignId('unit_id')->primary()->constrained();
            foreach (['ownership', 'operation', 'ward', 'community'] as $k) {
                $t->foreignId($k)->nullable()->constrained('catalog');
            }
            foreach (['address', 'head', 'phone', 'email', 'registration'] as $k) {
                $t->string($k)->nullable();
            }
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedSmallInteger('established')->nullable();
            $t->json('extra')->nullable();
        });
        Schema::create('school_levels', function (B $t) {
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('education')->constrained('catalog');
            $t->primary(['unit_id', 'education']);
        });
        Schema::create('class_groups', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('session')->constrained('catalog');
            $t->foreignId('level')->constrained('catalog');
            $t->string('name', 64);
            $t->unique(['unit_id', 'session', 'name']);
        });
        Schema::create('people', function (B $t) {
            $t->id();
            $t->string('kind', 10);
            $t->string('identifier', 40)->unique();
            $t->foreignId('user_id')->nullable()->unique()->constrained();
            $t->string('official', 64)->nullable()->unique();
            foreach (['first_name', 'middle_name', 'surname', 'phone', 'email', 'address', 'origin', 'emergency', 'previous_school'] as $k) {
                $t->string($k, 160)->nullable();
            }
            $t->date('birth');
            $t->foreignId('gender')->constrained('catalog');
            $t->json('extra')->nullable();
            $t->timestamps();
            $t->index(['kind', 'surname', 'first_name']);
        });
        foreach (['appointments', 'postings', 'enrolments', 'placements'] as $table) {
            Schema::create($table, function (B $t) use ($table) {
                $t->id();
                $t->foreignId('person_id')->constrained('people');
                $t->foreignId('unit_id')->constrained();
                $t->foreignId('officer')->constrained('users');
                $t->date('starts');
                $t->date('ends')->nullable();
                $t->string('reason')->nullable();
                $t->boolean('current')->nullable()->default(true);
                $t->unique(['person_id', 'current']);
                $t->index(['unit_id', 'current']);
                if ($table === 'appointments') {
                    foreach (['category', 'designation', 'work', 'appointment', 'employment'] as $k) {
                        $t->foreignId($k)->constrained('catalog');
                    }
                    $t->foreignId('group_id')->constrained('catalog');
                    $t->date('appointed');
                    $t->date('expires')->nullable()->index();
                    $t->json('snapshot');
                }
                if ($table === 'postings') {
                    $t->foreignId('posting')->constrained('catalog');
                }
                if ($table === 'enrolments') {
                    $t->foreignId('enrolment')->constrained('catalog');
                    $t->string('admission', 64);
                    $t->unique(['unit_id', 'admission']);
                }
                if ($table === 'placements') {
                    $t->foreignId('class_id')->constrained('class_groups');
                    $t->foreignId('enrolment_id')->constrained('enrolments');
                }
            });
        }
        Schema::create('teaching', function (B $t) {
            $t->id();
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('subject')->nullable()->constrained('catalog');
            $t->string('slot')->unique();
        });
        Schema::create('qualifications', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('award')->constrained('catalog');
            $t->string('institution');
            $t->string('course');
            $t->unsignedSmallInteger('year');
            $t->boolean('verified')->default(false);
        });
        Schema::create('guardians', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->string('name', 120);
            $t->string('phone', 32);
            $t->unique(['unit_id', 'name', 'phone']);
        });
        Schema::create('guardian_links', function (B $t) {
            $t->foreignId('guardian_id')->constrained();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('relationship')->constrained('catalog');
            $t->boolean('primary_contact')->nullable();
            $t->unique(['person_id', 'primary_contact']);
            $t->primary(['person_id', 'guardian_id']);
        });
        Schema::create('movements', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            foreach (['source', 'destination'] as $k) {
                $t->foreignId($k)->constrained('units');
            }$t->foreignId('requested_by')->constrained('users');
            $t->foreignId('reason')->constrained('catalog');
            $t->date('effective');
            $t->string('stage');
            $t->boolean('pending')->nullable()->default(true);
            $t->unique(['person_id', 'pending']);
            $t->json('policy');
            $t->timestamps();
        });
        Schema::create('registry_files', function (B $t) {
            $t->uuid('id')->primary();
            $t->foreignId('person_id')->nullable()->constrained('people');
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('document')->constrained('catalog');
            $t->timestamps();
        });
        Schema::create('import_batches', function (B $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained();
            $t->string('kind');
            $t->longText('payload');
            $t->integer('count');
            $t->timestamp('completed')->nullable();
            $t->timestamps();
        });
    }
};
