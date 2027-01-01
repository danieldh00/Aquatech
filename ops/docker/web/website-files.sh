#!/bin/sh
# Runs before nginx starts (/docker-entrypoint.d/). A page of the website from just before an update still asks for the built files of
# that version, so those stay for 30 days on the volume /srv/kept (ADR 0196).
set -eu

# Without the volume there is only memory to keep them in (website-kept.envsh).
[ "$WEBSITE_KEPT" = /srv/kept ] || exit 0
kept=/srv/kept/build
cd /srv/website/build
find . -type f | while read -r file; do
  mkdir -p "$kept/$(dirname "$file")"
  # Under another name first: the web container of the previous version may be reading here.
  if cmp -s "$file" "$kept/$file"; then touch "$kept/$file"; else cp "$file" "$kept/.new" && mv -f "$kept/.new" "$kept/$file"; fi
done || echo 'website-files: could not keep the built files' >&2
find "$kept" -type f -mtime +30 -delete || true
# Uploads and answers of a web container that was killed; nginx removes the others itself.
find /srv/kept/upload /srv/kept/answer -type f -mmin +60 -delete || true
