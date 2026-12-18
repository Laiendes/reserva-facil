<?php

use App\Http\Controllers\Api\AdminReservationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\SpaceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| bootstrap/app.php already applies the /api prefix: never repeat it here (it would
| produce /api/api/...). Numeric route parameters use whereNumber, and there is no implicit
| route-model binding: Controllers receive ids and the Services/Repositories load the data.
| Framework auxiliary routes (/up, Sanctum, L5-Swagger) are not business operations.
|
*/

// Public routes (no authentication).
Route::group([], function (): void {
    // register and login are the only public business operations .
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
});

// Authenticated routes (Sanctum bearer token).
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('reservations', [ReservationController::class, 'index']);
    Route::post('reservations', [ReservationController::class, 'store']);
    Route::get('reservations/{reservation}', [ReservationController::class, 'show'])->whereNumber('reservation');
    Route::patch('reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->whereNumber('reservation');
    Route::get('spaces', [SpaceController::class, 'index']);
    Route::get('spaces/{space}', [SpaceController::class, 'show'])->whereNumber('space');
    Route::get('spaces/{space}/availability', [AvailabilityController::class, 'show'])->whereNumber('space');
    // reservations (read/cancel) ... added by the user stories.

    // Administrator-only routes.
    Route::middleware('admin')->group(function (): void {
        Route::post('spaces', [SpaceController::class, 'store']);
        // Numeric segment only; the bigint range is validated by RouteId before the int conversion (404 otherwise).
        Route::patch('spaces/{space}', [SpaceController::class, 'update'])->whereNumber('space');
        Route::get('admin/reservations', [AdminReservationController::class, 'index']);
    });
});
