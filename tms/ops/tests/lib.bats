#!/usr/bin/env bats
# Unit tests of ops/lib.sh helpers (no Docker).

setup() {
    # shellcheck source=../lib.sh
    source "$BATS_TEST_DIRNAME/../lib.sh"
    set +u
}

# refute <cmd...>: fails when the command succeeds (a bare `! cmd` never fails a bats test).
refute() {
    if "$@"; then return 1; fi
}

lt() {
    version_lt "$1" "$2" || { echo "attendu : $1 < $2" >&2; return 1; }
    if version_lt "$2" "$1"; then echo "attendu : non ($2 < $1)" >&2; return 1; fi
}

@test "versions follow semantic versioning precedence" {
    lt 0.1.0-rc.1 0.1.0
    lt 0.1.0-rc.1 0.1.0-rc.2
    lt 0.1.0-rc.9 0.1.0-rc.10
    lt 1.9.0 1.10.0
    lt 1.0.0-alpha 1.0.0-alpha.1
    lt 1.0.0-alpha.1 1.0.0-alpha.beta
    lt 1.0.0-alpha.beta 1.0.0-beta
    lt 1.0.0-beta.11 1.0.0-rc.1
    lt 0.9.9 1.0.0-rc.1
    lt 2.0.0 10.0.0
    [ "$(semver_cmp 1.2.3 1.2.3)" = "0" ]
    [ "$(semver_cmp 1.2.3+build.5 1.2.3)" = "0" ]
    [ "$(semver_cmp 1.2.03 1.2.3)" = "0" ]
}

@test "non-semver test versions keep a stable order" {
    lt bats test-ok
    lt test-broken test-ok
    lt bats test-sabotage
}

# make_repo_tar <dir> <files> [extra path]: a tar of repo/ (config + <files> long-named files),
# optionally with an extra file outside repo/ at the end.
make_repo_tar() {
    local dir="$1" i
    mkdir -p "$dir/src/repo/data/00"
    echo config >"$dir/src/repo/config"
    for ((i = 0; i < $2; i++)); do
        echo "$i" >"$dir/src/repo/data/00/$(printf 'pack-%04d-%s' "$i" "$(printf 'a%.0s' {1..90})")"
    done
    if [[ -n "${3:-}" ]]; then
        mkdir -p "$dir/src/$(dirname "$3")"
        echo x >"$dir/src/$3"
    fi
    (cd "$dir/src" && tar -cf "$dir/export.tar" repo ${3:+"$3"})
}

@test "export_archive_check accepts a large repository listing (more than 64 KB, no SIGPIPE)" {
    make_repo_tar "$BATS_TEST_TMPDIR" 1200
    [ "$(tar -tvf "$BATS_TEST_TMPDIR/export.tar" | wc -c)" -gt 65536 ]
    run export_archive_check "$BATS_TEST_TMPDIR/export.tar"
    [ "$status" -eq 0 ]
}

@test "export_archive_check refuses content outside repo/ and a truncated tar" {
    make_repo_tar "$BATS_TEST_TMPDIR" 1200 zzz/autre
    run export_archive_check "$BATS_TEST_TMPDIR/export.tar"
    [ "$status" -eq 2 ]

    # A truncated archive is unreadable (1), whatever tar flavour lists it.
    head -c 20000 "$BATS_TEST_TMPDIR/export.tar" >"$BATS_TEST_TMPDIR/truncated.tar"
    run export_archive_check "$BATS_TEST_TMPDIR/truncated.tar"
    [ "$status" -eq 1 ]
}

@test "import_mode_check: several or an unknown number of organismes refused on a single installation" {
    run import_mode_check multi 2 single
    [ "$status" -eq 1 ]
    [[ "$output" == *"Cet export contient plusieurs organismes : installez en mode multi-organismes."* ]] || false

    for tenants in "" "?" "abc"; do
        run import_mode_check multi "$tenants" single
        [ "$status" -eq 1 ]
        [[ "$output" == *"Nombre d'organismes de l'export inconnu : installez en mode multi-organismes ou vérifiez l'export."* ]] || false
        [[ "$output" != *"plusieurs organismes"* ]] || false
    done

    run import_mode_check multi 1 single
    [ "$status" -eq 0 ]
    [[ "$output" == *"deviendra l'organisme par défaut"* ]] || false
    run import_mode_check multi "" multi
    [ "$status" -eq 0 ]
    run import_mode_check single 1 multi
    [ "$status" -eq 0 ]
    [[ "$output" == *"associez un nom de domaine"* ]] || false
    run import_mode_check single 1 single
    [ "$status" -eq 0 ]
    [ -z "$output" ]
}

