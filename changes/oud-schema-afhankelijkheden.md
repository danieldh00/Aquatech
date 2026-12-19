---
titel: Servertaak oud schema verwijderen: controle op afhankelijkheden hersteld
---

## Changelog
- Servertaak `0014-oud-schema-verwijderen.sh` (Melding: TAK-0205): kolomdefaults, triggers, policies en regels hebben geen eigen schema; de controle zag ze daardoor als "buiten schema aquatech" en stopte ten onrechte. Nu telt het schema van hun tabel. Getest tegen een echte PostgreSQL (zonder afhankelijkheden: leeg; met view, default, foreign key en trigger in `hub`: gevonden).
