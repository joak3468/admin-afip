<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDateRange;
use App\Models\{Invoice, PaymentAllocation, Service};
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class MetricsOverview extends BaseWidget
{
    use HasDateRange;

    protected ?string $heading = 'Resumen';
    protected int|string|array $columnSpan = 'full';

    protected function getFormSchema(): array
    {
        return $this->dateRangeSchema();
    }

    protected function getStats(): array
    {
        $data = $this->filterFormData ?? [];

        $facturado = (float) Invoice::query()
            ->where('status', '!=', Invoice::STATUS_ANULADA)
            ->when(!empty($data['from']), fn ($q) => $q->whereDate('issued_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn ($q) => $q->whereDate('issued_at', '<=', $data['until']))
            ->sum('total_amount');

        $cobrado = (float) PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->when(!empty($data['from']), fn ($q) => $q->whereDate('payments.paid_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn ($q) => $q->whereDate('payments.paid_at', '<=', $data['until']))
            ->sum('payment_allocations.amount');

        $allocsSub = DB::table('payment_allocations')
            ->select('invoice_id', DB::raw('SUM(amount) as paid'))
            ->groupBy('invoice_id');

        $pendienteGlobal = (float) (DB::table('invoices as i')
            ->leftJoinSub($allocsSub, 'pa', 'pa.invoice_id', '=', 'i.id')
            ->where('i.status', '!=', Invoice::STATUS_ANULADA)
            ->selectRaw('SUM(GREATEST(COALESCE(i.total_amount,0) - COALESCE(pa.paid,0), 0)) as pendiente')
            ->value('pendiente') ?? 0.0);

        $facturasConSaldo = (int) (DB::table('invoices as i')
            ->leftJoinSub($allocsSub, 'pa', 'pa.invoice_id', '=', 'i.id')
            ->where('i.status', '!=', Invoice::STATUS_ANULADA)
            ->selectRaw('SUM(CASE WHEN (COALESCE(i.total_amount,0) - COALESCE(pa.paid,0)) > 0.0001 THEN 1 ELSE 0 END) as cnt')
            ->value('cnt') ?? 0);

        $serviciosRealizados = (int) \App\Models\Service::query()
            ->where('status', \App\Models\Service::STATUS_REALIZADO)
            ->when(!empty($data['from']), fn ($q) => $q->whereDate('scheduled_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn ($q) => $q->whereDate('scheduled_at', '<=', $data['until']))
            ->count();

        $dso = (int) (DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.id', '=', 'pa.payment_id')
            ->join('invoices as i', 'i.id', '=', 'pa.invoice_id')
            ->when(!empty($data['from']), fn ($q) => $q->whereDate('p.paid_at', '>=', $data['from']))
            ->when(!empty($data['until']), fn ($q) => $q->whereDate('p.paid_at', '<=', $data['until']))
            ->selectRaw('AVG(DATEDIFF(p.paid_at, i.issued_at)) as avg_days')
            ->value('avg_days') ?? 0);

        $money = fn ($n) => 'ARS $ ' . number_format(max($n, 0), 2, ',', '.');

        return [
            Stat::make('Facturado (rango)', $money($facturado))->icon('heroicon-o-banknotes'),
            Stat::make('Cobrado (rango)', $money($cobrado))->icon('heroicon-o-credit-card'),
            Stat::make('Pendiente (global)', $money($pendienteGlobal))
                ->description("Facturas con saldo: {$facturasConSaldo}")
                ->color($pendienteGlobal > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-exclamation-triangle'),
            Stat::make('Servicios realizados (rango)', (string) $serviciosRealizados)->icon('heroicon-o-briefcase'),
            Stat::make('DSO (promedio días)', (string) max($dso, 0))->icon('heroicon-o-clock'),
        ];
    }
}
