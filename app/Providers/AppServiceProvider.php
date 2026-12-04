<?php

namespace App\Providers;

use App\Models\Sesion;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(30)->by('login-ip:'.$request->ip()),
        ]);

        Sanctum::usePersonalAccessTokenModel(Sesion::class);
        Sanctum::authenticateAccessTokensUsing(Sesion::continuar(...));
    }
}
