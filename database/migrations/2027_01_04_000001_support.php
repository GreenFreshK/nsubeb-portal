<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

/*
 * Customer service chat. One thread for each visitor (account or guest), one case for each request for help, and the
 * messages. A guest is known by the hash of a random code in a cookie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_chats', function (B $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users');
            $t->char('guest', 64)->nullable()->unique();
            $t->string('name', 80);
            $t->string('contact', 120)->nullable();
            $t->string('kind', 12);
            $t->foreignId('unit_id')->nullable()->constrained('units');
            $t->string('state', 8)->index();
            $t->foreignId('agent_id')->nullable()->constrained('users');
            $t->unsignedBigInteger('case_id')->nullable();
            $t->unsignedBigInteger('last_id')->default(0);
            foreach (['visitor_got', 'visitor_read', 'agent_got', 'agent_read'] as $c) {
                $t->unsignedBigInteger($c)->default(0);
            }
            foreach (['visitor_seen', 'visitor_typing', 'agent_typing'] as $c) {
                $t->dateTime($c)->nullable();
            }
            $t->dateTime('created_at');
            $t->dateTime('last_at')->index();
        });
        Schema::create('support_cases', function (B $t) {
            $t->id();
            $t->foreignId('chat_id')->constrained('support_chats');
            $t->string('topic', 80)->nullable();
            $t->dateTime('opened_at')->index();
            $t->foreignId('agent_id')->nullable()->constrained('users');
            $t->dateTime('first_reply_at')->nullable();
            $t->dateTime('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users');
            $t->unsignedTinyInteger('rating')->nullable();
            $t->string('note', 500)->nullable();
        });
        Schema::create('support_messages', function (B $t) {
            $t->id();
            $t->foreignId('chat_id')->constrained('support_chats');
            $t->foreignId('case_id')->nullable()->constrained('support_cases');
            $t->string('side', 8);
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('kind', 8);
            $t->text('body')->nullable();
            $t->char('file_id', 36)->nullable()->unique();
            $t->unsignedSmallInteger('seconds')->nullable();
            $t->char('key', 36)->nullable();
            $t->dateTime('created_at');
            $t->unique(['chat_id', 'key']);
            $t->index(['chat_id', 'id']);
        });
        Schema::create('support_presence', function (B $t) {
            $t->foreignId('user_id')->primary()->constrained('users');
            $t->dateTime('seen_at');
        });
        // A guest has no account, so a file may have no officer.
        Schema::table('private_files', fn (B $t) => $t->unsignedBigInteger('officer')->nullable()->change());
    }

    public function down(): void
    {
        foreach (['support_presence', 'support_messages', 'support_cases', 'support_chats'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
