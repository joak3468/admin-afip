<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDateRange;
use App\Models\Invoice;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class FacturasImpagasTable extends BaseWidget
{
    use HasDateRange;

    protected static ?string $heading = 'Facturas impagas';
    protected int|string|array $columnSpan = 'full';

    protected function getFormSchema(): array
    {
        return $this->dateRangeSchema();
    }

    protected function getTableQuery(): Builder
    {
        $data = $this->filterFormData ?? [];

        return Invoice::query()
            ->where('status', '!=', Invoice::STATUS_ANULADA)
            ->when(!empty($data['from']), fn ($q) => $q->whereDate('issued_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn ($q) => $q->whereDate('issued_at', '<=', $data['until']))
            ->withSum('allocations as paid_sum', 'amount')
            ->whereRaw('COALESCE(invoices.total_amount,0) > COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa WHERE pa.invoice_id = invoices.id), 0)');
    }

    protected function getTableColumns(): array
    {
        return [
            TextColumn::make('issued_at')->label('Emisión')->dateTime('Y-m-d')->sortable(),
            TextColumn::make('client.name')->label('Cliente')->searchable()->wrap(),
            TextColumn::make('location.address_text')->label('Direccion')->searchable()->wrap(),
            TextColumn::make('total_amount')->label('Total')->money('ars', true)->sortable(),
            TextColumn::make('paid_sum')->label('Pagado')->money('ars', true)->sortable(),
            TextColumn::make('saldo')
                ->label('Saldo')
                ->state(fn ($record) => (float) $record->total_amount - (float) ($record->paid_sum ?? 0))
                ->money('ars', true)
                ->sortable()
                ->color(fn ($state) => $state > 0 ? 'danger' : 'success'),
            TextColumn::make('due_at')->label('Vencimiento')->date('Y-m-d')->sortable(),
            TextColumn::make('dias_atraso')
                ->label('Días atraso')
                ->state(function ($record) {
                    if (!$record->due_at) return null;
                    return Carbon::parse($record->due_at)->isPast()
                        ? Carbon::parse($record->due_at)->diffInDays(Carbon::today())
                        : 0;
                })
                ->sortable()
                ->color(fn ($state) => $state > 30 ? 'danger' : ($state > 0 ? 'warning' : 'success')),
        ];
    }

    protected function isTablePaginationEnabled(): bool
    {
        return true;
    }
}