#!/usr/bin/env bash
# Vaste starter voor de servertaken op de Proxmox-host (aanvalsanalyse 1.50.4, AV-04).
#
# Dit script wordt één keer op de PVE-host geïnstalleerd als /usr/local/sbin/aquatech-servertaken en verandert daarna
# niet meer vanzelf. Het haalt servertaken.sh op van de nieuwste master-commit, maar voert dat bestand NOOIT op de
# Proxmox-host uit: het gaat via ssh naar apps01 en draait daar met sudo. Een kwaadaardige commit op master raakt dus
# hoogstens apps01 (waar elke nieuwe release toch al draait), niet de hypervisor met alle andere VM's.
#
#   aquatech-servertaken               openstaande servertaken uitvoeren (zelfde als servertaken.sh openstaand)
#   aquatech-servertaken status        alleen lezen: stand van apps01
#   aquatech-servertaken --yes         zonder bevestigingsvraag
#
# Instellingen (optioneel): APPS01_SSH (standaard daniel@apps01, sudo zonder wachtwoord), APP_DIR (standaard
# /opt/apps/aquatech), TASKS_REF (vaste commit van 40 tekens in plaats van de nieuwste master).
# Bijwerken van deze starter gaat alleen met de hand (opnieuw installeren); dat is de bedoeling.
set -euo pipefail

REPO="danieldh00/Aquatech"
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
    status | openstaand) ACTION="$argument" ;;
    *) die "Onbekende opdracht: $argument (gebruik: openstaand, status of --yes)." ;;
  esac
done
[[ "$SSH_TARGET" =~ ^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$ ]] || die "APPS01_SSH moet de vorm gebruiker@host hebben."
[[ "$APP_DIR" =~ ^/[A-Za-z0-9/._-]+$ ]] || die "APP_DIR is geen geldig pad."

# De commit waarop alles draait: vast meegegeven, of de nieuwste op master.
REF="${TASKS_REF:-}"
if [[ -z "$REF" ]]; then
  REF="$(curl -fsSL -m 30 -H 'Accept: application/vnd.github.sha' "$API_BASE/repos/$REPO/commits/master")" || die "De nieuwste commit van master is niet op te halen."
fi
[[ "$REF" =~ ^[0-9a-f]{40}$ ]] || die "Geen geldige commit: $REF"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
SCRIPT="$WORK/servertaken.sh"
curl -fsSL -m 60 "$RAW_BASE/$REPO/$REF/deploy/apps01/pve/servertaken.sh" -o "$SCRIPT" || die "servertaken.sh is niet op te halen."
# Alleen een syntaxcontrole; het bestand wordt hier niet uitgevoerd.
bash -n "$SCRIPT" || die "servertaken.sh op $REF is geen geldig script."

echo "Server: $SSH_TARGET, via ssh (commit ${REF:0:10}; het script draait alleen op de server, niet op deze host)."

SUDO=()
[[ "${SSH_TARGET%%@*}" != "root" ]] && SUDO=(sudo -n)
# Voert servertaken.sh op apps01 uit met een opdracht; het bestand gaat via stdin mee.
remote() { # <opdracht>
  local command_line
  printf -v command_line '%q ' "${SUDO[@]}" env SERVERTAKEN_REMOTE=1 "APP_DIR=$APP_DIR" "TASKS_REF=$REF" bash -s -- "$1"
  # shellcheck disable=SC2029  # bewust: de opdracht wordt hier opgebouwd en op de server uitgevoerd
  ssh -o ServerAliveInterval=30 -o ServerAliveCountMax=20 -o ConnectTimeout=15 "$SSH_TARGET" "$command_line" <"$SCRIPT"
}

if [[ "$ACTION" == "status" ]]; then
  remote status
  exit $?
fi

code=0
remote openstaand-check || code=$?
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
