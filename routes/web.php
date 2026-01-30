<?php

use Illuminate\Support\Facades\Route;

use Illuminate\Support\Fluent;
use Carbon\Carbon;
use App\Services\InvoicePdfService;
use App\Http\Controllers\CalendarController;

Route::middleware(['web','auth'])
    ->prefix('admin')
    ->group(function () {
        Route::get('calendar/events', [CalendarController::class, 'events'])
            ->name('calendar.events');

        Route::put('calendar/event/{service}', [CalendarController::class, 'updateEvent'])
            ->name('calendar.event.update');

        Route::get('calendar/occurrence', [\App\Http\Controllers\OccurrenceController::class, 'show'])
            ->name('calendar.occurrence.show');
    });

Route::middleware(['web','auth'])
    ->prefix('operation')
    ->group(function () {
        Route::get('calendar/events', [CalendarController::class, 'events'])
            ->name('operation.calendar.events');
    });



