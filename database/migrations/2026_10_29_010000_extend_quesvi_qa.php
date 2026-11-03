<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  foreach(['questions','answers'] as $name){
   foreach(['audience','published_at','hidden_at'] as $column){if(!Schema::hasColumn($name,$column)){Schema::table($name,function(Blueprint $t)use($column){match($column){'audience'=>$t->string('audience',16)->default('members'),'published_at'=>$t->timestamp('published_at')->nullable(),default=>$t->timestamp('hidden_at')->nullable()};});}}
   DB::table($name)->whereNull('published_at')->update(['published_at'=>DB::raw('created_at')]);
   DB::statement('ALTER TABLE `'.$name.'` MODIFY `published_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
   $indexes=DB::select('SHOW INDEX FROM `'.$name.'` WHERE Key_name = ?',[$name.'_eligibility']);
   if(!$indexes)Schema::table($name,fn(Blueprint $t)=>$t->index(['audience','hidden_at','published_at','id'],$name.'_eligibility'));
  }
  if(!Schema::hasColumn('questions','featured_index'))Schema::table('questions',fn(Blueprint $t)=>$t->integer('featured_index')->nullable());
  if(!Schema::hasTable('topics'))Schema::create('topics',function(Blueprint $t){$t->integer('id',true);$t->string('name',80);$t->string('slug',90)->unique();});
  foreach(['Technology','Science','Education','Business','Careers','Finance','Health','Travel','Relationships','Arts','Lifestyle','Sports','History','Politics','General'] as $name)DB::table('topics')->insertOrIgnore(['name'=>$name,'slug'=>strtolower($name)]);
  if(!Schema::hasTable('question_topics'))Schema::create('question_topics',function(Blueprint $t){$t->integer('question_id');$t->integer('topic_id');$t->primary(['question_id','topic_id']);$t->index(['topic_id','question_id']);$t->foreign('question_id')->references('id')->on('questions')->cascadeOnDelete();$t->foreign('topic_id')->references('id')->on('topics')->cascadeOnDelete();});
  foreach(['topic_follows'=>['topic_id','topics'],'question_bookmarks'=>['question_id','questions'],'answer_likes'=>['answer_id','answers']] as $name=>[$key,$parent])if(!Schema::hasTable($name))Schema::create($name,function(Blueprint $t)use($key,$parent){$t->integer('user_id');$t->integer($key);$t->timestamp('created_at')->useCurrent();$t->primary(['user_id',$key]);$t->index($key);$t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();$t->foreign($key)->references('id')->on($parent)->cascadeOnDelete();});
  if(!Schema::hasTable('answer_comments'))Schema::create('answer_comments',function(Blueprint $t){$t->integer('id',true);$t->integer('answer_id');$t->integer('user_id');$t->integer('parent_id')->nullable();$t->text('body');$t->unsignedTinyInteger('depth')->default(0);$t->boolean('edited_once')->default(false);$t->timestamp('hidden_at')->nullable();$t->timestamp('created_at')->useCurrent();$t->index(['answer_id','parent_id','created_at','id']);$t->foreign('answer_id')->references('id')->on('answers')->cascadeOnDelete();$t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();$t->foreign('parent_id')->references('id')->on('answer_comments')->cascadeOnDelete();});
  if(!Schema::hasTable('comment_likes'))Schema::create('comment_likes',function(Blueprint $t){$t->integer('user_id');$t->integer('comment_id');$t->timestamp('created_at')->useCurrent();$t->primary(['user_id','comment_id']);$t->index('comment_id');$t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();$t->foreign('comment_id')->references('id')->on('answer_comments')->cascadeOnDelete();});
  foreach(['target_type','target_id'] as $col)if(!Schema::hasColumn('notifications',$col))Schema::table('notifications',function(Blueprint $t)use($col){$col==='target_type'?$t->string($col,20)->nullable():$t->integer($col)->nullable();});
 }
 public function down():void { /* Content-preserving release: recover code from checkpoint; retain additive schema. */ }
};
