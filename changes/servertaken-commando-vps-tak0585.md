---
titel: Servertaken-commando op de VPS blijft vanzelf actueel
---

## Nieuws
- [beheer] De waarschuwing over de serverbestanden in Bewaking noemt nu het volledige commando voor de VPS, met sudo.

## Changelog
- `deploy/vps/servertaken.sh` haalt eerst zijn nieuwste versie op en controleert daarna pas de actie. Een ouder geïnstalleerd commando weigerde daardoor `bijwerken`. De opgehaalde versie vervangt voortaan ook het geïnstalleerde commando, behalve bij `status` en `controle` (Melding: TAK-0585).
