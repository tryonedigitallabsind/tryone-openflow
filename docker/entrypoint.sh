#!/bin/sh
set -e
# Only the web container changes the database; the worker and scheduler wait for it.
if [ "$1" = "apache2-foreground" ]; then
    php artisan migrate --force
    chown -R www-data:www-data storage bootstrap/cache database
fi
exec "$@"
