#!/usr/bin/env bash
# Servertaak 0015 — VPS voorbereiden (ADR 0164).
# Doel:      a fresh Debian/Ubuntu VPS gets what a stand-alone stack (hub-test, DB_MODE=eigen, INGRESS=cloudflared) needs:
#            Docker + compose plugin, cosign (signature check of 0002), firewall that only lets SSH in, automatic
#            security updates, a swap file on a small machine, and a quarter-hour timer that keeps hub-test on master.
#            Starts no stack and touches no existing stack, secret or database.
# Gebruik:   sudo ops/servertaken/0015-vps-voorbereiden.sh [--controleren]
#            --controleren: only report what is present and what is missing; changes nothing.
#            The timer is only installed once /opt/aquatech-hub/hub-test/.env exists (after 0001).
# Vereist:   Debian or Ubuntu with apt, systemd, curl, root. Never run on apps01 (production, own Docker setup).
# Idempotent: every step checks first and skips what is already there. A second run changes nothing.
# Terugdraaien: `ufw disable`; `systemctl disable --now hub-test-bijwerken.timer` and remove the unit files;
#            `swapoff /swapfile && rm /swapfile` and the line in /etc/fstab. Docker and cosign stay.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

MODE="${1:-}"
case "$MODE" in '' | --controleren) ;; *) die "onbekende optie $MODE (gebruik --controleren of niets)" ;; esac
CHECK_ONLY=0; [ "$MODE" = --controleren ] && CHECK_ONLY=1

# Same fixed version and SHA-256 as host task 011 (deploy/apps01/pve/servertaken.sh). COSIGN_URL/COSIGN_SHA256/COSIGN_BIN only for tests.
COSIGN_VERSION="v3.1.4"
# Docker's apt signing key (fingerprint published at docs.docker.com); the key file is refused when it differs.
DOCKER_KEY_FPR="9DC858229FC7DD38854AE2D88D81803C0EBFCD88"
SYSTEMD_DIR="${SYSTEMD_DIR:-/etc/systemd/system}"
SWAP_FILE="${SWAP_FILE:-/swapfile}"
HUB_TEST_DIR="$HUB_ROOT/hub-test"
missing=0

step() { # step <name> <present-test> <do-function>
  local name="$1" present="$2" action="$3"
  if eval "$present"; then log "ok: $name"; return 0; fi
  if [ "$CHECK_ONLY" = 1 ]; then log "ONTBREEKT: $name"; missing=$((missing + 1)); return 0; fi
  log "installeren: $name"; "$action"
}

[ "$(id -u)" = 0 ] || die "draai als root"
[ "$CHECK_ONLY" = 1 ] || { require_cmd curl systemctl apt-get; }
if [ -d /opt/apps/aquatech ]; then die "dit lijkt apps01 (productie): deze taak is alleen voor een nieuwe VPS"; fi

install_docker() {
  . /etc/os-release
  case "${ID:-}" in debian | ubuntu) ;; *) die "alleen Debian of Ubuntu (gevonden: ${ID:-onbekend})" ;; esac
  apt-get update -qq
  apt-get install -y -qq ca-certificates curl gnupg
  install -m 0755 -d /etc/apt/keyrings
  curl -fsSL -m 60 "https://download.docker.com/linux/$ID/gpg" -o /tmp/docker.gpg
  [ "$(gpg --show-keys --with-colons /tmp/docker.gpg | awk -F: '$1=="fpr"{print $10; exit}')" = "$DOCKER_KEY_FPR" ] \
    || { rm -f /tmp/docker.gpg; die "vingerafdruk van de Docker-sleutel klopt niet; niets geïnstalleerd"; }
  gpg --dearmor --yes -o /etc/apt/keyrings/docker.gpg /tmp/docker.gpg; rm -f /tmp/docker.gpg
  chmod a+r /etc/apt/keyrings/docker.gpg
  echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/$ID ${VERSION_CODENAME} stable" \
    >/etc/apt/sources.list.d/docker.list
  apt-get update -qq
  apt-get install -y -qq docker-ce docker-ce-cli containerd.io docker-compose-plugin
  systemctl enable --now docker
}
step "Docker met compose-plugin" 'command -v docker >/dev/null && docker compose version >/dev/null 2>&1' install_docker

