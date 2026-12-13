# Bestelvoorstel: backorder en inkoopverpakkingen (TAK-0023, TAK-0030)

- Gedaan: openstaande backorder (rest van bestellingen met een zending of een backorderregel) komt bovenop het voorstel, ook boven het minimum, met ordernummers. Goedkoopste combinatie van inkoopverpakkingen van de voorkeursleverancier (`PackPlan`, hoogstens 50.000 stuks) in `pack_plan`; aantal en bedrag van het voorstel volgen het plan.
- Niet gedaan: de conceptorders uit het voorstel krijgen nog één regel per artikel (geen aparte regel per verpakking met eigen artikelnummer); de inkooporder-PDF/-mail in het Engels bestaat in de nieuwe stack nog niet en komt met de inkoopmail-PR.
- Ook: opruiming deellevering (voorwaardelijke update, vinkje terugzetten, tenanttest).
