#!/bin/sh
set -e

# Railway gives the port in $PORT
PORT="${PORT:-80}"
sed -i "s/^Listen .*/Listen $PORT/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:$PORT>/" /etc/apache2/sites-available/000-default.conf

# apache builds its redirects (/ -> /frontend/) from ServerName,
# behind the Railway proxy they must be https and without :8080
if [ -n "$RAILWAY_PUBLIC_DOMAIN" ]; then
    sed -i "s|^\s*#\?ServerName .*|\tServerName https://$RAILWAY_PUBLIC_DOMAIN:443|" /etc/apache2/sites-available/000-default.conf
fi

# mod_php needs only mpm_prefork (on Railway mpm_event was enabled too: "More than one MPM loaded")
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*

# avatars are saved by apache (a volume can be mounted here)
mkdir -p /var/www/html/backend/uploads/avatars
chown -R www-data:www-data /var/www/html/backend/uploads/avatars

# tables + test data on the first start
php /usr/local/bin/init-db.php

exec apache2-foreground
