<?php

namespace App\Providers;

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
        // Agenda pública: lectura moderada y muy pocas escrituras por IP
        \Illuminate\Support\Facades\RateLimiter::for('public-read', fn ($r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(90)->by($r->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('public-write', fn ($r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by($r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perDay(30)->by($r->ip()),
        ]);
        //
    }
}
