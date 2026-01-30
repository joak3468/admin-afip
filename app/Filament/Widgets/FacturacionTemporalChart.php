<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDateRange;
use App\Models\{Invoice, PaymentAllocation};
use Filament\Forms\Components\Select;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class FacturacionTemporalChart extends ChartWidget
{
    use HasDateRange;

    protected static ?string $heading = 'Facturación vs Cobrado (mensual)';
    protected int|string|array $columnSpan = 'full';

    protected function getFormSchema(): array
    {
        return array_merge($this->dateRangeSchema(), [
            Select::make('bucket')->label('Agrupar por')->options([
                'month' => 'Mes',
                'week'  => 'Semana',
            ])->default('month'),
        ]);
    }

    protected function getData(): array
    {
        $data   = $this->filterFormData ?? [];
        $bucket = $data['bucket'] ?? 'month';
        $fmt    = $bucket === 'week' ? '%x-W%v' : '%Y-%m';

        $inv = Invoice::query()
            ->where('status', '!=', \App\Models\Invoice::STATUS_ANULADA)
            ->when(!empty($data['from']),  fn($q) => $q->whereDate('issued_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn($q) => $q->whereDate('issued_at', '<=', $data['until']))
            ->selectRaw("DATE_FORMAT(issued_at, '{$fmt}') as b, SUM(total_amount) as total")
            ->groupBy('b')->orderBy('b')
            ->pluck('total', 'b')->all();

        $cob = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->when(!empty($data['from']),  fn($q) => $q->whereDate('payments.paid_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn($q) => $q->whereDate('payments.paid_at', '<=', $data['until']))
            ->selectRaw("DATE_FORMAT(payments.paid_at, '{$fmt}') as b, SUM(payment_allocations.amount) as total")
            ->groupBy('b')->orderBy('b')
            ->pluck('total', 'b')->all();

        $labels = array_values(array_unique(array_merge(array_keys($inv), array_keys($cob))));
        sort($labels);

        return [
            'datasets' => [
                ['label' => 'Facturado', 'data' => array_map(fn($k) => (float)($inv[$k] ?? 0), $labels)],
                ['label' => 'Cobrado',   'data' => array_map(fn($k) => (float)($cob[$k] ?? 0), $labels)],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
