<?php

use App\Http\Controllers\CommunityController;
use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

Route::get('/communities/create', [CommunityController::class, 'create']);
Route::post('/communities/create', [CommunityController::class, 'store']);
Route::get('/communities/view', [CommunityController::class, 'show']);
Route::post('/communities/join', [CommunityController::class, 'join']);
Route::post('/communities/leave', [CommunityController::class, 'leave']);
Route::match(['get', 'post'], '/communities/connect_telegram', [TelegramController::class, 'connect']);
Route::match(['get', 'post'], '/communities/connect-telegram', [TelegramController::class, 'connect']);
Route::get('/communities/telegram_view', [TelegramController::class, 'channel']);
Route::post('/communities/follow', [TelegramController::class, 'follow']);
Route::post('/communities/unfollow', [TelegramController::class, 'unfollow']);
Route::post('/communities/react', [TelegramController::class, 'react']);
Route::post('/communities/history', [TelegramController::class, 'history'])->middleware('throttle:12,1');
Route::get('/communities/posts_poll', [TelegramController::class, 'poll']);
Route::get('/telegram_file', [TelegramController::class, 'download']);

require __DIR__.'/telegram-repairs.php';
