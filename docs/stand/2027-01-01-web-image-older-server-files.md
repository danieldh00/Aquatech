# Web image starts with older server files (Melding: TAK-0637)

- Problem: the test environment took no update after PR 1397. The new web image wrote to `/srv/kept` at its start. That volume is only in the
  new `compose.yaml`, which reaches a server with a server task, later than the image. The root of the container is read-only, so it stopped, and
  servertaak 0002 kept the previous version running, as it should.
- Done: `website-kept.envsh` chooses the folder: the volume, or an empty one in `/tmp`. Such a server does not show the website yet, so nothing is lost.
- Tested: `ops/switch-test.sh` of the commit before the website (3c173f4) fails with the image of develop and passes with this one. New check in
  `ops/smoke-test.sh`: the web image also starts without the volume and the names of the website.
- Server task 047 is still needed to show the website from the Hub.
- Release: this change also names TAK-0635, so the release gate never makes a release that has PR 1397 without this fix.
