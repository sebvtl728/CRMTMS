#!/usr/bin/env bats
# ops/nas-restore.sh: guided rebuild of a lost server from the backups copied to a NAS (no Docker).
# ssh, sftp, ssh-keygen, ssh-keyscan, id and docker are stubs; so are ops/backup.sh,
# ops/restore.sh and ops/after-restore.sh. Every call goes, in order, to $MOCK_LOG/calls.log.
# The docker stub plays restic from the variables it receives by name (RESTIC_REPOSITORY,
# RESTIC_PASSWORD): the NAS repository opens with $NAS_PASS; the local one with the password
# recorded in $MOCK_STATE/local_pass (absent: no local repository).

NAS_PASS="ancien-mot-de-passe-bats"
GEN_PASS="mot-de-passe-genere-bats"
NAS_REPO="sftp:tms-backup@nas.lan:/tms-backups/tms"

setup() {
    OPS="$BATS_TEST_TMPDIR/ops"
    mkdir -p "$OPS"
    cp "$BATS_TEST_DIRNAME/../lib.sh" "$BATS_TEST_DIRNAME/../nas-lib.sh" "$BATS_TEST_DIRNAME/../nas-restore.sh" "$OPS/"
    export TMS_DIR="$BATS_TEST_TMPDIR" TMS_LOCK_FILE="$BATS_TEST_TMPDIR/ops.lock"
    export TMS_ENV_FILE="$BATS_TEST_TMPDIR/env"
    printf 'RESTIC_PASSWORD=%s\nRESTIC_REPOSITORY=%s\nTMS_VERSION=0.9.0\nAPP_KEY=base64:nouvelle\n' \
        "$GEN_PASS" "$BATS_TEST_TMPDIR/local-repo" >"$TMS_ENV_FILE"
    chmod 600 "$TMS_ENV_FILE"
    export TMS_SSH_DIR="$BATS_TEST_TMPDIR/ssh"
    export MOCK_LOG="$BATS_TEST_TMPDIR/log" MOCK_STATE="$BATS_TEST_TMPDIR/state"
    MOCK_BIN="$BATS_TEST_TMPDIR/bin"
    mkdir -p "$MOCK_LOG" "$MOCK_BIN" "$MOCK_STATE"
    printf '%s' "$GEN_PASS" >"$MOCK_STATE/local_pass"
    export MOCK_NAS_PASS="$NAS_PASS"
    export MOCK_META="APP_KEY=base64:ancienne
TMS_VERSION=0.8.2
TMS_MODE=single
TMS_TENANTS=1"
    snapshots_json 3 >"$MOCK_STATE/snapshots.json"
    export TMS_NAS_RESTIC_PASSWORD="$NAS_PASS"

    stub id 'echo 0'
    stub ssh-keygen '
if [[ "$1" == "-lf" ]]; then echo "256 SHA256:batsfingerprint nas (ED25519)"; exit 0; fi
while [[ $# -gt 0 ]]; do [[ "$1" == "-f" ]] && f="$2"; shift; done
echo "-----BEGIN OPENSSH PRIVATE KEY----- cle-privee-bats" >"$f"
echo "ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIkey tms-sauvegardes" >"$f.pub"'
    stub ssh-keyscan 'echo "keyscan $*" >>"$MOCK_LOG/calls.log"; echo "${@: -1} ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIhost"'
    stub ssh 'echo "ssh $*" >>"$MOCK_LOG/calls.log"'
    stub sftp '
input="$(cat)"
{ echo "sftp $*"; printf "%s\n" "$input"; } >>"$MOCK_LOG/calls.log"
if [[ "$input" == pwd* ]]; then echo "Remote working directory: /home/tms-backup"; fi
exit 0'
    stub docker '
echo "docker $*" >>"$MOCK_LOG/calls.log"
if [[ "$1" == compose ]]; then
    [[ "$*" == *" ps -a -q worker scheduler" ]] && printf "c1\nc2\n"
    exit 0
fi
[[ "$1" == run ]] || exit 0
args=" $* "
args="${args#* restic/restic:0.18.0 --no-cache }"
if [[ "$RESTIC_REPOSITORY" == sftp:* ]]; then
    [[ "$RESTIC_PASSWORD" == "$MOCK_NAS_PASS" ]] || exit 12
    [[ -z "${MOCK_NAS_ABSENT:-}" ]] || exit 10
    case "$args" in
        *" snapshots --json --host tms "*) cat "$MOCK_STATE/snapshots.json" ;;
        *" dump "*) printf "%s\n" "$MOCK_META" ;;
    esac
    exit 0
fi
[[ -f "$MOCK_STATE/local_pass" ]] || { [[ "$args" == "cat config " ]] && exit 10; }
case "$args" in
    "cat config ") [[ "$RESTIC_PASSWORD" == "$(cat "$MOCK_STATE/local_pass")" ]] || exit 12 ;;
    "key list --json ") printf "[{\"current\":false,\"id\":\"bbbb2222\"},{\"current\":true,\"id\":\"aaaa1111\",\"userName\":\"root\"}]\n" ;;
    "key add --new-password-file /run/tms/newpass ")
        file="$(sed -n "s/.* -v \([^ ]*\):\/run\/tms\/newpass:ro .*/\1/p" <<<"$*")"
        [[ -n "$file" && -f "$file" ]] || exit 1
        cp "$file" "$MOCK_STATE/local_pass" ;;
