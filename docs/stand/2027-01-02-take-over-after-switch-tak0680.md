# Take-over of the website after the switch (Melding: TAK-0680)

- Server task 0031 refuses `--overnemen` once the public address of the website leads to this Hub: the old figures would replace the visits the Hub counted. The check moved from 0032 to `website-lib.sh` and is shared.
- `--aanvragen` and `--vergelijken` still work after the switch.
- Test: `ops/servertaken/tests/0031-0032.test.sh`, fails without the check.
