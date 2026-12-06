#!/usr/bin/env bash
# Guided rebuild of a lost server from the backups copied to a NAS (ops/nas-setup.sh).
#
#   sudo /opt/tms/ops/nas-restore.sh
#
# Asks the NAS address, port, user and folder, whether this server replaces the old one, connects
# to the NAS with the dedicated key of this server (installed with the NAS password, typed once at
# the prompt of ssh), asks the backup password of the old server (RESTIC_PASSWORD there), lists the
# backups of the NAS (newest first) and restores the chosen one:
# checks of its meta.env (APP_KEY, version, mode), safety backup of the current state (never copied
# to the NAS), ops/restore.sh --with-app-key on the NAS repository, ops/after-restore.sh.
#
# « Oui » (replaces the old server): the old backup password is added to the local repository and
# written into .env (the generated key removed after the safety backup), then the nightly copy to
# the same folder of the NAS is set (RESTIC_REMOTE_*).
# « Non » (drill on a test machine): the NAS is only read (without lock), worker and scheduler stay
# stopped and are never restarted by Docker; refused on a server that already copies to the NAS.
#
# Backup password: TMS_NAS_RESTIC_PASSWORD (environment, one try) or typed (three tries); it
# reaches restic by variable name only, or through a mode 600 file mounted read-only (key add).
# TMS_SSH_DIR (default /root/.ssh): see nas-lib.sh.
set -euo pipefail

# shellcheck source=lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
# shellcheck source=nas-lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/nas-lib.sh"

MAX_ROWS=20
REPLACE=""
REPO=""
PASS=""
SAFETY=""
PASS_CHANGED=0
PHASE="checking" # checking -> restoring -> done

# snapshot_rows <JSON of restic snapshots --json>: « id|time|version|label » per backup, newest
# first, at most MAX_ROWS. Version from the tag version:X (« inconnue » without), label: first tag
# other than tms and version:*. No jq on the server: one object per line, split on {"time":.
snapshot_rows() {
    local json="$1" line id time tags version label tag i n=0
    local -a rows=() parts=()
    local re_time='^\{"time":"([^"]+)"' re_id='[{,]"id":"([0-9a-f]+)"' re_tags='"tags":\[([^]]*)\]'
    json="${json//\{\"time\":/$'\n'{\"time\":}"
    while IFS= read -r line; do
        [[ "$line" =~ $re_time ]] || continue
        time="${BASH_REMATCH[1]}"
        [[ "$line" =~ $re_id ]] || continue
        id="${BASH_REMATCH[1]}"
        tags=""
        [[ ! "$line" =~ $re_tags ]] || tags="${BASH_REMATCH[1]//\"/}"
        version="inconnue"
        label=""
        IFS=, read -r -a parts <<<"$tags"
        for tag in ${parts[@]+"${parts[@]}"}; do
            case "$tag" in
                version:*) version="${tag#version:}" ;;
                tms | "") ;;
                *) [[ -n "$label" ]] || label="$tag" ;;
            esac
        done
        rows+=("$id|$time|$version|$label")
    done <<<"$json"
    for ((i = ${#rows[@]} - 1; i >= 0 && n < MAX_ROWS; i--, n++)); do
        printf '%s\n' "${rows[i]}"
    done
}

# paris_time <ISO time>: « 05/12/2026 à 02:30 » in Paris time; « 2026-12-05 01:30 » (as written)
# when date cannot read it.
paris_time() {
    local out
    if out="$(TZ=Europe/Paris date -d "$1" '+%d/%m/%Y à %H:%M' 2>/dev/null)"; then
        printf '%s' "$out"
    else
        printf '%s %s' "${1:0:10}" "${1:11:5}"
    fi
}

# nas <docker args...> -- <restic args...>: restic on the repository of the NAS (read only).
nas() {
    RESTIC_REPOSITORY="$REPO" RESTIC_PASSWORD="$PASS" RESTIC_FROM_REPOSITORY="" RESTIC_FROM_PASSWORD="" \
        restic_nas_run "$NAS_KEY" "$NAS_KNOWN" "$@"
}

# local_repo <password> <docker args...> -- <restic args...>: restic on the local repository.
local_repo() {
    local password="$1"
    shift
    RESTIC_REPOSITORY="$LOCAL_REPO" RESTIC_PASSWORD="$password" RESTIC_FROM_REPOSITORY="" RESTIC_FROM_PASSWORD="" \
        restic_run "$@"
}

on_exit() {
    local status=$?
    nas_cleanup
    ((status != 0)) || return 0
    if [[ "$PHASE" == "restoring" && "$REPLACE" == 0 ]]; then
        # Drill machine: a plain restore.sh would start worker and scheduler on the real data.
        log_error "Reconstruction interrompue (exercice). Effacez cette machine de test, ou relancez sudo $TMS_OPS_DIR/nas-restore.sh. Pour revenir à l'état d'avant sans relancer les envois : TMS_RESTORE_KEEP_STOPPED=\"worker scheduler\" ops/restore.sh --with-app-key ${SAFETY}"
    elif [[ "$PHASE" == "restoring" ]]; then
        log_error "Reconstruction interrompue. Pour revenir à l'état d'avant : ops/restore.sh --with-app-key ${SAFETY}"
    elif [[ "$PHASE" == "checking" && "$PASS_CHANGED" -eq 1 ]]; then
        log_error "Reconstruction abandonnée : les données n'ont pas été modifiées ; seul le mot de passe des sauvegardes de ce serveur est désormais celui de l'ancien serveur (${TMS_ENV_FILE})."
    elif [[ "$PHASE" == "checking" ]]; then
        log_error "Reconstruction abandonnée : rien n'a été modifié."
    fi
}

# ask_replace: « Ce serveur remplace-t-il l'ancien ? » asked at most twice; sets REPLACE (1 or 0).
ask_replace() {
    local answer try
    for try in 1 2; do
        answer="$(ask "Ce serveur remplace-t-il l'ancien ? (o/n)" "")" || die "Reconstruction abandonnée."
        case "$answer" in
            [oOyY]*) REPLACE=1; return 0 ;;
            [nN]*) REPLACE=0; return 0 ;;
        esac
        say "Répondez o (oui : il remplace l'ancien serveur) ou n (non : exercice sur une machine de test)."
    done
    die "Réponse non comprise."
}

