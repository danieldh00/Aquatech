# Beslissingsdossiers (ADR's)

Eén korte notitie per besluit, zodat een besluit niet opnieuw ter sprake komt. Een nieuw besluit krijgt een nummer uit het eigen blok (zie `docs/omzetting/migratienummers.md`); een vervallen besluit blijft staan met status *vervangen door NNNN*. Details van de uitvoering staan in `CLAUDE.md`.

De lijst staat bewust niet in dit bestand: een handmatig bijgehouden tabel gaf bij parallelle PR's steeds mergeconflicten.
Nieuwe ADR = alleen een nieuw bestand `NNNN-onderwerp.md` in deze map, dat de titel op de eerste regel heeft
(`# ADR NNNN: Titel`) en de status in de tweede alinea; dit bestand blijft ongewijzigd.

- Lijst met nummer en titel: `scripts/adr-index.sh`
- Status en datum: bovenaan elk bestand.
