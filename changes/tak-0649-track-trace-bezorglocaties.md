---
titel: Track & trace en bezorglocaties bij inkooporders
bump: minor
---

## Nieuws
- [inkoop.inzien] Plak bij een inkooporder voor een klant de link van track & trace. De klant ziet bij zijn bestelling de verwachte dag en hoe ver de levering is, zonder vervoerder, nummer of link. Er gaat geen mail met een code meer naar de klant.
- [inkoop.inzien] In de mail met een inkooporder voor een klant staat een eigen link waarmee de leverancier zelf track & trace invult. Je krijgt daar een mail van.
- [inkoop.inzien] Kies op elke inkooporder het afleveradres. Je locaties zet je bij Beheer > Inkoop: bezorglocaties, en per leverancier kies je een vaste locatie.
- [instellingen.inzien] Bij Beheer > Koppelingen > Track & trace zet je een gratis sleutel van 17TRACK, zodat de status elk uur vanzelf wordt bijgewerkt.

## Changelog
Track & trace van leveranciers: tabel `purchase_order_parcels` (migratie 0703), nummer en vervoerder uit de geplakte link, elk uur de status via 17TRACK (`FollowParcelsJob`, alleen nummer en vervoerder gaan mee) en het blok "Levering" op de bestelpagina. De mail met de code (`tracking_*`) is vervallen. (Melding: TAK-0649) Openbare pagina `/app/track` voor de leverancier met een geheim in het adresdeel na `#`, 90 dagen geldig en in te trekken. (Melding: TAK-0650) Bezorglocaties (`delivery_locations`, migratie 0702) op inkooporder en leverancier, met extra werkdagen voor de datum van de klant. (Melding: TAK-0651)