# sftp_stub [failing pattern]: docker replaced by a stub logging each call (one line of arguments)
# in $BATS_TEST_TMPDIR/docker.log; a call matching the pattern fails. Dedicated key (fake content)
# and known hosts in $BATS_TEST_TMPDIR, remote repository on a NAS.
sftp_stub() {
    mkdir -p "$BATS_TEST_TMPDIR/bin"
    cat >"$BATS_TEST_TMPDIR/bin/docker" <<SH
#!/usr/bin/env bash
printf '%s\n' "\$*" >>"$BATS_TEST_TMPDIR/docker.log"
[[ -z "${1:-}" || "\$*" != *"${1:-}"* ]]
SH
    chmod +x "$BATS_TEST_TMPDIR/bin/docker"
    PATH="$BATS_TEST_TMPDIR/bin:$PATH"
    printf -- '-----BEGIN OPENSSH PRIVATE KEY-----\ncle-privee-bats-ne-jamais-afficher\n-----END OPENSSH PRIVATE KEY-----\n' >"$BATS_TEST_TMPDIR/tms_nas"
    chmod 600 "$BATS_TEST_TMPDIR/tms_nas"
    echo "nas.example.lan ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIbats" >"$BATS_TEST_TMPDIR/tms_nas_known_hosts"
    export RESTIC_REPOSITORY="$BATS_TEST_TMPDIR/repo" RESTIC_PASSWORD="mot-de-passe-local-bats"
    export RESTIC_REMOTE_REPOSITORY="sftp:tms-backup@nas.example.lan:/tms-backups/tms"
    export RESTIC_REMOTE_SSH_KEY="$BATS_TEST_TMPDIR/tms_nas" RESTIC_REMOTE_SSH_KNOWN_HOSTS="$BATS_TEST_TMPDIR/tms_nas_known_hosts"
    unset RESTIC_REMOTE_ENV_FILE RESTIC_REMOTE_PASSWORD
}

SFTP_ARGS='sftp.args=-i /run/tms/ssh_key -o IdentitiesOnly=yes -o UserKnownHostsFile=/run/tms/known_hosts -o StrictHostKeyChecking=yes -o BatchMode=yes'

# every_call_is_strict_sftp: each logged restic call mounts the key and the known hosts read-only
# and passes the strict ssh options; nothing ever disables the host key check nor shows the key.
every_call_is_strict_sftp() {
    local line
    [ -s "$BATS_TEST_TMPDIR/docker.log" ]
    while IFS= read -r line; do
        [[ "$line" == *"-v $RESTIC_REMOTE_SSH_KEY:/run/tms/ssh_key:ro "* ]] || false
        [[ "$line" == *"-v $RESTIC_REMOTE_SSH_KNOWN_HOSTS:/run/tms/known_hosts:ro "* ]] || false
        [[ "$line" == *"restic/restic:0.18.0 --no-cache -o $SFTP_ARGS "* ]] || false
        [[ "$line" != *"StrictHostKeyChecking=no"* ]] || false
        [[ "$line" != *"cle-privee-bats"* ]] || false
    done <"$BATS_TEST_TMPDIR/docker.log"
}

@test "sftp copy: key and known hosts mounted read-only, host key checked strictly on every restic call" {
    sftp_stub
    run restic_remote_copy 0123abcd
    [ "$status" -eq 0 ]
    every_call_is_strict_sftp
    [ "$(wc -l <"$BATS_TEST_TMPDIR/docker.log" | tr -d ' ')" -eq 3 ]
    grep -q -- "--no-cache -o .* cat config$" "$BATS_TEST_TMPDIR/docker.log"
    grep -q -- "--no-cache -o .* copy 0123abcd$" "$BATS_TEST_TMPDIR/docker.log"
    grep -q -- "--no-cache -o .* forget --prune --host tms " "$BATS_TEST_TMPDIR/docker.log"
    # Passwords travel by name (-e), never as values; the local repository is the copy source.
    refute grep -qF "mot-de-passe-local-bats" "$BATS_TEST_TMPDIR/docker.log"
    grep -qF -- "-v $BATS_TEST_TMPDIR/repo:$BATS_TEST_TMPDIR/repo" "$BATS_TEST_TMPDIR/docker.log"
    [[ "$output" != *"cle-privee-bats"* ]] || false
}

