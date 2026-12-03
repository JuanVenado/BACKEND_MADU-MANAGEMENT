<?php

use App\Models\Sesion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sesiones:depurar', function (): void {
    $ahora = now();
    $eliminadas = Sesion::query()->whereNot(fn (Builder $query) => $query->vigentes($ahora))->delete();

    $this->info("Sesiones vencidas eliminadas: {$eliminadas}");
})->purpose('Elimina los tokens de sesión vencidos');

Schedule::command('sesiones:depurar')->hourly();
