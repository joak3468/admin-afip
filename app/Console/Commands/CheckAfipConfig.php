<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CheckAfipConfig extends Command
{
    protected $signature = 'afip:check-config';
    protected $description = 'Verificar configuración de AFIP y archivos de certificados';

    public function handle(): int
    {
        $this->info('🔍 Verificando configuración de AFIP...');
        $this->newLine();

        // Verificar variables de entorno
        $this->info('📋 Variables de entorno:');
        $mode = config('einvoice.mode', 'fake');
        $this->line("  EINVOICE_MODE: {$mode}");
        
        $certPath = config('einvoice.cert_path');
        $keyPath = config('einvoice.key_path');
        $cuit = config('einvoice.cuit');
        $keyPass = config('einvoice.key_pass');
        $accessToken = config('einvoice.access_token');
        
        $this->line("  EINVOICE_CERT_PATH: " . ($certPath ?: '❌ NO CONFIGURADO'));
        $this->line("  EINVOICE_KEY_PATH: " . ($keyPath ?: '❌ NO CONFIGURADO'));
        $this->line("  EINV_CUIT: " . ($cuit ?: '❌ NO CONFIGURADO'));
        $this->line("  EINVOICE_KEY_PASS: " . ($keyPass ? '✓ Configurado' : '⚠️  No configurado (puede estar vacío)'));
        
        if ($mode === 'production') {
            $this->line("  EINVOICE_ACCESS_TOKEN: " . ($accessToken ? '✓ Configurado' : '❌ NO CONFIGURADO (requerido en producción)'));
        }
        
        $this->newLine();

        // Verificar archivos de certificados
        $this->info('📁 Archivos de certificados:');
        
        if ($certPath) {
            if (File::exists($certPath)) {
                $this->line("  ✓ Certificado existe: {$certPath}");
                $this->line("    Tamaño: " . File::size($certPath) . " bytes");
                $this->line("    Legible: " . (is_readable($certPath) ? '✓' : '❌ NO LEGIBLE (verificar permisos)'));
            } else {
                $this->error("  ❌ Certificado NO existe: {$certPath}");
            }
        } else {
            $this->warn("  ⚠️  EINVOICE_CERT_PATH no está configurado");
        }
        
        if ($keyPath) {
            if (File::exists($keyPath)) {
                $this->line("  ✓ Clave privada existe: {$keyPath}");
                $this->line("    Tamaño: " . File::size($keyPath) . " bytes");
                $this->line("    Legible: " . (is_readable($keyPath) ? '✓' : '❌ NO LEGIBLE (verificar permisos)'));
            } else {
                $this->error("  ❌ Clave privada NO existe: {$keyPath}");
            }
        } else {
            $this->warn("  ⚠️  EINVOICE_KEY_PATH no está configurado");
        }
        
        $this->newLine();

        // Verificar directorio storage/afip
        $this->info('📂 Directorio storage/afip:');
        $afipDir = storage_path('afip');
        if (File::isDirectory($afipDir)) {
            $this->line("  ✓ Directorio existe: {$afipDir}");
            
            $homoDir = storage_path('afip/homo');
            $prodDir = storage_path('afip/prod');
            
            if (File::isDirectory($homoDir)) {
                $homoFiles = File::files($homoDir);
                $this->line("  📁 homo/: " . count($homoFiles) . " archivos");
                foreach ($homoFiles as $file) {
                    $this->line("    - " . $file->getFilename() . " (" . $file->getSize() . " bytes)");
                }
            }
            
            if (File::isDirectory($prodDir)) {
                $prodFiles = File::files($prodDir);
                $this->line("  📁 prod/: " . count($prodFiles) . " archivos");
                foreach ($prodFiles as $file) {
                    $this->line("    - " . $file->getFilename() . " (" . $file->getSize() . " bytes)");
                }
            }
        } else {
            $this->warn("  ⚠️  Directorio no existe: {$afipDir}");
        }
        
        $this->newLine();

        // Resumen
        $this->info('📊 Resumen:');
        $errors = [];
        
        if (!$certPath) {
            $errors[] = "EINVOICE_CERT_PATH no configurado";
        } elseif (!File::exists($certPath)) {
            $errors[] = "Certificado no existe: {$certPath}";
        } elseif (!is_readable($certPath)) {
            $errors[] = "Certificado no legible: {$certPath}";
        }
        
        if (!$keyPath) {
            $errors[] = "EINVOICE_KEY_PATH no configurado";
        } elseif (!File::exists($keyPath)) {
            $errors[] = "Clave privada no existe: {$keyPath}";
        } elseif (!is_readable($keyPath)) {
            $errors[] = "Clave privada no legible: {$keyPath}";
        }
        
        if ($mode === 'production' && !$accessToken) {
            $errors[] = "EINVOICE_ACCESS_TOKEN requerido en producción";
        }
        
        if (empty($errors)) {
            $this->info('  ✅ Configuración correcta');
        } else {
            $this->error('  ❌ Errores encontrados:');
            foreach ($errors as $error) {
                $this->line("    - {$error}");
            }
        }

        return empty($errors) ? self::SUCCESS : self::FAILURE;
    }
}
