<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Learner user IDs and passwords (owner decision, 19 December 2026).
// - A learner signs in with a user ID (users.username, the same as people.identifier), so an account needs no email.
// - learner_logins keeps the learner's password encrypted, because schools print it on login cards.
// - The admission number is now the school's own number and may be empty.
// - IDs have a new form (STU/2026/LAF-LEP/00001), so every school counts from 00001 again. Accounts and new IDs for
//   learners already registered are made by App\LearnerLogin::backfill (nsubeb:demo-seed).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (B $t) {
            $t->string('email')->nullable()->change();
            $t->string('username', 40)->nullable()->unique()->after('email');
        });
        Schema::table('enrolments', fn (B $t) => $t->string('admission', 64)->nullable()->change());
        Schema::create('learner_logins', function (B $t) {
            $t->foreignId('person_id')->primary()->constrained('people');
            $t->text('secret');
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('officer')->nullable()->constrained('users');
            $t->dateTime('changed_at');
        });
        DB::table('enrolments')->where('admission', 'like', 'STU/____/%/%')->update(['admission' => null]);
        DB::table('school_numbers')->update(['last' => 0]);
    }

    public function down(): void
    {
        // Accounts without an email and enrolments without an admission number would not fit the old columns.
        Schema::dropIfExists('learner_logins');
        Schema::table('users', fn (B $t) => $t->dropColumn('username'));
    }
};
