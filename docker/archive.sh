#!/bin/sh
set -eu
umask 077

fail() {
    echo "$1" >&2
    exit 1
}

kind=$1
action=$2
credentials=/var/lib/farcheck/worker.json
if [ "$kind" = server ]; then
    export PGHOST=postgres PGUSER=farcheck PGDATABASE=farcheck
    PGPASSWORD=$(cat /run/database/value)
    export PGPASSWORD
    files="app.key worker.key db.dump"
    # Serialize with migrations, but allow monitoring to continue during pg_dump.
    exec 9</run/key
    flock 9
else
    files="worker.json"
fi

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"

if [ "$action" = backup ]; then
    if [ "$kind" = server ]; then
        local_key=$(psql -XAtc 'SELECT key_hash FROM workers WHERE is_local')
        [ "$local_key" = "$(sha256sum /run/worker/value | cut -d' ' -f1)" ] ||
            fail "Завершите установку и проверьте ключ локальной точки."
        cp /run/key/value app.key
        cp /run/worker/value worker.key
        pg_dump -Fc -f db.dump
        pg_restore --list db.dump >/dev/null
    else
        [ -s "$credentials" ] || fail "Сначала привяжите точку."
        cp "$credentials" worker.json
    fi

    sha256sum $files > SHA256SUMS
    partial=$(mktemp "/backups/farcheck-$kind-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXX")
    trap 'rm -rf "$work"; rm -f "$partial"' EXIT
    tar -cf "$partial" SHA256SUMS $files
    mv "$partial" "$partial.tar"
    echo "Готово: backups/${partial##*/}.tar"
    exit 0
fi

case "${3:-}" in
    */*|'') fail "Укажите имя архива из каталога backups." ;;
esac
archive=/backups/$3
[ -f "$archive" ] || fail "Архив не найден в backups."
# Never use archive paths or permissions for writes, even in the temporary directory.
for file in SHA256SUMS $files; do
    tar --occurrence=1 -xOf "$archive" "$file" > "$file"
done
sha256sum $files > actual
cmp -s SHA256SUMS actual || fail "Контрольные суммы не совпадают."

if [ "$kind" = server ]; then
    pg_restore --list db.dump >/dev/null
    [ "$(psql -XAtc "SELECT count(*) FROM pg_tables WHERE schemaname='public'")" = 0 ] ||
        fail "База уже содержит данные. Восстановление возможно только на пустом сервере."

    # Install keys before committing the dump. A failed transaction leaves an empty
    # database, so a retry can safely repeat both atomic replacements.
    install -m 0444 app.key /run/key/value.new
    install -m 0444 worker.key /run/worker/value.new
    mv /run/key/value.new /run/key/value
    mv /run/worker/value.new /run/worker/value
    pg_restore --single-transaction --no-owner -d farcheck db.dump
else
    # A hard link publishes a complete credential only if the target is absent.
    temp=$(mktemp "$credentials.XXXXXX")
    trap 'rm -rf "$work"; rm -f "$temp"' EXIT
    install -m 0600 -o www-data -g www-data worker.json "$temp"
    ln "$temp" "$credentials" || fail "Не удалось записать ключ. Проверьте, что том точки пуст."
fi
echo "Копия восстановлена."
