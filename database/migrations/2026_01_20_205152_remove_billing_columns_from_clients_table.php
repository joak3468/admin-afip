<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Remueve las columnas de facturación de clients ya que ahora están en location_billing_data
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Verificar que las columnas existan antes de eliminarlas
            if (Schema::hasColumn('clients', 'cuit')) {
                $table->dropIndex(['cuit']);
                $table->dropColumn('cuit');
            }
            if (Schema::hasColumn('clients', 'razon_social')) {
                $table->dropColumn('razon_social');
            }
            if (Schema::hasColumn('clients', 'iva_condition')) {
                $table->dropColumn('iva_condition');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('cuit', 20)->nullable()->index();
            $table->string('razon_social')->nullable();
            $table->enum('iva_condition', ['RI', 'CF'])->default('CF');
        });
    }
};
