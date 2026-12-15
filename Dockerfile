FROM php:8.5.13-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libpng-dev \
      libjpeg-dev \
      libfreetype6-dev \
      libicu-dev \
      libxml2-dev \
      libonig-dev \
 && docker-php-ext-configure gd \
      --with-jpeg \
      --with-freetype \
 && docker-php-ext-install -j"$(nproc)" mysqli gd mbstring xmlreader intl \
 && apt-get clean \
 && rm -rf /var/lib/apt/lists/*

# Run Apache as www-data on an unprivileged port. WWW_UID should match the
# owner of the bind-mounted source tree on the host so PHP can write to it.
ARG WWW_UID=1000
RUN usermod -u "${WWW_UID}" www-data \
 && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
 && chown -R www-data:www-data /var/www/html

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-glossword.ini
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8080
USER www-data
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
