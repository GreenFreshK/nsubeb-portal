<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
public function up():void{
Schema::create('org_edges',function(B $t){$t->string('parent',80);$t->string('child',80);$t->boolean('active')->default(true);$t->primary(['parent','child']);});
foreach(['hq'=>['department','unit','lgea'],'department'=>['unit'],'unit'=>['unit'],'lgea'=>['unit','school']] as $parent=>$children)foreach($children as $child)DB::table('org_edges')->insert(compact('parent','child'));
Schema::table('units',function(B $t){$t->string('responsibility')->nullable();$t->unsignedInteger('position')->default(0);});
Schema::table('unit_history',fn(B $t)=>$t->json('details')->nullable());
Schema::create('scope_rules',function(B $t){
$t->id();$t->foreignId('unit_id')->constrained();$t->string('policy',60);$t->integer('amount')->nullable();$t->boolean('locked');$t->date('effective');$t->foreignId('officer')->constrained('users');$t->timestamps();$t->index(['policy','unit_id','effective']);});
}};
