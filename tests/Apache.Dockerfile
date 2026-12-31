FROM php:8.5-apache
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev libonig-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j2 pdo_mysql intl mbstring gd exif \
    && rm -rf /var/lib/apt/lists/* \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/app/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' '<Directory /var/www/app/public>' 'AllowOverride All' 'Require all granted' '</Directory>' > /etc/apache2/conf-available/nikcms.conf \
    && a2enconf nikcms
# Deliberately small host limits: full catalog upload must be explained/rejected,
# while 256 KiB chunks still reach the same application preview under Apache.
RUN printf '%s\n' 'upload_max_filesize=1M' 'post_max_size=2M' 'memory_limit=128M' > /usr/local/etc/php/conf.d/nikcms-test-upload.ini
