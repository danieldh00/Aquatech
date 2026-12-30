---
titel: Beheer van de WordPress-shop sneller
---

## Changelog
- PHP in de WordPress-shop op de VPS krijgt meer ruimte voor vertaalde code: OPcache van 192 naar 320 MB, de buffer voor teksten van 16 naar 48 MB (`ops/wpshop/wordpress/php.ini`). Hij zat vol, waardoor wp-admin bij elke klik een deel van de plugins opnieuw vertaalde. De geheugengrens van de container blijft gelijk; er werken nu 4 processen tegelijk in plaats van 6 (vanaf 8 GB 8 in plaats van 12), zodat het geheugen ook op het drukste moment past en een bezoeker geen fout 502 krijgt. Gaat in met servertaak 0024 (Melding: TAK-0587).
