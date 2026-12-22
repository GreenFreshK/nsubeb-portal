<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 12: scheduled inspections with frozen checklist versions, responses, private evidence,
// findings with responsible officers and deadlines, and an append-only follow-up history.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('type')->constrained('catalog');
            $t->foreignId('checklist_id')->constrained('definitions');
            $t->foreignId('inspector')->constrained('users');
            $t->foreignId('scheduled_by')->constrained('users');
            $t->foreignId('reviewer')->nullable()->constrained('users');
            $t->date('planned_on');
            $t->string('state', 12);
            $t->text('summary')->nullable();
            $t->json('context')->nullable();
            $t->decimal('score', 7, 1)->nullable();
            $t->decimal('maximum', 7, 1)->nullable();
            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['unit_id', 'state']);
            $t->index(['inspector', 'state']);
        });
        Schema::create('inspection_responses', function (B $t) {
            $t->foreignId('inspection_id')->constrained('inspections');
            $t->string('item', 40);
            $t->string('value', 1000)->nullable();
            $t->string('comment', 1000)->nullable();
            $t->primary(['inspection_id', 'item']);
        });
        Schema::create('inspection_evidence', function (B $t) {
            $t->uuid('id')->primary();
            $t->foreignId('inspection_id')->constrained('inspections');
            $t->string('name', 160);
            $t->string('mime', 80);
            $t->unsignedInteger('size');
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
        });
        Schema::create('findings', function (B $t) {
            $t->id();
            $t->foreignId('inspection_id')->constrained('inspections');
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('severity')->constrained('catalog');
            $t->text('finding');
            $t->text('recommendation');
            $t->foreignId('responsible')->constrained('users');
            $t->date('due');
            $t->string('state', 12);
            $t->timestamps();
            $t->index(['unit_id', 'state', 'due']);
        });
        Schema::create('finding_updates', function (B $t) {
            $t->id();
            $t->foreignId('finding_id')->constrained('findings');
            $t->string('state', 12);
            $t->string('note', 1000);
            $t->foreignId('officer')->constrained('users');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['finding_updates', 'findings', 'inspection_evidence', 'inspection_responses', 'inspections'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
