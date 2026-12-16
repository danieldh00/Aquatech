# Artikelcode wijzigen (Melding: TAK-0083)

1. **Wat er staat:** beheerders krijgen bij de code van een artikel de knop "Code wijzigen" met waarschuwing. De nieuwe code moet vrij zijn (ook niet gelijk aan een oud nummer). Alles hangt aan het artikel-id, dus voorraad, historie, leveranciers, verpakkingen en subartikelen blijven gekoppeld. De oude code wordt een oud nummer (zoekbaar, met datum en gebruiker, onder "Oude codes") en de code in conceptoffertes, conceptfacturen, openstaande inkooporders, nieuwe weborders en lopende tellingen wordt meegenomen. Migratie 0173 (`article_aliases.created_by`).
2. **Wat nog niet:** doorverwijzing (301) van oude webshop-URL's met de oude code, wijzigen via Excel (kolommen Oude/Nieuwe code), en codes van verpakkingen in dezelfde dialoog.
3. **Keuzes van de bouwer:** verzonden offertes en definitieve facturen behouden bewust de code waarmee ze verzonden zijn. Het opslaan van de lijst "Oude nummers" schrijft nu alleen het verschil, zodat datum en gebruiker blijven.
4. **Handwerk voor de eigenaar:** geen.
