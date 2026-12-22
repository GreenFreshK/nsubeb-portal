<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
public function up():void{
Schema::table('registry_views',fn(B $t)=>$t->json('presentation')->nullable());
Schema::create('report_presets',function(B $t){
$t->id();$t->foreignId('user_id')->constrained();$t->string('kind',20);$t->string('name',100);$t->json('filters');$t->unique(['user_id','kind','name']);});
}};
