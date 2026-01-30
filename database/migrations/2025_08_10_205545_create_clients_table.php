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
Schema::create('clients', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('cuit', 20)->nullable()->index();
    $table->json('emails')->nullable();
    $table->string('whatsapp', 30)->nullable();
    $table->enum('iva_condition', ['RI','CF'])->default('CF');
    $table->enum('status', ['active','inactive'])->default('inactive');
    $table->timestamps();
    $table->softDeletes();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
