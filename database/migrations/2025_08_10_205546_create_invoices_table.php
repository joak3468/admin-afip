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
Schema::create('invoices', function (Blueprint $table) {
    $table->id();
    $table->foreignId('client_id')->constrained()->cascadeOnDelete();
    $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
    $table->string('number')->unique()->nullable();
    $table->dateTime('issued_at')->nullable();
    $table->enum('status', ['facturada','enviada','cobrada'])->default('facturada')->index();
    $table->decimal('total_amount', 12, 2)->default(0);
    $table->text('notes')->nullable();
    $table->string('pdf_path')->nullable();
    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
