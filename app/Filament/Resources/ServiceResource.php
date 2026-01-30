<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ServiceResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Models\{Service, Location, Invoice, InvoiceItem};
use Filament\Forms\Components\{Select, TextInput, Textarea, DateTimePicker, MultiSelect, Section, FileUpload, Toggle, Repeater, Grid, DatePicker};
use Filament\Tables\Columns\{TextColumn, BadgeColumn, TagsColumn};
use Filament\Tables\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Carbon\Carbon;
use Filament\Forms\Get;
use Filament\Tables\Enums\FiltersLayout;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;
    protected static ?string $navigationIcon = 'heroicon-o-bug-ant';
    protected static ?string $navigationLabel = 'Servicios';
    protected static ?string $title = 'Servicios';
    protected static ?string $pluralModelLabel = 'Servicios';
    

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Servicio')->schema([
                Select::make('client_id')->label('Cliente')
                    ->relationship('client', 'name')->live()->searchable()->preload()->required()
                    ->afterStateUpdated(fn ($state, callable $set) => $set('location_id', null)),
                Select::make('location_id')->label('Ubicación')
                    ->options(fn (callable $get) =>
                        $get('client_id') ? Location::where('client_id', $get('client_id'))->pluck('address_text', 'id') : []
                    )
                    ->required()->searchable(),
                Select::make('technician_id')
                    ->label('Asignado a')
                    ->options(function () {
                        $user = auth()->user();
                        
                        if ($user?->hasRole('Super Admin')) {
                            return \App\Models\User::pluck('name', 'id');
                        }
                        
                        if ($user && $user->hasSubordinates()) {
                            $subordinates = $user->subordinates()->pluck('name', 'id');
                            $subordinates[$user->id] = $user->name . ' (Yo)';
                            return $subordinates;
                        }
                        
                        return [$user->id => $user->name];
                    })
                    ->searchable()
                    ->preload()
                    ->default(function () {
                        $user = auth()->user();
                        if ($user && !$user->hasSubordinates() && !$user->hasRole('Super Admin')) {
                            return $user->id;
                        }
                        return null;
                    })
                    ->placeholder('Seleccionar usuario')
                    ->disabled(function () {
                        $user = auth()->user();
                        return $user && !$user->hasSubordinates() && !$user->hasRole('Super Admin');
                    })
                    ->helperText(function () {
                        $user = auth()->user();
                        if ($user?->hasRole('Super Admin')) {
                            return 'Puedes asignar a cualquier usuario';
                        }
                        if ($user && $user->hasSubordinates()) {
                            return 'Puedes asignar a tus subordinados o a ti mismo';
                        }
                        return 'Se asignará automáticamente a ti mismo (no tienes gente a cargo)';
                    }),
                MultiSelect::make('serviceTypes')->label('Tipos')
                    ->relationship('serviceTypes', 'name')->required()->preload()->searchable(),
            Toggle::make('is_recurring')
                ->label('Recurrente')
                ->default(false)
                ->inline(false)
                ->live()
                ->afterStateUpdated(function (bool $state, callable $set) {
                    if (! $state) {
                        $set('recurrence_rule', null);
                    }
                }),
                DateTimePicker::make('scheduled_at')
                    ->label('Fecha / hora')
                    ->required()
                    ->native(false)
                    ->seconds(false)
                    ->displayFormat('d/m/Y H:i')
                    ->minutesStep(15)
                    ->default(function () {
                        $v = request('scheduled_at');
                        if ($v) {
                            try {
                                return \Illuminate\Support\Carbon::parse($v)->timezone(config('app.timezone'));
                            } catch (\Exception $e) {
                                return null;
                            }
                        }
                        return null;
                    })
                    ->dehydrateStateUsing(function ($state) {
                        if (!$state) return null;
                        try {
                            if ($state instanceof \Carbon\Carbon) {
                                return $state->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
                            }
                            return \Illuminate\Support\Carbon::parse($state)->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
                        } catch (\Exception $e) {
                            return null;
                        }
                    }),
                TextInput::make('duration_minutes')->numeric()->label('Duración (min)')->minValue(0),

                Grid::make(12)->schema([
Select::make('recurring_frequency')
    ->label('Frecuencia')
    ->options(['DAILY' => 'Diaria', 'WEEKLY' => 'Semanal', 'MONTHLY' => 'Mensual'])
    ->visible(fn (Get $get) => (bool) $get('is_recurring'))
    ->live()
    ->afterStateUpdated(fn ($state, callable $set) => [
        $set('recurring_weekdays', null),
        $set('recurring_monthly_mode', null),
        $set('recurring_month_day', null),
        $set('recurring_month_week', null),
        $set('recurring_month_weekday', null),
    ])
    ->columnSpan(4),


TextInput::make('recurring_interval')
    ->label('Cada')
    ->numeric()->default(1)->minValue(1)
    ->helperText('n días / semanas / meses')
    ->visible(fn (Get $get) => (bool) $get('is_recurring'))
    ->columnSpan(2),

MultiSelect::make('recurring_weekdays')
    ->label('Días')
    ->options(['MO'=>'Lun','TU'=>'Mar','WE'=>'Mié','TH'=>'Jue','FR'=>'Vie','SA'=>'Sáb','SU'=>'Dom'])
    ->visible(fn (Get $get) => (bool) $get('is_recurring') && $get('recurring_frequency') === 'WEEKLY')
    ->columnSpan(6),


Select::make('recurring_monthly_mode')
    ->label('Mensual por')
    ->options(['BYMONTHDAY' => 'Día del mes', 'BYWEEKDAY' => 'Posición del día'])
    ->visible(fn (Get $get) => (bool) $get('is_recurring') && $get('recurring_frequency') === 'MONTHLY')
    ->live()
    ->afterStateUpdated(fn ($state, callable $set) => [
        $set('recurring_month_day', null),
        $set('recurring_month_week', null),
        $set('recurring_month_weekday', null),
    ])
    ->columnSpan(4),


TextInput::make('recurring_month_day')
    ->label('Día (1-31)')
    ->numeric()->minValue(1)->maxValue(31)
    ->visible(fn (Get $get) => (bool) $get('is_recurring') && $get('recurring_frequency') === 'MONTHLY' && $get('recurring_monthly_mode') === 'BYMONTHDAY')
    ->columnSpan(2),


Select::make('recurring_month_week')
    ->label('Semana')
    ->options(['1'=>'Primera','2'=>'Segunda','3'=>'Tercera','4'=>'Cuarta','-1'=>'Última'])
    ->visible(fn (Get $get) => (bool) $get('is_recurring') && $get('recurring_frequency') === 'MONTHLY' && $get('recurring_monthly_mode') === 'BYWEEKDAY')
    ->columnSpan(3),


Select::make('recurring_month_weekday')
    ->label('Día')
    ->options(['MO'=>'Lunes','TU'=>'Martes','WE'=>'Miércoles','TH'=>'Jueves','FR'=>'Viernes','SA'=>'Sábado','SU'=>'Domingo'])
    ->visible(fn (Get $get) => (bool) $get('is_recurring') && $get('recurring_frequency') === 'MONTHLY' && $get('recurring_monthly_mode') === 'BYWEEKDAY')
    ->columnSpan(3),


Select::make('recurring_ends')
    ->label('Finaliza')
    ->options(['NEVER'=>'Nunca','ON'=>'En fecha','AFTER'=>'Después de n repeticiones'])
    ->default('NEVER')
    ->visible(fn (Get $get) => (bool) $get('is_recurring'))
    ->live()
    ->afterStateUpdated(fn ($state, callable $set) => [
        $set('recurring_until', null),
        $set('recurring_count', null),
    ])
    ->columnSpan(4),


Forms\Components\DatePicker::make('recurring_until')
    ->label('Fecha fin')
    ->native(false)
    ->visible(fn (Get $get) => (bool) $get('is_recurring') && $get('recurring_ends') === 'ON')
    ->columnSpan(4),


TextInput::make('recurring_count')
    ->label('Repeticiones')
    ->numeric()->minValue(1)
    ->visible(fn (Get $get) => (bool) $get('is_recurring') && $get('recurring_ends') === 'AFTER')
    ->columnSpan(4),

        ]),


                TextInput::make('recurrence_rule')->label('RRULE')->visible(false),
                Textarea::make('description')->label('Descripción')->rows(2),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_at', 'desc')
            ->columns([
                TextColumn::make('scheduled_at')->label('Fecha')->dateTime('Y-m-d H:i')->sortable()->searchable(),
                TextColumn::make('client.name')->label('Cliente')->sortable()->searchable(),
                TextColumn::make('location.address_text')->label('Ubicación')->limit(30)->wrap(),
                TextColumn::make('technician.name')->label('Asignado a')->sortable()->searchable(),
                TagsColumn::make('serviceTypes.name')->label('Tipos'),
                BadgeColumn::make('status')->label('Estado')->colors([
                    'warning' => 'vencido',
                    'success' => 'realizado',
                    'danger' => 'cancelado',
                    'secondary' => 'programado',
                ]),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        'programado' => 'Programado',
                        'vencido' => 'Vencido',
                        'realizado' => 'Realizado',
                        'cancelado' => 'Cancelado',
                    ]),
                Tables\Filters\Filter::make('rango')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('desde')->label('Desde'),
                        \Filament\Forms\Components\DatePicker::make('hasta')->label('Hasta'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        return $query
                            ->when($data['desde'] ?? null, fn ($q, $d) => $q->whereDate('scheduled_at', '>=', $d))
                            ->when($data['hasta'] ?? null, fn ($q, $h) => $q->whereDate('scheduled_at', '<=', $h));
                    }),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->persistFiltersInSession()
            ->actions([
                Tables\Actions\Action::make('marcarRealizado')
                    ->label('Marcar realizado')
                    ->visible(function (Service $record) {
                        return $record->status !== 'realizado' 
                            && $record->scheduled_at 
                            && $record->scheduled_at->lt(now());
                    })
                    ->action(fn (Service $record) => $record->update(['status' => 'realizado'])),
                Tables\Actions\Action::make('cancelar')
                    ->label('Cancelar')->color('danger')
                    ->visible(fn (Service $record) => $record->status !== 'cancelado')
                    ->action(fn (Service $record) => $record->update(['status' => 'cancelado'])),
                Tables\Actions\Action::make('adjuntarCertificado')
                    ->label('Adjuntar certificado')
                    ->form([
                        FileUpload::make('pdf')
                            ->label('Certificado (PDF)')
                            ->disk('public')
                            ->directory('certificados')
                            ->visibility('public')
                            ->preserveFilenames()
                            ->acceptedFileTypes([
                                'application/pdf',
                                'application/x-pdf',
                                'application/acrobat',
                                'text/pdf',
                                'text/x-pdf',
                            ])
                            ->rules(['mimes:pdf'])
                            ->maxSize(10240)
                            ->required(),
                    ])
                    ->action(function (Service $record, array $data) {
                        $record->certificate()->updateOrCreate(
                            ['service_id' => $record->id],
                            ['mode' => 'uploaded', 'pdf_path' => $data['pdf']],
                        );
                    }),
                Tables\Actions\DeleteAction::make()->authorize('delete'),
            ])
            ->bulkActions([
                BulkAction::make('generarFactura')
                    ->label('Generar factura')
                    ->icon('heroicon-o-receipt-percent')
                    ->modalHeading('Generar factura')
                    ->deselectRecordsAfterCompletion()
                    ->form(function () {
                        return [
                            Toggle::make('un_item_por_servicio')
                                ->label('Un ítem por servicio')
                                ->default(false),
                            TextInput::make('descripcion')
                                ->label('Descripción (agrupado)')
                                ->visible(fn ($get) => ! $get('un_item_por_servicio'))
                                ->required(),
                            TextInput::make('monto')
                                ->label('Monto total')->numeric()->prefix('$')
                                ->visible(fn ($get) => ! $get('un_item_por_servicio'))
                                ->required(),
                            Repeater::make('items')
                                ->label('Items')
                                ->visible(fn ($get) => $get('un_item_por_servicio'))
                                ->schema([
                                    TextInput::make('descripcion')->label('Descripción')->required(),
                                    TextInput::make('monto')->label('Monto')->numeric()->prefix('$')->required(),
                                ])
                                ->columns(1),
                        ];
                    })
                    ->mountUsing(function (Forms\ComponentContainer $form, Collection $records) {
                        $clientIds = $records->pluck('client_id')->unique()->values();
                        $month = Carbon::now()->translatedFormat('F Y');
                        $serviceTypes = $records->flatMap(fn (Service $s) => $s->serviceTypes->pluck('name'))
                            ->unique()->values()->all();
                        $typesTxt = $serviceTypes ? implode(', ', $serviceTypes) : 'Servicio';
                        $descAgrupada = "Servicios de {$typesTxt} — {$month}";
                        $items = $records->map(function (Service $s) use ($month) {
                            $types = $s->serviceTypes->pluck('name')->all();
                            $typeList = $types ? implode(', ', $types) : 'Servicio';
                            $loc = \Illuminate\Support\Str::limit(optional($s->location)->address_text, 40);
                            $suggest = static::suggestLastAmount(
                                clientId: $s->client_id,
                                locationId: $s->location_id,
                                typeHints: $types,
                            );
                            return [
                                'descripcion' => "{$typeList} — {$loc} — {$month}",
                                'monto' => $suggest ?? 0,
                            ];
                        })->values()->toArray();
                        $form->fill([
                            'descripcion' => $descAgrupada,
                            'monto' => 0,
                            'items' => $items,
                        ]);
                        if ($clientIds->count() !== 1) {
                            Notification::make()->warning()
                                ->title('Seleccioná servicios del mismo cliente')
                                ->body('La factura debe ser para un único cliente.')
                                ->send();
                        }
                    })
                    ->action(function (array $data, Collection $records) {
                        $clientIds = $records->pluck('client_id')->unique()->values();
                        if ($clientIds->count() !== 1) {
                            Notification::make()->danger()
                                ->title('No se generó la factura')
                                ->body('Seleccioná servicios de un único cliente.')
                                ->send();
                            return;
                        }
                        $clientId = $clientIds->first();
                        $locationId = $records->pluck('location_id')->unique()->count() === 1
                            ? $records->pluck('location_id')->first()
                            : null;
                        $invoice = Invoice::create([
                            'client_id' => $clientId,
                            'location_id' => $locationId,
                            'issued_at' => now(),
                            'status' => 'facturada',
                            'total_amount' => 0,
                        ]);
                        $total = 0;
                        if (!($data['un_item_por_servicio'] ?? false)) {
                            $amount = (float) ($data['monto'] ?? 0);
                            $invoice->items()->create([
                                'description' => $data['descripcion'] ?? 'Servicios',
                                'quantity' => 1,
                                'unit_price' => $amount,
                            ]);
                            $total += $amount;
                        } else {
                            foreach ($data['items'] ?? [] as $it) {
                                $amount = (float) ($it['monto'] ?? 0);
                                $invoice->items()->create([
                                    'description' => $it['descripcion'] ?? 'Servicio',
                                    'quantity' => 1,
                                    'unit_price' => $amount,
                                ]);
                                $total += $amount;
                            }
                        }
                        $invoice->services()->attach($records->pluck('id'));
                        $invoice->update(['total_amount' => $total]);
                        Notification::make()
                            ->success()
                            ->title('Factura creada')
                            ->body('Se generó la factura #' . $invoice->id . ' por $' . number_format($total, 2, ',', '.'))
                            ->send();
                    }),
                Tables\Actions\DeleteBulkAction::make()->authorize('deleteAny'),
            ]);
}

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServices::route('/'),
            'create' => Pages\CreateService::route('/create'),
            'edit' => Pages\EditService::route('/{record}/edit'),
        ];
    }

    protected static function suggestLastAmount(int $clientId, ?int $locationId, array $typeHints = []): ?float
    {
        $q = InvoiceItem::query()
            ->whereHas('invoice', fn ($iq) => $iq->where('client_id', $clientId)
                ->when($locationId, fn ($iq2) => $iq2->where('location_id', $locationId)))
            ->latest('id');
        if (!empty($typeHints)) {
            $q->where(function ($qq) use ($typeHints) {
                foreach ($typeHints as $t) {
                    $qq->orWhere('description', 'like', "%{$t}%");
                }
            });
        }
        $last = $q->value('unit_price');
        return $last ? (float) $last : null;
    }
}
