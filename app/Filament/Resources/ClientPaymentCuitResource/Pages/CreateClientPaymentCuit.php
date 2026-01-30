<?php

namespace App\Filament\Resources\ClientPaymentCuitResource\Pages;

use App\Filament\Resources\ClientPaymentCuitResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateClientPaymentCuit extends CreateRecord
{
    protected static string $resource = ClientPaymentCuitResource::class;
    protected static ?string $title = 'Crear cuit de pago del cliente';
}
