#!/usr/bin/env bash
# Fixed starter for the server tasks on the Proxmox host (attack analysis 1.50.4, AV-04).
#
# Installed once on the PVE host as /usr/local/sbin/aquatech-servertaken; it never changes by itself after that. It fetches
# servertaken.sh at the newest commit of master, but NEVER runs that file on the Proxmox host: it goes over ssh to apps01 and
# runs there with sudo. So a malicious commit on master reaches apps01 at most (where every new release runs anyway), not the
# hypervisor with all other VMs.
#
#   aquatech-servertaken               run the pending server tasks (same as servertaken.sh openstaand)
#   aquatech-servertaken status        read only: the state of apps01
#   aquatech-servertaken lijst         read only: the pending tasks; exit code 10 = there are some, 0 = none
#   aquatech-servertaken --yes         without the confirmation question
#
# Settings (optional): APPS01_SSH (default daniel@apps01, sudo without password), APP_DIR (default /opt/apps/aquatech),
# TASKS_REF (fixed commit of 40 characters instead of the newest of master).
# Another project on apps01 whose servertaken.sh works the same way (ADR 0197): SERVERTAKEN_REPO (owner/name),
# SERVERTAKEN_BRANCH, SERVERTAKEN_SCRIPT (path in that repo) and SERVERTAKEN_DIR_NAME (the variable in which that script expects
# its directory; the value is APP_DIR).
# Updating this starter is done by hand only (install it again); that is on purpose.
set -euo pipefail

REPO="${SERVERTAKEN_REPO:-danieldh00/Aquatech}"
BRANCH="${SERVERTAKEN_BRANCH:-master}"
SCRIPT_PATH="${SERVERTAKEN_SCRIPT:-deploy/apps01/pve/servertaken.sh}"
DIR_NAME="${SERVERTAKEN_DIR_NAME:-APP_DIR}"
SSH_TARGET="${APPS01_SSH:-daniel@apps01}"
APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
API_BASE="${AQUATECH_API_BASE:-https://api.github.com}"
RAW_BASE="${AQUATECH_RAW_BASE:-https://raw.githubusercontent.com}"

die() { echo "FOUT: $*" >&2; exit 1; }

YES="${YES:-}"
ACTION="openstaand"
for argument in "$@"; do
  case "$argument" in
    -y | --yes) YES=1 ;;
    status | openstaand | lijst) ACTION="$argument" ;;
    *) die "Onbekende opdracht: $argument (gebruik: openstaand, lijst, status of --yes)." ;;
  esac
done
[[ "$SSH_TARGET" =~ ^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$ ]] || die "APPS01_SSH moet de vorm gebruiker@host hebben."
[[ "$APP_DIR" =~ ^/[A-Za-z0-9/._-]+$ ]] || die "APP_DIR is geen geldig pad."
[[ "$REPO" =~ ^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$ ]] || die "SERVERTAKEN_REPO moet de vorm eigenaar/naam hebben."
[[ "$BRANCH" =~ ^[A-Za-z0-9._-]+$ ]] || die "SERVERTAKEN_BRANCH is geen geldige branch."
[[ "$SCRIPT_PATH" =~ ^[A-Za-z0-9/._-]+\.sh$ && "$SCRIPT_PATH" != *..* ]] || die "SERVERTAKEN_SCRIPT is geen geldig pad."
[[ "$DIR_NAME" =~ ^(APP_DIR|BASE_DIR)$ ]] || die "SERVERTAKEN_DIR_NAME moet APP_DIR of BASE_DIR zijn."

# The commit everything runs from: given, or the newest of the branch.
REF="${TASKS_REF:-}"
if [[ -z "$REF" ]]; then
  REF="$(curl -fsSL -m 30 -H 'Accept: application/vnd.github.sha' "$API_BASE/repos/$REPO/commits/$BRANCH")" || die "De nieuwste commit van $BRANCH is niet op te halen."
fi
[[ "$REF" =~ ^[0-9a-f]{40}$ ]] || die "Geen geldige commit: $REF"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
SCRIPT="$WORK/servertaken.sh"
curl -fsSL -m 60 "$RAW_BASE/$REPO/$REF/$SCRIPT_PATH" -o "$SCRIPT" || die "servertaken.sh is niet op te halen."
# Only a syntax check; the file does not run here.
bash -n "$SCRIPT" || die "servertaken.sh op $REF is geen geldig script."

echo "Server: $SSH_TARGET, via ssh (commit ${REF:0:10}; het script draait alleen op de server, niet op deze host)."

SUDO=()
[[ "${SSH_TARGET%%@*}" != "root" ]] && SUDO=(sudo -n)
# Runs servertaken.sh on apps01 with a command; the file goes along on stdin.
remote() { # <command>
  local command_line
  printf -v command_line '%q ' "${SUDO[@]}" env SERVERTAKEN_REMOTE=1 "$DIR_NAME=$APP_DIR" "TASKS_REF=$REF" bash -s -- "$1"
  # shellcheck disable=SC2029  # on purpose: the command is built here and runs on the server
  ssh -o ServerAliveInterval=30 -o ServerAliveCountMax=20 -o ConnectTimeout=15 "$SSH_TARGET" "$command_line" <"$SCRIPT"
}

if [[ "$ACTION" == "status" ]]; then
  remote status
  exit $?
fi

code=0
remote openstaand-check || code=$?
[[ "$ACTION" == "lijst" ]] && exit "$code"
case "$code" in
  0) exit 0 ;;
  10) ;;
  *) exit "$code" ;;
esac
if [[ "$YES" != "1" ]]; then
  echo
  echo "De openstaande servertaken worden nu op de server uitgevoerd (ze staan hierboven; de app kan daarbij even herstarten)."
  printf "Typ 'ja' om door te gaan: " >&2
  { read -r answer </dev/tty; } 2>/dev/null || die "Geen terminal om te bevestigen; gebruik --yes."
  [[ "$answer" == "ja" ]] || { echo "Afgebroken; niets veranderd."; exit 0; }
fi
remote openstaand-run
