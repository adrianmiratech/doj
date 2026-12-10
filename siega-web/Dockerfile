# Web del DOJ | Siega Community (PHP + Apache). Contexto de build: esta carpeta (siega-web/).
FROM php:8.2-apache
RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf && a2enconf servername
COPY . /var/www/html/
# La configuración sale de config.example.php + variables de entorno (DOJ_DB_HOST, DOJ_BOT_TOKEN…)
RUN [ -f /var/www/html/config.php ] || cp /var/www/html/config.example.php /var/www/html/config.php; \
    mkdir -p /var/www/html/data/copias && chown -R www-data:www-data /var/www/html/data
# El puerto lo puede fijar el hosting con la variable PORT (por defecto 80)
CMD ["sh", "-c", "sed -ri \"s/Listen 80$/Listen ${PORT:-80}/\" /etc/apache2/ports.conf && sed -ri \"s/:80>/:${PORT:-80}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
EXPOSE 80
