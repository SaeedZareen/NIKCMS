FROM php:8.5-apache
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite && \
 printf '%s\n' '<Directory /var/www/html>' 'AllowOverride All' 'Require all granted' '</Directory>' > /etc/apache2/conf-available/stack-lab.conf && a2enconf stack-lab
