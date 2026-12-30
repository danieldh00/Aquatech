---
titel: Zien of de sleutels voor herstel kloppen
---

## Nieuws
- [systeem.inzien] Bij Beheer > Systeem > Back-ups staat nu bij elke sleutel voor herstel of de Proxmox dezelfde heeft. Is dat niet zo, dan waarschuwt Bewaking.

## Changelog
- Servertaak 0026 meldt bij elke ronde de vingerafdrukken van de hoofdsleutel en de app-sleutel (nooit de sleutels zelf). De kaart "Sleutels voor herstel" vergelijkt ze met die van de server, en de nieuwe controle `sleutels-thuis` waarschuwt bij een verschil. `0022 --app-sleutel-zetten` weigert een verkeerd geplakte waarde met de reden, bijvoorbeeld een vingerafdruk of een sleutel zonder `base64:` (Melding: TAK-0581).