# ask_backup_password: PASS, checked on the NAS repository (one try with TMS_NAS_RESTIC_PASSWORD,
# three when typed).
ask_backup_password() {
    local tries=3 try rc
    [[ -z "${TMS_NAS_RESTIC_PASSWORD:-}" ]] || tries=1
    for ((try = 1; try <= tries; try++)); do
        if [[ -n "${TMS_NAS_RESTIC_PASSWORD:-}" ]]; then
            PASS="$TMS_NAS_RESTIC_PASSWORD"
        else
            PASS="$(read_password "Mot de passe des sauvegardes de l'ancien serveur : ")" || die "Mot de passe des sauvegardes non saisi."
        fi
        rc=0
        if [[ -z "$PASS" ]]; then
            rc=12
        else
            nas -- cat config >/dev/null 2>&1 || rc=$?
        fi
        case "$rc" in
            0) unset TMS_NAS_RESTIC_PASSWORD; return 0 ;;
            12) log_error "Mot de passe des sauvegardes incorrect." ;;
            10) die "Aucune sauvegarde Octopus-ERP dans le dossier ${NAS_FOLDER} du NAS." ;;
            *) die "Sauvegardes du NAS illisibles (dossier ${NAS_FOLDER}) : vérifiez le NAS et relancez." ;;
        esac
    done
    die "Sans le mot de passe des sauvegardes de l'ancien serveur, elles ne peuvent pas être lues."
}

# choose_backup: lists the backups of the NAS and sets CHOSEN_ID, CHOSEN_DATE.
choose_backup() {
    local json rows n=0 row id time version label answer try
    json="$(nas -- snapshots --json --host tms 2>/dev/null)" \
        || die "Sauvegardes du NAS illisibles (dossier ${NAS_FOLDER}) : vérifiez le NAS et relancez."
    rows="$(snapshot_rows "$json")"
    [[ -n "$rows" ]] || die "Aucune sauvegarde Octopus-ERP dans le dossier ${NAS_FOLDER} du NAS."
    say ""
    say "Sauvegardes trouvées sur le NAS (la plus récente en premier) :"
    while IFS='|' read -r id time version label; do
        n=$((n + 1))
        say "  ${n}. $(paris_time "$time")  version ${version}${label:+  ${label}}"
    done <<<"$rows"
    for try in 1 2; do
        answer="$(ask "Laquelle remettre ?" 1)" || die "Reconstruction abandonnée."
        if [[ "$answer" =~ ^[0-9]+$ ]] && ((answer >= 1 && answer <= n)); then
            row="$(sed -n "${answer}p" <<<"$rows")"
            IFS='|' read -r CHOSEN_ID time version label <<<"$row"
            CHOSEN_DATE="$(paris_time "$time")"
            return 0
        fi
        say "Indiquez un numéro de 1 à ${n}."
    done
    die "Choix non compris."
}

