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
        Schema::create('credit_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('number')->nullable();                 // 0003-00000012
            $t->unsignedInteger('pos')->nullable();           // punto de venta usado
            $t->string('voucher_alias')->default('NCC');      // tipo (NCC=13)
            $t->decimal('amount', 12, 2);                     // importe acreditado
            $t->string('cae')->nullable();
            $t->timestamp('cae_due_at')->nullable();
            $t->json('meta')->nullable();                     // payload/response AFIP
            $t->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
