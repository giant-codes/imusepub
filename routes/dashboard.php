<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\MessagingController;
use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

// Loaded by web.php within auth, member.verified, and member.session middleware.
Route::get('/feed', [DashboardController::class, 'feed']);
Route::get('/feed_home', [DashboardController::class, 'feed']);
Route::post('/feed', [TelegramController::class, 'react']);
Route::get('/feed_poll', [DashboardController::class, 'poll'])->name('feed.poll');
Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
Route::post('/settings/email-preferences', [SettingsController::class, 'emailPreferences'])->name('settings.email-preferences');
Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
Route::get('/notifications_poll', [NotificationController::class, 'poll'])->name('notifications.poll');
Route::post('/notifications_poll', [NotificationController::class, 'markRead'])->name('notifications.read');
Route::get('/messages', [MessagingController::class, 'index'])->name('messages');
Route::get('/messages/start', [MessagingController::class, 'startForm'])->name('messages.start');
Route::post('/messages/start', [MessagingController::class, 'start'])->middleware(['throttle:20,1', 'member.writable']);
Route::get('/messages/{conversation}', [MessagingController::class, 'show'])->whereNumber('conversation')->name('messages.show');
Route::post('/messages/{conversation}', [MessagingController::class, 'send'])->whereNumber('conversation')->middleware(['throttle:30,1', 'member.writable']);
Route::post('/messages/{conversation}/block/{user}', [MessagingController::class, 'block'])->whereNumber('conversation')->whereNumber('user');
Route::post('/messages/{conversation}/mute', [MessagingController::class, 'mute'])->whereNumber('conversation');
Route::post('/messages/{conversation}/hide', [MessagingController::class, 'hide'])->whereNumber('conversation');
Route::post('/messages/{conversation}/report', [MessagingController::class, 'report'])->whereNumber('conversation')->middleware('throttle:10,1');