# check_backup: meta.env of the chosen backup (read into memory only): APP_KEY, version not newer
# than the installed one, mode. Sets BACKUP_VERSION.
check_backup() {
    local meta installed mode tenants installed_mode
    meta="$(nas -- dump "$CHOSEN_ID" /backup-data/meta.env 2>/dev/null)" \
        || die "La sauvegarde choisie ne contient pas la version ni la clé APP_KEY (meta.env absent)."
    grep -Eq '^APP_KEY=.+' <<<"$meta" \
        || die "La sauvegarde choisie ne contient pas la clé APP_KEY : les secrets des connecteurs et les doubles authentifications seraient perdus."
    BACKUP_VERSION="$(sed -n 's/^TMS_VERSION=//p' <<<"$meta" | head -n 1)"
    mode="$(sed -n 's/^TMS_MODE=//p' <<<"$meta" | head -n 1)"
    tenants="$(sed -n 's/^TMS_TENANTS=//p' <<<"$meta" | head -n 1)"
    unset meta
    installed="$(env_get TMS_VERSION)"
    [[ -n "$BACKUP_VERSION" ]] || die "Version de la sauvegarde inconnue (TMS_VERSION absent de la sauvegarde)."
    [[ -n "$installed" ]] || die "Version installée inconnue (TMS_VERSION absent de ${TMS_ENV_FILE})."
    if version_lt "$installed" "$BACKUP_VERSION"; then
        die "Cette sauvegarde vient de la version ${BACKUP_VERSION}, plus récente que la version installée (${installed}) : mettez d'abord à jour en ${BACKUP_VERSION} (ops/update.sh --version ${BACKUP_VERSION}), puis relancez."
    fi
    installed_mode="$(env_get TMS_MODE)"
    import_mode_check "${mode:-single}" "$tenants" "${installed_mode:-single}" || exit 1
}

# take_over_password: the local repository opens with the old backup password from now on (same
# password noted by the administrator). Sets GENERATED_KEY when the key of the generated password
# is to be removed once the safety backup is done.
take_over_password() {
    local generated rc keys
    generated="$(env_get RESTIC_PASSWORD)"
    rc=0
    local_repo "$PASS" -- cat config >/dev/null 2>&1 || rc=$?
    case "$rc" in
        0)
            log_info "Le dépôt local s'ouvre déjà avec le mot de passe de l'ancien serveur."
            # A run stopped between « key add » and .env: .env takes it now.
            if [[ "$generated" != "$PASS" ]]; then
                env_set RESTIC_PASSWORD "$PASS" || die "Écriture de RESTIC_PASSWORD dans ${TMS_ENV_FILE} impossible."
                PASS_CHANGED=1
            fi
            ;;
        10)
            env_set RESTIC_PASSWORD "$PASS" || die "Écriture de RESTIC_PASSWORD dans ${TMS_ENV_FILE} impossible."
            PASS_CHANGED=1
            ;;
        *)
            keys="$(local_repo "$generated" -- key list --json 2>/dev/null)" \
                || die "Dépôt local des sauvegardes illisible avec le mot de passe de ${TMS_ENV_FILE}."
            GENERATED_KEY="$(grep -oE '"current":true,"id":"[0-9a-f]+"' <<<"$keys" | sed 's/.*"id":"//; s/"$//' | head -n 1)"
            (umask 077 && printf '%s' "$PASS" >"$WORK/newpass")
            local_repo "$generated" -v "$WORK/newpass:/run/tms/newpass:ro" -- key add --new-password-file /run/tms/newpass >/dev/null 2>&1 \
                || { rm -f "$WORK/newpass"; die "Ajout du mot de passe de l'ancien serveur au dépôt local impossible."; }
            rm -f "$WORK/newpass"
            env_set RESTIC_PASSWORD "$PASS" || die "Écriture de RESTIC_PASSWORD dans ${TMS_ENV_FILE} impossible."
            PASS_CHANGED=1
            ;;
    esac
}

