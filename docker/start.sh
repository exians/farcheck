#!/bin/sh
set -eu

APP_KEY="$(cat /run/key/value)"
DB_PASSWORD="$(cat /run/database/value)"
REDIS_PASSWORD="$(cut -d ' ' -f 2 /run/cache/redis.conf)"
export APP_KEY DB_PASSWORD REDIS_PASSWORD

exec docker-php-entrypoint "$@"
