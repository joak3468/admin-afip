<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PaymentResource\Pages;
use App\Filament\Resources\PaymentResource\RelationManagers;
use App\Models\Payment;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Forms\Components\{Select, TextInput, Textarea, DatePicker, Section};
use Filament\Tables\Columns\{TextColumn};


class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';
    protected static ?string $navigationLabel = 'Pagos';
    protected static ?string $title           = 'Pagos';
    protected static ?string $pluralModelLabel = 'Pagos';

public static function form(Form $form): Form
{
    return $form->schema([
        Section::make('Pago')->schema([
            Select::make('client_id')->relationship('client','name')->required()->searchable()->preload(),
            DatePicker::make('paid_at')->label('Fecha de pago')->required(),
            Select::make('method')->label('Método')->options([
                'transferencia'=>'Transferencia',
                'efectivo'=>'Efectivo',
            ])->default('transferencia')->required(),
            TextInput::make('amount')->label('Importe')->numeric()->prefix('$')->required(),
            Textarea::make('notes')->label('Notas')->rows(2),
        ])->columns(2),
    ]);
}


public static function table(Table $table): Table
{
    return $table
        ->columns([
            TextColumn::make('client.name')->label('Cliente')->sortable()->searchable(),
            TextColumn::make('paid_at')->label('Fecha')->date()->sortable(),
            TextColumn::make('method')->label('Método'),
            TextColumn::make('amount')->label('Importe')->money('ars', true)->sortable(),
        ])
        ->filters([])
        ->actions([
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make(),
        ])
        ->bulkActions([
            Tables\Actions\DeleteBulkAction::make()->authorize('deleteAny'),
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
            'index' => Pages\ListPayments::route('/'),
            'create' => Pages\CreatePayment::route('/create'),
            'edit' => Pages\EditPayment::route('/{record}/edit'),
        ];
    }
}
