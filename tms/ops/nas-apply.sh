#!/usr/bin/env bash
# Copy to the NAS, connected or stopped from Administration › Sauvegardes (no question asked).
#
#   started by tms-nas-request.path when the application writes ops/nas-request.json
#
# The request is consumed first. « connect »: the NAS password, encrypted in the browser with
# ops/request-key.pem, is decrypted here with the private request key and handed to ssh through
# SSH_ASKPASS only (never on a command line, in a file or a log), to install the dedicated key
# on the NAS like nas-setup.sh; the key alone is then checked on the folder, the settings are
# written into .env and a backup is requested (« Sauvegarder maintenant »): the first copy runs
# as an ordinary backup, never under this script's lock. Host key of the NAS: recorded for a new
# address, refused when it changed unless the request says the NAS was reinstalled
# (accept_new_host_key). « disconnect »: the three settings removed from .env (key kept).
# Result in ops/nas-status.json, read by the page. A refused request changes nothing.
set -euo pipefail

# shellcheck source=lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
# shellcheck source=nas-lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/nas-lib.sh"

VOLUME=""
ACTION=""
STARTED_AT=""
FINGERPRINT=""
FINGERPRINT_CHANGED=false

now() {
    date '+%Y-%m-%dT%H:%M:%S%z' | sed -E 's/([0-9]{2})([0-9]{2})$/\1:\2/'
}

# status <state> <message>: ops/nas-status.json.
# shellcheck disable=SC2016  # jq programs read $ENV
status() {
    S_STATE="$1" S_MESSAGE="$2" S_ACTION="$ACTION" S_STARTED="$STARTED_AT" S_FINISHED="$( [[ "$1" == running ]] || now)" \
        S_HOST="$NAS_HOST" S_FOLDER="$NAS_FOLDER" S_FINGERPRINT="$FINGERPRINT" S_CHANGED="$FINGERPRINT_CHANGED" \
        ops_status_write "$VOLUME" nas-status.json '{state: $ENV.S_STATE, action: $ENV.S_ACTION, started_at: $ENV.S_STARTED,
        finished_at: (if $ENV.S_FINISHED == "" then null else $ENV.S_FINISHED end), message: $ENV.S_MESSAGE,
        host: (if $ENV.S_HOST == "" then null else $ENV.S_HOST end), folder: (if $ENV.S_FOLDER == "" then null else $ENV.S_FOLDER end),
        fingerprint: (if $ENV.S_FINGERPRINT == "" then null else $ENV.S_FINGERPRINT end), fingerprint_changed: ($ENV.S_CHANGED == "true")}' \
        S_STATE S_MESSAGE S_ACTION S_STARTED S_FINISHED S_HOST S_FOLDER S_FINGERPRINT S_CHANGED
}

fail() {
    status failed "$1"
    exit 1
}

# host_keys <known hosts file> <first field>: « type key » of that host, sorted.
host_keys() {
    [[ -f "$1" ]] || return 0
    awk -v h="$2" '$1 == h { print $2, $3 }' "$1" | sort
}

