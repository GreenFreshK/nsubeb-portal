<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
public function up():void{
Schema::table('import_batches',function(B $t){
$t->string('state',20)->default('preview')->index();$t->unsignedInteger('progress')->default(0);$t->unsignedInteger('failures')->default(0);$t->string('message')->nullable();$t->timestamp('expires_at')->nullable();$t->unsignedInteger('attempts')->default(0);
});
DB::table('import_batches')->whereNotNull('completed')->update(['state'=>'completed','progress'=>DB::raw('count')]);
}};
