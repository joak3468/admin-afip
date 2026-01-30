<?php

namespace App\Filament\Operation\Pages;

use Filament\Pages\Page;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Components\Select;
use App\Models\User;

class CalendarOperation extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationGroup = null;
    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.operation.pages.calendar';
    protected static ?string $navigationLabel = 'Calendario';
    protected static ?string $title = 'Calendario';

    public array $data = [];

    public function mount(): void
    {
        $this->data['user_id'] = auth()->id();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
            ])
            ->statePath('data');
    }
}
