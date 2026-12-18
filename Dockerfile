# Apache + PHP 8.3, serves frontend/ and backend/ from one domain (used for Railway)
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/apache.conf /etc/apache2/conf-enabled/unihub.conf
COPY docker/start.sh docker/init-db.php /usr/local/bin/
COPY frontend/ /var/www/html/frontend/
COPY backend/ /var/www/html/backend/

CMD ["sh", "/usr/local/bin/start.sh"]
