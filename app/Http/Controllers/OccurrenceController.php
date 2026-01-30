<?php

namespace App\Http\Controllers;

use App\Filament\Resources\ServiceResource;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RRule\RRule;

class OccurrenceController extends Controller {

    public function show(Request $request)
    {
        $request->validate([
            'series_id' => ['required','integer','exists:services,id'],
            'start'     => ['required','string'],
        ]);

        $tz      = config('app.timezone');
        $startIn = $request->string('start')->toString();

        try {
            $start = Carbon::parse($startIn)->timezone($tz)->seconds(0);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['start' => 'Fecha inválida.']);
        }

        $master = Service::with(['serviceTypes'])->findOrFail((int) $request->input('series_id'));

        $this->authorize('view', $master);
        $this->authorize('create', Service::class);

        if (!$master->recurrence_rule || !$master->scheduled_at) {
            throw ValidationException::withMessages(['series_id' => 'El registro no es una serie recurrente.']);
        }
$dtstartIso = $master->scheduled_at->copy()->timezone($tz)->format('Y-m-d\TH:i:sP');
$rrule = new RRule($master->recurrence_rule, new \DateTime($dtstartIso));

$dayStart = new \DateTime($start->copy()->startOfDay()->format('Y-m-d\TH:i:sP'));
$dayEnd   = new \DateTime($start->copy()->endOfDay()->format('Y-m-d\TH:i:sP'));
$matches  = $rrule->getOccurrencesBetween($dayStart, $dayEnd, true);

if (count($matches) > 0) {
    $occurrenceDt = Carbon::instance($matches[0])->timezone($tz)->seconds(0);
} else {
    // fallback robusto
    $hour   = (int) $master->scheduled_at->copy()->timezone($tz)->format('H');
    $minute = (int) $master->scheduled_at->copy()->timezone($tz)->format('i');
    $theoretical = $start->copy()->setTime($hour, $minute, 0);

    $winStart = new \DateTime($theoretical->copy()->subDay()->format('Y-m-d\TH:i:sP'));
    $winEnd   = new \DateTime($theoretical->copy()->addDay()->format('Y-m-d\TH:i:sP'));
    $around   = $rrule->getOccurrencesBetween($winStart, $winEnd, true);

    if (count($around) === 0) {
        throw ValidationException::withMessages([
            'start' => 'No se encontró ocurrencia para esa fecha según la RRULE.',
        ]);
    }

    usort($around, fn($a,$b) =>
        abs($theoretical->diffInSeconds(Carbon::instance($a))) <=> abs($theoretical->diffInSeconds(Carbon::instance($b)))
    );
    $occurrenceDt = Carbon::instance($around[0])->timezone($tz)->seconds(0);
}

$child = DB::transaction(function () use ($master, $occurrenceDt) {
    $exists = Service::where('parent_series_id', $master->id)
        ->where('scheduled_at', $occurrenceDt->toDateTimeString())
        ->first();
    if ($exists) return $exists;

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

    $child->serviceTypes()->sync($master->serviceTypes->pluck('id')->all());

    return $child;
});
   

$url = ServiceResource::getUrl('edit', ['record' => $child], panel: 'admin');
return redirect()->to($url);
    }
}
