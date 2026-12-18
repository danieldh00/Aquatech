# Verpakkingen opnieuw overnemen (Melding: TAK-0089)

1. **Wat er staat:** live toonde de shop op 171 kaarten in 40 categorieën nergens de keuzelijst Verpakking, terwijl de code werkt (PR 898 test). Oorzaak: de eerste artikelimport liet verpakkingen met een code langer dan 10 tekens vallen (`packagings_dropped`). Bij de volgende start herhaalt `artikelen:import-oud --auto` eenmalig alleen de verpakkingen (`LegacyArticleImporter::runPackagings`), als de opgeslagen telling `packagings_dropped` > 0 had; daarna staat `packagings_retried_at` in `articlesImport`.
2. **Wat nog niet:** niet lokaal getest (composer kon GitHub niet bereiken); CI draait de test.
3. **Keuzes van de bouwer:** alleen verpakkingen, geen artikelen (bewust verwijderde artikelen komen niet terug). Geen servertaak nodig: de entrypoint draait de stap bij elke start.
4. **Handwerk voor de eigenaar:** na de uitrol een product met verpakking in de shop controleren.
