---
titel: Pushmeldingen in de mobiele app
---

## Nieuws
- [werkorders] De mobiele app kan nu pushmeldingen sturen: als een werkorder voor jou wordt ingepland of verzet, en bij een nieuwe melding. Zet het aan op het startscherm of via je naam > Meldingen. Per soort uit te zetten, met stille uren van 21:00 tot 07:00.
- [voorraad] Pushmelding bij nieuwe punten onder Aandacht nodig van inkooporders.
- [beheer] Beheer > Modules > Mobiele app heeft schakelaars voor pushmeldingen, per soort.
- [voorraad] De schermen Inkooporder, Artikel en Gesprek vastleggen in de mobiele app hebben dezelfde nette kaarten als de andere app-schermen.

## Changelog
- Web Push in de mobiele app (Melding: TAK-0146, ADR 0153): eigen RFC 8291/VAPID-versleuteling op PHP openssl (geen nieuwe dependency), tabel `push_subscriptions` (migratie 0638, versleuteld), routes `/api/push`, module-onderdelen `pwa-push`, `pwa-push-werkorders`, `pwa-push-aandacht`, `pwa-push-meldingen`, job `SendWebPush` (versleuteld in de wachtrij), triggers bij inplannen/verzetten van een werkorder, een nieuwe melding en elke 5 minuten Aandacht nodig. Scherm `/pwa/meldingen`, service worker toont meldingen.
- Mobiele app (Melding: TAK-0147): Inkooporder, Artikel en Gesprek in de stijl van deel 8; werkbon-stap kan na wisselen van werkbon niet meer op de verkeerde werkbon landen; Snelle offerte en Notities sturen een `Idempotency-Key` (dubbel tikken of opnieuw proberen slaat niet twee keer op).