@test "sftp copy: the first run creates the remote repository with the same options" {
    sftp_stub " cat config"
    run restic_remote_copy 0123abcd
    [ "$status" -eq 0 ]
    every_call_is_strict_sftp
    grep -q -- "--no-cache -o .* init --from-repo $BATS_TEST_TMPDIR/repo --copy-chunker-params$" "$BATS_TEST_TMPDIR/docker.log"
}

@test "sftp copy: a failing restic call fails the copy" {
    sftp_stub " copy 0123abcd"
    run restic_remote_copy 0123abcd
    [ "$status" -ne 0 ]
    refute grep -q " forget " "$BATS_TEST_TMPDIR/docker.log"
}

@test "sftp copy refuses a missing key or known hosts file, French message, nothing run, key never shown" {
    sftp_stub
    RESTIC_REMOTE_SSH_KEY="" run restic_remote_copy 0123abcd
    [ "$status" -ne 0 ]
    [[ "$output" == *"Copie SFTP : RESTIC_REMOTE_SSH_KEY (chemin de la clé SSH dédiée) manquant"* ]] || false

    RESTIC_REMOTE_SSH_KEY="$BATS_TEST_TMPDIR/absente" run restic_remote_copy 0123abcd
    [ "$status" -ne 0 ]
    [[ "$output" == *"Copie SFTP : clé SSH introuvable ou illisible (RESTIC_REMOTE_SSH_KEY=$BATS_TEST_TMPDIR/absente)."* ]] || false

    RESTIC_REMOTE_SSH_KNOWN_HOSTS="" run restic_remote_copy 0123abcd
    [ "$status" -ne 0 ]
    [[ "$output" == *"Copie SFTP : RESTIC_REMOTE_SSH_KNOWN_HOSTS (empreintes du serveur distant, ssh-keyscan) manquant"* ]] || false
    [[ "$output" != *"cle-privee-bats"* ]] || false

    RESTIC_REMOTE_SSH_KNOWN_HOSTS="$BATS_TEST_TMPDIR/absent" run restic_remote_copy 0123abcd
    [ "$status" -ne 0 ]
    [[ "$output" == *"Copie SFTP : fichier d'empreintes introuvable ou illisible"* ]] || false
    [[ "$output" != *"cle-privee-bats"* ]] || false

    [ ! -e "$BATS_TEST_TMPDIR/docker.log" ]
}

@test "non-sftp copy (S3): no SSH mount nor sftp option, credentials file passed to docker" {
    sftp_stub
    RESTIC_REMOTE_REPOSITORY="s3:https://s3.example.test/bucket/tms" RESTIC_REMOTE_ENV_FILE="$BATS_TEST_TMPDIR/remote.env" \
        RESTIC_REMOTE_SSH_KEY="" RESTIC_REMOTE_SSH_KNOWN_HOSTS="" run restic_remote_copy 0123abcd
    [ "$status" -eq 0 ]
    refute grep -q "ssh_key\|sftp.args" "$BATS_TEST_TMPDIR/docker.log"
    [ "$(grep -c -- "--env-file $BATS_TEST_TMPDIR/remote.env" "$BATS_TEST_TMPDIR/docker.log")" -eq 3 ]
}

@test "restic_nas_run: key and known hosts read-only, strict sftp options, no lock" {
    sftp_stub
    local k="$RESTIC_REMOTE_SSH_KEY" kh="$RESTIC_REMOTE_SSH_KNOWN_HOSTS"
    RESTIC_REPOSITORY="sftp:u@nas:/f/tms" RESTIC_PASSWORD="mot-de-passe-nas-bats" \
        run restic_nas_run "$k" "$kh" -v /tmp/x:/restore -- snapshots --json
    [ "$status" -eq 0 ]
    local line
    line="$(cat "$BATS_TEST_TMPDIR/docker.log")"
    [[ "$line" == *"-v $k:/run/tms/ssh_key:ro "* ]] || false
    [[ "$line" == *"-v $kh:/run/tms/known_hosts:ro "* ]] || false
    [[ "$line" == *"-v /tmp/x:/restore restic/restic:0.18.0 "* ]] || false
    [[ "$line" == *"--no-cache -o $SFTP_ARGS --no-lock snapshots --json" ]] || false
    refute grep -qF "mot-de-passe-nas-bats" "$BATS_TEST_TMPDIR/docker.log"
}

