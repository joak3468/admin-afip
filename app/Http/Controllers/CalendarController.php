<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;

class CalendarController extends Controller {
public function events(Request $request) {
    $start = $request->date('start');
    $end   = $request->date('end');
    $userId = $request->integer('user_id');

    $q = Service::query()
        ->with(['client','location','serviceTypes','technician'])
        ->whereNotIn('status', ['no_show','cancelado']);

    $isOperationPanel = str_starts_with(request()->path(), 'operation');
    
    if ($isOperationPanel) {
        $q->where('technician_id', auth()->id());
    } elseif (auth()->user()?->can('calendar.filter_by_user')) {
        if ($userId) {
            $q->where('technician_id', $userId);
        } else {
            $q->where('technician_id', auth()->id());
        }
    } else {
        $q->where('technician_id', auth()->id());
    }

    $puntuales = (clone $q)
        ->whereNull('recurrence_rule')
        ->when($start, fn($qq)=>$qq->where('scheduled_at','>=',$start))
        ->when($end,   fn($qq)=>$qq->where('scheduled_at','<=',$end))
        ->get();

    $recurrentes = (clone $q)->whereNotNull('recurrence_rule')->get();

    $isOperationPanel = str_starts_with(request()->path(), 'operation');
    $operationAccess = null;
    if ($isOperationPanel) {
        $operationAccess = \App\Models\OperationAccess::where('user_id', auth()->id())->first();
    }
    
    $mapFn = function (Service $s) use ($operationAccess, $isOperationPanel) {
        try {
            $title = $s->client?->name ?? 'Servicio';
            
            if ($isOperationPanel && (!$operationAccess || $operationAccess->can_see_location)) {
                if ($s->location?->address_text) {
                    $title .= ' — ' . mb_strimwidth($s->location->address_text, 0, 30, '…');
                }
            }
            if ($s->serviceTypes && $s->serviceTypes->count() > 0) {
                $title .= ' (' . $s->serviceTypes->pluck('name')->join(', ') . ')';
            }

            $isHistorical = false;
            if ($s->technician_id && $s->technician) {
                $isHistorical = $s->technician->email === 'historico@migracion.local';
            }
            
            $base = [
                'id' => (string) $s->id,
                'title' => $title,
                'extendedProps' => [
                    'status'      => $s->status ?? 'programado',
                    'hasRRule'    => !empty($s->recurrence_rule),
                    'location'    => ($isOperationPanel && (!$operationAccess || $operationAccess->can_see_location)) ? ($s->location?->address_text ?? '') : '',
                    'description' => ($isOperationPanel && (!$operationAccess || $operationAccess->can_see_description)) ? ($s->description ?? '') : '',
                    'isHistorical' => $isHistorical,
                ],
                'backgroundColor' => $isHistorical ? '#3b82f6' : null,
                'borderColor' => $isHistorical ? '#2563eb' : null,
            ];

            if ($s->recurrence_rule) {
                $duration = $s->duration_minutes ? sprintf('PT%dM', (int) $s->duration_minutes) : null;
                $dtstart = $s->scheduled_at ? $s->scheduled_at->toIso8601String() : null;
                
                $result = $base + [
                    'rrule'   => $s->recurrence_rule,
                    'dtstart' => $dtstart,
                    'allDay'  => false,
                ];
                
                if ($duration) {
                    $result['duration'] = $duration;
                }
                
                return $result;
            }

            $start = $s->scheduled_at ? $s->scheduled_at->toIso8601String() : null;
            
            return $base + [
                'start' => $start,
            ];
        } catch (\Exception $e) {
            \Log::error('Error procesando servicio para calendario', [
                'service_id' => $s->id ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                'id' => (string) ($s->id ?? 'error'),
                'title' => 'Error cargando servicio',
                'start' => $s->scheduled_at ? $s->scheduled_at->toIso8601String() : now()->toIso8601String(),
                'backgroundColor' => '#ef4444',
            ];
        }
    };

    return response()->json($recurrentes->map($mapFn)->concat($puntuales->map($mapFn))->values());
}

public function updateEvent(Service $service, Request $request) {
    $this->authorize('update', $service);

    $request->validate([
        'scheduled_at' => 'required|date',
        'original_scheduled_at' => 'nullable|date',
    ]);

    $newScheduledAt = \Carbon\Carbon::parse($request->scheduled_at)->timezone(config('app.timezone'));
    $now = \Carbon\Carbon::now(config('app.timezone'));
    
    if ($service->recurrence_rule && !$service->parent_series_id) {
        $originalScheduledAt = $request->has('original_scheduled_at') 
            ? \Carbon\Carbon::parse($request->original_scheduled_at)->timezone(config('app.timezone'))
            : $service->scheduled_at;
        
        $child = Service::where('parent_series_id', $service->id)
            ->where('scheduled_at', $originalScheduledAt->toDateTimeString())
            ->first();
        
        if (!$child) {
            $child = new Service();
            $child->fill([
                'client_id'        => $service->client_id,
                'location_id'      => $service->location_id,
                'technician_id'    => $service->technician_id,
                'title'            => $service->title,
                'description'      => $service->description,
                'scheduled_at'     => $originalScheduledAt->toDateTimeString(),
                'duration_minutes' => $service->duration_minutes,
                'status'           => $service->status,
                'recurrence_rule'  => null,
                'parent_series_id' => $service->id,
            ]);
            $child->save();
            
            if ($service->serviceTypes->isNotEmpty()) {
                $child->serviceTypes()->sync($service->serviceTypes->pluck('id')->all());
            }
        }
        
        $service = $child;
    }
    
    $updateData = ['scheduled_at' => $newScheduledAt];
    
    if ($service->status === Service::STATUS_REALIZADO && $newScheduledAt->gt($now)) {
        $updateData['status'] = Service::STATUS_PROGRAMADO;
    }
    elseif ($service->status === Service::STATUS_PROGRAMADO && $newScheduledAt->lt($now)) {
        $updateData['status'] = Service::STATUS_REALIZADO;
    }
    
    $service->update($updateData);

    return response()->json(['ok'=>true]);
}

}
