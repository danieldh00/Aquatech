#!/usr/bin/env bash
# Server task 0011 - read access to the private repository and the private images (ADR 0159).
# Doel:       once the GitHub repository is private, three things on a server stop working without a credential:
#            `git clone/fetch` over https (server tasks 0001), `curl` of raw files and the API (the fixed starter, the old
#            host tasks, db-local.sh, setup-app-update.sh) and `docker pull ghcr.io/...` (0002, update.sh). This task
#            installs two READ-ONLY tokens, once per machine, and wires them in so no existing script has to change:
#              1. github-token  fine-grained token, only this repository, only "Contents: Read-only"
#                               -> curl (via a netrc file that only matches GitHub hosts) and git (credential helper)
#              2. ghcr-token    classic token with only the scope read:packages -> `docker login ghcr.io`
#            Neither token can write anything. Never paste a token in chat or in a ticket.
# Gebruik:    sudo bash 0011-github-toegang.sh [--wizard|--installeren|--vervangen|--status]
#              --wizard       everything in one go from the Proxmox host: shows where to create the two tokens, asks for them
#                             ONCE (hidden), installs them here, then on apps01 over ssh (APPS01_SSH, default daniel@apps01,
#                             needs key login and passwordless sudo there; tokens travel over the ssh stdin, never as an
#                             argument), and prints --status for both machines. Does nothing on apps01 after a "n".
#              --installeren  (default) asks for a token that is not installed yet, then verifies everything
#              --vervangen    asks for both tokens again (token expired or rotated)
#              --status       read-only: shows what is installed and whether GitHub accepts it
#            Tokens come from the files named by GITHUB_TOKEN_FILE / GHCR_TOKEN_FILE, or are typed (hidden) at the prompt.
#            Run it on EVERY machine that talks to GitHub: the Proxmox host (the fixed starter fetches raw files there)
#            and apps01. It needs no stack and no repository checkout: copy this one file from your own checkout.
# Vereist:  root, curl; git and docker only when present (each part is skipped when its tool is missing).
# Duur:     seconds. Idempotent: yes (managed blocks are replaced, never duplicated).
# Terugdraaien: `rm -rf /etc/aquatech/github-token /etc/aquatech/ghcr-token /etc/aquatech/github.netrc`, remove the block
#            between the "aquatech github" markers from /root/.curlrc, `git config --system --remove-section
#            credential.https://github.com`, `docker logout ghcr.io`.
# Environment (all optional): AQ_ETC (default /etc/aquatech), CURLRC (default /root/.curlrc), GHCR_USER (default
#            token; set it to your GitHub login when ghcr.io refuses the login), REPO (default danieldh00/Aquatech),
#            API_BASE (default https://api.github.com).
set -euo pipefail

AQ_ETC="${AQ_ETC:-/etc/aquatech}"
CURLRC="${CURLRC:-/root/.curlrc}"
GHCR_USER="${GHCR_USER:-token}"
REPO="${REPO:-danieldh00/Aquatech}"
API_BASE="${API_BASE:-https://api.github.com}"
TOKEN_FILE="$AQ_ETC/github-token"
GHCR_FILE="$AQ_ETC/ghcr-token"
NETRC_FILE="$AQ_ETC/github.netrc"
BEGIN_MARK="# BEGIN aquatech github (managed by server task 0011)"
END_MARK="# END aquatech github"

