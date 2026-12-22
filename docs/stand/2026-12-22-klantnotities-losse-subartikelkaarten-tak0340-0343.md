# Klantnotities en losse subartikelkaarten (TAK-0340, TAK-0343)

## Wat er staat
- TAK-0340: met een actief specificatiefilter is elk passend subartikel een eigen, gewone productkaart; zonder filter blijft de gegroepeerde kaart met keuzelijst. Telling, paginering en sortering tellen kaarten.
- TAK-0343: klantnotities (optie A). PWA-formulier met spraak (browser SpeechRecognition) en typen, push naar de collega bij "Voor", banner, badge en kaart op de klantkaart, Klanten > Notities, menuteller, modulevak, instelling, AVG-bron.

## Wat nog niet
- Geen AI-transcriptie (bewust, geen betaalde dienst).
- phpstan draaide lokaal niet (sandbox); CI doet dat.

## Keuzes van de bouwer
- Migratienummer 0652 kan bij de merge hernummerd worden.
- Fixture `winkelmodellen-zoeken.json`: 3 gevallen opnieuw uit PHP gegenereerd (gedrag bewust gewijzigd door TAK-0340).

## Handwerk voor de eigenaar
- Kies in Beheer > Instellingen > Mobiele app de standaard collega voor klantnotities (de id van die collega is niet vooraf bekend).
