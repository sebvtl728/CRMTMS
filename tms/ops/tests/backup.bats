#!/usr/bin/env bats
# Integration tests of ops/backup.sh and ops/restore.sh against a throwaway
# production-like stack (see helpers.bash).

load helpers

setup_file() {
    stack_up
}

teardown_file() {
    stack_down
}

@test "backup then restore brings data back" {
    compose exec -T app sh -c 'echo marker-before > storage/app/bats-marker.txt'

    run "$TMS_ROOT/ops/backup.sh" --tag test
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"
    [[ "$snap" =~ ^[0-9a-f]{8,64}$ ]]

    before=$(psql_owner "select count(*) from companies")
    [ "$before" -ge 1 ]

    psql_owner "delete from companies" >/dev/null
    [ "$(psql_owner 'select count(*) from companies')" -eq 0 ]
    compose exec -T app rm storage/app/bats-marker.txt

    run "$TMS_ROOT/ops/restore.sh" "$snap"
    [ "$status" -eq 0 ]

    count=$(psql_owner "select count(*) from companies")
    [ "$count" -ge 1 ]
    [ "$count" -eq "$before" ]

    run compose exec -T app cat storage/app/bats-marker.txt
    [ "$status" -eq 0 ]
    [ "$output" = "marker-before" ]

    # The stack is healthy again and the runtime role (RLS, not owner) still works.
    run compose exec -T caddy wget -q -O - http://127.0.0.1:8081/health
    [ "$status" -eq 0 ]
    [[ "$output" == *'"status":"ok"'* ]]
    run compose exec -T app php artisan migrate:status
    [ "$status" -eq 0 ]
}

@test "snapshots are tagged and retention flags are applied" {
    run "$TMS_ROOT/ops/backup.sh" --tag nightly
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"

    load_env
    run restic_run -- snapshots --json
    [ "$status" -eq 0 ]
    [[ "$output" == *'"nightly"'* ]]
    [[ "$output" == *'"hostname":"tms"'* ]]
    [[ "$output" == *"${snap:0:8}"* ]]
}

@test "restore latest works" {
    run "$TMS_ROOT/ops/restore.sh" latest
    [ "$status" -eq 0 ]
}

@test "restore refuses an unknown snapshot and leaves the stack untouched" {
    run "$TMS_ROOT/ops/restore.sh" deadbeef
    [ "$status" -ne 0 ]
    run compose exec -T caddy wget -q -O - http://127.0.0.1:8081/health
    [ "$status" -eq 0 ]
}

@test "backup fails loudly without RESTIC_PASSWORD" {
    grep -v '^RESTIC_PASSWORD=' "$TMS_ENV_FILE" >"$STACK_DIR/env.nopass"
    TMS_ENV_FILE="$STACK_DIR/env.nopass" run "$TMS_ROOT/ops/backup.sh"
    [ "$status" -ne 0 ]
    [[ "$output" == *"RESTIC_PASSWORD"* ]]
    # The failure is recorded for the application too (no repository readable: no list).
    json=$(backup_status)
    [ "$(jq -r .success <<<"$json")" = "false" ]
    [[ "$(jq -r .error <<<"$json")" == "Variable RESTIC_PASSWORD manquante"* ]] || false
    [ "$(jq -c .snapshots <<<"$json")" = "[]" ]
    refute_secrets "$json"
}

