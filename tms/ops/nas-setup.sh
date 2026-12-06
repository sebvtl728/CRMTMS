#!/usr/bin/env bash
# Guided setup of the off-site copy of the backups to a NAS over SFTP.
#
#   sudo /opt/tms/ops/nas-setup.sh
#
# Asks the NAS address, port, user and folder, creates the dedicated SSH key (kept when it
# exists), records the NAS host key (first use; afterwards any other host is refused), installs
# the public key on the NAS over SFTP (the password is typed once, at the prompt of ssh itself:
# never read, stored nor logged by this script), checks the key alone, then writes
# RESTIC_REMOTE_REPOSITORY, RESTIC_REMOTE_SSH_KEY and RESTIC_REMOTE_SSH_KNOWN_HOSTS into .env
# (previous file kept as .env.bak-<timestamp>, mode 600). ops/backup.sh then copies every backup
# to the NAS (lib.sh restic_remote_copy). Running it again replaces the settings (another NAS).
#
# TMS_SSH_DIR (default /root/.ssh) holds tms_nas, tms_nas.pub and tms_nas_known_hosts.
set -euo pipefail

# shellcheck source=lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
# shellcheck source=nas-lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/nas-lib.sh"

main() {
    require_root
    load_env
    nas_require_tools

    say "Réglage de la copie des sauvegardes sur un NAS."
    say "Préparez l'adresse du NAS et le mot de passe de l'utilisateur créé pour les sauvegardes."
    say ""
    nas_ask_settings
    nas_connect
    nas_save_known_hosts
    nas_save_settings
    say ""
    say "✓ Réglage enregistré : chaque sauvegarde sera copiée sur le NAS $NAS_HOST (dossier $NAS_FOLDER)."
    say ""
    say "Premier essai de copie sur le NAS (quelques minutes)…"
    # The values loaded from the previous .env must not win over the new ones in backup.sh.
    if env -u RESTIC_REMOTE_REPOSITORY -u RESTIC_REMOTE_SSH_KEY -u RESTIC_REMOTE_SSH_KNOWN_HOSTS \
        "$TMS_OPS_DIR/backup.sh" --tag manuel; then
        say ""
        say "✓ Copie sur le NAS réussie. Elle se fera ensuite chaque nuit."
    else
        say ""
        say "✗ La sauvegarde ou la copie a échoué : lisez le message ci-dessus. Le réglage est gardé ;"
        say "  relancez « sudo $TMS_OPS_DIR/backup.sh --tag manuel » après correction."
        exit 1
    fi
}

if [[ -z "${NAS_SETUP_SOURCE_ONLY:-}" ]]; then
    main "$@"
fi
