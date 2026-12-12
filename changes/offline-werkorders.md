---
titel: Uren en materiaal boeken zonder verbinding
---

## Nieuws
- [werkorders] Geen bereik op de klus? Geboekte uren en materiaal wachten op de telefoon en gaan vanzelf mee zodra er weer verbinding is. Een werkorder die je eerder opende blijft leesbaar.
- [werkorders] Nieuwe foto's zijn standaard alleen intern; vink *Klant ziet* aan om een foto met de klant te delen.

## Changelog
- SPA: offline wachtrij voor `POST …/hours` en `…/materials` in `localStorage` (zelfde `client_id`), offline kopie van werkorders en Vandaag, gewist bij uitloggen. ADR 0082.
- Reviewpunten PR 705: afspraaklink en -mail alleen bij open/gepland (409 `closed`), `share.url` alleen met recht `planning`, `AppointmentMail` `ShouldBeEncrypted`, `customer_visible` standaard uit, `thumb` verplicht, fotolimiet onder `lockForUpdate`, eigen limiet voor foto lezen (600/min).
