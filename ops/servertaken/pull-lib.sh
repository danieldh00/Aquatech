# Shared helpers for the tasks on the home Proxmox that talk to the app's backup pull API (ADR 0165): 0022 (restore
# test) and 0026 (copies to keep). Sourced after lib.sh and back-up-lib.sh with CONFIG_DIR, WORK_ROOT and KEY_FILE set,
# never executed.
# shellcheck shell=bash

# The pull API allows 60 calls a minute and answers 429 with Retry-After beyond that (a week of WAL is hundreds of
# files): wait and retry instead of failing (Melding: TAK-0329). API_RETRIES attempts per call, each wait capped.
API_RETRIES="${API_RETRIES:-20}"
API_WAIT_MAX_SEC="${API_WAIT_MAX_SEC:-90}"
CURL_MAX_SEC="${CURL_MAX_SEC:-3600}"
# A download never gets larger than this; 0026 sets it to the room there is.
CURL_MAX_BYTES="${CURL_MAX_BYTES:-1099511627776}"

BASE_URL=""
load_config() {
  BASE_URL="$(head -n1 "$CONFIG_DIR/url" 2>/dev/null | tr -d '[:space:]')"
  [[ "$BASE_URL" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || die "geen of ongeldig adres; draai eerst --instellen <https://host>"
  [ -s "$CONFIG_DIR/token" ] || die "geen token; draai eerst --instellen"
  [ -s "$KEY_FILE" ] || die "geen hoofdsleutel; draai eerst --sleutel-zetten"
  # The token goes to curl in a header file, never on the command line (ps).
  install -m 0600 /dev/null "$WORK_ROOT/.auth"
  printf 'Authorization: Bearer %s\n' "$(tr -d '[:space:]' <"$CONFIG_DIR/token")" >"$WORK_ROOT/.auth"
}
# One GET on the pull API. 0 = the file is in <output file>; 1 = any failure. A 429 (rate limit) waits for the
# Retry-After the app gives (default 20 s, capped) and tries again.
api_get() { # <path> <output file>
  local attempt code wait
  for (( attempt = 1; attempt <= API_RETRIES; attempt++ )); do
    code="$(curl -sS --proto =https --max-time "$CURL_MAX_SEC" --max-filesize "$CURL_MAX_BYTES" -H "@$WORK_ROOT/.auth" -D "$WORK_ROOT/.headers" -o "$2" \
      -w '%{http_code}' "$BASE_URL$1" 2>/dev/null)" || { rm -f "$2"; return 1; }
    case "$code" in
      200) return 0 ;;
      429)
        wait="$(tr -d '\r' <"$WORK_ROOT/.headers" 2>/dev/null | sed -n 's/^[Rr]etry-[Aa]fter: *\([0-9]\{1,4\}\)$/\1/p' | tail -n1)"
        wait="${wait:-20}"; (( wait <= API_WAIT_MAX_SEC )) || wait="$API_WAIT_MAX_SEC"
        sleep "$wait" ;;
      *) rm -f "$2"; return 1 ;;
    esac
  done
  rm -f "$2"; return 1
}
fetch_file() { # <name> <dir>: the file and its .hmac; both must be there
  [[ "$1" =~ ^[A-Za-z0-9.-]{1,80}$ ]] || return 1
  api_get "/api/backups/files/$1" "$2/$1" && api_get "/api/backups/files/$1.hmac" "$2/$1.hmac"
}
api_report() { # <path> <json>
  curl -fsS --proto =https --max-time 60 --retry 5 -H "@$WORK_ROOT/.auth" -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -X POST --data-binary "$2" -o /dev/null "$BASE_URL$1"
}
# One value from the API's JSON (flat keys only; no JSON is ever executed).
json_field() { grep -o "\"$2\":\(\"[^\"]*\"\|[0-9]\+\)" "$1" | head -n1 | sed 's/^[^:]*://; s/"//g'; }
