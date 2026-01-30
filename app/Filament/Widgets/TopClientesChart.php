<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDateRange;
use App\Models\{Invoice, Client};
use Filament\Widgets\ChartWidget;

class TopClientesChart extends ChartWidget
{
    use HasDateRange;

    protected static ?string $heading = 'Top clientes por facturación';
    protected int|string|array $columnSpan = 'full';

    protected function getFormSchema(): array
    {
        return $this->dateRangeSchema();
    }

    protected function getData(): array
    {
        $data = $this->filterFormData ?? [];

        $rows = Invoice::query()
            ->where('status', '!=', \App\Models\Invoice::STATUS_ANULADA)
            ->when(!empty($data['from']),  fn($q) => $q->whereDate('issued_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn($q) => $q->whereDate('issued_at', '<=', $data['until']))
            ->selectRaw('client_id, SUM(total_amount) as total')
            ->groupBy('client_id')->orderByDesc('total')->limit(10)->get();

        $labels = [];
        $values = [];
        foreach ($rows as $r) {
            $labels[] = optional(Client::find($r->client_id))->name ?? ('Cliente #' . $r->client_id);
            $values[] = (float) $r->total;
        }

        return [
            'datasets' => [
                ['label' => 'ARS', 'data' => $values],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
