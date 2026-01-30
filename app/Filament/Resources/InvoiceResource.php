<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoiceResource\Pages;
use App\Models\{ClientPaymentCuit, Invoice, Payment, PaymentAllocation, Location, User};
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Components\{Select, TextInput, Textarea, DateTimePicker, DatePicker, Section, TagsInput, Toggle, Grid, Repeater, Placeholder};
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\{TextColumn, BadgeColumn};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InvoiceResource extends Resource {
    protected static ?string $model = Invoice::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationLabel = 'Facturas';
    protected static ?string $title           = 'Facturas';
    protected static ?string $pluralModelLabel = 'Facturas';

    /**
     * Verificar si una invoice es histórica (migrada del sistema anterior)
     */
    protected static function isHistorical(Invoice $invoice): bool
    {
        // Si el invoice no tiene ID, no puede ser histórico
        if (!$invoice->id) {
            return false;
        }
        
        // Primero intentar obtener el atributo calculado de la consulta
        $value = $invoice->getAttribute('is_historical');
        if ($value !== null) {
            return (bool) $value;
        }
        
        // Si no está disponible, calcularlo directamente verificando si tiene servicios con el usuario histórico
        // Usar una consulta directa a la base de datos para evitar problemas con relaciones no cargadas
        $historicalUserId = User::where('email', 'historico@migracion.local')->value('id');
        if (!$historicalUserId) {
            return false;
        }
        
        // Verificar directamente en la tabla invoice_service si existe un servicio histórico asociado
        return DB::table('invoice_service')
            ->join('services', 'services.id', '=', 'invoice_service.service_id')
            ->where('invoice_service.invoice_id', $invoice->id)
            ->where('services.technician_id', $historicalUserId)
            ->exists();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Factura')->schema([
                Select::make('client_id')
                    ->relationship('client', 'name')
                    ->live()
                    ->required()
                    ->searchable()
                    ->preload(),

                Select::make('location_id')->label('Ubicación')
                    ->options(fn (callable $get) =>
                        $get('client_id')
                            ? Location::where('client_id', $get('client_id'))->pluck('address_text', 'id')
                            : []
                    )
                    ->required()
                    ->searchable(),

                TextInput::make('number')->label('Número')->maxLength(50),

                DateTimePicker::make('issued_at')->label('Emisión')->seconds(false),

                Grid::make(3)->schema([
                    DatePicker::make('period_from')->label('Desde')
                        ->default(fn () => now()->toDateString()),
                    DatePicker::make('period_to')->label('Hasta')
                        ->default(fn () => now()->addMonth()->toDateString()),
                    DatePicker::make('due_at')->label('Vto. pago')
                        ->default(fn () => now()->addMonth()->toDateString()),
                ]),

                Select::make('concept')->label('Concepto')
                    ->options([1 => 'Productos', 2 => 'Servicios', 3 => 'Prod+Serv'])
                    ->default(fn () => config('einvoice.default_concept', 2))
                    ->required(),

                Select::make('status')
                    ->options([
                        'facturada' => 'Facturada',
                        'enviada'   => 'Enviada',
                        'cobrada'   => 'Cobrada',
                    ])
                    ->default('facturada')
                    ->required(),

                TextInput::make('total_amount')
                    ->label('Total')
                    ->numeric()
                    ->prefix('$')
                    ->default(0)
                    ->required(),

                Textarea::make('notes')->label('Notas')->rows(2)
                    ->default(fn () => (string) config('einvoice.default_notes', '')),

                Repeater::make('items')
                    ->relationship()
                    ->label('Detalle')
                    ->schema([
                        TextInput::make('description')
                            ->label('Descripción')
                            ->required()
                            ->columnSpan(6)
                            ->default(function ($get, $record) {
                                // Si estamos editando y ya hay items guardados, no establecer default
                                if ($record && $record->exists && $record->items()->exists()) {
                                    return null;
                                }
                                
                                // Obtener el template desde la ubicación
                                $locationId = $get('location_id');
                                if (!$locationId) {
                                    return null;
                                }
                                
                                $location = \App\Models\Location::find($locationId);
                                if (!$location) {
                                    return null;
                                }
                                
                                // Obtener template
                                if (isset($location->email_preferences['invoice']['item_description'])) {
                                    $template = $location->email_preferences['invoice']['item_description'];
                                } else {
                                    // Template por defecto
                                    $template = '{{serviceTypes}} — {{location.address}} — {{month}}';
                                }
                                
                                // Reemplazar variables
                                $month = \Illuminate\Support\Carbon::now()->translatedFormat('F Y');
                                $client = $location->client;
                                $address = $location->address_text;
                                
                                $tokens = [
                                    '{{serviceTypes}}' => 'Servicios', // Por defecto, se puede mejorar después
                                    '{{location.address}}' => $address,
                                    '{{month}}' => $month,
                                    '{{client.name}}' => $client ? $client->name : '',
                                ];
                                
                                return strtr($template, $tokens);
                            })
                            ->afterStateHydrated(function ($component, $state, $get) {
                                // Si el campo está vacío y hay una ubicación, establecer el template
                                if (empty($state)) {
                                    $locationId = $get('../../location_id');
                                    if ($locationId) {
                                        $location = \App\Models\Location::find($locationId);
                                        if ($location) {
                                            if (isset($location->email_preferences['invoice']['item_description'])) {
                                                $template = $location->email_preferences['invoice']['item_description'];
                                            } else {
                                                $template = '{{serviceTypes}} — {{location.address}} — {{month}}';
                                            }
                                            
                                            $month = \Illuminate\Support\Carbon::now()->translatedFormat('F Y');
                                            $client = $location->client;
                                            $address = $location->address_text;
                                            
                                            $tokens = [
                                                '{{serviceTypes}}' => 'Servicios',
                                                '{{location.address}}' => $address,
                                                '{{month}}' => $month,
                                                '{{client.name}}' => $client ? $client->name : '',
                                            ];
                                            
                                            $component->state(strtr($template, $tokens));
                                        }
                                    }
                                }
                            }),
                        TextInput::make('quantity')->label('Cantidad')->numeric()->default(1)->step('0.01')->minValue(0)->columnSpan(2),
                        TextInput::make('unit_price')->label('Precio unitario')->numeric()->default(0)->step('0.01')->prefix('$')->columnSpan(2),
                    ])
                    ->columns(10)
                    ->minItems(1)
                    ->collapsed(false)
                    ->createItemButtonLabel('Agregar ítem'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table {
        return $table
            ->columns([
                TextColumn::make('number')->label('N°')->sortable()->searchable(),
                TextColumn::make('client.name')->label('Cliente')->sortable()->searchable(),
                BadgeColumn::make('status')->label('Estado')->colors([
                    'secondary' => 'facturada',
                    'warning'   => 'enviada',
                    'success'   => 'cobrada',
                    'danger'    => 'anulada',

                ]),
                TextColumn::make('location.address_text')
                    ->label('Dirección')
                    ->sortable()
                    ->searchable()
                    ->wrap(),
                TextColumn::make('total_amount')->label('Total')->money('ars', true)->sortable(),
                TextColumn::make('paid_sum')
                    ->label('Pagado')
                    ->money('ars', true)
                    ->sortable(),
                TextColumn::make('saldo')
                    ->label('Saldo')
                    ->state(fn (Invoice $r) => (float) $r->total_amount - (float) ($r->paid_sum ?? 0))
                    ->money('ars', true)
                    ->sortable(false),
                TextColumn::make('last_payment_at')
                    ->label('Último pago')
                    ->state(function (Invoice $r) {
                        $dates = $r->allocations->map(fn ($a) => $a->payment?->paid_at)->filter();
                        $last  = $dates->max();
                        return $last ? \Illuminate\Support\Carbon::parse($last)->format('Y-m-d') : null;
                    })
                    ->sortable(false),

                TextColumn::make('issued_at')->label('Emisión')->dateTime('Y-m-d H:i')->sortable(),
                TextColumn::make('cert_path')
                    ->label('Certificado')
                    ->formatStateUsing(function (Invoice $record) {
                        if ($record->cert_path && \Storage::disk('public')->exists($record->cert_path)) {
                            return 'Adjuntado';
                        }
                        return 'Sin adjuntar';
                    })
                    ->sortable(false),
            ])

            ->modifyQueryUsing(function (Builder $query) {
                // Obtener ID del usuario histórico una vez
                $historicalUserId = \App\Models\User::where('email', 'historico@migracion.local')->value('id');
                
                $query->withSum('allocations as paid_sum', 'amount')
                    ->with(['allocations.payment'])
                    // Agregar subconsulta para verificar si es histórica (más eficiente que cargar todas las relaciones)
                    ->when($historicalUserId, function ($q) use ($historicalUserId) {
                        // Usar addSelect para no sobrescribir el select por defecto
                        $q->addSelect([
                            'is_historical' => DB::raw("(
                                SELECT COUNT(*) > 0
                                FROM invoice_service 
                                INNER JOIN services ON services.id = invoice_service.service_id 
                                WHERE invoice_service.invoice_id = invoices.id 
                                AND services.technician_id = " . (int)$historicalUserId . "
                            )")
                        ]);
                    });
            })
            
            ->defaultSort('issued_at', 'desc') // Ordenar por fecha de emisión descendente
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25) // Paginación por defecto
            
            ->recordClasses(function (Invoice $record) {
                // Resaltar filas de invoices históricas con fondo amarillo/naranja más visible
                $value = $record->getAttribute('is_historical');
                $isHistorical = (bool) ($value ?? false);
                
                if ($isHistorical) {
                    return 'bg-amber-50 dark:bg-amber-900/20 border-l-4 border-amber-400';
                }
                
                return null;
            })

            ->filters([
                Tables\Filters\Filter::make('payment_cuit')
                    ->label('CUIT de pago')
                    ->form([
                        TextInput::make('cuit')
                            ->label('CUIT')
                            ->placeholder('Ingresar CUIT de pago'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        $cuit = trim($data['cuit'] ?? '');
                        if ($cuit === '')
                            return $query;
                        $cuit = preg_replace('/\D/', '', $cuit);
                        $locationIds = ClientPaymentCuit::query()
                            ->where('cuit', 'like', "%$cuit%")
                            ->pluck('location_id');
                        return $query->whereIn('invoices.location_id', $locationIds);
                    })->visible(),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Estado')
                    ->visible()
                    ->options([
                        'facturada' => 'Facturada',
                        'enviada'   => 'Enviada',
                        'cobrada'   => 'Cobrada',
                        'anulada'   => 'Anulada',
                    ]),

                Tables\Filters\SelectFilter::make('client_id')
                    ->label('Cliente')
                    ->relationship('client', 'name')
                    ->searchable(),

                Tables\Filters\SelectFilter::make('location_id')
                    ->label('Ubicación')
                    ->relationship('location', 'address_text')
                    ->searchable(),

                Tables\Filters\Filter::make('rango_emision')
                    ->label('Emisión')
                    ->form([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('to')->label('Hasta'),
                    ])
                    ->query(function (Builder $q, array $data) {
                        return $q
                            ->when($data['from'] ?? null, fn ($qq, $d) => $qq->whereDate('issued_at', '>=', $d))
                            ->when($data['to'] ?? null,   fn ($qq, $h) => $qq->whereDate('issued_at', '<=', $h));
                    }),

                Tables\Filters\Filter::make('con_saldo')
                    ->label('Con saldo pendiente')
                    ->query(fn (Builder $q) =>
                        $q->whereRaw('COALESCE(invoices.total_amount,0) > COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa WHERE pa.invoice_id = invoices.id), 0)')
                    ),

                Tables\Filters\Filter::make('rango_pago')
                    ->label('Pago')
                    ->form([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('to')->label('Hasta'),
                    ])
                    ->query(function (Builder $q, array $data) {
                        $from = $data['from'] ?? null;
                        $to   = $data['to'] ?? null;

                        if (!$from && !$to) {
                            return $q;
                        }

                        return $q->whereIn('id', function ($sub) use ($from, $to) {
                            $sub->select('pa.invoice_id')
                                ->from('payment_allocations as pa')
                                ->join('payments as p', 'p.id', '=', 'pa.payment_id')
                                ->when($from, fn ($s, $d) => $s->whereDate('p.paid_at', '>=', $d))
                                ->when($to,   fn ($s, $h) => $s->whereDate('p.paid_at', '<=', $h));
                        });
                    }),
            ])
            ->persistFiltersInSession()
            ->filtersFormColumns(3)
            ->actions([
                // Acciones principales agrupadas
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('enviarEmail')
                    ->label(fn (Invoice $r) => in_array($r->status, ['enviada', 'cobrada']) ? 'Reenviar' : 'Enviar por email')
                    ->icon('heroicon-o-paper-airplane')
                    ->authorize(fn (Invoice $r) => auth()->user()->can('email', $r))
                    ->visible(fn (Invoice $r) => !static::isHistorical($r) && filled($r->afip_cae) && in_array($r->status, ['facturada', 'enviada', 'cobrada']))
                    ->form(function (Invoice $r) {
                        $prefs = $r->location?->email_preferences ?? [];
                        $subjectTemplate = data_get($prefs, 'invoice.subject')
                            ?? ('Factura {{invoice.number}} – FumigacionesNorte');
                        $bodyTemplate = data_get($prefs, 'invoice.body')
                            ?? "Hola {{client.name}},\nAdjuntamos la factura {{invoice.number}} por \${{invoice.total}} correspondiente a {{invoice.date}} en {{location.address}}.\nSaludos, FumigacionesNorte.";
                        $attachDefault = (bool) data_get($prefs, 'invoice.attach_certs', true);

                        // Preparar tokens para el preview
                        $issuedDate = $r->issued_at ?? now();
                        $user = auth()->user();
                        
                        // Limpiar el HTML de la firma para el preview
                        $signatureHtmlClean = $user?->signature_html ?? '';
                        if ($signatureHtmlClean) {
                            $signatureHtmlClean = preg_replace('/^.*?<body[^>]*>/is', '', $signatureHtmlClean);
                            $signatureHtmlClean = preg_replace('/<\/body>.*$/is', '', $signatureHtmlClean);
                            $signatureHtmlClean = trim($signatureHtmlClean);
                        }
                        
                        $tokensForPreview = [
                            '{{client.name}}'      => $r->client->name ?? '',
                            '{{invoice.number}}'   => ($r->number ?: '#' . $r->id),
                            '{{invoice.total}}'    => number_format((float)$r->total_amount, 2, ',', '.'),
                            '{{invoice.date}}'     => optional($r->issued_at)->format('Y-m-d') ?? now()->format('Y-m-d'),
                            '{{invoice.month}}'    => \Illuminate\Support\Carbon::parse($issuedDate)->locale('es')->translatedFormat('F'),
                            '{{location.address}}' => $r->location?->address_text ?? '',
                            '{{signature}}'        => $signatureHtmlClean,
                        ];
                        
                        // Para el campo editable, NO reemplazar nada, mostrar el template original
                        $subjectDefault = $subjectTemplate;
                        $bodyDefault = $bodyTemplate;

                        // Generar el preview HTML completo con todas las variables reemplazadas
                        $bodyPreviewHtml = nl2br(strtr($bodyTemplate, $tokensForPreview));
                        
                        return [
                            Forms\Components\TagsInput::make('to')->label('Para')
                                ->placeholder('email@dominio.com')
                                ->default((array)($r->client->emails ?? []))
                                ->required(),
                            Forms\Components\TextInput::make('subject')->label('Asunto')
                                ->default($subjectDefault)->required(),
                            Forms\Components\Textarea::make('body')->label('Cuerpo (editable)')
                                ->default($bodyDefault)->rows(6)->required()
                                ->helperText('Variables: {{client.name}}, {{invoice.number}}, {{invoice.total}}, {{invoice.date}}, {{invoice.month}}, {{location.address}}, {{signature}}')
                                ->columnSpanFull(),
                            Forms\Components\Placeholder::make('body_preview')
                                ->label('Vista previa del correo electrónico')
                                ->content(new \Illuminate\Support\HtmlString(
                                    '<div style="border: 1px solid #e5e7eb; border-radius: 0.5rem; padding: 1.5rem; background: #fafafa; font-family: system-ui, -apple-system, sans-serif; line-height: 1.6; max-height: 400px; overflow-y: auto;">' 
                                    . '<div style="background: white; padding: 1rem; border-radius: 0.25rem;">'
                                    . $bodyPreviewHtml
                                    . '</div>'
                                    . '</div>'
                                ))
                                ->columnSpanFull(),
                            Forms\Components\Toggle::make('attach_certs')->label('Adjuntar certificados de servicios')
                                ->default($attachDefault),
                        ];
                    })
                    ->action(function (Invoice $r, array $data) {
                        app(\App\Services\InvoicePdfService::class)->ensure($r);
                        $issuedDate = $r->issued_at ?? now();
                        $user = auth()->user();
                        
                        // Limpiar el HTML de la firma: remover doctype, html, head, body tags
                        $signatureHtml = $user?->signature_html ?? '';
                        if ($signatureHtml) {
                            // Remover todo hasta <body> y desde </body> hasta el final
                            $signatureHtml = preg_replace('/^.*?<body[^>]*>/is', '', $signatureHtml);
                            $signatureHtml = preg_replace('/<\/body>.*$/is', '', $signatureHtml);
                            // Remover espacios en blanco extra al inicio y final
                            $signatureHtml = trim($signatureHtml);
                        }
                        
                        $tokens = [
                            '{{client.name}}'      => $r->client->name,
                            '{{invoice.number}}'   => ($r->number ?: '#'.$r->id),
                            '{{invoice.total}}'    => number_format((float)$r->total_amount, 2, ',', '.'),
                            '{{invoice.date}}'     => optional($r->issued_at)->format('Y-m-d') ?? now()->format('Y-m-d'),
                            '{{invoice.month}}'    => \Illuminate\Support\Carbon::parse($issuedDate)->locale('es')->translatedFormat('F'),
                            '{{location.address}}' => $r->location?->address_text ?? '',
                            '{{signature}}'        => $signatureHtml,
                        ];
                        $subject  = strtr($data['subject'] ?? '', $tokens);
                        
                        // Reemplazar tokens primero
                        $bodyText = strtr($data['body'] ?? '', $tokens);
                        
                        // Aplicar nl2br de forma inteligente: solo a texto, no dentro de tags HTML
                        // Dividir en partes HTML y texto plano
                        $parts = preg_split('/(<[^>]+>)/s', $bodyText, -1, PREG_SPLIT_DELIM_CAPTURE);
                        $bodyHtml = '';
                        foreach ($parts as $part) {
                            // Si es un tag HTML, dejarlo como está
                            if (preg_match('/^<[^>]+>$/s', $part)) {
                                $bodyHtml .= $part;
                            } else {
                                // Si es texto, aplicar nl2br
                                $bodyHtml .= nl2br($part);
                            }
                        }

                        $to = array_values(array_filter((array)($data['to'] ?? [])));
                        if (empty($to)) {
                            \Filament\Notifications\Notification::make()->danger()->title('Agregá al menos un destinatario')->send();
                            return;
                        }

                        $sent = 0;
                        foreach ($to as $addr) {
                            \Illuminate\Support\Facades\Mail::to($addr)
                                ->send(new \App\Mail\InvoiceSent($r, $subject, $bodyHtml, (bool)($data['attach_certs'] ?? true)));
                            $sent++;
                        }

                        if ($sent > 0) {
                            $r->update(['status' => 'enviada']);

                            if ($r->location) {
                                $prefs = $r->location->email_preferences ?? [];
                                // Guardar el template original (sin reemplazar), no el valor reemplazado
                                data_set($prefs, 'invoice.subject', $data['subject'] ?? data_get($prefs, 'invoice.subject'));
                                data_set($prefs, 'invoice.body',    $data['body'] ?? data_get($prefs, 'invoice.body'));
                                data_set($prefs, 'invoice.attach_certs', (bool)($data['attach_certs'] ?? true));
                                $r->location->update(['email_preferences' => $prefs]);
                            }

                            \Filament\Notifications\Notification::make()
                                ->success()->title('Factura enviada')
                                ->body('Se envió por email y quedó marcada como enviada.')
                                ->send();
                        } else {
                            \Filament\Notifications\Notification::make()
                                ->danger()->title('No se pudo enviar el email')
                                ->body('Revisá la configuración de correo o intentá de nuevo.')
                                ->send();
                        }
                    })
                    ->successRedirectUrl(request()->fullUrl()),
                Tables\Actions\Action::make('marcarEnviada')
                    ->label('Marcar enviada')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Invoice $r) => !static::isHistorical($r) && $r->status === 'facturada')
                    ->authorize(fn (Invoice $r) => auth()->user()->can('markSent', $r))
                    ->action(fn (Invoice $r) => $r->update(['status' => 'enviada']))
                    ->successNotificationTitle('Factura marcada como enviada'),
                Tables\Actions\Action::make('emitir')
                    ->label('Emitir comprobante')
                    ->icon('heroicon-o-check-badge')
                    ->authorize(fn (Invoice $r) => auth()->user()->can('emit', $r))
                    ->visible(fn(Invoice $r) => !static::isHistorical($r) && blank($r->afip_cae))
                    ->form(function (Invoice $r) {
                        // Si es histórica, mostrar solo mensaje informativo
                        if (static::isHistorical($r)) {
                            return [
                                Forms\Components\Placeholder::make('info')
                                    ->label('')
                                    ->content('Esta factura fue creada en el sistema previo. Para verla, ir al sitio de la AFIP.')
                                    ->extraAttributes(['class' => 'text-amber-600 dark:text-amber-400 font-medium']),
                            ];
                        }
                        
                        return [
                            Forms\Components\Select::make('voucher')->label('Tipo de comprobante')
                                ->options(['FC' => 'Factura C'])
                                ->default($r->afip_voucher_type ?: config('einvoice.default_voucher','FC'))
                                ->required(),
                            Forms\Components\TextInput::make('pos')->label('Punto de venta')
                                ->numeric()->minValue(1)->default($r->afip_pos ?: config('einvoice.default_pos',2))->required(),
                            Forms\Components\Textarea::make('obs')->label('Observaciones (opcional)')->rows(2),
                        ];
                    })
                    ->action(function (Invoice $r, array $data) {
                        try {
                            // Si es histórica, no permitir emitir
                            if (static::isHistorical($r)) {
                                \Filament\Notifications\Notification::make()
                                    ->warning()
                                    ->title('Factura histórica')
                                    ->body('Esta factura fue creada en el sistema previo. Para verla, ir al sitio de la AFIP.')
                                    ->send();
                                return;
                            }
                            
                            // Cargar relaciones necesarias
                            $r->loadMissing(['client', 'location.billingData', 'items']);
                            
                            // Validar que tenga cliente
                            if (!$r->client) {
                                throw new \Exception('La factura debe tener un cliente asociado');
                            }
                            
                            $issued = $r->issued_at ?: now();

                            if (blank($r->period_from)) { $r->period_from = (clone $issued); }
                            if (blank($r->period_to))   { $r->period_to   = (clone $issued)->addMonth(); }
                            if (blank($r->due_at))      { $r->due_at      = (clone $issued)->addMonth(); }
                            if (blank($r->concept))     { $r->concept     = (int) config('einvoice.default_concept', 2); }

                            if ((float)($r->total_amount ?? 0) <= 0 && $r->items->count() > 0) {
                                $sum = $r->items->sum(fn($it) => (float)$it->quantity * (float)$it->unit_price);
                                $r->total_amount = round($sum, 2);
                            }

                            $r->save();

                            $voucher = (string)($data['voucher'] ?? config('einvoice.default_voucher','FC'));
                            $pos     = (int)($data['pos'] ?? config('einvoice.default_pos',2));

                            $res = app(\App\Services\EInvoiceService::class)->issue($r, $pos, $voucher);
                        } catch (\Throwable $e) {
                            \Log::error('Error al emitir comprobante AFIP', [
                                'invoice_id' => $r->id ?? 'unknown',
                                'error' => $e->getMessage(),
                                'trace' => $e->getTraceAsString(),
                                'file' => $e->getFile(),
                                'line' => $e->getLine(),
                            ]);
                            
                            \Filament\Notifications\Notification::make()
                                ->danger()->title('Error al emitir')
                                ->body($e->getMessage() . ' (Revisar logs para más detalles)')
                                ->send();
                            return;
                        }

                        $r->update([
                            'afip_pos'           => $pos,
                            'afip_voucher_type'  => $voucher,
                            'number'             => $res['number'] ?? $r->number,
                            'afip_cae'           => $res['cae'] ?? null,
                            'afip_cae_due_at'    => $res['cae_due_at'] ?? null,
                            'afip_meta'          => $res['meta'] ?? null,
                        ]);

                        // Generar PDF automáticamente cuando se emite el comprobante
                        app(\App\Services\InvoicePdfService::class)->make($r);

                        \Filament\Notifications\Notification::make()
                            ->success()->title('Comprobante emitido')
                            ->body('Se asignó número y CAE (modo ' . config('einvoice.mode') . ') y se generó el PDF.')
                            ->send();
                    })
                    ->successRedirectUrl(request()->fullUrl()),
                    
                    Tables\Actions\Action::make('emitirNC')
                        ->label('Emitir Nota de Crédito')
                        ->icon('heroicon-o-minus-circle')
                        ->authorize(fn (Invoice $r) => auth()->user()->can('creditNote', $r))
                        ->visible(fn(Invoice $r) => !static::isHistorical($r) && filled($r->afip_cae) && $r->status !== 'anulada')
                ->form(function (Invoice $r) {
                    $defaultPos = $r->afip_pos ?: config('einvoice.default_pos', 1);
                    return [
                        Forms\Components\TextInput::make('amount')
                            ->label('Importe a acreditar')
                            ->numeric()->prefix('$')
                            ->default((float) $r->total_amount)
                            ->required(),
                        Forms\Components\TextInput::make('pos')
                            ->label('Punto de venta')
                            ->numeric()->minValue(1)->default($defaultPos)->required(),
                        Forms\Components\Select::make('voucher')
                            ->label('Tipo de NC')
                            ->options(['NCC' => 'Nota de Crédito C'])
                            ->default('NCC')
                            ->required(),
                    ];
                })
                ->action(function (Invoice $r, array $data) {
                    $amount  = (float) ($data['amount'] ?? 0);
                    $pos     = (int)   ($data['pos'] ?? config('einvoice.default_pos',1));
                    $voucher = (string)($data['voucher'] ?? 'NCC');

                    if ($amount <= 0) {
                        \Filament\Notifications\Notification::make()
                            ->danger()->title('Importe inválido')
                            ->body('El importe debe ser mayor a 0.')
                            ->send();
                        return;
                    }

                    try {
                        $res = app(\App\Services\EInvoiceService::class)->issueCreditNote($r, $pos, $voucher, $amount);
                    } catch (\Throwable $e) {
                        \Filament\Notifications\Notification::make()
                            ->danger()->title('Error al emitir NC')
                            ->body($e->getMessage())
                            ->send();
                        return;
                    }

                    $cn = \App\Models\CreditNote::create([
                        'invoice_id'   => $r->id,
                        'number'       => $res['number'] ?? null,
                        'pos'          => $pos,
                        'voucher_alias'=> $voucher,
                        'amount'       => $amount,
                        'cae'          => $res['cae'] ?? null,
                        'cae_due_at'   => $res['cae_due_at'] ?? null,
                        'meta'         => $res['meta'] ?? null,
                    ]);
                    if ($amount + 0.0001 >= (float) $r->total_amount) {
                        $r->update(['status' => 'anulada']);
                    }

                    \Filament\Notifications\Notification::make()
                        ->success()->title('Nota de Crédito emitida')
                        ->body('Se emitió la NC ' . ($cn->number ?? '') . ' y quedó registrada.')
                        ->send();
                    })
                    ->successRedirectUrl(request()->fullUrl()),

                    Tables\Actions\Action::make('verPdf')
                    ->label('Ver')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (Invoice $r) => !static::isHistorical($r) && filled($r->afip_cae) && filled($r->pdf_path) && $r->status !== 'anulada')
                    ->authorize(fn (Invoice $r) => auth()->user()->can('viewPdf', $r))
                    ->url(function (Invoice $r) {
                        $disk = \Storage::disk('public');
                        $v = $disk->exists($r->pdf_path) ? $disk->lastModified($r->pdf_path) : time();
                        return \Storage::url($r->pdf_path) . '?v=' . $v;
                    }, shouldOpenInNewTab: true),

                    Tables\Actions\Action::make('marcarCobrada')
                    ->label('Marcar cobrada')
                    ->visible(function (Invoice $r) {
                        if (static::isHistorical($r)) {
                            // Para facturas históricas, solo mostrar si está en estado "enviada"
                            return $r->status === 'enviada';
                        }
                        // Para facturas normales, mostrar si está en "facturada" o "enviada"
                        return in_array($r->status, ['facturada', 'enviada']);
                    })
                    ->authorize(fn (Invoice $r) => auth()->user()->can('collect', $r))
                    ->form([
                        Forms\Components\DatePicker::make('paid_at')->label('Fecha de pago')->required(),
                        Forms\Components\Select::make('method')->label('Método')->options([
                            'transferencia' => 'Transferencia',
                            'efectivo'      => 'Efectivo',
                        ])->default('transferencia')->required(),
                        Forms\Components\TextInput::make('amount')->label('Importe')->numeric()
                            ->prefix('$')->default(fn (Invoice $r) => $r->total_amount)->required(),
                        Forms\Components\Textarea::make('notes')->label('Notas')->rows(2),
                    ])
                    ->action(function (Invoice $r, array $data) {
                        DB::transaction(function () use ($r, $data) {
                            $amount = (float) $data['amount'];

                            $p = Payment::create([
                                'client_id' => $r->client_id,
                                'paid_at'   => $data['paid_at'],
                                'method'    => $data['method'],
                                'amount'    => $amount,
                                'notes'     => $data['notes'] ?? null,
                            ]);

                            PaymentAllocation::create([
                                'payment_id' => $p->id,
                                'invoice_id' => $r->id,
                                'amount'     => $amount,
                            ]);

                            $allocated = (float) $r->allocations()->sum('amount');
                            $status = $allocated + 0.0001 >= (float) $r->total_amount ? 'cobrada' : 'enviada';
                            $r->update(['status' => $status]);
                        });

                        Notification::make()->success()
                            ->title('Pago registrado')
                            ->body('Se actualizó el estado de la factura según el saldo.')
                            ->send();
                    }),
                    
                    // Acciones de certificado (solo para facturas no históricas)
                    Tables\Actions\Action::make('verCertificado')
                        ->label('Ver certificado')
                        ->icon('heroicon-o-eye')
                        ->visible(fn (Invoice $r) => !static::isHistorical($r) && $r->cert_path && \Storage::disk('public')->exists($r->cert_path) && $r->status !== 'anulada')
                        ->url(fn (Invoice $r) => \Storage::url($r->cert_path), shouldOpenInNewTab: true),
                    
                    Tables\Actions\Action::make('adjuntarCertificado')
                        ->label('Adjuntar certificado')
                        ->icon('heroicon-o-paper-clip')
                        ->visible(fn (Invoice $r) => !static::isHistorical($r) && (!$r->cert_path || !\Storage::disk('public')->exists($r->cert_path)) && $r->status !== 'anulada')
                        ->authorize(fn (Invoice $r) => auth()->user()->can('update', $r))
                        ->form([
                            Forms\Components\FileUpload::make('cert_path')
                                ->label('Archivo PDF')
                                ->disk('public')
                                ->directory('certificados')
                                ->preserveFilenames()
                                ->visibility('public')
                                ->acceptedFileTypes(['application/pdf'])
                                ->maxSize(10240)
                                ->required(),
                        ])
                        ->action(function (Invoice $record, array $data) {
                            $record->update(['cert_path' => $data['cert_path']]);
                            \Filament\Notifications\Notification::make()
                                ->success()
                                ->title('Certificado adjuntado')
                                ->body('Se guardó el certificado PDF para la factura.')
                                ->send();
                        }),
                    
                    Tables\Actions\Action::make('actualizarCertificado')
                        ->label('Actualizar certificado')
                        ->icon('heroicon-o-pencil-square')
                        ->visible(fn (Invoice $r) => !static::isHistorical($r) && $r->cert_path && \Storage::disk('public')->exists($r->cert_path) && $r->status !== 'anulada')
                        ->authorize(fn (Invoice $r) => auth()->user()->can('update', $r))
                        ->form([
                            Forms\Components\FileUpload::make('cert_path')
                                ->label('Archivo PDF')
                                ->disk('public')
                                ->directory('certificados')
                                ->preserveFilenames()
                                ->visibility('public')
                                ->acceptedFileTypes(['application/pdf'])
                                ->maxSize(10240)
                                ->required(),
                        ])
                        ->action(function (Invoice $record, array $data) {
                            $record->update(['cert_path' => $data['cert_path']]);
                            \Filament\Notifications\Notification::make()
                                ->success()
                                ->title('Certificado actualizado')
                                ->body('Se actualizó el certificado PDF para la factura.')
                                ->send();
                        }),
                    
                    Tables\Actions\DeleteAction::make()
                        ->icon('heroicon-o-trash')
                        ->visible(fn (Invoice $r) => !static::isHistorical($r)),
                ])
                    ->label('Acciones')
                    ->icon('heroicon-o-bolt')
                    ->color('gray'),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make()->authorize('deleteAny'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'edit'   => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}
