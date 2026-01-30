<?php

namespace App\Filament\Resources\ServiceResource\Pages;

use App\Filament\Resources\ServiceResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateService extends CreateRecord
{
    protected static string $resource = ServiceResource::class;
    protected static ?string $title = 'Crear servicio';
    
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
    
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (!empty($data['scheduled_at'])) {
            try {
                $scheduledAt = Carbon::parse($data['scheduled_at'])->timezone(config('app.timezone'));
                
                if ($scheduledAt->lt(now())) {
                    $data['status'] = \App\Models\Service::STATUS_REALIZADO;
                }
                
                $data['scheduled_at'] = $scheduledAt->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
            }
        }

        if (!empty($data['is_recurring'])) {
            $data['recurrence_rule'] = $this->buildRRule($data);
        } else {
            $data['recurrence_rule'] = null;
        }
        
        if (empty($data['status'])) {
            $data['status'] = \App\Models\Service::STATUS_PROGRAMADO;
        }
        
        if (!empty($data['technician_id'])) {
            $user = auth()->user();
            $technicianId = $data['technician_id'];
            
            if (!$user?->hasRole('Super Admin')) {
                if ($user && $user->hasSubordinates()) {
                    $subordinateIds = $user->subordinates()->pluck('id')->toArray();
                    $subordinateIds[] = $user->id;
                    
                    if (!in_array($technicianId, $subordinateIds)) {
                        \Filament\Notifications\Notification::make()
                            ->danger()
                            ->title('Error de asignación')
                            ->body('Solo puedes asignar servicios a tus subordinados o a ti mismo.')
                            ->send();
                        $data['technician_id'] = $user->id;
                    }
                } else {
                    $data['technician_id'] = $user->id;
                }
            }
        } else {
            $user = auth()->user();
            if ($user && !$user->hasSubordinates() && !$user->hasRole('Super Admin')) {
                $data['technician_id'] = $user->id;
            } elseif ($user && $user->hasSubordinates()) {
                $data['technician_id'] = $user->id;
            } else {
                $data['technician_id'] = $user?->id ?? 2;
            }
        }

        unset(
            $data['recurring_frequency'],
            $data['recurring_interval'],
            $data['recurring_weekdays'],
            $data['recurring_monthly_mode'],
            $data['recurring_month_day'],
            $data['recurring_month_week'],
            $data['recurring_month_weekday'],
            $data['recurring_ends'],
            $data['recurring_count'],
            $data['recurring_until'],
            $data['is_recurring']
        );

        return $data;
    }

    private function buildRRule(array $data): ?string
    {
        $freq = $data['recurring_frequency'] ?? null;
        if (!$freq) return null;

        $parts = [];
        $parts[] = "FREQ={$freq}";
        $interval = max(1, (int)($data['recurring_interval'] ?? 1));
        if ($interval > 1) $parts[] = "INTERVAL={$interval}";

        if ($freq === 'WEEKLY') {
            $byday = collect($data['recurring_weekdays'] ?? [])->filter()->implode(',');
            if ($byday) $parts[] = "BYDAY={$byday}";
        }

        if ($freq === 'MONTHLY') {
            $mode = $data['recurring_monthly_mode'] ?? 'BYMONTHDAY';
            if ($mode === 'BYMONTHDAY') {
                $d = (int)($data['recurring_month_day'] ?? 0);
                if ($d >= 1 && $d <= 31) $parts[] = "BYMONTHDAY={$d}";
            } else {
                $w = (string)($data['recurring_month_week'] ?? '');
                $wd = (string)($data['recurring_month_weekday'] ?? '');
                if ($w && $wd) {
                    $parts[] = "BYDAY={$wd}";
                    $parts[] = "BYSETPOS={$w}";
                }
            }
        }

        $ends = $data['recurring_ends'] ?? 'NEVER';
        if ($ends === 'ON' && !empty($data['recurring_until'])) {
            $until = Carbon::parse($data['recurring_until'])->endOfDay()->utc()->format('Ymd\THis\Z');
            $parts[] = "UNTIL={$until}";
        } elseif ($ends === 'AFTER') {
            $count = max(1, (int)($data['recurring_count'] ?? 1));
            $parts[] = "COUNT={$count}";
        }

        return implode(';', $parts);
    }
}
