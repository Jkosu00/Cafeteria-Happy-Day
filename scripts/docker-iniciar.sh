#!/bin/sh
set -eu

php artisan migrate --seed --force
umask 077
php artisan happyday:empresa /app/storage/access/inicio.json
php artisan view:cache
php artisan happyday:simular-pendientes
exec php -d opcache.enable_cli=1 artisan serve --host=0.0.0.0 --port=8000 --no-reload

