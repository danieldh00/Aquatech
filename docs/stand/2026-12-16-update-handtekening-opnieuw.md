# Updatecontrole: handtekening opnieuw proberen

1. **Wat er staat:** servertaak 0002 probeert een mislukte handtekeningcontrole (`cosign verify`) tot 3 keer, 20 s ertussen. De melding "handtekening van …:master niet bevestigd" in Beheer > Systeem > Updates kwam af en toe voor.
2. **Oorzaak:** `images.yml` (job `publiceren`) pusht de tag `master` van de app-image vóór het bouwen van de web-image en ondertekent pas daarna. Een controle in dat venster (enkele minuten) ziet een tag zonder handtekening. Daarnaast faalt `cosign verify` soms op een tijdelijke netwerkfout.
3. **Wat nog niet:** de echte oplossing aan de bron (eerst ondertekenen, dan pas `master` taggen) zit in een aparte PR op `.github/workflows/images.yml`, omdat de eigenaar workflow-PR's zelf merget.
4. **Handwerk voor de eigenaar:** geen; de timer gebruikt de nieuwe versie van het script vanzelf.
