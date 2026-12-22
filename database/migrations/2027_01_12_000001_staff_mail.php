<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

/*
 * Email for staff (owner, 20 December 2026). An address is in staff_emails once, so two people can never share one. A
 * Board address that was given stays there for good, also after it was changed, so it is never given to somebody else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_emails', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->string('kind', 5); // board, own
            $t->string('address', 190)->unique();
            $t->boolean('current')->nullable()->default(true); // 1, or empty for an address used before
            $t->foreignId('officer')->nullable()->constrained('users');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['person_id', 'kind', 'current']);
        });
        Schema::create('mails', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained('units');
            $t->string('subject', 150);
            $t->mediumText('body');
            $t->json('audience');
            $t->string('state', 8)->default('draft')->index(); // draft, sent
            $t->unsignedInteger('people')->default(0);
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
            $t->dateTime('sent_at')->nullable();
        });
        Schema::create('mail_receipts', function (B $t) {
            $t->id();
            $t->foreignId('mail_id')->constrained('mails');
            $t->foreignId('person_id')->constrained('people');
            $t->dateTime('read_at')->nullable();
            $t->unique(['mail_id', 'person_id']);
            $t->index(['person_id', 'read_at']);
        });
        Schema::create('mail_sends', function (B $t) {
            $t->id();
            $t->foreignId('mail_id')->nullable()->constrained('mails');
            $t->string('code', 20)->nullable(); // of an automatic email
            $t->foreignId('person_id')->nullable()->constrained('people');
            $t->string('address', 190);
            $t->string('state', 8)->default('waiting'); // waiting, sending, sent, failed
            $t->uuid('claim')->nullable()->index();
            $t->string('reason', 200)->nullable();
            $t->string('message', 190)->nullable(); // Brevo's number
            $t->timestamp('created_at')->useCurrent();
            $t->dateTime('tried_at')->nullable();
            $t->unique(['mail_id', 'address']);
            $t->index(['state', 'mail_id']);
        });
        Schema::create('mail_images', function (B $t) {
            $t->uuid('id')->primary();
            $t->string('mime', 20);
            $t->foreignId('officer')->constrained('users');
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('mail_settings', function (B $t) {
            $t->string('key', 40)->primary();
            $t->text('value')->nullable();
            $t->foreignId('officer')->nullable()->constrained('users');
            $t->timestamp('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['mail_settings', 'mail_images', 'mail_sends', 'mail_receipts', 'mails', 'staff_emails'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
