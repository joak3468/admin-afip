<?php

namespace App\Filament\Resources\ClientPaymentCuitResource\Pages;

use App\Filament\Resources\ClientPaymentCuitResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditClientPaymentCuit extends EditRecord
{
    protected static string $resource = ClientPaymentCuitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
