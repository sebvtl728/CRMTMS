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

TMS_SSH_DIR="${TMS_SSH_DIR:-/root/.ssh}"
NAS_KEY="$TMS_SSH_DIR/tms_nas"
NAS_KNOWN="$TMS_SSH_DIR/tms_nas_known_hosts"

# say <text>: a line for the person running the command (stderr, no timestamp).
say() {
    printf '%s\n' "$*" >&2
}

# ask <question> <default>: one answer read on stdin, default when empty; fails at end of input.
ask() {
    local answer
    if [[ -n "$2" ]]; then printf '%s [%s] : ' "$1" "$2" >&2; else printf '%s : ' "$1" >&2; fi
    IFS= read -r answer || { printf '\n' >&2; return 1; }
    answer="$(printf '%s' "$answer" | tr -d '[:space:]')"
    printf '%s' "${answer:-$2}"
}

# nas_parse_host <input>: the host name or address, without spaces, sftp:// or ssh:// prefix nor
# trailing slash. Fails (1) when empty or when a user, port or path is left in it.
nas_parse_host() {
    local host
    host="$(printf '%s' "$1" | tr -d '[:space:]')"
    host="${host#sftp://}"
    host="${host#ssh://}"
    host="${host%/}"
    [[ -n "$host" && "$host" =~ ^[A-Za-z0-9._-]+$ ]] || return 1
    printf '%s' "$host"
}

# nas_repository <user> <host> <port> <folder>: restic address of the repository on the NAS.
nas_repository() {
    if [[ "$3" == 22 ]]; then
        printf 'sftp:%s@%s:/%s/tms' "$1" "$2" "$4"
    else
        printf 'sftp://%s@%s:%s//%s/tms' "$1" "$2" "$3" "$4"
    fi
}

# nas_merge_authorized_keys <existing file, may be absent> <public key line>: the file content
# with every existing line kept and the key added once.
nas_merge_authorized_keys() {
    if [[ -f "$1" ]]; then
        grep -v '^[[:space:]]*$' "$1" || true
        grep -qxF "$2" "$1" || printf '%s\n' "$2"
    else
        printf '%s\n' "$2"
    fi
}

