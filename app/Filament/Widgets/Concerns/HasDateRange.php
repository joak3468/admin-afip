<?php

namespace App\Filament\Widgets\Concerns;

use Filament\Forms\Components\DatePicker;

trait HasDateRange
{
    protected function dateRangeSchema(): array
    {
        return [
            DatePicker::make('from')->label('Desde')->native(false),
            DatePicker::make('until')->label('Hasta')->native(false),
        ];
    }

    protected function applyDateRange($query, array $data, string $column)
    {
        return $query
            ->when(!empty($data['from']),  fn($q) => $q->whereDate($column, '>=', $data['from']))
            ->when(!empty($data['until']), fn($q) => $q->whereDate($column, '<=', $data['until']));
    }
}
