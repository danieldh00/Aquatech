# Shared by 0031 and 0032: the website aquatechservice.nl in its own containers. Sourced after lib.sh and use_stack, not executed.
# shellcheck shell=bash

SITE_DIR="${SITE_DIR:-/opt/aquatechservice-site}"
SITE_PROJECT=aquatechservice-site

# The newest running container of a service of the website; during an update there can be two.
site_container() { # <service>
  docker ps -q --filter "label=com.docker.compose.project=$SITE_PROJECT" --filter "label=com.docker.compose.service=$1" \
    --filter label=com.docker.compose.oneoff=False 2>/dev/null | head -n1
}

# The host name of the website on this server, from its own settings.
site_host() {
  local host
  [ -f "$SITE_DIR/.env" ] || die "de website staat niet op deze server ($SITE_DIR)"
  host="$(env_get APP_URL "$SITE_DIR/.env")"; host="${host#*://}"; host="${host%%/*}"
  [[ "$host" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$ ]] || die "geen geldig adres (APP_URL) in $SITE_DIR/.env"
  printf '%s' "${host#www.}"
}
# All names on which visitors can come: the real site has www too.
site_names() {
  local host
  host="$(site_host)"
  if [ "$host" = aquatechservice.nl ]; then printf '%s www.%s' "$host" "$host"; else printf '%s' "$host"; fi
}

# Do visitors of this name already come out at this Hub? /login of the website only sends people to this Hub when this Hub answers.
# 0 = yes, 1 = no, 2 = unknown: no usable answer (timeout, DNS, an error of the tunnel or Cloudflare).
leads_to_hub() { # <name>
  local hub answer target
  hub="$(env_get APP_URL "$STACK_DIR/.env")"
  answer="$(curl -s -m 20 -o /dev/null -w '%{http_code} %{redirect_url}' "https://$1/login")" || return 2
  [[ "$answer" =~ ^[23] ]] && [ -n "$hub" ] || return 2
  target="${answer#* }"
  # Laravel leaves the slash at the end of a redirect out.
  [ "${target%/}" = "${hub%/}/app" ]
}

set_website_hosts() { # <names>: one line of .env, rights and owner stay as they are
  local tmp
  tmp="$(mktemp "$STACK_DIR/.env.XXXXXX")"
  { grep -v '^WEBSITE_HOSTS=' "$STACK_DIR/.env" || true; printf 'WEBSITE_HOSTS="%s"\n' "$1"; } >"$tmp"
  chmod --reference="$STACK_DIR/.env" "$tmp"; chown --reference="$STACK_DIR/.env" "$tmp"
  mv -f "$tmp" "$STACK_DIR/.env"
}

# For every page of the sitemap (except /login, which goes to the Hub there) a line `<path> <sum>` over its title, description, canonical address, headings and images, asked inside a
# web container as a visitor would. The names of built files differ between the two, so the whole page cannot be compared. Of an image
# only the file name and the alt text count: the import writes the attributes of a text in an order of its own,
# and writes alt="" where there was none.
page_sums() { # <web container> <host>
  # shellcheck disable=SC2016 # runs in the container
  docker exec "$1" sh -c 'get() { wget -qO - -T 30 --header "Host: $1" --header "X-Forwarded-Proto: https" "http://127.0.0.1:8080$2"; }
    get "$1" /sitemap.xml | grep -o "<loc>[^<]*" | sed "s#<loc>[a-z]*://[^/]*##; s/&amp;/\&/g" | grep -vx /login | sort -u | while read -r path; do
      page="$(get "$1" "${path:-/}" | tr "\n" " ")"
      [ -n "$page" ] || { echo "${path:-/} geen-antwoord"; continue; }
      printf "%s %s\n" "${path:-/}" "$(printf "%s" "$page" | grep -oE "<title[^>]*>[^<]*|<meta[^>]*name=\"description\"[^>]*>|<link[^>]*rel=\"canonical\"[^>]*>|<h[1-3][^>]*>[^<]*|<img[^>]*>" | sed "/^<img/s# alt=\"\"##; s#^<img\(.*\) alt=\"\([^\"]*\)\"#<img alt=\"\2\"\1#; s#^\(<img alt=\"[^\"]*\"\|<img\).* src=\"\([^\"]*/\)\{0,1\}\([^\"/]*\)\".*#\1 \3#; s/^<\(h[1-3]\|title\)[^>]*>/<\1>/" | sha256sum | cut -c1-16)"
    done' sh "$2" </dev/null 2>/dev/null
}

compare_pages() { # <host>
  local old new differ count
  old="$(page_sums "$(site_container web)" "$1")" || true
  new="$(page_sums "$(compose ps -q hub-edge | head -n1)" "$1")" || true
  count="$(grep -c . <<<"$old" || true)"
  [ "$count" -gt 0 ] || { log "de website geeft geen pagina's; niets te vergelijken"; return 1; }
  ! grep -q 'geen-antwoord$' <<<"$old" || { log "de huidige website geeft niet op elke pagina antwoord; probeer het zo opnieuw"; return 1; }
  differ="$(comm -3 <(sort <<<"$old") <(sort <<<"$new") | tr -d '\t' | cut -d' ' -f1 | sort -u)"
  if [ -n "$differ" ]; then
    log "$(grep -c . <<<"$differ") van de $count pagina's zijn in de Hub anders of ontbreken:"
    head -n 20 <<<"$differ" | sed 's/^/  /'
    return 1
  fi
  log "$count pagina's vergeleken: titel, omschrijving, koppen en afbeeldingen zijn gelijk"
}
