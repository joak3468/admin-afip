<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Actualizar estados de servicios cada 30 minutos
Schedule::command('app:update-service-statuses')->everyThirtyMinutes();

// Generar servicios recurrentes automáticamente diariamente
// Esto asegura que cuando entre en la semana correspondiente, se generen los servicios
Schedule::command('app:generate-recurring-services')->dailyAt('00:00');
