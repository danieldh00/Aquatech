# Inkoopverpakking op de orderregel (TAK-0030, rest)

- Gedaan: migratie 0278 (`pack_name`, `pack_qty`, unieke index met verpakking), bestelvoorstel maakt per verpakking een regel (prijs per stuk), handmatige invoer met verpakking (terugval op artikelnummer en prijs van de verpakking bij de leverancier), bestel-PDF per verpakking, oude-import neemt verpakking mee, scherm toont de verpakking. ADR 0131.
- Open: verpakking kiezen bij handmatig toevoegen in het scherm; factuur met verpakkingsprijzen omrekenen naar stuksprijs bij inlezen.
