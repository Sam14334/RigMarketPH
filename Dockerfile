FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libcurl4-openssl-dev \
    && docker-php-ext-install pdo_pgsql curl \
    && rm -rf /var/lib/apt/lists/*

ENV PORT=10000

RUN printf '%s\n' 'session.cookie_secure=1' 'session.cookie_httponly=1' 'session.cookie_samesite=Lax' 'session.gc_maxlifetime=2592000' \
    > "$PHP_INI_DIR/conf.d/rigmarket-session.ini"

RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/; s|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' \
        /etc/apache2/sites-available/000-default.conf

COPY app/ /var/www/html/app/
COPY public/ /var/www/html/public/

EXPOSE 10000
CMD ["apache2-foreground"]
