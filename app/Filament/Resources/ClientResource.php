<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClientResource\Pages;
use App\Models\Client;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms\Components\{TextInput, Select, TagsInput, Section};
use Filament\Tables\Columns\{TextColumn, BadgeColumn};
use Illuminate\Database\Eloquent\Builder;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;
    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationLabel = 'Clientes';
    protected static ?string $title           = 'Clientes';
    protected static ?string $pluralModelLabel = 'Clientes';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Cliente')->schema([
                TextInput::make('name')
                    ->label('Nombre comercial')
                    ->required()
                    ->maxLength(255),

                TagsInput::make('emails')->label('Emails'),

                TextInput::make('whatsapp')->label('WhatsApp')->maxLength(30),

                Select::make('status')->label('Estado')
                    ->options(['active' => 'Activo', 'inactive' => 'Inactivo'])
                    ->required()
                    ->default('active'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nombre comercial')->searchable()->sortable(),
                BadgeColumn::make('status')->label('Estado')->colors([
                    'success' => 'active',
                    'secondary' => 'inactive',
                ]),
                TextColumn::make('created_at')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('email')
                    ->label('Email')
                    ->visible()
                    ->form([
                        TextInput::make('email')
                            ->label('Email')
                            ->placeholder('Buscar por email'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        $email = trim($data['email'] ?? '');
                        if ($email === '') {
                            return $query;
                        }
                        return $query->whereRaw('emails LIKE ?', ["%{$email}%"]);
                    }),
                Tables\Filters\Filter::make('whatsapp')
                    ->label('Teléfono (WhatsApp)')
                    ->visible()
                    ->form([
                        TextInput::make('whatsapp')
                            ->label('Teléfono')
                            ->placeholder('Buscar por número de teléfono'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        $whatsapp = trim($data['whatsapp'] ?? '');
                        if ($whatsapp === '') {
                            return $query;
                        }
                        return $query->where('whatsapp', 'like', "%{$whatsapp}%");
                    }),
            ])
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
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit'   => Pages\EditClient::route('/{record}/edit'),
        ];
    }
}
