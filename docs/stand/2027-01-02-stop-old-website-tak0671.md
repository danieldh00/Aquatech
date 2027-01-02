# Stopping the old website containers works

Melding: TAK-0671

1. **What is there:** 0032 accepts the redirect of `/login` with and without the last slash; `website-kept.envsh` only falls back to memory when there is no volume.
2. **Found:** on the test address of the website. The test of 0032 used an address that the Hub never gives; it now uses the real one.
3. **Order of the move:** `docs/website-overzetten.md`.
