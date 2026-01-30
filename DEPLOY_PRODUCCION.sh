#!/bin/bash
# Script para configurar la migración en producción

echo "🔧 Configurando migración en producción..."

# 1. Agregar variables al .env si no existen
if ! grep -q "PROD_OLD_DB_HOST" .env; then
    echo "" >> .env
    echo "# Conexión a DB antigua de producción" >> .env
    echo "PROD_OLD_DB_HOST=127.0.0.1" >> .env
    echo "PROD_OLD_DB_PORT=3306" >> .env
    echo "PROD_OLD_DB_DATABASE=fumigacionesnorte" >> .env
    echo "PROD_OLD_DB_USERNAME=fumi" >> .env
    echo "PROD_OLD_DB_PASSWORD=hF05l,9pfgrk" >> .env
    echo "✅ Variables agregadas al .env"
else
    echo "⚠️  Variables ya existen en .env"
fi

# 2. Limpiar caché de configuración
php artisan config:clear
php artisan cache:clear

echo "✅ Configuración completada!"
echo ""
echo "📋 Comandos disponibles:"
echo "  1. Backup: php artisan backup:before-date --date=2025-01-14"
echo "  2. Preview: php artisan migrate:old-database --connection=production_old --preview"
echo "  3. Migrar: php artisan migrate:old-database --connection=production_old --force"
