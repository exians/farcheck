#!/usr/bin/env bash
set -euo pipefail

# Disposable PostgreSQL and TLS API. Neither test network has an external route.
export MSYS_NO_PATHCONV=1
export TEST_SERVER="farcheck-api-$$-$RANDOM"
server() { docker compose -p "$TEST_SERVER" -f compose.test.yaml -f tests/fixtures/api.yaml "$@"; }
point() {
    local name="$1"
    shift
    docker compose -p "$TEST_SERVER-$name" -f compose.worker.yaml -f compose.worker.build.yaml -f tests/fixtures/remote.yaml "$@"
}
cleanup() {
    point a down -v --rmi all
    point b down -v --rmi all
    server down -v --rmi local
}
trap cleanup EXIT
sql() { server exec -T postgres-test psql -U postgres -d testing -v ON_ERROR_STOP=1 -Atq; }

server up --build -d --wait
sql <<'SQL'
INSERT INTO projects (name) VALUES ('Test');
INSERT INTO sites (name, url, project_id) VALUES ('Test', 'https://status.example.org', 1);
INSERT INTO monitors (site_id, type, enabled, interval_seconds, timeout_seconds) VALUES (1, 'http', true, 60, 5);
SQL

send_code() { printf 'https://status.example.org\n%s\n' "$code"; }
for name in a b; do
    code=$(server exec -T checks php -r 'echo bin2hex(random_bytes(16));')
    digest=$(printf %s "$code" | sha256sum | cut -d ' ' -f 1)
    sql <<SQL
INSERT INTO workers (name, pairing_hash, pairing_expires_at)
VALUES ('$name', '$digest', now() + interval '10 minutes');
INSERT INTO site_worker SELECT 1, id FROM workers WHERE name = '$name';
SQL
    if [[ $name == a ]] && send_code | point a run -T --rm -e PHP_INI_SCAN_DIR=/usr/local/etc/php/conf.d worker pair; then
        echo 'An untrusted certificate was accepted' >&2
        exit 1
    fi
    send_code | point "$name" run -T --rm worker pair
    if send_code | point "$name" run -T --rm worker pair; then
        echo 'A used code was accepted' >&2
        exit 1
    fi
    point "$name" up -d
    point "$name" exec -T worker sh -ec '
        test "$(stat -c %a /var/lib/farcheck/worker.json)" = 600
        test -z "$APP_KEY$DB_PASSWORD$REDIS_PASSWORD"
        test ! -e /run/key/value
        test ! -e /run/database/value
        test ! -e /run/cache/redis.conf
    '
done

# The controlled destination resolves to a private IP. Only a policy result is valid.
cycle() {
    sql <<'SQL'
-- Lock workers before the monitor FK check, in the same order as RunExchange.
-- A restarted worker can still be submitting a result for the previous cycle.
INSERT INTO runs (monitor_id, revision, worker_id, scheduled_at, deadline)
SELECT 1, 1, id, now(), now() + interval '60 seconds' FROM workers ORDER BY id FOR KEY SHARE;
SQL
    for ((i=0; i<20; i++)); do
        if [[ $(sql <<<"SELECT string_agg(w.name, '' ORDER BY w.name)
                        FROM results x JOIN runs r ON r.id=x.run_id JOIN workers w ON w.id=r.worker_id
                        WHERE x.error='policy' AND w.version IS NOT NULL
                          AND r.scheduled_at=(SELECT max(scheduled_at) FROM runs)") == "$1" ]]; then
            return
        fi
        sleep 1
    done
    echo "Expected replies from $1" >&2
    exit 1
}
cycle ab
point a run --rm -T backup
archive=$(point a run --rm -T --entrypoint sh backup -c 'cd /backups && echo farcheck-worker-*.tar')
if point a run --rm -T restore "$archive"; then
    echo 'Existing credentials were overwritten' >&2
    exit 1
fi
point a down
cycle b
point a up -d
cycle ab
point a down -v
point a run --rm -T restore "$archive"
point a up -d
cycle ab
echo 'Two HTTPS workers, single-use pairing, independent operation, restart and restore OK'
