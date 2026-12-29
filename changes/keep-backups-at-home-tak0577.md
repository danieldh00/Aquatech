---
titel: Kopie van de back-ups op de Proxmox
---

## Nieuws
- [systeem.inzien] De back-ups van de server worden elk uur ook op de Proxmox bewaard. Bij Beheer > Systeem > Back-ups zie je of dat lukt, en Bewaking waarschuwt als er een dag geen goede kopie is gemaakt.

## Changelog
- Servertaak 0026 haalt op de VM van de hersteltest elk uur nieuwe back-ups op via de pull-API, controleert ze met de hoofdsleutel en bewaart ze: dumps 30 dagen, volledige back-ups met WAL 14 dagen (ADR 0184, Melding: TAK-0577).
- `POST /api/backups/copy-result`, kaart "Kopie op de Proxmox" en Bewaking-controle `kopie-thuis`.
