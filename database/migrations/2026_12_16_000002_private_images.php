<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('private_images', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });
    }
};
