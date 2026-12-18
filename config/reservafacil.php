<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business timezone
    |--------------------------------------------------------------------------
    |
    | Calendar rules (same-day reservations, opening hours, availability by day)
    | are evaluated in this timezone. Instants are stored in UTC (app.timezone).
    |
    */

    'timezone' => 'America/Fortaleza',

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */

    'pagination' => [
        'default' => 15,
        'max' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Login rate limit
    |--------------------------------------------------------------------------
    |
    | Maximum attempts per decay window, keyed by e-mail and IP address.
    |
    */

    'login_throttle' => [
        'max_attempts' => 5,
        'decay_seconds' => 60,
    ],

];
