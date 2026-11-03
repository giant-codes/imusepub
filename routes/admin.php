<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminContentController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminModerationController;
use App\Http\Controllers\AdminTopicsController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminUsersController;
use App\Http\Controllers\AdminOperationsController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [AdminAuthController::class, 'loginForm'])->name('login');
    Route::post('login', [AdminAuthController::class, 'login'])->middleware('throttle:8,1')->name('login.submit');
    Route::get('forgot', [AdminAuthController::class, 'forgotForm'])->middleware('throttle:6,1')->name('password.forgot');
    Route::post('forgot', [AdminAuthController::class, 'forgot'])->middleware('throttle:6,1')->name('password.forgot.submit');
    Route::get('reset', [AdminAuthController::class, 'resetForm'])->name('password.reset');
    Route::post('reset', [AdminAuthController::class, 'reset'])->middleware('throttle:6,1')->name('password.reset.submit');

    Route::middleware('admin.auth')->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('search', [AdminOperationsController::class, 'search'])->name('search');
        Route::get('audit', [AdminOperationsController::class, 'audit'])->name('audit');
        Route::get('reports', [AdminOperationsController::class, 'contentReports'])->name('reports.index');
        Route::post('reports/{report}/resolve', [AdminOperationsController::class, 'resolveContentReport'])->whereNumber('report')->name('reports.resolve');
        Route::get('messages', [AdminOperationsController::class, 'messages'])->name('messages.index');
        Route::get('messages/{conversation}', [AdminOperationsController::class, 'showConversation'])->whereNumber('conversation')->name('messages.show');
        Route::post('messages/{conversation}/reply', [AdminOperationsController::class, 'reply'])->whereNumber('conversation')->name('messages.reply');
        Route::post('message-reports/{report}/resolve', [AdminOperationsController::class, 'resolveReport'])->whereNumber('report')->name('messages.report.resolve');
        Route::post('logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::get('password', [AdminAuthController::class, 'passwordForm'])->name('password.change');
        Route::post('password', [AdminAuthController::class, 'passwordUpdate'])->name('password.update');
        Route::get('users', [AdminUsersController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [AdminUsersController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::post('users/{user}', [AdminUsersController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::post('users/{user}/note', [AdminUsersController::class, 'note'])->whereNumber('user')->name('users.note');
        Route::post('users/{user}/verification/reset', [AdminUsersController::class, 'resetVerification'])->whereNumber('user')->name('users.verification.reset');
        Route::post('users/{user}/verification/resend', [AdminUsersController::class, 'resendVerification'])->whereNumber('user')->name('users.verification.resend');
        Route::post('users/{user}/sessions/revoke', [AdminUsersController::class, 'revokeSessions'])->whereNumber('user')->name('users.sessions.revoke');
        Route::get('moderation', [AdminModerationController::class, 'index'])->name('moderation.index');
        Route::get('moderation/{submission}', [AdminModerationController::class, 'show'])->whereNumber('submission')->name('moderation.show');
        Route::post('moderation/{submission}/approve', [AdminModerationController::class, 'approve'])->whereNumber('submission')->name('moderation.approve');
        Route::post('moderation/{submission}/decline', [AdminModerationController::class, 'decline'])->whereNumber('submission')->name('moderation.decline');
        Route::get('content', [AdminContentController::class, 'index'])->name('content.index');
        Route::get('content/create', [AdminContentController::class, 'create'])->name('content.create');
        Route::post('content/create', [AdminContentController::class, 'store'])->name('content.store');
        Route::get('content/{type}/{id}', [AdminContentController::class, 'edit'])->whereIn('type', ['question', 'answer', 'comment'])->whereNumber('id')->name('content.edit');
        Route::post('content/{type}/{id}', [AdminContentController::class, 'update'])->whereIn('type', ['question', 'answer', 'comment'])->whereNumber('id')->name('content.update');
        Route::post('content/{type}/{id}/likes', [AdminContentController::class, 'adjustLikes'])->whereIn('type', ['question', 'answer', 'comment'])->whereNumber('id')->name('content.likes');
        Route::get('topics', [AdminTopicsController::class, 'index'])->name('topics.index');
        Route::post('topics', [AdminTopicsController::class, 'store'])->name('topics.store');
        Route::post('topics/{topic}', [AdminTopicsController::class, 'update'])->whereNumber('topic')->name('topics.update');
        Route::get('seo', [AdminSettingsController::class, 'seo'])->name('seo.index');
        Route::post('seo', [AdminSettingsController::class, 'updateSeo'])->name('seo.update');
        Route::get('settings/email', [AdminSettingsController::class, 'email'])->name('email.index');
        Route::post('settings/email', [AdminSettingsController::class, 'updateEmail'])->name('email.update');
        Route::post('settings/email/test', [AdminSettingsController::class, 'testEmail'])->middleware('throttle:5,1')->name('email.test');
        Route::get('settings/activity', [AdminSettingsController::class, 'activity'])->name('activity.index');
        Route::post('settings/activity', [AdminSettingsController::class, 'updateActivity'])->name('activity.update');
    });
});
