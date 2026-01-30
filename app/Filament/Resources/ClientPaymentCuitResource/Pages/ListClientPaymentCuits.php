<?php

namespace App\Filament\Resources\ClientPaymentCuitResource\Pages;

use App\Filament\Resources\ClientPaymentCuitResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListClientPaymentCuits extends ListRecords
{
    protected static string $resource = ClientPaymentCuitResource::class;

    protected static ?string $title = 'CUIT Clientes';

    public function getBreadcrumbs(): array { return [];}

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Nuevo CUIT cliente'),
        ];
    }
}
