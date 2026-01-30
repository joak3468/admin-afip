<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixMigrationDates extends Command
{
    protected $signature = 'migrate:fix-dates 
                            {--preview : Show preview without executing}
                            {--force : Force execution without confirmation}';

    protected $description = 'Corregir fechas de servicios e invoices históricos que fueron migrados con fecha de hoy';

    public function handle(): int
    {
        $preview = $this->option('preview');
        
        if ($preview) {
            $this->warn('⚠️  MODO PREVIEW: No se realizarán cambios en la base de datos');
        }

        // Obtener usuario histórico
        $historicalUser = User::where('email', 'historico@migracion.local')->first();
        
        if (!$historicalUser) {
            $this->error('❌ No se encontró el usuario histórico. La migración no se ha ejecutado aún.');
            return self::FAILURE;
        }

        // Obtener servicios históricos creados hoy (probablemente con fecha incorrecta)
        $today = now()->format('Y-m-d');
        $historicalServices = Service::where('technician_id', $historicalUser->id)
            ->whereDate('created_at', $today)
            ->get();

        if ($historicalServices->isEmpty()) {
            $this->info('ℹ️  No se encontraron servicios históricos creados hoy. No hay nada que corregir.');
            return self::SUCCESS;
        }

        $this->info("📊 Encontrados {$historicalServices->count()} servicios históricos creados hoy");

        // Obtener invoices históricas creadas hoy
        $historicalInvoiceIds = DB::table('invoice_service')
            ->whereIn('service_id', $historicalServices->pluck('id'))
            ->pluck('invoice_id')
            ->unique();

        $historicalInvoices = Invoice::whereIn('id', $historicalInvoiceIds)
            ->whereDate('created_at', $today)
            ->get();

        $this->info("📊 Encontradas {$historicalInvoices->count()} invoices históricas creadas hoy");

        if ($preview) {
            $this->newLine();
            $this->info('📋 PREVIEW: Servicios que serían corregidos:');
            $this->newLine();

            foreach ($historicalServices->take(10) as $service) {
                $this->line("  Service #{$service->id}: scheduled_at = {$service->scheduled_at}");
            }

            if ($historicalServices->count() > 10) {
                $this->line("  ... y " . ($historicalServices->count() - 10) . " más");
            }

            $this->newLine();
            $this->info('📋 PREVIEW: Invoices que serían corregidas:');
            $this->newLine();

            foreach ($historicalInvoices->take(10) as $invoice) {
                $this->line("  Invoice #{$invoice->id}: issued_at = {$invoice->issued_at}, created_at = {$invoice->created_at}");
            }

            if ($historicalInvoices->count() > 10) {
                $this->line("  ... y " . ($historicalInvoices->count() - 10) . " más");
            }

            $this->newLine();
            $this->warn('⚠️  NOTA: Este comando NO puede determinar automáticamente las fechas correctas.');
            $this->warn('   Necesitarás corregir manualmente o re-ejecutar la migración desde la DB antigua.');
            $this->warn('   Los registros con fecha de hoy probablemente necesitan ser eliminados y re-migrados.');

        } else {
            if (!$this->option('force')) {
                $this->warn('⚠️  ADVERTENCIA: Este comando NO puede determinar automáticamente las fechas correctas.');
                $this->warn('   Los registros con fecha de hoy probablemente necesitan ser eliminados y re-migrados.');
                $this->warn('   ¿Desea continuar para ver qué registros tienen fecha de hoy?');
                if (!$this->confirm('¿Continuar?', false)) {
                    $this->info('Operación cancelada.');
                    return self::FAILURE;
                }
            }

            $this->warn('⚠️  Este comando solo identifica los registros problemáticos.');
            $this->warn('   Para corregirlos, necesitas:');
            $this->warn('   1. Eliminar los registros históricos creados hoy');
            $this->warn('   2. Re-ejecutar la migración con el código corregido');
            $this->newLine();
            $this->info('📋 Registros que necesitan corrección:');
            $this->line("  - Services: {$historicalServices->count()}");
            $this->line("  - Invoices: {$historicalInvoices->count()}");
            $this->newLine();
            $this->info('💡 Para eliminar estos registros, ejecuta:');
            $this->line('   php artisan migrate:clean');
            $this->line('   (Esto eliminará TODOS los datos históricos, no solo los de hoy)');
        }

        return self::SUCCESS;
    }
}
