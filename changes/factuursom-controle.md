---
titel: Controle op de som van facturen per levering
---

## Changelog
Een bestelling op rekening die volledig is verzonden, krijgt een controle: de facturen per levering samen moeten gelijk zijn aan het besteltotaal. Bij een verschil komt er een waarschuwing in het log (`WebOrderInvoicer::checkSum`); er wordt niets automatisch aangepast. Melding: TAK-0045.
