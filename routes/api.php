<?php

use App\Http\Controllers\PayloadController;
use Illuminate\Support\Facades\Route;

// Payloads that are fetched rather than inlined: small, cacheable, and identical for everyone.
Route::get('activity-popup.json', [PayloadController::class, 'activityPopup']);
Route::get('ad-rotations.json', [PayloadController::class, 'adRotations']);
