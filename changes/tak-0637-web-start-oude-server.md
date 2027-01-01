---
titel: Bijwerken lukt weer op elke server
---

## Changelog
The web image starts again on a server whose server files (`ops/compose.yaml`) are older than the image. Since the website in the Hub it needed the volume `/srv/kept`, so an update stopped and the previous version kept running. Without that volume it now uses an empty folder in `/tmp` (`ops/docker/web/website-kept.envsh`); the smoke test starts the image that way too. Melding: TAK-0637.
