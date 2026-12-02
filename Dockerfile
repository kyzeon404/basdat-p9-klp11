FROM php:8.3-apache

# Sistem dependency
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev libzip-dev curl \
    && rm -rf /var/lib/apt/lists/*

# Ekstensi PHP
RUN docker-php-ext-install pdo_pgsql zip

# PHP production tuning
RUN { \
      echo "display_errors = Off"; \
      echo "log_errors = On"; \
      echo "upload_max_filesize = 10M"; \
      echo "post_max_size = 12M"; \
      echo "max_execution_time = 60"; \
    } > /usr/local/etc/php/conf.d/sim-tugas.ini

# Apache
RUN a2enmod rewrite && \
    sed -i 's/^\(ServerName\).*$/#&/' /etc/apache2/ports.conf 2>/dev/null || true && \
    echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf && \
    a2enconf servername

# Tolak akses web ke .env, *.sql, dokumentasi, dan /uploads (lihat berkasnya)
COPY apache-sim-tugas.conf /etc/apache2/conf-available/sim-tugas.conf
RUN a2enconf sim-tugas

WORKDIR /var/www/html

# Salin berkas aplikasi (.dockerignore mengecualikan .env, *.sql, *.md)
COPY . /var/www/html/

# uploads harus bisa ditulisi
RUN mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod 777 /var/www/html/uploads

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://localhost/ -o /dev/null || exit 1
