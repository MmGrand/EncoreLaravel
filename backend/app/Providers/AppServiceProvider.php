<?php

namespace App\Providers;

use App\Models\Quiz;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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
        Route::bind('guestQuiz', fn (string $id) => Quiz::query()
            ->where('is_published', true)
            ->where('publication_mode', Quiz::PUBLICATION_GUEST)
            ->findOrFail($id));

        RateLimiter::for('guest-play', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for(
            'audio-url',
            fn (Request $request) => Limit::perMinute(20)
                ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
        );
    }
}