connect() {
    local request="$1" port
    NAS_HOST="$(nas_parse_host "$(jq -r '.host // ""' <<<"$request")")" || NAS_HOST=""
    port="$(jq -r '.port // ""' <<<"$request")"
    NAS_USER="$(jq -r '.user // ""' <<<"$request")"
    NAS_FOLDER="$(jq -r '.folder // ""' <<<"$request")"
    if [[ -z "$NAS_HOST" || ! "$port" =~ ^[0-9]{1,5}$ ]] || ((port < 1 || port > 65535)) \
        || [[ ! "$NAS_USER" =~ ^[A-Za-z0-9._-]+$ || ! "$NAS_FOLDER" =~ ^[A-Za-z0-9._-]+$ ]]; then
        NAS_FOLDER=""
        fail "Réglage refusé : l'adresse, le port, l'utilisateur ou le dossier du NAS n'est pas valide."
    fi
    NAS_PORT="$port"
    local password
    password="$(jq -r '.password_encrypted // ""' <<<"$request" | ops_decrypt)" \
        || fail "La demande n'a pas pu être lue : rechargez la page et recommencez."
    [[ -n "$password" ]] || fail "La demande n'a pas pu être lue : rechargez la page et recommencez."

    WORK="$(mktemp -d "${TMPDIR:-/tmp}/tms-nas.XXXXXX")"
    chmod 700 "$WORK"
    CONTROL="$WORK/cm"
    trap 'nas_cleanup' EXIT

    (umask 077 && mkdir -p "$TMS_SSH_DIR")
    chmod 700 "$TMS_SSH_DIR"
    if [[ ! -f "$NAS_KEY" ]]; then
        ssh-keygen -q -t ed25519 -N '' -C "tms-sauvegardes $(hostname) $(date '+%Y-%m-%d')" -f "$NAS_KEY" >/dev/null
    fi
    chmod 600 "$NAS_KEY"

    # Host key: new address recorded, same key fine, another key refused unless accepted.
    local known="$WORK/known_hosts" name
    ssh-keyscan -t ed25519,ecdsa,rsa -p "$NAS_PORT" "$NAS_HOST" >"$known" 2>/dev/null || true
    [[ -s "$known" ]] || fail "Le NAS $NAS_HOST ne répond pas sur le port $NAS_PORT : vérifiez l'adresse, le port et que SFTP est activé."
    FINGERPRINT="$(ssh-keygen -lf "$known" | awk 'NR == 1 {print $2}')"
    name="$(awk 'NR == 1 {print $1}' "$known")"
    local before
    before="$(host_keys "$NAS_KNOWN" "$name")"
    if [[ -n "$before" && "$before" != "$(host_keys "$known" "$name")" ]] \
        && [[ "$(jq -r '.accept_new_host_key // false' <<<"$request")" != true ]]; then
        FINGERPRINT_CHANGED=true
        fail "Le NAS $NAS_HOST ne présente plus le même code de sécurité. Si vous l'avez réinstallé ou remplacé, cochez « J'ai réinstallé ou remplacé ce NAS » et recommencez ; sinon, ne continuez pas et faites vérifier votre réseau."
    fi

    # The password reaches ssh through SSH_ASKPASS only.
    local askpass="$WORK/askpass"
    # shellcheck disable=SC2016  # expanded by the askpass script, not here
    printf '#!/bin/sh\nprintf "%%s\\n" "$TMS_NAS_PASSWORD"\n' >"$askpass"
    chmod 700 "$askpass"
    local -a common=(-o "UserKnownHostsFile=$known" -o StrictHostKeyChecking=yes)
    if ! TMS_NAS_PASSWORD="$password" SSH_ASKPASS="$askpass" SSH_ASKPASS_REQUIRE=force DISPLAY="${DISPLAY:-:0}" \
        nas_install_key "$NAS_HOST" "$NAS_PORT" "$NAS_USER" "$(cat "$NAS_KEY.pub")" "${common[@]}" </dev/null; then
        fail "Connexion au NAS impossible : vérifiez l'adresse, le mot de passe de $NAS_USER et que SFTP est activé sur le NAS."
    fi
    password=""

    local listing
    if ! listing="$(printf 'ls /%s\n' "$NAS_FOLDER" | sftp -b - -i "$NAS_KEY" -o IdentitiesOnly=yes -o BatchMode=yes \
        "${common[@]}" -P "$NAS_PORT" "$NAS_USER@$NAS_HOST" 2>&1)"; then
        if [[ "$listing" == *"not found"* || "$listing" == *"No such file"* ]]; then
            fail "Le dossier $NAS_FOLDER n'existe pas sur le NAS (ou $NAS_USER n'y a pas accès). Créez-le, donnez à $NAS_USER la lecture et l'écriture, puis recommencez."
        fi
        fail "Connexion au NAS impossible avec la clé : vérifiez que le service « Accueil de l'utilisateur » est activé sur le NAS et que le dossier personnel de $NAS_USER n'est modifiable que par lui."
    fi

    nas_save_known_hosts || fail "Le réglage n'a pas pu être enregistré sur le serveur."
    nas_save_settings || fail "Le réglage n'a pas pu être enregistré sur le serveur."
    status "done" "Le NAS est branché. La première copie démarre : elle peut durer longtemps la première fois."

    # The first copy is an ordinary backup (« Sauvegarder maintenant »), outside this lock.
    exec 9>&-
    # shellcheck disable=SC2016  # jq program reads $ENV
    S_REQUESTED_AT="$(now)" S_BY="$(jq -r '.requested_by_id // ""' <<<"$request")" \
        ops_status_write "$VOLUME" backup-request.json '{requested_at: $ENV.S_REQUESTED_AT, requested_by_id: (if $ENV.S_BY == "" then null else $ENV.S_BY end)}' \
        S_REQUESTED_AT S_BY || log_error "Demande de la première copie impossible : elle se fera avec la sauvegarde de la nuit."
}

disconnect() {
    if ! { cp -p "$TMS_ENV_FILE" "$TMS_ENV_FILE.bak-$(date '+%Y%m%d-%H%M%S')" && chmod 600 "$TMS_ENV_FILE".bak-* \
        && env_unset RESTIC_REMOTE_REPOSITORY && env_unset RESTIC_REMOTE_SSH_KEY && env_unset RESTIC_REMOTE_SSH_KNOWN_HOSTS; }; then
        fail "Le réglage n'a pas pu être modifié sur le serveur."
    fi
    status "done" "La copie sur le NAS est arrêtée. Les sauvegardes déjà copiées restent sur le NAS."
}

main() {
    require_root
    if [[ -z "${TMS_OPS_HOST_DIR:-}" ]]; then
        load_env
        VOLUME="$(storage_volume)" || die "Volume storage introuvable."
    fi
    local request
    request="$(ops_take_request "$VOLUME" nas-request.json)" || exit 0
    ACTION="$(jq -r '.action // "connect"' <<<"$request")"
    STARTED_AT="$(now)"
    exec 9>>"$TMS_LOCK_FILE" || fail "Une autre opération est en cours sur le serveur, réessayez dans quelques minutes."
    lock_fd9 || fail "Une autre opération est en cours sur le serveur, réessayez dans quelques minutes."
    export TMS_LOCK_HELD=1
    status running "Opération en cours…"
    case "$ACTION" in
        connect) connect "$request" ;;
        disconnect) disconnect ;;
        *) fail "Demande inconnue." ;;
    esac
}

main "$@"
