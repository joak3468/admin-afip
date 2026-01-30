<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Service;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanMigrationData extends Command
{
    protected $signature = 'migrate:clean 
                            {--force : Force execution without confirmation}';

    protected $description = 'Clean data migrated from old database';

    public function handle()
    {
        $historicalUserId = User::where('email', 'historico@migracion.local')->value('id');
        
        if (!$historicalUserId) {
            $this->error('Usuario histórico no encontrado. No hay datos migrados para limpiar.');
            return 1;
        }

        if (!$this->option('force')) {
            if (!$this->confirm('¿Estás seguro de que querés eliminar todos los datos migrados? Esta acción no se puede deshacer.')) {
                $this->info('Operación cancelada.');
                return 0;
            }
        }

        $this->info('🧹 Limpiando datos migrados...');

        DB::beginTransaction();
        try {
            // 1. Obtener invoice IDs migradas
            $invoiceIds = Invoice::whereHas('services', function ($q) use ($historicalUserId) {
                $q->where('technician_id', $historicalUserId);
            })->pluck('id');
            
            // 2. Obtener payment IDs antes de eliminar allocations
            $paymentIds = PaymentAllocation::whereIn('invoice_id', $invoiceIds)->pluck('payment_id')->unique();
            
            // 3. Eliminar payment_allocations de invoices migradas
            $paymentAllocationsDeleted = PaymentAllocation::whereIn('invoice_id', $invoiceIds)->delete();
            $this->line("  ✓ Eliminados {$paymentAllocationsDeleted} payment allocations");

            // 4. Eliminar payments asociados a invoices migradas
            $paymentsDeleted = Payment::whereIn('id', $paymentIds)->delete();
            $this->line("  ✓ Eliminados {$paymentsDeleted} payments");

            // 5. Eliminar relaciones invoice_service
            DB::table('invoice_service')
                ->whereIn('invoice_id', $invoiceIds)
                ->delete();
            $this->line("  ✓ Eliminadas relaciones invoice_service");

            // 6. Eliminar invoices migradas
            $invoicesDeleted = Invoice::whereIn('id', $invoiceIds)->delete();
            $this->line("  ✓ Eliminadas {$invoicesDeleted} invoices");

            // 7. Eliminar services migrados
            $servicesDeleted = Service::where('technician_id', $historicalUserId)->delete();
            $this->line("  ✓ Eliminados {$servicesDeleted} services");

            // 8. Identificar clients migrados (los que tienen whatsapp = '11111111' o emails null)
            $migratedClientIds = Client::where(function ($q) {
                $q->where('whatsapp', '11111111')
                  ->orWhereNull('emails'); // Los que tienen emails null (migrados con wsp)
            })->pluck('id');

            // 9. Eliminar locations de clients migrados
            $locationsDeleted = Location::whereIn('client_id', $migratedClientIds)->delete();
            $this->line("  ✓ Eliminadas {$locationsDeleted} locations");

            // 10. Eliminar clients migrados
            $clientsDeleted = Client::whereIn('id', $migratedClientIds)->delete();
            $this->line("  ✓ Eliminados {$clientsDeleted} clients");

            DB::commit();
            
            $this->info('✅ Limpieza completada exitosamente.');
            $this->newLine();
            $this->info('Ahora podés ejecutar: php artisan migrate:old-database --connection=old_migrate');
            
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error('❌ Error durante la limpieza: ' . $e->getMessage());
            return 1;
        }

        return 0;
    }
}