log() { printf '[%s] %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }

MODE="${1:---installeren}"
[[ "$MODE" =~ ^(--wizard|--installeren|--vervangen|--status)$ ]] || die "gebruik --wizard, --installeren, --vervangen of --status"
[ "$(id -u)" = 0 ] || die "draai als root"
command -v curl >/dev/null 2>&1 || die "'curl' ontbreekt"

# Reads one token into $REPLY_TOKEN: from the file named by <env var>, otherwise typed (hidden) at the terminal.
read_token() { # <prompt> <env var holding a file name>
  local file="${!2:-}"
  REPLY_TOKEN=""
  if [ -n "$file" ]; then
    [ -f "$file" ] && [ ! -L "$file" ] || die "$2=$file is geen gewoon bestand"
    REPLY_TOKEN="$(tr -d '[:space:]' <"$file")"
  else
    printf '%s: ' "$1" >&2
    { read -rs REPLY_TOKEN </dev/tty; } 2>/dev/null || die "geen terminal om het token te typen; zet $2=<bestand>"
    printf '\n' >&2
    REPLY_TOKEN="$(printf '%s' "$REPLY_TOKEN" | tr -d '[:space:]')"
  fi
  [[ "$REPLY_TOKEN" =~ ^[A-Za-z0-9_]{20,255}$ ]] || die "dit lijkt geen GitHub-token (alleen letters, cijfers en _; 20-255 tekens)"
}

# Writes a secret file (0600, root) in one go, never through an existing symlink.
write_secret() { # <path> <value>
  local tmp
  install -d -m 0755 "$AQ_ETC"
  tmp="$(mktemp "$AQ_ETC/.token.XXXXXX")"
  chmod 0600 "$tmp"
  printf '%s\n' "$2" >"$tmp"
  mv -f "$tmp" "$1"
}

# netrc that matches only the GitHub hosts: curl then never sends the token anywhere else.
write_netrc() {
  local token tmp host
  token="$(tr -d '[:space:]' <"$TOKEN_FILE")"
  tmp="$(mktemp "$AQ_ETC/.netrc.XXXXXX")"
  chmod 0600 "$tmp"
  for host in raw.githubusercontent.com api.github.com github.com; do
    printf 'machine %s login x-access-token password %s\n' "$host" "$token" >>"$tmp"
  done
  mv -f "$tmp" "$NETRC_FILE"
}

# Replaces the managed block in root's curlrc; the rest of the file stays as it is.
write_curlrc() {
  local tmp
  tmp="$(mktemp)"
  if [ -f "$CURLRC" ]; then
    awk -v b="$BEGIN_MARK" -v e="$END_MARK" '$0 == b { skip = 1; next } $0 == e { skip = 0; next } !skip' "$CURLRC" >"$tmp"
  fi
  { printf '%s\n' "$BEGIN_MARK"; printf 'netrc-file = "%s"\n' "$NETRC_FILE"; printf '%s\n' "$END_MARK"; } >>"$tmp"
  install -m 0600 "$tmp" "$CURLRC"
  rm -f "$tmp"
}

# git: a credential helper that reads the token file (only root can), so the token is never in a world-readable config.
write_git_helper() {
  command -v git >/dev/null 2>&1 || { log "git ontbreekt; overgeslagen"; return 0; }
  git config --system credential.https://github.com.helper \
    "!f() { [ \"\$1\" = get ] && [ -r $TOKEN_FILE ] && { echo username=x-access-token; echo \"password=\$(cat $TOKEN_FILE)\"; }; true; }; f"
  log "git: credential helper voor github.com gezet"
}

# docker login for ghcr.io with the read:packages token (stored in root's docker config).
docker_login() {
  command -v docker >/dev/null 2>&1 || { log "docker ontbreekt; overgeslagen"; return 0; }
  if tr -d '[:space:]' <"$GHCR_FILE" | docker login ghcr.io -u "$GHCR_USER" --password-stdin >/dev/null 2>&1; then
    log "docker: ingelogd bij ghcr.io"
  else
    die "docker login bij ghcr.io mislukt; probeer GHCR_USER=<je GitHub-gebruikersnaam> en controleer of het token read:packages heeft"
  fi
}

# Asks GitHub with the installed credential; prints the result and fails when the repository cannot be read.
verify() {
  local code visibility body
  body="$(mktemp)"
  [ -f "$NETRC_FILE" ] || die "geen token geïnstalleerd; draai --installeren"
  code="$(curl -sS -m 30 -o "$body" -w '%{http_code}' --netrc-file "$NETRC_FILE" "$API_BASE/repos/$REPO" 2>/dev/null || echo 000)"
  if [ "$code" = 200 ]; then
    visibility="$(grep -o '"private": *\(true\|false\)' "$body" | head -n1 | tr -d ' ' || true)"
    log "GitHub accepteert het token voor $REPO ($visibility)"
  fi
  rm -f "$body"
  [ "$code" = 200 ] || die "GitHub antwoordt $code voor $REPO: token verlopen, verkeerde repository of geen leesrecht op Contents"
}


# Shows what is installed and whether GitHub accepts it (read-only).
run_status() {
  local file
  for file in "$TOKEN_FILE" "$GHCR_FILE" "$NETRC_FILE"; do
    if [ -f "$file" ]; then log "aanwezig: $file ($(stat -c '%a %U' "$file"))"; else log "ontbreekt: $file"; fi
  done
  if grep -qF "$BEGIN_MARK" "$CURLRC" 2>/dev/null; then log "curl: blok aanwezig in $CURLRC"; else log "curl: blok ontbreekt in $CURLRC"; fi
  verify
}

# Installs the tokens (asks for the ones that are missing, or both when MODE is --vervangen) and verifies.
# A function, not top-level code: the wizard runs it in-process and sends its source to apps01 (declare -f), because
# the script itself cannot be re-read when it was started as `bash <(curl ...)`.
run_install() {

  if [ "$MODE" = "--vervangen" ] || [ ! -f "$TOKEN_FILE" ]; then
    read_token "Fine-grained GitHub-token (alleen deze repository, Contents: Read-only)" GITHUB_TOKEN_FILE
    write_secret "$TOKEN_FILE" "$REPLY_TOKEN"
    log "github-token opgeslagen (0600)"
  fi
  if [ "$MODE" = "--vervangen" ] || [ ! -f "$GHCR_FILE" ]; then
    read_token "Classic GitHub-token met alleen de scope read:packages" GHCR_TOKEN_FILE
    write_secret "$GHCR_FILE" "$REPLY_TOKEN"
    log "ghcr-token opgeslagen (0600)"
  fi

  write_netrc
  write_curlrc
  log "curl: alleen GitHub-hosts krijgen het token (netrc in $NETRC_FILE)"
  write_git_helper
  docker_login
  verify
  log "klaar. Controle: sudo bash 0011-github-toegang.sh --status"
}

# The installer as a standalone script text (functions + settings from this run), for apps01.
remote_task() {
  printf '%s\n' 'set -euo pipefail'
  declare -f log die read_token write_secret write_netrc write_curlrc write_git_helper docker_login verify run_install run_status
  declare -p AQ_ETC CURLRC GHCR_USER REPO API_BASE TOKEN_FILE GHCR_FILE NETRC_FILE BEGIN_MARK END_MARK
  printf '%s\n' 'MODE=--vervangen; run_install; run_status'
}

# --wizard: both tokens once, installed here and (after a yes) on apps01 through ssh.
if [ "$MODE" = "--wizard" ]; then
  command -v ssh >/dev/null 2>&1 || die "'ssh' ontbreekt: installeer het met apt-get install -y openssh-client"
  cat >&2 <<'TXT'
Maak eerst twee tokens aan in GitHub (alleen lezen), en houd ze bij de hand:
  1. Fine-grained token:  https://github.com/settings/personal-access-tokens/new
     Repository access: Only select repositories > danieldh00/Aquatech; Permissions: Contents = Read-only. Geen andere rechten.
  2. Classic token:       https://github.com/settings/tokens/new?scopes=read:packages
     Alleen de scope read:packages.
TXT
  read_token "Fine-grained GitHub-token (Contents: Read-only)" GITHUB_TOKEN_FILE; GH_VALUE="$REPLY_TOKEN"
  read_token "Classic GitHub-token met alleen read:packages" GHCR_TOKEN_FILE; GHCR_VALUE="$REPLY_TOKEN"
  scratch="$(mktemp -d)"; trap 'rm -rf "$scratch"' EXIT
  chmod 0700 "$scratch"
  printf '%s\n' "$GH_VALUE" >"$scratch/gh"; printf '%s\n' "$GHCR_VALUE" >"$scratch/ghcr"
  log "installeren op deze machine"
  ( GITHUB_TOKEN_FILE="$scratch/gh" GHCR_TOKEN_FILE="$scratch/ghcr" MODE=--vervangen; run_install; run_status )
  APPS01="${APPS01_SSH:-daniel@apps01}"
  [[ "$APPS01" =~ ^[A-Za-z0-9._-]+@[A-Za-z0-9._-]+$ ]] || die "APPS01_SSH ongeldig"
  answer="j"
  if [ -z "${AQ_ASSUME_YES:-}" ] && { exec 3</dev/tty; } 2>/dev/null; then read -r -p "Nu ook op $APPS01 installeren? [J/n]: " answer <&3 || answer=j; fi
  if [ "${answer:-j}" = n ] || [ "${answer:-j}" = N ]; then log "apps01 overgeslagen: draai deze wizard daar later zelf"; exit 0; fi
  # Runs as root on apps01: reads the two tokens from the first two stdin lines and the task from the rest, installs, shows status.
  remote_program='umask 077; d="$(mktemp -d)"; trap "rm -rf \"\$d\"" EXIT; IFS= read -r a; IFS= read -r b; printf "%s\n" "$a" >"$d/g"; printf "%s\n" "$b" >"$d/c"; cat >"$d/task.sh"; GITHUB_TOKEN_FILE="$d/g" GHCR_TOKEN_FILE="$d/c" bash "$d/task.sh"'
  log "installeren op $APPS01 (via ssh)"
  { printf '%s\n%s\n' "$GH_VALUE" "$GHCR_VALUE"; remote_task; } | ssh -o BatchMode=yes "$APPS01" "sudo -n bash -c $(printf '%q' "$remote_program")" \
    || die "installatie op $APPS01 mislukt (ssh-sleutel of passwordless sudo aanwezig?)"
  log "klaar op beide machines. Daarna kun je de repo private zetten (ADR 0159, stap 5)."
  exit 0
fi

if [ "$MODE" = "--status" ]; then
  run_status
  exit 0
fi

run_install