@test "compose_up_except: starts every service but the listed ones" {
    mkdir -p "$BATS_TEST_TMPDIR/bin"
    cat >"$BATS_TEST_TMPDIR/bin/docker" <<SH
#!/usr/bin/env bash
if [[ "\$*" == *" config --services" ]]; then printf '%s\n' app worker scheduler caddy postgres redis gotenberg; exit 0; fi
printf '%s\n' "\$*" >>"$BATS_TEST_TMPDIR/docker.log"
SH
    chmod +x "$BATS_TEST_TMPDIR/bin/docker"
    PATH="$BATS_TEST_TMPDIR/bin:$PATH"
    run compose_up_except "worker scheduler"
    [ "$status" -eq 0 ]
    [[ "$(cat "$BATS_TEST_TMPDIR/docker.log")" == *" up -d --wait app caddy postgres redis gotenberg" ]] || false
    : >"$BATS_TEST_TMPDIR/docker.log"
    run compose_up_except ""
    [ "$status" -eq 0 ]
    [[ "$(cat "$BATS_TEST_TMPDIR/docker.log")" == *" up -d --wait" ]] || false
}

# --- Requests of the Backups page (no Docker: TMS_OPS_HOST_DIR stands for storage/ops) -------

ops_page_setup() {
    export TMS_OPS_HOST_DIR="$BATS_TEST_TMPDIR/ops"
    export TMS_SSH_DIR="$BATS_TEST_TMPDIR/ssh"
    mkdir -p "$TMS_OPS_HOST_DIR"
}

file_mode() {
    stat -c %a "$1" 2>/dev/null || stat -f %Lp "$1"
}

@test "env_unset removes only the named line and keeps mode 600" {
    export TMS_ENV_FILE="$BATS_TEST_TMPDIR/env"
    printf 'A=1\nRESTIC_REMOTE_REPOSITORY=sftp:x\nB=2\n' >"$TMS_ENV_FILE"
    chmod 600 "$TMS_ENV_FILE"
    env_unset RESTIC_REMOTE_REPOSITORY
    [ "$(cat "$TMS_ENV_FILE")" = $'A=1\nB=2' ]
    [ "$(file_mode "$TMS_ENV_FILE")" = "600" ]
    env_unset ABSENT
    [ "$(cat "$TMS_ENV_FILE")" = $'A=1\nB=2' ]
}

@test "the request key is created once and its public half published in ops" {
    ops_page_setup
    ops_request_key_ensure vol
    [ "$(file_mode "$TMS_SSH_DIR/tms_ops_request.key")" = "600" ]
    grep -q "BEGIN PUBLIC KEY" "$TMS_OPS_HOST_DIR/request-key.pem"
    first="$(cat "$TMS_OPS_HOST_DIR/request-key.pem")"
    rm "$TMS_OPS_HOST_DIR/request-key.pem"
    ops_request_key_ensure vol
    [ "$(cat "$TMS_OPS_HOST_DIR/request-key.pem")" = "$first" ]
}

@test "a password encrypted with the public key comes back intact, never on a command line" {
    ops_page_setup
    ops_request_key_ensure vol
    secret=$'pa\'ss "w$rd x\\y'
    cipher="$(printf '%s' "$secret" | openssl pkeyutl -encrypt -pubin -inkey "$TMS_OPS_HOST_DIR/request-key.pem" \
        -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 | base64 | tr -d '\n')"
    [ "$(printf '%s' "$cipher" | ops_decrypt)" = "$secret" ]
    run ops_decrypt <<<"bm90LWEtY2lwaGVy"
    [ "$status" -ne 0 ]
}

@test "a request is read then consumed before anything else" {
    ops_page_setup
    printf '{"action":"connect","host":"nas"}' >"$TMS_OPS_HOST_DIR/nas-request.json"
    run ops_take_request vol nas-request.json
    [ "$status" -eq 0 ]
    [ "$(jq -r .host <<<"$output")" = "nas" ]
    [ ! -e "$TMS_OPS_HOST_DIR/nas-request.json" ]
    run ops_take_request vol nas-request.json
    [ "$status" -ne 0 ]
}

