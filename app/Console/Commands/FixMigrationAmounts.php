<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixMigrationAmounts extends Command
{
    protected $signature = 'migrate:fix-amounts 
                            {--preview : Show preview without executing}
                            {--force : Force execution without confirmation}';

    protected $description = 'Corregir montos de la migración (multiplicar por 100 los montos que fueron divididos incorrectamente)';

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

        // Obtener servicios históricos
        $historicalServices = DB::table('services')
            ->where('technician_id', $historicalUser->id)
            ->pluck('id');

        if ($historicalServices->isEmpty()) {
            $this->info('ℹ️  No se encontraron servicios históricos. No hay nada que corregir.');
            return self::SUCCESS;
        }

        // Obtener invoices históricos
        $historicalInvoices = DB::table('invoice_service')
            ->whereIn('service_id', $historicalServices)
            ->pluck('invoice_id')
            ->unique();

        if ($historicalInvoices->isEmpty()) {
            $this->info('ℹ️  No se encontraron invoices históricas. No hay nada que corregir.');
            return self::SUCCESS;
        }

        $this->info("📊 Encontrados {$historicalInvoices->count()} invoices históricas a corregir");

        // Contar payments
        $historicalPayments = DB::table('payments')
            ->whereIn('client_id', function($query) use ($historicalServices) {
                $query->select('client_id')
                    ->from('services')
                    ->whereIn('id', $historicalServices);
            })
            ->whereDate('created_at', '>=', '2026-01-19') // Solo los creados hoy (durante la migración)
            ->get();

        $this->info("📊 Encontrados {$historicalPayments->count()} payments históricos a corregir");

        $totalInvoices = 0;
        $totalPayments = 0;
        $totalAllocations = 0;

        if ($preview) {
            $this->newLine();
            $this->info('📋 PREVIEW: Cambios que se realizarían:');
            $this->newLine();

            // Mostrar algunos ejemplos de invoices
            $sampleInvoices = DB::table('invoices')
                ->whereIn('id', $historicalInvoices)
                ->limit(10)
                ->get();

            foreach ($sampleInvoices as $invoice) {
                $oldAmount = (float)$invoice->total_amount;
                $newAmount = $oldAmount * 100;
                $this->line("  Invoice #{$invoice->id}: \${$oldAmount} → \${$newAmount}");
                $totalInvoices++;
            }

            if ($historicalInvoices->count() > 10) {
                $this->line("  ... y " . ($historicalInvoices->count() - 10) . " más");
            }

            $totalInvoices = $historicalInvoices->count();

            // Mostrar algunos ejemplos de payments
            $samplePayments = $historicalPayments->take(10);
            foreach ($samplePayments as $payment) {
                $oldAmount = (float)$payment->amount;
                $newAmount = $oldAmount * 100;
                $this->line("  Payment #{$payment->id}: \${$oldAmount} → \${$newAmount}");
                $totalPayments++;
            }

            if ($historicalPayments->count() > 10) {
                $this->line("  ... y " . ($historicalPayments->count() - 10) . " más");
            }

            $totalPayments = $historicalPayments->count();

            // Contar allocations
            $totalAllocations = DB::table('payment_allocations')
                ->whereIn('payment_id', $historicalPayments->pluck('id'))
                ->count();

            $this->newLine();
            $this->info('📊 RESUMEN:');
            $this->line("  - Invoices a corregir: {$totalInvoices}");
            $this->line("  - Payments a corregir: {$totalPayments}");
            $this->line("  - Payment Allocations a corregir: {$totalAllocations}");

        } else {
            if (!$this->option('force')) {
                $this->warn('⚠️  Esta operación modificará los montos en la base de datos.');
                if (!$this->confirm('¿Desea continuar?', false)) {
                    $this->info('Operación cancelada.');
                    return self::FAILURE;
                }
            }

            try {
                DB::beginTransaction();

                // Corregir invoices
                $this->info('🔧 Corrigiendo invoices...');
                foreach ($historicalInvoices as $invoiceId) {
                    $invoice = Invoice::find($invoiceId);
                    if ($invoice) {
                        $oldAmount = (float)$invoice->total_amount;
                        $newAmount = $oldAmount * 100;
                        $invoice->update(['total_amount' => $newAmount]);
                        $totalInvoices++;
                    }
                }

                // Corregir payments
                $this->info('🔧 Corrigiendo payments...');
                foreach ($historicalPayments as $payment) {
                    $oldAmount = (float)$payment->amount;
                    $newAmount = $oldAmount * 100;
                    DB::table('payments')
                        ->where('id', $payment->id)
                        ->update(['amount' => $newAmount]);
                    $totalPayments++;
                }

                // Corregir payment allocations
                $this->info('🔧 Corrigiendo payment allocations...');
                $allocationIds = DB::table('payment_allocations')
                    ->whereIn('payment_id', $historicalPayments->pluck('id'))
                    ->pluck('id');

                foreach ($allocationIds as $allocationId) {
                    $allocation = PaymentAllocation::find($allocationId);
                    if ($allocation) {
                        $oldAmount = (float)$allocation->amount;
                        $newAmount = $oldAmount * 100;
                        $allocation->update(['amount' => $newAmount]);
                        $totalAllocations++;
                    }
                }

                DB::commit();

                $this->newLine();
                $this->info('✅ Corrección completada!');
                $this->line("  - Invoices corregidas: {$totalInvoices}");
                $this->line("  - Payments corregidos: {$totalPayments}");
                $this->line("  - Payment Allocations corregidas: {$totalAllocations}");

                return self::SUCCESS;

            } catch (\Exception $e) {
                DB::rollBack();
                $this->error('❌ Error durante la corrección: ' . $e->getMessage());
                $this->error($e->getTraceAsString());
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
