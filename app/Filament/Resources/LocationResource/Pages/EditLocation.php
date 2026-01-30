<?php

namespace App\Filament\Resources\LocationResource\Pages;

use App\Filament\Resources\LocationResource;
use App\Models\LocationBillingData;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditLocation extends EditRecord
{
    protected static string $resource = LocationResource::class;

    // Propiedades para almacenar datos de facturación temporalmente
    public $hasBillingData;
    public $billingCuit;
    public $billingRazonSocial;
    public $billingIvaCondition;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $location = $this->record;
        
        // Agregar datos de facturación al array si existen
        if ($location->billingData) {
            $data['has_billing_data'] = $location->billingData->has_billing_data ?? false;
            $data['billing_cuit'] = $location->billingData->cuit;
            $data['billing_razon_social'] = $location->billingData->razon_social;
            $data['billing_iva_condition'] = $location->billingData->iva_condition ?? 'CF';
        } else {
            $data['has_billing_data'] = false;
            $data['billing_cuit'] = null;
            $data['billing_razon_social'] = null;
            $data['billing_iva_condition'] = 'CF';
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Guardar datos de facturación en propiedades de la clase para usarlos en afterSave
        $this->hasBillingData = $data['has_billing_data'] ?? false;
        $this->billingCuit = $data['billing_cuit'] ?? null;
        $this->billingRazonSocial = $data['billing_razon_social'] ?? null;
        $this->billingIvaCondition = $data['billing_iva_condition'] ?? 'CF';

        // Remover datos de facturación del array principal
        unset($data['has_billing_data'], $data['billing_cuit'], $data['billing_razon_social'], $data['billing_iva_condition']);

        return $data;
    }

    protected function afterSave(): void
    {
        $location = $this->record;

        // Guardar o actualizar datos de facturación
        if ($this->hasBillingData) {
            LocationBillingData::updateOrCreate(
                ['location_id' => $location->id],
                [
                    'cuit' => $this->billingCuit,
                    'razon_social' => $this->billingRazonSocial,
                    'iva_condition' => $this->billingIvaCondition,
                    'has_billing_data' => true,
                ]
            );
        } else {
            // Si se desactiva, eliminar el registro si existe
            if ($location->billingData) {
                $location->billingData->delete();
            }
        }
    }
}
