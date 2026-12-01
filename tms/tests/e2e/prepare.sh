#!/usr/bin/env bash
# Resets the end-to-end database (CAP FORMATION reference lists loaded) and prints the administrator's activation URL
# on the last line of stdout. Run from tms/. Never touches the dev database.
# --demo: also fills it with the demo data set (tms:demo:seed), accounts <clé>@demo.test with the e2e test password
# and TOTP secret below (test values of the e2e database only, never used anywhere else).
set -euo pipefail

DEMO=0
for arg in "$@"; do
    case "$arg" in
        --demo) DEMO=1 ;;
        *) echo "Option inconnue : $arg (seule --demo est acceptée)" >&2; exit 2 ;;
    esac
done
E2E_DEMO_PASSWORD="demo-e2e-octopus-2026"
E2E_DEMO_TOTP_SECRET="JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP"

COMPOSE=(docker compose -f compose.yaml -f compose.e2e.yaml)
ADMIN_EMAIL="${E2E_ADMIN_EMAIL:-admin@e2e.test}"
# The demo data set is shown in the user-guide screenshots: its organisme gets a demo name.
TENANT_NAME="Organisme E2E"
[ "$DEMO" -eq 1 ] && TENANT_NAME="Organisme de démonstration"

"${COMPOSE[@]}" up -d --wait postgres redis app-e2e caddy-e2e >&2

# Fresh database owned by tms_owner, same grants as docker/postgres/init.sql.
"${COMPOSE[@]}" exec -T postgres psql -U postgres -v ON_ERROR_STOP=1 >&2 <<'SQL'
SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = 'tms_e2e';
DROP DATABASE IF EXISTS tms_e2e;
CREATE DATABASE tms_e2e OWNER tms_owner;
\c tms_e2e
REVOKE ALL ON DATABASE tms_e2e FROM PUBLIC;
GRANT CONNECT ON DATABASE tms_e2e TO tms_app;
GRANT USAGE ON SCHEMA public TO tms_app;
ALTER DEFAULT PRIVILEGES FOR ROLE tms_owner IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO tms_app;
ALTER DEFAULT PRIVILEGES FOR ROLE tms_owner IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO tms_app;
SQL

"${COMPOSE[@]}" exec -T app-e2e php artisan migrate --force --database=pgsql_owner >&2
ACTIVATION_URL="$("${COMPOSE[@]}" exec -T app-e2e php artisan tms:install \
    --tenant-name="$TENANT_NAME" --slug=e2e \
    --admin-name="Admin E2E" --admin-email="$ADMIN_EMAIL" --seed-cap | grep -Eo 'https?://[^ ]+/activation/[A-Za-z0-9]+' | tail -n 1)"

if [ "$DEMO" -eq 1 ]; then
    "${COMPOSE[@]}" exec -T -e TMS_DEMO_PASSWORD="$E2E_DEMO_PASSWORD" -e TMS_DEMO_TOTP_SECRET="$E2E_DEMO_TOTP_SECRET" \
        app-e2e php artisan tms:demo:seed --tenant=e2e >&2
fi

echo "$ACTIVATION_URL"
