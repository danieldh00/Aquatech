#!/usr/bin/env bash
# Servertaak 0025 — is this server ready to go live? One green or red line per point (Melding: TAK-0539).
# Doel:      everything that must be right on go-live day and after every server change, in one list: address and channel,
#            the way out, mail, test data, tunnel, containers, server files, WAL archive, base backup on Google Drive,
#            restore test, old order documents, free disk and memory, and the fingerprints of both keys. Changes nothing.
# Gebruik:   sudo ops/servertaken/0025-livegang-controle.sh <stack>
#            On the VPS: aquatech-servertaken controle
# Vereist:   root; a stack with its own database (DB_MODE=eigen) made by servertaak 0001.
# Duur:      seconds.
# Idempotent: yes, read only. Exit 0 = everything green, 1 = at least one red line.
# Terugdraaien: not needed.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker sha256sum
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = eigen ] || die "alleen voor een losse server met een eigen database (DB_MODE=eigen)"
source "$(dirname "$0")/back-up-lib.sh"
source "$(dirname "$0")/switch-lib.sh"

MIN_DISK_GB="${MIN_DISK_GB:-12}"            # updates stop under 8 GB; the same margin as Bewaking
MIN_MEMORY_MB="${MIN_MEMORY_MB:-400}"
MAX_WAL_MINUTES="${MAX_WAL_MINUTES:-60}"
MAX_BASE_DAYS="${MAX_BASE_DAYS:-9}"
MAX_TEST_DAYS="${MAX_TEST_DAYS:-9}"

RED=0
green() { printf '  [ OK ] %s\n' "$*"; }
red() { RED=$((RED + 1)); printf '  [FOUT] %s\n' "$*"; }
setting() { env_get "$1" "$STACK_DIR/.env"; }
# Whole minutes since an ISO moment; empty when it is none.
minutes_since() {
  local epoch
  [[ "$1" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9:]+Z$ ]] && epoch="$(date -d "$1" +%s 2>/dev/null)" || return 0
  echo $(( ( $(date +%s) - epoch ) / 60 ))
}
days_ago() { if [ "$1" = 0 ]; then printf vandaag; elif [ "$1" = 1 ]; then printf gisteren; else printf '%s dagen geleden' "$1"; fi; }

printf 'Controle voor livegang van %s\n' "$STACK"

