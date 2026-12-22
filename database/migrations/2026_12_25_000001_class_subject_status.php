<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class subjects can be deactivated (KEMIS-style activate/deactivate) without losing the scores already recorded,
 * and record who assigned them. Additive only: existing rows become active.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_subjects', function (Blueprint $t) {
            $t->boolean('active')->default(true)->after('subject');
            $t->foreignId('assigned_by')->nullable()->after('active')->constrained('users');
            $t->timestamp('assigned_at')->nullable()->after('assigned_by');
        });
    }

    public function down(): void
    {
        Schema::table('class_subjects', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assigned_by');
            $t->dropColumn(['active', 'assigned_at']);
        });
    }
};
