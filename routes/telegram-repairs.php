<?php

use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

Route::get('/communities/connection_status', [TelegramController::class, 'connectionStatus'])->name('telegram.connection-status');
