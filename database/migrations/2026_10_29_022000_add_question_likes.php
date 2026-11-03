<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{if(!Schema::hasTable('question_likes'))Schema::create('question_likes',function(Blueprint $t){$t->integer('user_id');$t->integer('question_id');$t->timestamp('created_at')->useCurrent();$t->primary(['user_id','question_id']);$t->index('question_id');$t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();$t->foreign('question_id')->references('id')->on('questions')->cascadeOnDelete();});}
 public function down():void{/* Retain member interactions. */}
};
