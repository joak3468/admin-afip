<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class BaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void {

        $roles = ['Super Admin','Operador','Técnico'];
        foreach ($roles as $r) { Role::firstOrCreate(['name'=>$r]); }

        $user = \App\Models\User::firstOrCreate(
            ['email' => 'admin@admin'],
            ['name' => 'Empleado 1', 'password' => bcrypt('admin')]
        );
        $user->assignRole('Super Admin');
    }
}
