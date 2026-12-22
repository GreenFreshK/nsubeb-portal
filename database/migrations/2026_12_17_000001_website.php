<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained('units');
            $t->string('type', 40)->index();
            $t->string('slug', 150)->unique();
            $t->enum('state', ['draft', 'submitted', 'approved', 'published', 'withdrawn', 'archived'])->default('draft');
            $t->unsignedInteger('sequence')->default(0);
            $t->unsignedInteger('live')->nullable();
            $t->unsignedInteger('lock_version')->default(0);
            $t->timestamps();
            $t->index(['state', 'updated_at']);
        });
        Schema::create('web_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->constrained('web_entries');
            $t->unsignedInteger('number');
            $t->unique(['entry_id', 'number']);
            $t->foreignId('author_id')->constrained('users');
            $t->foreignId('lga_id')->nullable()->constrained('lgas');
            $t->string('title', 180);
            $t->text('summary')->nullable();
            $t->longText('body')->nullable();
            $t->string('category', 80)->nullable()->index();
            $t->json('options');
            $t->boolean('featured')->default(false);
            $t->dateTime('publish_at')->nullable()->index();
            $t->timestamps();
        });
        Schema::create('web_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('author_id')->constrained('users');
            $t->uuid('key')->unique();
            $t->string('kind', 16);
            $t->string('alt');
            $t->string('caption')->nullable();
            $t->string('rights');
            $t->timestamps();
        });
        Schema::create('web_links', function (Blueprint $t) {
            $t->foreignId('revision_id')->constrained('web_revisions');
            $t->foreignId('media_id')->constrained('web_media');
            $t->unsignedSmallInteger('position');
            $t->primary(['revision_id', 'media_id']);
        });
    }
};
