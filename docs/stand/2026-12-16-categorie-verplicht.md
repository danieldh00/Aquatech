# Categorie verplicht bij artikelen (TAK-0090)

1. Nieuw artikel (formulier, import) vereist een categorie op tweede of derde niveau; de hoofdcategorie volgt daaruit.
2. Bestaand artikel mag een categorie niet meer kwijtraken (ook niet via bulk "Geen categorie" – die optie is weg).
3. Oudere artikelen zonder categorie en subartikelen (erven van de groep) blijven opslaanbaar.
4. Geen databaseconstraint: legacy-artikelen zonder categorie bestaan nog. Validatie zit op de server (`category_required`).
