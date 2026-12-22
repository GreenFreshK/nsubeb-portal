<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Staff added from a list, their user IDs and logins, and the record each of them fills in (owner request, 20 December
// 2026). Additive: the designation and first-appointment date of an appointment may now be empty until they are filled in.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (B $t) {
            $t->unsignedBigInteger('designation')->nullable()->change();
            $t->date('appointed')->nullable()->change();
        });
        Schema::create('staff_numbers', function (B $t) {
            $t->foreignId('unit_id')->primary()->constrained('units');
            $t->unsignedBigInteger('last')->default(0);
        });
        Schema::create('staff_logins', function (B $t) {
            $t->foreignId('person_id')->primary()->constrained('people');
            // Encrypted, for the login card. Empty once the person has chosen a password.
            $t->text('secret')->nullable();
            $t->foreignId('officer')->nullable()->constrained('users');
            $t->dateTime('changed_at');
        });
        Schema::create('staff_details', function (B $t) {
            $t->foreignId('person_id')->primary()->constrained('people');
            foreach (['highest', 'higher_type', 'specialization', 'employer', 'rank', 'grade'] as $list) {
                $t->foreignId($list)->nullable()->constrained('catalog');
            }
            $t->string('state', 40)->nullable();
            $t->string('lga', 60)->nullable();
            $t->string('first_place', 160)->nullable();
            $t->date('first_appointed')->nullable();
            $t->date('confirmed_on')->nullable();
            $t->date('promoted_on')->nullable();
            $t->unsignedTinyInteger('complete')->default(0);
            $t->foreignId('checked_by')->nullable()->constrained('users');
            $t->dateTime('checked_at')->nullable();
            $t->timestamps();
        });
        // Teaching qualifications and subjects taught: many for each person, all from the catalog.
        Schema::create('staff_choices', function (B $t) {
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('choice')->constrained('catalog');
            $t->primary(['person_id', 'choice']);
        });
        // A new database gets the lists from the seeder.
        if (DB::table('catalog')->where('type', 'work')->exists()) {
            App\StaffLists::seed();
        }
    }

    public function down(): void
    {
        // The two appointment columns stay empty-able: rows without these values would not fit the old form.
        foreach (['staff_choices', 'staff_details', 'staff_logins', 'staff_numbers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
