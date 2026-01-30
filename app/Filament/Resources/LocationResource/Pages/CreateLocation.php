<?php

namespace App\Filament\Resources\LocationResource\Pages;

use App\Filament\Resources\LocationResource;
use App\Models\LocationBillingData;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateLocation extends CreateRecord
{
    protected static string $resource = LocationResource::class;
    protected static ?string $title = 'Crear ubicación';

    protected ?bool $hasBillingData = null;
    protected ?string $billingCuit = null;
    protected ?string $billingRazonSocial = null;
    protected ?string $billingIvaCondition = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Extraer datos de facturación del array y guardarlos como propiedades
        $this->hasBillingData = $data['has_billing_data'] ?? false;
        $this->billingCuit = $data['billing_cuit'] ?? null;
        $this->billingRazonSocial = $data['billing_razon_social'] ?? null;
        $this->billingIvaCondition = $data['billing_iva_condition'] ?? 'CF';

        // Remover datos de facturación del array principal
        unset($data['has_billing_data'], $data['billing_cuit'], $data['billing_razon_social'], $data['billing_iva_condition']);

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->hasBillingData) {
            LocationBillingData::create([
                'location_id' => $this->record->id,
                'cuit' => $this->billingCuit,
                'razon_social' => $this->billingRazonSocial,
                'iva_condition' => $this->billingIvaCondition,
                'has_billing_data' => true,
            ]);
        }
    }
}
