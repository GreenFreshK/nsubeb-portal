<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

/* The assistant of the customer service chat: the answers it knows, the questions it got, and its place in a chat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_answers', function (B $t) {
            $t->id();
            $t->string('question', 200)->unique();
            $t->text('words')->nullable();
            $t->text('answer');
            $t->boolean('active')->default(true);
            $t->unsignedInteger('used')->default(0);
            $t->foreignId('officer')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('support_questions', function (B $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('support_cases')->cascadeOnDelete();
            $t->string('question', 500);
            $t->foreignId('answer_id')->nullable()->constrained('support_answers');
            $t->string('how', 8);
            $t->string('state', 8);
            $t->dateTime('created_at');
            $t->index(['how', 'state']);
        });
        Schema::table('support_chats', fn (B $t) => $t->unsignedBigInteger('bot_for')->default(0)->after('last_id'));
        Schema::table('support_messages', fn (B $t) => $t->text('extra')->nullable()->after('body'));
        Schema::table('support_cases', function (B $t) {
            $t->dateTime('handed_at')->nullable()->after('opened_at');
            $t->boolean('solved')->default(false)->after('closed_by');
        });
    }

    public function down(): void
    {
        Schema::table('support_cases', fn (B $t) => $t->dropColumn(['handed_at', 'solved']));
        Schema::table('support_messages', fn (B $t) => $t->dropColumn('extra'));
        Schema::table('support_chats', fn (B $t) => $t->dropColumn('bot_for'));
        Schema::dropIfExists('support_questions');
        Schema::dropIfExists('support_answers');
    }
};
