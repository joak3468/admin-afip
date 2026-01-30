<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BackupDataBeforeDate extends Command
{
    protected $signature = 'backup:before-date 
                            {--date= : Fecha límite (formato: Y-m-d, default: 2025-01-14)}
                            {--output= : Ruta del archivo de salida (default: storage/backups/backup_before_DATE.sql)}';

    protected $description = 'Hacer backup de todos los datos creados antes de una fecha específica';

    public function handle(): int
    {
        $cutoffDate = $this->option('date') ?: '2025-01-14';
        $cutoffDateTime = Carbon::parse($cutoffDate)->endOfDay(); // Hasta el final del día 14
        
        $this->info("📦 Iniciando backup de datos creados antes del {$cutoffDateTime->format('Y-m-d H:i:s')}...");

        $outputFile = $this->option('output') ?: storage_path("backups/backup_before_{$cutoffDate}.sql");
        
        // Crear directorio si no existe
        $outputDir = dirname($outputFile);
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        // Configuración de la base de datos
        $dbName = config('database.connections.mysql.database');
        $dbUser = config('database.connections.mysql.username');
        $dbPass = config('database.connections.mysql.password');
        $dbHost = config('database.connections.mysql.host');
        $dbPort = config('database.connections.mysql.port') ?: 3306;

        $this->info("📊 Base de datos: {$dbName}@{$dbHost}:{$dbPort}");
        $this->info("📁 Archivo de salida: {$outputFile}");

        // Abrir archivo para escritura
        $handle = fopen($outputFile, 'w');
        if (!$handle) {
            $this->error("❌ No se pudo crear el archivo: {$outputFile}");
            return self::FAILURE;
        }

        // Escribir encabezado
        fwrite($handle, "-- Backup de datos creados antes del {$cutoffDateTime->format('Y-m-d H:i:s')}\n");
        fwrite($handle, "-- Generado el: " . now()->format('Y-m-d H:i:s') . "\n");
        fwrite($handle, "-- Base de datos: {$dbName}\n\n");
        fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");

        try {
            // Backup de users (solo los creados antes de la fecha)
            $this->backupTable($handle, 'users', $cutoffDateTime);
            
            // Backup de clients
            $this->backupTable($handle, 'clients', $cutoffDateTime);
            
            // Backup de locations
            $this->backupTable($handle, 'locations', $cutoffDateTime);
            
            // Backup de services
            $this->backupTable($handle, 'services', $cutoffDateTime);
            
            // Backup de invoices
            $this->backupTable($handle, 'invoices', $cutoffDateTime);
            
            // Backup de invoice_items
            $this->backupTableRelated($handle, 'invoice_items', 'invoice_id', 'invoices', $cutoffDateTime);
            
            // Backup de payments
            $this->backupTable($handle, 'payments', $cutoffDateTime);
            
            // Backup de payment_allocations (relacionado con payments e invoices)
            $this->backupTableRelated($handle, 'payment_allocations', 'payment_id', 'payments', $cutoffDateTime);
            
            // Backup de invoice_service (pivot)
            $this->backupPivotTable($handle, 'invoice_service', 'invoice_id', 'invoices', $cutoffDateTime);
            
            // Backup de payment_service (pivot)
            $this->backupPivotTable($handle, 'payment_service', 'payment_id', 'payments', $cutoffDateTime);

            fwrite($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");

            fclose($handle);

            $fileSize = filesize($outputFile);
            $this->info("✅ Backup completado!");
            $this->info("📁 Archivo: {$outputFile}");
            $this->info("📊 Tamaño: " . $this->formatBytes($fileSize));

            return self::SUCCESS;

        } catch (\Exception $e) {
            fclose($handle);
            $this->error("❌ Error durante el backup: " . $e->getMessage());
            return self::FAILURE;
        }
    }

    protected function backupTable($handle, string $tableName, Carbon $cutoffDate): void
    {
        $this->line("  📄 Exportando tabla: {$tableName}...");
        
        $records = DB::table($tableName)
            ->where('created_at', '<=', $cutoffDate)
            ->get();

        if ($records->isEmpty()) {
            $this->line("    ⚠️  No hay registros en {$tableName}");
            return;
        }

        // Escribir comentario de tabla
        fwrite($handle, "\n-- Datos de la tabla: {$tableName} (creados antes del {$cutoffDate->format('Y-m-d H:i:s')})\n");

        // Exportar cada registro
        foreach ($records as $record) {
            $values = [];
            foreach ((array) $record as $key => $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (is_numeric($value)) {
                    $values[] = $value;
                } else {
                    $values[] = "'" . addslashes($value) . "'";
                }
            }
            
            $columns = implode('`, `', array_keys((array) $record));
            $valuesStr = implode(', ', $values);
            
            fwrite($handle, "INSERT INTO `{$tableName}` (`{$columns}`) VALUES ({$valuesStr});\n");
        }

        $this->info("    ✓ {$records->count()} registros exportados de {$tableName}");
    }

    protected function backupTableRelated($handle, string $tableName, string $foreignKey, string $parentTable, Carbon $cutoffDate): void
    {
        $this->line("  📄 Exportando tabla relacionada: {$tableName}...");
        
        // Obtener IDs de la tabla padre que cumplen el criterio
        $parentIds = DB::table($parentTable)
            ->where('created_at', '<=', $cutoffDate)
            ->pluck('id');

        if ($parentIds->isEmpty()) {
            $this->line("    ⚠️  No hay registros relacionados en {$tableName}");
            return;
        }

        $records = DB::table($tableName)
            ->whereIn($foreignKey, $parentIds)
            ->get();

        if ($records->isEmpty()) {
            $this->line("    ⚠️  No hay registros en {$tableName}");
            return;
        }

        fwrite($handle, "\n-- Datos de la tabla: {$tableName} (relacionados con {$parentTable})\n");

        foreach ($records as $record) {
            $values = [];
            foreach ((array) $record as $key => $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (is_numeric($value)) {
                    $values[] = $value;
                } else {
                    $values[] = "'" . addslashes($value) . "'";
                }
            }
            
            $columns = implode('`, `', array_keys((array) $record));
            $valuesStr = implode(', ', $values);
            
            fwrite($handle, "INSERT INTO `{$tableName}` (`{$columns}`) VALUES ({$valuesStr});\n");
        }

        $this->info("    ✓ {$records->count()} registros exportados de {$tableName}");
    }

    protected function backupPivotTable($handle, string $tableName, string $foreignKey, string $parentTable, Carbon $cutoffDate): void
    {
        $this->line("  📄 Exportando tabla pivot: {$tableName}...");
        
        // Obtener IDs de la tabla padre que cumplen el criterio
        $parentIds = DB::table($parentTable)
            ->where('created_at', '<=', $cutoffDate)
            ->pluck('id');

        if ($parentIds->isEmpty()) {
            $this->line("    ⚠️  No hay registros relacionados en {$tableName}");
            return;
        }

        $records = DB::table($tableName)
            ->whereIn($foreignKey, $parentIds)
            ->get();

        if ($records->isEmpty()) {
            $this->line("    ⚠️  No hay registros en {$tableName}");
            return;
        }

        fwrite($handle, "\n-- Datos de la tabla pivot: {$tableName}\n");

        foreach ($records as $record) {
            $values = [];
            foreach ((array) $record as $key => $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (is_numeric($value)) {
                    $values[] = $value;
                } else {
                    $values[] = "'" . addslashes($value) . "'";
                }
            }
            
            $columns = implode('`, `', array_keys((array) $record));
            $valuesStr = implode(', ', $values);
            
            fwrite($handle, "INSERT INTO `{$tableName}` (`{$columns}`) VALUES ({$valuesStr});\n");
        }

        $this->info("    ✓ {$records->count()} registros exportados de {$tableName}");
    }

    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }
}
