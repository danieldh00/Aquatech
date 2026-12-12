---
titel: Nieuwe stack: begrensde uitgang naar internet
---

## Changelog
- Nieuwe stack (`ops/`): service `uitgang` is de enige weg naar internet. `app`, `queue` en `scheduler` bereiken alleen Mollie, DPD, Microsoft Graph, PDOK en VIES, via TLS-doorgifte op SNI-naam met een vaste lijst (ADR 0059). Smoketest controleert de lijst en de uitgang.
