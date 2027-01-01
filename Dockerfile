# HayOS web imaji: stock php image tek basina kullanilmaz.
# Gerekli eklentiler: pdo_mysql, mbstring, dom, curl, fileinfo, gd, zip.
FROM php:8.2-apache@sha256:0970c7c14b21003bce8178af2985b491a65b71e800ff5366053de544306ed2a1

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev libzip-dev libcurl4-openssl-dev libonig-dev libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring dom curl fileinfo gd zip \
    && a2enmod rewrite headers deflate \
    && rm -rf /var/lib/apt/lists/*

# Guvenlik basliklari + document root public/
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
# Medya yukleme limitleri (pdf/ses/video). GD bellegi buyuk gorseller icin artirildi.
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-hayos.ini
COPY . /var/www/html
WORKDIR /var/www/html

RUN chown -R www-data:www-data /var/www/html/storage

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD php -r '$r=@file_get_contents("http://127.0.0.1/admin/api/health.php");exit($r&&(json_decode($r,true)["status"]??"")==="up"?0:1);' || exit 1
