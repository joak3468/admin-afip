<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->unsignedInteger('afip_pos')->nullable()->after('number');               // Punto de venta
            $t->string('afip_voucher_type', 10)->nullable()->after('afip_pos');         // ej: FA, FB (alias simple)
            $t->string('afip_cae', 32)->nullable()->after('afip_voucher_type');
            $t->timestamp('afip_cae_due_at')->nullable()->after('afip_cae');
            $t->json('afip_meta')->nullable()->after('afip_cae_due_at');                // request/response
        });
    }

    /**
     * Reverse the migrations.
    */
    public function down(): void
    {
        //
    }
};