@test "a symlinked request is refused and left alone" {
    ops_page_setup
    printf '{}' >"$BATS_TEST_TMPDIR/elsewhere.json"
    ln -s "$BATS_TEST_TMPDIR/elsewhere.json" "$TMS_OPS_HOST_DIR/nas-request.json"
    run ops_take_request vol nas-request.json
    [ "$status" -ne 0 ]
    [ -f "$BATS_TEST_TMPDIR/elsewhere.json" ]
    # The link itself goes (never its target): the .path unit would trigger on it forever.
    [ ! -L "$TMS_OPS_HOST_DIR/nas-request.json" ]
}

@test "an unreadable request is removed, so the .path unit does not loop on it" {
    ops_page_setup
    printf '{not json' >"$TMS_OPS_HOST_DIR/export-request.json"
    run ops_take_request vol export-request.json
    [ "$status" -ne 0 ]
    [ ! -e "$TMS_OPS_HOST_DIR/export-request.json" ]
}

@test "enable_ops_requests installs the NAS and export units next to the backup ones" {
    ops_page_setup
    export TMS_SYSTEMD_DIR="$BATS_TEST_TMPDIR/systemd" TMS_DIR=/opt/tms
    mkdir -p "$TMS_SYSTEMD_DIR"
    touch "$TMS_SYSTEMD_DIR/tms-backup.service"
    enable_backup_requests() { echo called >"$BATS_TEST_TMPDIR/backup-requests"; }
    storage_volume() { echo vol; }
    ops_volume_mountpoint() { echo /var/lib/docker/volumes/vol/_data; }
    systemctl() { echo "$*" >>"$BATS_TEST_TMPDIR/systemctl.log"; }
    enable_ops_requests
    [ -f "$BATS_TEST_TMPDIR/backup-requests" ]
    [ -f "$TMS_OPS_HOST_DIR/request-key.pem" ]
    grep -q "PathExists=/var/lib/docker/volumes/vol/_data/ops/nas-request.json" "$TMS_SYSTEMD_DIR/tms-nas-request.path"
    grep -q "ExecStart=/opt/tms/ops/nas-apply.sh" "$TMS_SYSTEMD_DIR/tms-nas-request.service"
    grep -q "PathExists=/var/lib/docker/volumes/vol/_data/ops/export-request.json" "$TMS_SYSTEMD_DIR/tms-export-request.path"
    grep -q "ExecStart=/opt/tms/ops/export-apply.sh" "$TMS_SYSTEMD_DIR/tms-export-request.service"
    grep -qF 'ExecStartPre=-/usr/bin/find /var/lib/docker/volumes/vol/_data/ops -maxdepth 1 -name nas-request.json ! -type f -delete' "$TMS_SYSTEMD_DIR/tms-nas-request.service"
    grep -qF 'ExecStartPre=-/usr/bin/find /var/lib/docker/volumes/vol/_data/ops -maxdepth 1 -name export-request.json ! -type f -delete' "$TMS_SYSTEMD_DIR/tms-export-request.service"
    grep -q 'IOSchedulingClass=idle' "$TMS_SYSTEMD_DIR/tms-export-request.service"
    grep -q "enable tms-nas-request.path" "$BATS_TEST_TMPDIR/systemctl.log"
    grep -q "enable tms-export-request.path" "$BATS_TEST_TMPDIR/systemctl.log"
}

# --- NAS shown on the Backups page (host, folder, last successful copy) ----------------------

@test "remote_location reads the host and folder of a NAS repository, never the user" {
    [ "$(remote_location 'sftp:Capformation@nas.local:/Sauvegardes/tms')" = $'nas.local\tSauvegardes' ]
    [ "$(remote_location 'sftp://u@192.168.1.20:2222//Backup/tms')" = $'192.168.1.20\tBackup' ]
    [ "$(remote_location 'sftp:nas.local:/a/b/tms')" = $'nas.local\ta/b' ]
    refute remote_location 's3:https://s3.example.test/bucket/tms'
    refute remote_location 'rest:https://user:secret@host/tms'
    refute remote_location ''
}

@test "the status shows the NAS and the time of the last successful copy" {
    ops_page_setup
    printf '' | write_backup_status vol true snap1 "" 10 true true 'sftp:Capformation@nas.local:/Sauvegardes/tms'
    json="$(cat "$TMS_OPS_HOST_DIR/backup-status.json")"
    [ "$(jq -r .remote.host <<<"$json")" = "nas.local" ]
    [ "$(jq -r .remote.folder <<<"$json")" = "Sauvegardes" ]
    [ "$(jq -r .remote.last_success_at <<<"$json")" = "$(jq -r .finished_at <<<"$json")" ]
    [[ "$json" != *Capformation* ]] || false
}

