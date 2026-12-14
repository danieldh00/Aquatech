# 2026-12-14: Overname oude app progress error and broken sidebar logo

Found on the proef environment.

- **Beheer > Systeem > Overname oude app** showed "De voortgang kon niet worden geladen: De server gaf een onverwacht antwoord."
  Cause: a step without counts sent `"counts": []` (an empty PHP array encodes as a JSON list); the screen's schema
  (`z.record`) only accepts an object. `ShowTakeoverController` now always sends an object. Test:
  `TakeoverTest::test_a_step_without_counts_sends_an_empty_object_not_a_list`.
- **Logo top-left of the sidebar** was a broken image: `/app/logo-white.png`, `/app/logo-icon.png` and `/app/icon.svg`
  had no nginx location, fell through to the old app and came back as HTML. New location serves them from the SPA build;
  `ops/smoke-test.sh` checks they are images.
