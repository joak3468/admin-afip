<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Service;
use Illuminate\Support\Carbon;


class UpdateServiceStatuses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update-service-statuses';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Actualiza el estado de los servicios: servicios programados de hoy que ya pasaron su horario se marcan como realizados, y servicios programados de días anteriores se marcan como vencidos.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = Carbon::now(config('app.timezone'));
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();
        
        // Servicios programados del día de hoy que ya pasaron su horario → realizados
        $realizadosCount = Service::where('status', Service::STATUS_PROGRAMADO)
            ->whereDate('scheduled_at', $todayStart->toDateString())
            ->where('scheduled_at', '<', $now)
            ->update(['status' => Service::STATUS_REALIZADO]);
        
        // Servicios programados de días anteriores → vencidos
        $vencidosCount = Service::where('status', Service::STATUS_PROGRAMADO)
            ->where('scheduled_at', '<', $todayStart)
            ->update(['status' => Service::STATUS_VENCIDO]);
        
        $this->info("Servicios actualizados:");
        $this->info("  - Marcados como realizados (de hoy): {$realizadosCount}");
        $this->info("  - Marcados como vencidos (días anteriores): {$vencidosCount}");
        
        return self::SUCCESS;
    }
}
