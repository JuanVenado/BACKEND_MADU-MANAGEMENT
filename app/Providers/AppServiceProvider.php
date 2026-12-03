<?php

namespace App\Providers;

use App\Models\Sesion;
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
        Sanctum::usePersonalAccessTokenModel(Sesion::class);
        Sanctum::authenticateAccessTokensUsing(Sesion::continuar(...));
    }
}
