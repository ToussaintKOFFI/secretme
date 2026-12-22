
FROM php:8.3-apache

# 1. Installation des dépendances système
RUN apt-get update && apt-get install -y \
    libcurl4-openssl-dev \
    libonig-dev \
    libzip-dev \
    unzip \
    zip \
    && docker-php-ext-install \
        pdo_mysql \
        curl \
        mbstring \
        zip \
    && rm -rf /var/lib/apt/lists/*

# 2. Activation de Rewrite
RUN a2enmod rewrite

# 3. Configuration Apache
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri \
    -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf

RUN printf '<Directory /var/www/html/public>\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>\n' >> /etc/apache2/apache2.conf

# 4. Installation de Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# 5. Répertoire du projet
WORKDIR /var/www/html

# 6. Copie des fichiers Composer
COPY composer.json composer.lock ./

# 7. Installation des dépendances
RUN composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --no-progress

# 8. Copie du projet
COPY . .

# 9. Préparation du stockage
RUN mkdir -p storage/albums \
    && chown -R www-data:www-data storage

# 10. Port du serveur
EXPOSE 80

CMD ["apache2-foreground"]