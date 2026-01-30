<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\LocationBillingData;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MigrateOldDatabase extends Command
{
    protected $signature = 'migrate:old-database 
                            {--sql-file= : Path to SQL dump file}
                            {--connection= : Database connection name for old database}
                            {--preview : Show preview without executing}
                            {--force : Force execution without confirmation}
                            {--cutoff-date= : Fecha límite para migrar invoices (formato: Y-m-d, opcional. Si no se especifica, migra todo sin restricción)}';

    protected $description = 'Migrate data from old database (clients and invoices) to new structure';

    protected $stats = [
        'clients' => 0,
        'locations' => 0,
        'services' => 0,
        'invoices' => 0,
        'payments' => 0,
    ];

    protected $oldDb = null;
    protected $historicalUser = null;
    protected $emailToClientIdMap = []; // Mapeo de emails a client_ids (para preview y ejecución)
    protected $oldClientIdToNewClientIdMap = []; // Mapeo de old_client_id -> new_client_id
    protected $cutoffDate = null; // Fecha límite para migración (null = sin restricción)

    public function handle(): int
    {
        $this->info('🔍 Iniciando migración de base de datos antigua...');
        
        $preview = $this->option('preview');
        $cutoffDate = $this->option('cutoff-date');
        
        if ($preview) {
            $this->warn('⚠️  MODO PREVIEW: No se realizarán cambios en la base de datos');
        }

        if ($cutoffDate) {
            $this->info("📅 Fecha límite para migración: {$cutoffDate} (solo se migrarán invoices creadas hasta esta fecha inclusive)");
        } else {
            $this->info("📅 Migrando TODAS las invoices sin restricción de fecha");
        }

        // Conectar a la base de datos antigua
        if (!$this->connectOldDatabase()) {
            return self::FAILURE;
        }

        // Crear usuario histórico para invoices
        if (!$preview) {
            $this->createHistoricalUser();
        }
        
        // Guardar cutoff date para usarlo en migrateInvoices
        $this->cutoffDate = $cutoffDate;

        try {
            DB::beginTransaction();
            
            // Migrar clients
            $this->info("\n📦 Migrando clients...");
            $this->migrateClients($preview);

            // Migrar locations
            $this->info("\n📍 Migrando locations...");
            $this->migrateLocations($preview);

            // Migrar invoices
            $this->info("\n📄 Migrando invoices...");
            $this->migrateInvoices($preview);

            // Actualizar datos de facturación de locations basándose en invoices
            if (!$preview) {
                $this->info("\n📋 Actualizando datos de facturación desde invoices...");
                $this->updateLocationBillingDataFromInvoices();
            }

            if ($preview) {
                $this->newLine();
                $this->info('📊 RESUMEN DE MIGRACIÓN (PREVIEW):');
                $this->showStats();
                DB::rollBack();
            } else {
                if (!$this->option('force')) {
                    $this->showStats();
                    if (!$this->confirm('¿Desea continuar con la migración?', true)) {
                        $this->warn('Migración cancelada');
                        DB::rollBack();
                        return self::FAILURE;
                    }
                }

                DB::commit();
                $this->newLine();
                $this->info('✅ Migración completada exitosamente!');
                $this->showStats();
            }

            return self::SUCCESS;

        } catch (\Exception $e) {
            DB::rollBack();
            $this->error('❌ Error durante la migración: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            return self::FAILURE;
        }
    }

    protected function connectOldDatabase(): bool
    {
        $sqlFile = $this->option('sql-file');
        $connection = $this->option('connection');

        if ($connection) {
            // Conectar usando conexión configurada
            try {
                $this->oldDb = DB::connection($connection);
                $this->info("✓ Conectado a base de datos antigua usando conexión: {$connection}");
                return true;
            } catch (\Exception $e) {
                $this->error("Error conectando a la base de datos: " . $e->getMessage());
                return false;
            }
        } elseif ($sqlFile && file_exists($sqlFile)) {
            // Importar SQL a base de datos temporal
            $this->info("📥 Importando SQL desde: {$sqlFile}");
            $this->warn("⚠️  Para usar archivo SQL, primero necesita importarlo a una base de datos.");
            $this->warn("   Puede usar: mysql -u usuario -p nombre_db < {$sqlFile}");
            return false;
        } else {
            $this->error("Debe proporcionar --sql-file o --connection");
            return false;
        }
    }

    protected function createHistoricalUser(): void
    {
        $this->historicalUser = User::firstOrCreate(
            ['email' => 'historico@migracion.local'],
            [
                'name' => 'Usuario Histórico',
                'password' => bcrypt(Str::random(32)),
            ]
        );
        
        if ($this->historicalUser->wasRecentlyCreated) {
            $this->info("✓ Usuario histórico creado (ID: {$this->historicalUser->id})");
        } else {
            $this->info("✓ Usuario histórico existente (ID: {$this->historicalUser->id})");
        }
    }

    protected function migrateClients(bool $preview): void
    {
        $oldClients = $this->oldDb->table('clients')->get();
        $emailToClientId = [];
        $nextClientId = Client::max('id') ?? 0; // Para simular IDs en preview

        foreach ($oldClients as $oldClient) {
            // Normalizar email
            $emails = $this->parseEmails($oldClient->email);
            $whatsapp = null;
            
            // Separar emails y whatsapp
            $emailsLower = array_map('strtolower', $emails);
            if (in_array('wsp', $emailsLower)) {
                $emails = array_filter($emails, fn($e) => strtolower($e) !== 'wsp');
                $emails = array_values($emails); // Reindexar
                $whatsapp = '11111111';
            }

            // Si no hay emails válidos pero tiene whatsapp, dejar emails en null
            if (empty($emails)) {
                if (strtolower(trim($oldClient->email ?? '')) === 'wsp') {
                    // Dejar emails en null (el campo es nullable en la BD)
                    $emails = null;
                } else {
                    if ($preview) {
                        $this->warn("  ⚠️  Cliente '{$oldClient->name}' sin email válido, será omitido");
                    }
                    continue;
                }
            }

            // Mapear iva_condition
            $ivaCondition = $this->mapIvaCondition($oldClient->iva);
            
            // Mapear status
            $status = $oldClient->status == 1 ? 'active' : 'inactive';

            // Buscar cliente existente por email (solo si hay emails)
            $clientId = null;
            $emailKey = null;
            if ($emails !== null) {
                $emailKey = strtolower(implode('|', $emails));
                if (isset($emailToClientId[$emailKey])) {
                    $clientId = $emailToClientId[$emailKey];
                } else {
                    // Buscar en la base de datos nueva por cualquier email
                    foreach ($emails as $email) {
                        $client = Client::whereJsonContains('emails', $email)->first();
                        if ($client) {
                            $clientId = $client->id;
                            break;
                        }
                    }
                }
            }

            if ($preview) {
                $this->stats['clients']++;
                if (!$clientId) {
                    // En preview, simular un ID para el mapeo
                    $nextClientId++;
                    $clientId = $nextClientId;
                    if ($emails !== null) {
                        $emailToClientId[$emailKey] = $clientId;
                    }
                    $emailDisplay = $emails === null ? '(sin email, solo WhatsApp)' : implode(', ', $emails);
                    $this->line("  [NUEVO] {$oldClient->name} - CUIT: {$oldClient->cuil} - Email: {$emailDisplay}");
                } else {
                    $this->line("  [EXISTENTE] {$oldClient->name} - Usará cliente ID: {$clientId}");
                }
                
                // Guardar mapeo de old_client_id -> new_client_id
                $this->oldClientIdToNewClientIdMap[$oldClient->id] = $clientId;
                
                // Guardar mapeo de emails individuales para invoices (solo si hay emails)
                if ($emails !== null) {
                    foreach ($emails as $email) {
                        $this->emailToClientIdMap[strtolower(trim($email))] = $clientId;
                    }
                }
            } else {
                if (!$clientId) {
                    // NO migrar datos de facturación a clients (cuit, iva_condition, razon_social)
                    // Esos datos se migrarán a location_billing_data en migrateLocations
                    $client = Client::create([
                        'name' => $oldClient->name,
                        'emails' => $emails, // Puede ser null
                        'whatsapp' => $whatsapp,
                        'status' => $status,
                    ]);
                    $clientId = $client->id;
                    if ($emails !== null) {
                        $emailToClientId[$emailKey] = $clientId;
                    }
                    $this->stats['clients']++;
                    $this->line("  ✓ Cliente creado: {$oldClient->name} (ID: {$clientId})");
                } else {
                    // Actualizar cliente existente si es necesario
                    $client = Client::find($clientId);
                    $updateData = ['whatsapp' => $whatsapp ?? $client->whatsapp];
                    
                    // Solo actualizar emails si hay emails nuevos
                    if ($emails !== null) {
                        $currentEmails = $client->emails ?? [];
                        $mergedEmails = array_unique(array_merge($currentEmails, $emails));
                        $updateData['emails'] = array_values($mergedEmails);
                    }
                    
                    $client->update($updateData);
                    $this->line("  ✓ Cliente actualizado: {$oldClient->name} (ID: {$clientId})");
                }
                
                // Guardar mapeo de old_client_id -> new_client_id
                $this->oldClientIdToNewClientIdMap[$oldClient->id] = $clientId;
                
                // Guardar mapeo de emails individuales para invoices (solo si hay emails)
                if ($emails !== null) {
                    foreach ($emails as $email) {
                        $this->emailToClientIdMap[strtolower(trim($email))] = $clientId;
                    }
                }
            }
        }
    }

    protected function migrateLocations(bool $preview): void
    {
        $oldClients = $this->oldDb->table('clients')->get();
        
        // Usar el mapeo construido en migrateClients
        $emailToClientId = $this->emailToClientIdMap;
        
        if (!$preview) {
            // Agregar clients existentes en la DB
            $allNewClients = Client::all();
            foreach ($allNewClients as $newClient) {
                $emails = $newClient->emails ?? [];
                foreach ($emails as $email) {
                    $emailLower = strtolower(trim($email));
                    if (!empty($emailLower)) {
                        $emailToClientId[$emailLower] = $newClient->id;
                    }
                }
            }
        }

        foreach ($oldClients as $oldClient) {
            if (empty(trim($oldClient->address ?? '')) || 
                strtolower(trim($oldClient->address)) === 'null' ||
                strtolower(trim($oldClient->address)) === 'vacio' ||
                strtolower(trim($oldClient->address)) === '---' ||
                strtolower(trim($oldClient->address)) === '----') {
                continue;
            }

            $emails = $this->parseEmails($oldClient->email);
            
            // Buscar cliente por cualquiera de sus emails
            $clientId = null;
            foreach ($emails as $email) {
                $emailLower = strtolower(trim($email));
                if (isset($emailToClientId[$emailLower])) {
                    $clientId = $emailToClientId[$emailLower];
                    break;
                }
            }

            if (!$clientId) {
                continue;
            }

            // Verificar si la location ya existe
            $existingLocation = Location::where('client_id', $clientId)
                ->where('address_text', $oldClient->address)
                ->first();

            if ($preview) {
                if (!$existingLocation) {
                    $this->stats['locations']++;
                    $hasBillingData = !empty(trim($oldClient->cuil ?? '')) || !empty(trim($oldClient->razon_social ?? ''));
                    $billingInfo = $hasBillingData ? " (con datos de facturación: CUIT={$oldClient->cuil})" : "";
                    $this->line("  [NUEVA] Cliente ID {$clientId}: {$oldClient->address}{$billingInfo}");
                }
            } else {
                if (!$existingLocation) {
                    $location = Location::create([
                        'client_id' => $clientId,
                        'address_text' => $oldClient->address,
                    ]);
                    $this->stats['locations']++;
                    $this->line("  ✓ Location creada para cliente {$clientId}: {$oldClient->address}");
                    
                    // Migrar datos de facturación del cliente antiguo a location_billing_data
                    $cuit = $oldClient->cuil;
                    if ($cuit === '0000000' || $cuit === 'null' || empty(trim($cuit))) {
                        $cuit = null;
                    }
                    
                    // Usar razon_social del cliente antiguo, o el nombre del cliente como default
                    $razonSocial = !empty(trim($oldClient->razon_social ?? '')) 
                        ? $oldClient->razon_social 
                        : ($oldClient->name ?? null);
                    
                    $ivaCondition = $this->mapIvaCondition($oldClient->iva);
                    
                    // Solo crear location_billing_data si hay al menos un dato de facturación
                    if ($cuit || $razonSocial || $ivaCondition) {
                        LocationBillingData::create([
                            'location_id' => $location->id,
                            'cuit' => $cuit,
                            'razon_social' => $razonSocial,
                            'iva_condition' => $ivaCondition ?? 'CF',
                            'has_billing_data' => true,
                        ]);
                        $this->line("    ✓ Datos de facturación migrados para location ID {$location->id}");
                    }
                }
            }
        }
    }

    protected function migrateInvoices(bool $preview): void
    {
        // Filtrar invoices solo si se especificó una fecha límite
        $query = $this->oldDb->table('invoices')
            ->join('clients', 'invoices.client_id', '=', 'clients.id')
            ->select('invoices.*', 'clients.email', 'clients.address', 'clients.name as client_name', 'clients.cuil as client_cuil', 'clients.iva as client_iva');
        
        if ($this->cutoffDate) {
            $cutoffDateTime = Carbon::parse($this->cutoffDate)->endOfDay();
            $query->where('invoices.created_at', '<=', $cutoffDateTime->format('Y-m-d H:i:s'));
        }
        
        $oldInvoices = $query->get();

        // Construir mapeo de email a client_id de la nueva DB
        // En preview, usar el mapeo construido en migrateClients
        // En ejecución real, usar el mapeo + los clients existentes en la DB
        $emailToClientId = $this->emailToClientIdMap;
        
        if (!$preview) {
            // Agregar clients existentes en la DB
            $allNewClients = Client::all();
            foreach ($allNewClients as $newClient) {
                $emails = $newClient->emails ?? [];
                foreach ($emails as $email) {
                    $emailLower = strtolower(trim($email));
                    if (!empty($emailLower)) {
                        $emailToClientId[$emailLower] = $newClient->id;
                    }
                }
            }
        }

        if (!$preview && !$this->historicalUser) {
            $this->createHistoricalUser();
        }

        foreach ($oldInvoices as $oldInvoice) {
            // PRIMERO: Intentar buscar por old_client_id usando el mapeo
            $clientId = null;
            if (isset($this->oldClientIdToNewClientIdMap[$oldInvoice->client_id])) {
                $clientId = $this->oldClientIdToNewClientIdMap[$oldInvoice->client_id];
            }
            
            // SEGUNDO: Si no se encontró por ID, intentar por email
            if (!$clientId) {
                $emails = $this->parseEmails($oldInvoice->email);
                foreach ($emails as $email) {
                    $emailLower = strtolower(trim($email));
                    if (isset($emailToClientId[$emailLower])) {
                        $clientId = $emailToClientId[$emailLower];
                        break;
                    }
                }
            }

            if (!$clientId) {
                $this->warn("  ⚠️  No se encontró cliente para invoice ID {$oldInvoice->id} (old_client_id: {$oldInvoice->client_id}, email: {$oldInvoice->email})");
                continue;
            }

            // Buscar location
            $locationId = null;
            if (!empty(trim($oldInvoice->address ?? ''))) {
                $location = Location::where('client_id', $clientId)
                    ->where('address_text', $oldInvoice->address)
                    ->first();
                
                if ($location) {
                    $locationId = $location->id;
                } else {
                    // Si no existe, buscar la primera location del cliente
                    $firstLocation = Location::where('client_id', $clientId)->first();
                    if ($firstLocation) {
                        $locationId = $firstLocation->id;
                    } elseif (!$preview) {
                        // Si no existe ninguna location, crear una con la address de la invoice
                        $newLocation = Location::create([
                            'client_id' => $clientId,
                            'address_text' => $oldInvoice->address,
                        ]);
                        $locationId = $newLocation->id;
                        $this->line("  ✓ Location creada automáticamente para invoice {$oldInvoice->id}: {$oldInvoice->address}");
                    }
                }
            } else {
                // Si no hay address, buscar la primera location del cliente
                $firstLocation = Location::where('client_id', $clientId)->first();
                if ($firstLocation) {
                    $locationId = $firstLocation->id;
                }
            }

            // Usar la fecha de created_at de la invoice antigua, nunca usar now()
            // Si no hay fecha, usar una fecha antigua por defecto (2020-01-01) para que no se confunda con datos nuevos
            if ($oldInvoice->created_at) {
                $invoiceDate = date('Y-m-d H:i:s', strtotime($oldInvoice->created_at));
            } else {
                // Si no hay fecha en la DB antigua, usar una fecha antigua por defecto
                // pero mejor loguear un warning
                $this->warn("  ⚠️  Invoice ID {$oldInvoice->id} sin fecha, usando fecha por defecto: 2020-01-01");
                $invoiceDate = '2020-01-01 00:00:00';
            }
            // Los montos en la DB antigua ya están en pesos directamente, no en centavos
            $pricePesos = (float)($oldInvoice->price ?? 0);
            
            // Mapear status
            $status = $this->mapInvoiceStatus($oldInvoice->status);

            if ($preview) {
                $this->stats['invoices']++;
                $this->stats['services']++;
                if ($oldInvoice->payment_date) {
                    $this->stats['payments']++;
                }
                $this->line("  Invoice ID {$oldInvoice->id}: Cliente {$clientId}, Fecha: {$invoiceDate}, Precio: \${$pricePesos}, Status: {$status}");
            } else {
                // Si aún no hay location después de todos los intentos, no podemos crear el service
                if (!$locationId) {
                    $this->warn("  ⚠️  Invoice ID {$oldInvoice->id}: No se encontró location para cliente {$clientId}, será omitido");
                    continue;
                }

                DB::beginTransaction();
                try {
                    // Crear servicio (location es requerida)
                    $service = Service::create([
                        'client_id' => $clientId,
                        'location_id' => $locationId,
                        'title' => 'Servicio histórico',
                        'description' => 'Migrado desde base de datos antigua',
                        'scheduled_at' => $invoiceDate,
                        'status' => Service::STATUS_REALIZADO,
                        'technician_id' => $this->historicalUser->id,
                    ]);

                    // Crear invoice
                    $invoice = Invoice::create([
                        'client_id' => $clientId,
                        'location_id' => $locationId,
                        'issued_at' => $invoiceDate,
                        'status' => $status,
                        'total_amount' => $pricePesos,
                    ]);

                    // Asociar servicio con invoice (sin timestamps porque la tabla no los tiene)
                    DB::table('invoice_service')->insert([
                        'invoice_id' => $invoice->id,
                        'service_id' => $service->id,
                    ]);

                    // Si tiene fecha de pago, crear payment
                    if ($oldInvoice->payment_date) {
                        $paymentMethod = $this->mapPaymentMethod($oldInvoice->payment_method);
                        
                        $payment = Payment::create([
                            'client_id' => $clientId,
                            'paid_at' => $oldInvoice->payment_date,
                            'method' => $paymentMethod,
                            'amount' => $pricePesos,
                        ]);

                        PaymentAllocation::create([
                            'payment_id' => $payment->id,
                            'invoice_id' => $invoice->id,
                            'amount' => $pricePesos,
                        ]);

                        // Actualizar status a cobrada si está pagada
                        if ($status !== 'cobrada') {
                            $invoice->update(['status' => 'cobrada']);
                        }

                        $this->stats['payments']++;
                    }

                    $this->stats['invoices']++;
                    $this->stats['services']++;
                    
                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    $this->error("  ❌ Error procesando invoice ID {$oldInvoice->id}: " . $e->getMessage());
                    $this->error("     Stack: " . $e->getTraceAsString());
                }
            }
        }
    }

    protected function parseEmails(string $email): array
    {
        $email = trim($email);
        if (empty($email) || strtolower($email) === 'null') {
            return [];
        }

        // Separar por punto y coma
        $emails = array_map('trim', explode(';', $email));
        $emails = array_filter($emails, fn($e) => !empty($e) && strtolower($e) !== 'null');
        
        return array_values($emails);
    }

    protected function mapIvaCondition(string $iva): string
    {
        $iva = trim($iva);
        $ivaLower = strtolower($iva);
        
        if (strpos($ivaLower, 'ri') !== false || strpos($ivaLower, 'responsable') !== false) {
            return 'RI';
        }
        
        return 'CF'; // Consumidor Final por defecto
    }

    protected function mapInvoiceStatus(int $status): string
    {
        return match($status) {
            3 => 'cobrada',
            2 => 'enviada',
            1 => 'facturada',
            default => 'facturada',
        };
    }

    protected function mapPaymentMethod(int $method): string
    {
        return match($method) {
            1 => 'transferencia',
            0 => 'efectivo',
            default => 'efectivo',
        };
    }

    /**
     * Actualizar datos de facturación de locations basándose en invoices antiguas
     * Esto corrige casos donde los datos de facturación están en invoices pero no en clients
     */
    protected function updateLocationBillingDataFromInvoices(): void
    {
        // Obtener todas las invoices antiguas con sus datos de facturación
        $query = $this->oldDb->table('invoices')
            ->join('clients', 'invoices.client_id', '=', 'clients.id')
            ->select(
                'invoices.*', 
                'clients.email', 
                'clients.address',
                'clients.name as client_name',
                'clients.cuil as client_cuil',
                'clients.iva as client_iva'
            );
        
        if ($this->cutoffDate) {
            $cutoffDateTime = Carbon::parse($this->cutoffDate)->endOfDay();
            $query->where('invoices.created_at', '<=', $cutoffDateTime->format('Y-m-d H:i:s'));
        }
        
        $oldInvoices = $query->get();
        
        // Construir mapeo de address -> location_id por cliente
        $processedLocations = [];
        
        foreach ($oldInvoices as $oldInvoice) {
            // Buscar cliente por old_client_id
            $clientId = $this->oldClientIdToNewClientIdMap[$oldInvoice->client_id] ?? null;
            if (!$clientId) {
                continue;
            }
            
            // Buscar location por address
            $address = $oldInvoice->address ?? null;
            if (empty(trim($address))) {
                continue;
            }
            
            $location = Location::where('client_id', $clientId)
                ->where('address_text', $address)
                ->first();
            
            if (!$location) {
                continue;
            }
            
            // Evitar procesar la misma location múltiples veces
            $locationKey = "{$location->id}";
            if (isset($processedLocations[$locationKey])) {
                continue;
            }
            
            // Buscar datos de facturación en la invoice
            // La invoice puede tener cuil en el campo "cuil" o el cliente puede tenerlo en "client_cuil"
            $cuit = null;
            if (!empty(trim($oldInvoice->cuil ?? '')) && $oldInvoice->cuil !== '0000000' && $oldInvoice->cuil !== 'null') {
                $cuit = trim($oldInvoice->cuil);
            } elseif (!empty(trim($oldInvoice->client_cuil ?? '')) && $oldInvoice->client_cuil !== '0000000' && $oldInvoice->client_cuil !== 'null') {
                $cuit = trim($oldInvoice->client_cuil);
            }
            
            // IVA condition
            $ivaCondition = null;
            if (!empty(trim($oldInvoice->iva ?? ''))) {
                $ivaCondition = $this->mapIvaCondition($oldInvoice->iva);
            } elseif (!empty(trim($oldInvoice->client_iva ?? ''))) {
                $ivaCondition = $this->mapIvaCondition($oldInvoice->client_iva);
            }
            
            // Razón social: usar nombre del cliente si no hay otro valor
            $razonSocial = !empty(trim($oldInvoice->razon_social ?? '')) 
                ? trim($oldInvoice->razon_social)
                : ($oldInvoice->client_name ?? null);
            
            // Si hay al menos un dato de facturación, crear o actualizar location_billing_data
            if ($cuit || $razonSocial || $ivaCondition) {
                $billingData = LocationBillingData::where('location_id', $location->id)->first();
                
                if ($billingData) {
                    // Actualizar datos existentes (solo si el campo está vacío)
                    $updateData = [];
                    if ($cuit && empty($billingData->cuit)) {
                        $updateData['cuit'] = $cuit;
                    }
                    if ($razonSocial && empty($billingData->razon_social)) {
                        $updateData['razon_social'] = $razonSocial;
                    }
                    if ($ivaCondition && empty($billingData->iva_condition)) {
                        $updateData['iva_condition'] = $ivaCondition;
                    }
                    if (!empty($updateData)) {
                        $updateData['has_billing_data'] = true;
                        $billingData->update($updateData);
                        $this->line("    ✓ Datos de facturación actualizados para location ID {$location->id}");
                    }
                } else {
                    // Crear nuevo registro
                    LocationBillingData::create([
                        'location_id' => $location->id,
                        'cuit' => $cuit,
                        'razon_social' => $razonSocial,
                        'iva_condition' => $ivaCondition ?? 'CF',
                        'has_billing_data' => true,
                    ]);
                    $this->line("    ✓ Datos de facturación creados desde invoice para location ID {$location->id}");
                }
                
                $processedLocations[$locationKey] = true;
            }
        }
    }

    protected function showStats(): void
    {
        $this->table(
            ['Entidad', 'Cantidad'],
            [
                ['Clients', $this->stats['clients']],
                ['Locations', $this->stats['locations']],
                ['Services', $this->stats['services']],
                ['Invoices', $this->stats['invoices']],
                ['Payments', $this->stats['payments']],
            ]
        );
    }
}
