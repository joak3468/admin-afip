<?php

namespace App\Console\Commands;

use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RRule\RRule;

class GenerateRecurringServices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:generate-recurring-services';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Genera servicios recurrentes automáticamente para la semana actual';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = Carbon::now(config('app.timezone'));
        $weekStart = $now->copy()->startOfWeek();
        $weekEnd = $now->copy()->endOfWeek();

        // Buscar todos los servicios maestros recurrentes (tienen recurrence_rule pero no parent_series_id)
        $masterServices = Service::with('serviceTypes')
            ->whereNotNull('recurrence_rule')
            ->whereNull('parent_series_id')
            ->whereNotNull('scheduled_at')
            ->get();

        $totalGenerated = 0;

        foreach ($masterServices as $master) {
            try {
                // Determinar desde cuándo usar la regla actual
                // Si se modificó la recurrencia, usar desde recurrence_updated_at
                // Si no, usar desde scheduled_at original
                $ruleStartDate = $master->recurrence_updated_at 
                    ? Carbon::parse($master->recurrence_updated_at)->timezone(config('app.timezone'))
                    : Carbon::parse($master->scheduled_at)->timezone(config('app.timezone'));

                // No generar servicios anteriores a la fecha de inicio de la regla
                $effectiveWeekStart = $weekStart->gt($ruleStartDate) ? $weekStart : $ruleStartDate->copy()->startOfWeek();
                
                if ($effectiveWeekStart->gt($weekEnd)) {
                    // La semana de inicio está en el futuro, no generar nada
                    continue;
                }

                // Construir RRule
                // Si se modificó la recurrencia, usar la fecha de modificación como dtstart para la nueva regla
                // Si no, usar la fecha original
                $dtstartDate = $master->recurrence_updated_at 
                    ? $master->recurrence_updated_at->copy()->timezone(config('app.timezone'))
                    : $master->scheduled_at->copy()->timezone(config('app.timezone'));
                    
                $dtstartIso = $dtstartDate->format('Y-m-d\TH:i:sP');
                $rrule = new RRule($master->recurrence_rule, new \DateTime($dtstartIso));

                // Obtener ocurrencias para la semana actual
                $weekStartDt = new \DateTime($effectiveWeekStart->format('Y-m-d\TH:i:sP'));
                $weekEndDt = new \DateTime($weekEnd->format('Y-m-d\TH:i:sP'));
                $occurrences = $rrule->getOccurrencesBetween($weekStartDt, $weekEndDt, true);

                // Filtrar solo las que están después de ruleStartDate
                $validOccurrences = [];
                foreach ($occurrences as $occurrence) {
                    $occurrenceCarbon = Carbon::instance($occurrence)->timezone(config('app.timezone'));
                    // Solo generar si la ocurrencia es >= ruleStartDate y está en el futuro o esta semana
                    if ($occurrenceCarbon->gte($ruleStartDate) && $occurrenceCarbon->lte($weekEnd)) {
                        $validOccurrences[] = $occurrenceCarbon;
                    }
                }

                // Generar servicios para ocurrencias que no existen
                $generated = 0;
                foreach ($validOccurrences as $occurrenceDt) {
                    // Verificar si ya existe un servicio hijo para esta fecha
                    $exists = Service::where('parent_series_id', $master->id)
                        ->where('scheduled_at', $occurrenceDt->toDateTimeString())
                        ->exists();

                    if (!$exists) {
                        DB::transaction(function () use ($master, $occurrenceDt, &$generated) {
                            $child = new Service();
                            $child->fill([
                                'client_id'        => $master->client_id,
                                'location_id'      => $master->location_id,
                                'technician_id'    => $master->technician_id,
                                'title'            => $master->title,
                                'description'      => $master->description,
                                'scheduled_at'     => $occurrenceDt->toDateTimeString(),
                                'duration_minutes' => $master->duration_minutes,
                                'status'           => Service::STATUS_PROGRAMADO,
                                'recurrence_rule'  => null,
                                'parent_series_id' => $master->id,
                            ]);
                            $child->save();

                            // Sincronizar tipos de servicio
                            if ($master->serviceTypes->isNotEmpty()) {
                                $child->serviceTypes()->sync($master->serviceTypes->pluck('id')->all());
                            }

                            $generated++;
                        });
                    }
                }

                if ($generated > 0) {
                    $this->info("Servicio #{$master->id}: Generados {$generated} servicios para esta semana");
                    $totalGenerated += $generated;
                }
            } catch (\Exception $e) {
                $this->error("Error procesando servicio #{$master->id}: " . $e->getMessage());
                continue;
            }
        }

        $this->info("Total de servicios generados: {$totalGenerated}");
        return self::SUCCESS;
    }
}