install_cosign() {
  local arch sha url dir bin="${COSIGN_BIN:-/usr/local/bin/cosign}"
  case "$(uname -m)" in
    x86_64 | amd64) arch=amd64; sha=424e2c97d0b45fd7a6b608a87f090f35633f4c23ece5f092d48bba11aaf4bbfa ;;
    aarch64 | arm64) arch=arm64; sha=ade83b7aac62e131cacfe96d958948b2150cc9efec46a570a2649b8e27dedad2 ;;
    *) die "onbekende processorarchitectuur $(uname -m)" ;;
  esac
  url="${COSIGN_URL:-https://github.com/sigstore/cosign/releases/download/$COSIGN_VERSION/cosign-linux-$arch}"
  sha="${COSIGN_SHA256:-$sha}"
  dir="$(mktemp -d)"
  curl -fsSL -m 300 "$url" -o "$dir/cosign" || { rm -rf "$dir"; die "ophalen van cosign mislukt"; }
  [ "$(sha256sum "$dir/cosign" | cut -d' ' -f1)" = "$sha" ] || { rm -rf "$dir"; die "de SHA-256 van cosign klopt niet; niet geïnstalleerd"; }
  install -m 755 "$dir/cosign" "$bin"; rm -rf "$dir"
  "$bin" version >/dev/null 2>&1 || die "cosign start niet na de installatie"
}
step "cosign $COSIGN_VERSION" 'command -v cosign >/dev/null 2>&1 || [ -x "${COSIGN_BIN:-/nonexistent}" ]' install_cosign

install_firewall() {
  local port
  apt-get install -y -qq ufw
  # Never lock the admin out: allow the SSH port(s) sshd listens on before the default deny is switched on.
  for port in $(ss -Htlnp 2>/dev/null | awk '/sshd/ {n=split($4,a,":"); print a[n]}' | sort -u); do ufw allow "$port/tcp" >/dev/null; done
  ufw status | grep -q "ALLOW" || ufw allow 22/tcp >/dev/null
  ufw default deny incoming >/dev/null; ufw default allow outgoing >/dev/null
  ufw --force enable >/dev/null
}
# No port besides SSH: the tunnel connects outward only. (Docker publishes no host ports for this stack either.)
step "firewall (alleen SSH binnen)" 'command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"' install_firewall

install_autoupdates() {
  apt-get install -y -qq unattended-upgrades
  printf 'APT::Periodic::Update-Package-Lists "1";\nAPT::Periodic::Unattended-Upgrade "1";\n' >/etc/apt/apt.conf.d/20auto-upgrades
}
step "automatische beveiligingsupdates" 'dpkg -s unattended-upgrades >/dev/null 2>&1 && [ -f /etc/apt/apt.conf.d/20auto-upgrades ]' install_autoupdates

install_swap() {
  fallocate -l 2G "$SWAP_FILE" 2>/dev/null || dd if=/dev/zero of="$SWAP_FILE" bs=1M count=2048 status=none
  chmod 600 "$SWAP_FILE"; mkswap "$SWAP_FILE" >/dev/null; swapon "$SWAP_FILE"
  grep -q "^$SWAP_FILE " /etc/fstab || echo "$SWAP_FILE none swap sw 0 0" >>/etc/fstab
}
# 4 GB machine (TransIP V3): the stack idles near 640 MiB but a migration or an image pull peaks; 2 GB of swap is cheap insurance.
swap_ok() { [ "$(awk '/^SwapTotal:/ {print $2}' /proc/meminfo)" -gt 0 ]; }
step "swap" swap_ok install_swap

install_timer() {
  local task="$HUB_TEST_DIR/repo/ops/servertaken/0002-stack-bijwerken.sh"
  cat >"$SYSTEMD_DIR/hub-test-bijwerken.service" <<UNIT
[Unit]
Description=AquaTech hub-test: bijwerken naar de nieuwste master-images (servertaak 0015)
Wants=network-online.target
After=network-online.target docker.service

[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task hub-test
UNIT
  cat >"$SYSTEMD_DIR/hub-test-bijwerken.timer" <<'UNIT'
[Unit]
Description=AquaTech hub-test: elk kwartier controleren op nieuwe images

[Timer]
OnBootSec=5min
OnCalendar=*:7/15
RandomizedDelaySec=60
Persistent=true

[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now hub-test-bijwerken.timer >/dev/null
}
if [ -f "$HUB_TEST_DIR/.env" ]; then
  step "kwartiertimer hub-test-bijwerken" 'systemctl is-enabled hub-test-bijwerken.timer >/dev/null 2>&1' install_timer
else
  log "overgeslagen: kwartiertimer (eerst servertaak 0001 voor hub-test draaien, daarna deze taak opnieuw)"
fi

if [ "$CHECK_ONLY" = 1 ]; then
  [ "$missing" = 0 ] && log "alles aanwezig" || log "$missing onderdeel/onderdelen ontbreken: draai de taak zonder --controleren"
  exit 0
fi
log "klaar. Volgende stap: docs/vps-develop.md (stap 3: stack aanmaken)."
