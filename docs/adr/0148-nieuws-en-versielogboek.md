# ADR 0148: News posts and the version log in the new app

Status: accepted (2026-12-14)

## Context
The old page Nieuws had two parts: messages from the organisation and the version log "Wat is nieuw in de app"
(`hub/frontend/nieuws/releases.js`, written by the release workflow from `changes/*.md`, items with `for: [rights]`).
The new screen only had the messages, and nothing was put into it: the import command existed but was not run at the
first start, and the log had no home. A build of the new stack is `0.0.0-<commit>`, so there was no version number.

## Decision
- The release notes file stays the source (the release workflow keeps writing it; it is the only thing read from
  `hub/`). `ops/docker/app/Dockerfile` copies it into the image; `php artisan nieuws:versies-bijwerken` reads it with
  Node (already in the image) and upserts `release_notes` (migration 0072, key tenant + version, `ordering` for a numeric
  sort). Every entry is checked first; a bad file changes nothing. The scheduler runs it hourly and the `migrate`
  container once at start. A merged PR rebuilds the image, so a new version shows up without anybody doing something.
- `GET /api/news` returns `releases` (only the items the reader's rights allow, versions without such an item left out)
  and `seen_release`. Opening the page stores the newest version in `news_reads.seen_release` (migration 0073).
  `unread` (page and sidebar badge) counts new messages plus new versions with the old rules.
- `import:nieuws --auto` joins the first-start take-over (after the settings and staff accounts): messages, last visit
  and the old preference `seenRelease`; step `nieuws` in Beheer.
- Mijn profiel shows the newest version of the log plus the build ("1.77.8 (build 1a2b3c4)") while the app carries
  `0.0.0-<commit>`.

## When `hub/` goes
The Dockerfile copies `hub/frontend/nieuws/releases.js`. When the old folder is removed, move the file (and the
release workflow's output path) to `backend/resources/releases/` and drop the `COPY` line, or the image build fails.
