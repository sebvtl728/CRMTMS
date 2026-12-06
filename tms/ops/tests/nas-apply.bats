#!/usr/bin/env bats
# ops/nas-apply.sh: NAS connect / disconnect requested from the Backups page (no Docker:
# TMS_OPS_HOST_DIR stands for storage/ops). ssh, sftp, ssh-keygen, ssh-keyscan are stubs.

setup() {
    OPS="$BATS_TEST_TMPDIR/ops-scripts"
    mkdir -p "$OPS"
    cp "$BATS_TEST_DIRNAME/../lib.sh" "$BATS_TEST_DIRNAME/../nas-lib.sh" "$BATS_TEST_DIRNAME/../nas-apply.sh" "$OPS/"
    export TMS_ENV_FILE="$BATS_TEST_TMPDIR/env"
    printf 'RESTIC_PASSWORD=secret-restic\n' >"$TMS_ENV_FILE"
    chmod 600 "$TMS_ENV_FILE"
    export TMS_SSH_DIR="$BATS_TEST_TMPDIR/ssh"
    export TMS_OPS_HOST_DIR="$BATS_TEST_TMPDIR/storage-ops"
    export TMS_LOCK_FILE="$BATS_TEST_TMPDIR/ops.lock"
    mkdir -p "$TMS_OPS_HOST_DIR"
    export MOCK_LOG="$BATS_TEST_TMPDIR/log"
    MOCK_BIN="$BATS_TEST_TMPDIR/bin"
    mkdir -p "$MOCK_LOG" "$MOCK_BIN"

    stub id 'echo 0'
    stub ssh-keygen '
if [[ "$1" == "-lf" ]]; then echo "256 SHA256:${MOCK_HOSTKEY:-host} nas (ED25519)"; exit 0; fi
while [[ $# -gt 0 ]]; do [[ "$1" == "-f" ]] && f="$2"; shift; done
echo "-----BEGIN OPENSSH PRIVATE KEY----- $RANDOM" >"$f"
echo "ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIkey tms-sauvegardes" >"$f.pub"'
    stub ssh-keyscan 'echo "$*" >>"$MOCK_LOG/keyscan.log"; echo "${@: -1} ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI${MOCK_HOSTKEY:-host}"'
    # The password reaches ssh only through SSH_ASKPASS.
    stub ssh '
echo "$*" >>"$MOCK_LOG/ssh.log"
if [[ "$*" == *ControlMaster=yes* ]]; then
    [[ "${SSH_ASKPASS_REQUIRE:-}" == force && -x "${SSH_ASKPASS:-}" ]] || exit 1
    "$SSH_ASKPASS" >"$MOCK_LOG/password-received"
fi
[[ -z "${MOCK_FAIL:-}" || "$*" != *"$MOCK_FAIL"* ]]'
    stub sftp '
input="$(cat)"
{ echo "ARGS $*"; printf "%s\n" "$input"; } >>"$MOCK_LOG/sftp.log"
[[ -z "${MOCK_FAIL:-}" || "$*" != *"$MOCK_FAIL"* ]] || exit 1
if [[ -n "${MOCK_NOFOLDER:-}" && "$input" == ls* ]]; then echo "Can'"'"'t ls: \"/tms-backups\" not found" >&2; exit 1; fi
if [[ "$input" == pwd* ]]; then echo "Remote working directory: /home/tms-backup"; fi
exit 0'
    export PATH="$MOCK_BIN:$PATH"
}

stub() {
    printf '#!/usr/bin/env bash\n%s\n' "$2" >"$MOCK_BIN/$1"
    chmod +x "$MOCK_BIN/$1"
}

refute() {
    if "$@"; then return 1; fi
}

PASSWORD=$'pa\'ss "w$rd x\\y'

# request [jq overrides]: writes ops/nas-request.json, password encrypted with the request key.
request() {
    source "$OPS/lib.sh"
    ops_request_key_ensure vol
    local cipher
    cipher="$(printf '%s' "$PASSWORD" | openssl pkeyutl -encrypt -pubin -inkey "$TMS_OPS_HOST_DIR/request-key.pem" \
        -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 | base64 | tr -d '\n')"
    S_CIPHER="$cipher" jq -n "{action: \"connect\", requested_at: \"2026-12-06T10:00:00+01:00\", requested_by_id: \"u1\",
        host: \"nas.lan\", port: 22, user: \"tms-backup\", folder: \"tms-backups\", password_encrypted: \$ENV.S_CIPHER,
        accept_new_host_key: false} ${1:-}" >"$TMS_OPS_HOST_DIR/nas-request.json"
}

status_field() {
    jq -r ".$1" "$TMS_OPS_HOST_DIR/nas-status.json"
}

@test "connect: settings saved, done, first backup requested, password given through SSH_ASKPASS only" {
    request
    run "$OPS/nas-apply.sh"
    echo "$output"
    [ "$status" -eq 0 ]
    [ ! -e "$TMS_OPS_HOST_DIR/nas-request.json" ]
    [ "$(status_field state)" = "done" ]
    [ "$(status_field action)" = "connect" ]
    [ "$(status_field host)" = "nas.lan" ]
    [ "$(status_field folder)" = "tms-backups" ]
    [ "$(status_field fingerprint)" = "SHA256:host" ]
    [[ "$(status_field message)" == "Le NAS est branché."* ]] || false
    grep -qx 'RESTIC_REMOTE_REPOSITORY=sftp:tms-backup@nas.lan:/tms-backups/tms' "$TMS_ENV_FILE"
    [ "$(jq -r .requested_by_id "$TMS_OPS_HOST_DIR/backup-request.json")" = "u1" ]
    [ "$(cat "$MOCK_LOG/password-received")" = "$PASSWORD" ]
    refute grep -rqF 'w$rd' "$MOCK_LOG/ssh.log" "$MOCK_LOG/sftp.log" "$TMS_OPS_HOST_DIR/nas-status.json"
    [[ "$output" != *'w$rd'* ]] || false
}

@test "missing folder: failed, .env untouched, no backup requested" {
    request
    MOCK_NOFOLDER=1 run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "failed" ]
    [[ "$(status_field message)" == *"Le dossier tms-backups n'existe pas"* ]] || false
    refute grep -q RESTIC_REMOTE "$TMS_ENV_FILE"
    [ ! -e "$TMS_OPS_HOST_DIR/backup-request.json" ]
}

