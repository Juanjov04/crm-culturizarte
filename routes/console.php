<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Seguridad y mantenimiento: cada día se borran los accesos de la app ya vencidos
// (SANCTUM_EXPIRATION) y los enlaces de recuperación de contraseña caducados.
// En producción requiere ejecutar "php artisan schedule:run" cada minuto (cron).
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->daily();
