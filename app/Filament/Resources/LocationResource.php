<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LocationResource\Pages;
use App\Filament\Resources\LocationResource\RelationManagers;
use App\Models\Location;
use App\Models\LocationBillingData;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Forms\Components\{Select, Textarea, Section, TextInput, Toggle, Grid};
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';
    protected static ?string $navigationLabel = 'Ubicaciones';
    protected static ?string $title           = 'Ubicaciones';
    protected static ?string $pluralModelLabel = 'Ubicaciones';
    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Ubicación')->schema([
                Select::make('client_id')->label('Cliente')
                ->relationship('client','name')->searchable()->preload()->required(),
                Textarea::make('address_text')->label('Dirección / referencia')->rows(3)->required(),
                Textarea::make('notes')->label('Notas')->rows(2),
            ]),
            Section::make('Datos de Facturación')
                ->description('Datos de facturación específicos para esta ubicación (CUIT, razón social, condición IVA)')
                ->schema([
                    Toggle::make('has_billing_data')
                        ->label('Habilitar datos de facturación para esta ubicación')
                        ->live()
                        ->default(false)
                        ->afterStateHydrated(function ($component, $state, $record) {
                            if ($record && $record->billingData) {
                                $component->state($record->billingData->has_billing_data ?? false);
                            }
                        }),
                    Grid::make(2)
                        ->schema([
                            TextInput::make('billing_cuit')
                                ->label('CUIT')
                                ->maxLength(20)
                                ->visible(fn ($get) => $get('has_billing_data'))
                                ->afterStateHydrated(function ($component, $state, $record) {
                                    if ($record && $record->billingData) {
                                        $component->state($record->billingData->cuit);
                                    }
                                }),
                            TextInput::make('billing_razon_social')
                                ->label('Razón Social (AFIP)')
                                ->maxLength(255)
                                ->visible(fn ($get) => $get('has_billing_data'))
                                ->afterStateHydrated(function ($component, $state, $record) {
                                    if ($record && $record->billingData) {
                                        $component->state($record->billingData->razon_social);
                                    }
                                }),
                            Select::make('billing_iva_condition')
                                ->label('Condición IVA')
                                ->options(['RI' => 'Responsable Inscripto', 'CF' => 'Consumidor Final'])
                                ->default('CF')
                                ->visible(fn ($get) => $get('has_billing_data'))
                                ->afterStateHydrated(function ($component, $state, $record) {
                                    if ($record && $record->billingData) {
                                        $component->state($record->billingData->iva_condition ?? 'CF');
                                    }
                                }),
                        ]),
                ])
                ->collapsible()
                ->collapsed(),
            Section::make('Templates de Email')
                ->description('Templates por defecto para el envío de facturas por email. Puedes usar variables: {{client.name}}, {{invoice.number}}, {{invoice.total}}, {{invoice.date}}, {{invoice.month}}, {{location.address}}, {{signature}}')
                ->schema([
                    Forms\Components\TextInput::make('email_preferences.invoice.subject')
                        ->label('Asunto por defecto')
                        ->afterStateHydrated(function ($component, $state, $record) {
                            // Si hay un registro y tiene un valor guardado, usarlo
                            if ($record && isset($record->email_preferences['invoice']['subject']) && !empty($record->email_preferences['invoice']['subject'])) {
                                $component->state($record->email_preferences['invoice']['subject']);
                            } 
                            // Si no hay estado o está vacío, usar el valor por defecto
                            elseif (empty($state)) {
                                $component->state('Factura {{invoice.number}} – FumigacionesNorte');
                            }
                        })
                        ->default('Factura {{invoice.number}} – FumigacionesNorte')
                        ->helperText('Variables disponibles: {{client.name}}, {{invoice.number}}, {{invoice.total}}, {{invoice.date}}, {{invoice.month}}, {{location.address}}, {{signature}}'),
                    Forms\Components\Textarea::make('email_preferences.invoice.body')
                        ->label('Cuerpo por defecto')
                        ->rows(6)
                        ->afterStateHydrated(function ($component, $state, $record) {
                            // Si hay un registro y tiene un valor guardado, usarlo
                            if ($record && isset($record->email_preferences['invoice']['body']) && !empty($record->email_preferences['invoice']['body'])) {
                                $component->state($record->email_preferences['invoice']['body']);
                            }
                            // Si no hay estado o está vacío, usar el valor por defecto
                            elseif (empty($state)) {
                                $component->state("Hola {{client.name}},\nAdjuntamos la factura {{invoice.number}} por \${{invoice.total}} correspondiente a {{invoice.date}} en {{location.address}}.\nSaludos, FumigacionesNorte.");
                            }
                        })
                        ->default("Hola {{client.name}},\nAdjuntamos la factura {{invoice.number}} por \${{invoice.total}} correspondiente a {{invoice.date}} en {{location.address}}.\nSaludos, FumigacionesNorte.")
                        ->helperText('Variables disponibles: {{client.name}}, {{invoice.number}}, {{invoice.total}}, {{invoice.date}}, {{invoice.month}}, {{location.address}}, {{signature}}'),
                    Forms\Components\Toggle::make('email_preferences.invoice.attach_certs')
                        ->label('Adjuntar certificados por defecto')
                        ->default(function ($record) {
                            if ($record && isset($record->email_preferences['invoice']['attach_certs'])) {
                                return (bool)$record->email_preferences['invoice']['attach_certs'];
                            }
                            return true;
                        }),
                    Forms\Components\TextInput::make('email_preferences.invoice.item_description')
                        ->label('Descripción de items por defecto')
                        ->afterStateHydrated(function ($component, $state, $record) {
                            if ($record && isset($record->email_preferences['invoice']['item_description']) && !empty($record->email_preferences['invoice']['item_description'])) {
                                $component->state($record->email_preferences['invoice']['item_description']);
                            } elseif (empty($state)) {
                                $component->state('{{serviceTypes}} — {{location.address}} — {{month}}');
                            }
                        })
                        ->default('{{serviceTypes}} — {{location.address}} — {{month}}')
                        ->helperText('Variables disponibles: {{serviceTypes}}, {{location.address}}, {{month}}, {{client.name}}'),
                ])
                ->collapsible()
                ->collapsed(),
        ]);
    }


    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('client.name')->label('Cliente')->sortable()->searchable(),
                TextColumn::make('address_text')->label('Dirección')->limit(50)->wrap(),
                TextColumn::make('created_at')->dateTime(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('Cliente')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->visible(),
                Tables\Filters\Filter::make('busqueda')
                    ->label('Palabras clave')
                    ->visible()
                    ->form([
                        TextInput::make('texto')
                            ->label('Palabras clave')
                            ->placeholder('Buscar en dirección o notas'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        $texto = trim($data['texto'] ?? '');
                        if ($texto === '') {
                            return $query;
                        }
                        return $query->where(function ($q) use ($texto) {
                            $q->where('address_text', 'like', "%{$texto}%")
                              ->orWhere('notes', 'like', "%{$texto}%");
                        });
                    }),
                Tables\Filters\Filter::make('cuit')
                    ->label('CUIT')
                    ->visible()
                    ->form([
                        TextInput::make('cuit')
                            ->label('CUIT')
                            ->placeholder('Buscar por CUIT'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        $cuit = trim($data['cuit'] ?? '');
                        if ($cuit === '') {
                            return $query;
                        }
                        // Limpiar el CUIT (remover guiones y espacios)
                        $cuit = preg_replace('/\D/', '', $cuit);
                        if (empty($cuit)) {
                            return $query;
                        }
                        // Buscar en LocationBillingData
                        return $query->whereHas('billingData', function ($q) use ($cuit) {
                            $q->where('cuit', 'like', "%{$cuit}%");
                        });
                    }),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->persistFiltersInSession()
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()->authorize('deleteAny'),
                ]),
            ])->defaultSort('created_at', 'desc');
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
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}
