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
Schema::create('services', function (Blueprint $table) {
    $table->id();
    $table->foreignId('client_id')->constrained()->cascadeOnDelete();
    $table->foreignId('location_id')->constrained()->cascadeOnDelete();
    $table->string('title')->nullable();
    $table->text('description')->nullable();
    $table->dateTime('scheduled_at')->index();
    $table->unsignedInteger('duration_minutes')->nullable();
    $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
    $table->enum('status', ['programado','vencido','realizado','no_show','cancelado'])->default('programado')->index();
    $table->text('recurrence_rule')->nullable();
    $table->foreignId('parent_series_id')->nullable()->constrained('services')->nullOnDelete();
    $table->timestamps();
    $table->softDeletes();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
