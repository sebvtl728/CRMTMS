#!/usr/bin/env bats
# ops/export-apply.sh: export prepared from the Backups page (no Docker: TMS_OPS_HOST_DIR stands
# for storage/ops; ops/export.sh is a stub).

setup() {
    OPS="$BATS_TEST_TMPDIR/ops-scripts"
    mkdir -p "$OPS"
    cp "$BATS_TEST_DIRNAME/../lib.sh" "$BATS_TEST_DIRNAME/../export-apply.sh" "$OPS/"
    export TMS_ENV_FILE="$BATS_TEST_TMPDIR/env"
    printf 'RESTIC_PASSWORD=secret-restic\n' >"$TMS_ENV_FILE"
    export TMS_SSH_DIR="$BATS_TEST_TMPDIR/ssh"
    export TMS_OPS_HOST_DIR="$BATS_TEST_TMPDIR/storage-ops"
    export TMS_LOCK_FILE="$BATS_TEST_TMPDIR/ops.lock"
    export TMS_BACKUP_TMPDIR="$BATS_TEST_TMPDIR/var-tmp"
    mkdir -p "$TMS_BACKUP_TMPDIR"
    mkdir -p "$TMS_OPS_HOST_DIR"
    export MOCK_LOG="$BATS_TEST_TMPDIR/log"
    mkdir -p "$MOCK_LOG"
    MOCK_BIN="$BATS_TEST_TMPDIR/bin"
    mkdir -p "$MOCK_BIN"
    printf '#!/usr/bin/env bash\necho 0\n' >"$MOCK_BIN/id"
    chmod +x "$MOCK_BIN/id"
    export PATH="$MOCK_BIN:$PATH"
    cat >"$OPS/export.sh" <<'SH'
#!/usr/bin/env bash
{ echo "ARGS $*"; echo "LOCK_HELD=${TMS_LOCK_HELD:-}"; } >>"$MOCK_LOG/export.log"
printf '%s' "$2" >"$MOCK_LOG/output-dir"
printf '%s' "${TMS_EXPORT_PASSWORD:-}" >"$MOCK_LOG/password-received"
[[ -z "${EXPORT_FAIL:-}" ]] || { echo "Échec de l'export." >&2; exit 1; }
out="$2"
file="$out/tms-export-cap-20261206-1000-v0.15.57.tar"
printf 'export-content' >"$file"
echo "SHA-256 : abc"
echo "$file"
SH
    chmod +x "$OPS/export.sh"
}

refute() {
    if "$@"; then return 1; fi
}

PASSWORD=$'un mot de "passe$" long\\'

request() {
    source "$OPS/lib.sh"
    ops_request_key_ensure vol
    local cipher
    cipher="$(printf '%s' "$PASSWORD" | openssl pkeyutl -encrypt -pubin -inkey "$TMS_OPS_HOST_DIR/request-key.pem" \
        -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 | base64 | tr -d '\n')"
    S_CIPHER="$cipher" jq -n '{requested_at: "2026-12-06T10:00:00+01:00", requested_by_id: "u1", password_encrypted: $ENV.S_CIPHER}' \
        >"$TMS_OPS_HOST_DIR/export-request.json"
}

field() {
    jq -r ".$1" "$TMS_OPS_HOST_DIR/export-status.json"
}

