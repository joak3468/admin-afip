<?php

namespace App\Filament\Pages;

use App\Models\Service;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;


class ServiciosRealizados extends Page implements Tables\Contracts\HasTable
{
    use Tables\Concerns\InteractsWithTable;

    protected static ?string $navigationIcon  = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationGroup = 'Operación';
    protected static ?string $navigationLabel = 'Servicios realizados';
    protected static ?string $title           = 'Servicios realizados';
    protected static string $view             = 'filament.pages.servicios-realizados';

    /**
     * Verificar si un servicio es histórico (migrado del sistema anterior)
     */
    protected function isHistorical(Service $service): bool
    {
        $historicalUserId = User::where('email', 'historico@migracion.local')->value('id');
        if (!$historicalUserId) {
            return false;
        }
        
        return $service->technician_id === $historicalUserId;
    }

    public function table(Tables\Table $table): Tables\Table
    {
        return $table
            ->query($this->query())
            ->defaultSort('scheduled_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('scheduled_at')->label('Fecha')->dateTime('Y-m-d H:i')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('client.name')->label('Cliente')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('location.address_text')->label('Ubicación')->limit(30)->wrap(),
                Tables\Columns\TagsColumn::make('serviceTypes.name')->label('Tipos'),
                Tables\Columns\BadgeColumn::make('status')->label('Estado')->colors([
                    'warning'=>'vencido','success'=>'realizado','secondary'=>'programado','danger'=>'cancelado','info'=>'no_show',
                ]),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Estado')->options([
                    'vencido'    => 'Vencido',
                    'realizado'  => 'Realizado',
                    'programado' => 'Programado',
                ]),
                Tables\Filters\Filter::make('rango_fecha')
                    ->label('Rango de fecha')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Desde'),
                        Forms\Components\DatePicker::make('to')->label('Hasta'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        return $query
                            ->when($data['from'] ?? null, fn($q, $d) => $q->whereDate('scheduled_at', '>=', $d))
                            ->when($data['to'] ?? null,   fn($q, $h) => $q->whereDate('scheduled_at', '<=', $h));
                    }),
            ])
        ->filtersLayout(FiltersLayout::AboveContent)
        ->filtersFormColumns(3)                     
        ->persistFiltersInSession()     
            ->actions([
                Tables\Actions\Action::make('cobrar')
                    ->label('Cobrar')->icon('heroicon-o-banknotes')
                    ->authorize(fn() => auth()->user()->hasAnyRole(['Super Admin','Operador']))
                    ->visible(function(Service $record) {
                        // No mostrar para servicios históricos (ya fueron facturados/cobrados)
                        if ($this->isHistorical($record)) {
                            return false;
                        }
                        return ($record->payments_count ?? 0) === 0
                            && ($record->invoices_count ?? 0) === 0;
                    })

                    ->form(fn(Service $record) => [
                        Forms\Components\TextInput::make('descripcion')
                            ->default($this->descServicio($record))->disabled(),
                        Forms\Components\TextInput::make('monto')
                            ->numeric()->prefix('$')->default($this->suggestMontoCobro($record))->required(),
                        Forms\Components\DatePicker::make('paid_at')->default(now())->required(),
                        Forms\Components\Select::make('method')->options([
                            'transferencia'=>'Transferencia','efectivo'=>'Efectivo',
                        ])->default('transferencia')->required(),
                        Forms\Components\Textarea::make('notes')->rows(2),
                    ])
                    ->action(function (Service $record, array $data) {
                        if ($record->invoices()->exists() || $record->payments()->exists()) {
                            Notification::make()->warning()
                                ->title('Este servicio ya fue cobrado o facturado')
                                ->send();
                            return;
                        }
                        $amount = (float)($data['monto'] ?? 0);
                        if ($amount <= 0) { Notification::make()->danger()->title('Ingresá un monto válido')->send(); return; }
 
                        $payment = Payment::create([
                            'client_id' => $record->client_id,
                            'paid_at'   => $data['paid_at'],
                            'method'    => $data['method'],
                            'amount'    => $amount,
                            'notes'     => $data['notes'] ?? null,
                        ]);
                        $payment->services()->attach($record->id, ['amount' => $amount]);

                        Notification::make()->success()->title('Cobro registrado')->send();
                    })
                        ->after(fn () => $this->dispatch('refresh')),

                Tables\Actions\Action::make('facturar')
                    ->label('Facturar')->icon('heroicon-o-receipt-percent')
                    ->authorize(fn() => auth()->user()->hasAnyRole(['Super Admin','Operador']))
                    ->visible(function(Service $record) {
                        // No mostrar para servicios históricos (ya fueron facturados)
                        if ($this->isHistorical($record)) {
                            return false;
                        }
                        return ($record->payments_count ?? 0) === 0
                            && ($record->invoices_count ?? 0) === 0;
                    })

                    ->form(fn(Service $record) => [
                        Forms\Components\TextInput::make('descripcion')
                            ->label('Descripción del ítem')
                            ->default($this->descServicioParaFactura($record))->required(),
                        Forms\Components\TextInput::make('monto')
                            ->numeric()->prefix('$')->default($this->suggestMontoFactura($record))->required(),
                    ])
                    ->action(function (Service $record, array $data) {
                        if ($record->payments()->exists() || $record->invoices()->exists()) {
                            Notification::make()->warning()
                                ->title('Este servicio ya fue cobrado o facturado')
                                ->send();
                            return;
                        }
                        $amount = (float)($data['monto'] ?? 0);
                        if ($amount <= 0) { Notification::make()->danger()->title('Ingresá un monto válido')->send(); return; }

                        $invoice = Invoice::create([
                            'client_id'    => $record->client_id,
                            'location_id'  => $record->location_id,
                            'issued_at'    => now(),
                            'status'       => 'facturada',
                            'total_amount' => $amount,
                        ]);
                        $invoice->items()->create([
                            'description' => $data['descripcion'] ?? 'Servicio',
                            'quantity'    => 1,
                            'unit_price'  => $amount,
                        ]);
                        $invoice->services()->attach($record->id);

                        Notification::make()->success()->title("Factura #{$invoice->id} creada")->send();
                    }),
            ])
            ->bulkActions([]);
    }

    protected function query(): Builder {
        return Service::query()
            ->with(['client','location','serviceTypes'])
            ->withCount(['payments','invoices'])
            ->where('scheduled_at','<', now())
            ->whereNotIn('status', ['cancelado','no_show']);
    }

    protected function descServicio(Service $s): string
    {
        $types = $s->serviceTypes->pluck('name')->join(', ') ?: 'Servicio';
        $loc   = Str::limit(optional($s->location)->address_text, 40);
        return "{$types} — {$loc}";
    }

    protected function descServicioParaFactura(Service $s): string
    {
        $month = Carbon::now()->translatedFormat('F Y');
        return $this->descServicio($s) . " — {$month}";
    }

    protected function suggestMontoCobro(Service $s): float {
        $types = $s->serviceTypes->pluck('name')->all();
        $q = DB::table('payment_service as ps')
            ->join('services as sv', 'sv.id', '=', 'ps.service_id')
            ->join('payments as p', 'p.id', '=', 'ps.payment_id')
            ->where('sv.client_id', $s->client_id)
            ->when($s->location_id, fn($qq) => $qq->where('sv.location_id', $s->location_id));

        if (!empty($types)) {
            $q->join('service_service_type as sst', 'sst.service_id', '=', 'sv.id')
            ->join('service_types as st', 'st.id', '=', 'sst.service_type_id')
            ->whereIn('st.name', $types);
        }

        $amount = $q->orderByDesc('ps.id')->value('ps.amount');
        return (float) ($amount ?? $this->suggestMontoFactura($s));
    }

    protected function suggestMontoFactura(Service $s): float
    {
        $q = InvoiceItem::query()
            ->whereHas('invoice', function($iq) use ($s){
                $iq->where('client_id', $s->client_id);
                if ($s->location_id) $iq->where('location_id', $s->location_id);
            })
            ->latest('id');

    $types = $s->serviceTypes->pluck('name')->all();
        if (!empty($types)) {
            $q->where(function($qq) use ($types){
                foreach ($types as $t) { $qq->orWhere('description','like',"%{$t}%"); }
            });
        }

        return (float) ($q->value('unit_price') ?: 0);
    }
}
