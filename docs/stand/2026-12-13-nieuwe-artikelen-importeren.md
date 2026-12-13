# Nieuwe artikelen importeren (TAK-0019)

- Gedaan: tweede import naast de volledige import (`ArticleImport`), twaalf vaste kolommen, uitlegblad, blad met eenheden/categorieën/merken, controle vóór opslaan, foutenoverzicht als Excel, bestaande code = alleen inkoopprijs (oud en nieuw getoond).
- Nieuwe artikelen krijgen geen webshoprij (niet gepubliceerd). Onbekende eenheid, categorie, merk of leverancier is een fout; er wordt niets aangemaakt.
- Voorraadstatus: nog geen statussen in de nieuwe stack (TAK-0011); een ingevulde waarde geeft een fout.
- Leveranciersnummer = `suppliers.code`.
