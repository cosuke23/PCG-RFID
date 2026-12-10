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
        // Card checks and kiosk taps return a person's name and photo for any UID, so cap how fast
        // one account can send them. A real reader needs about 2 seconds per tap (~30 a minute).
        RateLimiter::for('card-scan', fn (Request $request) => Limit::perMinute(self::CARD_SCANS_PER_MINUTE)
            ->by('card-scan:'.($request->user()?->id ?? $request->ip()))
            ->response(fn () => response()->json(['message' => 'Too many card taps. Wait a minute, then tap again.'], 429)));
    }

    /** Taps per minute allowed for one account on Verify and the attendance kiosk. */
    const CARD_SCANS_PER_MINUTE = 60;
}
