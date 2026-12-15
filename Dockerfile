FROM php:8.3-apache

# ไดรเวอร์ PostgreSQL สำหรับต่อ Neon
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && rm -rf /var/lib/apt/lists/*

ENV TZ=Asia/Bangkok
COPY public/ /var/www/html/

# Render ส่งพอร์ตมาทางตัวแปร PORT ให้ Apache ฟังพอร์ตนั้น
CMD sed -i "s/Listen 80/Listen ${PORT:-80}/" /etc/apache2/ports.conf \
 && sed -i "s/:80>/:${PORT:-80}>/" /etc/apache2/sites-available/000-default.conf \
 && apache2-foreground
