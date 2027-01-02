#!/usr/bin/env bash
# Installs the gate for server tasks (ADR 0197) from the Proxmox host, as root, with one command. Safe to run again: that is also how
# it is updated.
#
#   bash installeren.sh <commit> [--proef]     install or update; --proef only shows what would happen
#   PROJECTEN="name ..." bash installeren.sh <commit> --projecten   only allow these projects of projecten.json as well; asks nothing
#   bash installeren.sh <commit> --vps         also put the gate on the VPS (ADR 0199), and renew it there; needs the gate on this host
#   bash installeren.sh <commit> --verwijderen  take everything away again (the log on this host stays); with --vps only the gate on the VPS
#
# On this host:  /usr/local/sbin/servertaken-poort (the gate), /usr/local/sbin/aquatech-servertaken (the fixed starter, renewed),
#                /etc/servertaken-poort/projecten.json (which projects; an existing file only changes with --projecten), the user
#                servertaken-poort without password, and one sudo rule: that user may only run `servertaken-poort verzoek`.
# On apps01:     /opt/apps/servertaken-mcp with two containers: the MCP server and its own Cloudflare tunnel. No port is opened.
#                The ssh key is made there and never leaves it; on this host it can only start the gate, and only from apps01.
# On the VPS:    with --vps the same gate, with the projects of projecten-vps.json. Signing in there is done once, by whoever runs this: the
#                password is asked by ssh and sudo and kept nowhere. No port is opened; the VPS has ssh open already.
# Questions:     host name, Access team, AUD tag, e-mail address and (hidden) the token of the tunnel. As a setting: MCP_HOST, MCP_TEAM,
#                MCP_AUD, MCP_EMAIL. Run again: Enter keeps the earlier answer. With --vps only the address of the VPS (VPS_SSH=user@host).
# Settings:      APPS01_SSH (default daniel@apps01, sudo without password; kept for the gate and for a next time), PROJECTEN (default "aquatech avanta": which projects of
#                projecten.json are allowed; only used the first time and with --projecten).
set -euo pipefail
umask 022

WANTED_PROJECTS="${PROJECTEN:-aquatech avanta}"
RAW_BASE="${AQUATECH_RAW_BASE:-https://raw.githubusercontent.com}/danieldh00/Aquatech"
GATE_BIN=/usr/local/sbin/servertaken-poort
CONFIG_DIR=/etc/servertaken-poort
SSH_TARGET="${APPS01_SSH:-$(cat "$CONFIG_DIR/apps01" 2>/dev/null || echo daniel@apps01)}"
REMOTE_DIR=/opt/apps/servertaken-mcp
SSH_OPTS=(-o ConnectTimeout=15 -o ServerAliveInterval=30)

log() { echo "[$(date '+%T')] $*"; }
die() { echo "FOUT: $*" >&2; exit 1; }

REF=""; MODE=installeren; VPS=""
for argument in "$@"; do
  case "$argument" in
    --proef) MODE=proef ;;
    --projecten) MODE=projecten ;;
    --verwijderen) MODE=verwijderen ;;
    --vps) VPS=1 ;;
    *) REF="$argument" ;;
  esac
done
[[ "$REF" =~ ^[0-9a-f]{40}$ ]] || die "geef de volledige commit van 40 tekens mee."
[[ "$SSH_TARGET" =~ ^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$ ]] || die "APPS01_SSH moet de vorm gebruiker@host hebben."
[[ "$(id -u)" -eq 0 ]] || die "draai dit als root op de Proxmox-host."
command -v pveversion >/dev/null || die "dit is geen Proxmox-host (pveversion ontbreekt)."
for tool in curl python3 ssh tar; do command -v "$tool" >/dev/null || die "$tool ontbreekt."; done
[[ -z "$VPS" || -f "$CONFIG_DIR/apps01" ]] || die "de poort staat nog niet op deze host; installeer hem eerst zonder --vps."
[[ -z "$VPS" || "$MODE" != projecten ]] || die "--projecten hoort niet bij --vps: daar worden de projecten elke keer vernieuwd."
WORK="$(mktemp -d)"
trap 'if [[ -S "$WORK/vps" ]]; then ssh -o ControlPath="$WORK/vps" -O exit vps 2>/dev/null || true; fi; rm -rf "$WORK"' EXIT
fetch() { curl -fsSL -m 60 "$RAW_BASE/$REF/deploy/apps01/$1" -o "$WORK/$(basename "$1")" || die "ophalen van $1 mislukt."; }

