<?php

use App\Http\Controllers\DraftController;
use App\Http\Controllers\ModerationController;
use Illuminate\Support\Facades\Route;

Route::get('/ask', [DraftController::class, 'ask'])->name('qa.ask');
Route::get('/answer/{question}', [DraftController::class, 'answer'])->whereNumber('question')->name('qa.answer');
Route::get('/drafts', [DraftController::class, 'index'])->name('qa.drafts');
Route::post('/drafts/submit', [DraftController::class, 'submit'])->middleware(['throttle:30,1', 'member.writable']);
Route::post('/drafts/uploads', [DraftController::class, 'upload'])->middleware(['throttle:30,1', 'member.writable']);
Route::get('/drafts/{draft}', [DraftController::class, 'edit'])->whereUuid('draft');
Route::get('/drafts/{draft}/preview', [DraftController::class, 'preview'])->whereUuid('draft');
Route::post('/drafts/{draft}/save', [DraftController::class, 'save'])->whereUuid('draft')->middleware(['throttle:30,1', 'member.writable']);
Route::post('/drafts/{draft}/publish', [DraftController::class, 'publish'])->whereUuid('draft')->middleware(['throttle:15,1', 'member.writable']);
Route::post('/drafts/{draft}/discard', [DraftController::class, 'discard'])->whereUuid('draft');
Route::get('/reports', [ModerationController::class, 'reportForm']);
Route::post('/reports', [ModerationController::class, 'report'])->middleware('throttle:10,1');
Route::get('/moderation', [ModerationController::class, 'index'])->name('qa.moderation');
Route::post('/moderation/reports/{report}/resolve', [ModerationController::class, 'resolve'])->whereNumber('report');
Route::get('/moderation/{type}/{id}', [ModerationController::class, 'show'])->whereIn('type', ['question', 'answer', 'comment'])->whereNumber('id');
Route::post('/moderation/{type}/{id}/state', [ModerationController::class, 'state'])->whereIn('type', ['question', 'answer', 'comment'])->whereNumber('id');
