<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
public function up():void{
Schema::table('catalog',function(B $t){
$t->foreignId('scope_id')->nullable()->constrained('units');$t->string('section')->nullable();$t->string('help')->nullable();$t->json('choices')->nullable();$t->unsignedInteger('max_length')->nullable();
});
Schema::create('definition_versions',function(B $t){
$t->id();$t->foreignId('field_id')->constrained('catalog');$t->foreignId('officer')->constrained('users');$t->json('definition');$t->timestamps();});
Schema::create('print_versions',function(B $t){
$t->id();$t->string('code',64);$t->string('title');$t->foreignId('unit_id')->constrained();$t->foreignId('category')->constrained('catalog');$t->text('body');$t->string('event')->nullable();$t->foreignId('role_id')->nullable()->constrained();$t->unsignedInteger('delay')->default(0);$t->string('state');$t->foreignId('officer')->constrained('users');$t->timestamps();$t->index(['code','unit_id','state']);});
Schema::create('issued_forms',function(B $t){$t->id();$t->foreignId('version_id')->constrained('print_versions');$t->foreignId('unit_id')->constrained();$t->foreignId('officer')->constrained('users');$t->text('body');$t->timestamps();});
Schema::create('inbox',function(B $t){$t->id();$t->foreignId('version_id')->constrained('print_versions');$t->foreignId('unit_id')->constrained();$t->string('event_key');$t->text('body');$t->timestamp('available');$t->unique(['version_id','event_key','unit_id']);});
Schema::create('muted_events',function(B $t){$t->foreignId('user_id')->constrained();$t->string('event',50);$t->primary(['user_id','event']);});
}};
