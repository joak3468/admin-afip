#!/bin/bash
# Comando para revertir migración con fecha incorrecta y re-migrar con fecha correcta
php artisan migrate:clean --force && php artisan migrate:old-database --connection=production_old --cutoff-date=2026-01-14 --force
