---
titel: Aanvragen van aquatechservice.nl in de Hub
bump: minor
---

## Nieuws
- [klanten.inzien] De Hub kan aanvragen van een andere website ontvangen, met adres en foto. Die staan dan bij Aanvragen > Aquatechservice, met de datum waarop de klant ze verstuurde.
- [beheer] Nieuw scherm Beheer > Koppelingen > Websites: maak hier per website het token waarmee die aanvragen doorstuurt.

## Changelog
Aanvragen of other sites (Melding: TAK-0622): `POST /api/site-inquiries/{site}` with a bearer token per site, once per key, with address and photo (migration 0686, table `inquiry_photos`, encrypted). `GET|POST /api/admin/inquiry-tokens/{site}` and `GET /api/inquiries/{id}/photo`.
