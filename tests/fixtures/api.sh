#!/bin/sh
set -eu

export APP_KEY=base64:$(php -r 'echo base64_encode(random_bytes(32));')
php artisan migrate --force --no-interaction
chown -R www-data:www-data storage bootstrap/cache
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=status.example.org \
    -addext subjectAltName=DNS:status.example.org -keyout /tls-key/test.key -out /trust/test.crt 2>/dev/null
echo 'curl.cainfo=/trust/test.crt' > /trust/trust.ini
exec php-fpm