# ---------- settings ----------
address="$(setting APP_URL)"; channel="$(setting IMAGE_CHANNEL)"
if [[ "$channel" =~ ^(master|stable)$ ]]; then green "versies: kanaal $channel"
else red "versies: kanaal ${channel:-onbekend}, dat is ongetest ontwikkelwerk; zet IMAGE_CHANNEL=master in .env"; fi
if [[ ! "$address" =~ ^https:// ]]; then red "adres: ${address:-ontbreekt} is geen https-adres (APP_URL in .env)"
elif [[ "$address" =~ ^https://(develop|test|staging)[.-] ]]; then red "adres: $address is nog het testadres (APP_URL en APP_DOMAIN in .env)"
else green "adres: $address"; fi
if [ "$(setting EGRESS)" = dicht ]; then red "uitgang: dicht, dus geen betalingen, mail en koppelingen; zet EGRESS=open in .env"
elif [ "$(setting EGRESS)" = test ]; then red "uitgang: teststand, dus geen echte betalingen, geen echte koppelingen en geen automatische mail; zet EGRESS=open in .env"
else green "uitgang: open voor de toegestane diensten"; fi
if [ "$(setting MAIL_SETTINGS_WIN)" = false ]; then red "mail: de mailinstellingen uit de app tellen niet mee; haal MAIL_SETTINGS_WIN=false uit .env"
elif [ -n "$(setting MAIL_ALWAYS_TO)" ]; then red "mail: alles gaat naar één testadres; maak MAIL_ALWAYS_TO leeg in .env"
else green "mail: de instellingen uit de app gelden"; fi
if [ "$(setting TESTDATA)" = aan ]; then red "testdata: staat aan; zet TESTDATA=uit in .env"; else green "testdata: uit"; fi

# ---------- what runs ----------
expected="db app queue scheduler ssr web"
if [ "$(setting INGRESS)" = cloudflared ]; then expected+=" tunnel"; else red "tunnel: deze stack heeft geen eigen tunnel (INGRESS in .env)"; fi
[ ! -f "$EDGE_DIR/slot" ] || expected+=" hub-edge"
broken=""; live="$(live_slot)"
# Found by service, not by name: an update starts new containers next to the old ones, so their number changes. Of app, ssr
# and web only the set that serves the visitors counts.
for service in $expected; do
  works=false
  for id in $(containers "$service"); do
    if [[ "$service" =~ ^(app|ssr|web)$ ]] && [ "$(slot_of "$id")" != "$live" ]; then continue; fi
    state="$(docker inspect -f '{{.State.Status}} {{if .State.Health}}{{.State.Health.Status}}{{else}}healthy{{end}}' "$id" 2>/dev/null || true)"
    [ "$state" != "running healthy" ] || works=true
  done
  [ "$works" = true ] || broken+=" $service"
done
if [ -z "$broken" ]; then green "onderdelen: draaien allemaal gezond ($expected)"; else red "onderdelen: niet gezond:$broken"; fi
case "$(json_value "$STATUS_DIR/status.json" opsBehind)" in
  false) green "serverbestanden: horen bij de app" ;;
  true) red "serverbestanden: ouder dan de app; draai sudo aquatech-servertaken bijwerken" ;;
  *) red "serverbestanden: niet te bepalen of ze bij de app horen; draai sudo aquatech-servertaken bijwerken" ;;
esac

# ---------- backups ----------
wal="$STATUS_DIR/wal.json"
checked="$(minutes_since "$(json_value "$wal" checked_at)")"; shipped="$(minutes_since "$(json_value "$wal" newest_shipped_at)")"
error="$(json_value "$wal" error)"
if [ "$(json_value "$wal" archive_mode)" != on ]; then red "WAL-archief: staat niet aan (taak 0021 --installeren)"
elif [ -n "$error" ]; then red "WAL-archief: $error"
elif [ -z "$checked" ] || (( checked > 30 )); then red "WAL-archief: de taak draait niet meer (laatste keer ${checked:-?} minuten geleden)"
elif [ -z "$shipped" ] || (( shipped > MAX_WAL_MINUTES )); then red "WAL-archief: laatste bestand is ${shipped:-?} minuten oud"
else green "WAL-archief: laatste bestand $shipped minuten oud"; fi

base="$(drive_copied | grep -E "$BASE_OUT_RE" | tail -n1)"
if [ -z "$base" ]; then red "basisback-up: nog geen op Google Drive"
else
  days=$(( ( $(date +%s) - $(TZ=Europe/Amsterdam date -d "${base:5:4}-${base:9:2}-${base:11:2}" +%s) ) / 86400 ))
  if (( days > MAX_BASE_DAYS )); then red "basisback-up: de nieuwste op Google Drive is $days dagen oud"; else green "basisback-up: op Google Drive, gemaakt $(days_ago "$days")"; fi
fi

# The newest run per kind, as the restore test at home reported it to the app: kind|state|finished|app key proven.
runs="$(prod_psql -c "SELECT DISTINCT ON (run->>'kind') run->>'kind', run->>'state', run->>'finished_at',
    EXISTS (SELECT 1 FROM jsonb_array_elements(run->'checks') item WHERE item->>'name' LIKE '%app-sleutel uit de kluis%' AND (item->>'ok')::boolean)
  FROM \"$SCHEMA\".settings, jsonb_array_elements(value->'runs') run WHERE key = 'backupRestoreTestRemote'
  ORDER BY run->>'kind', run->>'started_at' DESC" 2>/dev/null </dev/null || true)"
proven=f
for kind in dump keten; do
  title="hersteltest van de nachtelijke dump"; [ "$kind" = dump ] || title="hersteltest tot op de minuut"
  IFS='|' read -r _ state finished key_ok <<<"$(grep "^$kind|" <<<"$runs")"
  age="$(minutes_since "$finished")"
  [ "$kind" != dump ] || proven="$key_ok"
  if [ -z "$state" ]; then red "$title: nog nooit gedaan (servertaak 0022 op de Proxmox)"
  elif [[ ! "$state" =~ ^(geslaagd|waarschuwing)$ ]]; then red "$title: $state"
  elif [ -z "$age" ] || (( age > MAX_TEST_DAYS * 1440 )); then red "$title: de laatste is ouder dan $MAX_TEST_DAYS dagen"
  else green "$title: $state, $(days_ago $(( age / 1440 )))"; fi
done

# ---------- old order documents ----------
# Every row of the old table must have its identical copy in stock_files before that table may go (TAK-0686). Counts and order
# numbers only. Asked as the superuser, so row-level security hides nothing; an answer that is no count is red.
if [ "$(prod_psql -c "SELECT to_regclass('\"$SCHEMA\".purchase_order_documents') IS NULL" 2>/dev/null </dev/null || true)" != t ]; then
  copied="$(prod_psql -c "SELECT count(*), count(*) FILTER (WHERE ok), left(coalesce(string_agg(number, ', ' ORDER BY number) FILTER (WHERE NOT ok), ''), 300)
    FROM (SELECT coalesce(o.number, d.order_id::text) AS number, EXISTS (SELECT 1 FROM \"$SCHEMA\".stock_files f
        WHERE f.tenant_id = d.tenant_id AND f.order_id = d.order_id AND f.block = 'inkoop' AND f.size = d.size
          AND f.content_hash = d.content_hash AND f.data = d.data) AS ok
      FROM \"$SCHEMA\".purchase_order_documents d LEFT JOIN \"$SCHEMA\".purchase_orders o ON o.id = d.order_id) rows" 2>/dev/null </dev/null || true)"
  IFS='|' read -r total there orders <<<"$copied"
  if [[ ! "$total|$there" =~ ^[0-9]+\|[0-9]+$ ]]; then red "oude orderbestanden: niet te tellen"
  elif [ "$total" != "$there" ]; then red "oude orderbestanden: $there van $total overgezet, zonder kopie bij $orders"
  else green "oude orderbestanden: $there van $total overgezet"; fi
fi

# ---------- room ----------
disk="$(disk_free_gb)"; memory="$(free_memory_mb)"
if [[ "$disk" =~ ^[0-9]+$ ]] && (( disk >= MIN_DISK_GB )); then green "schijf: $disk GB vrij"; else red "schijf: ${disk:-?} GB vrij, minstens $MIN_DISK_GB GB nodig"; fi
if [[ "$memory" =~ ^[0-9]+$ ]] && (( memory >= MIN_MEMORY_MB )); then green "geheugen: $memory MB vrij"; else red "geheugen: ${memory:-?} MB vrij, minstens $MIN_MEMORY_MB MB nodig"; fi

# ---------- keys ----------
if [ -s "$KEY_FILE" ]; then green "hoofdsleutel: vingerafdruk $(key_fingerprint), vergelijk hem met de kluis"; else red "hoofdsleutel: ontbreekt"; fi
if [ ! -s "$STACK_DIR/secrets/app_key" ]; then red "app-sleutel: ontbreekt"
elif [ "$proven" = t ]; then green "app-sleutel: vingerafdruk $(app_key_fingerprint), de kopie uit de kluis is bewezen goed"
else red "app-sleutel: vingerafdruk $(app_key_fingerprint), de kopie uit de kluis is nog niet getest (0022 --app-sleutel-zetten op de Proxmox)"; fi

if (( RED == 0 )); then echo "Alles is groen: deze server is klaar voor livegang."; exit 0; fi
if (( RED == 1 )); then echo "Er staat nog 1 punt open."; else echo "Er staan nog $RED punten open."; fi
exit 1
