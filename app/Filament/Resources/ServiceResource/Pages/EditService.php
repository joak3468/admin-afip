<?php

namespace App\Filament\Resources\ServiceResource\Pages;

use App\Filament\Resources\ServiceResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Carbon;

class EditService extends EditRecord
{
    protected static string $resource = ServiceResource::class;
    protected static ?string $title = 'Editar servicio';
    
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
    
    protected function mutateFormDataBeforeSave(array $data): array
    {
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
                    if ($technicianId != $user->id) {
                        $data['technician_id'] = $user->id;
                        \Filament\Notifications\Notification::make()
                            ->warning()
                            ->title('Asignación ajustada')
                            ->body('Como no tienes gente a cargo, el servicio se asignó a ti mismo.')
                            ->send();
                    }
                }
            }
        }
        
        if (!empty($data['scheduled_at']) && Carbon::parse($data['scheduled_at'])->lt(now()) && ($this->record->status !== \App\Models\Service::STATUS_REALIZADO)) {
            $data['status'] = \App\Models\Service::STATUS_REALIZADO;
        }

        $isRecurring = !empty($data['is_recurring']);
        $oldRule = $this->record->recurrence_rule;
        $newRule = null;

        if ($isRecurring) {
            $newRule = $this->buildRRule($data);
            $data['recurrence_rule'] = $newRule;
        } else {
            $data['recurrence_rule'] = null;
        }

        if ($this->record->recurrence_rule && !$this->record->parent_series_id) {
            if ($oldRule !== $newRule) {
                $data['recurrence_updated_at'] = now();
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

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $rule = $data['recurrence_rule'] ?? null;
        if (!$rule) return $data;

        $parts = collect(explode(';', $rule))
            ->mapWithKeys(function ($p) {
                [$k, $v] = array_pad(explode('=', $p, 2), 2, null);
                return [$k => $v];
            });

        $data['is_recurring'] = true;
        $data['recurring_frequency'] = $parts->get('FREQ');
        $data['recurring_interval'] = (int)($parts->get('INTERVAL', 1));

        if ($parts->get('FREQ') === 'WEEKLY') {
            $byday = $parts->get('BYDAY');
            $data['recurring_weekdays'] = $byday ? explode(',', $byday) : [];
        }

        if ($parts->get('FREQ') === 'MONTHLY') {
            if ($parts->has('BYMONTHDAY')) {
                $data['recurring_monthly_mode'] = 'BYMONTHDAY';
                $data['recurring_month_day'] = (int)$parts->get('BYMONTHDAY');
            } else {
                $data['recurring_monthly_mode'] = 'BYWEEKDAY';
                $data['recurring_month_weekday'] = $parts->get('BYDAY');
                $data['recurring_month_week'] = $parts->get('BYSETPOS');
            }
        }

        if ($parts->has('UNTIL')) {
            $data['recurring_ends'] = 'ON';
            $data['recurring_until'] = Carbon::parse($parts->get('UNTIL'));
        } elseif ($parts->has('COUNT')) {
            $data['recurring_ends'] = 'AFTER';
            $data['recurring_count'] = (int)$parts->get('COUNT');
        } else {
            $data['recurring_ends'] = 'NEVER';
        }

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