@test "only caddy publishes ports; postgres and redis are not exposed" {
    # JSON, not the text of {{.Publishers}}: its rendering changes between Compose versions.
    # One "service url:published->target/proto" line per published port (array or NDJSON).
    local ps
    ps=$(compose ps --format json)
    # shellcheck disable=SC2016  # jq variables, not shell ones
    run jq -r 'if type == "array" then .[] else . end
        | .Service as $s | (.Publishers // [])[] | select(.PublishedPort > 0)
        | "\($s) \(.URL):\(.PublishedPort)->\(.TargetPort)/\(.Protocol)"' <<<"$ps"
    [ "$status" -eq 0 ]
    [[ "$output" == *"caddy 0.0.0.0:18443->443/tcp"* ]] || false
    while IFS= read -r line; do
        [[ "$line" == "caddy "* ]] || false
    done <<<"$output"
}

@test "behind caddy the request is HTTPS (HSTS, secure cookies) and the app runs in production mode" {
    run curl -ksI https://localhost:18443/login
    [ "$status" -eq 0 ]
    echo "$output" | grep -qi "^strict-transport-security: max-age=31536000"
    echo "$output" | grep -qi "^set-cookie: tms_session=.*secure"

    # Static assets come from the volume shared with the app container.
    css=$(curl -ks https://localhost:18443/login | grep -o '/build/assets/app-[^"]*\.css' | head -n 1)
    [ -n "$css" ]
    run curl -ksI "https://localhost:18443$css"
    [[ "$output" == *" 200"* ]]

    run compose exec -T app php artisan about --json
    [ "$status" -eq 0 ]
    [[ "$output" == *'"environment":"production"'* ]]
    [[ "$output" == *'"debug_mode":false'* ]]
}

@test "owner credentials are not in the long-running containers" {
    for svc in app worker scheduler; do
        run compose exec -T "$svc" printenv DB_OWNER_PASSWORD
        [ -z "$output" ]
        run compose exec -T "$svc" printenv DB_OWNER_USERNAME
        [ -z "$output" ]
    done
}

@test "restore drops objects created after the snapshot, even with a foreign key to a restored table" {
    run "$TMS_ROOT/ops/backup.sh"
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"

    psql_owner "create table bats_extra (id serial primary key, company_id uuid references companies(id))" >/dev/null
    [ "$(psql_owner "select to_regclass('public.bats_extra') is not null")" = "t" ]

    run "$TMS_ROOT/ops/restore.sh" "$snap"
    [ "$status" -eq 0 ]
    [ "$(psql_owner "select to_regclass('public.bats_extra') is null")" = "t" ]
    [ "$(psql_owner 'select count(*) from companies')" -ge 1 ]
}

@test "snapshots carry the version tag" {
    load_env
    run restic_run -- snapshots --json
    [[ "$output" == *'"version:bats"'* ]]
}

# refute <cmd...>: fails when the command succeeds (a bare `! cmd` never fails a bats test).
refute() {
    if "$@"; then return 1; fi
}

# backup_status: the status file, read by the app container user (as the application does).
backup_status() {
    compose exec -T app cat storage/ops/backup-status.json
}

# refute_secrets <text>: none of the secret values of .env appears in the text.
refute_secrets() {
    local name value
    for name in RESTIC_PASSWORD APP_KEY POSTGRES_SUPERUSER_PASSWORD POSTGRES_OWNER_PASSWORD POSTGRES_APP_PASSWORD REDIS_PASSWORD; do
        value=$(sed -n "s/^${name}=//p" "$TMS_ENV_FILE")
        [ -n "$value" ]
        [[ "$1" != *"$value"* ]] || false
    done
}

@test "a successful backup writes the status file with the snapshot and the snapshot list" {
    # storage/ops, as the installer and the updater prepare it.
    enable_backup_requests
    # A pending request is left alone by a backup that is not the requested one.
    compose exec -T app sh -c 'printf "{\"requested_at\":\"2026-11-17T10:00:00+01:00\",\"requested_by_id\":\"x\"}" > storage/ops/backup-request.json'

    run "$TMS_ROOT/ops/backup.sh" --tag test
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"
    compose exec -T app test -f storage/ops/backup-request.json

    run backup_status
    [ "$status" -eq 0 ]
    json="$output"
    [ "$(jq -r .success <<<"$json")" = "true" ]
    [ "$(jq -r .snapshot_id <<<"$json")" = "$snap" ]
    [ "$(jq -r .error <<<"$json")" = "null" ]
    [ "$(jq -r .version <<<"$json")" = "bats" ]
    [ "$(jq -r .size_bytes <<<"$json")" -gt 0 ]
    [[ "$(jq -r .finished_at <<<"$json")" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(Z|[+-][0-9]{2}:[0-9]{2})$ ]] || false
    [ "$(jq -c .remote <<<"$json")" = '{"configured":false,"success":null,"host":null,"folder":null,"last_success_at":null}' ]
    # Newest first, every snapshot of the repository (at most 60), id, time and tags only.
    [ "$(jq -r '.snapshots[0].id' <<<"$json")" = "$snap" ]
    [ "$(jq -r '.snapshots[0].tags | index("test") != null' <<<"$json")" = "true" ]
    [ "$(jq -r '.snapshots[0] | keys | join(",")' <<<"$json")" = "id,tags,time" ]
    load_env
    total=$(restic_run -- snapshots --host tms --json | jq length)
    [ "$(jq '.snapshots | length' <<<"$json")" -eq "$((total < 60 ? total : 60))" ]
    [ "$(jq -r '[.snapshots[].time] == ([.snapshots[].time] | sort | reverse)' <<<"$json")" = "true" ]
    refute_secrets "$json"

    # Outside storage/app: never inside a snapshot, so never restored over a newer one.
    run restic_run -- ls "$snap"
    [ "$status" -eq 0 ]
    [[ "$output" != *"backup-status"* ]] || false
    # The application can write its requests next to it.
    compose exec -T app sh -c 'touch storage/ops/bats-write && rm storage/ops/bats-write'
}

@test "ops/backup-running.json exists while the backup runs and is removed at the end" {
    # A docker shim reads the marker when pg_dump starts (lock held, backup under way).
    local shim="$STACK_DIR/shim" real_docker volume
    real_docker=$(command -v docker)
    volume=$(storage_volume)
    mkdir -p "$shim"
    cat >"$shim/docker" <<SH
#!/usr/bin/env bash
case "\$*" in
  *pg_dump*) "$real_docker" run --rm -v "$volume:/s:ro" --entrypoint cat "$RESTIC_IMAGE" /s/ops/backup-running.json >"$STACK_DIR/running-seen" 2>&1 || true ;;
esac
exec "$real_docker" "\$@"
SH
    chmod +x "$shim/docker"

    PATH="$shim:$PATH" run "$TMS_ROOT/ops/backup.sh" --tag test
    [ "$status" -eq 0 ]
    [ "$(jq -r .tag "$STACK_DIR/running-seen")" = "test" ]
    [[ "$(jq -r .started_at "$STACK_DIR/running-seen")" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$ ]] || false
    run compose exec -T app test -e storage/ops/backup-running.json
    [ "$status" -ne 0 ]
}

@test "the status JSON escapes quotes and newlines of the error message" {
    local volume
    volume=$(storage_volume)
    printf '' | write_backup_status "$volume" false "" "$(printf 'Échec "de" la copie\nligne 2 \\ fin')" "" true false
    json=$(backup_status)
    [ "$(jq -r .error <<<"$json")" = "$(printf 'Échec "de" la copie\nligne 2 \\ fin')" ]
    [ "$(jq -c .remote <<<"$json")" = '{"configured":true,"success":false,"host":null,"folder":null,"last_success_at":null}' ]
    [ "$(jq -c .snapshots <<<"$json")" = "[]" ]
    compose exec -T app sh -c 'ls -A storage/ops' | refute grep -q '^\.tmp'
}

@test "a failed backup writes success=false with the French error and no snapshot" {
    compose stop postgres >&2
    run "$TMS_ROOT/ops/backup.sh"
    backup_rc=$status
    compose up -d --wait >&2
    [ "$backup_rc" -ne 0 ]

    run backup_status
    [ "$status" -eq 0 ]
    json="$output"
    [ "$(jq -r .success <<<"$json")" = "false" ]
    [ "$(jq -r .error <<<"$json")" = "Échec de pg_dump." ]
    run compose exec -T app test -e storage/ops/backup-running.json
    [ "$status" -ne 0 ]
    [ "$(jq -r .snapshot_id <<<"$json")" = "null" ]
    [ "$(jq -r .size_bytes <<<"$json")" = "null" ]
    # The snapshots taken before are still listed.
    [ "$(jq '.snapshots | length' <<<"$json")" -ge 1 ]
    refute_secrets "$json"
}

@test "backup --tag manuel consumes the request of the application" {
    compose exec -T app sh -c 'echo "{}" > storage/ops/backup-request.json'
    run "$TMS_ROOT/ops/backup.sh" --tag manuel
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"
    run compose exec -T app test -e storage/ops/backup-request.json
    [ "$status" -ne 0 ]
    json=$(backup_status)
    [ "$(jq -r .snapshot_id <<<"$json")" = "$snap" ]
    [ "$(jq -r '.snapshots[0].tags | index("manuel") != null' <<<"$json")" = "true" ]
}

@test "backup still succeeds with the app container stopped" {
    compose stop app worker scheduler >&2
    run "$TMS_ROOT/ops/backup.sh"
    status_backup=$status
    compose up -d --wait >&2
    [ "$status_backup" -eq 0 ]
}

@test "failure alert falls back to a one-off container when app is down" {
    sed -e '/^RESTIC_PASSWORD=/d' "$TMS_ENV_FILE" >"$STACK_DIR/env.alert"
    echo "TMS_ALERT_EMAIL=ops@example.test" >>"$STACK_DIR/env.alert"
    compose stop app >&2
    TMS_ENV_FILE="$STACK_DIR/env.alert" run "$TMS_ROOT/ops/backup.sh"
    compose up -d --wait >&2
    [ "$status" -ne 0 ]
    [[ "$output" == *"RESTIC_PASSWORD"* ]]
    [[ "$output" == *"Alerte envoyée par e-mail à ops@example.test"* ]]
}

@test "APP_KEY travels with the snapshot: refused when different, adopted with --with-app-key" {
    key_script='require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();'
    run compose exec -T app php -r "$key_script"' echo encrypt("secret-ok");'
    [ "$status" -eq 0 ]
    enc="$output"
    compose exec -T app sh -c "printf '%s' '$enc' > storage/app/enc.txt"

    run "$TMS_ROOT/ops/backup.sh"
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"

    # A "fresh server": another APP_KEY.
    old_key=$(sed -n 's/^APP_KEY=//p' "$TMS_ENV_FILE")
    sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" "$TMS_ENV_FILE"
    rm -f "$TMS_ENV_FILE.bak"
    compose up -d --wait >&2

    run "$TMS_ROOT/ops/restore.sh" "$snap"
    [ "$status" -ne 0 ]
    [[ "$output" == *"APP_KEY"* ]]
    [[ "$output" == *"--with-app-key"* ]]

    new_key=$(sed -n 's/^APP_KEY=//p' "$TMS_ENV_FILE")
    run "$TMS_ROOT/ops/restore.sh" --with-app-key "$snap"
    [ "$status" -eq 0 ]
    [ "$(sed -n 's/^APP_KEY=//p' "$TMS_ENV_FILE")" = "$old_key" ]
    # the replaced .env is kept beside it, private
    bak=$(ls "$TMS_ENV_FILE".bak-* | tail -n 1)
    [ -f "$bak" ]
    [ "$(sed -n 's/^APP_KEY=//p' "$bak")" = "$new_key" ]
    [ "$(stat -c %a "$bak" 2>/dev/null || stat -f %Lp "$bak")" = "600" ]
    [ "$(stat -c %a "$TMS_ENV_FILE" 2>/dev/null || stat -f %Lp "$TMS_ENV_FILE")" = "600" ]

    run compose exec -T app php -r "$key_script"' echo decrypt(file_get_contents("storage/app/enc.txt"));'
    [ "$status" -eq 0 ]
    [ "$output" = "secret-ok" ]
}

@test "--with-app-key leaves .env untouched when the database restore fails" {
    # A snapshot with an unreadable dump and another APP_KEY.
    load_env
    bad="$STACK_DIR/bad-snapshot"
    mkdir -p "$bad"
    echo "pas un dump" >"$bad/db.dump"
    tar -cf "$bad/storage-app.tar" -C "$bad" db.dump
    printf 'APP_KEY=base64:%s\nTMS_VERSION=bats\n' "$(openssl rand -base64 32)" >"$bad/meta.env"
    run restic_run -v "$bad:/backup-data:ro" -- backup --host tms --json /backup-data
    [ "$status" -eq 0 ]
    snap=$(printf '%s\n' "$output" | sed -n 's/.*"snapshot_id":"\([0-9a-f]*\)".*/\1/p' | tail -n 1)
    [ -n "$snap" ]

    cp "$TMS_ENV_FILE" "$STACK_DIR/env.before"
    run "$TMS_ROOT/ops/restore.sh" --with-app-key "$snap"
    restore_status=$status
    compose up -d --wait >&2
    [ "$restore_status" -ne 0 ]
    cmp "$STACK_DIR/env.before" "$TMS_ENV_FILE"
}

@test "restore applies the dumped privileges without widening them" {
    # Narrow the default privileges of tms_app before the snapshot (no DELETE on new tables).
    psql_owner "alter default privileges for role tms_owner in schema public revoke delete on tables from tms_app" >/dev/null
    before=$(psql_owner "select coalesce(string_agg(defaclacl::text, ',' order by defaclobjtype), '') from pg_default_acl")
    grants_before=$(psql_owner "select count(*) from information_schema.role_table_grants where grantee = 'tms_app'")

    run "$TMS_ROOT/ops/backup.sh"
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"
    run "$TMS_ROOT/ops/restore.sh" "$snap"
    [ "$status" -eq 0 ]

    after=$(psql_owner "select coalesce(string_agg(defaclacl::text, ',' order by defaclobjtype), '') from pg_default_acl")
    [ "$after" = "$before" ]
    [ "$(psql_owner "select count(*) from information_schema.role_table_grants where grantee = 'tms_app'")" -eq "$grants_before" ]
    [ "$(psql_owner "select has_schema_privilege('tms_app', 'public', 'USAGE')")" = "t" ]
    [ "$(psql_owner "select has_schema_privilege('tms_app', 'public', 'CREATE')")" = "f" ]

    psql_owner "alter default privileges for role tms_owner in schema public grant delete on tables to tms_app" >/dev/null
}

@test "a requested backup that cannot take the lock puts the request back and fails" {
    enable_backup_requests
    # The unit removed the request before starting backup.sh (ExecStartPre).
    compose exec -T app rm -f storage/ops/backup-request.json
    before=$(backup_status)
    # exec: the killed process is the one holding the lock (fd 9), no orphan keeps it.
    bash -c 'source "$1/ops/lib.sh"; tms_lock 0; echo verrouillé; exec sleep 60' _ "$TMS_ROOT" >"$BATS_TEST_TMPDIR/holder" 2>&1 3>&- &
    local holder=$!
    until grep -q verrouillé "$BATS_TEST_TMPDIR/holder"; do sleep 0.2; done

    TMS_BACKUP_LOCK_WAIT=2 run "$TMS_ROOT/ops/backup.sh" --tag manuel
    kill "$holder"
    wait "$holder" 2>/dev/null || true
    [ "$status" -ne 0 ]
    [[ "$output" == *"Une autre opération de maintenance"* ]] || false
    [[ "$output" == *"Demande de sauvegarde remise en attente"* ]] || false

    # Back for the application (pending, written by the app user) and for the unit (next run).
    run compose exec -T app cat storage/ops/backup-request.json
    [ "$status" -eq 0 ]
    [[ "$(jq -r .requested_at <<<"$output")" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$ ]] || false
    [ "$(jq -r .requested_by_id <<<"$output")" = "null" ]
    compose exec -T app sh -c 'rm storage/ops/backup-request.json'
    # Nothing ran: no status written, no running marker left.
    [ "$(backup_status)" = "$before" ]
    run compose exec -T app test -e storage/ops/backup-running.json
    [ "$status" -ne 0 ]

    # Any other backup that cannot take the lock creates no request.
    bash -c 'source "$1/ops/lib.sh"; tms_lock 0; echo verrouillé; exec sleep 60' _ "$TMS_ROOT" >"$BATS_TEST_TMPDIR/holder2" 2>&1 3>&- &
    holder=$!
    until grep -q verrouillé "$BATS_TEST_TMPDIR/holder2"; do sleep 0.2; done
    TMS_BACKUP_LOCK_WAIT=1 run "$TMS_ROOT/ops/backup.sh" --tag nightly
    kill "$holder"
    wait "$holder" 2>/dev/null || true
    [ "$status" -ne 0 ]
    run compose exec -T app test -e storage/ops/backup-request.json
    [ "$status" -ne 0 ]
}

@test "sftp remote copy: a failure is recorded without ever showing the SSH key" {
    local key="$STACK_DIR/tms_nas" known="$STACK_DIR/tms_nas_known_hosts"
    printf -- '-----BEGIN OPENSSH PRIVATE KEY-----\ncle-privee-bats-ne-jamais-afficher\n-----END OPENSSH PRIVATE KEY-----\n' >"$key"
    chmod 600 "$key"
    echo "127.0.0.1 ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIbats" >"$known"
    cp "$TMS_ENV_FILE" "$STACK_DIR/env.sftp"
    printf 'RESTIC_REMOTE_REPOSITORY=sftp:bats@127.0.0.1:/depot\nRESTIC_REMOTE_SSH_KEY=%s\nRESTIC_REMOTE_SSH_KNOWN_HOSTS=%s\n' "$key" "$known" >>"$STACK_DIR/env.sftp"

    TMS_ENV_FILE="$STACK_DIR/env.sftp" run "$TMS_ROOT/ops/backup.sh" --tag test
    [ "$status" -ne 0 ]
    [[ "$output" == *"Échec de la copie vers le dépôt distant."* ]] || false
    [[ "$output" != *"cle-privee-bats"* ]] || false
    json=$(backup_status)
    [ "$(jq -c .remote <<<"$json")" = '{"configured":true,"success":false,"host":"127.0.0.1","folder":"depot","last_success_at":null}' ]
    [ "$(jq -r .error <<<"$json")" = "Échec de la copie vers le dépôt distant." ]
    [[ "$json" != *"cle-privee-bats"* ]] || false
    refute_secrets "$json"

    # Without the known hosts file: refused before any connection, French message recorded.
    sed -i.bak '/^RESTIC_REMOTE_SSH_KNOWN_HOSTS=/d' "$STACK_DIR/env.sftp"
    TMS_ENV_FILE="$STACK_DIR/env.sftp" run "$TMS_ROOT/ops/backup.sh" --tag test
    [ "$status" -ne 0 ]
    json=$(backup_status)
    [[ "$(jq -r .error <<<"$json")" == "Copie SFTP : RESTIC_REMOTE_SSH_KNOWN_HOSTS (empreintes du serveur distant, ssh-keyscan) manquant"* ]] || false
    [[ "$output$json" != *"cle-privee-bats"* ]] || false
}

@test "TMS_BACKUP_NO_REMOTE=1: no copy even when a remote repository is set" {
    cp "$TMS_ENV_FILE" "$STACK_DIR/env.remote"
    printf 'RESTIC_REMOTE_REPOSITORY=%s\n' "$STACK_DIR/remote" >>"$STACK_DIR/env.remote"

    TMS_ENV_FILE="$STACK_DIR/env.remote" TMS_BACKUP_NO_REMOTE=1 run "$TMS_ROOT/ops/backup.sh" --tag pre-import
    [ "$status" -eq 0 ]
    [ ! -e "$STACK_DIR/remote/config" ]
    [ "$(jq -c .remote.configured <<<"$(backup_status)")" = false ]

    TMS_ENV_FILE="$STACK_DIR/env.remote" run "$TMS_ROOT/ops/backup.sh" --tag test
    [ "$status" -eq 0 ]
    [ -e "$STACK_DIR/remote/config" ]
}

@test "restore with TMS_RESTORE_KEEP_STOPPED leaves worker and scheduler stopped" {
    run "$TMS_ROOT/ops/backup.sh" --tag test
    [ "$status" -eq 0 ]
    snap="${lines[${#lines[@]}-1]}"

    TMS_RESTORE_KEEP_STOPPED="worker scheduler" run "$TMS_ROOT/ops/restore.sh" "$snap"
    [ "$status" -eq 0 ]
    running="$(compose ps --status running --services)"
    [[ "$running" == *app* ]] || false
    [[ "$running" != *worker* ]] || false
    [[ "$running" != *scheduler* ]] || false

    compose up -d --wait >&2
}

# snapshot_ids [repository]: full ids of the snapshots, one per line (default: local repository).
snapshot_ids() {
    RESTIC_REPOSITORY="${1:-$RESTIC_REPOSITORY}" restic_run -- snapshots --json | jq -r '.[].id'
}

@test "a second backup on the same day keeps the first one, locally and remotely; older days keep one" {
    local remote="$STACK_DIR/remote-retention" day old_first old_last nightly manual
    cp "$TMS_ENV_FILE" "$STACK_DIR/env.retention"
    printf 'RESTIC_REMOTE_REPOSITORY=%s\n' "$remote" >>"$STACK_DIR/env.retention"
    load_env
    restic_run -- cat config >/dev/null 2>&1 || restic_run -- init >/dev/null

    # Two snapshots of the same day, ten days ago: past the « keep everything » period. One more
    # the day before: restic always keeps the oldest snapshot while its quotas are not filled.
    day=$(date -u -d '10 days ago' +%F 2>/dev/null || date -u -v-10d +%F)
    mkdir -p "$STACK_DIR/old"
    echo old >"$STACK_DIR/old/db.dump"
    restic_run -v "$STACK_DIR/old:/backup-data:ro" -- backup --host tms --time "$(date -u -d '11 days ago' +%F 2>/dev/null || date -u -v-11d +%F) 10:00:00" /backup-data >/dev/null
    old_first=$(restic_run -v "$STACK_DIR/old:/backup-data:ro" -- backup --host tms --time "$day 10:00:00" --json /backup-data \
        | jq -r 'select(.message_type == "summary").snapshot_id')
    old_last=$(restic_run -v "$STACK_DIR/old:/backup-data:ro" -- backup --host tms --time "$day 11:00:00" --json /backup-data \
        | jq -r 'select(.message_type == "summary").snapshot_id')
    [ -n "$old_first" ]
    [ -n "$old_last" ]

    TMS_ENV_FILE="$STACK_DIR/env.retention" run "$TMS_ROOT/ops/backup.sh"
    [ "$status" -eq 0 ]
    nightly="${lines[${#lines[@]}-1]}"
    TMS_ENV_FILE="$STACK_DIR/env.retention" run "$TMS_ROOT/ops/backup.sh" --tag manuel
    [ "$status" -eq 0 ]
    manual="${lines[${#lines[@]}-1]}"

    run snapshot_ids
    [ "$status" -eq 0 ]
    echo "local : $output"
    [[ "$output" == *"$nightly"* ]] || false
    [[ "$output" == *"$manual"* ]] || false
    [[ "$output" == *"$old_last"* ]] || false
    [[ "$output" != *"$old_first"* ]] || false

    # restic copy gives new ids: the remote repository received these two backups only.
    run snapshot_ids "$remote"
    [ "$status" -eq 0 ]
    echo "distant : $output"
    [ "${#lines[@]}" -eq 2 ]
}
