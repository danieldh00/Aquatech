# Backup and its copy in the status monitor (Melding: TAK-0579)

## What is there
- `/health` returns `back-up` and `back-up-kopie`, by the limits of Bewaking (`MonitoringChecks::serverBackups` and `backupCopies`), with the last
  moment in `detail`. The names are those of the owner's other site, so both monitors read the same.

## Choices
- Never `down`: the app itself works without a backup, and `down` would report the whole app as unreachable.
- Run on every call instead of read from the last round: they only read local files and settings.
- Own fixed sentences, not the message of Bewaking: that can hold file names.
- Warnings about the WAL archive do not count for `back-up`. Without Google Drive the server always has files "not on Drive".
- Google Drive counts the last dump that is really there, at most as old as a backup may be: Bewaking has no age limit for it.
- `back-up-kopie` is `degraded` until a copy succeeded, so the monitor stays degraded until servertaak 0026 is set up. On apps01
  that is so while Google Drive is not connected.

## For the owner
Nothing on the server. Visible after the release to the VPS.
