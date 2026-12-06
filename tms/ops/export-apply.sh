#!/usr/bin/env bash
# Export prepared from Administration › Sauvegardes, to download from the page for 24 hours.
#
#   started by tms-export-request.path when the application writes ops/export-request.json
#
# The request is consumed first; the export password, encrypted in the browser with
# ops/request-key.pem, is decrypted here and handed to ops/export.sh through TMS_EXPORT_PASSWORD
# only (never on a command line, in a file or a log). Never --stop: the application stays online
# for the download. One export kept: the previous one is removed first. The file is copied into
# ops/exports/ (mode 640, owned by the app user); ops/export-status.json tells the page its
# name, size, SHA-256, requester and expiry (ops_exports_cleanup removes it after 24 hours).
set -euo pipefail

# shellcheck source=lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

VOLUME=""
STARTED_AT=""
REQUESTED_BY=""
WORK=""

now() {
    epoch_iso "$(date +%s)"
}

# status <state> <message> [file size sha256 expires_epoch]: ops/export-status.json.
# shellcheck disable=SC2016  # jq program reads $ENV
status() {
    local expires="${6:-}"
    S_STATE="$1" S_MESSAGE="$2" S_FILE="${3:-}" S_SIZE="${4:-}" S_SHA="${5:-}" S_EXP="$expires" \
        S_EXP_ISO="$( [[ -z "$expires" ]] || epoch_iso "$expires")" S_STARTED="$STARTED_AT" \
        S_FINISHED="$( [[ "$1" == running ]] || now)" S_BY="$REQUESTED_BY" \
        ops_status_write "$VOLUME" export-status.json '{state: $ENV.S_STATE, message: $ENV.S_MESSAGE,
        started_at: $ENV.S_STARTED, finished_at: (if $ENV.S_FINISHED == "" then null else $ENV.S_FINISHED end),
        requested_by_id: (if $ENV.S_BY == "" then null else $ENV.S_BY end),
        file: (if $ENV.S_FILE == "" then null else $ENV.S_FILE end),
        size_bytes: (if $ENV.S_SIZE == "" then null else ($ENV.S_SIZE | tonumber) end),
        sha256: (if $ENV.S_SHA == "" then null else $ENV.S_SHA end),
        expires_epoch: (if $ENV.S_EXP == "" then null else ($ENV.S_EXP | tonumber) end),
        expires_at: (if $ENV.S_EXP_ISO == "" then null else $ENV.S_EXP_ISO end)}' \
        S_STATE S_MESSAGE S_FILE S_SIZE S_SHA S_EXP S_EXP_ISO S_STARTED S_FINISHED S_BY
}

fail() {
    status failed "$1"
    exit 1
}

cleanup() {
    [[ -z "$WORK" ]] || rm -rf "$WORK"
}

# free_bytes: free space where the export lands (storage volume).
free_bytes() {
    local path="${TMS_OPS_HOST_DIR:-}"
    [[ -n "$path" ]] || path="$(ops_volume_mountpoint "$VOLUME")" || return 1
    df -Pk "$path" | awk 'NR == 2 { print $4 * 1024 }'
}

main() {
    require_root
    if [[ -z "${TMS_OPS_HOST_DIR:-}" ]]; then
        load_env
        VOLUME="$(storage_volume)" || die "Volume storage introuvable."
    fi
    local request
    request="$(ops_take_request "$VOLUME" export-request.json)" || exit 0
    REQUESTED_BY="$(jq -r '.requested_by_id // ""' <<<"$request")"
    STARTED_AT="$(now)"
    exec 9>>"$TMS_LOCK_FILE" || fail "Une autre opération est en cours sur le serveur, réessayez dans quelques minutes."
    lock_fd9 || fail "Une autre opération est en cours sur le serveur, réessayez dans quelques minutes."
    export TMS_LOCK_HELD=1
    status running "Préparation de l'export…"
    ops_file_remove "$VOLUME" exports || fail "L'export précédent n'a pas pu être effacé."

    local password
    password="$(jq -r '.password_encrypted // ""' <<<"$request" | ops_decrypt)" \
        || fail "La demande n'a pas pu être lue : rechargez la page et recommencez."
    [[ ${#password} -ge 12 ]] || fail "La demande n'a pas pu être lue : rechargez la page et recommencez."

    local last free
    last="$(ops_json_read "$VOLUME" backup-status.json | jq -r '.size_bytes // 0' 2>/dev/null)" || last=0
    [[ "$last" =~ ^[0-9]+$ ]] || last=0
    # Peak: export.sh's work repository and archive, then the copy in the volume.
    if free="$(free_bytes)" && [[ "$free" =~ ^[0-9]+$ ]] && ((free < 3 * last)); then
        fail "Pas assez de place sur le serveur pour préparer l'export : libérez de l'espace disque, puis recommencez."
    fi

    WORK="$(umask 077 && mktemp -d "${TMS_BACKUP_TMPDIR:-/var/tmp}/tms-export-apply.XXXXXX")"
    trap cleanup EXIT
    local out file
    if ! out="$(TMS_EXPORT_PASSWORD="$password" "$TMS_OPS_DIR/export.sh" --output "$WORK" </dev/null)"; then
        fail "L'export a échoué. Réessayez ; si l'échec revient, lancez « sudo $TMS_OPS_DIR/export.sh » sur le serveur pour voir le détail."
    fi
    password=""
    file="$(printf '%s\n' "$out" | tail -n 1)"
    [[ -f "$file" && "$file" == "$WORK"/* ]] || fail "L'export a échoué : fichier introuvable."
    local name size sha expires
    name="$(basename "$file")"
    size="$(wc -c <"$file" | tr -d ' ')"
    sha="$(sha256_of "$file")"
    ops_file_put "$VOLUME" "$file" "exports/$name" 640 || fail "L'export n'a pas pu être mis à disposition de l'application."
    expires=$(($(date +%s) + 86400))
    status "done" "L'export est prêt : téléchargez-le avant son effacement, dans 24 heures." "$name" "$size" "$sha" "$expires"
}

main "$@"
