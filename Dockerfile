FROM php:8.2-apache

# Install system dependencies & PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libsqlite3-dev \
    libicu-dev \
    && docker-php-ext-install -j$(nproc) intl opcache \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache mod_rewrite and point DocumentRoot to Laravel's public/ directory
RUN a2enmod rewrite \
    && sed -i 's|/var/www/html|/var/www/html/public|g' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Install Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy project files
COPY . .

# Install PHP dependencies for production
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# Decompress SQLite database bundled in repository (bypassing GitHub 100MB file limit)
RUN if [ -f database/database.sqlite.gz ] && [ ! -f database/database.sqlite ]; then \
        gunzip -c database/database.sqlite.gz > database/database.sqlite \
        && rm -f database/database.sqlite.gz; \
    fi

# Ensure Laravel writable directories exist (Git does not track empty folders)
RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache database \
    && chmod -R 775 storage bootstrap/cache database

# Copy and prepare entrypoint script (strip CRLF just in case of Windows Git checkout)
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

# Safe production defaults (can be overridden in Railway / Render Environment Variables)
# Note: SQLite database does not include cache/sessions tables, so file/cookie drivers prevent HTTP 500 errors
ENV APP_NAME="NusaSmokeLive" \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_TIMEZONE=Asia/Jakarta \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/var/www/html/database/database.sqlite \
    CACHE_STORE=file \
    SESSION_DRIVER=cookie \
    QUEUE_CONNECTION=sync \
    AUTO_SYNC_AIR=true \
    AUTO_SYNC_INTERVAL=21600

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
