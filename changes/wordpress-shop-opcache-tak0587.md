---
titel: Beheer van de WordPress-shop sneller
---

## Changelog
- PHP in de WordPress-shop op de VPS krijgt meer ruimte voor vertaalde code: OPcache van 192 naar 320 MB, de buffer voor teksten van 16 naar 48 MB (`ops/wpshop/wordpress/php.ini`). Hij zat vol, waardoor wp-admin bij elke klik een deel van de plugins opnieuw vertaalde. De geheugengrens van de container blijft gelijk. Gaat in met servertaak 0024 (Melding: TAK-0587).
