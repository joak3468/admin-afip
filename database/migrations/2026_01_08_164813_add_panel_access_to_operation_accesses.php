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
        Schema::table('operation_accesses', function (Blueprint $table) {
            $table->boolean('can_access_admin')->default(true)->after('user_id');
            $table->boolean('can_access_operation')->default(false)->after('can_access_admin');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('operation_accesses', function (Blueprint $table) {
            $table->dropColumn(['can_access_admin', 'can_access_operation']);
        });
    }
};
