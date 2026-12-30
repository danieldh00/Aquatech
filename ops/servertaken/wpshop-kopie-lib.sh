# Shared by the two sides of the copy of the WordPress shop at home (ADR 0189): 0024 on the VPS makes it, 0029 on the Proxmox VM keeps
# it. Sourced after lib.sh, never executed. Both sides derive the same key from the master key of the Hub, which they already have, so
# nobody has to carry a secret from one to the other. The master key itself is only read by --installeren.
# shellcheck shell=bash

KOPIE_STAMP_RE='[0-9]{8}T[0-9]{6}Z'
# gegevens = database dump and settings, vol = all files of the shop, deel = what changed in the files since the one before.
# shellcheck disable=SC2034 # used by 0029
KOPIE_NAME_RE="^shop-${KOPIE_STAMP_RE}-(gegevens|vol|deel)\\.enc\$"

# White space does not count, so a key that was typed over from the vault gives the same result.
kopie_derive() { { printf 'aquatech-wpshop-%s\n' "$1"; tr -d '[:space:]' <"$2"; } | sha256sum | cut -d' ' -f1; } # <purpose> <key file>
kopie_token() { kopie_derive token "$KOPIE_KEY"; }
kopie_encrypt() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KOPIE_KEY"; }
kopie_decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KOPIE_KEY" <"$1"; } # <file>

# The list names every file of the copy with its SHA-256 and size and ends with an HMAC over the lines before it. So one check
# covers all files, and nobody without the key can change, swap or leave out one.
kopie_sign() { # <list without the last line>
  local mac; mac="$(openssl dgst -sha256 -mac HMAC -macopt "hexkey:$(kopie_derive lijst "$KOPIE_KEY")" -r "$1" | cut -d' ' -f1)"
  [ "${#mac}" = 64 ] && printf 'hmac %s\n' "$mac" >>"$1"
}
kopie_check_list() { # <list>
  local plain="$1.zonder" ok=1
  head -n -1 "$1" >"$plain" && kopie_sign "$plain" && cmp -s "$plain" "$1" && [[ "$(head -n 1 "$1")" =~ ^shop-kopie\ 1\ ${KOPIE_STAMP_RE}$ ]] && ok=0
  rm -f "$plain"
  return "$ok"
}
kopie_list_stamp() { head -n 1 "$1" | cut -d' ' -f3; }
kopie_list_files() { grep -E '^[0-9a-f]{64} [0-9]+ shop-' "$1" || true; } # <sha256> <size> <name> per line
