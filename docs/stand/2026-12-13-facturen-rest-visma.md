# Facturen-rest en Visma gelijk aan de oude app

**Wat er staat:** Debiteuren heeft de kolommen van de oude pagina (Nummer, Naam, E-mail, Plaats, Bron, Facturen, Openstaand, Laatste factuur); de API telt per pagina in één query (`invoice_count`, `open_cents` = definitieve facturen, `last_invoice`). Visma is gesplitst zoals in de oude app: Facturen > Visma (`/facturen/visma`) toont stand, Nu doorsturen en logboek; verbinden, bediening, keuzes en app-gegevens staan in Beheer > Koppelingen > Visma (`/beheer/koppelingen/visma`, routenaam `visma-settings`). Het × per offerteregel heeft een raakvlak van 44 px. Indexen met `tenant_id` vooraan voor de sorteerbare kolommen van facturen (0414) en offertes (0321). Offerte opslaan controleert klant- en afleveradres server-side tegen de BAG (`SaveQuoteRequest`): ongewijzigd adres, adres van de gekozen klantkaart en een buitenlands adres bij een geldig buitenlands btw-nummer (VIES) blijven toegestaan; voorbeeld en marge slaan niet op en controleren niet.

**Wat nog niet:** het concept-factuurformulier is niet verder aangepast in deze PR.

**Handwerk voor de eigenaar:** geen.

**Conceptfactuurformulier:** de regels hebben Code, Eenh., Omzetgroep en een regeltotaal (uit de preview van de server); een zoekveld *Artikel zoeken* (`GET /api/invoices/articles`, dezelfde zoekactie als in de offerte, recht `facturen`) maakt van een artikel een regel; het × per regel heeft een raakvlak van 44 px. De vervaldatum blijft afgeleid uit de betaaltermijn.