@test "a failed copy keeps the last successful one of the same NAS only" {
    ops_page_setup
    printf '{"remote":{"host":"nas.local","folder":"Sauvegardes","last_success_at":"2026-12-01T02:00:00Z"}}' \
        >"$TMS_OPS_HOST_DIR/backup-status.json"
    printf '' | write_backup_status vol true snap2 "" 10 true false 'sftp:u@nas.local:/Sauvegardes/tms'
    [ "$(jq -r .remote.last_success_at "$TMS_OPS_HOST_DIR/backup-status.json")" = "2026-12-01T02:00:00Z" ]
    [ "$(jq -r .remote.success "$TMS_OPS_HOST_DIR/backup-status.json")" = "false" ]
    printf '' | write_backup_status vol true snap3 "" 10 true false 'sftp:u@autre-nas:/Sauvegardes/tms'
    [ "$(jq -r .remote.last_success_at "$TMS_OPS_HOST_DIR/backup-status.json")" = "null" ]
}

@test "without a NAS the status has no host, folder nor copy time" {
    ops_page_setup
    printf '' | write_backup_status vol true snap1 "" 10 false "" ""
    [ "$(jq -c .remote "$TMS_OPS_HOST_DIR/backup-status.json")" = '{"configured":false,"success":null,"host":null,"folder":null,"last_success_at":null}' ]
}

# images_stub: docker replaced by a stub listing three images of the application repository
# (ids aaa, bbb, ccc) and logging each call in $BATS_TEST_TMPDIR/docker.log; « image rm ccc » fails.
images_stub() {
    mkdir -p "$BATS_TEST_TMPDIR/bin"
    cat >"$BATS_TEST_TMPDIR/bin/docker" <<SH
#!/usr/bin/env bash
printf '%s\n' "\$*" >>"$BATS_TEST_TMPDIR/docker.log"
case "\$*" in
    "image ls --no-trunc --format {{.ID}} ghcr.io/acme/tms") printf 'sha256:aaa\nsha256:bbb\nsha256:bbb\nsha256:ccc\nsha256:ddd\n' ;;
    "image rm sha256:ccc") exit 1 ;;
esac
SH
    chmod +x "$BATS_TEST_TMPDIR/bin/docker"
    PATH="$BATS_TEST_TMPDIR/bin:$PATH"
}

@test "prune_app_images removes the application images except the kept ones, never failing" {
    images_stub
    run prune_app_images ghcr.io/acme/tms sha256:aaa sha256:bbb
    [ "$status" -eq 0 ]
    refute grep -q "image rm sha256:aaa" "$BATS_TEST_TMPDIR/docker.log"
    refute grep -q "image rm sha256:bbb" "$BATS_TEST_TMPDIR/docker.log"
    grep -q "^image rm sha256:ccc$" "$BATS_TEST_TMPDIR/docker.log"
    grep -q "^image rm sha256:ddd$" "$BATS_TEST_TMPDIR/docker.log"
    grep -q "^image prune -f$" "$BATS_TEST_TMPDIR/docker.log"
    refute grep -q "image rm -f\|prune -a\|volume" "$BATS_TEST_TMPDIR/docker.log"
}

@test "prune_app_images without a repository or a kept image removes nothing" {
    images_stub
    run prune_app_images "" sha256:aaa
    [ "$status" -eq 0 ]
    run prune_app_images ghcr.io/acme/tms ""
    [ "$status" -eq 0 ]
    refute grep -q "image rm" "$BATS_TEST_TMPDIR/docker.log"
}

@test "image_repository strips the tag and the digest, keeping a registry port" {
    [ "$(image_repository ghcr.io/acme/tms:0.15.90@sha256:abc)" = "ghcr.io/acme/tms" ]
    [ "$(image_repository registry.lan:5000/tms:1.0.0)" = "registry.lan:5000/tms" ]
    [ "$(image_repository ghcr.io/acme/tms@sha256:abc)" = "ghcr.io/acme/tms" ]
    [ "$(image_repository tms-ci:bats)" = "tms-ci" ]
}
