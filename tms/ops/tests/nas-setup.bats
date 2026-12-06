#!/usr/bin/env bats
# ops/nas-setup.sh: guided setup of the off-site copy to a NAS over SFTP (no Docker).
# ssh, sftp, ssh-keygen, ssh-keyscan, id and ops/backup.sh are stubs that log their calls.

setup() {
    OPS="$BATS_TEST_TMPDIR/ops"
    mkdir -p "$OPS"
    cp "$BATS_TEST_DIRNAME/../lib.sh" "$BATS_TEST_DIRNAME/../nas-lib.sh" "$BATS_TEST_DIRNAME/../nas-setup.sh" "$OPS/"
    export TMS_ENV_FILE="$BATS_TEST_TMPDIR/env"
    printf 'RESTIC_PASSWORD=secret-restic\n' >"$TMS_ENV_FILE"
    chmod 600 "$TMS_ENV_FILE"
    export TMS_SSH_DIR="$BATS_TEST_TMPDIR/ssh"
    export MOCK_LOG="$BATS_TEST_TMPDIR/log"
    MOCK_BIN="$BATS_TEST_TMPDIR/bin"
    mkdir -p "$MOCK_LOG" "$MOCK_BIN"

    stub id 'echo 0'
    stub ssh-keygen '
if [[ "$1" == "-lf" ]]; then echo "256 SHA256:batsfingerprint nas (ED25519)"; exit 0; fi
while [[ $# -gt 0 ]]; do [[ "$1" == "-f" ]] && f="$2"; shift; done
echo "-----BEGIN OPENSSH PRIVATE KEY----- $RANDOM" >"$f"
echo "ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIkey tms-sauvegardes" >"$f.pub"'
    stub ssh-keyscan 'echo "$*" >>"$MOCK_LOG/keyscan.log"; echo "${@: -1} ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIhost"'
    stub ssh '
echo "$*" >>"$MOCK_LOG/ssh.log"
[[ -z "${MOCK_FAIL:-}" || "$*" != *"$MOCK_FAIL"* ]]'
    stub sftp '
input="$(cat)"
{ echo "ARGS $*"; printf "%s\n" "$input"; } >>"$MOCK_LOG/sftp.log"
[[ -z "${MOCK_FAIL:-}" || "$*" != *"$MOCK_FAIL"* ]] || exit 1
if [[ -n "${MOCK_NOFOLDER:-}" && "$input" == ls* ]]; then echo "Can'"'"'t ls: \"/tms-backups\" not found" >&2; exit 1; fi
if grep -q "^chmod" <<<"$input"; then echo "setstat: Permission denied" >&2; exit 1; fi
if [[ "$input" == pwd* ]]; then echo "Remote working directory: ${MOCK_PWD:-/home/tms-backup}"; fi
exit 0'
    cat >"$OPS/backup.sh" <<'SH'
#!/usr/bin/env bash
# Like lib.sh load_env: a value already in the environment wins over .env.
repo="${RESTIC_REMOTE_REPOSITORY:-$(sed -n 's/^RESTIC_REMOTE_REPOSITORY=//p' "$TMS_ENV_FILE")}"
echo "$* repo=$repo" >>"$MOCK_LOG/backup.log"
echo "Copie vers le dépôt distant."
[[ -z "${BACKUP_FAIL:-}" ]] || exit 1
echo "0123abcd"
SH
    chmod +x "$OPS/backup.sh"
    export PATH="$MOCK_BIN:$PATH"
}

# stub <name> <bash body>: an executable on PATH.
stub() {
    printf '#!/usr/bin/env bash\n%s\n' "$2" >"$MOCK_BIN/$1"
    chmod +x "$MOCK_BIN/$1"
}

refute() {
    if "$@"; then return 1; fi
}

mode_of() {
    stat -c %a "$1" 2>/dev/null || stat -f %Lp "$1"
}

answers_default() {
    printf 'nas.lan\n\n\n\no\n'
}

@test "parse host: strips sftp:// prefix, trailing slash and spaces; refuses user@ and paths" {
    NAS_SETUP_SOURCE_ONLY=1 source "$OPS/nas-setup.sh"
    [ "$(nas_parse_host ' sftp://nas.lan/ ')" = "nas.lan" ]
    [ "$(nas_parse_host '192.168.1.20')" = "192.168.1.20" ]
    run nas_parse_host 'tms@nas.lan'
    [ "$status" -eq 1 ]
    run nas_parse_host 'nas.lan/dir'
    [ "$status" -eq 1 ]
    run nas_parse_host ''
    [ "$status" -eq 1 ]
}

@test "repository address: port 22 short form, other port URL form" {
    NAS_SETUP_SOURCE_ONLY=1 source "$OPS/nas-setup.sh"
    [ "$(nas_repository tms-backup nas.lan 22 tms-backups)" = "sftp:tms-backup@nas.lan:/tms-backups/tms" ]
    [ "$(nas_repository tms-backup nas.lan 2222 tms-backups)" = "sftp://tms-backup@nas.lan:2222//tms-backups/tms" ]
}

@test "authorized_keys merge keeps other keys and adds ours once" {
    NAS_SETUP_SOURCE_ONLY=1 source "$OPS/nas-setup.sh"
    printf 'ssh-rsa AAAA autre\n' >"$BATS_TEST_TMPDIR/ak"
    out="$(nas_merge_authorized_keys "$BATS_TEST_TMPDIR/ak" 'ssh-ed25519 BBBB tms-sauvegardes')"
    [ "$(grep -c . <<<"$out")" -eq 2 ]
    grep -qx 'ssh-rsa AAAA autre' <<<"$out"
    printf '%s\n' "$out" >"$BATS_TEST_TMPDIR/ak"
    out2="$(nas_merge_authorized_keys "$BATS_TEST_TMPDIR/ak" 'ssh-ed25519 BBBB tms-sauvegardes')"
    [ "$out2" = "$out" ]
    [ "$(nas_merge_authorized_keys "$BATS_TEST_TMPDIR/absent" 'ssh-ed25519 BBBB x')" = 'ssh-ed25519 BBBB x' ]
}

@test "happy path: .env gets the three variables, backup of .env kept, files 600, strict host check" {
    run "$OPS/nas-setup.sh" < <(answers_default)
    echo "$output"
    [ "$status" -eq 0 ]
    grep -qx 'RESTIC_REMOTE_REPOSITORY=sftp:tms-backup@nas.lan:/tms-backups/tms' "$TMS_ENV_FILE"
    grep -qx "RESTIC_REMOTE_SSH_KEY=$TMS_SSH_DIR/tms_nas" "$TMS_ENV_FILE"
    grep -qx "RESTIC_REMOTE_SSH_KNOWN_HOSTS=$TMS_SSH_DIR/tms_nas_known_hosts" "$TMS_ENV_FILE"
    grep -qx 'RESTIC_PASSWORD=secret-restic' "$TMS_ENV_FILE"
    ls "$TMS_ENV_FILE".bak-* >/dev/null
    [ "$(mode_of "$TMS_SSH_DIR/tms_nas_known_hosts")" = 600 ]
    [ "$(mode_of "$TMS_SSH_DIR/tms_nas")" = 600 ]
    [ "$(mode_of "$TMS_SSH_DIR")" = 700 ]
    grep -q 'nas.lan ssh-ed25519' "$TMS_SSH_DIR/tms_nas_known_hosts"
    refute grep -rq 'StrictHostKeyChecking=no' "$MOCK_LOG"
    refute grep -rq 'accept-new' "$MOCK_LOG"
    [[ "$output" == *"SHA256:batsfingerprint"* ]] || false
    [[ "$output" != *"PRIVATE KEY"* ]] || false
    # Key uploaded to the home .ssh, then checked with the key alone.
    grep -q '^put .* \.ssh/authorized_keys$' "$MOCK_LOG/sftp.log"
    grep -q 'BatchMode=yes' "$MOCK_LOG/sftp.log"
    grep -q -- '-O exit' "$MOCK_LOG/ssh.log"
}

@test "Synology-like chroot (sftp starts in /): key goes to home/.ssh" {
    MOCK_PWD=/ run "$OPS/nas-setup.sh" < <(answers_default)
    [ "$status" -eq 0 ]
    grep -q '^put .* home/\.ssh/authorized_keys$' "$MOCK_LOG/sftp.log"
}

@test "answer n to the fingerprint: nothing written, exit 1" {
    run "$OPS/nas-setup.sh" < <(printf 'nas.lan\n\n\n\nn\n')
    [ "$status" -eq 1 ]
    refute grep -q RESTIC_REMOTE "$TMS_ENV_FILE"
    [ ! -e "$MOCK_LOG/sftp.log" ]
}

@test "key upload fails: French message, public key shown, .env untouched" {
    MOCK_FAIL=ControlMaster=yes run "$OPS/nas-setup.sh" < <(answers_default)
    [ "$status" -eq 1 ]
    [[ "$output" == *"Connexion au NAS impossible"* ]] || false
    [[ "$output" == *"ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIkey"* ]] || false
    refute grep -q RESTIC_REMOTE "$TMS_ENV_FILE"
    refute ls "$TMS_ENV_FILE".bak-* 2>/dev/null
}

@test "folder missing on the NAS: says so, .env untouched" {
    MOCK_NOFOLDER=1 run "$OPS/nas-setup.sh" < <(answers_default)
    [ "$status" -eq 1 ]
    [[ "$output" == *"Le dossier tms-backups n'existe pas sur le NAS"* ]] || false
    refute grep -q RESTIC_REMOTE "$TMS_ENV_FILE"
}

@test "invalid answers are refused before anything is done" {
    run "$OPS/nas-setup.sh" < <(printf 'tms@nas.lan\n')
    [ "$status" -ne 0 ]
    [[ "$output" == *"Adresse du NAS invalide"* ]] || false
    run "$OPS/nas-setup.sh" < <(printf 'nas.lan\n99999\n')
    [ "$status" -ne 0 ]
    [[ "$output" == *"Port invalide"* ]] || false
    refute grep -q RESTIC_REMOTE "$TMS_ENV_FILE"
}

@test "rerun with another NAS: existing key reused, variables replaced" {
    "$OPS/nas-setup.sh" < <(answers_default)
    before="$(cat "$TMS_SSH_DIR/tms_nas")"
    "$OPS/nas-setup.sh" < <(printf 'nas2.lan\n2222\n\n\no\n')
    [ "$(cat "$TMS_SSH_DIR/tms_nas")" = "$before" ]
    [ "$(grep -c '^RESTIC_REMOTE_REPOSITORY=' "$TMS_ENV_FILE")" -eq 1 ]
    grep -qx 'RESTIC_REMOTE_REPOSITORY=sftp://tms-backup@nas2.lan:2222//tms-backups/tms' "$TMS_ENV_FILE"
    grep -q 'nas2.lan' "$TMS_SSH_DIR/tms_nas_known_hosts"
    refute grep -q '^nas.lan ' "$TMS_SSH_DIR/tms_nas_known_hosts"
}

@test "missing sftp: dies naming openssh-client" {
    local bin="$BATS_TEST_TMPDIR/minbin" c
    mkdir -p "$bin"
    for c in bash env grep mktemp date cp chmod mv cat rm mkdir dirname sed tr stat ls head tail; do
        ln -sf "$(command -v "$c")" "$bin/$c"
    done
    cp "$MOCK_BIN/id" "$MOCK_BIN/ssh" "$MOCK_BIN/ssh-keygen" "$MOCK_BIN/ssh-keyscan" "$bin/"
    PATH="$bin" run "$OPS/nas-setup.sh" </dev/null
    [ "$status" -ne 0 ]
    [[ "$output" == *"openssh-client"* ]] || false
}

@test "after setup the test backup runs once with tag manuel and success is announced" {
    run "$OPS/nas-setup.sh" < <(answers_default)
    [ "$status" -eq 0 ]
    [ "$(grep -c -- '--tag manuel' "$MOCK_LOG/backup.log")" -eq 1 ]
    [[ "$output" == *"Copie vers le dépôt distant."* ]] || false
    [[ "$output" == *"Copie sur le NAS réussie"* ]] || false
}

@test "failing test backup: exit 1, settings kept, French hint" {
    BACKUP_FAIL=1 run "$OPS/nas-setup.sh" < <(answers_default)
    [ "$status" -eq 1 ]
    grep -q '^RESTIC_REMOTE_REPOSITORY=' "$TMS_ENV_FILE"
    [[ "$output" == *"Le réglage est gardé"* ]] || false
}

@test "nothing set up (fingerprint refused): no test backup" {
    run "$OPS/nas-setup.sh" < <(printf 'nas.lan\n\n\n\nn\n')
    [ ! -e "$MOCK_LOG/backup.log" ]
}

@test "rerun with another NAS: the test backup goes to the new NAS" {
    "$OPS/nas-setup.sh" < <(answers_default)
    "$OPS/nas-setup.sh" < <(printf 'nas2.lan\n2222\n\n\no\n')
    tail -1 "$MOCK_LOG/backup.log" | grep -q 'repo=sftp://tms-backup@nas2.lan:2222//tms-backups/tms$'
}

@test "chmod refused by the NAS (ACL shares) does not fail the key upload; home made 755 in a chroot" {
    MOCK_PWD=/ run "$OPS/nas-setup.sh" < <(answers_default)
    [ "$status" -eq 0 ]
    grep -qx -- '-chmod 755 home' "$MOCK_LOG/sftp.log"
    grep -qx -- '-chmod 700 home/.ssh' "$MOCK_LOG/sftp.log"
}

@test "host key scan accepts ed25519, ecdsa and rsa NAS keys" {
    "$OPS/nas-setup.sh" < <(answers_default)
    grep -q -- '-t ed25519,ecdsa,rsa' "$MOCK_LOG/keyscan.log"
}