esac
exit 0'
    for script in backup restore after-restore; do
        cat >"$OPS/$script.sh" <<'SH'
#!/usr/bin/env bash
name="$(basename "$0" .sh)"
pass=unset
[[ -z "${TMS_RESTORE_PASSWORD:-}" ]] || pass=set
echo "$name $* NO_REMOTE=${TMS_BACKUP_NO_REMOTE:-} REPO=${TMS_RESTORE_REPOSITORY:-} PASS=$pass KEY=${TMS_RESTORE_SSH_KEY:-} KNOWN=${TMS_RESTORE_SSH_KNOWN_HOSTS:-} KEEP=${TMS_RESTORE_KEEP_STOPPED:-}" >>"$MOCK_LOG/calls.log"
case "$name" in
    backup) echo "5afe0001" ;;
    after-restore) printf '  Organismes   : 1\n  Utilisateurs : 7\n  Entreprises  : 12\n  Personnes    : 30\n  Sessions     : 4\n  Fichiers     : 9\n' ;;
esac
exit "${MOCK_FAIL_RESTORE:-0}"
SH
        chmod +x "$OPS/$script.sh"
    done
    sed -i.bak 's/exit "${MOCK_FAIL_RESTORE:-0}"/exit 0/' "$OPS/backup.sh" "$OPS/after-restore.sh"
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

# snapshots_json <n>: restic snapshots --json of n backups, oldest first, ids 0001… (hex), the
# first one with a nested summary, the second one without version tag, the last one tagged manuel.
snapshots_json() {
    local n="$1" i sep="" tags
    printf '['
    for ((i = 1; i <= n; i++)); do
        tags='"tms","version:0.8.2"'
        ((i != 2)) || tags='"tms"'
        ((i != n)) || tags='"tms","manuel","version:0.8.2"'
        printf '%s{"time":"2026-11-%02dT01:30:00.123456789Z","tree":"ffff%04x","paths":["/backup-data"],"hostname":"tms","username":"root","tags":[%s],"program_version":"restic 0.18.0",' "$sep" "$i" "$i" "$tags"
        ((i != 1)) || printf '"summary":{"backup_start":"2026-11-01T01:30:00Z","files_new":3,"total_bytes_processed":1024},'
        printf '"id":"%04x%s","short_id":"%04xeeee"}' "$i" "$(printf 'e%.0s' {1..60})" "$i"
        sep=","
    done
    printf ']\n'
}

# answers: address, port, user, folder (defaults), « remplace ? », « continuer ? », choice.
answers() {
    printf 'nas.lan\n\n\n\n%s\no\n%s\n' "${1:-o}" "${2:-}"
}

run_restore() {
    run "$OPS/nas-restore.sh" < <(answers "$@")
}

calls() {
    cat "$MOCK_LOG/calls.log" 2>/dev/null || true
}

newest_id() {
    printf '0003%s' "$(printf 'e%.0s' {1..60})"
}

