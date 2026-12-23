---
titel: Klanten, zendingen en portaal nagelopen
---

## Nieuws
- [verkooporders.inzien, inkoop.inzien] Een nieuwe zending bij een bestelling begint met het laadadres, afleveradres en contact van de bestelling. Wat je typt, blijft staan als je een transportopdracht wijzigt.
- [inkoop.inzien] Omzetten naar opdracht neemt de prijs mee die je net hebt ingevuld. Te grote documenten bij een transportopdracht worden vooraf gemeld in plaats van dat de mail mislukt.
- [klanten.inzien] Op de klantkaart blijven ingevulde velden staan als je uitnodigt, het btw-nummer controleert of archiveert.
- [beheer] Klant wissen haalt ook de vrije tekst van offertes en werkorders en de geschiedenis van plannen leeg. Definitief verwijderen uit het archief kan niet meer als er nog notities, prijsafspraken, projectlijsten of zendingen aan hangen.
- [beheer] De AI-koppeling laat alleen zien waarvoor je toestemming gaf, en rekent bij elk aantal de juiste staffelprijs.
- [beheer] Instellingen, Visma, Updates en Archief: wat je typt verdwijnt niet meer door een andere knop op dezelfde pagina.
- [werkorders.inzien] Meldingen: een reactie van een collega wordt niet meer overschreven, en Werkorder maken vraagt eerst om je tekst op te slaan. De knop Foto's bij Vandaag gaat direct naar de foto's.

## Changelog
Klanten, AVG, archief, AI-koppeling, mail en Visma (Melding: TAK-0394) en verzending, portaal en dashboard (Melding: TAK-0395): alle bevindingen van de code review van 2026-12-23, elk met een test. Nieuw: `GET /api/webshop/sales-shipments/defaults`, `App\Support\LocalDay` voor de Nederlandse dag van een opgeslagen moment. `ArchiveKind::OWNED` naast `REFERENCES`, bewaakt tegen de foreign keys. De organisatie wordt na een verbroken databaseverbinding direct opnieuw gezet. Bijlagen tot 3 MB per mail. Geen migratie.
