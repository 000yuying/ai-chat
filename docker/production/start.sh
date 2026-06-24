#!/bin/sh
set -e

# 確保 storage 目錄存在（volume mount 後可能需要重建子目錄）
mkdir -p /app/storage/framework/views \
         /app/storage/framework/cache/data \
         /app/storage/framework/sessions \
         /app/bootstrap/cache

chown -R www-data:www-data /app/storage /app/bootstrap/cache

# 初始化
php artisan package:discover --ansi
php artisan storage:link --force

# 跑 migration（owner 連線，有建表/RLS 權限）
php artisan migrate --force --database=pgsql_owner

# Production 快取（加速路由、config、view 解析）
php artisan optimize

# 啟動 FrankenPHP 標準模式（非 Octane worker，每 request 獨立 process）
exec frankenphp run --config /app/docker/production/Caddyfile
