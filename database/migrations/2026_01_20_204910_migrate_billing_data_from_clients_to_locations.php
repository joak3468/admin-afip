<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Copia los datos de facturación de clients a locations
     */
    public function up(): void
    {
        // Para cada location, si su cliente tiene datos de facturación, crear registro en location_billing_data
        $locations = DB::table('locations')
            ->join('clients', 'locations.client_id', '=', 'clients.id')
            ->select(
                'locations.id as location_id',
                'clients.cuit',
                'clients.razon_social',
                'clients.iva_condition'
            )
            ->where(function($query) {
                $query->whereNotNull('clients.cuit')
                      ->orWhereNotNull('clients.razon_social')
                      ->orWhereNotNull('clients.iva_condition');
            })
            ->get();

        foreach ($locations as $location) {
            // Verificar si ya existe un registro de billing data para esta location
            $exists = DB::table('location_billing_data')
                ->where('location_id', $location->location_id)
                ->exists();

            if (!$exists && ($location->cuit || $location->razon_social || $location->iva_condition)) {
                DB::table('location_billing_data')->insert([
                    'location_id' => $location->location_id,
                    'cuit' => $location->cuit,
                    'razon_social' => $location->razon_social,
                    'iva_condition' => $location->iva_condition ?? 'CF',
                    'has_billing_data' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Eliminar todos los registros de location_billing_data
        DB::table('location_billing_data')->truncate();
    }
};
