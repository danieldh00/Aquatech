# Stand 2026-12-12: fundament na golf 1

- **PHP 8.5 in de cloudsessie** (`scripts/php85-installeren.sh`): PHP 8.5 uit php-src gebouwd en als archief bewaard in
  de projectbestanden (`tools/php-8.5.9-linux-x86_64.tar.gz`), `vendor/` per `composer.lock` als archief in delen van
  40 MB (de projectbestanden weigeren grotere bestanden). Twee omwegen voor de proxy (zipballs van api.github.com geven
  403): phpstan/phpstan (alleen een dist) wordt uit git gezipt in de downloadcache van Composer, en een vastgelegde commit
  die niet in de git-spiegel zit (phpunit 13.5.1) wordt los opgehaald. De hook `session-start-nieuw.sh` draait het script
  als de archieven er zijn (ongeveer 20 seconden). Lokaal groen: PHPStan level max en alle backend-tests.
  Valkuil: apt kan PostgreSQL-pakketten mee bijwerken; een draaiende server geeft dan "undefined symbol" op plpgsql. Het
  script herstart de cluster na apt.
- **Bearer-kop**: `Authorization: Bearer` op een `auth:sanctum`-route gaf 500 (Sanctum zocht in de niet-bestaande tabel
  `personal_access_tokens`). Sanctum leest geen API-tokens meer (`AppServiceProvider`): de SPA gebruikt alleen de
  sessiecookie, de AI-koppeling heeft eigen tokens. Nu 401.
- **LazySchema** probeert na een mislukte laadpoging (chunk offline) bij het volgende verzoek opnieuw.
- Open: binding `PaymentGateway` naar Mollie zodra de webshopbestellingen (PR 671) op master staan.
