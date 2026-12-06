#!/usr/bin/env bash
# End of a restore from another server (ops/import.sh, ops/nas-restore.sh), run after a successful
# ops/restore.sh --with-app-key:
# ops/migrate.sh (the data may come from an older version; it also runs tms:permissions:sync),
# organisme by default of single mode taken from the restored data when the current one does not
# exist there, restart of the services, /health. Then prints the control summary on stdout, six
# lines (organismes, utilisateurs, entreprises, personnes, sessions, fichiers), counted as the
# PostgreSQL superuser (row level security does not apply). Logs on stderr.
#
#   ops/after-restore.sh [--keep-stopped "<services>"]
#
# --keep-stopped: services left stopped (drill of ops/nas-restore.sh: "worker scheduler").
# Takes the maintenance lock unless the caller holds it.
set -euo pipefail

# shellcheck source=lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

KEEP=""
if [[ "${1:-}" == "--keep-stopped" ]]; then
    [[ $# -eq 2 ]] || { echo "Usage : ops/after-restore.sh [--keep-stopped \"<services>\"]" >&2; exit 2; }
    KEEP="$2"
elif [[ $# -ne 0 ]]; then
    echo "Usage : ops/after-restore.sh [--keep-stopped \"<services>\"]" >&2
    exit 2
fi
[[ -f "$TMS_ENV_FILE" ]] || die "Fichier d'environnement introuvable : $TMS_ENV_FILE"

tms_lock 0

# restart_hint: the command that finishes the job by hand, without starting the services kept
# stopped (a drill machine must never send e-mails).
restart_hint() {
    if [[ -n "$KEEP" ]]; then
        printf '%s/after-restore.sh --keep-stopped "%s"' "ops" "$KEEP"
    else
        printf 'docker compose up -d'
    fi
}

log_info "Migrations de la base (sauvegarde d'une version antérieure) et droits par défaut."
"$TMS_OPS_DIR/migrate.sh" >&2 || die "Échec des migrations après la restauration."

# Single mode: the application shows the organisme TMS_DEFAULT_TENANT. When it is not among the
# restored ones, the only restored organisme becomes the default one.
if [[ "$(env_get TMS_MODE)" != "multi" ]]; then
    current="$(env_get TMS_DEFAULT_TENANT)"
    current="${current:-default}"
    slugs="$(psql_super "select slug from tenants order by slug")" || die "Lecture des organismes restaurés impossible."
    if ! grep -qxF -- "$current" <<<"$slugs"; then
        [[ "$(grep -c . <<<"$slugs")" -eq 1 ]] \
            || die "Organisme par défaut « ${current} » absent de la sauvegarde : renseignez TMS_DEFAULT_TENANT dans ${TMS_ENV_FILE} (parmi : $(printf '%s' "$slugs" | tr '\n' ' ')), puis relancez « $(restart_hint) »."
        log_info "Organisme par défaut : ${slugs} (TMS_DEFAULT_TENANT, valeur précédente : ${current} ; à remettre en cas de retour à l'état d'avant)."
        env_set TMS_DEFAULT_TENANT "$slugs" || die "Écriture de TMS_DEFAULT_TENANT dans ${TMS_ENV_FILE} impossible."
    fi
fi

compose_up_except "$KEEP" >&2 || die "Redémarrage des services impossible."
compose exec -T app php artisan cache:clear >/dev/null 2>&1 || log_info "Cache applicatif non vidé (non bloquant)."
wait_health 120 || die "L'application ne répond pas après la restauration."

counts="$(psql_super "select (select count(*) from tenants), (select count(*) from users), (select count(*) from organisations), (select count(*) from people), (select count(*) from training_sessions)")" \
    || die "Lecture du récapitulatif impossible."
files="$(compose exec -T app sh -c 'find storage/app -type f | wc -l' | tr -d '[:space:]')" || files="?"
IFS='|' read -r n_tenants n_users n_organisations n_people n_sessions <<<"$counts"
cat <<SUMMARY
  Organismes   : ${n_tenants}
  Utilisateurs : ${n_users}
  Entreprises  : ${n_organisations}
  Personnes    : ${n_people}
  Sessions     : ${n_sessions}
  Fichiers     : ${files}
SUMMARY
