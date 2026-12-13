# Werkorder: restpunten van het detail

- Koppentabel (afstelling sproeiers), wijzigen van geboekte uren en materiaal, medewerker kiezen bij uren boeken.
- Voorraadblok: status per artikel, samenvatting, "Alles afboeken wat gereserveerd staat".
- Kolomkoppen Werkstap, Gepland en Werkelijk boven de werkstappen.
- Definitief wissen (`DELETE /api/admin/workorders/{id}`, recht beheer): foto's, uren en materiaal weg, persoonsvelden leeg, rij blijft met `data.purged` zodat het nummer niet terugkomt; geen migratie.
- Volgt: zones en materialen opnieuw uit plan of offerte, werkbon-printlayout. Uitbesteden bewust niet omgezet.
