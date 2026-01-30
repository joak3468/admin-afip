<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Spatie\Permission\Models\{Permission, Role};

use Illuminate\Database\Seeder;

class PermissionsSeeder extends Seeder {
    public function run(): void
    {
        $perms = [
            'invoices.viewAny','invoices.view','invoices.create','invoices.update','invoices.delete','invoices.deleteAny',
            'invoices.emit','invoices.credit_note','invoices.collect','invoices.email','invoices.view_pdf','invoices.generate_pdf','invoices.mark_sent','invoices.cancel',

            'clients.viewAny','clients.view','clients.create','clients.update','clients.delete','clients.deleteAny',

            'afip.logs.view',
            'roles.manage','permissions.manage','users.manage_roles',

            'service_types.viewAny','service_types.view','service_types.create','service_types.update','service_types.delete','service_types.deleteAny',
            'payments.viewAny','payments.view','payments.create','payments.update','payments.delete','payments.deleteAny',
            'locations.viewAny','locations.view','locations.create','locations.update','locations.delete','locations.deleteAny',

            'calendar.filter_by_user',

        ];

        foreach ($perms as $p) {
            Permission::findOrCreate($p, 'web');
        }

        $super = Role::findOrCreate('Super Admin', 'web');
        $super->givePermissionTo($perms);
    }
}
