#!/usr/bin/env bash
# NAS helpers shared by ops/nas-setup.sh and ops/nas-restore.sh: questions, dedicated SSH key,
# host key of the NAS, key installed on the NAS over SFTP (the password is typed at the prompt of
# ssh itself: never read, stored nor logged here), settings of the copy in .env.
# Meant to be sourced after lib.sh.
#
# TMS_SSH_DIR (default /root/.ssh) holds tms_nas, tms_nas.pub and tms_nas_known_hosts.

TMS_SSH_DIR="${TMS_SSH_DIR:-/root/.ssh}"
NAS_KEY="$TMS_SSH_DIR/tms_nas"
NAS_KNOWN="$TMS_SSH_DIR/tms_nas_known_hosts"
WORK=""
CONTROL=""
MASTER=""
NAS_HOST=""
NAS_PORT=""
NAS_USER=""
NAS_FOLDER=""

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

# nas_require_tools: the ssh tools are installed.
nas_require_tools() {
    local tool
    for tool in ssh-keygen ssh-keyscan sftp ssh; do
        command -v "$tool" >/dev/null 2>&1 \
            || die "Outil manquant : $tool. Installez le paquet openssh-client (apt install openssh-client), puis relancez."
    done
}

# nas_ask_settings: address, port, user and shared folder of the NAS, checked, into NAS_HOST,
# NAS_PORT, NAS_USER and NAS_FOLDER.
nas_ask_settings() {
    local input
    input="$(ask "Adresse du NAS (ex. 192.168.1.20)" "")" || die "Réglage abandonné."
    NAS_HOST="$(nas_parse_host "$input")" || die "Adresse du NAS invalide : « $input ». Indiquez seulement l'adresse IP ou le nom du NAS."
    NAS_PORT="$(ask "Port SFTP du NAS" 22)" || die "Réglage abandonné."
    if [[ ! "$NAS_PORT" =~ ^[0-9]{1,5}$ ]] || ((NAS_PORT < 1 || NAS_PORT > 65535)); then
        die "Port invalide : « $NAS_PORT » (nombre de 1 à 65535)."
    fi
    NAS_USER="$(ask "Utilisateur du NAS" tms-backup)" || die "Réglage abandonné."
    [[ "$NAS_USER" =~ ^[A-Za-z0-9._-]+$ ]] || die "Utilisateur invalide : « $NAS_USER »."
    NAS_FOLDER="$(ask "Dossier partagé du NAS" tms-backups)" || die "Réglage abandonné."
    [[ "$NAS_FOLDER" =~ ^[A-Za-z0-9._-]+$ ]] || die "Dossier invalide : « $NAS_FOLDER » (un nom de dossier partagé, sans /)."
}

# nas_connect: dedicated key (created once), host key of the NAS recorded and confirmed, key
# installed on the NAS (password asked once by ssh), then the key alone checked on the folder.
# Exits 1 when refused or impossible. Leaves the host keys in $WORK/known_hosts.
nas_connect() {
    local host="$NAS_HOST" port="$NAS_PORT" user="$NAS_USER" folder="$NAS_FOLDER"
    WORK="$(mktemp -d "${TMPDIR:-/tmp}/tms-nas.XXXXXX")"
    chmod 700 "$WORK"
    CONTROL="$WORK/cm"
    trap 'nas_cleanup' EXIT

    # Dedicated key, created once: a NAS already set up keeps working.
    (umask 077 && mkdir -p "$TMS_SSH_DIR")
    chmod 700 "$TMS_SSH_DIR"
    if [[ ! -f "$NAS_KEY" ]]; then
        # Machine and date in the comment: the lines of authorized_keys on the NAS stay distinguishable.
        ssh-keygen -q -t ed25519 -N '' -C "tms-sauvegardes $(hostname) $(date '+%Y-%m-%d')" -f "$NAS_KEY" >/dev/null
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
}

# nas_save_known_hosts: the host keys of the NAS kept for restic (mode 600).
nas_save_known_hosts() {
    install -m 600 "$WORK/known_hosts" "$NAS_KNOWN"
}

# nas_save_settings: .env saved as .env.bak-<timestamp> (600), then the copy to the NAS set.
# Every step checked: callers may run it in an « || » list (errexit off).
nas_save_settings() {
    cp -p "$TMS_ENV_FILE" "$TMS_ENV_FILE.bak-$(date '+%Y%m%d-%H%M%S')" || return 1
    chmod 600 "$TMS_ENV_FILE".bak-* || return 1
    env_set RESTIC_REMOTE_REPOSITORY "$(nas_repository "$NAS_USER" "$NAS_HOST" "$NAS_PORT" "$NAS_FOLDER")" || return 1
    env_set RESTIC_REMOTE_SSH_KEY "$NAS_KEY" || return 1
    env_set RESTIC_REMOTE_SSH_KNOWN_HOSTS "$NAS_KNOWN"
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
