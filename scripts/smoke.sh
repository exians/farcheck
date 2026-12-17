#!/usr/bin/env bash
set -euo pipefail

# Git Bash must leave container paths intact on Windows.
export MSYS_NO_PATHCONV=1
if [[ -z ${COMPOSE_FILE:-} ]]; then
    export COMPOSE_PATH_SEPARATOR=:
    export COMPOSE_FILE=compose.yaml:compose.build.yaml
fi
url="http://127.0.0.1:${FARCHECK_PORT:-8080}"
proxy="http://127.0.0.1:${FARCHECK_PROXY_PORT:-8081}"
export COMPOSE_PROFILES=proxy

wait_for_readiness() {
    for ((i=0; i<50; i++)); do
        if page=$(curl -fs --max-time 4 "$url/readiness") &&
            [[ "$page" == *'"component":"Readiness"'* ]] &&
            [[ "$page" == *'"database":true'* ]] &&
            [[ "$page" == *'"redis":true'* ]] &&
            [[ "$page" == *'"heartbeat":true'* ]]; then
            echo "PostgreSQL, Redis and queue heartbeat OK"
            return
        fi
        sleep 2
    done
    echo 'Readiness timeout' >&2
    return 1
}

fingerprint() {
    docker compose exec -T app-php sha256sum /run/key/value /run/worker/value
    docker compose exec -T postgres psql -U postgres -d farcheck -Atc \
        'SELECT system_identifier FROM pg_control_system(); SELECT count(*) FROM migrations;'
}

docker compose up -d
wait_for_readiness
setup=$(curl -fsL "$url/")
[[ "$setup" == *'"component":"Setup"'* ]]
asset=$(sed -nE 's/.*(\/build\/assets\/[^" ]+\.js)".*/\1/p' <<<"$setup" | head -n 1)
[[ -n "$asset" ]]
curl -fsS "$url$asset" > /dev/null
for path in setup readiness; do
    [[ "$(curl -s -o /dev/null -w '%{http_code}' "$proxy/$path")" == 404 ]]
done
docker compose exec -T proxy-php test ! -e /run/worker/value
[[ "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$proxy/api/v1/runs/claim")" == 401 ]]
docker compose exec -T worker sh -ec '
    test -r /run/worker/value
    test ! -e /run/key/value
    test ! -e /run/database/value
    test ! -e /run/cache/redis.conf
    test -z "$APP_KEY$DB_PASSWORD$REDIS_PASSWORD"
    test "$(curl -s -o /dev/null -w "%{http_code}" -X POST http://app/api/v1/runs/claim)" = 401
'
echo "Local worker can reach the private API and has only its own key"
echo "Setup available locally only"
docker compose exec -T app-php sh -ec '
    test ! -e .env
    test ! -e vendor/bin/pest
    for bin in node npm composer gcc; do
        if command -v "$bin"; then exit 1; fi
    done
'
for service in postgres redis app-php proxy-php; do
    bindings=$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(docker compose ps -q "$service")")
    if [[ "$bindings" != 0 ]]; then
        echo "Unexpected port binding for $service" >&2
        exit 1
    fi
done

before=$(fingerprint)
docker compose down
docker compose up -d
wait_for_readiness
after=$(fingerprint)
if [[ "$before" != "$after" ]]; then
    echo "Application key or database changed after restart" >&2
    exit 1
fi
echo "Application key, database and migrations survived container recreation"
