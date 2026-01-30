<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationGroup = 'Seguridad';

    public static function canViewAny(): bool { return auth()->user()?->can('users.manage_roles') ?? false; }
    public static function shouldRegisterNavigation(): bool { return static::canViewAny(); }
    public static function canCreate(): bool { return static::canViewAny(); }
    public static function canEdit($record): bool { return static::canViewAny(); }
    public static function canDelete($record): bool { return static::canViewAny(); }
    public static function canDeleteAny(): bool { return static::canViewAny(); }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Usuario')->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                Forms\Components\DateTimePicker::make('email_verified_at')
                    ->label('Email verificado')
                    ->seconds(false),

                Forms\Components\TextInput::make('password')
                    ->label('Contraseña')
                    ->password()
                    ->revealable()
                    ->required(fn (string $context) => $context === 'create')
                    ->confirmed()
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? Hash::make($state) : null)
                    ->dehydrated(fn ($state) => filled($state)),

                Forms\Components\TextInput::make('password_confirmation')
                    ->label('Confirmar contraseña')
                    ->password()
                    ->revealable()
                    ->dehydrated(false)
                    ->requiredWith('password'),

                Forms\Components\Select::make('boss_id')
                    ->label('Jefe')
                    ->relationship('boss', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn () => auth()->user()?->hasRole('Super Admin'))
                    ->helperText('Solo el Super Admin puede definir la jerarquía'),
            ])->columns(2),

            Forms\Components\Section::make('Firma de Email')
                ->description('Firma HTML que se agregará automáticamente en los emails de facturas cuando uses {{signature}} en el template')
                ->schema([
                    Forms\Components\Textarea::make('signature_html')
                        ->label('Firma HTML')
                        ->rows(10)
                        ->helperText('Puedes usar HTML para formatear tu firma. Se insertará en los emails cuando uses {{signature}} en el template.')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Roles y Permisos')->schema([
                Forms\Components\Select::make('roles')
                    ->label('Roles')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->visible(fn () => auth()->user()?->can('users.manage_roles') ?? false),

                Forms\Components\Select::make('permissions')
                    ->label('Permisos directos')
                    ->relationship('permissions', 'name')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->visible(fn () => auth()->user()?->can('users.manage_roles') ?? false),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('email')->label('Email')->searchable()->sortable(),
                Tables\Columns\TagsColumn::make('roles.name')->label('Roles'),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\Action::make('loginAs')
                    ->label('Conectarse como')
                    ->icon('heroicon-o-arrow-right-on-rectangle')
                    ->color('success')
                    ->visible(fn (User $r) => auth()->user()?->can('users.manage_roles') ?? false && auth()->id() !== $r->id)
                    ->requiresConfirmation()
                    ->modalHeading('Conectarse como usuario')
                    ->modalDescription(fn (User $r) => "¿Estás seguro de que querés conectarte como {$r->name} ({$r->email})?")
                    ->action(function (User $r) {
                        session(['impersonator_id' => auth()->id()]);
                        
                        auth()->login($r);
                        
                        \Filament\Notifications\Notification::make()
                            ->success()
                            ->title('Conectado')
                            ->body("Te conectaste como {$r->name}")
                            ->send();
                        
                        return redirect('/admin');
                    }),
                Tables\Actions\Action::make('panelAccess')
                    ->label('Acceso a Paneles')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->color('info')
                    ->visible(fn (User $r) => auth()->user()?->can('users.manage_roles') ?? false)
                    ->form([
                        Forms\Components\Section::make('Acceso a Paneles')
                            ->description('Define qué paneles puede acceder este usuario')
                            ->schema([
                                Forms\Components\Toggle::make('can_access_admin')
                                    ->label('Puede acceder al panel de Administración')
                                    ->default(true)
                                    ->helperText('Permite acceder a /admin'),
                                Forms\Components\Toggle::make('can_access_operation')
                                    ->label('Puede acceder al panel de Operación')
                                    ->default(false)
                                    ->helperText('Permite acceder a /operation')
                                    ->live(),
                            ]),
                        Forms\Components\Section::make('Permisos del Panel de Operación')
                            ->description('Solo aplica si tiene acceso al panel de operación')
                            ->schema([
                                Forms\Components\Toggle::make('can_access_calendar')
                                    ->label('Puede acceder al calendario')
                                    ->default(true)
                                    ->visible(fn (Get $get) => $get('can_access_operation')),
                                Forms\Components\Toggle::make('can_see_location')
                                    ->label('Puede ver dirección')
                                    ->default(true)
                                    ->visible(fn (Get $get) => $get('can_access_operation')),
                                Forms\Components\Toggle::make('can_see_description')
                                    ->label('Puede ver notas/descripción')
                                    ->default(true)
                                    ->visible(fn (Get $get) => $get('can_access_operation')),
                            ]),
                    ])
                    ->fillForm(function (User $record) {
                        $access = \App\Models\OperationAccess::firstOrCreate(
                            ['user_id' => $record->id],
                            [
                                'can_access_admin' => true,
                                'can_access_operation' => false,
                                'can_access_calendar' => true,
                                'can_see_location' => true,
                                'can_see_description' => true,
                            ]
                        );
                        return [
                            'can_access_admin' => $access->can_access_admin ?? true,
                            'can_access_operation' => $access->can_access_operation ?? false,
                            'can_access_calendar' => $access->can_access_calendar ?? true,
                            'can_see_location' => $access->can_see_location ?? true,
                            'can_see_description' => $access->can_see_description ?? true,
                        ];
                    })
                    ->action(function (User $record, array $data) {
                        \App\Models\OperationAccess::updateOrCreate(
                            ['user_id' => $record->id],
                            $data
                        );
                        \Filament\Notifications\Notification::make()
                            ->success()
                            ->title('Acceso actualizado')
                            ->body('Se actualizaron los permisos de acceso a los paneles.')
                            ->send();
                    }),
                Tables\Actions\EditAction::make()
                    ->visible(fn (User $r) => auth()->user()?->can('users.manage_roles') ?? false),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (User $r) => auth()->user()?->can('users.manage_roles') ?? false),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->visible(fn () => auth()->user()?->can('users.manage_roles') ?? false),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit'   => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
