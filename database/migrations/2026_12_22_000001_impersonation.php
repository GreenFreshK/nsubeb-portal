<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 2: audited impersonation sessions and the on_behalf_of audit column. Additive only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impersonation_sessions', function (B $t) {
            $t->id();
            $t->foreignId('actor_id')->constrained('users');
            $t->foreignId('target_id')->constrained('users');
            $t->string('mode', 4);
            $t->string('reason', 500);
            $t->dateTime('started_at');
            $t->dateTime('expires_at');
            $t->dateTime('ended_at')->nullable();
            $t->string('end_reason', 20)->nullable();
            $t->char('client', 64);
            $t->index(['actor_id', 'started_at']);
            $t->index(['target_id', 'started_at']);
        });
        Schema::table('audit_events', function (B $t) {
            $t->foreignId('on_behalf_of')->nullable()->after('actor_id')->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('audit_events', function (B $t) {
            $t->dropConstrainedForeignId('on_behalf_of');
        });
        Schema::dropIfExists('impersonation_sessions');
    }
};
