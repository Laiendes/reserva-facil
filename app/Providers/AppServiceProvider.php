<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Login throttle: per normalized e-mail + IP. Excess ends as the standard 429 (too_many_attempts).
        RateLimiter::for('login', function (Request $request): Limit {
            // Only a string is normalized; arrays/objects are never cast (they reach LoginRequest and get 422).
            $input = $request->input('email');
            $email = is_string($input) ? mb_strtolower(trim($input)) : '';

            return new Limit(
                $email.'|'.$request->ip(),
                config('reservafacil.login_throttle.max_attempts'),
                config('reservafacil.login_throttle.decay_seconds'),
            );
        });
    }
}
