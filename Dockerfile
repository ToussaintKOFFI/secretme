FROM php:8.3-apache

# Installation des extensions PHP nécessaires
RUN docker-php-ext-install pdo_mysql

# Activation du module de réécriture Apache
RUN a2enmod rewrite

# Configuration du dossier public
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf

# Autoriser les fichiers .htaccess
RUN printf '<Directory /var/www/html/public>\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>\n' >> /etc/apache2/apache2.conf

# Installation de Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Installation des dépendances PHP
COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction

# Copie du projet
COPY . .

# Autoriser PHP à écrire dans le stockage
RUN mkdir -p storage/albums \
    && chown -R www-data:www-data storage

EXPOSE 80