<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClientPaymentCuitResource\Pages;
use App\Filament\Resources\ClientPaymentCuitResource\RelationManagers;
use App\Models\ClientPaymentCuit;
use Filament\Forms;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ClientPaymentCuitResource extends Resource
{
    protected static ?string $model = ClientPaymentCuit::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationLabel = 'CUIT clientes';
    protected static ?string $title           = 'CUIT clientes';
    protected static ?string $pluralModelLabel = 'CUIT clientes';

    public static function form(Form $form): Form
    {
        return $form->schema([
                Section::make('CUIT Cliente')->schema([
                    Forms\Components\Select::make('client_id')
                        ->label('Cliente')
                        ->relationship('client','name')
                        ->live()
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\Select::make('location_id')
                        ->label('Ubicación')
                        ->options(fn (callable $get) => 
                        $get('client_id') ? \App\Models\Location::where('client_id', $get('client_id'))->pluck('address_text', 'id') : []) 
                        ->searchable()
                        ->required(),
                    Forms\Components\TextInput::make('cuit')
                        ->label('CUIT')
                        ->maxLength(20)
                        ->required(),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Cliente')
                    ->sortable()
                    ->searchable(),

                Tables\Columns\TextColumn::make('location.address_text')
                    ->label('Ubicación')
                    ->sortable()
                    ->searchable()
                    ->wrap()
                    ->extraAttributes(['class' => 'text-wrap']),
                Tables\Columns\TextColumn::make('cuit')
                    ->label('CUIT')
                    ->sortable()
                    ->searchable(),
                
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('Cliente')
                    ->relationship('client', 'name'),
                Tables\Filters\SelectFilter::make('location_id')
                    ->label('Ubicación')
                    ->options(\App\Models\Location::orderBy('address_text')
                        ->pluck('address_text', 'id')
                        ->toArray())
                    ->relationship('location', 'address_text'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                ]),
            ])
            ->defaultSort('created_at', 'desc');;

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
            'index' => Pages\ListClientPaymentCuits::route('/'),
            'create' => Pages\CreateClientPaymentCuit::route('/create'),
            'edit' => Pages\EditClientPaymentCuit::route('/{record}/edit'),
        ];
    }
}