@test "snapshot_rows: newest first, at most 20, version and label read from the tags" {
    NAS_RESTORE_SOURCE_ONLY=1 source "$OPS/nas-restore.sh"
    run snapshot_rows "$(snapshots_json 22)"
    [ "$status" -eq 0 ]
    [ "${#lines[@]}" -eq 20 ]
    [ "${lines[0]}" = "0016$(printf 'e%.0s' {1..60})|2026-11-22T01:30:00.123456789Z|0.8.2|manuel" ]
    [ "${lines[1]}" = "0015$(printf 'e%.0s' {1..60})|2026-11-21T01:30:00.123456789Z|0.8.2|" ]
    [ "${lines[19]}" = "0003$(printf 'e%.0s' {1..60})|2026-11-03T01:30:00.123456789Z|0.8.2|" ]

    run snapshot_rows "$(snapshots_json 3)"
    [ "${#lines[@]}" -eq 3 ]
    [ "${lines[1]}" = "0002$(printf 'e%.0s' {1..60})|2026-11-02T01:30:00.123456789Z|inconnue|" ]
    [ "${lines[2]}" = "0001$(printf 'e%.0s' {1..60})|2026-11-01T01:30:00.123456789Z|0.8.2|" ]

    run snapshot_rows "[]"
    [ "$status" -eq 0 ]
    [ -z "$output" ]
}

@test "paris_time: UTC time shown in Paris time" {
    date -d @0 >/dev/null 2>&1 || skip "date -d (GNU) absent"
    NAS_RESTORE_SOURCE_ONLY=1 source "$OPS/nas-restore.sh"
    [ "$(paris_time 2026-12-05T01:30:00Z)" = "05/12/2026 à 02:30" ]
}

@test "paris_time: unreadable date shown as is" {
    NAS_RESTORE_SOURCE_ONLY=1 source "$OPS/nas-restore.sh"
    date -d @0 >/dev/null 2>&1 && skip "date -d (GNU) reads it"
    [ "$(paris_time 2026-12-05T01:30:00.123Z)" = "2026-12-05 01:30" ]
}

@test "replace: restores the chosen backup from the NAS, then sets the nightly copy to the same folder" {
    run_restore o
    [ "$status" -eq 0 ]
    local restore
    restore="$(grep '^restore ' "$MOCK_LOG/calls.log")"
    [[ "$restore" == "restore --with-app-key $(newest_id) NO_REMOTE= REPO=$NAS_REPO PASS=set KEY=$TMS_SSH_DIR/tms_nas KNOWN=$TMS_SSH_DIR/tms_nas_known_hosts KEEP=" ]] || false
    grep -q '^after-restore --keep-stopped  NO_REMOTE' "$MOCK_LOG/calls.log"
    grep -qx "RESTIC_REMOTE_REPOSITORY=$NAS_REPO" "$TMS_ENV_FILE"
    grep -qx "RESTIC_REMOTE_SSH_KEY=$TMS_SSH_DIR/tms_nas" "$TMS_ENV_FILE"
    grep -qx "RESTIC_REMOTE_SSH_KNOWN_HOSTS=$TMS_SSH_DIR/tms_nas_known_hosts" "$TMS_ENV_FILE"
    grep -qx "RESTIC_PASSWORD=$NAS_PASS" "$TMS_ENV_FILE"
    [[ "$output" == *"Reconstruction terminée (sauvegarde du "*", version 0.8.2). Récapitulatif de contrôle :"* ]] || false
    [[ "$output" == *"  Utilisateurs : 7"* ]] || false
    [[ "$output" == *"La copie de chaque nuit reprend sur le NAS nas.lan (dossier tms-backups)."* ]] || false
    [[ "$output" == *"ops/restore.sh --with-app-key 5afe0001"* ]] || false
    [[ "$output" == *"ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIkey tms-sauvegardes"* ]] || false
    # Every NAS read goes through the strict options, without lock.
    while IFS= read -r line; do
        [[ "$line" == *"-o sftp.args="*"StrictHostKeyChecking=yes -o BatchMode=yes --no-lock "* ]] || false
    done < <(grep 'docker run' "$MOCK_LOG/calls.log" | grep -v "local-repo")
}

@test "the safety backup never copies to the NAS" {
    run_restore o
    [ "$status" -eq 0 ]
    grep -q '^backup --tag pre-import NO_REMOTE=1 ' "$MOCK_LOG/calls.log"

    # Rerun after a « Oui »: .env already copies to the NAS.
    : >"$MOCK_LOG/calls.log"
    run_restore o
    [ "$status" -eq 0 ]
    grep -q '^backup --tag pre-import NO_REMOTE=1 ' "$MOCK_LOG/calls.log"
}

