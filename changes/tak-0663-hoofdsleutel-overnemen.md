---
titel: Hoofdsleutel en servercontrole op de VPS
---

## Changelog
- Servertaak 0021: `--sleutel-overnemen <andere stack>` neemt de hoofdsleutel van een andere stack op dezelfde server over en maakt de
  back-ups daarna opnieuw, met controle. `--sleutel-zetten` weigert een app-sleutel (Melding: TAK-0663).
- Servertaak 0025 (`aquatech-servertaken controle`) vindt de containers op dienst in plaats van op naam, dus ook na een update zonder
  onderbreking (Melding: TAK-0663).
