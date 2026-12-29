FROM php:8.5-apache
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev libonig-dev \
    && docker-php-ext-install -j2 pdo_mysql intl mbstring \
    && rm -rf /var/lib/apt/lists/* \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/app/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' '<Directory /var/www/app/public>' 'AllowOverride All' 'Require all granted' '</Directory>' > /etc/apache2/conf-available/nikcms.conf \
    && a2enconf nikcms
