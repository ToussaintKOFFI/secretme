FROM php:8.3-apache

# --------------------------------------------------
# 1. Installation des dépendances système et PHP
# --------------------------------------------------

RUN apt-get update && apt-get install -y \
    libcurl4-openssl-dev \
    libonig-dev \
    && docker-php-ext-install \
        pdo_mysql \
        curl \
        mbstring \
    && rm -rf /var/lib/apt/lists/*

# --------------------------------------------------
# 2. Activation du module Rewrite d'Apache
# --------------------------------------------------

RUN a2enmod rewrite

# --------------------------------------------------
# 3. Configuration du dossier public comme racine
# --------------------------------------------------

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri \
    -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf

RUN printf '<Directory /var/www/html/public>\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>\n' >> /etc/apache2/apache2.conf

# --------------------------------------------------
# 4. Installation de Composer
# --------------------------------------------------

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# --------------------------------------------------
# 5. Préparation du projet
# --------------------------------------------------

WORKDIR /var/www/html

COPY composer.json composer.lock ./

# --------------------------------------------------
# 6. Installation des dépendances PHP
# --------------------------------------------------
RUN composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --no-progress -vvv

# --------------------------------------------------
# 7. Copie du reste du projet
# --------------------------------------------------

COPY . .

# --------------------------------------------------
# 8. Création des dossiers nécessaires
# --------------------------------------------------

RUN mkdir -p storage/albums \
    && chown -R www-data:www-data storage

# --------------------------------------------------
# 9. Port Apache
# --------------------------------------------------

EXPOSE 80

# --------------------------------------------------
# 10. Démarrage Apache
# --------------------------------------------------

CMD ["apache2-foreground"]