@test "export ready: file in ops/exports, checksum, 24 h, requester kept, password by environment only" {
    request
    run "$OPS/export-apply.sh"
    echo "$output"
    [ "$status" -eq 0 ]
    [ ! -e "$TMS_OPS_HOST_DIR/export-request.json" ]
    [ "$(field state)" = "done" ]
    [ "$(field file)" = "tms-export-cap-20261206-1000-v0.15.57.tar" ]
    [ "$(cat "$TMS_OPS_HOST_DIR/exports/tms-export-cap-20261206-1000-v0.15.57.tar")" = "export-content" ]
    source "$OPS/lib.sh"
    [ "$(field sha256)" = "$(sha256_of "$TMS_OPS_HOST_DIR/exports/tms-export-cap-20261206-1000-v0.15.57.tar")" ]
    [ "$(field size_bytes)" = "14" ]
    [ "$(field requested_by_id)" = "u1" ]
    now=$(date +%s)
    exp=$(field expires_epoch)
    [ "$((exp - now))" -gt 86000 ] && [ "$((exp - now))" -le 86400 ]
    [[ "$(field expires_at)" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T ]] || false
    [ "$(cat "$MOCK_LOG/password-received")" = "$PASSWORD" ]
    refute grep -q -- '--stop' "$MOCK_LOG/export.log"
    grep -q 'LOCK_HELD=1' "$MOCK_LOG/export.log"
    refute grep -qF 'passe$' "$MOCK_LOG/export.log" "$TMS_OPS_HOST_DIR/export-status.json"
    [[ "$output" != *'passe$'* ]] || false
}

@test "export.sh fails: failed, nothing left in ops/exports" {
    request
    EXPORT_FAIL=1 run "$OPS/export-apply.sh"
    [ "$(field state)" = "failed" ]
    [ -z "$(ls -A "$TMS_OPS_HOST_DIR/exports" 2>/dev/null)" ]
}

@test "not enough room: failed before export.sh" {
    request
    printf '{"size_bytes": 999999999999999}' >"$TMS_OPS_HOST_DIR/backup-status.json"
    run "$OPS/export-apply.sh"
    [ "$(field state)" = "failed" ]
    [[ "$(field message)" == "Pas assez de place sur le serveur"* ]] || false
    [ ! -e "$MOCK_LOG/export.log" ]
}

@test "room for three copies (work repository, archive, copy in the volume), else failed" {
    request
    free=$(df -Pk "$TMS_OPS_HOST_DIR" | awk 'NR == 2 { print $4 * 1024 }')
    # 2x fits, 3x does not.
    printf '{"size_bytes": %s}' "$((free * 2 / 5))" >"$TMS_OPS_HOST_DIR/backup-status.json"
    run "$OPS/export-apply.sh"
    [ "$(field state)" = "failed" ]
    [[ "$(field message)" == "Pas assez de place sur le serveur"* ]] || false
    [ ! -e "$MOCK_LOG/export.log" ]
}

@test "the archive is built where export.sh builds its work repository, not in /tmp" {
    request
    run "$OPS/export-apply.sh"
    [ "$(field state)" = "done" ]
    [[ "$(cat "$MOCK_LOG/output-dir")" == "$TMS_BACKUP_TMPDIR"/* ]] || false
}

@test "a new export replaces the previous one" {
    mkdir -p "$TMS_OPS_HOST_DIR/exports"
    printf old >"$TMS_OPS_HOST_DIR/exports/tms-export-old.tar"
    request
    run "$OPS/export-apply.sh"
    [ ! -e "$TMS_OPS_HOST_DIR/exports/tms-export-old.tar" ]
    [ "$(ls "$TMS_OPS_HOST_DIR/exports" | wc -l | tr -d ' ')" = "1" ]
}

@test "expired exports are removed, fresh ones kept" {
    source "$OPS/lib.sh"
    mkdir -p "$TMS_OPS_HOST_DIR/exports"
    printf x >"$TMS_OPS_HOST_DIR/exports/a.tar"
    printf '{"state":"done","file":"a.tar","expires_epoch": %s}' "$(($(date +%s) + 600))" >"$TMS_OPS_HOST_DIR/export-status.json"
    ops_exports_cleanup vol
    [ -f "$TMS_OPS_HOST_DIR/exports/a.tar" ]
    printf '{"state":"done","file":"a.tar","expires_epoch": %s}' "$(($(date +%s) - 1))" >"$TMS_OPS_HOST_DIR/export-status.json"
    ops_exports_cleanup vol
    [ ! -e "$TMS_OPS_HOST_DIR/exports" ]
}

@test "no request: exits 0 and writes nothing" {
    run "$OPS/export-apply.sh"
    [ "$status" -eq 0 ]
    [ ! -e "$TMS_OPS_HOST_DIR/export-status.json" ]
}
