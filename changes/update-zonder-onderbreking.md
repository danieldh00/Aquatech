---
titel: Updates zonder onderbreking
bump: minor
---

## Nieuws
- Een update van AquaTech Hub is niet meer te merken: de app en de webshop blijven gewoon bereikbaar terwijl de nieuwe versie wordt klaargezet.
- [systeem.inzien] Werkt een nieuwe versie niet goed, dan krijgt niemand haar te zien en draait de huidige versie door. Beheer > Systeem > Updates laat zien hoe lang de site bij de laatste update niet bereikbaar was; dat hoort 0 seconden te zijn.

## Changelog
- Servertaak 0002 start `app`, `ssr`, `web` en `uitgang` naast de draaiende versie en zet bezoekers in één stap over als de nieuwe werkt (ADR 0190, `ops/servertaken/switch-lib.sh`, `ops/switch-test.sh`).
- Lopende verzoeken worden afgemaakt (`process_control_timeout`, `stop_grace_period`), migraties wachten hooguit 5 seconden op een bezette tabel, en de stilstand wordt gemeten met echte verzoeken.
- Servertaken 046 (apps01) en 013 (VPS) zetten de serverbestanden één keer over. Melding: TAK-0624.