main() {
    require_root
    load_env
    local tool
    for tool in ssh-keygen ssh-keyscan sftp ssh; do
        command -v "$tool" >/dev/null 2>&1 \
            || die "Outil manquant : $tool. Installez le paquet openssh-client (apt install openssh-client), puis relancez."
    done

    say "Réglage de la copie des sauvegardes sur un NAS."
    say "Préparez l'adresse du NAS et le mot de passe de l'utilisateur créé pour les sauvegardes."
    say ""
    local input host port user folder
    input="$(ask "Adresse du NAS (ex. 192.168.1.20)" "")" || die "Réglage abandonné."
    host="$(nas_parse_host "$input")" || die "Adresse du NAS invalide : « $input ». Indiquez seulement l'adresse IP ou le nom du NAS."
    port="$(ask "Port SFTP du NAS" 22)" || die "Réglage abandonné."
    if [[ ! "$port" =~ ^[0-9]{1,5}$ ]] || ((port < 1 || port > 65535)); then
        die "Port invalide : « $port » (nombre de 1 à 65535)."
    fi
    user="$(ask "Utilisateur du NAS" tms-backup)" || die "Réglage abandonné."
    [[ "$user" =~ ^[A-Za-z0-9._-]+$ ]] || die "Utilisateur invalide : « $user »."
    folder="$(ask "Dossier partagé du NAS" tms-backups)" || die "Réglage abandonné."
    [[ "$folder" =~ ^[A-Za-z0-9._-]+$ ]] || die "Dossier invalide : « $folder » (un nom de dossier partagé, sans /)."

    WORK="$(mktemp -d "${TMPDIR:-/tmp}/tms-nas.XXXXXX")"
    chmod 700 "$WORK"
    CONTROL="$WORK/cm"
    trap 'nas_cleanup' EXIT

    # Dedicated key, created once: a NAS already set up keeps working.
    (umask 077 && mkdir -p "$TMS_SSH_DIR")
    chmod 700 "$TMS_SSH_DIR"
    if [[ ! -f "$NAS_KEY" ]]; then
        ssh-keygen -q -t ed25519 -N '' -C tms-sauvegardes -f "$NAS_KEY" >/dev/null
    fi
    chmod 600 "$NAS_KEY"
    local pubkey
    pubkey="$(cat "$NAS_KEY.pub")"

    # Host key of the NAS, recorded on first use and shown.
    local known="$WORK/known_hosts"
    ssh-keyscan -t ed25519,ecdsa,rsa -p "$port" "$host" >"$known" 2>/dev/null || true
    [[ -s "$known" ]] || die "Le NAS $host ne répond pas sur le port $port : vérifiez l'adresse, le port et que SFTP est activé."
    say ""
    say "Code de sécurité du NAS : $(ssh-keygen -lf "$known" | awk '{print $2}')"
    say "Il sera retenu : ensuite, un autre appareil qui se ferait passer pour le NAS sera refusé."
    local ok
    ok="$(ask "Continuer ? (o/n)" "")" || die "Réglage abandonné."
    [[ "$ok" == [oOyY]* ]] || { say "Réglage abandonné : rien n'a été modifié."; exit 1; }

    local -a common=(-o "UserKnownHostsFile=$known" -o StrictHostKeyChecking=yes)
    say ""
    say "Le mot de passe de $user sur le NAS va être demandé (une seule fois)."
    if ! nas_install_key "$host" "$port" "$user" "$pubkey" "${common[@]}"; then
        log_error "Connexion au NAS impossible : vérifiez l'adresse, le mot de passe de $user et que SFTP est activé sur le NAS."
        nas_manual_hint "$user" "$pubkey"
        exit 1
    fi

    # The key alone must now be enough (what restic will use every night).
    local listing
    if ! listing="$(printf 'ls /%s\n' "$folder" | sftp -b - -i "$NAS_KEY" -o IdentitiesOnly=yes -o BatchMode=yes \
        "${common[@]}" -P "$port" "$user@$host" 2>&1)"; then
        if [[ "$listing" == *"not found"* || "$listing" == *"No such file"* ]]; then
            die "Le dossier $folder n'existe pas sur le NAS (ou $user n'y a pas accès). Créez-le, donnez à $user la lecture et l'écriture, puis relancez."
        fi
        log_error "Connexion au NAS impossible avec la clé : vérifiez que le service « Accueil de l'utilisateur » est activé sur le NAS et que le dossier personnel de $user n'est modifiable que par lui."
        nas_manual_hint "$user" "$pubkey"
        exit 1
    fi

    install -m 600 "$known" "$NAS_KNOWN"
    cp -p "$TMS_ENV_FILE" "$TMS_ENV_FILE.bak-$(date '+%Y%m%d-%H%M%S')"
    chmod 600 "$TMS_ENV_FILE".bak-*
    env_set RESTIC_REMOTE_REPOSITORY "$(nas_repository "$user" "$host" "$port" "$folder")"
    env_set RESTIC_REMOTE_SSH_KEY "$NAS_KEY"
    env_set RESTIC_REMOTE_SSH_KNOWN_HOSTS "$NAS_KNOWN"
    say ""
    say "✓ Réglage enregistré : chaque sauvegarde sera copiée sur le NAS $host (dossier $folder)."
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

# nas_install_key <host> <port> <user> <public key> <ssh options...>: adds the key to
# .ssh/authorized_keys of the user on the NAS, over one password-authenticated connection
# shared by the sftp sessions (ControlMaster). On a NAS that shows the shared folders at the
# root (Synology, QNAP: sftp starts in /), the home is the « home » folder.
nas_install_key() {
    local host="$1" port="$2" user="$3" pubkey="$4"
    shift 4
    local -a opts=("$@" -o "ControlPath=$CONTROL")
    ssh -fN -o ControlMaster=yes -o ControlPersist=120 "${opts[@]}" -p "$port" "$user@$host" || return 1
    MASTER="$user@$host:$port"
    local -a sftp_cmd=(sftp -b - "${opts[@]}" -o ControlMaster=no -P "$port" "$user@$host")
    local where dir=.ssh
    where="$(printf 'pwd\n' | "${sftp_cmd[@]}" 2>/dev/null)" || return 1
    [[ "$where" != *"directory: /"$'\n'* && "$where" != *"directory: /" ]] || dir=home/.ssh
    printf -- '-get %s/authorized_keys %s/authorized_keys\n' "$dir" "$WORK" | "${sftp_cmd[@]}" >/dev/null 2>&1 || return 1
    nas_merge_authorized_keys "$WORK/authorized_keys" "$pubkey" >"$WORK/authorized_keys.new"
    # chmod may be refused on ACL shares (DSM): never fatal. sshd (StrictModes) refuses a home
    # writable by others: in a chroot the home is « home », made 755.
    local home_chmod=""
    [[ "$dir" != home/.ssh ]] || home_chmod=$'-chmod 755 home\n'
    printf -- '-mkdir %s\nput %s/authorized_keys.new %s/authorized_keys\n%s-chmod 700 %s\n-chmod 600 %s/authorized_keys\n' \
        "$dir" "$WORK" "$dir" "$home_chmod" "$dir" "$dir" | "${sftp_cmd[@]}" >/dev/null 2>&1
}

# nas_manual_hint <user> <public key>: what to do by hand when the key could not be installed.
nas_manual_hint() {
    say ""
    say "Vous pouvez aussi déposer la clé à la main sur le NAS : dans le dossier personnel de $1"
    say "(homes/$1 sur un Synology, avec File Station), créez le dossier .ssh et un fichier"
    say ".ssh/authorized_keys contenant cette ligne, puis relancez cette commande :"
    say ""
    say "$2"
    say ""
    say "Rien n'a été modifié dans le réglage des sauvegardes."
}

nas_cleanup() {
    if [[ -n "${MASTER:-}" ]]; then
        ssh -o "ControlPath=$CONTROL" -O exit "${MASTER%:*}" >/dev/null 2>&1 || true
    fi
    [[ -z "${WORK:-}" ]] || rm -rf "$WORK"
}

WORK=""
CONTROL=""
MASTER=""
if [[ -z "${NAS_SETUP_SOURCE_ONLY:-}" ]]; then
    main "$@"
fi
