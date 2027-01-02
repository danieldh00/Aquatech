#!/usr/bin/env bash
# Puts the gate for server tasks (servertaken-poort.py) on the server this runs on: the Proxmox host (ADR 0197) or the VPS (ADR 0199).
# Called by installeren.sh, as root; not meant to be started by hand. Safe to run again.
#
#   bash neerzetten.sh <address> <public key>   <address> is the only one the key of the MCP server works from
#   bash neerzetten.sh --vps <address> <public key>   the same, after checking that this is the VPS
#   bash neerzetten.sh --weg                    takes the gate away; its log stays
#
# Next to this file: servertaken-poort.py and keuze.json (the projects that are allowed on this server).
set -euo pipefail
umask 022

HERE="$(cd "$(dirname "$0")" && pwd)"
GATE_USER=servertaken-poort
GATE_HOME=/var/lib/servertaken-poort
GATE_BIN=/usr/local/sbin/servertaken-poort
CONFIG_DIR=/etc/servertaken-poort
SUDOERS=/etc/sudoers.d/servertaken-poort
HUB_ROOT=/opt/aquatech-hub
APPS01_DIR=/opt/apps/aquatech

die() { echo "FOUT: $*" >&2; exit 1; }
[[ "$(id -u)" -eq 0 ]] || die "de poort neerzetten kan alleen root."

if [[ "${1:-}" == --weg ]]; then
  # The way in first.
  rm -f "$GATE_HOME/.ssh/authorized_keys" "$SUDOERS" "$GATE_BIN"
  if id "$GATE_USER" >/dev/null 2>&1; then userdel "$GATE_USER"; fi
  rm -rf "$GATE_HOME"
  rm -f "$CONFIG_DIR/projecten.json" "$CONFIG_DIR/uit"
  rmdir "$CONFIG_DIR" 2>/dev/null || true  # on the Proxmox host installeren.sh still needs the addresses in it
  echo "De poort is weg van $(hostname); het logboek blijft staan in /var/log/servertaken-poort."
  exit 0
fi

if [[ "${1:-}" == --vps ]]; then
  shift
  ! command -v pveversion >/dev/null || die "dit is een Proxmox-host (pveversion bestaat hier), niet de VPS."
  # apps01 is recognised by its database, as in deploy/vps/servertaken.sh: the directory alone can also be on the VPS, with a master key
  # from an early server task 0021.
  [[ ! -d "$APPS01_DIR/pgdata" && ! -f "$APPS01_DIR/compose.yml" ]] || die "dit is apps01 (de database staat in $APPS01_DIR), niet de VPS."
  [[ -d "$HUB_ROOT" && -x /usr/local/sbin/aquatech-servertaken ]] || die "op deze server staat geen AquaTech Hub met aquatech-servertaken."
  # An earlier gate ran tasks with umask 077, so files it checked out could not be read by the containers that mount them. Everything in
  # a checkout is public; secrets and settings are next to it, not in it.
  for checkout in "$HUB_ROOT"/*/repo; do
    [[ -d "$checkout/.git" && ! -L "$checkout" ]] || continue
    find "$checkout" -path "$checkout/.git" -prune -o \( -type f -o -type d \) -exec chmod go+rX {} +
  done
fi
ADDRESS="${1:-}"; PUBLIC_KEY="${2:-}"
[[ "$ADDRESS" =~ ^[0-9a-fA-F.:]+$ ]] || die "geen geldig adres voor de sleutel."
[[ "$PUBLIC_KEY" =~ ^ssh-ed25519\ [A-Za-z0-9+/=]+\ servertaken-mcp$ ]] || die "de publieke sleutel heeft niet de goede vorm."
for tool in python3 systemd-run; do command -v "$tool" >/dev/null || die "$tool ontbreekt op $(hostname)."; done

SSHD="$(sshd -T 2>/dev/null)" || die "de instellingen van sshd op $(hostname) zijn niet te lezen."
grep -qi '^pubkeyauthentication yes' <<<"$SSHD" || die "sshd op $(hostname) staat geen sleutels toe (PubkeyAuthentication)."
if grep -qiE '^(allowusers|allowgroups) ' <<<"$SSHD" && ! grep -qiE "^allowusers $GATE_USER(@|\$)" <<<"$SSHD"; then
  echo "LET OP: sshd op $(hostname) laat alleen bepaalde gebruikers toe (AllowUsers of AllowGroups); zet $GATE_USER daarbij als de controle straks mislukt."
fi
if ! command -v sudo >/dev/null; then
  DEBIAN_FRONTEND=noninteractive apt-get install -y -q sudo >/dev/null || die "sudo installeren mislukt (draai eerst apt-get update)."
fi
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
# Only settings that sudo-rs (Ubuntu on the VPS) knows as well; `requiretty` is off by itself and sudo-rs refuses the word.
printf '%s\n' "Defaults:$GATE_USER env_reset" "$GATE_USER ALL=(root) NOPASSWD: $GATE_BIN verzoek" >"$WORK/sudoers"
visudo -cqf "$WORK/sudoers" || die "de sudo-regel is niet geldig; er is niets veranderd."

id "$GATE_USER" >/dev/null 2>&1 || useradd --system --user-group --home-dir "$GATE_HOME" --no-create-home --shell /bin/sh "$GATE_USER"
usermod -p '*' "$GATE_USER"  # no password, but not locked: sshd refuses a locked account
install -d -m 755 -o root -g root "$GATE_HOME" "$GATE_HOME/.ssh"
install -d -m 700 -o root -g root "$CONFIG_DIR" "$GATE_HOME/staat" /var/log/servertaken-poort
install -m 755 -o root -g root "$HERE/servertaken-poort.py" "$GATE_BIN"
install -m 600 -o root -g root "$HERE/keuze.json" "$CONFIG_DIR/projecten.json"
install -m 440 -o root -g root "$WORK/sudoers" "$SUDOERS"
# Owned by root: the user of the gate cannot give itself another key. Last, so nothing comes in before the rest is there.
printf 'restrict,from="%s",command="sudo -n %s verzoek" %s\n' "$ADDRESS" "$GATE_BIN" "$PUBLIC_KEY" >"$WORK/authorized_keys"
install -m 644 -o root -g root "$WORK/authorized_keys" "$GATE_HOME/.ssh/authorized_keys"
echo "De poort staat op $(hostname)."
