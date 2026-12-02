<?php

declare(strict_types=1);

use App\Http\Controllers\RedirectLegacyAppUrlController;
use App\Http\Controllers\StopImpersonationController;
use Illuminate\Support\Facades\Route;

// The panel lives at the site root. The old /app prefix stays alive as a permanent redirect, so
// bookmarks and the links inside stored notifications and emails keep working.
Route::get('/app/{path?}', RedirectLegacyAppUrlController::class)->where('path', '.*');

// D-47: POST only (CSRF protected). Starting an impersonation is a Filament action, not a URL.
Route::post('/impersonation/leave', StopImpersonationController::class)->middleware('auth')->name('impersonation.leave');