@test "wrong password: failed with a French message, no public key line, .env untouched" {
    request
    MOCK_FAIL=ControlMaster=yes run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "failed" ]
    [[ "$(status_field message)" == "Connexion au NAS impossible"* ]] || false
    refute grep -q 'AAAAC3NzaC1lZDI1NTE5AAAAIkey' "$TMS_OPS_HOST_DIR/nas-status.json"
    refute grep -q RESTIC_REMOTE "$TMS_ENV_FILE"
}

@test "changed host key: refused, .env and known hosts byte for byte the same" {
    request
    run "$OPS/nas-apply.sh"
    cp "$TMS_ENV_FILE" "$BATS_TEST_TMPDIR/env.before"
    cp "$TMS_SSH_DIR/tms_nas_known_hosts" "$BATS_TEST_TMPDIR/known.before"
    request
    MOCK_HOSTKEY=other run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "failed" ]
    [ "$(status_field fingerprint_changed)" = "true" ]
    [[ "$(status_field message)" == "Le NAS nas.lan ne présente plus le même code de sécurité."* ]] || false
    cmp "$TMS_ENV_FILE" "$BATS_TEST_TMPDIR/env.before"
    cmp "$TMS_SSH_DIR/tms_nas_known_hosts" "$BATS_TEST_TMPDIR/known.before"
}

@test "changed host key accepted when the box is ticked" {
    request
    run "$OPS/nas-apply.sh"
    request '| .accept_new_host_key = true'
    MOCK_HOSTKEY=other run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "done" ]
    grep -q 'AAAAC3NzaC1lZDI1NTE5AAAAIother' "$TMS_SSH_DIR/tms_nas_known_hosts"
    refute grep -q 'AAAAC3NzaC1lZDI1NTE5AAAAIhost' "$TMS_SSH_DIR/tms_nas_known_hosts"
}

@test "same host key again: connected without the box" {
    request
    run "$OPS/nas-apply.sh"
    request
    run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "done" ]
}

@test "lock held by another operation: failed, nothing contacted" {
    request
    exec 8>>"$TMS_LOCK_FILE"
    if command -v flock >/dev/null 2>&1; then flock -n 8; else perl -MFcntl=:flock -e 'open(my $fh, ">&=", 8) or exit 2; flock($fh, LOCK_EX | LOCK_NB) or exit 1; sleep 30' & sleep 1; fi
    run "$OPS/nas-apply.sh"
    exec 8>&-
    [ "$(status_field state)" = "failed" ]
    [[ "$(status_field message)" == "Une autre opération est en cours sur le serveur"* ]] || false
    [ ! -e "$MOCK_LOG/keyscan.log" ]
}

@test "invalid fields: failed without contacting the NAS" {
    request '| .host = "tms@nas.lan"'
    run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "failed" ]
    [ ! -e "$MOCK_LOG/keyscan.log" ]
    request '| .port = 70000'
    run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "failed" ]
    [ ! -e "$MOCK_LOG/keyscan.log" ]
}

@test "unreadable password: failed, nothing contacted" {
    request '| .password_encrypted = "bm9wZQ=="'
    run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "failed" ]
    [ ! -e "$MOCK_LOG/keyscan.log" ]
}

@test "disconnect: the three settings removed, key kept, .env backed up" {
    request
    run "$OPS/nas-apply.sh"
    printf '{"action":"disconnect","requested_at":"2026-12-06T11:00:00+01:00","requested_by_id":"u1"}' >"$TMS_OPS_HOST_DIR/nas-request.json"
    run "$OPS/nas-apply.sh"
    [ "$(status_field state)" = "done" ]
    [ "$(status_field action)" = "disconnect" ]
    [[ "$(status_field message)" == "La copie sur le NAS est arrêtée."* ]] || false
    refute grep -q RESTIC_REMOTE "$TMS_ENV_FILE"
    grep -qx 'RESTIC_PASSWORD=secret-restic' "$TMS_ENV_FILE"
    [ -f "$TMS_SSH_DIR/tms_nas" ]
    ls "$TMS_ENV_FILE".bak-* >/dev/null
}

@test "no request: exits 0 and writes nothing" {
    run "$OPS/nas-apply.sh"
    [ "$status" -eq 0 ]
    [ ! -e "$TMS_OPS_HOST_DIR/nas-status.json" ]
}