@test "replace: the old backup password is added to the local repository before the safety backup, the generated key removed" {
    run_restore o
    [ "$status" -eq 0 ]
    local order
    order="$(grep -oE 'key list|key add --new-password-file /run/tms/newpass|^backup --tag pre-import|key remove aaaa1111' "$MOCK_LOG/calls.log" | tr '\n' ';')"
    [ "$order" = "key list;key add --new-password-file /run/tms/newpass;backup --tag pre-import;key remove aaaa1111;" ]
    [ "$(cat "$MOCK_STATE/local_pass")" = "$NAS_PASS" ]
    refute grep -qF "$NAS_PASS" "$MOCK_LOG/calls.log"
    refute grep -qF "$GEN_PASS" "$MOCK_LOG/calls.log"
    [ -z "$(find "$BATS_TEST_TMPDIR" -name newpass -print)" ]
    [ -z "$(find "${TMPDIR:-/tmp}" -maxdepth 2 -path '*tms-nas.*' -print 2>/dev/null)" ]
}

@test "replace without local repository: the old password only written into .env" {
    rm "$MOCK_STATE/local_pass"
    run_restore o
    [ "$status" -eq 0 ]
    refute grep -qE ' key (list|add|remove)' "$MOCK_LOG/calls.log"
    grep -qx "RESTIC_PASSWORD=$NAS_PASS" "$TMS_ENV_FILE"
}

@test "rerun: local repository already opened by the old password, no key change" {
    printf '%s' "$NAS_PASS" >"$MOCK_STATE/local_pass"
    run_restore o
    [ "$status" -eq 0 ]
    refute grep -qE ' key (list|add|remove)' "$MOCK_LOG/calls.log"
    grep -q '^restore --with-app-key ' "$MOCK_LOG/calls.log"
    # The run before stopped between « key add » and .env: .env takes the old password now.
    grep -qx "RESTIC_PASSWORD=$NAS_PASS" "$TMS_ENV_FILE"
}

@test "drill: worker and scheduler kept stopped and never restart, nothing written to the NAS nor to .env copy settings" {
    run_restore n
    [ "$status" -eq 0 ]
    grep -q "^restore --with-app-key $(newest_id) .* KEEP=worker scheduler$" "$MOCK_LOG/calls.log"
    grep -q '^after-restore --keep-stopped worker scheduler ' "$MOCK_LOG/calls.log"
    grep -q '^docker update --restart=no c1 c2$' "$MOCK_LOG/calls.log"
    refute grep -E 'docker run .* (copy|init|forget|key|backup) ' "$MOCK_LOG/calls.log"
    refute grep -q 'RESTIC_REMOTE_' "$TMS_ENV_FILE"
    grep -qx "RESTIC_PASSWORD=$GEN_PASS" "$TMS_ENV_FILE"
    [[ "$output" == *"Exercice réussi : la sauvegarde du "*" se remet en place."* ]] || false
    [[ "$output" == *"  Sessions     : 4"* ]] || false
    [[ "$output" == *"restent arrêtés sur cette machine"* ]] || false
    [[ "$output" == *"supprimez du NAS la ligne de cette machine"*"ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIkey tms-sauvegardes"* ]] || false
}

@test "drill: a failed restore never suggests a rollback that would start worker and scheduler" {
    MOCK_FAIL_RESTORE=1 run_restore n
    [ "$status" -ne 0 ]
    [[ "$output" == *'TMS_RESTORE_KEEP_STOPPED="worker scheduler" ops/restore.sh --with-app-key 5afe0001'* ]] || false
}

@test "a failure while saving the NAS settings after a good restore never suggests a rollback" {
    stub cp '[[ "$*" != *".bak-"* ]] || exit 1; exec /bin/cp "$@"'
    run_restore o
    [ "$status" -ne 0 ]
    [[ "$output" == *"relancez sudo"*"nas-setup.sh"* ]] || false
    [[ "$output" != *"Pour revenir à l'état d'avant"* ]] || false
}

@test "drill refused on a server that already copies to the NAS, before any connection" {
    printf 'RESTIC_REMOTE_REPOSITORY=%s\n' "$NAS_REPO" >>"$TMS_ENV_FILE"
    run_restore n
    [ "$status" -ne 0 ]
    [[ "$output" == *"Ce serveur copie déjà ses sauvegardes sur le NAS : c'est sans doute le serveur en service. Faites l'exercice sur une autre machine."* ]] || false
    [ -z "$(calls)" ]
}

