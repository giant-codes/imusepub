<?php

use App\Http\Controllers\AdminAdvertisementsController as Ads;
use App\Http\Controllers\AnswerLinkController;
use App\Http\Controllers\CommentLinkController;
use App\Http\Controllers\GuideController as G;
use App\Http\Controllers\PagesController as P;
use App\Http\Controllers\PayloadController;
use App\Http\Controllers\QaInteractionController as I;
use App\Http\Controllers\QuesviController as Q;
use Illuminate\Support\Facades\Route;

// Publisher pages. Registered before the root-level {slug} catch-all in web.php so they win.
Route::get('about', [P::class, 'about'])->name('about');
Route::get('editorial-policy', [P::class, 'editorialPolicy'])->name('editorial');
Route::get('corrections', [P::class, 'corrections'])->name('corrections');
Route::get('contact', [P::class, 'contact'])->name('contact');
Route::get('how-verification-works', [P::class, 'howVerificationWorks'])->name('verification.policy');
Route::get('privacy', [P::class, 'privacy'])->name('privacy');
Route::get('terms', [P::class, 'terms'])->name('terms');

// Guides. Also above the {slug} catch-all: `/guides` must not be read as a thread slug.
Route::get('guides', [G::class, 'index'])->name('guides.index');
Route::get('guides/{slug}', [G::class, 'show'])->where('slug', '[A-Za-z0-9\-]+')->name('guides.show');

// Public media delivery only serves active creatives referenced by an enabled placement.
// Variants: gif (the uploaded original), webp (animated, lighter), still (reduced motion) and
// the admin fallback. A missing variant simply falls through in the browser.
Route::get('marketplace-ad-media/{publicId}/{variant}', [Ads::class, 'publicMedia'])
    ->whereUuid('publicId')->whereIn('variant', ['gif', 'webp', 'still', 'fallback'])->name('marketplace-ads.media');

Route::get('discover', fn () => redirect(auth()->check() ? app_url('dashboard') : app_url(), 301))->name('discover.legacy');
Route::get('my-feed', fn () => redirect(app_url('dashboard'), 301))->name('feed.legacy');
Route::get('search', [Q::class, 'index'])->middleware('throttle:60,1')->name('search');
Route::get('topics', [Q::class, 'topics'])->name('topics');
Route::get('topics/{slug}', [Q::class, 'topic'])->name('topics.show');
Route::get('communities', fn () => abort(404))->name('communities.removed');
Route::get('q/{id}/{slug?}', [Q::class, 'show'])->whereNumber('id')->name('questions.public');
Route::get('people', [Q::class, 'peopleDirectory'])->name('people.index');
Route::get('user/{username}', [Q::class, 'userByName'])->name('user.show');
Route::get('people/imported/{id}', [Q::class, 'importedAuthor'])->whereNumber('id')->name('people.imported');
Route::get('people/{id}', [Q::class, 'author'])->whereNumber('id')->name('people.show');
Route::get('answers/{id}/comments', [I::class, 'comments'])->whereNumber('id')->name('answers.comments');
Route::get('answers/{id}', AnswerLinkController::class)->whereNumber('id')->name('answers.link');
// Payloads the layout used to inline: fetched by the popup and ad scripts instead.
Route::get('api/activity-popup.json', [PayloadController::class, 'activityPopup'])->middleware('throttle:payloads')->name('activity.popup.json');
Route::get('api/ad-rotations.json', [PayloadController::class, 'adRotations'])->middleware('throttle:payloads')->name('ads.rotations.json');
Route::get('comments/{id}', CommentLinkController::class)->whereNumber('id')->name('comments.link');
Route::get('sitemap.xml', [Q::class, 'sitemap']);
Route::get('sitemap-main.xml', [Q::class, 'sitemapMain']);
Route::get('sitemap-users.xml', [Q::class, 'sitemapUsers']);
Route::get('sitemap-replies-{chunk}.xml', [Q::class, 'sitemapReplies'])->whereNumber('chunk');
Route::middleware(['auth', 'member.session', 'member.verified'])->group(function () {
    Route::post('questions/{id}/like', [I::class, 'questionLike'])->middleware(['throttle:90,1', 'member.writable'])->whereNumber('id');
    Route::post('topics/{id}/follow', [I::class, 'topicFollow'])->middleware(['throttle:90,1', 'member.writable'])->whereNumber('id');
    Route::post('people/{id}/follow', [I::class, 'authorFollow'])->middleware(['throttle:90,1', 'member.writable'])->whereNumber('id');
    Route::post('answers/{id}/like', [I::class, 'answerLike'])->middleware(['throttle:90,1', 'member.writable'])->whereNumber('id');
    Route::post('comments/{id}/like', [I::class, 'commentLike'])->middleware(['throttle:90,1', 'member.writable'])->whereNumber('id');
    Route::post('answers/{id}/comments', [I::class, 'comment'])->middleware(['throttle:30,1', 'member.writable'])->whereNumber('id');
    Route::post('comments/{id}/edit', [I::class, 'editComment'])->middleware(['throttle:30,1', 'member.writable'])->whereNumber('id');
    // "Still working?" — 10 confirmations per user per hour.
    Route::post('q/{id}/verify', [I::class, 'verify'])->middleware(['throttle:10,60', 'member.writable'])->whereNumber('id')->name('questions.verify');
    // Share recording. No member middleware: guests may share too, we just cannot name them.
    Route::post('q/{id}/share', [I::class, 'share'])->middleware('throttle:120,1')->whereNumber('id')->name('questions.share');
});
