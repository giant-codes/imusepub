<?php

use App\Http\Controllers\IdeaController;
use App\Http\Controllers\QuestionController;
use Illuminate\Support\Facades\Route;

// Loaded by web.php inside the authenticated, verified member middleware group.
Route::get('/questions', [QuestionController::class, 'index'])->name('questions.index');
Route::get('/question_view', [QuestionController::class, 'show']);
Route::get('/question_edit', [QuestionController::class, 'edit']);
Route::get('/answer_edit', [QuestionController::class, 'answerEdit']);
Route::post('/questions_post', [QuestionController::class, 'store'])->middleware('member.writable');
Route::post('/question_update', [QuestionController::class, 'update'])->middleware('member.writable');
Route::post('/answers_post', [QuestionController::class, 'answer'])->middleware('member.writable');
Route::post('/answer_update', [QuestionController::class, 'updateAnswer'])->middleware('member.writable');
Route::post('/questions_follow', [QuestionController::class, 'follow'])->middleware('member.writable');
Route::post('/questions_unfollow', [QuestionController::class, 'unfollow'])->middleware('member.writable');
Route::get('/feed_questions_more', [QuestionController::class, 'suggestions']);

Route::get('/trading_ideas', [IdeaController::class, 'index'])->name('ideas.index');
Route::get('/trading_idea_view', [IdeaController::class, 'show']);
Route::get('/idea_edit', [IdeaController::class, 'edit']);
Route::get('/idea_comment_edit', [IdeaController::class, 'commentEdit']);
Route::post('/trading_ideas_post', [IdeaController::class, 'store'])->middleware('member.writable');
Route::post('/idea_update', [IdeaController::class, 'update'])->middleware('member.writable');
Route::post('/ideas_follow', [IdeaController::class, 'follow'])->middleware('member.writable');
Route::post('/ideas_unfollow', [IdeaController::class, 'unfollow'])->middleware('member.writable');
Route::post('/trading_ideas_like', [IdeaController::class, 'like'])->middleware('member.writable');
Route::post('/trading_ideas_comment', [IdeaController::class, 'comment'])->middleware('member.writable');
Route::post('/idea_comment_update', [IdeaController::class, 'updateComment'])->middleware('member.writable');
Route::get('/trading_ideas_comments', [IdeaController::class, 'comments']);
Route::get('/trading_ideas_feed', [IdeaController::class, 'feed']);
Route::post('/trading_ideas_media_upload', [IdeaController::class, 'upload'])->middleware('throttle:30,1');
