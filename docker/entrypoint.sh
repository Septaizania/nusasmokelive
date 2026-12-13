#!/usr/bin/env sh
set -eu

PORT="${PORT:-8080}"

# Configure Apache to listen on the dynamic port assigned by Render / Railway / HF Spaces
sed -i -E "s/Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i -E "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Fallback APP_KEY if not yet configured in hosting dashboard (prevents HTTP 500 on first deploy)
if [ -z "${APP_KEY:-}" ]; then
    export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    echo "[NusaSmokeLive] Warning: APP_KEY tidak diset di environment, memakai key sementara." >&2
fi

# Ensure database file exists if mounted or still compressed
if [ -f /var/www/html/database/database.sqlite.gz ] && [ ! -f /var/www/html/database/database.sqlite ]; then
    gunzip -c /var/www/html/database/database.sqlite.gz > /var/www/html/database/database.sqlite
fi

# Enable SQLite WAL mode so background updates do not lock concurrent web reads
if [ -f /var/www/html/database/database.sqlite ]; then
    php -r '$pdo = new PDO("sqlite:/var/www/html/database/database.sqlite"); $pdo->exec("PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;");' || true
fi

# Warm Laravel caches with current environment variables
php artisan config:clear >/dev/null 2>&1 || true
php artisan config:cache || true
php artisan view:cache || true

# Ensure runtime permissions for Apache user (after cache & WAL files are prepared)
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/database
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/database

# Background auto-sync for live air quality data (Open-Meteo, free & no API key needed)
if [ "${AUTO_SYNC_AIR:-true}" != "false" ]; then
    SYNC_INTERVAL="${AUTO_SYNC_INTERVAL:-21600}"
    (
        sleep 15
        while true; do
            echo "[NusaSmokeLive] Menyinkronkan data kualitas udara terbaru (smoke:air)..." >&2
            if su -m -s /bin/sh www-data -c "cd /var/www/html && php artisan smoke:air" >/dev/null 2>&1; then
                echo "[NusaSmokeLive] Sinkronisasi smoke:air selesai." >&2
            else
                echo "[NusaSmokeLive] Sinkronisasi smoke:air dilewati (akan dicoba lagi nanti)." >&2
            fi
            if [ -n "${FIRMS_MAP_KEY:-}" ]; then
                su -m -s /bin/sh www-data -c "cd /var/www/html && php artisan smoke:hotspots" >/dev/null 2>&1 || true
            fi
            su -m -s /bin/sh www-data -c "cd /var/www/html && php artisan cache:clear" >/dev/null 2>&1 || true
            sleep "${SYNC_INTERVAL}"
        done
    ) &
fi

rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf
a2enmod mpm_prefork >/dev/null 2>&1 || true

exec apache2-foreground
