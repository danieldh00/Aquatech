---
titel: Oude website netjes stoppen na de overgang
---

## Changelog
Server task 0032 refused to stop the old containers of the website, because Laravel leaves the slash at the end of the redirect of `/login` out; it now accepts both. The web container stops with a message when the volume `/srv/kept` is there but cannot be written, instead of keeping uploads in memory; a server without that volume still starts. Melding: TAK-0671.
