---
titel: Een verkeerd tunneltoken wordt meteen herkend
---

## Nieuws
- [beheer] Het vaste commando op de VPS herkent een verkeerd token van de Cloudflare-tunnel en vraagt het opnieuw.

## Changelog
`deploy/vps/servertaken.sh`: taak 003 controleert of het token echt de gegevens van een tunnel bevat, haalt het ook uit het hele installatiecommando en vraagt het opnieuw na een verkeerde plak. Zolang de stack nooit gestart is, vraagt een volgende run het token opnieuw. Melding: TAK-0662.