@test "wrong backup password: French message, two more tries, nothing changed" {
    local before
    before="$(cat "$TMS_ENV_FILE")"
    MOCK_NAS_PASS="autre" run_restore o
    [ "$status" -ne 0 ]
    [ "$(grep -o 'Mot de passe des sauvegardes incorrect' <<<"$output" | wc -l | tr -d ' ')" -eq 1 ]
    [ "$before" = "$(cat "$TMS_ENV_FILE")" ]

    unset TMS_NAS_RESTIC_PASSWORD
    run "$OPS/nas-restore.sh" < <(printf 'nas.lan\n\n\n\no\no\nfaux1\nfaux2\nfaux3\n')
    [ "$status" -ne 0 ]
    [ "$(grep -o 'Mot de passe des sauvegardes incorrect' <<<"$output" | wc -l | tr -d ' ')" -eq 3 ]
    [[ "$output" == *"Reconstruction abandonnée : rien n'a été modifié."* ]] || false
    [ "$before" = "$(cat "$TMS_ENV_FILE")" ]
    refute grep -qE '^(backup|restore|after-restore) ' "$MOCK_LOG/calls.log"

    # Typed: the second try is the good one.
    : >"$MOCK_LOG/calls.log"
    run "$OPS/nas-restore.sh" < <(printf 'nas.lan\n\n\n\nn\no\nfaux1\n%s\n\n' "$NAS_PASS")
    [ "$status" -eq 0 ]
    [[ "$output" == *"Exercice réussi"* ]] || false
}

@test "no backup in the NAS folder: says so, nothing changed" {
    local before
    before="$(cat "$TMS_ENV_FILE")"
    MOCK_NAS_ABSENT=1 run_restore o
    [ "$status" -ne 0 ]
    [[ "$output" == *"Aucune sauvegarde Octopus-ERP dans le dossier tms-backups du NAS."* ]] || false

    echo '[]' >"$MOCK_STATE/snapshots.json"
    run_restore o
    [ "$status" -ne 0 ]
    [[ "$output" == *"Aucune sauvegarde Octopus-ERP dans le dossier tms-backups du NAS."* ]] || false
    [ "$before" = "$(cat "$TMS_ENV_FILE")" ]
    refute grep -qE '^(backup|restore) |key add' "$MOCK_LOG/calls.log"
}

@test "backup newer than the installed version: refused with the update command" {
    MOCK_META="APP_KEY=base64:ancienne
TMS_VERSION=1.0.0" run_restore o
    [ "$status" -ne 0 ]
    [[ "$output" == *"Cette sauvegarde vient de la version 1.0.0, plus récente que la version installée (0.9.0) : mettez d'abord à jour en 1.0.0 (ops/update.sh --version 1.0.0), puis relancez."* ]] || false
    refute grep -qE '^(backup|restore) |key add' "$MOCK_LOG/calls.log"

    MOCK_META="TMS_VERSION=0.8.2" run_restore o
    [ "$status" -ne 0 ]
    [[ "$output" == *"APP_KEY"* ]] || false
}

@test "choice out of range asked again, then abandoned" {
    run "$OPS/nas-restore.sh" < <(printf 'nas.lan\n\n\n\no\no\n4\n0\n')
    [ "$status" -ne 0 ]
    [[ "$output" == *"Reconstruction abandonnée : rien n'a été modifié."* ]] || false
    refute grep -qE '^(backup|restore) ' "$MOCK_LOG/calls.log"

    : >"$MOCK_LOG/calls.log"
    run "$OPS/nas-restore.sh" < <(printf 'nas.lan\n\n\n\nn\no\nabc\n2\n')
    [ "$status" -eq 0 ]
    grep -q "^restore --with-app-key 0002" "$MOCK_LOG/calls.log"
}

@test "a failed restore says how to go back to the state before" {
    MOCK_FAIL_RESTORE=1 run_restore o
    [ "$status" -ne 0 ]
    [[ "$output" == *"Reconstruction interrompue. Pour revenir à l'état d'avant : ops/restore.sh --with-app-key 5afe0001"* ]] || false
    refute grep -q '^RESTIC_REMOTE_' "$TMS_ENV_FILE"
}

@test "passwords never on a command line nor in the output" {
    run_restore o
    [ "$status" -eq 0 ]
    [[ "$output" != *"$NAS_PASS"* && "$output" != *"$GEN_PASS"* ]] || false
    refute grep -rqF -e "$NAS_PASS" -e "$GEN_PASS" "$MOCK_LOG"
    [[ "$output" != *"cle-privee-bats"* ]] || false
}
