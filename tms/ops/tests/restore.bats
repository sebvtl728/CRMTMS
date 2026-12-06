#!/usr/bin/env bats
# ops/restore.sh reading an sftp: repository (no Docker: docker is a stub logging its calls).

setup() {
    OPS="$BATS_TEST_TMPDIR/ops"
    mkdir -p "$OPS" "$BATS_TEST_TMPDIR/bin" "$BATS_TEST_TMPDIR/tmp"
    cp "$BATS_TEST_DIRNAME/../lib.sh" "$BATS_TEST_DIRNAME/../restore.sh" "$OPS/"
    export TMS_DIR="$BATS_TEST_TMPDIR" TMS_ENV_FILE="$BATS_TEST_TMPDIR/env" TMS_LOCK_FILE="$BATS_TEST_TMPDIR/ops.lock"
    export TMS_BACKUP_TMPDIR="$BATS_TEST_TMPDIR/tmp"
    printf 'RESTIC_PASSWORD=mot-de-passe-local-bats\nAPP_KEY=base64:bats\n' >"$TMS_ENV_FILE"
    chmod 600 "$TMS_ENV_FILE"
    cat >"$BATS_TEST_TMPDIR/bin/docker" <<SH
#!/usr/bin/env bash
printf '%s\n' "\$*" >>"$BATS_TEST_TMPDIR/docker.log"
SH
    chmod +x "$BATS_TEST_TMPDIR/bin/docker"
    export PATH="$BATS_TEST_TMPDIR/bin:$PATH"
    KEY="$BATS_TEST_TMPDIR/tms_nas" KNOWN="$BATS_TEST_TMPDIR/tms_nas_known_hosts"
    printf 'cle-privee-bats-ne-jamais-afficher\n' >"$KEY"
    chmod 600 "$KEY"
    echo "nas.lan ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIbats" >"$KNOWN"
    export TMS_RESTORE_REPOSITORY="sftp:tms-backup@nas.lan:/tms-backups/tms" TMS_RESTORE_PASSWORD="mot-de-passe-nas-bats"
}

SFTP_ARGS='sftp.args=-i /run/tms/ssh_key -o IdentitiesOnly=yes -o UserKnownHostsFile=/run/tms/known_hosts -o StrictHostKeyChecking=yes -o BatchMode=yes'

refute() {
    if "$@"; then return 1; fi
}

@test "sftp repository without key or known hosts: French message, nothing run" {
    run "$OPS/restore.sh" 0123abcd
    [ "$status" -ne 0 ]
    [[ "$output" == *"Dépôt SFTP : clé SSH (TMS_RESTORE_SSH_KEY) manquante ou illisible."* ]] || false

    TMS_RESTORE_SSH_KEY="$KEY" TMS_RESTORE_SSH_KNOWN_HOSTS="$BATS_TEST_TMPDIR/absent" run "$OPS/restore.sh" 0123abcd
    [ "$status" -ne 0 ]
    [[ "$output" == *"Dépôt SFTP : fichier d'empreintes (TMS_RESTORE_SSH_KNOWN_HOSTS) manquant ou illisible."* ]] || false
    [ ! -e "$BATS_TEST_TMPDIR/docker.log" ]
}

@test "sftp repository: restore reads the NAS with the strict sftp options and without lock" {
    TMS_RESTORE_SSH_KEY="$KEY" TMS_RESTORE_SSH_KNOWN_HOSTS="$KNOWN" run "$OPS/restore.sh" --with-app-key 0123abcd
    [ "$status" -ne 0 ]
    [[ "$output" == *"ne contient pas db.dump"* ]] || false
    local line
    line="$(grep ' restore 0123abcd' "$BATS_TEST_TMPDIR/docker.log")"
    [[ "$line" == *"-v $KEY:/run/tms/ssh_key:ro "* ]] || false
    [[ "$line" == *"-v $KNOWN:/run/tms/known_hosts:ro "* ]] || false
    [[ "$line" == *"--no-cache -o $SFTP_ARGS --no-lock restore 0123abcd --target /restore" ]] || false
    refute grep -qF "mot-de-passe" "$BATS_TEST_TMPDIR/docker.log"
    [[ "$output" != *"cle-privee-bats"* ]] || false
}

@test "after-restore --keep-stopped: an unknown default organisme never suggests starting every service" {
    cp "$BATS_TEST_DIRNAME/../after-restore.sh" "$OPS/"
    printf '#!/usr/bin/env bash\nexit 0\n' >"$OPS/migrate.sh"
    chmod +x "$OPS/migrate.sh"
    cat >"$BATS_TEST_TMPDIR/bin/docker" <<'SH'
#!/usr/bin/env bash
[[ "$*" != *"select slug from tenants"* ]] || printf 'organisme-a\norganisme-b\n'
SH
    run "$OPS/after-restore.sh" --keep-stopped "worker scheduler"
    [ "$status" -ne 0 ]
    [[ "$output" == *"Organisme par défaut"*'ops/after-restore.sh --keep-stopped "worker scheduler"'* ]] || false
    [[ "$output" != *"docker compose up -d"* ]] || false
}
