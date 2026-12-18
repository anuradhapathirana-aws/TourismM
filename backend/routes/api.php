<?php

use App\Http\Controllers\Api\V1\ActivityController;
use App\Http\Controllers\Api\V1\BookletController;
use App\Http\Controllers\Api\V1\CityController;
use App\Http\Controllers\Api\V1\DestinationController;
use App\Http\Controllers\Api\V1\JourneyRequestController;
use App\Http\Controllers\Api\V1\PlaceTypeController;
use App\Http\Controllers\Api\V1\ThemeController;
use App\Http\Controllers\Api\V1\TourCategoryController;
use App\Http\Controllers\Api\V1\TourController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

/*
| Public API for the React website. Prefix: /api/v1 (bootstrap/app.php). Read-only except POST /journey-requests.
| Rate limited by the "public-api" limiter (60 req/min per IP). Only published / active data.
*/
Route::get('themes', [ThemeController::class, 'index']);
Route::get('activities', [ActivityController::class, 'index']);
Route::get('place-types', [PlaceTypeController::class, 'index']);
Route::get('tour-categories', [TourCategoryController::class, 'index']);

Route::get('tours', [TourController::class, 'index']);
Route::get('tours/{slug}', [TourController::class, 'show'])->where('slug', '[a-z0-9-]+');

Route::get('cities', [CityController::class, 'index']);
Route::get('cities/{slug}', [CityController::class, 'show'])->where('slug', '[a-z0-9-]+');

Route::get('destinations', [DestinationController::class, 'index']);
Route::get('destinations/{slug}', [DestinationController::class, 'show'])->where('slug', '[a-z0-9-]+');

/*
| A guest's private journey booklet (website /booklet/:token). Never cached or indexed (NoIndex sends no-store),
| own rate limit so tokens cannot be guessed by brute force. Drafts open only with a signed admin preview link.
*/
Route::get('booklets/{token}', [BookletController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{20,64}')
    ->middleware(['throttle:booklets', NoIndex::class])
    ->name('booklets.show');
Route::get('booklets/{token}/pdf', [BookletController::class, 'pdf'])
    ->where('token', '[A-Za-z0-9]{20,64}')
    ->middleware(['throttle:booklets', NoIndex::class])
    ->name('booklets.pdf');

/*
| The only write endpoint: "Build your own journey" requests from the website.
| Extra per-IP limit (config/inquiries.php → rate_limit) on top of the general API limit.
*/
Route::post('journey-requests', [JourneyRequestController::class, 'store'])->middleware('throttle:journey-requests');
