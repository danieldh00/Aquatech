# Stand 2026-12-17: pushmeldingen in de mobiele app

- **Web Push zonder dependency** (ADR 0153): versleuteling (RFC 8291) en VAPID op PHP openssl in `backend/app/Domains/Push/`; unittest met de testvector van RFC 8291.
- **Opt-in per gebruiker en per soort**, stille uren 21:00-07:00; elke soort is een module-onderdeel onder Mobiele app en volgt ook het onderdeel en recht waar het over gaat.
- **Triggers**: werkorder ingepland/verzet (niet naar wie het zelf deed), nieuwe melding, Aandacht nodig (elke 5 minuten, eerste ronde alleen onthouden).
- Endpoint alleen https:443 bij bekende pushdiensten (geen SSRF); sleutels en endpoints versleuteld opgeslagen.
- TAK-0147: Inkooporder/Artikel/Gesprek in deel-8-stijl, guard bij werkbon-stap, `Idempotency-Key` op offerte en notitie.
- Open: iPhone alleen vanaf beginscherm; geen push bij een nieuwe offerte-akkoord (niet gevraagd).
