<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which pictures are kept in Cloudinary (owner decision, 22 December 2026). One row for each picture and account: the
 * portal's own name for the file (its path) and what Cloudinary gave back. A picture without a row for the account in
 * use is read from this server's disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_images', function (Blueprint $t) {
            $t->id();
            $t->string('path', 191);
            $t->string('cloud', 64);
            $t->string('public_id', 255);
            $t->unsignedBigInteger('version');
            $t->string('format', 12);
            $t->unsignedInteger('bytes');
            $t->char('sha', 64);
            $t->timestamp('created_at')->nullable();
            $t->unique(['path', 'cloud']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_images');
    }
};
