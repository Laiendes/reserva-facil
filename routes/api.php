<?php

use App\Http\Controllers\Api\AuthController;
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
    // register and login are the only public business operations (login is added by US-02).
    Route::post('register', [AuthController::class, 'register']);
});

// Authenticated routes (Sanctum bearer token).
Route::middleware('auth:sanctum')->group(function (): void {
    // logout, spaces (read), availability, reservations ... added by the user stories.

    // Administrator-only routes.
    Route::middleware('admin')->group(function (): void {
        // spaces (write), admin reservations ... added by the user stories.
    });
});
