FROM php:8.2-apache

# Install necessary extensions
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    && docker-php-ext-install \
    mbstring \
    gd \
    pdo_mysql

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . .

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod 666 /var/www/html/filters.json /var/www/html/pending_filters.json 2>/dev/null || true

# Create empty files if they don't exist
RUN touch /var/www/html/filters.json /var/www/html/pending_filters.json error.log \
    && chmod 666 /var/www/html/filters.json /var/www/html/pending_filters.json error.log

# Install PHP dependencies
RUN composer install --no-dev --optimize-autoloader

# Expose port 80
EXPOSE 80