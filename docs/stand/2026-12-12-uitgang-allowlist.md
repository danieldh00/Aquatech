# Stand 2026-12-12: begrensde uitgang voor de nieuwe stack

- Gedaan: inventaris van alle uitgaande aanroepen van de nieuwe app (ADR 0059, aanvulling *Uitgaand netwerk*). Nieuwe service `uitgang` in `ops/compose.yaml` (nginx-image van `web`, config `ops/docker/web/egress.conf`): TLS-doorgifte op SNI-naam naar zeven toegestane hosts. `app`, `queue` en `scheduler` hebben geen eigen uitgang meer, alleen het interne netwerk `uitgang`.
- Controle: `ops/smoke-test.sh` vergelijkt de lijst in `egress.conf` met de aliassen en met de hosts in `backend/app`, en test in CI de uitgang vanuit `app` en `queue`.
- Volgt: na de overstap één betaling, DPD-testlabel, adres en testmail controleren (staat in `docs/omzetting/cutover.md`).
