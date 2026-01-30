<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Estadisticas extends Page
{
    protected static ?string $navigationIcon  = 'heroicon-o-chart-bar-square';
    protected static ?string $navigationLabel = 'Estadísticas';
    protected static ?string $title           = 'Estadísticas y Métricas';
    protected static ?string $navigationGroup = 'Reportes & Métricas';
    protected static ?int $navigationSort     = 1;
    protected static string $view             = 'filament.pages.estadisticas';

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Widgets\MetricsOverview::class,
            \App\Filament\Widgets\FacturacionTemporalChart::class,
            \App\Filament\Widgets\TopClientesChart::class,
            \App\Filament\Widgets\FacturasImpagasTable::class,
        ];
    }
}
