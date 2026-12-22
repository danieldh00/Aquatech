# Release the approved oldest part of develop (Melding: TAK-0375, ADR 0169 point 9)

1. **Done:** the gate looks for the newest commit of `develop` up to which every melding is approved and releases that part.
2. **Checked:** dry run on the real `develop` of 2026-12-22: 8 of 15 changes ready, the rest waits for the tester.
3. **Next:** the first release holds workflow files, so the owner merges that release PR.
