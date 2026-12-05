FROM php:8.5.13-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libpng-dev \
      libjpeg-dev \
      libfreetype6-dev \
      libxml2-dev \
      libonig-dev \
 && docker-php-ext-configure gd \
      --with-jpeg \
      --with-freetype \
 && docker-php-ext-install -j"$(nproc)" mysqli gd mbstring xmlreader \
 && apt-get clean \
 && rm -rf /var/lib/apt/lists/*

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