main() {
    require_root
    nas_require_tools
    [[ -f "$TMS_ENV_FILE" ]] || die "Fichier d'environnement introuvable : $TMS_ENV_FILE"
    trap on_exit EXIT

    say "Reconstruction d'Octopus-ERP à partir des sauvegardes du NAS."
    say "Préparez l'adresse du NAS, le mot de passe de son utilisateur et le mot de passe des sauvegardes de l'ancien serveur."
    say ""
    nas_ask_settings
    ask_replace
    if [[ "$REPLACE" -eq 0 && -n "$(env_get RESTIC_REMOTE_REPOSITORY)" ]]; then
        die "Ce serveur copie déjà ses sauvegardes sur le NAS : c'est sans doute le serveur en service. Faites l'exercice sur une autre machine."
    fi

    nas_connect
    trap on_exit EXIT
    nas_save_known_hosts
    REPO="$(nas_repository "$NAS_USER" "$NAS_HOST" "$NAS_PORT" "$NAS_FOLDER")"
    say ""
    ask_backup_password
    # Typing done (but the choice): the lock is held from here.
    tms_lock 0

    choose_backup
    check_backup
    LOCAL_REPO="$(env_get RESTIC_REPOSITORY)"
    LOCAL_REPO="${LOCAL_REPO:-/var/backups/tms}"
    GENERATED_KEY=""
    [[ "$REPLACE" -ne 1 ]] || take_over_password

    log_info "Sauvegarde de sécurité de l'état actuel (étiquette pre-import, jamais copiée sur le NAS)."
    SAFETY="$(TMS_BACKUP_NO_REMOTE=1 "$TMS_OPS_DIR/backup.sh" --tag pre-import | tail -n 1)" \
        || die "Sauvegarde de sécurité impossible : reconstruction annulée."
    [[ "$SAFETY" =~ ^[0-9a-f]{8,64}$ ]] || die "Identifiant de la sauvegarde de sécurité introuvable : reconstruction annulée."
    log_info "Sauvegarde de sécurité : ${SAFETY}."
    PHASE="restoring"
    if [[ -n "$GENERATED_KEY" ]]; then
        local_repo "$PASS" -- key remove "$GENERATED_KEY" >/dev/null 2>&1 \
            || log_error "Ancien mot de passe du dépôt local non retiré (sans conséquence : celui de .env reste valable)."
    fi

    local stopped=""
    [[ "$REPLACE" -eq 1 ]] || stopped="worker scheduler"
    log_info "Restauration de la sauvegarde du ${CHOSEN_DATE} depuis le NAS."
    TMS_RESTORE_REPOSITORY="$REPO" TMS_RESTORE_PASSWORD="$PASS" TMS_RESTORE_SSH_KEY="$NAS_KEY" \
        TMS_RESTORE_SSH_KNOWN_HOSTS="$NAS_KNOWN" TMS_RESTORE_KEEP_STOPPED="$stopped" \
        "$TMS_OPS_DIR/restore.sh" --with-app-key "$CHOSEN_ID" >&2 || die "Échec de la restauration de la sauvegarde."
    local summary
    summary="$("$TMS_OPS_DIR/after-restore.sh" --keep-stopped "$stopped")" \
        || die "Échec de la fin de la reconstruction (migrations, redémarrage ou contrôle)."

    PHASE="saving" # the restore is good: never suggest rolling it back from here
    local key_line
    key_line="$(cat "$NAS_KEY.pub" 2>/dev/null || true)"
    if [[ "$REPLACE" -eq 1 ]]; then
        nas_save_settings || die "Réglage de la copie sur le NAS non enregistré : relancez sudo $TMS_OPS_DIR/nas-setup.sh."
        PHASE="done"
        log_info "Reconstruction terminée."
        cat <<EOF
Reconstruction terminée (sauvegarde du ${CHOSEN_DATE}, version ${BACKUP_VERSION}). Récapitulatif de contrôle :
${summary}
Comptes : ceux de l'ancien serveur (mêmes identifiants, même double authentification).
La copie de chaque nuit reprend sur le NAS ${NAS_HOST} (dossier ${NAS_FOLDER}).
Mot de passe des sauvegardes : celui de l'ancien serveur (inchangé).
État d'avant : sauvegarde ${SAFETY} (ops/restore.sh --with-app-key ${SAFETY}).
Clé de connexion de ce serveur sur le NAS (une fois la reconstruction confirmée, gardez-la et supprimez
celle de l'ancien serveur dans homes/${NAS_USER}/.ssh/authorized_keys) :
${key_line}
EOF
    else
        local -a ids=()
        local container
        while IFS= read -r container; do
            [[ -z "$container" ]] || ids+=("$container")
        done < <(compose ps -a -q worker scheduler 2>/dev/null || true)
        if ((${#ids[@]} > 0)); then
            docker update --restart=no "${ids[@]}" >/dev/null \
                || log_error "worker et scheduler pourraient redémarrer avec la machine : ne la redémarrez pas."
        fi
        PHASE="done"
        log_info "Exercice terminé."
        cat <<EOF
Exercice réussi : la sauvegarde du ${CHOSEN_DATE} se remet en place.
${summary}
Les envois automatiques (e-mails, Outlook) restent arrêtés sur cette machine. Ne la mettez pas à jour et effacez-la après l'exercice.
Ensuite, supprimez du NAS la ligne de cette machine (homes/${NAS_USER}/.ssh/authorized_keys) :
${key_line}
EOF
    fi
}

if [[ -z "${NAS_RESTORE_SOURCE_ONLY:-}" ]]; then
    main "$@"
fi
