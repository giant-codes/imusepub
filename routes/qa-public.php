<?php

use App\Http\Controllers\AttachmentController;
use Illuminate\Support\Facades\Route;

Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->whereUuid('attachment')->name('qa.attachment');
