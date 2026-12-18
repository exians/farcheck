#!/usr/bin/env bash
set -euo pipefail
export MSYS_NO_PATHCONV=1
unset COMPOSE_FILE COMPOSE_PROFILES
export COMPOSE_PROJECT_NAME="farcheck-archive-$$-$RANDOM"
export FARCHECK_PORT="${FARCHECK_PORT:-18082}"
url="http://127.0.0.1:$FARCHECK_PORT"
dir=$(mktemp -d)
cleanup() {
    if [[ -f "$dir/compose.yaml" ]]; then
        docker compose -f "$dir/compose.yaml" down -v
    fi
    docker image rm "$COMPOSE_PROJECT_NAME-server:local" "$COMPOSE_PROJECT_NAME-web:local" >/dev/null || true
    rm -rf "$dir"
}
trap cleanup EXIT

docker compose -f compose.yaml -f compose.build.yaml build init app
# Install from just one file, substituting only the registry image names.
sed -E "s@ghcr.io/exians/farcheck-(server|web):.*@$COMPOSE_PROJECT_NAME-\1:local@" compose.yaml > "$dir/compose.yaml"
cd "$dir"
mkdir backups
docker compose up -d
for ((i=0; i<50; i++)); do
    page=$(curl -fsS -c cookies "$url/setup")
    if [[ "$page" == *'"heartbeat":true'* ]]; then break; fi
    sleep 2
done

post() {
    local token
    token=$(awk '$6=="XSRF-TOKEN" { print $7 }' cookies | sed 's/%3D/=/g')
    curl -fsS -b cookies -c cookies -H "X-XSRF-TOKEN: $token" -H 'Accept: application/json' \
        -H 'Content-Type: application/json' --data-binary @- "$url/$1" >/dev/null
}
password=$(docker compose exec -T worker php -r 'echo bin2hex(random_bytes(16));')
post setup <<<"{\"name\":\"Admin\",\"location\":\"Local\",\"timezone\":\"UTC\",\"email\":\"admin@example.org\",\"password\":\"$password\",\"password_confirmation\":\"$password\"}"
post projects <<<'{"name":"BackupTest","workers":[1],"members":[]}'
keys() { docker compose exec -T app-php sha256sum /run/key/value /run/worker/value; }
before=$(keys)
docker compose run --rm -T backup
archives=(backups/farcheck-server-*.tar)
archive=${archives[0]#backups/}
[[ -s "backups/$archive" ]]
if docker compose run --rm -T restore "$archive"; then
    echo 'Restore into an existing installation succeeded' >&2
    exit 1
fi
[[ $(keys) == "$before" ]]

docker compose down -v
docker compose run --rm -T --entrypoint sh backup -ec '
    cd /backups
    cp farcheck-server-*.tar bad.tar
    printf X | dd of=bad.tar bs=1 seek=512 conv=notrunc
'
if docker compose run --rm -T restore bad.tar; then
    echo 'Corrupted archive was accepted' >&2
    exit 1
fi
docker compose run --rm -T restore "$archive"
docker compose up -d
[[ $(keys) == "$before" ]]
curl -fsS -c cookies "$url/login" >/dev/null
post login <<<"{\"email\":\"admin@example.org\",\"password\":\"$password\"}"
[[ $(curl -fsS -b cookies "$url/projects") == *BackupTest* ]]
echo 'Standalone installation, archive checks, restore, keys and login OK'
