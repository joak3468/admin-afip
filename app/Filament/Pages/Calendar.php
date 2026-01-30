<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Components\Select;
use App\Models\User;
use Livewire\Attributes\On;

class Calendar extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationGroup = 'Operación';
    protected static ?int $navigationSort = 0;

    protected static string $view = 'filament.pages.calendar';
    protected static ?string $navigationLabel = 'Calendario';
    protected static ?string $title = 'Calendario';

    public array $data = [];

    public function mount(): void
    {
        $this->data['user_id'] = auth()->id();
        
        if (auth()->user()?->can('calendar.filter_by_user')) {
            $this->form->fill(['user_id' => auth()->id()]);
        }
    }
    
    public function getUserProperty()
    {
        return $this->data['user_id'] ?? auth()->id();
    }

    public function form(Form $form): Form
    {
        $canFilter = auth()->user()?->can('calendar.filter_by_user') ?? false;
        
        return $form
            ->schema([
                Select::make('user_id')
                    ->label('Filtrar por usuario')
                    ->options(function () {
                        if (!auth()->user()?->can('calendar.filter_by_user')) {
                            return [auth()->id() => auth()->user()->name];
                        }
                        return User::query()->pluck('name', 'id');
                    })
                    ->default(auth()->id())
                    ->disabled(!$canFilter)
                    ->visible($canFilter)
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function ($state) {
                        $this->data['user_id'] = $state;
                        $this->dispatch('user-filter-changed', userId: $state);
                    }),
            ])
            ->statePath('data');
    }
}
