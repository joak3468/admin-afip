#!/bin/bash
# Script para diagnosticar error 500 en calendario

echo "🔍 Revisando logs de Laravel..."
echo ""
echo "=== Últimas 50 líneas del log ==="
tail -n 50 storage/logs/laravel.log
echo ""
echo ""
echo "=== Buscando errores relacionados con Calendar ==="
grep -i "calendar\|CalendarController" storage/logs/laravel.log | tail -n 20
echo ""
echo ""
echo "=== Verificando permisos de storage ==="
ls -la storage/logs/ | head -5
echo ""
echo ""
echo "=== Verificando que los assets estén compilados ==="
if [ -f "public/build/manifest.json" ]; then
    echo "✅ manifest.json existe"
    echo "Archivos en build:"
    ls -la public/build/assets/ | head -10
else
    echo "❌ manifest.json NO existe - necesitas ejecutar: npm run build"
fi
