<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 7: daily staff and learner registers, approved corrections, staff leave and local calendar closures.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_registers', function (B $t) {
            $t->id();
            $t->string('kind', 8);
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('class_id')->nullable()->constrained('class_groups');
            $t->unsignedBigInteger('class_key')->default(0); // 0 for staff registers so the unique key also covers them
            $t->date('day');
            $t->foreignId('submitted_by')->constrained('users');
            $t->timestamps();
            $t->unique(['kind', 'unit_id', 'class_key', 'day']);
            $t->index(['unit_id', 'day']);
        });
        Schema::create('attendance_marks', function (B $t) {
            $t->foreignId('register_id')->constrained('attendance_registers');
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('status')->constrained('catalog');
            $t->string('note', 160)->nullable();
            $t->string('source', 8)->default('manual');
            $t->primary(['register_id', 'person_id']);
            $t->index(['person_id', 'register_id']);
        });
        Schema::create('attendance_corrections', function (B $t) {
            $t->id();
            $t->foreignId('register_id')->constrained('attendance_registers');
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('old_status')->nullable()->constrained('catalog');
            $t->foreignId('new_status')->constrained('catalog');
            $t->string('reason', 240);
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->string('state', 10);
            $t->boolean('pending')->nullable()->default(true);
            $t->timestamps();
            $t->unique(['register_id', 'person_id', 'pending']);
        });
        Schema::create('staff_leave', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('leave_type')->constrained('catalog');
            $t->date('starts');
            $t->date('ends');
            $t->string('reason', 240);
            $t->string('state', 10);
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['person_id', 'starts', 'ends']);
        });
        Schema::create('calendar_closures', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->string('name', 120);
            $t->date('starts');
            $t->date('ends');
            $t->boolean('active')->default(true);
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
            $t->index(['unit_id', 'starts']);
        });
    }

    public function down(): void
    {
        foreach (['calendar_closures', 'staff_leave', 'attendance_corrections', 'attendance_marks', 'attendance_registers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
