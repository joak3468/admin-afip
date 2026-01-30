<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Primero, verificar que el usuario 2 existe
        $userExists = DB::table('users')->where('id', 2)->exists();
        
        if ($userExists) {
            Schema::table('services', function (Blueprint $table) {
                // Cambiar technician_id para que tenga default 2
                // Nota: Laravel requiere usar DB::statement para cambiar defaults en foreign keys
            });
            
            // Usar DB::statement porque ->change() no funciona bien con defaults en foreign keys
            DB::statement("ALTER TABLE services ALTER COLUMN technician_id SET DEFAULT 2");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE services ALTER COLUMN technician_id DROP DEFAULT");
    }
};
