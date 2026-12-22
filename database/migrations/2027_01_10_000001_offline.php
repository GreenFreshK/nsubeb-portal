<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Use without internet (owner, 20 December 2026). Work done without internet is sent later with a key, and the receipt
 * makes sure the same work is never taken twice. Library officers decide for each book whether it may be kept in the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_receipts', function (B $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->uuid('key');
            $t->string('path', 160);
            $t->json('reply');
            $t->timestamp('created_at')->useCurrent()->index();
            $t->unique(['user_id', 'key']);
        });
        Schema::table('library_items', fn (B $t) => $t->boolean('offline')->default(false)->after('licence'));
        // Books readers may already download may also be kept in the app, and so may the sample books of this portal.
        DB::table('library_items')->where(fn ($q) => $q->where('licence', 'download')->orWhere('creator', 'NSUBEB sample library'))->whereIn('format', ['text', 'pdf'])->update(['offline' => 1]);
        Schema::table('cbt_attempts', fn (B $t) => $t->boolean('offline')->default(false));
    }

    public function down(): void
    {
        Schema::table('cbt_attempts', fn (B $t) => $t->dropColumn('offline'));
        Schema::table('library_items', fn (B $t) => $t->dropColumn('offline'));
        Schema::dropIfExists('offline_receipts');
    }
};