# Runs the script on stdin as root on apps01.
on_apps01() { # [arguments...]
  local arguments=""
  [[ $# -eq 0 ]] || printf -v arguments '%q ' "$@"
  ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "sudo -n bash -s -- $arguments"
}
# Writes stdin to a file on apps01, readable for one user only.
to_apps01() { # <file> <uid>
  ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "sudo -n sh -c 'umask 077; cat > $1.nieuw && chown $2:$2 $1.nieuw && chmod 400 $1.nieuw && mv -f $1.nieuw $1'"
}

# ---------- the VPS ----------
# One connection that the other calls share, so the password is asked once. IPv4 only: the key is tied to the address of this network,
# and with IPv6 apps01 would have another address than this host.
vps() { ssh -4 -o ControlPath="$WORK/vps" "$@"; }
vps_connect() {
  local answer="" earlier="" connection
  earlier="$(cat "$CONFIG_DIR/vps" 2>/dev/null || true)"
  VPS_TARGET="${VPS_SSH:-}"
  if [[ -z "$VPS_TARGET" ]]; then
    printf 'Inloggen op de VPS als (gebruiker@adres)%s: ' "${earlier:+ [Enter = $earlier]}" >&2
    { read -r answer </dev/tty; } 2>/dev/null || [[ -n "$earlier" ]] || die "geen terminal voor de vraag; geef VPS_SSH=gebruiker@adres mee."
    VPS_TARGET="${answer:-$earlier}"
  fi
  [[ "$VPS_TARGET" =~ ^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$ ]] || die "VPS_SSH moet de vorm gebruiker@adres hebben."
  log "inloggen op de VPS als $VPS_TARGET"
  ssh -4 -M -N -f -o ControlPath="$WORK/vps" -o ControlPersist=600 "${SSH_OPTS[@]}" "$VPS_TARGET" || die "inloggen op de VPS is niet gelukt; daar is niets veranderd."
  connection="$(vps "$VPS_TARGET" 'echo "$SSH_CONNECTION"')"
  read -r HOME_IP _ VPS_IP VPS_PORT <<<"$connection"
  [[ "$HOME_IP" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ && "$VPS_IP" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ && "$VPS_PORT" =~ ^[0-9]+$ ]] || die "de adressen van de verbinding met de VPS zijn niet te bepalen; er is niets veranderd."
}
# Runs neerzetten.sh on the VPS as root. sudo may ask for the password, so this one gets a terminal.
vps_root() { # <arguments of neerzetten.sh...>
  local directory arguments root="sudo "
  printf -v arguments '%q ' "$@"
  [[ "${VPS_TARGET%%@*}" != root ]] || root=""
  directory="$(tar -C "$WORK/naar-vps" -c . | vps "$VPS_TARGET" 'umask 077; d="$(mktemp -d)" && tar -C "$d" -x && echo "$d"')"
  [[ "$directory" =~ ^/[A-Za-z0-9/._-]+$ ]] || die "kopiëren naar de VPS mislukt."
  # shellcheck disable=SC2029  # on purpose: the command is built here and runs on the VPS
  vps -t "$VPS_TARGET" "${root}bash $directory/neerzetten.sh $arguments; code=\$?; rm -rf $directory; exit \$code"
}

if [[ "$MODE" == verwijderen && -n "$VPS" ]]; then
  fetch poort/neerzetten.sh
  mkdir "$WORK/naar-vps"; cp "$WORK/neerzetten.sh" "$WORK/naar-vps/"
  # apps01 first: from then on Claude cannot reach the VPS, also when nobody can sign in there any more.
  # When that fails the VPS still gets its turn: without the gate there, apps01 can do nothing either.
  apps01_failed=""
  on_apps01 "$REMOTE_DIR" <<'REMOTE' || apps01_failed=1
set -euo pipefail
cd "$1"
sed -i '/^VPS_GATE_/d' .env
docker compose up -d --wait --wait-timeout 120 </dev/null
REMOTE
  [[ -z "$apps01_failed" ]] || log "LET OP: de MCP-server op apps01 is niet goed bijgewerkt; draai dit straks opnieuw. Eerst gaat de poort op de VPS weg; lukt dat ook niet, sluit hem dan daar met: sudo servertaken-poort uit"
  vps_connect
  vps_root --weg || die "de poort is niet of niet helemaal weg van de VPS; draai dit opnieuw. Tot dan sluit je hem daar met: sudo servertaken-poort uit"
  [[ -z "$apps01_failed" ]] || die "de poort op de VPS is weg, maar de MCP-server op apps01 is niet goed bijgewerkt; draai dit opnieuw."
  rm -f "$CONFIG_DIR/vps"
  log "klaar: Claude kan niets meer op de VPS. De poort voor apps01 is gebleven."
  exit 0
fi

if [[ "$MODE" == verwijderen ]]; then
  # The gate first: from here on nothing can come in, also when apps01 does not answer.
  [[ ! -f "$CONFIG_DIR/vps" ]] || log "let op: de poort op de VPS blijft staan, zonder sleutel die erbij kan. Weghalen kan alleen vooraf: met --vps --verwijderen"
  fetch poort/neerzetten.sh
  bash "$WORK/neerzetten.sh" --weg
  on_apps01 "$REMOTE_DIR" <<'REMOTE' || die "de containers op apps01 zijn niet verwijderd; draai dit opnieuw als apps01 bereikbaar is."
set -euo pipefail
if [[ -f "$1/compose.yaml" ]]; then (cd "$1" && docker compose down --rmi local); fi
rm -rf -- "$1"
REMOTE
  rm -rf "$CONFIG_DIR"  # last: it holds the address of apps01 for a second try
  log "klaar. Verwijder zelf nog de connector in Claude, en de tunnel en de Access-applicatie in Cloudflare."
  exit 0
fi

log "bestanden ophalen (commit ${REF:0:10})"

if [[ "$MODE" == projecten ]]; then
  [[ -n "${PROJECTEN:-}" ]] || die "geef PROJECTEN=\"naam ...\" mee."
  [[ -f "$CONFIG_DIR/projecten.json" ]] || die "de poort staat nog niet op deze host; installeer hem eerst."
  fetch poort/projecten.json
  # Adds what is missing. A project that is already allowed stays as it is, also when the owner changed it here.
  # shellcheck disable=SC2086  # on purpose: one argument per project
  python3 -I - "$WORK/projecten.json" "$CONFIG_DIR/projecten.json" "$WORK/keuze.json" $PROJECTEN <<'PYTHON' || die "er is niets veranderd."
import json, sys
source, current, target, *names = sys.argv[1:]
known = json.load(open(source, encoding="utf-8"))
allowed = json.load(open(current, encoding="utf-8"))
unknown = [name for name in names if name not in known]
if unknown or not names:
    sys.exit(f"Onbekend project: {', '.join(unknown)}. Bekend: {', '.join(known)}.")
for name in names:
    allowed.setdefault(name, known[name])
json.dump(allowed, open(target, "w", encoding="utf-8"), indent=2)
PYTHON
  install -m 600 -o root -g root "$WORK/keuze.json" "$CONFIG_DIR/projecten.json"
  log "klaar. Toegestane projecten: $(python3 -I -c 'import json, sys; print(", ".join(json.load(open(sys.argv[1], encoding="utf-8"))))' "$CONFIG_DIR/projecten.json")"
  exit 0
fi
for file in pve/aquatech-servertaken.sh poort/servertaken-poort.py poort/projecten.json poort/projecten-vps.json poort/neerzetten.sh poort/mcp/server.mjs poort/mcp/Dockerfile poort/mcp/compose.yaml; do fetch "$file"; done
bash -n "$WORK/aquatech-servertaken.sh" || die "aquatech-servertaken.sh is geen geldig script."
python3 -I -c 'import ast, sys; ast.parse(open(sys.argv[1], encoding="utf-8").read())' "$WORK/servertaken-poort.py" || die "servertaken-poort.py is geen geldig script."
# Only the projects asked for; a name that is not in the file is a mistake.
# shellcheck disable=SC2086  # on purpose: one argument per project
python3 -I - "$WORK/projecten.json" "$WORK/keuze.json" $WANTED_PROJECTS <<'PYTHON' || die "PROJECTEN klopt niet."
import json, sys
source, target, *names = sys.argv[1:]
known = json.load(open(source, encoding="utf-8"))
unknown = [name for name in names if name not in known]
if unknown or not names:
    sys.exit(f"Onbekend project: {', '.join(unknown)}. Bekend: {', '.join(known)}.")
json.dump({name: known[name] for name in names}, open(target, "w", encoding="utf-8"), indent=2)
PYTHON

log "verbinding met apps01 controleren"
CONNECTION="$(ssh "${SSH_OPTS[@]}" "$SSH_TARGET" 'sudo -n true && sudo -n docker compose version >/dev/null && echo "$SSH_CONNECTION"')" || die "apps01 is niet te bereiken als $SSH_TARGET met sudo zonder wachtwoord, of docker compose ontbreekt."
# The gate has no terminal and no keys of whoever is signed in now: it must get there by itself.
env -i PATH="$PATH" HOME=/root ssh -o BatchMode=yes "${SSH_OPTS[@]}" "$SSH_TARGET" 'sudo -n true' </dev/null || die "root op deze host komt niet zonder wachtwoord of vraag op $SSH_TARGET; de poort heeft dat nodig."
read -r HOST_IP _ APPS01_IP _ <<<"$CONNECTION"
ADDRESS='^([0-9]{1,3}\.){3}[0-9]{1,3}$|^[0-9a-fA-F:]+:[0-9a-fA-F:]+$'
[[ "$HOST_IP" =~ $ADDRESS && "$APPS01_IP" =~ $ADDRESS ]] || die "de adressen van de host en apps01 zijn niet te bepalen (link-local?). Zet APPS01_SSH=daniel@<IPv4-adres>."
SSHD="$(sshd -T 2>/dev/null)" || die "de instellingen van sshd op deze host zijn niet te lezen."
SSH_PORT="$(awk '$1=="port"{print $2; exit}' <<<"$SSHD")"
[[ "$SSH_PORT" =~ ^[0-9]+$ ]] || die "de ssh-poort van deze host is niet te bepalen."
[[ -r /etc/ssh/ssh_host_ed25519_key.pub ]] || die "/etc/ssh/ssh_host_ed25519_key.pub ontbreekt op deze host."

# Earlier answers (no secrets in this file).
ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "sudo -n cat $REMOTE_DIR/.env 2>/dev/null || true" >"$WORK/eerder.env"
ask() { # <variable> <key in .env> <question> <pattern>
  local value="${!1:-}" answer="" earlier
  earlier="$(sed -n "s/^$2=//p" "$WORK/eerder.env" | tail -n1)"
  [[ -z "$VPS" ]] || value="${value:-$earlier}"  # only the VPS is new: what was answered before stays
  if [[ -z "$value" ]]; then
    printf '%s%s: ' "$3" "${earlier:+ [Enter = $earlier]}" >&2
    { read -r answer </dev/tty; } 2>/dev/null || [[ -n "$earlier" ]] || die "geen terminal voor de vraag; geef $1=... mee."
    value="${answer:-$earlier}"
  fi
  [[ "$value" =~ $4 ]] || die "$1 heeft niet de goede vorm: $value"
  printf -v "$1" '%s' "$value"
}
ask MCP_HOST MCP_HOST "Hostnaam van de connector (bijvoorbeeld taken.jouwdomein.nl)" '^([a-z0-9-]+\.)+[a-z]{2,}$'
ask MCP_TEAM ACCESS_TEAM "Access-team (iets.cloudflareaccess.com)" '^[a-z0-9-]+\.cloudflareaccess\.com$'
ask MCP_AUD ACCESS_AUD "AUD-tag van de Access-applicatie" '^[0-9a-f]{64}$'
ask MCP_EMAIL ACCESS_EMAILS "E-mailadres dat mag inloggen" '^[^[:space:],@$]+@[^[:space:],@$]+$'

if [[ "$MODE" == proef ]]; then
  echo
  echo "Dit zou er gebeuren (er is niets veranderd):"
  echo "  deze host: $GATE_BIN, aquatech-servertaken vernieuwd, gebruiker servertaken-poort met een sudo-regel voor alleen de poort"
  if [[ -f "$CONFIG_DIR/projecten.json" ]]; then echo "  projecten: $CONFIG_DIR/projecten.json blijft zoals het is"; else echo "  projecten: $WANTED_PROJECTS"; fi
  command -v sudo >/dev/null || echo "  deze host: het pakket sudo wordt geïnstalleerd"
  [[ -z "$VPS" ]] || echo "  VPS: dezelfde poort, met de projecten hub-test, hub-prod en wpshop; je logt daarvoor één keer in op de VPS"
  echo "  apps01: $REMOTE_DIR met de MCP-server en een eigen tunnel voor $MCP_HOST; inloggen kan alleen $MCP_EMAIL"
  exit 0
fi

# First the VPS: a mistake in the sign-in there changes nothing anywhere.
if [[ -n "$VPS" ]]; then
  vps_connect
  printf '%s\n' "$VPS_TARGET" >"$WORK/vps-adres"
  install -m 600 -o root -g root "$WORK/vps-adres" "$CONFIG_DIR/vps"  # the default for a next time
fi

log "de sleutel op apps01"
on_apps01 "$REMOTE_DIR" <<'REMOTE' >/dev/null || die "de map op apps01 is niet gemaakt."
set -euo pipefail
install -d -m 700 -o root -g root "$1" "$1/secrets"
# uid 1000 is the user `node` in the container. The private key never leaves this server.
if [[ ! -f "$1/secrets/ssh_key" ]]; then ssh-keygen -q -t ed25519 -N '' -C servertaken-mcp -f "$1/secrets/ssh_key"; fi
chown 1000:1000 "$1/secrets/ssh_key"; chmod 400 "$1/secrets/ssh_key"
REMOTE
PUBLIC_KEY="$(ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "sudo -n cat $REMOTE_DIR/secrets/ssh_key.pub")"
[[ "$PUBLIC_KEY" =~ ^ssh-ed25519\ [A-Za-z0-9+/=]+\ servertaken-mcp$ ]] || die "de publieke sleutel van apps01 heeft niet de goede vorm."

log "de poort op deze host"
# The projects of a gate that is already here stay as they are, also when the owner changed them (new ones: --projecten).
[[ ! -f "$CONFIG_DIR/projecten.json" ]] || cp "$CONFIG_DIR/projecten.json" "$WORK/keuze.json"
bash "$WORK/neerzetten.sh" "$APPS01_IP" "$PUBLIC_KEY" || die "de poort staat niet op deze host; zie de melding hierboven."
install -m 755 -o root -g root "$WORK/aquatech-servertaken.sh" /usr/local/sbin/aquatech-servertaken
printf '%s\n' "$SSH_TARGET" >"$WORK/apps01"
install -m 600 -o root -g root "$WORK/apps01" "$CONFIG_DIR/apps01"

if [[ -n "$VPS" ]]; then
  log "de poort op de VPS (sudo kan daar om je wachtwoord vragen)"
  mkdir "$WORK/naar-vps"
  cp "$WORK/neerzetten.sh" "$WORK/servertaken-poort.py" "$WORK/naar-vps/"
  cp "$WORK/projecten-vps.json" "$WORK/naar-vps/keuze.json"
  vps_root --vps "$HOME_IP" "$PUBLIC_KEY" || die "de poort staat niet op de VPS; zie de melding hierboven."
fi

# Only now apps01 hears about the VPS: when something went wrong above, the MCP server there stays as it was.
log "de MCP-server op apps01"
printf '%s\n' "MCP_HOST=$MCP_HOST" "ACCESS_TEAM=$MCP_TEAM" "ACCESS_AUD=$MCP_AUD" "ACCESS_EMAILS=$MCP_EMAIL" "GATE_HOST=$HOST_IP" "GATE_PORT=$SSH_PORT" >"$WORK/.env"
if [[ -n "$VPS" ]]; then printf '%s\n' "VPS_GATE_HOST=$VPS_IP" "VPS_GATE_PORT=$VPS_PORT" >>"$WORK/.env"
else grep '^VPS_GATE_' "$WORK/eerder.env" >>"$WORK/.env" || true; fi  # an update of the gate at home leaves the VPS as it is
tar -C "$WORK" -c .env server.mjs Dockerfile compose.yaml | ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "sudo -n tar -C $REMOTE_DIR --no-same-owner -x" || die "kopiëren naar apps01 mislukt."
# The host keys come straight from the servers themselves, so the container never has to trust a first connection.
awk '{print "pve", $1, $2}' /etc/ssh/ssh_host_ed25519_key.pub >"$WORK/known_hosts"
if [[ -n "$VPS" ]]; then
  vps "$VPS_TARGET" 'cat /etc/ssh/ssh_host_ed25519_key.pub' | awk '$1 == "ssh-ed25519" {print "vps", $1, $2}' >"$WORK/vps_host_key"
  [[ -s "$WORK/vps_host_key" ]] || die "de hostsleutel van de VPS is niet te lezen."
  cat "$WORK/vps_host_key" >>"$WORK/known_hosts"
else
  ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "sudo -n cat $REMOTE_DIR/secrets/known_hosts 2>/dev/null || true" </dev/null | { grep '^vps ' || true; } >>"$WORK/known_hosts"
fi
to_apps01 "$REMOTE_DIR/secrets/known_hosts" 1000 <"$WORK/known_hosts"

log "bouwen en de verbinding met de poort controleren"
# Without --vps a VPS that is closed or away is only a warning: it may not stop an update of the gate at home.
on_apps01 "$REMOTE_DIR" apps01 ${VPS:+vps} <<'REMOTE' || die "de MCP-server kan een poort niet bereiken; hij is niet vernieuwd of gestart. Zie de melding hierboven."
set -euo pipefail
cd "$1"; shift
docker compose build -q mcp </dev/null
docker compose run --rm -T --no-deps mcp node /app/server.mjs --controle "$@" </dev/null
REMOTE

if ! ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "sudo -n test -s $REMOTE_DIR/secrets/tunnel_token"; then
  printf 'Token van de tunnel (je ziet niets terwijl je plakt): ' >&2
  { read -r -s TOKEN </dev/tty; } 2>/dev/null || die "geen terminal voor de token."
  echo
  # The whole install line of the dashboard may be pasted: the token is its last word.
  TOKEN="${TOKEN##* }"
  [[ "$TOKEN" =~ ^eyJ[A-Za-z0-9_=-]{60,}$ ]] || die "dit is geen token van een tunnel; draai het commando opnieuw."
  printf '%s' "$TOKEN" | to_apps01 "$REMOTE_DIR/secrets/tunnel_token" 65532  # 65532 is the user in the image of cloudflared
  unset TOKEN
fi
log "starten"
on_apps01 "$REMOTE_DIR" <<'REMOTE' || die "starten mislukt; zie de melding hierboven."
set -euo pipefail
cd "$1"
# Always new containers: compose does not see that only the content of a secret (token, host key) changed.
docker compose up -d --force-recreate --wait --wait-timeout 120 --remove-orphans </dev/null
REMOTE

# Sign-in must come from Cloudflare, not only from the second check in the container.
HEADERS="$(curl -sS -m 20 -o /dev/null -D - -X POST "https://$MCP_HOST/mcp" 2>/dev/null || true)"
if grep -qiE '^(location|www-authenticate):.*(cloudflareaccess\.com|(oauth|cloudflare-access)-protected-resource)' <<<"$HEADERS"; then
  log "klaar: https://$MCP_HOST/mcp vraagt om inloggen bij Cloudflare Access"
else
  echo "LET OP: https://$MCP_HOST/mcp vraagt nog niet om inloggen bij Cloudflare Access. De MCP-server weigert zonder inloggen toch alles." >&2
  echo "Controleer de hostnaam van de tunnel en de Access-applicatie (met Managed OAuth aan), en draai dit commando opnieuw." >&2
  exit 1
fi
if [[ -n "$VPS" ]]; then
  echo "De VPS hoort er nu bij. In Claude staat de connector er al; een gesprek dat al open was, kent de VPS pas na een nieuw bericht."
  echo "Alleen de VPS dichtzetten kan altijd met, op de VPS: sudo servertaken-poort uit"
  exit 0
fi
echo "Voeg nu in Claude de connector toe: Instellingen > Connectors > eigen connector, met https://$MCP_HOST/mcp"
echo "Alles dichtzetten kan altijd met: servertaken-poort uit"
