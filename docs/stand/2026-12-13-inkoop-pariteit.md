# Stand 2026-12-13: Inkoop 1-op-1 met de oude app

- Inkooporders: vinkje "Alleen ontvangstbonnen" (filter origin=ontvangst), knop "+ Inkooporder", datumfilters Van / Tot en met (aanmaakdatum) en een Excel-knop met dezelfde filters (`GET /api/purchasing/orders/export`, meer dan 5000 orders = melding).
- Bestelvoorstel: platte secties (Automatische voorstellen met "Nu vernieuwen", Onder de minimumvoorraad met "Excel-export" via `GET /api/purchasing/proposal/export`).
- Bewust anders: "Concept-orders maken" ontbreekt; de automatische voorstellen zijn al concepten per voorkeursleverancier (goedkeuren = bestellen).
- Nog open t.o.v. oud: knop "Inlezen uit document" in de lijst (het inlezen zit nu in het orderscherm); Inkooporder-detail nog niet naast de oude gelegd.
