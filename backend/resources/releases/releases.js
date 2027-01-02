// Wat is nieuw: het versielogboek voor gebruikers, in gewone taal (de
// technische details staan in CHANGELOG.md). Gedeeld door de server (require,
// voor de melding "nieuw sinds je vorige bezoek") en de pagina Nieuws.
//
// Bij elke versie-bump een regel bovenaan toevoegen (test/news.test.js
// controleert dat de versie uit package.json erin staat). Alleen wat een
// gebruiker merkt; een versie zonder zichtbare wijziging krijgt
// `items: []` en wordt dan niet getoond.
//
// Per punt `for`: de rechten (shared/roles.js) waarvan er één nodig is om
// het punt te zien; zonder `for` ziet iedereen het. Zo ziet een klant geen
// nieuws over de planning en een installateur geen nieuws over Beheer.
(function (root) {
  const RELEASES = [
    {
      version: '1.152.1',
      date: '2027-01-02',
      title: 'Past bij werkt nog één kant op',
      items: [
        { text: 'Een productpagina toont onder "Past bij" alleen de artikelen uit het blok "Past bij" van dat artikel zelf. Het artikel verschijnt niet meer vanzelf op de pagina\'s van de gekozen artikelen.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.152.0',
      date: '2027-01-02',
      title: 'PDF\'s die niet volledig te lezen zijn',
      items: [],
    },
    {
      version: '1.151.9',
      date: '2027-01-02',
      title: 'Artikelen en voorraad overzetten voorbereid',
      items: [],
    },
    {
      version: '1.151.8',
      date: '2027-01-02',
      title: 'Bestanden bij een ontvangst en de kolom Leverancier',
      items: [
        { text: 'Boek je bij Voorraad boeken een Excel zonder aantallen, dan blijven gekozen bestanden klaarstaan voor de volgende ontvangst.', for: ['gegevens.inkoopprijzen'] },
        { text: 'Nieuwe artikelen inlezen uit Excel werkt weer. De controle stopte met "De server gaf een onverwacht antwoord".', for: ['artikelen.importexport'] },
        { text: 'Het importbestand voor nieuwe artikelen mag nu ook een kolom "Leverancier" met de naam hebben. In het voorbeeldbestand heet de kolom met het nummer "Nummer leverancier".', for: ['artikelen.importexport'] },
      ],
    },
    {
      version: '1.151.7',
      date: '2027-01-02',
      title: 'Meer PDF\'s van fabrikanten in de webshop en een rustiger menu',
      items: [
        { text: 'PDF\'s van fabrikanten die eerder de melding "Deze PDF gebruikt een compressie die niet wordt ondersteund" gaven, kun je nu meestal gewoon op de productpagina tonen.', for: ['artikelen.inzien'] },
        { text: 'Een subartikel toont de PDF\'s van het hoofdproduct. Staat dezelfde PDF ook bij het subartikel zelf, dan staat hij in de webshop maar één keer.', for: ['artikelen.inzien'] },
        { text: 'Open je Beheer in het menu, dan klapt Installatie niet meer vanzelf mee open.' },
      ],
    },
    {
      version: '1.151.6',
      date: '2027-01-02',
      title: 'Aanvragen van de oude website in de Hub',
      items: [
        { text: 'Aanvragen van de oude website aquatechservice.nl komen in de Hub bij Aanvragen > Aquatechservice, met hun foto\'s.', for: ['klanten.inzien'] },
      ],
    },
    {
      version: '1.151.5',
      date: '2027-01-02',
      title: 'Overal dezelfde namen voor de drie codes van een artikel',
      items: [
        { text: 'De codes van een artikel heten nu op de schermen en in de Excel-bestanden hetzelfde: EAN-code (streepjescode), Fabrikantcode (van de fabrikant) en Leverancierscode (van een leverancier). Achter het vraagteken staat wat elke code is.', for: ['artikelen.inzien'] },
        { text: 'In een prijslijst wordt een kolom "Fabrikantcode" niet meer gelezen als de code van de leverancier. Noem die kolom "Leverancierscode". Ook "Leveranciersnummer" wordt niet meer vanzelf gelezen, want dat is het nummer van de leverancier zelf.', for: ['artikelen.importexport'] },
        { text: 'In het voorbeeldbestand voor nieuwe artikelen heten de kolommen nu "Leverancier (nummer)" en "Leverancierscode". Een ouder bestand werkt ook nog.', for: ['artikelen.importexport'] },
        { text: 'In het Excel-bestand van "Voorraad boeken" heet de kolom met de code van de leverancier nu "Leverancierscode". Een kolom "Fabrikantcode" uit een ouder bestand verandert niets; de controle zegt dat erbij.', for: ['voorraad.inzien'] },
        { text: 'Kies je een categorie in de artikellijst of bij het exporteren, dan komen ook de subartikelen mee die hun categorie van de artikelgroep hebben.', for: ['artikelen.inzien'] },
      ],
    },
    {
      version: '1.151.4',
      date: '2027-01-02',
      title: 'Facturen, pakbonnen en vrachtpapieren bij je voorraad bewaren',
      items: [
        { text: 'Bewaar facturen, pakbonnen en foto\'s bij een ontvangst, met inkoop en vracht apart. Dat kan bij Voorraad boeken, of later via de kolom "Bestanden" bij Voorraad > Mutaties. Ook bij ontvangsten van eerder.', for: ['gegevens.inkoopprijzen'] },
        { text: 'Bij een vrachtfactuur en een inkooporder kun je nu meer bestanden bewaren. Een factuur die je laat inlezen, blijft vanzelf bij de order of de vrachtfactuur staan.', for: ['gegevens.inkoopprijzen'] },
      ],
    },
    {
      version: '1.151.3',
      date: '2027-01-02',
      title: 'Cijfers van de website blijven staan na de overgang',
      items: [
        { text: 'Onder Websitecijfers in de mobiele app staan nu ook de cijfers van Clarity, zodra de website in de Hub draait.', for: ['mobiel.rapportages'] },
      ],
    },
    {
      version: '1.151.2',
      date: '2027-01-02',
      title: 'Codes van nieuwe subartikelen bovenaan plakken',
      items: [
        { text: 'Het vak "Codes van nieuwe subartikelen" staat nu bovenaan het blok Subartikelen, boven de lijst. Plak daar je codes: elke code wordt een nieuwe rij onderaan de lijst.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.151.1',
      date: '2027-01-02',
      title: 'Vracht in het Excel-bestand van Voorraad boeken tot op de cent',
      items: [],
    },
    {
      version: '1.151.0',
      date: '2027-01-02',
      title: 'Eén Excel-bestand voor artikelen, met leveranciers',
      items: [
        { text: 'In het Excel-bestand van de artikelen vul je nu ook merk, fabrikantcode, "Bestellen per webshop" en de minimum en maximum voorraad in.', for: ['artikelen.importexport'] },
        { text: 'Je kunt ook alleen de artikelen van een merk, categorie of zoekterm exporteren. Een bestand mag 5000 artikelen hebben.', for: ['artikelen.importexport'] },
        { text: 'Op het nieuwe tabblad Leveranciers vul je per artikel meer leveranciers in, met leverancierscode, inkoopprijs, bestelaantal, levertijd en voorkeur.', for: ['gegevens.inkoopprijzen'] },
        { text: 'De controle van "Bulk bewerken" noemt een nieuwe verkoopprijs alleen nog als die echt bij Prijzen na te kijken komt.', for: ['gegevens.inkoopprijzen'] },
      ],
    },
    {
      version: '1.150.7',
      date: '2027-01-02',
      title: 'Transportkosten invullen in het Excel-bestand van Voorraad boeken',
      items: [
        { text: 'Vul je bij een ontvangst in het Excel-bestand van Voorraad boeken "Transportkosten per eenheid" in, dan tellen die nu mee in de kostprijs en de voorraadwaarde.', for: ['gegevens.inkoopprijzen'] },
        { text: 'Staat de voorraad er al in? Kies bij Soort "Transportkosten aanvullen" en lees hetzelfde bestand nog een keer in. De aantallen blijven gelijk en er wordt niets dubbel geboekt.', for: ['gegevens.inkoopprijzen'] },
      ],
    },
    {
      version: '1.150.6',
      date: '2027-01-02',
      title: 'Voorraad en voorraadwaarde per categorie',
      items: [
        { text: 'Op Voorraad kies je nu een categorie. Onderliggende categorieën en subartikelen tellen mee.' },
        { text: 'De tegel "Waarde inkoop" telt precies de artikelen die je hebt gekozen of gezocht, en noemt welke dat zijn. Het Excel-bestand heeft een totaalregel.', for: ['gegevens.inkoopprijzen'] },
      ],
    },
    {
      version: '1.150.5',
      date: '2027-01-02',
      title: 'Een categorie kiezen neemt alle subartikelen mee',
      items: [
        { text: 'Kies je een categorie bij de tellijst, Voorraad boeken of een nieuwe telling, dan staan nu ook alle subartikelen van de hoofdproducten in die categorie erin. In de tellijst is de kolom Categorie bij die artikelen gevuld.', for: ['voorraad.inzien'] },
      ],
    },
    {
      version: '1.150.4',
      date: '2027-01-02',
      title: 'Waarschuwing bij een aantal dat geen volle doos is',
      items: [
        { text: 'Typ je op een inkooporder een aantal dat niet past bij "Bestellen per" van de leverancier, dan zie je bijvoorbeeld "Gaat per 20." met de knop "Maak er 40 van". Bestellen met je eigen aantal kan nog steeds.', for: ['inkoop.bewerken'] },
      ],
    },
    {
      version: '1.150.3',
      date: '2027-01-02',
      title: 'Leverancier instellen bij veel artikelen tegelijk',
      items: [
        { text: 'In "Bulk bewerken" kun je nu ook een leverancier kiezen. Dat geldt ook voor de subartikelen van een gekozen hoofdartikel. Je kiest zelf of hij erbij komt of de huidige voorkeursleverancier vervangt, en je ziet eerst een controle.', for: ['gegevens.inkoopprijzen'] },
      ],
    },
    {
      version: '1.150.2',
      date: '2027-01-02',
      title: 'Pompcurve vanzelf bij een nieuw subartikel',
      items: [
        { text: 'Een nieuw subartikel van een pomp krijgt de pompcurve vanzelf uit de PDF van het hoofdproduct. Bij twijfel staat er "Controleer" met de reden, en komt de grafiek pas in de webshop na "Klopt". Bij het subartikel zie je nu ook de PDF\'s van het hoofdproduct.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.150.1',
      date: '2027-01-02',
      title: 'Codes van nieuwe subartikelen plakken',
      items: [
        { text: 'Onder de laatste rij van Subartikelen staat nu altijd een leeg vak "Hier plakken". Elke code die je daar plakt, wordt een nieuwe rij. De bestaande rijen veranderen niet, en een code die al in de lijst staat wordt niet nog een keer toegevoegd.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.150.0',
      date: '2027-01-02',
      title: 'Pakketten volgen bij DHL, op elke inkooporder',
      items: [
        { text: 'Track & trace en de link voor de leverancier staan nu op elke bestelde inkooporder, ook voor de eigen voorraad. In de lijst met inkooporders zie je de status en de verwachte dag.', for: ['inkoop.inzien'] },
        { text: 'De status van pakketten van DHL komt nu rechtstreeks van DHL. 17TRACK is niet meer nodig. Voor andere vervoerders open je de link en zet je de status met de hand.', for: ['inkoop.inzien'] },
        { text: 'Staat in een link geen volgnummer, dan vraagt de pagina van de leverancier er meteen om.', for: ['inkoop.inzien'] },
        { text: 'Kies je op een inkooporder "Adres van de klant", dan staat het adres van de klantorder er meteen. Verandert het adres op de klantorder, dan gaat een concept mee. Een order met een onvolledig adres kun je niet meer versturen.', for: ['inkoop.inzien'] },
        { text: 'Bij Beheer > Koppelingen > Track & trace staat welke vervoerders vanzelf worden gevolgd. Voor DHL Express en DHL buiten Nederland zet je daar een gratis sleutel van DHL.', for: ['instellingen.inzien'] },
      ],
    },
    {
      version: '1.149.0',
      date: '2027-01-02',
      title: 'Vooraf betalen per bank in de webshop',
      items: [
        { text: 'Klanten kunnen in de webshop kiezen voor "Vooraf overmaken per bank", ook zonder account en ook als online betalen uit staat. Het bedrag, de IBAN, de naam en het bestelnummer staan op de bestelpagina en in de mail. Op de pagina staat ook een QR-code voor de bank-app.' },
        { text: 'Zo\'n bestelling wacht op "Betaling ontvangen". Daarna komt de factuur en kan de bestelling gepickt worden.', for: ['verkooporders.bewerken'] },
        { text: 'Staat er nog geen IBAN of naam bij de bankgegevens, dan zie je dat bij Webshop > Betalen. De keuze is dan niet zichtbaar in de webshop.', for: ['beheer'] },
      ],
    },
    {
      version: '1.148.3',
      date: '2027-01-02',
      title: 'Hoofdsleutel en servercontrole op de VPS',
      items: [],
    },
    {
      version: '1.148.2',
      date: '2027-01-02',
      title: 'Een verkeerd tunneltoken wordt meteen herkend',
      items: [
        { text: 'Het vaste commando op de VPS herkent een verkeerd token van de Cloudflare-tunnel en vraagt het opnieuw.', for: ['beheer'] },
      ],
    },
    {
      version: '1.148.1',
      date: '2027-01-02',
      title: 'Webshop past op elke telefoon',
      items: [
        { text: 'De webshop schuift op een telefoon niet meer opzij. Lange bestandsnamen, titels en codes lopen door op de volgende regel, ook bij Downloads op de productpagina.' },
        { text: 'In de winkelwagen staat de knop "Wijzig" er niet meer. Een ander aantal wordt al vanzelf opgeslagen.' },
      ],
    },
    {
      version: '1.148.0',
      date: '2027-01-02',
      title: 'Veiliger inloggen',
      items: [
        { text: 'Werk je met klanten, offertes, verkooporders of facturen? Dan stel je eenmalig tweestapsverificatie in. De app brengt je er vanzelf heen: scan de code met een app zoals Microsoft Authenticator en vul de code in. Daarna log je in met je wachtwoord en een code.', for: ['klanten.inzien', 'offertes.inzien', 'verkooporders.inzien', 'facturen.inzien', 'beheer'] },
        { text: 'Monteurs en magazijnmedewerkers loggen in met alleen hun wachtwoord.' },
        { text: 'Een nieuw wachtwoord dat bekend is uit een datalek, wordt geweigerd.' },
      ],
    },
    {
      version: '1.147.6',
      date: '2027-01-02',
      title: 'Pompcurve alleen met pompen van hetzelfde debiet',
      items: [
        { text: 'De grafiek "Pompcurve" in de webshop toont alleen nog de gekozen pomp en de pompen met hetzelfde debiet. Zo blijft hij leesbaar als een serie veel varianten heeft.' },
      ],
    },
    {
      version: '1.147.5',
      date: '2027-01-02',
      title: 'Fabrikantcodes uit de PDF',
      items: [
        { text: 'Staan er in een PDF codes per uitvoering, dan komen die na het lezen als voorstel in de lege vakken "Fabrikantcode" bij Subartikelen. Je controleert ze en klikt op Opslaan. Staan er geen codes in, dan zie je dat ook.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.147.4',
      date: '2027-01-02',
      title: 'Variant toevoegen met een klik',
      items: [
        { text: 'Is alles over een ontbrekende variant duidelijk in de PDF, dan voegt "Toevoegen" hem meteen toe met de juiste naam en optiewaarde. Alleen als iets niet duidelijk is, vraagt het systeem dat eerst.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.147.3',
      date: '2027-01-02',
      title: 'Fabrikantnummer heet nu Fabrikantcode',
      items: [
        { text: 'De kolom "Fabrikantnummer" bij "Subartikelen" heet voortaan "Fabrikantcode". Er verandert verder niets.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.147.2',
      date: '2027-01-02',
      title: 'Naam van een toegevoegde variant',
      items: [
        { text: 'Voeg je een ontbrekende variant uit de PDF toe, dan volgen de naam en de optiewaarde de andere subartikelen. Je controleert ze eerst. Wat niet duidelijk in de PDF staat, staat tussen [ ] en vul je zelf in.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.147.1',
      date: '2027-01-02',
      title: 'Pompcurve: geen tekst onder de grafiek',
      items: [],
    },
    {
      version: '1.147.0',
      date: '2027-01-02',
      title: 'Track & trace en bezorglocaties bij inkooporders',
      items: [
        { text: 'Plak bij een inkooporder voor een klant de link van track & trace. De klant ziet bij zijn bestelling de verwachte dag en hoe ver de levering is, zonder vervoerder, nummer of link. Er gaat geen mail met een code meer naar de klant.', for: ['inkoop.inzien'] },
        { text: 'In de mail met een inkooporder voor een klant staat een eigen link waarmee de leverancier zelf track & trace invult. Je krijgt daar een mail van.', for: ['inkoop.inzien'] },
        { text: 'Kies op elke inkooporder het afleveradres. Je locaties zet je bij Beheer > Inkoop: bezorglocaties, en per leverancier kies je een vaste locatie.', for: ['inkoop.inzien'] },
        { text: 'Bij Beheer > Koppelingen > Track & trace zet je een gratis sleutel van 17TRACK, zodat de status elk uur vanzelf wordt bijgewerkt.', for: ['instellingen.inzien'] },
      ],
    },
    {
      version: '1.146.4',
      date: '2027-01-02',
      title: 'Ontbrekende varianten blijven bewaard',
      items: [
        { text: 'De varianten die in de PDF staan maar nog niet in het systeem, blijven bij "Subartikelen" staan als je het artikel later weer opent. Ze verdwijnen pas als je ze toevoegt of op "Niet voeren" zet. De PDF hoeft daarvoor niet opnieuw gelezen te worden.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.146.3',
      date: '2027-01-02',
      title: 'Pompcurve: kortere teksten',
      items: [],
    },
    {
      version: '1.146.2',
      date: '2027-01-02',
      title: 'Specificaties: ook bestaande teksten in het Nederlands',
      items: [
        { text: '"Informatie ophalen uit PDF of foto" en "Kenmerken opzoeken" zetten nu ook teksten die al ingevuld waren in het Nederlands, bijvoorbeeld "STAINLESS STEEL AISI 304" wordt "RVS 304". Onder het veld staat wat er stond; pas na "Opslaan" wordt het bewaard.', for: ['artikelen.volledig'] },
        { text: 'De tabel met specificaties blijft klein na het ophalen: onder elk veld staat één korte regel, en de uitleg zie je na een klik.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.146.1',
      date: '2027-01-02',
      title: 'Auditlog van zichtbaar gemaakte PDF\'s klopt ook bij een keuze met de hand',
      items: [],
    },
    {
      version: '1.146.0',
      date: '2027-01-02',
      title: 'Meerdere subartikelen tegelijk verplaatsen',
      items: [
        { text: 'Vink in de lijst Subartikelen meerdere rijen aan en klik op "Verplaatsen". Ze gaan in één keer naar een bestaand of een nieuw hoofdartikel. Code, voorraad en prijzen blijven gelijk.', for: ['artikelen.bewerken'] },
        { text: 'Zoek je losse artikelen bij "Onder hoofdproduct zetten", dan vink je er meerdere aan en voeg je ze samen toe. De zoekopdracht blijft staan.', for: ['artikelen.bewerken'] },
        { text: 'Ook vanuit de artikellijst kun je nu subartikelen onder een ander hoofdproduct zetten. Je ziet vooraf dat ze hun huidige hoofdproduct verlaten.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.145.0',
      date: '2027-01-02',
      title: 'Subartikelen vergelijken met de PDF',
      items: [
        { text: 'Plak je fabrikantnummers bij Subartikelen en heeft het hoofdproduct een PDF, dan zie je per rij als een nummer volgens de PDF bij een andere variant hoort. Na "Opslaan" krijgt het blok "Specificaties" een voorstel uit de PDF.', for: ['artikelen.bewerken'] },
        { text: 'Varianten die wel in de PDF staan maar nog niet in het systeem, staan nu onderaan dezelfde lijst Subartikelen, met "Toevoegen" en "Niet voeren".', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.144.1',
      date: '2027-01-02',
      title: 'PDF\'s van artikelen staan standaard in de webshop',
      items: [
        { text: 'Een PDF die je bij een artikel toevoegt, staat nu meteen op de productpagina. Je kunt er meer tegelijk kiezen. Bij elke PDF zie je of klanten hem zien, en met een klik zet je hem uit. De PDF\'s die er al stonden, worden na deze update een keer vanzelf zichtbaar gemaakt. Zet wat niet voor klanten is daarna zelf uit.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.144.0',
      date: '2027-01-02',
      title: 'Fabrikantnummers plakken bij Subartikelen',
      items: [
        { text: 'In de lijst Subartikelen staat een eigen kolom "Fabrikantnummer". Klik in het eerste vak en plak een kolom uit Excel: de lijst vult zich van boven naar beneden en extra nummers worden nieuwe rijen. Er wordt pas iets bewaard als je op "Opslaan" klikt.', for: ['artikelen.bewerken'] },
        { text: 'Een nummer dat al bestaat, wordt nooit een tweede artikel. Een los artikel wordt gekoppeld; staat het nummer ergens anders, dan zie je waar.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.143.2',
      date: '2027-01-02',
      title: 'Zoektermen en aanwijzingen per kenmerk',
      items: [
        { text: 'Bij Beheer > Specificaties kun je per kenmerk opschrijven hoe leveranciers het noemen en wat juist niet bedoeld is. "Informatie ophalen uit PDF of foto" en "Kenmerken opzoeken" gebruiken dat bij elk artikel. Klanten zien het niet.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.143.1',
      date: '2027-01-02',
      title: 'Specificaties uit een PDF met meer rijen per variant',
      items: [
        { text: 'Staat een variant met twee motoren in de PDF, dan kiest het uitlezen de juiste rij op basis van wat je al invulde, bijvoorbeeld de koeling van de motor. Lukt dat niet, dan kies je zelf, met één klik voor alle varianten.', for: ['artikelen.bewerken'] },
        { text: 'Ampère en afmetingen worden beter herkend, maten van de verpakking tellen niet mee, en een veld dat leeg blijft zegt waarom.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.143.0',
      date: '2027-01-02',
      title: 'Ontbrekende varianten uit een PDF',
      items: [
        { text: 'Lees je de PDF van een hoofdproduct uit, dan zie je bij Subartikelen welke varianten van de serie nog niet in het systeem staan. Met "Toevoegen" maak je de variant met de kenmerken uit de PDF als voorstel, met "Niet voeren" wordt hij niet meer gemeld.', for: ['artikelen.bewerken'] },
        { text: 'Zo\'n nieuwe variant heeft een voorlopige artikelcode en komt pas in de webshop als je een eigen code en een prijs invult en hem aanzet.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.142.9',
      date: '2027-01-02',
      title: 'Specificaties uit een PDF in het Nederlands',
      items: [
        { text: '"Informatie ophalen uit PDF of foto" en "Kenmerken opzoeken" geven teksten nu in het Nederlands, ook bij een Engelse PDF. Hetzelfde gegeven staat bij elke variant gelijk geschreven, zoals "RVS 304", en wat voor de hele serie geldt komt bij alle varianten. Lange waarden passen nu in hun veld.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.142.8',
      date: '2027-01-02',
      title: 'Pompcurve bij pompen',
      items: [
        { text: 'Bij Beheer > Artikelen: specificaties zet je per categorie "Pompcurve" aan. Het artikelscherm krijgt dan een blok "Pompcurve", waar je de punten per variant invult of met "Uit PDF lezen" laat voorstellen. De webshop tekent er een grafiek van, met de gekozen pomp in blauw en de rest van de serie in grijs.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.142.7',
      date: '2027-01-02',
      title: 'Kortere lijst met specificaties in de webshop',
      items: [
        { text: 'Op een productpagina staan eerst de bovenste 8 specificaties, met daaronder de knop "Toon alle specificaties". Welke bovenaan staan, bepaal je door de kenmerken te slepen bij Beheer > Artikelen: specificaties.', for: ['beheer'] },
      ],
    },
    {
      version: '1.142.6',
      date: '2027-01-02',
      title: 'Website overzetten: vergelijking van afbeeldingen',
      items: [],
    },
    {
      version: '1.142.5',
      date: '2027-01-02',
      title: 'Oude website netjes stoppen na de overgang',
      items: [],
    },
    {
      version: '1.142.4',
      date: '2027-01-02',
      title: 'Bijwerken lukt weer op elke server',
      items: [],
    },
    {
      version: '1.142.3',
      date: '2027-01-02',
      title: 'Website overzetten naar de Hub',
      items: [],
    },
    {
      version: '1.142.2',
      date: '2027-01-02',
      title: 'Alle cijfers van de website in de Hub',
      items: [
        { text: 'Websitecijfers heeft tabs voor Bezoek, Google en Clarity zodra de website in de Hub draait, met de cijfers van vroeger erbij.', for: ['rapportages.inzien'] },
        { text: 'Klik bij een zoekopdracht op Verbeteren en je opent de pagina die erbij past, met wat mensen zochten.', for: ['website.inzien'] },
        { text: 'Google Search Console, Clarity en je werkgebied stel je in bij Website > Instellingen.', for: ['website.bewerken'] },
      ],
    },
    {
      version: '1.142.1',
      date: '2027-01-02',
      title: 'SEO-tips en instellingen van de website in de Hub',
      items: [
        { text: 'Bij Website staat een tab SEO-tips: per pagina wat er beter kan voor Google, met het belangrijkste bovenaan.', for: ['website.inzien'] },
        { text: 'Bij een pagina schrijft AI op verzoek een voorstel voor de titel, de omschrijving en de alt-teksten van foto\'s. Er verandert niets tot je het zelf opslaat.', for: ['website.bewerken'] },
        { text: 'Het contactformulier, de footer, de statistieken en Turnstile van de website stel je in bij Website > Instellingen.', for: ['website.bewerken'] },
      ],
    },
    {
      version: '1.142.0',
      date: '2027-01-02',
      title: 'Afbeeldingen, archief en plaatspagina\'s van de website in de Hub',
      items: [
        { text: 'Aquatechservice > Website > Afbeeldingen toont alle foto\'s van de website met de pagina\'s waar ze op staan. Je vult er de alt-tekst in en maakt zware foto\'s met één klik lichter.', for: ['website.inzien'] },
        { text: 'Onder Concepten maak je plaatspagina\'s in één keer voor een lijst met plaatsen. Je bekijkt ze eerst en zet ze dan online.', for: ['website.bewerken'] },
        { text: 'In het archief van de website staat wat verwijderd is. Je zet het daar terug, op hetzelfde adres.', for: ['website.inzien'] },
      ],
    },
    {
      version: '1.141.0',
      date: '2027-01-02',
      title: 'De website aquatechservice.nl beheren in de Hub',
      items: [
        { text: 'Nieuw in het menu: Aquatechservice > Website. Je beheert daar de pagina\'s, diensten, projecten, stappen en reviews van aquatechservice.nl. Zodra de website is overgenomen, staat alles erin.', for: ['website.inzien'] },
        { text: 'De paginabouwer van de webshop werkt ook voor de pagina\'s van aquatechservice.nl, met de blokken van de website zelf.', for: ['website.bewerken'] },
      ],
    },
    {
      version: '1.140.5',
      date: '2027-01-02',
      title: 'De website kan vanuit de Hub getoond worden',
      items: [],
    },
    {
      version: '1.140.4',
      date: '2027-01-02',
      title: 'Contactformulier van de website komt direct in Aanvragen',
      items: [],
    },
    {
      version: '1.140.3',
      date: '2027-01-02',
      title: 'Voorbereiding voor de website in de Hub',
      items: [],
    },
    {
      version: '1.140.2',
      date: '2027-01-02',
      title: 'Nieuw inlogscherm',
      items: [
        { text: 'Het inlogscherm ziet er nu uit als het oude inlogscherm van aquatechservice.nl, met de foto en het logo naast het formulier en op een telefoon erboven. Inloggen zelf werkt zoals altijd.' },
      ],
    },
    {
      version: '1.140.1',
      date: '2027-01-02',
      title: 'Meldingen komen aan op de telefoon',
      items: [
        { text: 'Meldingen van de mobiele app komen nu aan op iPhone en Android. De proefmelding gaat direct weg en het scherm zegt wat er misgaat als hij niet verstuurd kan worden.', for: ['mobiel.app'] },
      ],
    },
    {
      version: '1.140.0',
      date: '2027-01-02',
      title: 'Aanvragen en websitecijfers in de mobiele app',
      items: [
        { text: 'In de mobiele app staat nu Aanvragen: de aanvragen van beide sites in één lijst, met het hele gesprek, foto\'s en bestanden. Je antwoordt de klant direct vanaf je telefoon en zet de aanvraag op afgehandeld.', for: ['mobiel.klanten'] },
        { text: 'Bij een nieuwe aanvraag krijg je een melding op je telefoon als meldingen aanstaan. Uitzetten kan in de app onder Meldingen.', for: ['klanten.bewerken'] },
        { text: 'De cijfers van de website (bezoek en Google) staan nu ook in de mobiele app, onder Cijfers website.', for: ['mobiel.rapportages'] },
      ],
    },
    {
      version: '1.139.1',
      date: '2027-01-01',
      title: 'Oude webshop gebruikt het geheugen van de grotere server',
      items: [],
    },
    {
      version: '1.139.0',
      date: '2027-01-01',
      title: 'Meer afbeeldingen per artikel, met een hoofdfoto',
      items: [
        { text: 'Een artikel kan nu meer afbeeldingen hebben. Met "+ Afbeeldingen toevoegen" kies je er meer tegelijk; bestaande afbeeldingen blijven staan. De "★ Hoofdfoto" staat in de webshop overal vooraan en de volgorde verander je door te slepen.', for: ['artikelen.volledig'] },
        { text: 'Een subartikel zonder eigen afbeeldingen toont altijd de afbeeldingen van het hoofdproduct, ook als je die later verandert.', for: ['artikelen.volledig'] },
        { text: 'De productpagina in de webshop toont alle afbeeldingen: de hoofdfoto groot, met de andere foto\'s er klein onder.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.138.0',
      date: '2027-01-01',
      title: 'Levertijd in werkdagen, ook als bereik',
      items: [
        { text: 'Bij een artikel met "In nalevering" vul je de levertijd nu in werkdagen in, als één getal of als bereik zoals 5-10. Dat kan ook bij "Bulk bewerken".', for: ['artikelen.volledig'] },
        { text: 'De webshop toont elke levertijd nu in werkdagen: "Leverbaar in 5-10 werkdagen". Ook de levertijden bij Beheer > Webshop > Verzenden tellen nu als werkdagen; controleer daar je getallen.', for: ['beheer'] },
        { text: 'Achter elke levertijd in de webshop staat een "?" met uitleg. De tekst pas je één keer aan bij Beheer > Webshop > Verzenden.', for: ['beheer'] },
      ],
    },
    {
      version: '1.137.0',
      date: '2026-12-31',
      title: 'Standaardwaarde voor specificaties per categorie',
      items: [
        { text: 'Bij Beheer > Artikelen: specificaties vul je per kenmerk een standaardwaarde in. Die geldt meteen voor alle artikelen in de categorie en de subcategorieën die zelf geen waarde hebben, ook in de webshop.', for: ['artikelen.volledig'] },
        { text: 'Op het artikel staat een standaardwaarde grijs en cursief. Een eigen waarde op het artikel of de variant gaat altijd voor.', for: ['artikelen.inzien'] },
      ],
    },
    {
      version: '1.136.0',
      date: '2026-12-31',
      title: 'Uitleg voor de klant bij specificaties',
      items: [
        { text: 'Bij Beheer > Artikelen: specificaties kun je per kenmerk een "Uitleg voor de klant" invullen. In de webshop staat dan een "?" achter dat kenmerk, op elk product en bij het filter. Leeg betekent geen "?".', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.135.0',
      date: '2026-12-31',
      title: 'Kenmerken opzoeken in het blok Specificaties',
      items: [
        { text: 'De knop "Kenmerken opzoeken" staat nu in het blok "Specificaties" van een artikel. Er wordt op internet alleen gezocht naar de kenmerken van de categorie die nog leeg zijn. Onder elk veld staat een link naar de webpagina. Er wordt pas iets bewaard als je op "Opslaan" klikt.', for: ['artikelen.bewerken'] },
      ],
    },
    {
      version: '1.134.0',
      date: '2026-12-31',
      title: 'Cijfers van de website in de Hub',
      items: [
        { text: 'Bij Aquatechservice > Websitecijfers zie je hoeveel mensen aquatechservice.nl bezoeken, hoeveel aanvragen daaruit komen en waarop ze jullie in Google vinden.', for: ['rapportages.inzien'] },
      ],
    },
    {
      version: '1.133.0',
      date: '2026-12-31',
      title: 'Specificaties ophalen uit PDF of foto',
      items: [
        { text: 'In het blok "Specificaties" van een artikel staat de knop "Informatie ophalen uit PDF of foto". De lege velden worden ingevuld met wat er in de PDF\'s en op de foto staat, in de juiste eenheid en per variant. Je ziet waar elke waarde vandaan komt en wat je moet controleren. Er wordt pas iets bewaard als je op "Opslaan" klikt.', for: ['artikelen.bewerken'] },
        { text: 'De tabel "Specificaties" in de webshop toont alleen nog de kenmerken van de categorie, in de volgorde van de categorie. Een artikel zonder ingevulde kenmerken houdt zijn oude lijst.', for: ['artikelen.inzien'] },
      ],
    },
    {
      version: '1.132.0',
      date: '2026-12-31',
      title: 'Zien wat eerder speelde bij een aanvraag',
      items: [
        { text: 'Bij een aanvraag staat "Eerder gehad": eerdere aanvragen van dezelfde klant, over hetzelfde artikel of met dezelfde vraag, en wat jullie ervan leerden.', for: ['klanten.inzien'] },
        { text: 'Handel je een aanvraag af, dan kun je in één zin bewaren wat jullie ervan leerden. Bij een volgende vraag zet je die zin met één klik in het antwoord.', for: ['klanten.bewerken'] },
        { text: 'Alle lessen staan bij Aanvragen > Geleerd. Er staan geen klantgegevens in en ze blijven bewaard.', for: ['klanten.inzien'] },
      ],
    },
    {
      version: '1.131.0',
      date: '2026-12-31',
      title: 'Aanvragen beantwoorden vanuit de Hub',
      items: [
        { text: 'Beantwoord een aanvraag in de Hub zelf. De klant krijgt een gewone mail van aanvraag@aquatechshop.nl of aanvraag@aquatechservice.nl.', for: ['klanten.bewerken'] },
        { text: 'Het hele gesprek staat bij de aanvraag: het formulier, jullie antwoorden en wat de klant terugmailt, met bijlagen. Een nieuwe mail aan een van die adressen wordt vanzelf een aanvraag.', for: ['klanten.inzien'] },
        { text: 'Antwoordt de klant, dan gaat de aanvraag weer open en krijgt de behandelaar een pushmelding.', for: ['klanten.inzien'] },
        { text: 'Koppel de twee postvakken bij Beheer > Koppelingen > Websites. Op een testomgeving staat dit uit.', for: ['beheer'] },
      ],
    },
    {
      version: '1.130.1',
      date: '2026-12-31',
      title: 'Voorbereid: een echte Hub naast de testomgeving',
      items: [
        { text: 'Er kan nu een echte Hub naast de testomgeving op dezelfde server draaien. Die begint met de artikelen, leveranciers, prijzen en instellingen van de testomgeving, zonder testklanten en testbestellingen.', for: ['beheer'] },
        { text: 'Staat de module Webshop uit, dan opent het hoofdadres meteen de Hub en zijn de winkelpagina\'s niet te vinden.', for: ['beheer'] },
      ],
    },
    {
      version: '1.130.0',
      date: '2026-12-31',
      title: 'Aanvragen van de oude webshop in de Hub',
      items: [
        { text: 'De Hub kan ook ontvangen wat bezoekers van de oude webshop vragen met het contactformulier en het formulier voor een zakelijk account. Die staan bij Aanvragen > Aquatechshop, met de soort "Zakelijk account" voor het tweede formulier.', for: ['klanten.inzien'] },
      ],
    },
    {
      version: '1.129.0',
      date: '2026-12-31',
      title: 'Aanvragen van aquatechservice.nl in de Hub',
      items: [
        { text: 'De Hub kan aanvragen van een andere website ontvangen, met adres en foto. Die staan dan bij Aanvragen > Aquatechservice, met de datum waarop de klant ze verstuurde.', for: ['klanten.inzien'] },
        { text: 'Nieuw scherm Beheer > Koppelingen > Websites: maak hier per website het token waarmee die aanvragen doorstuurt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.128.1',
      date: '2026-12-31',
      title: 'Meerdere kenmerken tegelijk bij een categorie',
      items: [
        { text: 'Bij Beheer > Artikelen: specificaties vink je nu meerdere kenmerken aan en voeg je ze in één keer toe aan een categorie. Je kunt zoeken en alles tegelijk selecteren.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.128.0',
      date: '2026-12-31',
      title: 'Zien en kiezen wat bij Aquatechshop en Aquatechservice hoort',
      items: [
        { text: 'Het menu laat zien wat bij Aquatechshop hoort (blauw), wat bij Aquatechservice (oranje) en wat voor allebei is. Bovenin kies je Beide, Aquatechshop of Aquatechservice; op een smal scherm staat die keuze in het menu.' },
        { text: 'Kies je een onderdeel, dan verdwijnt het andere uit je menu en staan offertes, bestellingen, werkorders en facturen meteen op de juiste soort. De Hub onthoudt je keuze.' },
        { text: 'Klantdossiers staat nu onder Installatie, en linksboven staat voortaan de naam AquaTech Hub.' },
        { text: 'Typ je door in de notitie van een aanvraag terwijl die wordt opgeslagen, dan blijft staan wat je typt.', for: ['klanten.bewerken'] },
      ],
    },
    {
      version: '1.127.0',
      date: '2026-12-31',
      title: 'Updates zonder onderbreking',
      items: [
        { text: 'Een update van AquaTech Hub is niet meer te merken: de app en de webshop blijven gewoon bereikbaar terwijl de nieuwe versie wordt klaargezet.' },
        { text: 'Werkt een nieuwe versie niet goed, dan krijgt niemand haar te zien en draait de huidige versie door. Beheer > Systeem > Updates laat zien hoe lang de site bij de laatste update niet bereikbaar was; dat hoort 0 seconden te zijn.', for: ['systeem.inzien'] },
      ],
    },
    {
      version: '1.126.0',
      date: '2026-12-31',
      title: 'Aanvragen van klanten in de Hub',
      items: [
        { text: 'Nieuw kopje Aanvragen in het menu, met een lijst per website: Aquatechshop en Aquatechservice. Vragen via het contactformulier van de webshop komen nu ook hier binnen, met nummer, status en behandelaar.', for: ['klanten.inzien'] },
        { text: 'Een vraag van een bekende klant staat meteen bij die klant. Een afgehandelde aanvraag wordt na 12 maanden verwijderd.', for: ['klanten.inzien'] },
      ],
    },
    {
      version: '1.125.7',
      date: '2026-12-31',
      title: 'Oude webshop beter leesbaar en beter vindbaar op alle pagina\'s',
      items: [],
    },
    {
      version: '1.125.6',
      date: '2026-12-31',
      title: 'Pijltje naar boven staat los van de WhatsApp-knop',
      items: [],
    },
    {
      version: '1.125.5',
      date: '2026-12-31',
      title: 'Oude webshop toont het eerste beeld nog sneller',
      items: [],
    },
    {
      version: '1.125.4',
      date: '2026-12-31',
      title: 'Kleine teksten in de oude webshop zijn beter leesbaar',
      items: [],
    },
    {
      version: '1.125.3',
      date: '2026-12-31',
      title: 'Productpagina\'s van de oude webshop zonder Stripe',
      items: [],
    },
    {
      version: '1.125.2',
      date: '2026-12-31',
      title: 'Sitediagnose van de oude webshop zonder vals alarm',
      items: [],
    },
    {
      version: '1.125.1',
      date: '2026-12-31',
      title: 'Makkelijker bestellen in de oude webshop',
      items: [],
    },
    {
      version: '1.125.0',
      date: '2026-12-31',
      title: 'Oude webshop is beter toegankelijk',
      items: [],
    },
    {
      version: '1.124.9',
      date: '2026-12-31',
      title: 'Productfoto in de oude webshop staat er direct',
      items: [],
    },
    {
      version: '1.124.8',
      date: '2026-12-31',
      title: 'WordPress-shop: back-ups ook thuis bewaard',
      items: [],
    },
    {
      version: '1.124.7',
      date: '2026-12-31',
      title: 'WordPress-shop: de statusmonitor let op het afrekenen',
      items: [],
    },
    {
      version: '1.124.6',
      date: '2026-12-31',
      title: 'WordPress-shop: registreren en reviews beschermd tegen bots',
      items: [],
    },
    {
      version: '1.124.5',
      date: '2026-12-31',
      title: 'WordPress-shop: formulieren beschermd tegen bots',
      items: [],
    },
    {
      version: '1.124.4',
      date: '2026-12-30',
      title: 'WordPress-shop: statusmonitor die ook de mail controleert',
      items: [],
    },
    {
      version: '1.124.3',
      date: '2026-12-30',
      title: 'WordPress-shop: rustiger menu in het beheer',
      items: [],
    },
    {
      version: '1.124.2',
      date: '2026-12-30',
      title: 'Terugzetten van plugins in de WordPress-shop is te hervatten',
      items: [],
    },
    {
      version: '1.124.1',
      date: '2026-12-30',
      title: 'Uitleg bij velden ook voor schermlezers',
      items: [
        { text: 'Een schermlezer leest de uitleg achter het vraagteken nu overal voor bij het veld zelf.' },
      ],
    },
    {
      version: '1.124.0',
      date: '2026-12-30',
      title: 'WordPress-shop: productpagina\'s sneller in beeld',
      items: [],
    },
    {
      version: '1.123.9',
      date: '2026-12-30',
      title: 'Uitleg achter een vraagteken bij KPI\'s, Modules, Zoekmachines en rechten',
      items: [
        { text: 'Ook bij Beheer > KPI\'s, Modules, Zoekmachines en bij de rechten van een rol of gebruiker staat de uitleg nu achter het vraagteken naast de naam.', for: ['beheer'] },
      ],
    },
    {
      version: '1.123.8',
      date: '2026-12-30',
      title: 'Plugins van de WordPress-shop bijwerken, tweede stap',
      items: [],
    },
    {
      version: '1.123.7',
      date: '2026-12-30',
      title: 'Uitleg bij velden achter een vraagteken',
      items: [
        { text: 'De uitleg bij velden, vinkjes en keuzes staat niet meer vast in beeld. Hij zit achter een klein vraagteken naast de naam van het veld: wijs het aan, klik of tik erop.' },
        { text: 'Huidige waarden, berekende waarden, waarschuwingen en foutmeldingen blijven gewoon zichtbaar.' },
      ],
    },
    {
      version: '1.123.6',
      date: '2026-12-30',
      title: 'WordPress-shop: lichter, en meten pas na toestemming',
      items: [],
    },
    {
      version: '1.123.5',
      date: '2026-12-30',
      title: 'Google Ads en Tag Manager in de webshop',
      items: [
        { text: 'Bij Beheer > Koppelingen > Google en meten vul je de ID\'s in van Google Analytics, Clarity, Google Ads en Google Tag Manager. Aanzetten doe je bij Beheer > Modules.', for: ['instellingen.inzien'] },
        { text: 'Bezoekers van de webshop kiezen apart of ze Marketing toestaan. Zonder toestemming laadt er niets. Een bestelling telt één keer als aankoop, zonder klantgegevens.', for: ['instellingen.inzien'] },
      ],
    },
    {
      version: '1.123.4',
      date: '2026-12-30',
      title: 'WooCommerce in de WordPress-shop bijwerken, eerste stap',
      items: [],
    },
    {
      version: '1.123.3',
      date: '2026-12-30',
      title: 'Productpagina in de webshop laadt sneller',
      items: [
        { text: 'De productpagina van de webshop laadt een kleinere, even scherpe foto en toont die als eerste.' },
        { text: 'De app maakt de kleinere foto\'s vanzelf op de achtergrond, ook voor bestaande artikelen. Hoeveel er nog te doen zijn, staat bij Artikelen > Import en export.', for: ['artikelen.volledig'] },
      ],
    },
    {
      version: '1.123.2',
      date: '2026-12-30',
      title: 'WordPress-shop: lichtere homepagina en productpagina\'s',
      items: [],
    },
    {
      version: '1.123.1',
      date: '2026-12-30',
      title: 'Beheer van de WordPress-shop sneller, tweede stap',
      items: [],
    },
    {
      version: '1.123.0',
      date: '2026-12-30',
      title: 'Uitlopende artikelen',
      items: [
        { text: 'Nieuw vinkje "Uitlopend" op een artikel of subartikel, ook via "Bulk bewerken". Zo\'n artikel wordt niet meer bijbesteld en is te koop zolang de voorraad strekt. Is alles verkocht en geleverd, dan gaat het vanzelf naar het archief. Komt er weer voorraad, dan komt het artikel terug.', for: ['artikelen.inzien'] },
        { text: 'Van een uitlopend artikel kun je niet meer bestellen of offreren dan er vrij op voorraad is.', for: ['verkooporders.inzien'] },
        { text: 'In de webshop staat "Uitlopend" achter de voorraad van zo\'n artikel.' },
      ],
    },
    {
      version: '1.122.0',
      date: '2026-12-30',
      title: 'Meting van het trage beheer in de WordPress-shop',
      items: [],
    },
    {
      version: '1.121.9',
      date: '2026-12-30',
      title: 'Beheer van de WordPress-shop sneller',
      items: [],
    },
    {
      version: '1.121.8',
      date: '2026-12-30',
      title: 'WordPress-shop reageert meteen op kliks',
      items: [],
    },
    {
      version: '1.121.7',
      date: '2026-12-30',
      title: 'Servertaken-commando op de VPS blijft vanzelf actueel',
      items: [
        { text: 'De waarschuwing over de serverbestanden in Bewaking noemt nu het volledige commando voor de VPS, met sudo.', for: ['beheer'] },
      ],
    },
    {
      version: '1.121.6',
      date: '2026-12-30',
      title: 'Scherm Updates leesbaar, met het juiste commando',
      items: [
        { text: 'Op Beheer > Systeem > Updates staan versie, datum en schijfruimte weer op één regel, onder hun naam.', for: ['beheer'] },
        { text: 'Op de VPS staat bij Servertaken nu het korte commando voor die server zelf, met erbij dat het niet voor de Proxmox-host is.', for: ['beheer'] },
      ],
    },
    {
      version: '1.121.5',
      date: '2026-12-30',
      title: 'Zien of de sleutels voor herstel kloppen',
      items: [
        { text: 'Bij Beheer > Systeem > Back-ups staat nu bij elke sleutel voor herstel of de Proxmox dezelfde heeft. Is dat niet zo, dan waarschuwt Bewaking.', for: ['systeem.inzien'] },
      ],
    },
    {
      version: '1.121.4',
      date: '2026-12-30',
      title: 'Back-up zichtbaar in de statusmonitor',
      items: [],
    },
    {
      version: '1.121.3',
      date: '2026-12-30',
      title: 'Duidelijke melding als inrichten met Microsoft niet lukt',
      items: [
        { text: 'Lukt "Automatisch inrichten met Microsoft" niet, dan zie je nu de reden in plaats van alleen "Er ging iets mis". Dat geldt voor mail en voor inloggen.', for: ['beheer'] },
        { text: 'Op een testomgeving staat bij Microsoft 365 welke mail echt weggaat: alleen mail die je zelf met een knop verstuurt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.121.2',
      date: '2026-12-30',
      title: 'Kopie van de back-ups op de Proxmox',
      items: [
        { text: 'De back-ups van de server worden elk uur ook op de Proxmox bewaard. Bij Beheer > Systeem > Back-ups zie je of dat lukt, en Bewaking waarschuwt als er een dag geen goede kopie is gemaakt.', for: ['systeem.inzien'] },
      ],
    },
    {
      version: '1.121.1',
      date: '2026-12-30',
      title: 'Tweede stap overlaten aan Microsoft',
      items: [
        { text: 'Bij Beheer > Koppelingen > Microsoft (inloggen) kun je de tweede stap overlaten aan Microsoft. Wie met Microsoft inlogt, hoeft dan geen code uit de app meer in te vullen. Zet dit alleen aan als Microsoft voor al je accounts een tweede stap verplicht.', for: ['beheer'] },
      ],
    },
    {
      version: '1.121.0',
      date: '2026-12-30',
      title: 'Inloggen met Microsoft',
      items: [
        { text: 'Je kunt inloggen met Microsoft aanzetten bij Beheer > Koppelingen > Microsoft (inloggen). Alleen accounts van je eigen organisatie worden toegelaten.', for: ['beheer'] },
        { text: 'Staat het aan, dan koppel je in Mijn profiel je Microsoft-account en log je daarna in met de knop "Inloggen met Microsoft". Vroeg Microsoft al om een tweede stap, dan is de code uit je app niet meer nodig.' },
      ],
    },
    {
      version: '1.120.0',
      date: '2026-12-28',
      title: 'Lijsten blijven staan zoals je ze achterliet',
      items: [
        { text: 'Elke lijst onthoudt je zoekopdracht, filters, sortering en pagina als je teruggaat of ververst.' },
        { text: 'Een link naar een gefilterde lijst kun je delen. Je collega ziet dezelfde lijst.' },
        { text: 'Het zoekveld links vindt nu ook bestellingen, op nummer en naam.', for: ['verkooporders.inzien'] },
        { text: 'De klantkaart toont de laatste tien bestellingen van de klant.', for: ['verkooporders.inzien'] },
        { text: 'Het zoekveld links vindt nu ook inkooporders, zendingen en leveranciers. Zoeken op referentie, container of BL-nummer werkt ook.', for: ['inkoop.inzien'] },
      ],
    },
    {
      version: '1.119.1',
      date: '2026-12-28',
      title: 'Verzendprijs precies zoals ingevuld',
      items: [
        { text: 'Een particuliere klant betaalt de verzendprijs incl. btw precies zoals die is ingesteld. Een prijs van € 10,00 werd € 9,99 en € 14,95 werd € 14,96. Bestaande bestellingen en facturen blijven zoals ze zijn.', for: ['webshop.inzien'] },
      ],
    },
    {
      version: '1.119.0',
      date: '2026-12-28',
      title: 'Makkelijker bestellen in de webshop',
      items: [
        { text: '"In winkelwagen" laat je op de pagina staan. Je ziet "Toegevoegd" en een link naar de winkelwagen.' },
        { text: 'Prijs en specificaties filter je samen met één knop, die in beeld blijft.' },
        { text: 'Een aanbieding staat ook op de productkaart, met de oude prijs en de laatste dag.' },
        { text: '"Meest verkocht" op de startpagina toont wat echt het meest besteld is en op voorraad ligt.' },
        { text: 'Afrekenen en de bestelling tonen altijd precies hetzelfde bedrag en dezelfde btw.' },
        { text: 'Bij een bestelling stel je met één klik een vraag. Het bestelnummer staat dan al in het contactformulier.' },
        { text: 'Zoeken en pagina\'s openen gaat sneller.' },
        { text: '"Bewerken in beheer" op een productpagina opent meteen dat artikel.', for: ['artikelen.inzien'] },
        { text: 'Grote foto\'s voor de webshop worden bij het uploaden vanzelf kleiner gemaakt.', for: ['beheer'] },
        { text: 'Het EAN-nummer van een artikel gaat mee in de productfeed voor Google.', for: ['beheer'] },
      ],
    },
    {
      version: '1.118.0',
      date: '2026-12-28',
      title: 'Werkbon zonder verbinding en voorraad die klopt',
      items: [
        { text: 'Uren en materiaal boeken in de mobiele app kan nu ook zonder verbinding. De boeking wacht op je telefoon en wordt vanzelf één keer geboekt.', for: ['werkorders.inzien'] },
        { text: 'Je werkrapport, snelle offerte en gesprek zijn terug nadat de app dicht was.', for: ['werkorders.inzien'] },
        { text: 'Op de werkbon vul je je uren in met "Volgens planning" en haal je een eigen boeking weg.', for: ['werkorders.inzien'] },
        { text: 'De voorraad en de waarde zijn te bekijken op een datum die je kiest, ook in Excel.', for: ['voorraad.inzien'] },
        { text: 'Gereserveerd laat zien voor welke order en klant iets vaststaat, en Mutaties linkt naar het document erachter.', for: ['voorraad.inzien'] },
        { text: 'Na een ontvangst zie je welke orders op deze goederen wachtten. De oudste order is het eerst aan de beurt.', for: ['voorraad.inzien'] },
        { text: 'Een telling kan alleen de locaties bevatten die je kiest.', for: ['voorraad.inzien'] },
      ],
    },
    {
      version: '1.117.3',
      date: '2026-12-28',
      title: 'WordPress-shop houdt altijd de laatste werkende instellingen',
      items: [],
    },
    {
      version: '1.117.2',
      date: '2026-12-28',
      title: 'Facturen op tijd betaald en klaar voor livegang',
      items: [
        { text: 'Een klant krijgt alleen nog een herinnering voor een factuur die hij echt heeft. Bij Facturen kies je de status "Nog niet verstuurd" om te zien welke nog weg moeten. Ze staan ook op het overzicht bij Openstaande taken.', for: ['facturen.inzien'] },
        { text: 'Geef je een factuur op papier mee, vink dat dan aan op de factuur. Met "Geen herinnering tot" pauzeer je de herinneringen van één factuur.', for: ['facturen.bewerken'] },
        { text: 'Vink meerdere facturen aan en zet ze met "Betaald op …" in één keer op betaald.', for: ['facturen.bewerken'] },
        { text: 'Kwam een mail over een offerte, factuur, bestelling, inkooporder of afspraak niet aan, dan staat hij op het overzicht bij Openstaande taken. Met "Opnieuw versturen" probeer je het nog een keer.' },
        { text: 'Een verkooporder die vooraf per bank betaald wordt, krijgt na zeven dagen één herinnering met de betaalgegevens.', for: ['webshop.inzien'] },
        { text: 'Na het terugzetten van een back-up zie je welke gegevens daarna nog zijn gemaakt en dus opnieuw moeten. De lijst is ook als Excel te downloaden.', for: ['beheer'] },
        { text: 'Back-ups toont de vingerafdrukken van de sleutels voor herstel, zodat je ze met de wachtwoordkluis kunt vergelijken.', for: ['beheer'] },
        { text: 'Bewaking let op de grootte van de database en waarschuwt als de bestanden op de server ouder zijn dan de app. Updates laat zien hoe lang de app bij de laatste update weg was.', for: ['beheer'] },
        { text: 'Klant wissen verwijdert nu ook eigen prijsafspraken, de gebruikersnaam, de notitie bij een terugbetaling en de bezorgtijden van een transport.', for: ['klanten.inzien'] },
      ],
    },
    {
      version: '1.117.1',
      date: '2026-12-28',
      title: 'WordPress-shop probeert nieuwe instellingen eerst uit zonder bezoekers',
      items: [],
    },
    {
      version: '1.117.0',
      date: '2026-12-28',
      title: 'Offertes opvolgen en verkooporders aanpassen',
      items: [
        { text: 'In de lijst Offertes filter je op offertes die binnenkort verlopen, al verlopen zijn, of akkoord zijn zonder dat er iets mee gedaan is. De laatste staan ook als taak op het dashboard.', for: ['offertes.inzien'] },
        { text: 'Vink offertes aan en verleng hun geldigheid in één keer.', for: ['offertes.bewerken'] },
        { text: 'Een concept meldt dat artikelprijzen zijn gewijzigd en werkt ze bij als je dat wilt.', for: ['offertes.bewerken'] },
        { text: 'Een verwijderde regel zet je terug met "Ongedaan maken".', for: ['offertes.bewerken'] },
        { text: 'Je ziet wanneer een klant een herinnering krijgt en zet die per offerte uit.', for: ['offertes.bewerken'] },
        { text: 'Een verwijderde offerte haal je terug via het filter "Verwijderd".', for: ['offertes.volledig'] },
        { text: 'Een klant met een verlopen offerte vraagt met één knop een nieuwe aan.' },
        { text: 'Pas het afleveradres, e-mailadres en telefoonnummer van een bestelling aan zolang die niet verzonden is.', for: ['verkooporders.bewerken'] },
        { text: 'Bij het wijzigen van een bestelling zie je de nieuwe prijzen en het totaal voordat je opslaat.', for: ['verkooporders.bewerken'] },
        { text: 'Verstuur de bevestiging opnieuw, of maak met "Opnieuw bestellen" een nieuwe bestelling van een oude.', for: ['verkooporders.bewerken'] },
        { text: 'Bij annuleren krijgt de klant een mail met de reden, als je dat wilt.', for: ['verkooporders.volledig'] },
        { text: 'Filter bestellingen op periode en op "Wacht op betaling". Bestellingen die op betaling wachten staan ook als taak op het dashboard.', for: ['verkooporders.inzien'] },
        { text: 'Een klant krijgt een mail als een niet betaalde webshopbestelling vervalt.' },
      ],
    },
    {
      version: '1.116.5',
      date: '2026-12-28',
      title: 'WordPress-shop blijft open tijdens nieuwe instellingen en toont nooit een foutpagina van Cloudflare',
      items: [],
    },
    {
      version: '1.116.4',
      date: '2026-12-28',
      title: 'WordPress-shop houdt pagina\'s langer vast en ververst ze bij een wijziging',
      items: [],
    },
    {
      version: '1.116.3',
      date: '2026-12-28',
      title: 'WordPress-shop sneller met een paginacache',
      items: [],
    },
    {
      version: '1.116.2',
      date: '2026-12-28',
      title: 'WordPress-shop zonder fout 502 bij meer bezoekers',
      items: [],
    },
    {
      version: '1.116.1',
      date: '2026-12-28',
      title: 'Werkorders en mobiele app raken geen invoer meer kwijt',
      items: [
        { text: 'Factuur maken en Werkbon / PDF slaan eerst op wat je hebt ingevuld. Waarschuwingen bij het maken van de factuur zie je op het concept.', for: ['werkorders.inzien'] },
        { text: 'Heeft een collega de werkorder intussen gewijzigd, dan blijft bij Opnieuw laden staan wat je zelf had ingevuld.', for: ['werkorders.inzien'] },
        { text: 'Verlaat je een werkorder met ingevulde uren, materiaal, meerwerk, nacalculatie of een bericht aan de klant, dan vraagt AquaTech dat eerst.', for: ['werkorders.inzien'] },
        { text: 'Uren of materiaal die na het herstellen van de verbinding niet geboekt konden worden, staan met de reden op Vandaag en op het startscherm van de mobiele app.', for: ['werkorders.inzien'] },
        { text: 'Een klus van meer dagen verschuift in zijn geheel, ook als je hem op de tweede dag oppakt. Staat de planning op één uitvoerder, dan krijgt een klus zonder uitvoerder die meteen.', for: ['planning.inzien'] },
        { text: 'Een klant kan een afspraak alleen bevestigen voor het moment dat hij ziet. Is die verzet, dan ziet hij eerst het nieuwe moment.', for: ['planning.inzien'] },
        { text: 'Op de werkbon kies je bij uren Werk, Reistijd of Meerwerk. De mobiele app vraagt het voordat ingevulde tekst verdwijnt, en zegt het als uitloggen niet lukt.', for: ['mobiel.app'] },
        { text: 'Nieuwe herstelcodes maken vraagt je wachtwoord en een code uit je authenticator-app.' },
      ],
    },
    {
      version: '1.116.0',
      date: '2026-12-28',
      title: 'De planner werkt nu goed op de telefoon',
      items: [
        { text: 'Een bezoeker zonder account maakt op zijn telefoon in drie stappen een beregeningsplan met prijs: maten van de tuin, water uit de kraan, plan. Zelf tekenen of een foto gebruiken kan ook.', for: ['plannen.inzien', 'webshop.inzien'] },
        { text: 'Het tekenscherm op de telefoon heeft meer ruimte: de knoppen staan niet meer over de stappen heen en na elk getekend vlak komt het paneel terug.', for: ['plannen.inzien'] },
      ],
    },
    {
      version: '1.115.6',
      date: '2026-12-28',
      title: 'WordPress-shop terugzetten in onderhoudsmodus',
      items: [],
    },
    {
      version: '1.115.5',
      date: '2026-12-28',
      title: 'WordPress-shop controleert de mailserver',
      items: [],
    },
    {
      version: '1.115.4',
      date: '2026-12-28',
      title: 'WordPress-shop met een wit beheerscherm',
      items: [],
    },
    {
      version: '1.115.3',
      date: '2026-12-28',
      title: 'WordPress-shop meldt een tunnel zonder verbinding',
      items: [],
    },
    {
      version: '1.115.2',
      date: '2026-12-28',
      title: 'WordPress-shop terugzetten gaat minder snel mis',
      items: [],
    },
    {
      version: '1.115.1',
      date: '2026-12-28',
      title: 'WordPress-shop in eigen containers op de VPS',
      items: [
        { text: 'In Beheer > Systeem > Updates staat een nieuwe servertaak voor de VPS. Die zet de huidige WordPress-shop vanuit een Duplicator-back-up klaar in eigen containers, los van AquaTech.', for: ['beheer'] },
      ],
    },
    {
      version: '1.115.0',
      date: '2026-12-28',
      title: 'Inkoopprijzen kloppen en de webshop is sneller en vollediger',
      items: [
        { text: 'De prijs van een leverancier bij het artikel volgt nu wat je bij ontvangst of factuur echt betaalde. Een regel zonder prijs verandert niets.', for: ['inkoop.inzien'] },
        { text: 'Levert een leverancier rechtstreeks bij de klant, dan rond je de inkooporder af met "Geleverd bij klant". De voorraad verandert dan niet.', for: ['inkoop.inzien'] },
        { text: 'Kies je op een inkooporder een andere leverancier, dan krijgen de regels zijn prijzen en artikelnummers. Wat je zelf typte, blijft staan.', for: ['inkoop.inzien'] },
        { text: 'Leest AquaTech een document dat in verpakkingen telt, dan rekent het aantal en prijs om naar stuks.', for: ['inkoop.inzien'] },
        { text: 'De verwachte aankomst van een schip telt alleen nog mee als het schip echt naar de loshaven vaart.', for: ['inkoop.inzien'] },
        { text: 'Zoeken in de webshop telt alle treffers mee in de filters en heeft pagina\'s. De groothandellijst zoekt en bladert ook door duizenden artikelen.', for: ['webshop.inzien'] },
        { text: 'Verandert de naam of de code van een artikel, dan stuurt het oude adres in de webshop door naar het nieuwe.', for: ['webshop.inzien'] },
        { text: 'Een concept in de pagina-editor bewaart ook blokken en vragen die nog niet af zijn. "Vorige versie terugzetten" vraagt eerst om een bevestiging.', for: ['webshop.inzien'] },
        { text: 'Wijzigt een klant zijn e-mailadres, naam of telefoonnummer in Mijn profiel, dan verandert de klantkaart mee.', for: ['klanten.inzien'] },
        { text: 'De webshop werkt beter op de telefoon en met het toetsenbord: tabellen noemen hun kolommen, en het menu opent en sluit met Enter en Escape.' },
      ],
    },
    {
      version: '1.114.9',
      date: '2026-12-28',
      title: 'Klantgegevens, privacy en toegang nagelopen',
      items: [
        { text: 'Klant wissen ruimt nu ook vrije teksten op in betaalmomenten, meldingen, gewijzigde bestellingen, inkooporders, transportopdrachten en conceptfacturen, en vindt het beregeningsplan achter een offerte of werkorder. Staat er nog een factuur open, dan zie je dat vooraf.', for: ['klanten.inzien'] },
        { text: 'Sla je een klant op die een zakelijk account heeft aangevraagd, dan blijven de bedrijfsnaam en nummers van de aanvraag staan.', for: ['klanten.bewerken'] },
        { text: 'Een factuur zonder klantkaart en zonder e-mailadres komt niet meer terecht bij een debiteur die toevallig dezelfde naam heeft.', for: ['facturen.inzien'] },
        { text: 'Een tekening die iemand zonder account instuurt, valt nu ook onder Gastgegevens en onder de bewaartermijn.', for: ['beheer'] },
        { text: 'Losse records terugzetten: iets uit de prullenbak komt weer terug, een geaccepteerde offerte houdt haar akkoord, en een gewiste klant komt nooit meer terug.', for: ['beheer'] },
        { text: 'De mail met een seizoensherinnering heeft een werkende knop naar de contactpagina en een link om de mails te stoppen.', for: ['beheer'] },
        { text: 'Een beheerder die de uitnodiging nog niet heeft gebruikt, telt niet mee als tweede beheerder.', for: ['beheer'] },
        { text: 'Overal uitloggen stopt nu ook de meldingen van de mobiele app op je andere telefoons. Uitloggen via het menu stopt ze op deze telefoon.' },
        { text: 'Na vijf foute inlogcodes achter elkaar moet je even wachten en krijg je een mail.' },
        { text: 'Een AI-app die dezelfde offerte of werkorder kort na elkaar nog eens wil maken, vraagt eerst of dat klopt. Het koppelscherm zegt nu ook dat een app direct kan boeken.' },
      ],
    },
    {
      version: '1.114.8',
      date: '2026-12-28',
      title: 'Orderpicken en voorraad tellen betrouwbaarder',
      items: [
        { text: 'Tel je via Voorraad boeken, Mutatie boeken of Excel, dan telt AquaTech nu ook mee wat al uit het schap is voor een werkorder of een order in picking. Dat materiaal wordt later niet nog een keer afgeboekt.', for: ['voorraad.inzien'] },
        { text: 'Voorraad boeken bewaart je ingevulde aantallen als je een categorie of leverancier erbij kiest, en vraagt iets voordat ingevulde aantallen verdwijnen.', for: ['voorraad.inzien'] },
        { text: 'In Orderpick zie je welke collega een bestelling aan het picken is. Overnemen kan, na een vraag.', for: ['magazijn.inzien'] },
        { text: 'Je voortgang bij het picken blijft een dag bewaard, ook als de pagina opnieuw laadt. De camera werkt nu ook op een iPhone bij het picken.', for: ['magazijn.inzien'] },
        { text: 'Bij Ontvangen en Tellen typ je aantallen zoals overal: 1.250 is duizend tweehonderdvijftig en 1,5 is anderhalf.', for: ['magazijn.inzien'] },
        { text: 'Een GO!-label maak je nu ook nog na Order gepickt, en elke deellevering krijgt haar eigen label.', for: ['magazijn.inzien'] },
      ],
    },
    {
      version: '1.114.7',
      date: '2026-12-28',
      title: 'Nacalculatie en bestellingen betrouwbaarder',
      items: [
        { text: 'De nacalculatie van een werkorder telt meerwerk en uren niet meer dubbel en laat zien wat er nog ontbreekt.', for: ['werkorders.inzien'] },
        { text: 'Een bestelling waarvoor te weinig voorraad is, staat direct in Backorders en telt mee in het Bestelvoorstel.', for: ['verkooporders.inzien'] },
        { text: 'Wordt de rest van een bestelling niet meer geleverd, dan sluit je hem af met "Rest laten vervallen". Wat al betaald was, wordt gecrediteerd en terugbetaald.', for: ['verkooporders.volledig'] },
        { text: 'Een bestelling die helemaal is terugbetaald, kun je nu annuleren.', for: ['verkooporders.volledig'] },
        { text: 'Wijzig je een webshopbestelling, dan volgen staffelprijs en verzendkosten dezelfde regels als bij het afrekenen. Een aantal als "1.250" wordt gelezen als 1250.', for: ['verkooporders.inzien'] },
        { text: 'Een nieuwe bestelling verlaten vraagt eerst of je hem als concept wilt opslaan. Een concept opent weer met alles wat was ingevuld; voorheen kon het leeg openen.', for: ['verkooporders.bewerken'] },
        { text: 'Ontbreekt de factuur van een levering, dan zie je dat op de bestelling en maak je hem met één klik. Terugbetalingen die mislukken of nog niet gecrediteerd zijn, staan bij de openstaande punten.', for: ['facturen.inzien'] },
      ],
    },
    {
      version: '1.114.6',
      date: '2026-12-28',
      title: 'Betere planner, veiligere back-ups en snellere updates',
      items: [
        { text: 'Het automatische ontwerp zet geen sproeiers meer in een huis, terras of border binnen het gazon, en smalle hoeken krijgen altijd water of een melding.', for: ['plannen.inzien', 'beheer'] },
        { text: 'De planner blijft een artikel herkennen nadat de code is gewijzigd, en zegt het als een eigen artikel ontbreekt.', for: ['plannen.inzien', 'beheer'] },
        { text: 'Een ondergrond verwijderen kun je ongedaan maken, en een tekening gaat niet meer verloren bij snel weggaan of inloggen.', for: ['plannen.inzien', 'beheer'] },
        { text: 'Verwijder je een plan dat bij een werkorder hoort, dan houdt de monteur de tekening en de zones. Definitief wissen kan dan niet.', for: ['plannen.inzien', 'beheer'] },
        { text: 'Komt een mail van een offerte, factuur, inkooporder of transportopdracht niet aan bij de mailserver, dan zie je dat op het document.' },
        { text: 'Bewaking waarschuwt als de back-uptaak stilstaat, als een hersteltest mislukt en een maand voordat het geheim van Microsoft 365 verloopt.', for: ['beheer'] },
        { text: 'Bij het terugzetten staat in het venster welke back-up je terugzet.', for: ['beheer'] },
        { text: 'Je krijgt minder snel de melding dat je te veel verzoeken doet.' },
      ],
    },
    {
      version: '1.114.5',
      date: '2026-12-28',
      title: 'Facturen, retouren en offertes betrouwbaarder',
      items: [
        { text: 'Het openstaande bedrag is nu overal hetzelfde: wat er na creditfacturen echt nog open staat, in de lijst, bij debiteuren, in de KPI\'s, in de mail en in de QR-code.', for: ['facturen.inzien'] },
        { text: 'Heeft een collega een conceptfactuur intussen gewijzigd, dan krijg je een melding in plaats van dat zijn werk wordt overschreven. Bij Definitief maken vraagt AquaTech wat er moet gebeuren met een oudere factuurdatum.', for: ['facturen.bewerken'] },
        { text: 'Een retour op een offerte met korting wordt gecrediteerd voor wat de klant echt betaalde.', for: ['verkooporders.inzien'] },
        { text: 'Een offerte verlaten kost geen werk meer: AquaTech slaat eerst op en vraagt alleen iets als opslaan niet kan. Bij een andere klant vraagt AquaTech of de artikelprijzen opnieuw berekend moeten worden.', for: ['offertes.inzien'] },
        { text: 'Is een offerte gewijzigd terwijl de klant hem leest, dan ziet de klant direct de nieuwe versie.', for: ['offertes.inzien'] },
      ],
    },
    {
      version: '1.114.4',
      date: '2026-12-28',
      title: 'Telling afsluiten laat zien wat "Tellen als 0" afboekt',
      items: [
        { text: 'Bij het afsluiten van een telling zie je nu hoeveel niet-getelde regels nog voorraad hebben, wat die samen waard zijn en welke tien de grootste zijn. Zo valt een vergeten stelling op voordat je "Tellen als 0" kiest.', for: ['voorraad.correctie', 'beheer'] },
      ],
    },
    {
      version: '1.114.3',
      date: '2026-12-28',
      title: 'Excel-import, artikelprijzen en vracht betrouwbaarder',
      items: [
        { text: 'Een Excel-bestand dat je in Excel hebt opgeslagen, wordt weer goed ingelezen. Prijzen worden niet meer geweigerd en lange teksten niet meer afgekapt.', for: ['artikelen.inzien', 'beheer'] },
        { text: 'Wijzigt iemand anders of een ontvangst een prijs terwijl jij het artikel open hebt? Dan zie je de nieuwe prijs, blijft staan wat je typte, en wordt er niets ongemerkt teruggezet. Dit werkt ook zo bij Prijsfactor en Prijsafspraken.', for: ['artikelen.inzien', 'beheer'] },
        { text: 'Het gewicht uit Verzendgegevens blijft staan als je daarna het artikel opslaat.', for: ['artikelen.inzien', 'beheer'] },
        { text: 'Prijzen na te kijken werkt ook met meer dan 1.000 voorstellen.', for: ['artikelen.inzien', 'beheer'] },
        { text: 'De tellijst uit Excel waarschuwt als er na het maken van de lijst voorraad is geboekt.', for: ['voorraad.inzien', 'beheer'] },
        { text: 'Vrachtregels voor containers werken weer nadat je bij Vracht de instellingen hebt opgeslagen.', for: ['voorraad.inzien', 'beheer'] },
      ],
    },
    {
      version: '1.114.2',
      date: '2026-12-28',
      title: 'Telling boekt materiaal van werkorders en orders niet meer dubbel af',
      items: [
        { text: 'Een telling houdt nu rekening met materiaal dat al bij een werkorder of order ligt maar nog niet is afgeboekt. In de telling zie je per artikel in de kolom "Uit schap" hoeveel dat is en bij welke werkorder of order.', for: ['voorraad.inzien', 'beheer'] },
        { text: 'Registreer het materiaal van lopende werkorders voordat je de telling afsluit. Wat je pas daarna registreert, telt niet meer mee.', for: ['voorraad.inzien', 'beheer'] },
      ],
    },
    {
      version: '1.114.1',
      date: '2026-12-28',
      title: 'Beveiligingsupdate van een onderdeel',
      items: [],
    },
    {
      version: '1.114.0',
      date: '2026-12-28',
      title: 'Nieuwste AI-modellen en betere planherkenning',
      items: [
        { text: 'Bij Beheer > Koppelingen > AI-sleutel kun je de nieuwste AI-modellen kiezen. Heb je zelf geen model gekozen, dan gebruikt de app voortaan het nieuwste standaardmodel. Een eigen keuze blijft staan.', for: ['beheer'] },
        { text: 'Automatisch herkennen in de planner werkt met een nieuwe opdracht aan de AI: vlakken in vlakken, legenda\'s en maten worden beter uitgelegd. Staat er geen maat op de tekening, dan verzint de AI er geen en vraagt de planner erom.', for: ['plannen.bewerken'] },
      ],
    },
    {
      version: '1.113.1',
      date: '2026-12-28',
      title: 'Korter menu in Beheer en minder schakelaars',
      items: [
        { text: 'Beheer heeft minder menupunten. Kleuren, Documentopmaak en Mail-opmaak staan als tabbladen onder Huisstijl. Betalen en Mollie staan samen bij Koppelingen, onder Betalen (Mollie). Oude links en "Zoek instelling…" werken nog.', for: ['instellingen.inzien'] },
        { text: 'Logboek en Auditlog staan samen onder Systeem, bij Logboeken.', for: ['systeem.inzien'] },
        { text: 'Zakelijke kortingen is weg uit Beheer. Prijsafspraken bepaalt al langer de prijs van zakelijke klanten; er verandert geen prijs.', for: ['instellingen.inzien'] },
        { text: 'Plannen staat alleen nog bij Installatie. Je ziet daar dezelfde plannen van iedereen.', for: ['plannen.alle'] },
        { text: 'De mobiele app heeft nog drie schakelaars: Mobiele app, Pushmeldingen op de telefoon en Klantnotities. Een onderdeel staat aan als de module zelf aan staat. Wil je iets voor iemand verbergen, haal dan het recht uit de rol.', for: ['instellingen.inzien'] },
        { text: 'Verlaat je Instellingen, Kleuren, Documentopmaak, Mail-opmaak, Betalen, Mollie, Microsoft 365 of AI-sleutel met wijzigingen die nog niet zijn opgeslagen, dan vraagt de app eerst of dat klopt.', for: ['instellingen.inzien'] },
      ],
    },
    {
      version: '1.113.0',
      date: '2026-12-28',
      title: 'Rustiger scherm voor een werkorder',
      items: [
        { text: 'Een werkorder opent nu met een samenvatting: bovenaan de volgende stap met één knop, daaronder klant en planning. De rest staat eronder als regels met een korte samenvatting; klik op een regel om hem te openen.', for: ['werkorders.inzien'] },
        { text: 'Klant en planning wijzig je met "Bewerken". Heb je iets getypt, dan staat Opslaan onderaan in beeld en zie je op een dichte regel "Niet opgeslagen".', for: ['werkorders.bewerken'] },
      ],
    },
    {
      version: '1.112.4',
      date: '2026-12-28',
      title: 'Beter vindbaar in Google en plaatspagina\'s',
      items: [
        { text: 'Plaatspagina\'s: maak bij Beheer > Webshop-inhoud > Plaatsen in één keer een pagina voor elke plaats, met één sjabloon. Een plaats komt pas in Google met genoeg eigen tekst; de lijst laat zien wat er mist.', for: ['webshop.inzien'] },
        { text: 'Elk artikel en elke artikelgroep laat zien wat er beter kan voor zoekmachines, met een voorbeeld van het zoekresultaat. "Voorstel van AI" doet nu ook een voorstel voor de titel, het merk en een ontbrekende productomschrijving; jij kiest wat je overneemt.', for: ['artikelen.inzien'] },
        { text: 'De titel, omschrijving en het merk voor zoekmachines die je bij een artikel invult, staan nu echt op de artikelpagina. Het merk staat ook in de productfeed.', for: ['artikelen.inzien'] },
        { text: 'Webshop: de prijsvelden in het filter van een categorie vallen niet meer buiten het kader.' },
        { text: 'Webshop: de tekst op de knop in het blok "Knop met tekst" is weer leesbaar.' },
      ],
    },
    {
      version: '1.112.3',
      date: '2026-12-24',
      title: 'Pagina bewerken slaat na een gesloten vraag altijd zelf op',
      items: [
        { text: 'Pagina bewerken: ook wat je direct na het sluiten van de vraag over een andere versie typt, wordt nu vanzelf opgeslagen.', for: ['webshop.bewerken'] },
      ],
    },
    {
      version: '1.112.2',
      date: '2026-12-24',
      title: 'Vensters en archiveren werken weer zoals verwacht',
      items: [
        { text: 'Pagina bewerken: sluit je de vraag over een andere versie of het venster "Nieuwe pagina" met twee keer Escape, dan komt het daarna gewoon weer terug.', for: ['webshop.bewerken'] },
        { text: 'Niet-opgeslagen wijzigingen: twee keer Escape op de vraag telt als "Blijven", en de vraag komt terug als je opnieuw weggaat.' },
        { text: 'De vragen bij het wisselen van de soort offerte komen terug nadat je ze met twee keer Escape hebt gesloten.', for: ['offertes.bewerken'] },
        { text: 'Een artikelgroep die al in het archief staat, verandert niet meer als je hem nog eens archiveert. Bij terugzetten komen de subartikelen weer mee.', for: ['artikelen.inzien'] },
      ],
    },
    {
      version: '1.112.1',
      date: '2026-12-24',
      title: 'Meer grip op de ruimte op pagina\'s van de webshop',
      items: [
        { text: 'Nieuw blok "Witruimte" bij het bewerken van een pagina: lege ruimte in vier hoogtes, op elke plek, ook onder het laatste blok.', for: ['webshop.bewerken'] },
        { text: '"Ruimte boven en onder" doet nu bij elk blok wat er staat: Klein is altijd minder dan Normaal, en Ruim altijd meer.', for: ['webshop.bewerken'] },
        { text: 'Een tekstblok heeft geen extra ruimte meer boven de kop, en het laatste blok van een pagina houdt afstand tot de onderkant van de webshop.', for: ['webshop.bewerken'] },
        { text: 'Een hoofdcategorie zoals Beregening blijft nu gekoppeld aan een kennisbankartikel en aan het blok Artikelen.', for: ['webshop.bewerken'] },
      ],
    },
    {
      version: '1.112.0',
      date: '2026-12-24',
      title: 'Pagina\'s van de webshop live bewerken',
      items: [
        { text: 'De startpagina en de pagina\'s van de webshop bouw je nu op de echte pagina: sleep blokken, typ op de pagina en zie direct hoe het wordt op pc, tablet en telefoon. Bezoekers zien niets tot je op Publiceren klikt.', for: ['webshop.bewerken'] },
        { text: 'Alle blokken van de startpagina staan in elke volgorde en kunnen ook op andere pagina\'s. Nieuw zijn "Tekst naast afbeelding" en "Kolommen".', for: ['webshop.bewerken'] },
        { text: 'Per blok kies je een achtergrond, de ruimte erboven en eronder, en of het op pc en telefoon te zien is. Artikelen kies je op naam, foto en prijs.', for: ['webshop.bewerken'] },
        { text: 'Wijzigingen worden vanzelf als concept opgeslagen, en je kunt ze ongedaan maken.', for: ['webshop.bewerken'] },
      ],
    },
    {
      version: '1.111.2',
      date: '2026-12-24',
      title: 'Een onderdeel van een samengesteld product kan niet meer tussendoor in het archief komen',
      items: [],
    },
    {
      version: '1.111.1',
      date: '2026-12-24',
      title: 'Terugzetten uit een back-up: geen gearchiveerd onderdeel in een samengesteld product',
      items: [
        { text: 'Zet je één artikel terug uit een back-up, dan zegt het scherm het nu als een samengesteld product daardoor een gearchiveerd onderdeel zou krijgen. Er verandert dan niets.', for: ['beheer'] },
      ],
    },
    {
      version: '1.111.0',
      date: '2026-12-24',
      title: 'Vragen in de Beregeningsplanner in een venster van de app',
      items: [
        { text: 'De Beregeningsplanner stelt vragen nu in een venster van de app zelf, met knoppen die zeggen wat er gebeurt. Is een plan ergens anders gewijzigd, dan kies je tussen "Mijn versie als kopie bewaren" en "Nieuwste versie openen".', for: ['plannen.inzien', 'beheer'] },
      ],
    },
    {
      version: '1.110.9',
      date: '2026-12-24',
      title: 'Bestelling uit een offerte annuleren als de aanbetaling alles dekt',
      items: [
        { text: 'Heeft de aanbetaling van de offerte een bestelling helemaal betaald, dan kun je die ook annuleren nadat er een regel is bijgekomen. De onbetaalde factuur voor die extra regel wordt dan gecrediteerd en de aanbetaling telt weer mee voor de volgende bestelling. Is die factuur al betaald, dan zegt het scherm welke factuur je eerst crediteert.', for: ['verkooporders.volledig'] },
      ],
    },
    {
      version: '1.110.8',
      date: '2026-12-24',
      title: 'Eén stijl op alle schermen',
      items: [
        { text: 'Datums en bedragen zien er overal in de app hetzelfde uit: 12 dec 2026 en € 12,10.' },
        { text: 'De knop om een lijst naar Excel te halen heet overal "Exporteer naar Excel" en is wit. De groene knop is de belangrijkste knop van het scherm.' },
        { text: 'Verwijderen is overal een rode knop, en titels, tabbladen en tekstvakken hebben op elk scherm dezelfde vorm.' },
        { text: 'Vraagt de app of je iets zeker weet, dan gebeurt dat in een venster van de app zelf.' },
        { text: 'Webshop: de tekst op de groene knoppen is beter leesbaar, en een geannuleerde bestelling is niet meer groen.' },
      ],
    },
    {
      version: '1.110.7',
      date: '2026-12-23',
      title: 'Beveiligingsupdate',
      items: [],
    },
    {
      version: '1.110.6',
      date: '2026-12-23',
      title: 'Terugzetten uit een back-up en offertes: niets raakt stil kwijt',
      items: [
        { text: 'Zet je één artikel terug uit een back-up, dan krijgt het de kostprijs, transportkosten en onderdelen van die back-up. Kan de samenstelling niet meer, dan zegt het scherm waarom.', for: ['beheer'] },
        { text: 'Een offerte die je uit een back-up terugzet, krijgt ook haar betaalmomenten terug.', for: ['beheer'] },
        { text: 'Een offerte kopiëren lukt nu ook als een eigen betaalmoment intussen uit de instellingen is gehaald.', for: ['offertes.inzien'] },
        { text: 'Wissel je op de pc tussen Handel en Installatie, dan gaan ook de artikelprijzen van een offerte uit de mobiele app mee.', for: ['offertes.inzien'] },
        { text: 'Bij het wissen van een klant verdwijnt nu ook de vrije tekst in de posten van een Installatie-offerte. Die tekst staat ook in de inzage-export.', for: ['klanten.inzien'] },
      ],
    },
    {
      version: '1.110.5',
      date: '2026-12-23',
      title: 'Weergave, voorraad en verloren invoer hersteld',
      items: [
        { text: 'Modules aan/uit: een schakelaar die uit staat, is weer goed zichtbaar.', for: ['instellingen.inzien'] },
        { text: 'Werkorders: de filters staan naast elkaar, net als bij Offertes en Facturen.', for: ['werkorders.inzien'] },
        { text: 'Mobiele app: de knoppen onderaan bij Planning en bij een klant zijn helemaal leesbaar.', for: ['werkorders.inzien'] },
        { text: 'Webshoprapportage: artikelen zonder voorraadbeheer tellen mee met hun kostprijs. Een retour van zo\'n artikel boekt geen voorraad meer.', for: ['verkooporders.inzien'] },
        { text: 'Beregeningsplanner: wissel je van plan, dan worden je laatste wijzigingen eerst bewaard. Lukt dat niet, dan krijg je een vraag.', for: ['plannen.inzien'] },
        { text: 'Installatie-offerte: kilometers die je typt tijdens het opzoeken van de afstand, blijven staan.', for: ['offertes.inzien'] },
        { text: 'Webshop: het zoekveld in de Kennisbank ziet eruit als de andere velden.' },
      ],
    },
    {
      version: '1.110.4',
      date: '2026-12-23',
      title: 'Offertes en betalingen: bedragen kloppen in bijzondere gevallen',
      items: [
        { text: 'Installatie-offerte: een vaste arbeidspost telt de uren van een optie niet meer mee. De klant betaalt dus nooit arbeid voor een optie die hij niet kiest. Wil je de arbeid van een optie wel aanbieden, maak dan de arbeidspost zelf ook een optie.', for: ['offertes.inzien'] },
        { text: 'Voeg je iets toe aan een betaalde bestelling, dan noemt de bevestiging alleen het bedrag dat echt betaald is. Voor de toevoeging staat er dat de klant een aparte factuur krijgt.', for: ['verkooporders.inzien'] },
        { text: 'Is de aanbetaling van een offerte nog niet betaald, dan vragen de mail en de bestelpagina daar eerst om.', for: ['verkooporders.inzien'] },
        { text: 'De aanbetaling van een offerte telt bij deelbestellingen nog maar één keer mee voor het maximum op rekening.', for: ['verkooporders.inzien'] },
      ],
    },
    {
      version: '1.110.3',
      date: '2026-12-23',
      title: 'Zendingen en afrekenen: kleine verbeteringen',
      items: [
        { text: 'Bij een geannuleerde bestelling kun je geen nieuwe zending meer maken. Zendingen die er al waren, blijven zichtbaar.', for: ['verkooporders.inzien'] },
        { text: 'Na "Annuleren bij GO!" of "Aanmelden bij GO!" klopt de status van de transportopdracht meteen, zonder de pagina te verversen.', for: ['inkoop.inzien'] },
        { text: 'Webshop, Afrekenen: het vinkje "Ik bestel zakelijk, zonder bedenktijd" verspringt niet meer als het btw-nummer wordt gecontroleerd.' },
      ],
    },
    {
      version: '1.110.2',
      date: '2026-12-23',
      title: 'Meer ruimte op de schermen en kleine verbeteringen',
      items: [
        { text: 'Velden, meldingen, kaarten en knoppen staan nergens meer tegen elkaar aan, ook niet in vensters zoals "Definitief verwijderen" en op Mijn profiel.' },
        { text: 'Het takenblok en de bel tonen alleen taken die je zelf kunt doen.' },
        { text: 'Orderpick: bij "Ontvangen zonder inkooporder" is de naam van het artikel goed leesbaar, en een telling zonder verbinding wordt meteen verstuurd zodra er weer verbinding is, ook als je in een locatie bezig bent.', for: ['magazijn.inzien'] },
        { text: 'De online offerte heeft de kleuren van de soort (Handel of Installatie) en zegt bij de knop "Akkoord geven" wat er nog mist.', for: ['offertes.inzien'] },
        { text: 'Het voorbeeld bij Mailteksten toont het logo weer.', for: ['beheer'] },
        { text: 'Een lange omschrijving in de nacalculatie loopt door op de volgende regel.', for: ['werkorders.inzien'] },
        { text: 'Een concept van een offerte of factuur houdt bij het opnieuw openen de keuze "Btw verlegd", ook als die uit staat.' },
        { text: 'Zet je "Btw verlegd" op een conceptfactuur weer uit, dan komt het btw-tarief van de regels terug (niet op een aanbetalingsfactuur). Definitieve facturen veranderen niet.' },
      ],
    },
    {
      version: '1.110.1',
      date: '2026-12-23',
      title: 'Reistijd en tijd in de werkplaats per klus',
      items: [
        { text: 'Een installatie-offerte laat bij Uren en arbeid ook de reistijd en het totaal voor de planning zien. De prijs verandert daar niet door.', for: ['offertes.inzien'] },
        { text: 'Vul bij Uren en arbeid in hoeveel uur in de werkplaats gebeurt. Je ziet dan meteen hoeveel uur er op locatie overblijft. Met het vinkje Prefab geef je per artikel aan wat in de werkplaats wordt voorbereid.', for: ['offertes.inzien'] },
        { text: 'De werkorder toont de tijd in de werkplaats, op locatie en onderweg, en een lijst met wat in de werkplaats wordt voorbereid. Dat staat ook op de werkbon in de mobiele app.', for: ['werkorders.inzien'] },
        { text: 'Een werkorder zonder eindtijd is in de planning elke dag zo lang als het werk op locatie plus de reistijd van die dag.', for: ['planning.inzien'] },
        { text: 'Een lege werkorder zonder titel wordt nu gewoon opgeslagen, met de titel "Werkorder".', for: ['werkorders.bewerken'] },
      ],
    },
    {
      version: '1.110.0',
      date: '2026-12-23',
      title: 'Betaalmomenten per offerte',
      items: [
        { text: 'Offerte: het blok "Betaling in termijnen" heet nu "Betaalmomenten". Kies een schema of maak een eigen verdeling, bijvoorbeeld 40% bij akkoord, 25% bij de start en 35% na oplevering. De klant ziet het schema niet.', for: ['offertes.inzien'] },
        { text: 'Bij akkoord gaat het eerste betaalverzoek vanzelf naar de klant. Latere termijnen staan als conceptfactuur klaar om te controleren en te versturen. De eindfactuur trekt af wat al is gefactureerd.', for: ['offertes.inzien', 'facturen.inzien'] },
        { text: 'Per termijn stel je in: automatisch mailen, een seintje aan ons vooraf en een herinnering aan de klant. Offerte, bestelling en werkorder tonen de stand per termijn.', for: ['offertes.inzien'] },
        { text: 'Beheer > Modules > Offertes: betaalschema\'s: eigen schema\'s, eigen betaalmomenten en het standaardschema voor Handel en Installatie. Er staat nog geen standaard aan.', for: ['beheer'] },
        { text: 'Beheer > Mail-opmaak > Mailteksten: teksten voor het betaalverzoek en de herinnering per termijn.', for: ['beheer'] },
        { text: 'Betalingsherinneringen gaan nu op de ingestelde dag weg; dat was een dag later.', for: ['facturen.inzien'] },
        { text: 'Het bolletje bij "Soort offerte" blijft niet meer op de oude soort staan.', for: ['offertes.bewerken'] },
      ],
    },
    {
      version: '1.109.3',
      date: '2026-12-23',
      title: 'Kleine verbeteringen in artikelen, bestellingen en de webshop',
      items: [
        { text: 'De knoppen "+ Artikel" en "Import / export" zie je alleen nog als je ze mag gebruiken.', for: ['artikelen.inzien'] },
        { text: 'Na het annuleren van een bestelling verdwijnt het blok Zendingen meteen.', for: ['verkooporders.inzien'] },
        { text: 'Staat er bij de verwachte uren van een post iets wat geen getal is, dan zegt de offerte niet meer "Opgeslagen".', for: ['offertes.inzien'] },
        { text: 'Een prijslijst met alleen de huidige prijs kun je opslaan als er nog een nieuwe prijs klaarstond. Die klaarstaande prijs vervalt dan.', for: ['inkoop.inzien'] },
        { text: 'Webshop: bij het afrekenen is het adres van de klant al ingevuld, Mijn account noemt het e-mailadres één keer en de tabel Levering past in haar vak.', for: ['webshop.inzien'] },
      ],
    },
    {
      version: '1.109.2',
      date: '2026-12-23',
      title: 'Knop Foto\'s gaat naar de foto\'s',
      items: [
        { text: 'De knop Foto\'s bij Vandaag brengt je nu ook op een lange werkorder bij de foto\'s.', for: ['werkorders.inzien'] },
      ],
    },
    {
      version: '1.109.1',
      date: '2026-12-23',
      title: 'Klanten, zendingen en portaal nagelopen',
      items: [
        { text: 'Een nieuwe zending bij een bestelling begint met het laadadres, afleveradres en contact van de bestelling. Wat je typt, blijft staan als je een transportopdracht wijzigt.', for: ['verkooporders.inzien', 'inkoop.inzien'] },
        { text: 'Omzetten naar opdracht neemt de prijs mee die je net hebt ingevuld. Te grote documenten bij een transportopdracht worden vooraf gemeld in plaats van dat de mail mislukt.', for: ['inkoop.inzien'] },
        { text: 'Op de klantkaart blijven ingevulde velden staan als je uitnodigt, het btw-nummer controleert of archiveert.', for: ['klanten.inzien'] },
        { text: 'Klant wissen haalt ook de vrije tekst van offertes en werkorders en de geschiedenis van plannen leeg. Definitief verwijderen uit het archief kan niet meer als er nog notities, prijsafspraken, projectlijsten of zendingen aan hangen.', for: ['beheer'] },
        { text: 'De AI-koppeling laat alleen zien waarvoor je toestemming gaf, en rekent bij elk aantal de juiste staffelprijs.', for: ['beheer'] },
        { text: 'Instellingen, Visma, Updates en Archief: wat je typt verdwijnt niet meer door een andere knop op dezelfde pagina.', for: ['beheer'] },
        { text: 'Meldingen: een reactie van een collega wordt niet meer overschreven, en Werkorder maken vraagt eerst om je tekst op te slaan. De knop Foto\'s bij Vandaag gaat direct naar de foto\'s.', for: ['werkorders.inzien'] },
      ],
    },
    {
      version: '1.109.0',
      date: '2026-12-23',
      title: 'Offertes, facturen en mails per soort (Handel en Installatie)',
      items: [
        { text: 'Beheer > Documentopmaak heeft een schakelaar Handel | Installatie: per soort een eigen logo, kleuren, voettekst en blok "Bedrijf" (naam, website, e-mail, telefoon, adres, IBAN). Offerte, online offerte, orderbevestiging, factuur en mails kiezen vanzelf de juiste.', for: ['beheer'] },
        { text: 'Offertes > Instellingen: per soort een PDF met algemene voorwaarden. Die gaat mee met elke offertemail en staat als link bij het akkoord. De versie waarmee de klant akkoord ging, zie je op de offerte, de bestelling en de werkorder.', for: ['offertes.inzien'] },
        { text: 'Offertemail, factuurmail en betalingsherinneringen hebben een eigen tekst voor Installatie. Laat je die leeg, dan geldt de tekst van Handel.', for: ['offertes.inzien', 'facturen.inzien', 'beheer'] },
        { text: 'Beheer > Mail-opmaak > Mailteksten: ook offerte-opvolging, bevestiging na akkoord, afspraak (Nederlands, Engels) en inkooporder (Nederlands, Engels, Duits) zijn nu aan te passen.', for: ['beheer'] },
        { text: 'Een lege omschrijving op een factuurregel geeft een leesbare melding.', for: ['facturen.inzien'] },
        { text: 'Nieuwe bestelling toont nog maar één regel over de betaling.', for: ['verkooporders.inzien'] },
      ],
    },
    {
      version: '1.108.3',
      date: '2026-12-23',
      title: 'Webshop, inloggen en beveiliging nagelopen',
      items: [
        { text: 'Een nieuw wachtwoord of "Overal elders uitloggen" logt je nu ook in de webshop overal uit.' },
        { text: 'Moet je eerst een eigen wachtwoord kiezen? Dan opent de app meteen Mijn profiel met uitleg en het wachtwoordformulier.' },
        { text: 'De bel met openstaande taken is direct na het inloggen gevuld.' },
        { text: 'Webshop: de startpagina toont weer populaire producten, en filters op voorraad en prijs kijken per subartikel als je ook op een specificatie filtert.', for: ['webshop.inzien'] },
        { text: 'Webshop-inhoud: wissel je van tabblad, dan blijven je teksten staan. Verlaat je het scherm zonder op te slaan, dan vraagt de app het eerst.', for: ['webshop.inzien'] },
        { text: 'Hernoem of verwijder je een prijsgroep, dan volgt de groothandelsmarkering van de klanten vanzelf.', for: ['beheer'] },
      ],
    },
    {
      version: '1.108.2',
      date: '2026-12-23',
      title: 'Werkorders, nacalculatie en gastgegevens afgerond',
      items: [
        { text: 'Voeg je zelf meerwerk toe nadat de werkorder al gefactureerd is, dan staat erbij "Nog niet op de factuur". Vul aantal en prijs in en klik op "Goedkeuren, op de factuur". Meer regels na elkaar komen op hetzelfde concept.', for: ['gegevens.nacalculatie'] },
        { text: 'Mobiele app: de planning van een dag toont geen werk meer dat op een eerdere dag al klaar was.', for: ['mobiel.app'] },
        { text: 'De geplande uren op een werkorder staan altijd netjes afgerond.', for: ['werkorders.inzien'] },
        { text: 'Mobiele app: lukt boeken op de werkbon niet, dan zie je de melding meteen.', for: ['mobiel.app'] },
        { text: 'Een offerte met een kortingsregel houdt "Definitief maken" van de nacalculatie niet meer tegen.', for: ['gegevens.nacalculatie'] },
        { text: 'Resultaat per project laadt sneller bij veel werkorders.', for: ['gegevens.nacalculatie'] },
        { text: 'Gastgegevens (AVG): ook de werkorder van een gastbestelling staat in de export en wordt gewist, op verzoek en na de bewaartermijn.', for: ['beheer'] },
        { text: 'Een werkorder terugzetten uit een back-up: het materiaal hoort daarna bij de bestelling of bij de werkorder, nooit bij allebei.', for: ['beheer'] },
      ],
    },
    {
      version: '1.108.1',
      date: '2026-12-23',
      title: 'Winkelwagen zegt waarom een bestelling niet lukt',
      items: [
        { text: 'Lukt een bestelling in de webshop niet omdat er te weinig voorraad is, dan noemt de winkelwagen het artikel.', for: ['webshop.inzien'] },
        { text: 'De knop "GO! gebeld, geannuleerd" vraagt eerst om een bevestiging.', for: ['inkoop.inzien'] },
      ],
    },
    {
      version: '1.108.0',
      date: '2026-12-23',
      title: 'Artikelen, voorraad en inkoop verbeterd',
      items: [
        { text: 'Voorraad boeken heeft bovenaan de knoppen "Excel inlezen" en "Excel downloaden".', for: ['voorraad.bewerken'] },
        { text: 'Artikelen waarvoor je geen voorraad bijhoudt, houden een bestelling niet meer tegen.', for: ['voorraad.inzien'] },
        { text: 'Een boeking die door een slechte verbinding opnieuw wordt verstuurd, telt maar één keer.', for: ['voorraad.bewerken'] },
        { text: 'Wat je op de artikelpagina hebt getypt, blijft staan als je een ander blok opslaat of voorraad boekt.', for: ['artikelen.inzien'] },
        { text: 'Goedkeuren en versturen slaat eerst op wat er op het scherm staat, zodat de leverancier de juiste bestelling krijgt.', for: ['inkoop.inzien'] },
        { text: 'Komt een inkooporder in meer zendingen binnen, dan telt de vracht van alle zendingen mee in de kostprijs.', for: ['inkoop.inzien'] },
        { text: 'Bevestigt een nieuwe prijslijst de huidige prijs, dan vervalt een oude prijs die nog klaarstond.', for: ['inkoop.inzien'] },
        { text: 'Inkooporders, zendingen en meer artikelblokken waarschuwen als je weggaat zonder op te slaan.', for: ['inkoop.inzien', 'artikelen.inzien'] },
      ],
    },
    {
      version: '1.107.9',
      date: '2026-12-23',
      title: 'Offertes: inhoud van een post tonen en fouten opgelost',
      items: [
        { text: 'Offerte Installatie: met "Inhoud tonen aan klant" ziet de klant per post het aantal, de eenheid en de naam van de artikelen. Prijzen, uren, kosten en notities blijven intern. Per artikel kun je "Tonen" uitzetten. Ook in te stellen op een installatiesjabloon.', for: ['offertes.inzien'] },
        { text: 'Offerte Installatie: een losse materiaalregel met installatietijd telt nu vanzelf mee als arbeid: in de uren, het bedrag en op de werkorder.', for: ['offertes.inzien'] },
        { text: 'Offerte Installatie: elke artikelregel in een post toont materiaal + arbeid = totaal, en hoeveel er op voorraad is.', for: ['offertes.inzien'] },
        { text: 'Op een offerte Installatie en op de werkorder heet het adres nu "Werkadres".', for: ['offertes.inzien', 'werkorders.inzien'] },
        { text: 'Het blok "Bestelling" staat direct na Akkoord op een offerte Handel.', for: ['offertes.inzien'] },
        { text: 'Installatiesjablonen: "Kiezen uit" staat in dezelfde volgorde als Indeling.', for: ['instellingen.inzien'] },
        { text: 'Versturen, link maken, status wijzigen en kopiëren slaan eerst op wat je net hebt getypt. Lukt dat niet, dan zie je een melding.', for: ['offertes.inzien'] },
        { text: 'Een offerte uit een plan houdt zijn plan na het opslaan.', for: ['offertes.inzien'] },
        { text: 'Verwijderde verzendkosten komen niet vanzelf terug. "Btw verlegd" uitzetten geeft de regels hun eigen btw terug.', for: ['offertes.inzien'] },
        { text: 'Een eindfactuur kan pas als de aanbetalingsfactuur geen concept meer is, zodat de aanbetaling niet dubbel wordt gerekend.', for: ['facturen.inzien'] },
      ],
    },
    {
      version: '1.107.8',
      date: '2026-12-23',
      title: 'Werkorders, planning en mobiele app verbeterd',
      items: [
        { text: 'Resultaat per project toont de marge per eigen uur. Kies bovenaan bij "Eigen uren van" van wie de uren zijn. De kolom staat ook in de Excel.', for: ['gegevens.nacalculatie'] },
        { text: 'Is de werkorder van een bestelling of offerte geannuleerd, dan kun je een nieuwe maken.', for: ['werkorders.inzien'] },
        { text: 'Een bestelling die via een werkorder loopt heeft geen knop "Zending maken" meer.', for: ['verkooporders.inzien'] },
        { text: 'Wat je op een werkorder hebt ingevuld blijft staan als je een afspraak mailt, uren boekt of materiaal ververst. Een fout bij uren boeken zie je nu ook op het tabblad Uren.', for: ['werkorders.inzien'] },
        { text: 'Planning: slepen naar "Geen tijd" plant de dag zonder tijd. Snel bladeren toont altijd de juiste week.', for: ['planning.inzien'] },
        { text: 'De factuur van een werkorder rekent materiaal dat via de bestelling is geleverd niet dubbel. Een vaste korting gaat niet meer van goedgekeurd meerwerk af.', for: ['facturen.inzien'] },
        { text: 'Mobiele app: uren, materiaal en foto\'s worden bij slecht bereik niet meer dubbel geboekt, en je getypte tekst blijft staan.', for: ['mobiel.app'] },
        { text: 'Mobiele app: is je sessie verlopen, dan kom je na het inloggen terug op hetzelfde scherm. Na uitloggen krijg je op die telefoon geen meldingen meer.', for: ['mobiel.app'] },
      ],
    },
    {
      version: '1.107.7',
      date: '2026-12-23',
      title: 'Betalingen, bestellingen en facturen kloppen tot op de cent',
      items: [
        { text: 'Een betaling die dubbel of te laat binnenkomt, wordt precies één keer verwerkt of teruggestort, en altijd op de juiste betaling.', for: ['verkooporders.inzien'] },
        { text: 'Een bestelling waarvan al iets verzonden is, kun je niet meer annuleren. Voer dan een retour in.', for: ['verkooporders.inzien'] },
        { text: 'Bij Nieuwe bestelling kun je pas bevestigen als de verzendkosten in het totaal staan.', for: ['verkooporders.inzien'] },
        { text: 'De orderbevestiging toont de btw per tarief, net als de factuur.', for: ['verkooporders.inzien'] },
        { text: 'Een offerteregel met een verpakking reserveert in de bestelling het juiste aantal stuks.', for: ['verkooporders.inzien'] },
        { text: 'De factuur van een bestelling uit een offerte is nu altijd precies het bedrag van de offerte, ook bij een particuliere klant.', for: ['facturen.inzien'] },
        { text: 'Een aanbetaling op een conceptfactuur blijft een aanbetaling als je het concept opslaat.', for: ['facturen.inzien'] },
        { text: 'Een retour over meerdere leveringen crediteert elke factuur die erbij hoort, en deelcreditfacturen tellen samen precies op tot de factuur.', for: ['facturen.inzien'] },
        { text: 'Een betalingsherinnering vraagt alleen het bedrag dat nog openstaat. Een volledig gecrediteerde factuur telt niet meer mee als te laat.', for: ['facturen.inzien'] },
        { text: 'Markeren als geëxporteerd kan na het downloaden van de Excel en geldt alleen voor de facturen in dat bestand.', for: ['facturen.inzien'] },
        { text: 'Verlaat je een factuur of werkorder met niet-opgeslagen invoer, dan vraagt het scherm eerst of je dat zeker weet.', for: ['facturen.inzien', 'werkorders.inzien'] },
      ],
    },
    {
      version: '1.107.6',
      date: '2026-12-23',
      title: 'Tijden kloppen weer op de minuut',
      items: [
        { text: 'Een nieuwe order, factuur, notitie of werkorder krijgt weer de juiste tijd. Op de testomgeving stond elke nieuwe tijd een uur te vroeg.' },
      ],
    },
    {
      version: '1.107.5',
      date: '2026-12-23',
      title: 'Te groot bestand meteen gemeld, planner bewaart door na een storing',
      items: [
        { text: 'Kies je een bestand dat te groot is om te versturen (meer dan 12 MB), dan zie je dat meteen. Eerst bleef het scherm laden.' },
        { text: 'Beregeningsplanner: valt de verbinding weg tijdens het opslaan en teken je door, dan bewaart de planner daarna gewoon verder. Je krijgt niet meer de vraag of iemand anders het plan heeft gewijzigd.', for: ['plannen.inzien'] },
      ],
    },
    {
      version: '1.107.4',
      date: '2026-12-23',
      title: 'Getallen met een punt en meldingen na opslaan',
      items: [
        { text: '1.250 is nu overal twaalfhonderdvijftig en 12,5 of 12.5 is twaalf en een half. Staat er iets dat geen getal is, dan zie je dat bij het veld en wordt er niets opgeslagen.' },
        { text: 'Een inkooporder maken of een levering zonder order ontvangen gaf een foutmelding terwijl alles goed was opgeslagen. Dat is opgelost. Verstuur je dezelfde ontvangst nog een keer, dan wordt hij maar één keer geboekt.', for: ['inkoop.inzien'] },
      ],
    },
    {
      version: '1.107.3',
      date: '2026-12-23',
      title: 'Planner bewaart alles, artikelimport en back-ups veiliger',
      items: [
        { text: 'Beregeningsplanner: je achtergrondtekening blijft bij het plan bewaard. Heeft iemand anders het plan intussen gewijzigd, dan vraagt de planner welke versie je wilt houden in plaats van die te overschrijven.', for: ['plannen.inzien'] },
        { text: 'Beregeningsplanner: lukt opslaan niet, dan zie je dat meteen. Ongedaan maken wordt ook bewaard en een goedgekeurd plan bekijken trekt de goedkeuring niet meer in.', for: ['plannen.inzien'] },
        { text: 'Artikelen importeren: een samengesteld artikel houdt zijn prijs uit onderdelen en een nieuw artikel met een factor krijgt meteen een verkoopprijs.', for: ['artikelen.inzien'] },
        { text: 'De export van artikelen en de tellijst bevatten elk artikel precies één keer, ook bij meer dan 500 artikelen.', for: ['artikelen.inzien'] },
        { text: 'Bulk wijzigen toont vooraf dezelfde verkoopprijs als er wordt opgeslagen. Een onderdeel van een samengesteld product wordt niet meer ongemerkt gearchiveerd.', for: ['artikelen.inzien'] },
        { text: 'Een artikel terugzetten uit een back-up behoudt de inkoopverpakkingen. Terugzetten controleert eerst of er genoeg schijfruimte is en meldt eerlijk wat er daarna draait.', for: ['beheer'] },
        { text: 'Bewaking controleert nu ook echt de schijf, de back-ups en het WAL-archief van de server.', for: ['beheer'] },
        { text: 'Een bestand tot 10 MB uploaden werkt weer. Is het te groot, dan staat dat er ook.' },
      ],
    },
    {
      version: '1.107.2',
      date: '2026-12-23',
      title: 'Restpunten van de rechten per domein',
      items: [
        { text: 'Bij een verkoopzending en een bestelling zie je de zending nu ook in de documentketen als je geen rechten voor inkoop hebt.', for: ['verkooporders.inzien'] },
        { text: 'Wijzig je de code van een verpakking, dan blijven de prijzen staan, ook als je zelf geen prijzen mag wijzigen.', for: ['artikelen.bewerken'] },
        { text: 'De klantlink van een offerte is alleen nog te zien voor wie offertes mag versturen.', for: ['offertes.inzien'] },
      ],
    },
    {
      version: '1.107.1',
      date: '2026-12-23',
      title: 'Samengesteld product',
      items: [
        { text: 'Een artikel kan nu een samengesteld product zijn. Vink "Samengesteld product" aan in het blok Basis en kies de onderdelen met hun aantal. De kostprijs is altijd de som van de onderdelen. De verkoopprijs kan ook automatisch: onderdelen plus een vast bedrag voor het prefab maken.', for: ['artikelen.inzien'] },
        { text: 'Bij "Mutatie boeken" zet je een samengesteld product in elkaar of haal je het uit elkaar. De voorraad van de onderdelen gaat vanzelf mee, en je ziet hoeveel je er nog kunt maken.', for: ['voorraad.inzien'] },
        { text: 'Een bestelling gebruikt eerst wat al in elkaar zit. Voor de rest worden de onderdelen gereserveerd en staan ze met locatie op het pickscherm. Onderdelen die op raken komen in het bestelvoorstel.', for: ['magazijn.inzien', 'voorraad.inzien'] },
      ],
    },
    {
      version: '1.107.0',
      date: '2026-12-23',
      title: 'Retouren, op rekening en voorwaarden per klant geregeld',
      items: [
        { text: 'Op rekening betalen staat voortaan per klant aan of uit, op de klantkaart. Het staat voor iedereen uit tot een beheerder het aanzet; daar vul je ook een maximaal openstaand bedrag in.', for: ['klanten.inzien'] },
        { text: 'Bestellingen en geaccepteerde offertes van klanten die niet op rekening mogen, betalen vooraf. Picken kan pas na betaling. Komt het geld via de bank binnen, klik dan op de bestelling op Betaling ontvangen.', for: ['verkooporders.inzien'] },
        { text: 'Op een bestelling voer je zelf een retour in, ook voor zakelijke klanten en ook na de bedenktijd.', for: ['verkooporders.inzien'] },
        { text: 'Op een bestelling uit de webshop zie je wanneer de klant akkoord ging met de voorwaarden en welke teksten toen golden.', for: ['verkooporders.inzien'] },
        { text: 'Nieuw in Beheer > Webshop > Retouren: de bedenktijd voor particulieren. Zakelijke klanten zien in de webshop niets meer over retourneren.', for: ['beheer'] },
        { text: 'De pagina Verzenden en retouren krijgt vaste delen. Gebruik de koppen Verzending, Retourneren en Herroepingsrecht; de links onderaan de webshop gaan er dan vanzelf heen.', for: ['webshop.inzien'] },
      ],
    },
    {
      version: '1.106.1',
      date: '2026-12-23',
      title: 'Installatiesjablonen met keuzes',
      items: [
        { text: 'Een installatiesjabloon kan nu keuzevelden hebben, bijvoorbeeld Sproeier, Sproeikop en Koppeling. Op de offerte kies je per veld het artikel, en met "+ Andere combinatie" zet je meer soorten in dezelfde post. De tijd volgt het gekozen artikel.', for: ['offertes.inzien'] },
        { text: 'Arbeid uit een beregeningsplan verdwijnt niet meer als bij dat werk ook een artikel hoort dat niet in het eigen assortiment staat.', for: ['offertes.inzien'] },
      ],
    },
    {
      version: '1.106.0',
      date: '2026-12-23',
      title: 'Offertes Handel en Installatie',
      items: [
        { text: 'Een offerte heeft nu een soort: Handel (alleen artikelen, wordt een verkooporder) of Installatie (met arbeid en installatieposten, wordt een werkorder). Op de klantkaart staat met welke soort een nieuwe offerte begint.', for: ['offertes.inzien'] },
      ],
    },
    {
      version: '1.105.3',
      date: '2026-12-23',
      title: 'Nacalculatie met een lange omschrijving',
      items: [
        { text: 'De nacalculatie van een werkorder opslaan of definitief maken lukt nu ook als een regel een lange omschrijving heeft.', for: ['beheer'] },
      ],
    },
    {
      version: '1.105.2',
      date: '2026-12-23',
      title: 'Alle onderdelen direct onder Installatie',
      items: [
        { text: 'De startpagina Installatie heeft nu een knop voor elk onderdeel, en de menugroep blijft open als je nog eens op Installatie klikt.', for: ['werkorders.inzien', 'planning.inzien', 'plannen.inzien'] },
      ],
    },
    {
      version: '1.105.1',
      date: '2026-12-23',
      title: 'Categorieën in vaste volgorde en kortere Excel bij Voorraad boeken',
      items: [
        { text: 'Elke keuzelijst met categorieën staat nu per hoofdcategorie bij elkaar, met de subcategorieën er direct onder, in dezelfde volgorde als bij Indeling.', for: ['voorraad.inzien', 'artikelen.inzien'] },
        { text: 'De Excel van Voorraad boeken toont bij Omschrijving alleen nog de eigen naam van het artikel. De naam van het hoofdproduct staat in een aparte laatste kolom, zodat je erop kunt filteren.', for: ['voorraad.inzien'] },
      ],
    },
    {
      version: '1.105.0',
      date: '2026-12-23',
      title: 'Werkorder uit bestelling, meerwerk en nacalculatie',
      items: [
        { text: 'Maak een werkorder vanuit een offerte, een verkooporder of leeg (+ Nieuwe werkorder). Op een bestelling staat de knop Werkorder maken.', for: ['werkorders.inzien'] },
        { text: 'Meerwerk: voeg op de werkorder of in de mobiele app extra artikelen en uren toe en stuur ze naar kantoor. Na goedkeuring staan ze apart op de factuur.', for: ['werkorders.inzien'] },
        { text: 'Materiaal registreren en Gereed melden boekt geen voorraad meer af; het materiaal blijft gereserveerd.', for: ['werkorders.inzien'] },
        { text: 'Nacalculatie: gepland naast werkelijk, met kosten en marge. Pas Definitief maken boekt het werkelijke materiaal af van de voorraad.', for: ['gegevens.nacalculatie'] },
        { text: 'Nieuw overzicht Resultaat per project, met filters en Excel.', for: ['gegevens.nacalculatie'] },
      ],
    },
    {
      version: '1.104.0',
      date: '2026-12-23',
      title: 'Rechten per persoon, menu Installatie en menuknop in de planner',
      items: [
        { text: 'Eén persoon kan nu meer of minder mogen dan zijn rol. Kies de persoon in Beheer > Gebruikers: je ziet meteen alle rechten, met "+ extra" of "− beperkt" waar hij afwijkt van de rol.', for: ['beheer'] },
        { text: 'Inkoop, inkoopprijzen, marges en nacalculatie zijn alleen nog voor Beheerder. Beheerder kan altijd alles, op pc en telefoon.', for: ['beheer'] },
        { text: 'De verkoopprijs van een artikel en de bedragen van een project (met het uurtarief) zet je nu apart aan of uit.', for: ['beheer'] },
        { text: 'Wie voorraad mag bewerken, boekt een ontvangst zonder prijs. Die telt mee tegen de huidige inkoopprijs.', for: ['voorraad.inzien'] },
        { text: '"Planner & werk" heet nu "Installatie". Klik erop voor een startpagina met wat er vandaag en deze week gepland is en welke offertes met akkoord nog een werkorder nodig hebben.', for: ['werkorders.inzien', 'planning.inzien', 'plannen.inzien'] },
        { text: 'In de Beregeningsplanner open je het hoofdmenu met de knop "Menu" linksboven. De tekening krijgt de volle breedte.', for: ['plannen.inzien'] },
      ],
    },
    {
      version: '1.103.0',
      date: '2026-12-22',
      title: 'Rechten per domein',
      items: [
        { text: 'Per rol stel je nu per domein in wat iemand mag: Geen, Inzien, Bewerken of Volledig, met extra acties zoals Terugbetalen of Correctie boeken (Beheer > Rollen). Begin eventueel vanaf een sjabloon, zoals Picker / Magazijn.', for: ['beheer'] },
        { text: 'Inkoopprijzen, marges, nacalculatie, verkoopprijzen en contactgegevens van klanten zet je per rol apart aan of uit. Uit betekent echt weg: ook in exports, pdf\'s, de mobiele app en de AI-koppeling.', for: ['beheer'] },
        { text: 'Bestaande rollen houden alles wat ze konden. Loop ze na en zet lager wat niet nodig is.', for: ['beheer'] },
        { text: 'Mag je iets alleen inzien, dan zie je het scherm zonder knoppen om te wijzigen.' },
      ],
    },
    {
      version: '1.102.2',
      date: '2026-12-22',
      title: 'Achtergrondtaken lopen elkaar niet meer in de weg',
      items: [],
    },
    {
      version: '1.102.1',
      date: '2026-12-22',
      title: 'Back-upscherm klopt op elke server',
      items: [
        { text: 'Beheer > Systeem > Back-ups: een lange bestandsnaam valt niet meer buiten het vak. Het scherm vertelt nu hoe de back-ups op jouw server echt werken en toont geen instellingen die daar niets doen.', for: ['beheer'] },
        { text: 'Is Google Drive niet gekoppeld, dan zegt het scherm dat er geen kopie wordt gemaakt en hoeveel bestanden nog wachten.', for: ['beheer'] },
        { text: 'Beheer > Systeem > Updates: op een losse server zie je welke servertaken klaar en open zijn, met één vast commando.', for: ['beheer'] },
      ],
    },
    {
      version: '1.102.0',
      date: '2026-12-22',
      title: 'Menu weer zichtbaar na een teruggezette kopie',
      items: [
        { text: 'Het menu en de klantpagina in de mobiele app werken weer op een omgeving waar eerder een kopie van de gegevens is teruggezet.', for: ['beheer'] },
      ],
    },
    {
      version: '1.101.9',
      date: '2026-12-22',
      title: 'Klantnotities en losse subartikelkaarten bij filters',
      items: [
        { text: 'Notities over een klant inspreken of typen in de mobiele app en laten melden aan een collega; de notitie staat op de klantkaart en onder Klanten > Notities.', for: ['klanten'] },
        { text: 'In de webshop toont een actief specificatiefilter elk passend subartikel als eigen productkaart.' },
      ],
    },
    {
      version: '1.101.8',
      date: '2026-12-22',
      title: 'Testdata voor de ontwikkelomgeving',
      items: [],
    },
    {
      version: '1.101.7',
      date: '2026-12-22',
      title: 'Scanner werkt op iPhone, etiketten met QR-code',
      items: [
        { text: 'De camera-scanner werkt nu ook op een iPhone: tik op Scannen, de camera opent in de app en het veld wordt gevuld. Dit leest ook gewone streepjescodes (EAN) en QR-codes.', for: ['pwa', 'orderpick'] },
        { text: 'Etiketten en schapkaartjes krijgen standaard een QR-code in plaats van een streepjescode. Die blijft leesbaar als het stickertje verkreukeld is. In Beheer > Etiketten kun je per etiket nog steeds een streepjescode kiezen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.101.6',
      date: '2026-12-22',
      title: 'Zakelijke prijs in de webshop gelijk aan de winkelwagen, factuur en bestelling op de cent gelijk',
      items: [
        { text: 'Een ingelogde zakelijke klant ziet op product-, categorie-, zoek- en groothandelpagina nu dezelfde prijs als in de winkelwagen: die van zijn eigen prijsafspraken.' },
        { text: 'Bij een zakelijke bestelling met verzendkosten wijken bestelling, online betaling en factuur niet langer 1 cent af: de btw wordt per tarief één keer berekend, net als op de factuur.', for: ['beheer'] },
        { text: 'De tabel Subartikelen op de artikelkaart heeft nu dezelfde stijl als de andere tabellen in de app, met het ⋯-menu en de keuzelijst-voorbeeld in de vaste app-onderdelen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.101.5',
      date: '2026-12-22',
      title: 'Voorraad en AVG kloppen beter',
      items: [
        { text: 'Voorraad boeken (meerdere artikelen): wordt een boeking na een time-out opnieuw verstuurd, dan wordt geen artikel twee keer geboekt; de melding noemt wat al geboekt was.', for: ['voorraad'] },
        { text: 'Materiaal dat na Gereed op een werkorder wordt geboekt, haalt de voorraad niet nog een keer weg.', for: ['werkorders'] },
        { text: 'Een offerteregel met een deelhoeveelheid (bijv. 2,5 m) haalt de voorraad nu wel weg bij het omzetten naar een verkooporder, en de definitieve factuur van een offerte zonder werkorder of order boekt de voorraad af.', for: ['offertes'] },
        { text: 'Klanten > Gastgegevens (AVG): inzage en wissen voor webshopgasten zonder klantkaart, op e-mailadres. Oude gastbestellingen worden na de bewaartermijn geanonimiseerd (Beheer > Instellingen).', for: ['klanten'] },
      ],
    },
    {
      version: '1.101.4',
      date: '2026-12-22',
      title: 'Veiliger updaten en herstellen op de VPS',
      items: [
        { text: 'Op de VPS maakt een update nu eerst een back-up en probeert de databasewijzigingen op een kopie; gaat dat mis, dan verandert er niets.', for: ['beheer'] },
        { text: 'Na gegevensverlies op de VPS kan de database terug tot het laatste WAL-bestand op Google Drive, niet alleen tot de back-up van de nacht ervoor.', for: ['beheer'] },
        { text: 'De wekelijkse hersteltest thuis loopt niet meer vast op de limiet van 60 aanvragen per minuut en test met de versie die in productie draait.', for: ['beheer'] },
        { text: 'Een kopie van productie op de ontwikkelomgeving kan geen echte mail meer versturen; inlogsessies en tokens uit productie worden altijd gewist.', for: ['beheer'] },
      ],
    },
    {
      version: '1.101.3',
      date: '2026-12-21',
      title: 'Mollie staat nu bij Koppelingen',
      items: [
        { text: 'De Mollie-sleutel en het webadres van de webshop staan nu op een eigen scherm onder Beheer > Koppelingen > Mollie, net als de andere koppelingen. Een al opgeslagen sleutel en webadres blijven gewoon werken.', for: ['beheer'] },
      ],
    },
    {
      version: '1.101.2',
      date: '2026-12-21',
      title: 'Back-ups op de VPS naar de cloud, hersteltest op de eigen Proxmox',
      items: [
        { text: 'Op de VPS lopen de back-ups zoals op de huidige server: elke nacht een dump, elke week een volledige back-up en doorlopend de WAL-bestanden. Lokaal blijft één dag staan, de rest staat op Google Drive.', for: ['beheer'] },
        { text: 'De hersteltest kan nu op een eigen Proxmox thuis draaien: maak het token in Beheer > Systeem > Back-ups > Hersteltest. De uitslag verschijnt op dezelfde plek.', for: ['beheer'] },
        { text: 'Bewaking controleert het WAL-archief (archivering aan, niets blijft hangen, alles staat op Google Drive).', for: ['beheer'] },
      ],
    },
    {
      version: '1.101.1',
      date: '2026-12-21',
      title: 'Subartikelen-blok overzichtelijker en naam direct aanpasbaar',
      items: [
        { text: 'Het blok Subartikelen is compacter: naam en optiewaarde pas je direct in de rij aan, Kopiëren, Verplaatsen en Losmaken zitten in een ⋯-menu en de volgorde zet je met het handvat.', for: ['voorraad'] },
        { text: 'De optiewaarde in de dropdown en de naam worden precies zo opgeslagen als je ze typt (bijvoorbeeld "16 mm x 1/2"); de automatische maataanduiding is weg.', for: ['voorraad'] },
        { text: 'Een nieuw subartikel invullen springt niet meer en geeft geen foutmelding over het hoofdproduct meer.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.101.0',
      date: '2026-12-21',
      title: 'Voorraad boeken voor veel artikelen tegelijk',
      items: [
        { text: 'Nieuw menu-item Artikelen > Voorraad > Voorraad boeken: boek een ontvangst, afboeking of telling voor een hele categorie of leverancier tegelijk, met inkoopprijs per artikel.', for: ['voorraad'] },
        { text: 'Kies in de artikellijst meerdere artikelen en klik op Voorraad boeken om alleen die te boeken.', for: ['voorraad'] },
        { text: 'Download de lijst als Excel, vul Aantal en Inkoopprijs in en lees het bestand weer in. Ook Fabrikantcode, Minimum en Maximum voorraad en Bestellen per worden zo bijgewerkt.', for: ['voorraad'] },
        { text: 'Een nieuwe tussentelling kan nu beperkt worden tot een of meer categorieën en een leverancier.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.100.1',
      date: '2026-12-21',
      title: 'Niets meer achter de bovenbalk, compacter Back-ups-overzicht',
      items: [
        { text: 'Bij scrollen verdwijnt er geen inhoud meer achter de bovenbalk: het menu van Beheer (met "Zoek instelling…") en vaste balken in Modules en Planning blijven eronder staan.' },
        { text: 'Het tabblad Overzicht van Back-ups is compacter: vier kaarten naast elkaar zonder lege vlakken, de details van de hersteltest en de verdeling van de schijfruimte zitten achter een uitklapregel, en de schijfruimte heeft een gebruiksbalk.', for: ['beheer'] },
      ],
    },
    {
      version: '1.100.0',
      date: '2026-12-21',
      title: 'Back-ups overzichtelijker met tabs',
      items: [
        { text: 'De pagina Back-ups is nu verdeeld in vier tabs: Overzicht (status, schema en back-ups op de server), Terugzetten (alles of losse records, uploaden, van Google Drive), Hersteltest en Google Drive (verbinding, instellingen, controle van de kopie). Zo hoef je niet meer door één lange pagina te scrollen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.99.9',
      date: '2026-12-21',
      title: 'Statusmonitor meldt alleen herhaalde serverfouten',
      items: [
        { text: 'De statusmonitor van het dashboard krijgt een melding als dezelfde serverfout binnen 10 minuten 5 keer of vaker optreedt. Een losse fout blijft stil.', for: ['beheer'] },
      ],
    },
    {
      version: '1.99.8',
      date: '2026-12-21',
      title: 'Google Drive-kopie nu onder Back-ups',
      items: [
        { text: 'Alles rond back-ups staat nu op één plek: Beheer > Systeem > Back-ups. De Google Drive-verbinding, de instellingen, wat er op Drive staat en het logboek zitten onderaan die pagina. Het aparte scherm onder Koppelingen en het menu-item "Back-ups naar Google Drive" zijn vervallen. Er gaat niets verloren: bestaande instellingen en de verbinding blijven werken.', for: ['beheer'] },
      ],
    },
    {
      version: '1.99.7',
      date: '2026-12-21',
      title: 'Beveiligde health-API voor de statusmonitor',
      items: [
        { text: 'Beheer > Systeem > Bewaking heeft een kaart Health-API: maak daar een token aan voor de statusmonitor van het dashboard. Het token wordt één keer getoond; de app bewaart alleen een vingerafdruk (hash).', for: ['beheer'] },
        { text: 'De mobiele app controleert op een nieuwe versie via een adres waarvoor je ingelogd moet zijn.' },
      ],
    },
    {
      version: '1.99.6',
      date: '2026-12-20',
      title: 'Winkelmodellen opgesplitst en rijen bewaren hun invoer',
      items: [],
    },
    {
      version: '1.99.5',
      date: '2026-12-20',
      title: 'Grote schermen opgesplitst in kleinere onderdelen',
      items: [],
    },
    {
      version: '1.99.4',
      date: '2026-12-20',
      title: 'AI-kenmerken eerst controleren voor ze in de webshop komen',
      items: [
        { text: 'Kenmerken die de AI vindt (opzoeken op internet of uit een PDF) komen eerst als concept binnen, met bron en citaat. Ze staan pas in de webshop nadat je ze accepteert.', for: ['voorraad'] },
        { text: 'Bovenaan Artikelen staat een melding als er kenmerken te controleren zijn. "Toon deze artikelen" filtert de lijst; op het artikel accepteer je ze één voor één of allemaal, of gooi je ze weg.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.99.3',
      date: '2026-12-20',
      title: 'Veiliger PDF\'s in de webshop en betere serverbewaking',
      items: [
        { text: 'Een PDF die je bij een artikel op "in de webshop" zet, wordt eerst opnieuw opgebouwd uit alleen de pagina\'s. Links, formulieren en verborgen onderdelen gaan er zo uit. Lukt dat niet, dan blijft de PDF privé en zie je waarom.', for: ['voorraad'] },
        { text: 'Bewaking meldt het als een onderdeel van de server (bijvoorbeeld de app of de wachtrij) opnieuw is opgestart, en geeft een fout als dat kwam doordat het geheugen vol was.', for: ['beheer'] },
        { text: 'Updates vragen nu minstens 8 GB vrije schijfruimte in plaats van 20% van de schijf. Beheer > Systeem > Updates toont ook het aantal GB vrij.', for: ['beheer'] },
      ],
    },
    {
      version: '1.99.2',
      date: '2026-12-20',
      title: 'Extra beveiliging van gegevens per organisatie in de database',
      items: [
        { text: 'De database laat de app nu alleen gegevens van de eigen organisatie zien (row-level security). Je merkt er niets van; het is een extra slot achter de bestaande controle in de app.', for: ['beheer'] },
      ],
    },
    {
      version: '1.99.1',
      date: '2026-12-20',
      title: 'Veiliger: HSTS overal, oude winkel-API weg, status zonder buildnummer',
      items: [
        { text: 'De beveiliging is aangescherpt: de browser onthoudt dat de site alleen via https werkt, ook in de app en de planner.' },
      ],
    },
    {
      version: '1.99.0',
      date: '2026-12-20',
      title: 'Meer geheugen voor achtergrondtaken en een test van afrekenen met Mollie',
      items: [
        { text: 'Achtergrondtaken (mail, back-ups naar Google Drive, AI) krijgen meer geheugen. Eén zware taak kan de mail niet meer stilleggen. Draai daarvoor de vaste servertaken-opdracht (taak 036).', for: ['beheer'] },
      ],
    },
    {
      version: '1.98.9',
      date: '2026-12-20',
      title: 'Extra wachtwoordcontrole voor Google Drive en 2FA-check in de webshop',
      items: [
        { text: 'Beheer > Koppelingen > Google Drive vraagt nu ook je eigen wachtwoord als je de Google-app (client ID, secret, redirect URI) of de map wijzigt terwijl de kopie aan staat.', for: ['beheer'] },
        { text: 'Een beheerder die tweestapsverificatie nog niet heeft ingesteld, kan niet meer inloggen in de webshop en ziet het conceptvoorbeeld van de webshop niet.', for: ['beheer'] },
      ],
    },
    {
      version: '1.98.8',
      date: '2026-12-19',
      title: 'Herstelproef tot op een moment werkt weer',
      items: [],
    },
    {
      version: '1.98.7',
      date: '2026-12-19',
      title: 'Servertaak oud schema verwijderen: controle op afhankelijkheden hersteld',
      items: [],
    },
    {
      version: '1.98.6',
      date: '2026-12-19',
      title: 'Oude database en serverscripts opgeruimd',
      items: [],
    },
    {
      version: '1.98.5',
      date: '2026-12-19',
      title: 'Ander hoofdartikel samenvoegen via "Bestaand artikel toevoegen"',
      items: [
        { text: 'Staan subartikelen verdeeld over twee hoofdartikelen? Open het hoofdartikel dat moet blijven, klik bij Subartikelen op "+ Bestaand artikel toevoegen" en kies onder "Ander hoofdartikel samenvoegen" het andere hoofdartikel. Je zet de volgorde en optiewaarden in één scherm; het andere hoofdartikel wordt gearchiveerd en zijn webshopadres stuurt door.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.98.4',
      date: '2026-12-19',
      title: 'Webshop veiliger en voorbeeld van concepten terug',
      items: [
        { text: 'De knop Voorbeeld bij Webshop-inhoud toont weer het concept (blokken, menu en pagina\'s) vóór het publiceren. Alleen zichtbaar als je met beheerrechten in de app bent ingelogd; de voorbeeldpagina wordt niet bewaard of door zoekmachines gelezen.', for: ['beheer'] },
        { text: 'Prijzen en bestellingen van een klant in de webshop zijn alleen nog op te vragen met de inlog van die klant.' },
      ],
    },
    {
      version: '1.98.3',
      date: '2026-12-18',
      title: 'Oude app verwijderd',
      items: [
        { text: 'De oude app is weg: de app en de webshop draaien volledig op de nieuwe techniek. Een oude bladwijzer onder /app/ opent de startpagina. De schakelaars onder Instellingen > Webshop: nieuwe techniek en de bewakingscontrole op verkeer naar de oude winkel zijn vervallen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.98.2',
      date: '2026-12-18',
      title: 'Veelgestelde vragen per onderwerp',
      items: [
        { text: 'De pagina Veelgestelde vragen toont de vragen per onderwerp (Bezorgen, Betalen & btw, Retourneren, Defect & klachten) met snelle links bovenaan en een contactblok onderaan.' },
      ],
    },
    {
      version: '1.98.1',
      date: '2026-12-18',
      title: 'Koppelingen naar werkorders en webbestellingen beveiligd in de database',
      items: [],
    },
    {
      version: '1.98.0',
      date: '2026-12-18',
      title: 'Offerte- en werkorderscherm opgeschoond, geen zichtbare verandering',
      items: [],
    },
    {
      version: '1.97.9',
      date: '2026-12-18',
      title: 'Veelgestelde vragen in de voet en voet blijft onderaan',
      items: [
        { text: 'Onder Klantenservice in de voet van de webshop staat nu een link naar Veelgestelde vragen.' },
        { text: 'De pagina Veelgestelde vragen wordt automatisch aangemaakt (antwoorden uit de voorwaarden en het herroepingsrecht); je kunt hem in Beheer aanpassen.' },
        { text: 'Op korte pagina\'s (zoals Pagina niet gevonden) staat de voet nu onderaan het scherm.' },
      ],
    },
    {
      version: '1.97.8',
      date: '2026-12-18',
      title: 'Pagina bewerken bij Webshop-inhoud heeft nette tussenruimte',
      items: [],
    },
    {
      version: '1.97.7',
      date: '2026-12-18',
      title: 'Eenheden op de Indeling-pagina staan netjes als compacte labels',
      items: [],
    },
    {
      version: '1.97.6',
      date: '2026-12-18',
      title: 'Prijsoverzicht stopt met laden als je het scherm verlaat',
      items: [],
    },
    {
      version: '1.97.5',
      date: '2026-12-18',
      title: 'Invoerregels van 31 schermen staan in eigen FormRequests',
      items: [],
    },
    {
      version: '1.97.4',
      date: '2026-12-18',
      title: 'Aanbetalingsfactuur klopt op de cent, kleine auditpunten en documentatie',
      items: [
        { text: 'Een aanbetalingsfactuur toont nu precies het afgesproken bedrag; de eindfactuur trekt dat bedrag er tot op de cent weer vanaf.' },
        { text: 'Werkorders en offertes rekenen het jaar en de verloopdatum in Nederlandse tijd.' },
        { text: 'Materiaal dat al via een verkooporder is gefactureerd, verschijnt niet meer als "Meerwerk" op de eindfactuur van de werkorder.' },
        { text: 'Een artikel dat uit een back-up wordt teruggezet, krijgt ook zijn oude nummers, leveranciers en verpakkingen terug; een teruggezette werkorder herberekent zijn voorraadreservering.' },
        { text: 'Het uitzetten of inkorten van de Google Drive-kopie, het verbreken van de verbinding en het korter bewaren van back-ups vragen nu je wachtwoord.' },
      ],
    },
    {
      version: '1.97.3',
      date: '2026-12-18',
      title: 'Schijfruimte, veiliger updaten en privacy over alle onderdelen',
      items: [
        { text: 'Back-ups en de hersteltest slaan zichzelf over als de schijf van de server te vol zou raken; de back-upkaart toont de vrije ruimte en de verwachte grootte van de volgende back-up. Bewaking waarschuwt al onder 25% vrij, ruim vóór updates bij 20% stoppen.', for: ['beheer'] },
        { text: 'Elke update maakt eerst een back-up en test de migraties op een wegwerpkopie van de gegevens. Mislukt dat, dan blijft de huidige versie draaien en staat de reden in Systeem > Updates.', for: ['beheer'] },
        { text: 'Een klant wissen (AVG) of zijn gegevens exporteren neemt nu ook offertes, werkorders, meldingen, beregeningsplannen, webshopbestellingen en facturen mee. Definitieve facturen blijven bewaard (fiscale bewaarplicht).', for: ['klanten'] },
      ],
    },
    {
      version: '1.97.2',
      date: '2026-12-18',
      title: 'Webshop: variantkeuze toont weer de optiewaarde',
      items: [
        { text: 'Op productkaarten en productpagina\'s met varianten toont de keuzelijst "Variant" weer de maat of waarde van elk subartikel in plaats van de artikelcode.' },
      ],
    },
    {
      version: '1.97.1',
      date: '2026-12-18',
      title: 'Hoofdproducten en categorieën samenvoegen',
      items: [
        { text: 'Twee of meer hoofdproducten kies je in de artikellijst en voeg je samen met "Groepen samenvoegen": je kiest welk hoofdproduct blijft, ziet alle subartikelen met hun optiewaarde, sleept ze in de gewenste volgorde en moet dubbele waarden eerst aanpassen. De andere hoofdproducten worden gearchiveerd en hun webshopadres stuurt door.', for: ['voorraad'] },
        { text: 'In Artikelen > Indeling vink je categorieën aan en voeg je ze samen in één categorie ("Samenvoegen…"). Artikelen en onderliggende categorieën gaan mee, de lege categorieën verdwijnen en hun webshopadres stuurt door naar de gekozen categorie.', for: ['beheer'] },
      ],
    },
    {
      version: '1.97.0',
      date: '2026-12-18',
      title: 'Voorraad bij gereed werkorders en veiligere achtergrondtaken',
      items: [
        { text: 'Een gereed gemelde werkorder boekt het geplande materiaal nog maar één keer af. Opnieuw opslaan (notitie, uren) boekt niets meer bij; heropenen en opnieuw gereed boekt alleen het verschil.', for: ['werkorders', 'voorraad'] },
        { text: 'Twee tellingen die tegelijk starten krijgen nooit hetzelfde nummer.', for: ['voorraad'] },
        { text: 'Lange achtergrondtaken (Google Drive-kopie, AI-opzoekrondes, Visma) houden mails en de bewaking niet meer op.', for: ['beheer'] },
      ],
    },
    {
      version: '1.96.9',
      date: '2026-12-18',
      title: 'Kortere back-uplijsten',
      items: [
        { text: 'Op Back-ups tonen de lijsten met Drive-back-ups en server-back-ups nu 10 per pagina, en de keuzelijst bij terugzetten toont de nieuwste 10 nachtelijke back-ups (met een vinkje voor alle).', for: ['beheer'] },
      ],
    },
    {
      version: '1.96.8',
      date: '2026-12-18',
      title: 'PHP-beveiligingsupdate 8.5.14',
      items: [],
    },
    {
      version: '1.96.7',
      date: '2026-12-17',
      title: 'De webshop draait volledig in de nieuwe app',
      items: [
        { text: 'Afrekenen, de bestelpagina, de aanmeldpagina van de planner en de standaard juridische pagina\'s (algemene voorwaarden, privacy, herroeping, cookies) halen hun gegevens nu uit de nieuwe app. Ook onbekende adressen, oude adressen en adressen zonder slash beantwoordt de nieuwe app. Voor klanten verandert er niets.' },
        { text: 'Nieuwe controle in Beheer > Systeem > Bewaking: "Verkeer naar de oude winkel-app" telt verzoeken die nog bij de oude webshop komen (alleen bij een noodschakelaar of voorbeeldweergave). De controle "Snelheid webshop: oude en nieuwe pagina" is vervallen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.96.6',
      date: '2026-12-17',
      title: 'Winkelwagen, zoeken, groothandel en accountpagina\'s halen hun gegevens uit de nieuwe app',
      items: [
        { text: 'De winkelwagen, de zoekpagina, het groothandelsvenster en de accountpagina\'s van de webshop (inloggen, registreren, wachtwoord, e-mailadres bevestigen, Mijn account, Mijn bestellingen, projectlijsten en offertes) halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.' },
        { text: 'Afhalen staat standaard uit. Het kan nog steeds aan in Beheer > Webshop > Verzenden.', for: ['beheer'] },
      ],
    },
    {
      version: '1.96.5',
      date: '2026-12-17',
      title: 'Webshopbestanden, formulieren en SEO-bestanden uit de nieuwe app',
      items: [
        { text: 'Afbeeldingen, lettertypen, stijl- en scriptbestanden van de webshop, artikelfoto\'s, PDF-downloads, robots.txt, de sitemap, llms.txt, de productfeed, de zoeksuggesties, het adres opzoeken bij postcode en de btw-nummercontrole komen nu uit de nieuwe app, niet meer uit de oude webshop. Ook alle formulieren van de webshop (inloggen, registreren, wachtwoord, e-mail bevestigen, zakelijk account, winkelwagen, Vaak samen besteld, voorraadmelding, offerte aanvragen, projectlijst opslaan, contact en de acties van het groothandelsvenster) worden nu door de nieuwe app afgehandeld. Voor klanten verandert er niets; het groothandelsvenster toont de uitkomst van een actie nu ook in de nieuwe pagina.' },
      ],
    },
    {
      version: '1.96.4',
      date: '2026-12-17',
      title: 'Productpagina\'s halen hun gegevens uit de nieuwe app',
      items: [
        { text: 'De productpagina\'s van de webshop (met subartikelen, verpakkingen, levertijd, levermethodes, Past bij en Vaak samen besteld, downloads en "Lees meer") halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.' },
      ],
    },
    {
      version: '1.96.3',
      date: '2026-12-17',
      title: 'Categoriepagina\'s halen hun gegevens uit de nieuwe app',
      items: [
        { text: 'De hoofdcategorie- en categoriepagina\'s van de webshop (met filters, sortering, verpakkingen en specificatiefilters) halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.' },
      ],
    },
    {
      version: '1.96.2',
      date: '2026-12-17',
      title: 'Homepage en kennisbank halen hun gegevens uit de nieuwe app',
      items: [
        { text: 'De homepage, Over ons, de kennisbank, de adviespagina\'s en eigen informatiepagina\'s van de webshop halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.' },
      ],
    },
    {
      version: '1.96.1',
      date: '2026-12-17',
      title: 'Contactpagina haalt zijn gegevens uit de nieuwe app',
      items: [
        { text: 'De contactpagina van de webshop haalt zijn gegevens nu helemaal uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets. Dit is de eerste stap om de oude webshop helemaal uit te zetten.' },
        { text: 'Nieuwe noodschakelaar in Beheer > Instellingen > Webshop: nieuwe techniek: "Paginagegevens uit de nieuwe app" (staat standaard aan). Alleen uitzetten bij een storing.', for: ['beheer'] },
      ],
    },
    {
      version: '1.96.0',
      date: '2026-12-17',
      title: 'Back-ups terugzetten en volledige hersteltest',
      items: [
        { text: 'Back-ups: elke dag een incrementele en elke week een volledige back-up. Het schema en de bewaartermijn stel je zelf in bij Beheer > Systeem > Back-ups.', for: ['beheer'] },
        { text: 'Terugzetten kan nu vanuit de app: de hele database (met eerst automatisch een veiligheidsback-up) of losse records uit een back-up, met een overzicht van wat er verandert.', for: ['beheer'] },
        { text: 'De wekelijkse hersteltest zet het hele systeem uit een back-up op in losse tijdelijke containers en meet hoe lang het duurt van leeg tot live. Uitslag, tijd per stap en de historie staan bij Back-ups en in het Excel-rapport; Bewaking waarschuwt bij een mislukte test.', for: ['beheer'] },
      ],
    },
    {
      version: '1.95.1',
      date: '2026-12-17',
      title: 'Afrekenen volledig in de nieuwe webshop',
      items: [
        { text: 'Een bestelling plaatsen in de webshop werkt nu volledig in de nieuwe webshop: verzendkosten, totalen, adrescontrole, captcha en het plaatsen zelf. Een bestelling wordt nooit twee keer geplaatst, ook niet bij dubbel klikken. Voor klanten verandert er niets.' },
      ],
    },
    {
      version: '1.95.0',
      date: '2026-12-17',
      title: 'Betalen, factuur, pakbon en account na gastbestelling in de nieuwe webshop',
      items: [
        { text: 'Doorgaan naar betalen, de factuur downloaden, een eigen pakbon uploaden en een account maken na een gastbestelling werken nu volledig in de nieuwe webshop. Voor klanten verandert er niets.' },
      ],
    },
    {
      version: '1.94.9',
      date: '2026-12-17',
      title: 'Planner-aanmelding, Alles in winkelwagen en retouren in de nieuwe webshop',
      items: [
        { text: 'Aanmelden voor de planner, "Alles in winkelwagen" vanuit de planner en een retour aanvragen of intrekken werken nu volledig in de nieuwe webshop. Voor klanten verandert er niets.' },
        { text: 'De onzichtbare captcha van deze webshopformulieren volgt nu Beheer > Toegang & beveiliging.', for: ['beheer'] },
      ],
    },
    {
      version: '1.94.8',
      date: '2026-12-17',
      title: 'Afrekenen, bestelpagina en planner-aanmelding in de nieuwe techniek',
      items: [
        { text: 'Webshop: afrekenen, de pagina van een bestelling en de aanmeldpagina van de planner werken nu ook in de nieuwe techniek. Ze zien er precies hetzelfde uit en werken hetzelfde. Dit staat meteen aan; uitzetten kan alleen bij een storing in Beheer > Instellingen > Webshop: nieuwe techniek.', for: ['beheer'] },
        { text: 'Webshop: het afrekenformulier past nu op een telefoon; je hoeft niet meer opzij te scrollen.' },
      ],
    },
    {
      version: '1.94.7',
      date: '2026-12-17',
      title: 'Projectveld in de winkelwagen sluit aan op de knoppen',
      items: [
        { text: 'Het veld voor de naam van een projectlijst in de winkelwagen heeft nu dezelfde hoogte en stijl als de knoppen ernaast.' },
      ],
    },
    {
      version: '1.94.6',
      date: '2026-12-17',
      title: 'Webshop in nieuwe techniek: offerte aanvragen en accountformulieren',
      items: [
        { text: 'Webshop (nieuwe techniek): het formulier *Offerte aanvragen* onder de winkelwagen (zakelijke klanten) is nu ook in de nieuwe techniek gebouwd en gaat mee met de schakelaar voor inloggen en Mijn account.' },
        { text: 'Webshop (nieuwe techniek): projectlijst in de winkelwagen zetten of verwijderen, offerte als PDF downloaden en akkoord geven, een bestelling opnieuw in de winkelwagen zetten, een bestelling wijzigen en de eigen pakbon bekijken werken nu in de nieuwe techniek. Ze werken meteen, zonder schakelaar.' },
      ],
    },
    {
      version: '1.94.5',
      date: '2026-12-17',
      title: 'Webshop in nieuwe techniek staat standaard aan, aantalveld niet meer dubbel',
      items: [
        { text: 'Webshop: alle pagina\'s in de nieuwe techniek staan nu standaard aan, zonder dat je iets hoeft in te stellen.' },
        { text: 'Webshop: na het wisselen tussen incl. en excl. btw stond er op de productkaarten een tweede aantalveld en was de knop "In winkelwagen" afgekapt. Dat is hersteld.' },
      ],
    },
    {
      version: '1.94.4',
      date: '2026-12-17',
      title: 'Webshop in nieuwe techniek: pagina\'s niet meer afgekapt',
      items: [
        { text: 'Webshop (nieuwe techniek): de pagina\'s in de nieuwe techniek toonden soms geen menu, account en winkelwagen en liepen scheef. Dat is hersteld.' },
      ],
    },
    {
      version: '1.94.3',
      date: '2026-12-17',
      title: 'Prijzen incl. of excl. btw wisselen in de webshop zonder de pagina te herladen',
      items: [
        { text: 'Webshop (nieuwe techniek): klik je op Incl. of Excl. btw, dan veranderen de prijzen meteen en laadt de pagina niet meer opnieuw. Je keuze wordt nog steeds onthouden voor de volgende pagina.' },
      ],
    },
    {
      version: '1.94.2',
      date: '2026-12-17',
      title: 'Mijn profiel en Mijn bestelling netter ingedeeld',
      items: [
        { text: 'In de webshop staan de blokken van Mijn profiel op een breed scherm naast elkaar, en de pagina van een bestelling is overzichtelijker: regels links, aflevering en betaling rechts.' },
      ],
    },
    {
      version: '1.94.1',
      date: '2026-12-17',
      title: 'Contact en groothandel van de webshop via de nieuwe techniek (schakelaars)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek kun je de contactpagina en het groothandelsvenster apart aanzetten via de nieuwe app. Ze zien er precies hetzelfde uit en werken hetzelfde. Uit (standaard) is het de oude pagina. Proberen kan op /test/contact/ en /test/groothandel/.', for: ['beheer'] },
      ],
    },
    {
      version: '1.94.0',
      date: '2026-12-17',
      title: 'Klanten alleen in de webshop, nieuw artikel compleet, prijsvoorstellen op kostprijs',
      items: [
        { text: 'Webshopklanten kunnen niet meer inloggen op het beheer (/app); hun account staat in de webshop.' },
        { text: 'Bij een nieuw artikel of subartikel staan meteen alle blokken klaar, net als bij een bestaand artikel.', for: ['voorraad'] },
        { text: 'Het artikel toont de kostprijs (inkoop + transport) en de marge daarop in % en per stuk. Prijsbepaling heet nu "Kostprijs × factor".', for: ['voorraad'] },
        { text: 'Verandert de kostprijs of factor, dan verschijnt een prijsvoorstel met Overnemen of Negeren. De verkoopprijs verandert nooit vanzelf. Alle voorstellen staan onder Artikelen > Prijzen na te kijken.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.93.9',
      date: '2026-12-17',
      title: 'Mijn profiel in de webshop',
      items: [
        { text: 'Webshop: klanten hebben nu Mijn profiel in de webshop zelf (knop op Mijn account). Daar wijzig je je naam en telefoonnummer, je e-mailadres (met je huidige wachtwoord; je krijgt een bevestigingslink op het nieuwe adres en een melding op het oude) en je wachtwoord (je wordt dan op je andere apparaten uitgelogd).' },
        { text: 'Webshop: de link *Mijn profiel* bij het afrekenen gaat nu naar Mijn profiel in de webshop.' },
      ],
    },
    {
      version: '1.93.8',
      date: '2026-12-17',
      title: 'Inloggen en Mijn account van de webshop via de nieuwe techniek (schakelaar)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je inloggen, registreren, wachtwoord vergeten, Mijn account en Mijn bestellingen aan via de nieuwe app. Alles ziet er precies hetzelfde uit en werkt hetzelfde. Uit (standaard) is het de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/inloggen/.', for: ['beheer'] },
        { text: 'Webshop: klanten zien in Mijn account geen knoppen meer naar de planner, het portaal en het profiel in de app.' },
      ],
    },
    {
      version: '1.93.7',
      date: '2026-12-17',
      title: 'Webshop - variantkeuze in de ingestelde volgorde en Past bij ook bij hoofdartikelen',
      items: [
        { text: 'Webshop: de variant-keuzelijst op de productpagina en op de productkaarten toont de subartikelen nu in de volgorde die je in het blok Subartikelen hebt ingesteld (slepen of pijltjes).', for: ['beheer'] },
        { text: 'Webshop: een Past bij-koppeling naar een hoofdartikel met varianten werkt nu ook. Het blok verschijnt op de pagina van het hoofdartikel (bij elke gekozen variant), en het hoofdartikel telt als beschikbaar zodra een variant beschikbaar is.', for: ['beheer'] },
      ],
    },
    {
      version: '1.93.6',
      date: '2026-12-17',
      title: 'Winkelwagen van de webshop via de nieuwe techniek (schakelaar)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de winkelwagen aan via de nieuwe app. Hij ziet er precies hetzelfde uit en werkt hetzelfde: aantallen wijzigen, verwijderen, offerte, projectlijst en verzendkosten. Uit (standaard) is het de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/winkelwagen/.', for: ['beheer'] },
      ],
    },
    {
      version: '1.93.5',
      date: '2026-12-17',
      title: 'Technische specificaties per artikel en filters erop in de webshop',
      items: [
        { text: 'Artikelen: nieuw scherm Beheer > Specificaties. Leg per productcategorie de kenmerken vast (zoals Vermogen in kW, Spanning, Aansluiting) en kies welke als filter in de webshop komen. Subcategorieën nemen de kenmerken van de bovenliggende categorie over.', for: ['beheer'] },
        { text: 'Artikelen: op het artikelscherm staat het blok Specificaties. Bij een artikelgroep vul je per variant in, of één keer bij "Gelijk voor alle varianten". Een blok uit Excel plakken werkt, en pk wordt uit kW berekend als het leeg is.', for: ['voorraad'] },
        { text: 'Artikelen: bij Import en export download je de specificaties van een categorie naar Excel, vult ze aan en leest ze weer in. Eerst zie je wat er verandert, daarna voer je het door.', for: ['voorraad'] },
        { text: 'Webshop: in de nieuwe webshop filter je categorie- en zoekpagina\'s op deze specificaties, met aantallen per keuze. Bij een product met varianten blijven alleen de passende varianten over.', for: ['beheer'] },
      ],
    },
    {
      version: '1.93.4',
      date: '2026-12-17',
      title: 'Startpagina van de webshop via de nieuwe techniek (schakelaar)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de startpagina aan via de nieuwe app. Hij ziet er precies hetzelfde uit en werkt hetzelfde, ook het aanvraagformulier voor zakelijke klanten. Uit (standaard) is het de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/.', for: ['beheer'] },
      ],
    },
    {
      version: '1.93.3',
      date: '2026-12-17',
      title: 'Mobiele app: tekst verdwijnt niet meer achter de balken',
      items: [
        { text: 'In de mobiele app scrolt de tekst nu alleen tussen de bovenbalk en de onderbalk; hij verdwijnt niet meer achter de navigatiebalk en het scherm schuift niet meer zijwaarts of op en neer mee.' },
      ],
    },
    {
      version: '1.93.2',
      date: '2026-12-17',
      title: 'Kennisbank, adviespagina\'s en vaste pagina\'s van de webshop via de nieuwe techniek (schakelaar)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je Over ons, de vaste pagina\'s, de kennisbank en de adviespagina\'s aan via de nieuwe app. Ze zien er precies hetzelfde uit en werken hetzelfde. Uit (standaard) zijn het de oude pagina\'s; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/kennisbank/, /test/advies/, /test/over-ons/ en /test/pagina/<naam>/.', for: ['beheer'] },
        { text: 'Bewaking: een nieuwe controle laat elk uur zien hoe snel de oude en de nieuwe webshoppagina\'s zijn.', for: ['beheer'] },
      ],
    },
    {
      version: '1.93.1',
      date: '2026-12-17',
      title: 'Voorraad met aantal in de webshop, optiewaarde per subartikel',
      items: [
        { text: 'Webshop: bij "Automatisch (volgens voorraad)" staat nu altijd het aantal bij het artikel, bijvoorbeeld "12 op voorraad", op de kaart en op de productpagina. De opties "Op voorraad met aantal" en "Wordt samengesteld" zijn weg; artikelen die erop stonden staan nu op Automatisch.', for: ['voorraad', 'beheer'] },
        { text: 'Subartikelen: de tekst in de keuzelijst ("Optiewaarde in dropdown") pas je direct aan in het blok Subartikelen, met een voorbeeld van de keuzelijst eronder. Boven de keuzelijst in de webshop staat altijd "Variant".', for: ['voorraad', 'beheer'] },
        { text: 'Een nieuw subartikel neemt de afbeelding en de webshoptekst van het hoofdproduct over.', for: ['voorraad', 'beheer'] },
      ],
    },
    {
      version: '1.93.0',
      date: '2026-12-17',
      title: 'Zoekpagina van de webshop via de nieuwe techniek (schakelaar)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de zoekpagina aan via de nieuwe app. Ze ziet er precies hetzelfde uit en werkt hetzelfde. Uit (standaard) is de oude pagina; terugzetten is de schakelaar weer uit. Proberen kan altijd op /test/zoeken/?q=slang.', for: ['beheer'] },
      ],
    },
    {
      version: '1.92.9',
      date: '2026-12-17',
      title: 'Categoriepagina\'s van de webshop via de nieuwe techniek (schakelaar)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de pagina\'s van hoofdcategorieën en categorieën aan via de nieuwe app. Ze zien er precies hetzelfde uit en werken hetzelfde (filters, sorteren, pagina\'s). Uit (standaard) is de oude pagina; terugzetten is de schakelaar weer uit.', for: ['beheer'] },
      ],
    },
    {
      version: '1.92.8',
      date: '2026-12-17',
      title: 'Registreren als bestaande klant en automatische verzendklasse',
      items: [
        { text: 'Webshop: registreren met het e-mailadres van een klant die al in de app stond gaf "Server Error". Die klant krijgt nu een mail om zelf een wachtwoord in te stellen; een fout in de webshop toont altijd een Nederlandse melding.', for: ['beheer'] },
        { text: 'Verzendklassen: per klasse een Max gewicht, Max gordelmaat en Max lengte. Een artikel of verpakking op Automatisch (standaard) krijgt de eerste klasse die past; bij het artikel staat welke klasse nu geldt en waarom. Een gekozen klasse gaat altijd voor. Bedragen tonen "(Ex. BTW)".', for: ['beheer'] },
      ],
    },
    {
      version: '1.92.7',
      date: '2026-12-17',
      title: 'Productpagina van de webshop via de nieuwe techniek (schakelaar)',
      items: [
        { text: 'Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek zet je de productpagina aan via de nieuwe app. Hij ziet er precies hetzelfde uit. Uit (standaard) is de oude pagina; terugzetten is de schakelaar weer uit.', for: ['beheer'] },
      ],
    },
    {
      version: '1.92.6',
      date: '2026-12-17',
      title: 'Prijs met komma op de testpagina van de webshop',
      items: [
        { text: 'Webshop: de testpagina onder /test/product/<naam>/ toont prijzen weer met een komma (€ 0,36), net als de gewone productpagina.', for: ['beheer'] },
      ],
    },
    {
      version: '1.92.5',
      date: '2026-12-17',
      title: 'Testpagina webshop in de nieuwe techniek',
      items: [
        { text: 'Webshop: onder /test/product/<naam>/ staat een testversie van de productpagina, gebouwd met de onderdelen van de nieuwe app. Hij ziet er precies hetzelfde uit als de gewone pagina, staat niet in zoekmachines en de gewone productpagina\'s blijven ongewijzigd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.92.4',
      date: '2026-12-17',
      title: 'Mobiele app: factuur openen, accountmenu onder je initialen, niet meer uitzoomen',
      items: [
        { text: 'Een openstaande factuur in de mobiele app is nu aan te tikken: je ziet klant, regels, totalen en opent de pdf.' },
        { text: 'Het menu met Meldingen en Uitloggen opent links, direct onder je initialen.' },
        { text: 'Log je in vanuit de mobiele app, dan staat "Ingelogd blijven" al aangevinkt (30 dagen), zodat je niet steeds opnieuw hoeft in te loggen.' },
        { text: 'Je kunt in de mobiele app niet meer in- of uitzoomen met twee vingers.' },
      ],
    },
    {
      version: '1.92.3',
      date: '2026-12-17',
      title: 'Medewerkers zien in de webshop ook verpakkingen voor zakelijke klanten',
      items: [
        { text: 'Ben je als medewerker ingelogd en kijk je in de webshop, dan zie je in de keuzelijst Verpakking ook de verpakkingen die alleen voor zakelijke klanten zijn, met "(alleen zakelijk)" en de zakelijke prijs erbij. Gasten zien ze nog steeds niet.', for: ['beheer'] },
      ],
    },
    {
      version: '1.92.2',
      date: '2026-12-17',
      title: 'Mobiele app scrolt niet meer onnodig en heeft een nettere terugknop',
      items: [
        { text: 'Het startscherm van de mobiele app scrolt niet meer als alles al op het scherm past.' },
        { text: 'Op schermen zonder knoppen is de terugbalk nu alleen een kleine ronde terugknop in plaats van een brede witte balk.' },
      ],
    },
    {
      version: '1.92.1',
      date: '2026-12-17',
      title: 'Categorieën in vijf niveaus, gelijk aan de webshop',
      items: [
        { text: 'Categorieën kunnen nu vijf niveaus diep, net als het menu van de webshop. Indeling toont de categorieën als boom, in de volgorde van het menu.', for: ['voorraad'] },
        { text: 'De volledige categorieboom van de webshop staat nu in Indeling, met dezelfde namen en volgorde. Bestaande categorieën met dezelfde naam zijn samengevoegd en op de goede plek gezet.', for: ['voorraad'] },
        { text: 'Artikelen zonder categorie staan nu in de categorie waar de webshop ze toont. Producten in "Overig" en artikelen die niet in de webshop staan, houden geen categorie: die vind je met het filter "Alleen zonder categorie".', for: ['voorraad'] },
      ],
    },
    {
      version: '1.92.0',
      date: '2026-12-17',
      title: 'Omzetrapport telt verkopen vlak na middernacht op de juiste dag',
      items: [
        { text: 'Verkopen tussen 00:00 en 01:00 (zomer 02:00) staan nu op de juiste dag in het verkooprapport en de dashboardcijfers.', for: ['beheer'] },
      ],
    },
    {
      version: '1.91.9',
      date: '2026-12-17',
      title: 'Offerte in delen omzetten, aanbetaling verrekenen en documentketen',
      items: [
        { text: 'Een geaccepteerde offerte zet je nu ook in delen om naar een verkooporder: vink per regel aan wat je wilt bestellen en vul het aantal in. De rest blijft open voor een volgende keer, arbeid gaat naar de werkorder en een regel wordt nooit twee keer omgezet. Een offerte met korting zet je in één keer om.', for: ['beheer'] },
        { text: 'De aanbetaling van een offerte wordt precies één keer verrekend: op de eerste factuur van een verkooporder of op de eindfactuur, wat het eerst komt. Nooit dubbel, nooit onder nul.', for: ['beheer', 'facturen'] },
        { text: 'De orderbevestiging gaat als PDF mee in de mail, samen met de aanbetalingsfactuur. Op de orderbevestiging en de factuur staat "Uw offerte" met het offertenummer.', for: ['beheer'] },
        { text: 'Offerte, verkooporder, werkorder, factuur en zending tonen bovenaan de keten met links naar elkaar.', for: ['offertes', 'werkorders', 'facturen', 'voorraad'] },
        { text: 'Subartikelen slepen werkt nu ook met twee regels en naar de eerste of laatste plek: een lijn laat zien waar de regel komt. Zo ook in "Onder hoofdproduct zetten".', for: ['voorraad'] },
        { text: 'Zoeken in de artikellijst toont een gevonden subartikel onder zijn opengeklapte hoofdproduct, nooit als losse regel.', for: ['voorraad'] },
        { text: 'Artikelen samenvoegen heeft nu "Zelf samenstellen": zoek losse artikelen en voeg ze samen tot een artikelgroep.', for: ['voorraad'] },
        { text: 'In de artikellijst filter je op "Laten leveren door leverancier" (alle, aan, uit). Samen met Bulk bewerken zet je de optie in één keer uit.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.91.8',
      date: '2026-12-17',
      title: 'Pushmeldingen in de mobiele app',
      items: [
        { text: 'De mobiele app kan nu pushmeldingen sturen: als een werkorder voor jou wordt ingepland of verzet, en bij een nieuwe melding. Zet het aan op het startscherm of via je naam > Meldingen. Per soort uit te zetten, met stille uren van 21:00 tot 07:00.', for: ['werkorders'] },
        { text: 'Pushmelding bij nieuwe punten onder Aandacht nodig van inkooporders.', for: ['voorraad'] },
        { text: 'Beheer > Modules > Mobiele app heeft schakelaars voor pushmeldingen, per soort.', for: ['beheer'] },
        { text: 'De schermen Inkooporder, Artikel en Gesprek vastleggen in de mobiele app hebben dezelfde nette kaarten als de andere app-schermen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.91.7',
      date: '2026-12-17',
      title: 'Nieuw subartikel via het artikelscherm',
      items: [
        { text: '"+ Nieuw subartikel" bij een hoofdproduct opent nu het scherm Nieuw artikel: hoofdproduct, categorie, soort en leveranciers staan al ingevuld, je vult alleen de waarden (bijvoorbeeld diameter) en de prijzen in. De code volgt dezelfde regel als altijd.', for: ['voorraad'] },
        { text: 'Het losse formulier "Subartikel toevoegen" onderaan het hoofdproduct is weg.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.91.6',
      date: '2026-12-17',
      title: 'Mobiele app: knoppen binnen handbereik',
      items: [
        { text: 'In de mobiele app staan de terugknop en de belangrijkste knoppen nu onderin, net boven het menu, binnen bereik van je duim.', for: ['voorraad', 'orderpick'] },
        { text: 'Op het startscherm staan de knoppen en het zoekveld onderin. Bovenin zie je wat aandacht nodig heeft.', for: ['voorraad', 'orderpick'] },
        { text: 'Je naam bovenin is een rondje met je initialen. Tik erop voor je naam en Uitloggen.', for: ['voorraad', 'orderpick'] },
        { text: 'Picken, Ontvangen en Tellen verversen vanzelf. De knop Vernieuwen is weg en Ontvangen zonder inkooporder is een gewone knop onderin.', for: ['voorraad', 'orderpick'] },
      ],
    },
    {
      version: '1.91.5',
      date: '2026-12-17',
      title: 'Mobiele app met planning, werkbon, klanten, offerte, notities en facturen',
      items: [
        { text: 'In de mobiele app staat nu de planning (dag en week). Met het recht Planning verzet je een werkorder of plan je er een in.', for: ['werkorders', 'planning'] },
        { text: 'Werkbon afmelden in de mobiele app: stappen afvinken, uren, materiaal, foto\'s en handtekening van de klant.', for: ['werkorders'] },
        { text: 'Klant opzoeken in de mobiele app, met bellen, mailen, route en direct een offerte.', for: ['klanten'] },
        { text: 'Voorraad checken in de mobiele app: zoeken of de barcode scannen.', for: ['voorraad'] },
        { text: 'Snelle offerte in de mobiele app: klant, artikelen en uren, opgeslagen als concept.', for: ['offertes'] },
        { text: 'Eigen taken en notities in de mobiele app, ingesproken of met een foto.', for: ['werkorders'] },
        { text: 'Openstaande facturen in de mobiele app, de oudste vervaldatum bovenaan.', for: ['facturen'] },
        { text: 'Hoeveel dagen vooruit de mobiele app waarschuwt bij Aandacht nodig stel je in bij Beheer > Instellingen > Mobiele app.', for: ['voorraad'] },
        { text: 'Elk onderdeel van de mobiele app zet je apart uit in Beheer > Modules. Een onderdeel verdwijnt ook als de module zelf uit staat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.91.4',
      date: '2026-12-17',
      title: 'Logboek van inkooporders en leveranciers op de pc',
      items: [
        { text: 'Een inkooporder toont nu ook op de pc de datums, status, foto\'s en het logboek dat in de mobiele app is vastgelegd.', for: ['voorraad'] },
        { text: 'Bij een leverancier staat het logboek: gesprekken en wijzigingen van al zijn inkooporders, met een link naar de order.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.91.3',
      date: '2026-12-16',
      title: 'Lange variantnamen, maatnotatie en voorraadweergave in de webshop',
      items: [
        { text: 'Een variantnaam mag net zo lang zijn als een artikelnaam, en bij "Onder hoofdproduct zetten" volgt het voorstel de stijl van de bestaande subartikelen.', for: ['voorraad'] },
        { text: 'Maten van een diameter en een draadmaat staan als "16 x 1/2". Onder Artikelen omzetten zet je bestaande maten in één keer om, na controle van de lijst.', for: ['voorraad'] },
        { text: 'In de webshop toont "Op voorraad met aantal" weer het aantal.' },
      ],
    },
    {
      version: '1.91.2',
      date: '2026-12-16',
      title: 'Mobiele app start zonder zwart scherm',
      items: [
        { text: 'De mobiele app opent sneller en toont op de iPhone bij het starten het logo op wit in plaats van een zwart scherm. Zet de app één keer opnieuw op het beginscherm om het startbeeld te krijgen.', for: ['voorraad', 'orderpick'] },
      ],
    },
    {
      version: '1.91.1',
      date: '2026-12-16',
      title: 'Past bij staat nu op de productpagina\'s in de webshop',
      items: [
        { text: 'Een artikel dat je bij Past bij van een ander artikel zet, verschijnt in de webshop op de productpagina van dat andere artikel (bijvoorbeeld een drukschakelaar bij de pompen waar hij op past).', for: ['voorraad'] },
        { text: 'Het blok Past bij toont alleen artikelen die leverbaar zijn, zoals altijd.' },
      ],
    },
    {
      version: '1.91.0',
      date: '2026-12-16',
      title: 'Subartikel kopiëren',
      items: [
        { text: 'Bij een subartikel staat nu de knop Kopiëren: kies de nieuwe waarde (bijvoorbeeld een andere maat), controleer naam, code en prijzen en sla op. Leverancier, categorie, verpakkingen, tekst en webshopinstellingen gaan mee; voorraad, EAN en historie niet.', for: ['voorraad'] },
        { text: 'De kopie komt direct onder het origineel; met "Opslaan en nog een kopie" maak je meteen de volgende maat.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.90.9',
      date: '2026-12-16',
      title: 'Subartikel toevoegen werkt weer en noemt het veld bij een fout',
      items: [
        { text: 'Een subartikel toevoegen werkt ook met een nieuwe waarde (bijvoorbeeld een nieuwe maat); de lijst met bestaande waarden is alleen een suggestie.', for: ['voorraad'] },
        { text: 'Een fout bij Subartikel toevoegen noemt het veld en de reden, en het veld krijgt een rode rand.', for: ['voorraad'] },
        { text: 'Diameter en Draadmaat staan alleen nog in het formulier bij artikelgroepen met een soort.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.90.8',
      date: '2026-12-16',
      title: 'Bewaking meldt artikelen waarvan de verpakking niet in de webshop komt',
      items: [
        { text: 'Beheer > Systeem > Bewaking waarschuwt voor artikelen met verpakkingen waarvan er geen enkele actief en voor iedereen is; dan staat er geen keuzelijst Verpakking in de webshop.', for: ['beheer'] },
      ],
    },
    {
      version: '1.90.7',
      date: '2026-12-16',
      title: 'Subartikel toevoegen werkt weer en noemt het veld bij een fout',
      items: [
        { text: 'Een subartikel toevoegen werkt ook met een nieuwe waarde (bijvoorbeeld een nieuwe maat); de lijst met bestaande waarden is alleen een suggestie.', for: ['voorraad'] },
        { text: 'Een fout bij Subartikel toevoegen noemt het veld en de reden, en het veld krijgt een rode rand.', for: ['voorraad'] },
        { text: 'Diameter en Draadmaat staan alleen nog in het formulier bij artikelgroepen met een soort.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.90.6',
      date: '2026-12-16',
      title: 'Kennisbank en pagina\'s beheren',
      items: [
        { text: 'Beheer > Webshop-inhoud heeft nu "Kennisbank & pagina\'s": maak artikelen, landingspagina\'s en informatiepagina\'s met omslagafbeelding, inleiding, publicatiedatum, gekoppelde artikelen en categorieën, en kies in welke kolom van de voet een pagina staat. Zoeken en filteren op soort en stand kan in de lijst. In de webshop staan artikelen op /kennisbank/, landingspagina\'s op /advies/ en pagina\'s in de gekozen kolom van de nieuwe voet; een artikel dat aan een product gekoppeld is verschijnt bij dat product onder "Handig om te lezen".', for: ['beheer'] },
      ],
    },
    {
      version: '1.90.5',
      date: '2026-12-16',
      title: 'Verzendklasse in bulk bewerken en in Excel',
      items: [
        { text: 'Bij Artikelen > Bulk bewerken kun je nu de verzendklasse van meerdere artikelen tegelijk instellen, of laten teruggaan naar "volgt artikelgroep of categorie". Je ziet eerst een controle met oud en nieuw per artikel.', for: ['voorraad', 'beheer'] },
        { text: 'De Excel-export van artikelen heeft een kolom Verzendklasse. Bij het importeren zet je de naam van een klasse uit Beheer > Webshop > Verzenden in die kolom, of "volgt"; een leeg vakje laat het artikel zoals het is.', for: ['voorraad', 'beheer'] },
      ],
    },
    {
      version: '1.90.4',
      date: '2026-12-16',
      title: 'Pickinglijst in looproute-volgorde met locaties per verpakking',
      items: [
        { text: 'Nieuw scherm Beheer > Locaties: maak magazijnlocaties aan (bijvoorbeeld 40C-1, 20C-1) en zet ze met slepen in de volgorde van de looproute.', for: ['beheer'] },
        { text: 'Op het artikelscherm kies je de locatie per artikel en eventueel een andere locatie per verpakking. Een doos kan dus in container 20C liggen terwijl de losse stuks in 40C liggen.', for: ['voorraad'] },
        { text: 'De pickinglijst (app en afdruk) loopt langs de looproute en toont de locatie van de bestelde verpakking. Regels zonder locatie staan onderaan, per hoofdcategorie en artikelcode.' },
        { text: 'Op het bestelscherm staat een label "In picking" of "Gepickt" zodra het picken is gestart of klaar is.' },
      ],
    },
    {
      version: '1.90.3',
      date: '2026-12-16',
      title: 'Verzendklassen in de webshop',
      items: [
        { text: 'In de webshop rekent de bezorging in Nederland nu met de verzendklassen: de zwaarste klasse in de winkelwagen telt één keer, met de drempel voor gratis bezorgen per klanttype ("Nog € X tot gratis bezorging") en de toeslag voor de Waddeneilanden op basis van de postcode van het afleveradres. Staat er een artikel in de winkelwagen dat alleen afgehaald kan worden, of niet naar de Waddeneilanden mag, dan kan de klant alleen afhalen. Zonder verzendklassen en buiten Nederland blijven de verzendkosten zoals ze waren.' },
      ],
    },
    {
      version: '1.90.2',
      date: '2026-12-16',
      title: 'Verzendklassen voor de webshop',
      items: [
        { text: 'Nieuw in Beheer > Webshop > Verzenden: Verzendklassen. Per klasse een tarief en per klanttype (particulier, zakelijk, groothandel) een bedrag vanaf wanneer verzenden gratis is (leeg = nooit gratis), Alleen afhalen en de regel voor de Waddeneilanden (normaal, toeslag of niet mogelijk). Slepen bepaalt de volgorde, van licht (bovenaan) naar zwaar (onderaan): de klasse die in een winkelwagen het laagst in de lijst staat, telt. Eronder staan de postcodes van de Waddeneilanden en de standaard verzendklasse per categorie. Je begint met een startset (Doos/rol, Losse bulk, Europallet, Blokpallet, Lengtetransport, Alleen afhalen) met voorbeeldbedragen; pas die aan.', for: ['beheer'] },
        { text: 'Op een artikel staat het blok Verzending (webshop): kies de verzendklasse (standaard volgt het de categorie, met erbij welke klasse nu geldt), optioneel een andere klasse vanaf een aantal, en per verpakking een eigen klasse. De webshop, offertes en bestellingen gaan de klassen gebruiken in een volgende versie.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.90.1',
      date: '2026-12-16',
      title: 'Verzendkosten uit de verzendklassen op offertes en handmatige bestellingen',
      items: [
        { text: 'Een offerte krijgt vanzelf de regel Verzendkosten (onder Overig), berekend uit de verzendklassen van de artikelen, de klant en de postcode van het afleveradres. Pas je het bedrag zelf aan, dan blijft dat staan en zie je "aangepast"; met Opnieuw berekenen zet je het berekende bedrag terug. Kan iets alleen afgehaald worden, of gaat het naar het buitenland, dan komt er geen verzendregel. Wordt de offerte een bestelling, dan gaat de regel mee.', for: ['offertes'] },
        { text: 'Bij een nieuwe bestelling vult Verzendkosten excl. btw zich vanzelf uit de verzendklassen, met dezelfde "aangepast" en Opnieuw berekenen. Kies je afhalen, dan vervallen de verzendkosten.', for: ['beheer'] },
      ],
    },
    {
      version: '1.90.0',
      date: '2026-12-16',
      title: 'Mobiele app: tabbalk, terugpijl en netter ontwerp',
      items: [
        { text: 'De mobiele app heeft onderin een zwevende, doorschijnende tabbalk (Start, Inkoop, Picken, Ontvangen, Tellen) in plaats van het zijmenu.' },
        { text: 'Elk scherm opent bovenaan en begint onder de balk; in de balk staat een terugpijl en tik je op je naam om uit te loggen.' },
        { text: 'Picken, Ontvangen en Tellen zijn aparte schermen zonder schakelaar bovenin; de titel van Goederen ontvangen loopt niet meer over de knoppen.' },
        { text: 'Het app-icoon is het AquaTech-schildlogo van de webshop.' },
      ],
    },
    {
      version: '1.89.9',
      date: '2026-12-16',
      title: 'Verzendlabel GO! maken bij het picken',
      items: [
        { text: 'Na "Picken afronden" kun je in de pickapp direct het GO!-label maken: de colli worden voorgesteld uit wat je hebt gepickt, je past ze zo nodig aan, en met één tik meld je de zending aan bij GO!. Daarna open je het label om te printen en rond je de order af.' },
      ],
    },
    {
      version: '1.89.8',
      date: '2026-12-16',
      title: 'App op de telefoon zoomt niet meer uit',
      items: [
        { text: 'De app in de browser van je telefoon past altijd op de schermbreedte: de pagina zoomt niet meer uit en schuift niet meer opzij, net als de mobiele app. Inzoomen met twee vingers kan nog. Brede tabellen scrollen in hun eigen vak.' },
      ],
    },
    {
      version: '1.89.7',
      date: '2026-12-16',
      title: 'Mobiele app (deel 5): artikel en aandacht nodig',
      items: [
        { text: 'In de mobiele app (/pwa) opent een artikel uit de zoekbalk nu een eigen artikelscherm: op voorraad, onderweg (met de inkooporders erbij), verkoop- en inkoopprijs, voorkeursleverancier, locatie en gereserveerd. Knoppen voor Voorraad tellen, Bestellen, Foto toevoegen en Bekijk in webshop; "Alle blokken" opent het volledige artikel. Nodig: recht *Mobiele app: artikel*.', for: ['voorraad'] },
        { text: 'Het startscherm van de app toont *Aandacht nodig*: zendingen waarvan de vrije dagen bijna op zijn, inkooporders die te laat zijn en orders die na 3 dagen nog niet bevestigd zijn. Daaronder *Recent vastgelegd*: de laatste gesprekken en foto\'s.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.89.6',
      date: '2026-12-16',
      title: 'Mobiele app: alleen de eigen schermen, installatie-uitleg en uitnodiging',
      items: [
        { text: 'De mobiele app (/pwa) toont alleen nog de eigen schermen: het ☰-menu heeft Start, Inkoop (Gesprek vastleggen, Inkooporders) en Magazijn (Picken, Ontvangen, Tellen). Zoeken vindt artikelen en inkooporders. Niets in de app opent meer de pc-schermen. Tik op het logo om terug te gaan naar het beginscherm.', for: ['beheer'] },
        { text: 'Bij de eerste keer openen legt de app uit hoe je hem op het beginscherm van je iPhone of Android-telefoon zet.', for: ['beheer'] },
        { text: 'Beheer > Gebruikers > *Uitnodiging mobiele app*: mail een collega het adres van de app met dezelfde uitleg. De rol van die collega moet het recht *Mobiele app* hebben.', for: ['beheer'] },
        { text: 'Op de iPhone schuift de pagina niet meer opzij door een datumveld.', for: ['beheer'] },
        { text: 'De mobiele app werkt zichzelf bij: staat er een nieuwe versie klaar, dan laadt de app die zodra je hem weer opent of naar een ander scherm gaat. Alleen als je iets aan het invullen bent, vraagt een balk om te tikken, zodat er niets verloren gaat. Het icoon op het beginscherm is er nu ook (verwijder de app één keer van het beginscherm en zet hem er opnieuw op).', for: ['beheer'] },
      ],
    },
    {
      version: '1.89.5',
      date: '2026-12-16',
      title: 'Magazijn alleen in de mobiele app',
      items: [
        { text: 'Het menu Magazijn (Orderpick: picken, ontvangen, tellen) staat niet meer in het menu op de pc: die schermen zijn voor de telefoon. In de mobiele app (/pwa) staat Magazijn gewoon in het ☰-menu. Een link of bladwijzer naar /app/orderpick blijft werken.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.89.4',
      date: '2026-12-16',
      title: 'GO! Express-status volgt de zending',
      items: [
        { text: 'Een transportopdracht die bij GO! Express is aangemeld, vraagt elk uur de laatste status op bij GO! (aangemeld, opgehaald, onderweg, afgeleverd of probleem). Bij een verkoopzending komt de volglink van GO! erbij, en de zending gaat vanzelf naar onderweg en afgeleverd: de klant krijgt dan de mail van dat moment, als die aanstaat.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.89.3',
      date: '2026-12-16',
      title: 'Korting per offerteregel',
      items: [
        { text: 'Elke offerteregel heeft nu een veld Korting: typ 10% of een bedrag per stuk (2,50). De bruto prijs blijft staan, het totaal van de regel en van de offerte rekent mee. De korting op de hele offerte komt daar nog overheen.', for: ['offertes'] },
        { text: 'Op de PDF en in de offerte die de klant ziet staan Prijs, Korting, Netto en Totaal, zodra minstens één regel korting heeft.', for: ['offertes'] },
      ],
    },
    {
      version: '1.89.2',
      date: '2026-12-16',
      title: 'Staffelkorting, nieuwe leverancier en waarschuwing bij het artikel',
      items: [
        { text: 'Op het artikel kun je nu de staffelkorting voor groothandel zelf invullen: vanaf welk aantal welke korting.', for: ['voorraad'] },
        { text: 'Staat een leverancier er nog niet bij? Kies "+ Nieuwe leverancier" in het blok Leveranciers en maak hem aan zonder het artikel te verlaten.', for: ['voorraad'] },
        { text: 'Verlaat je een artikel met niet-opgeslagen wijzigingen, dan waarschuwt de app welke blokken het zijn. Een blok opslaan wist de rest niet meer.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.89.1',
      date: '2026-12-16',
      title: 'GO! Express-koppeling voor transportopdrachten',
      items: [
        { text: 'Nieuw in Beheer > Koppelingen: GO! Express. Vul gebruikersnaam, wachtwoord, klantnummer en station van GO! in, kies welke transporteur GO! is, het ophaalvenster, ons adres en per service de grenzen per collo (gordelmaat, lengte, gewicht; voor pallets alleen gewicht). Leeg = niet controleren.', for: ['beheer'] },
        { text: 'Gaat een transportopdracht met GO!, dan staat onder Zendingseenheden het blok GO! Express: kies service, ophaaldag en -tijd, controleer de adressen en kies Aanmelden bij GO!. Het vrachtbriefnummer en het label komen terug (Label printen), met een link om de zending te volgen. Annuleren bij GO! kan tot twee uur voor het ophalen. Een collo boven de grenzen vraagt eerst om bevestiging; een fout van GO! staat letterlijk in beeld en er wordt dan niets aangemeld.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.89.0',
      date: '2026-12-16',
      title: 'Mobiele app (deel 4): ontvangst met scanner en foto\'s',
      items: [
        { text: 'In de mobiele app (/pwa) staat nu Ontvangst (snelknop Scannen). Scan de barcode met de camera of typ de code, controleer per regel het aantal (een afwijking zie je meteen) en boek de ontvangst. Met Pakbon / CMR en Schade + foto maak je een foto die bij de inkooporder komt, met een korte opmerking. Per rol aan te zetten met het recht Mobiele app: ontvangst.', for: ['orderpick'] },
        { text: 'Foto\'s van pakbon, CMR en schade staan ook in het logboek van de inkooporder in de mobiele app, en je kunt er daar zelf een toevoegen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.88.9',
      date: '2026-12-16',
      title: 'Zendingseenheden op transportopdrachten',
      items: [
        { text: 'Bij elke transportopdracht (inkoopzending en verkoopzending) staat de knop Zendingseenheden: pallets, colli en enveloppen met maten en gewicht. Voorstel uit orderregels maakt een voorstel uit de verzendgegevens van de artikelen; een kleinere rol gaat daarbij in een grotere rol als die door het gat past. Selecteer twee of meer colli en kies Samenvoegen: het gewicht wordt opgeteld en de kleinste stapeling staat voorgesteld; samenvoegen kan ook weer ongedaan. Per collo staat de gordelmaat; zodra de grenzen van de vervoerder bekend zijn volgt een waarschuwing met een splitsvoorstel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.88.8',
      date: '2026-12-16',
      title: 'Mobiele app (deel 3): gesprek vastleggen',
      items: [
        { text: 'In de mobiele app (/pwa) staat nu Gesprek vastleggen. Deel een WhatsApp-bericht van een leverancier naar AquaTech (Android: Delen > AquaTech) of tik op Plakken. De app herkent de leverancier aan het ordernummer, telefoonnummer of de naam, stelt de open inkooporder voor en vindt de datums in het bericht (18/12, 18 dec, vrijdag). Kies per datum of het de aankomst-, gereed- of verzenddatum is en sla op: de datums op de order veranderen en het gesprek staat in het logboek, met de oude datum erbij. Zonder order komt het gesprek alleen bij de leverancier. Ook vanaf een inkooporder met "+ Gesprek vastleggen".', for: ['voorraad'] },
      ],
    },
    {
      version: '1.88.7',
      date: '2026-12-16',
      title: 'Verzendgegevens per artikel',
      items: [
        { text: 'Op het artikelscherm staat het nieuwe blok Verzendgegevens: per eenheid en per verpakking een vorm (stuk, doos, zak of rol) met maten en gewicht. Een rol meet je met buiten- en binnendiameter en hoogte. Een subartikel zonder eigen gegevens gebruikt die van zijn artikelgroep; een verpakking zonder gegevens krijgt het gewicht berekend uit de basiseenheid.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.88.6',
      date: '2026-12-16',
      title: 'Dubbel migratienummer opgelost',
      items: [],
    },
    {
      version: '1.88.5',
      date: '2026-12-16',
      title: 'Zending en transportopdracht vanuit een verkooporder',
      items: [
        { text: 'Voor een verkooporder die niet met de koerier gaat, kun je een zending maken met aflevergegevens, een transporteur of eigen transport en een geplande datum. De klant krijgt automatisch een mail bij ingepland, onderweg, datum gewijzigd en afgeleverd.', for: ['voorraad'] },
        { text: 'Je kunt een transporteur eerst om een prijs vragen (ook voor een mogelijke order) en die met één klik omzetten in de opdracht met de afgesproken prijs. De vrachtkosten staan alleen intern bij de order, nooit bij de klant.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.88.4',
      date: '2026-12-16',
      title: 'Mobiele app (deel 2): inkooporders',
      items: [
        { text: 'In de mobiele app (/pwa) staat nu Inkooporders: tik op Bevestigd, Gereed of Verzonden en de datum van vandaag staat erbij. Met "Nieuwe datum van leverancier" leg je een nieuwe aankomst- of gereeddatum vast, met een opmerking. Het logboek toont wie wat wanneer veranderde, met de oude datum erbij ("was 12 dec"). Per rol aan te zetten met het recht Mobiele app: inkoop.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.88.3',
      date: '2026-12-16',
      title: 'Offerte als PDF downloaden in de webshop',
      items: [
        { text: 'Zakelijke klanten kunnen hun offerte in Mijn account > Offertes downloaden als PDF.' },
      ],
    },
    {
      version: '1.88.2',
      date: '2026-12-16',
      title: 'Zoeken in de webshop zet naamtreffers bovenaan',
      items: [
        { text: 'Zoeken in de webshop toont artikelen waarvan de naam het zoekwoord bevat nu boven artikelen die alleen op een zoekwoord of oud nummer matchen.' },
      ],
    },
    {
      version: '1.88.1',
      date: '2026-12-16',
      title: 'Mobiele app (deel 1)',
      items: [
        { text: 'AquaTech is nu als app op de telefoon te installeren: open /pwa in Chrome op Android en kies "Toevoegen aan startscherm". De app heeft een zoekveld, snelknoppen en hetzelfde menu als op de pc. Aan/uit via Beheer > Modules (Mobiele app); per rol aan te zetten met het recht Mobiele app.', for: ['beheer'] },
      ],
    },
    {
      version: '1.88.0',
      date: '2026-12-16',
      title: 'Artikel-export weer te importeren bij artikelgroepen',
      items: [
        { text: 'Een Excel-export van artikelen kun je weer inlezen zonder foutmeldingen op de rijen van artikelgroepen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.87.9',
      date: '2026-12-16',
      title: 'AI-voorstel voor zoekwoorden en omschrijving voor zoekmachines',
      items: [
        { text: 'In het artikelformulier (Webshop) vult de knop "Voorstel van AI" de zoekwoorden en de omschrijving voor zoekmachines (max. 160 tekens) in. Je controleert het en slaat zelf op.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.87.8',
      date: '2026-12-16',
      title: 'Offertes bekijken en accepteren in Mijn account',
      items: [
        { text: 'Zakelijke klanten zien in de webshop onder Mijn account > Offertes hun offertes (Aangevraagd, Ontvangen, Geaccepteerd, Verlopen, Afgewezen). Bij een open offerte kun je met "Akkoord, bestellen" accepteren, met een eventueel ander afleveradres en een projectnaam of notitie voor de bestelling.' },
      ],
    },
    {
      version: '1.87.7',
      date: '2026-12-16',
      title: 'Zoektermen, funnel en voorraadmeldingen van de webshop komen in de nieuwe app',
      items: [
        { text: 'Zoektermen zonder resultaat en de stappen van de koopfunnel uit de webshop verschijnen nu in de nieuwe app, en "Mail mij als hij weer binnen is" werkt weer.', for: ['beheer'] },
      ],
    },
    {
      version: '1.87.6',
      date: '2026-12-16',
      title: 'Zoekwoorden ook inlezen via Excel',
      items: [
        { text: 'In de Excel-import van artikelen kun je de kolom Zoekwoorden invullen (gescheiden door komma\'s). De voorvertoning laat zien wat er verandert; een lege cel laat de zoekwoorden staan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.87.5',
      date: '2026-12-16',
      title: 'Webshop-aanvragen herkenbaar in Verkoop > Offertes',
      items: [
        { text: 'In Verkoop > Offertes kun je filteren op Bron: Webshop-aanvraag. Een nieuwe aanvraag heet "Concept – te beoordelen" en toont bovenaan het project, de gewenste leverdatum, de contactpersoon en de opmerking van de klant.', for: ['offertes'] },
      ],
    },
    {
      version: '1.87.4',
      date: '2026-12-16',
      title: 'Artikel toevoegen aan een al verzonden bestelling',
      items: [
        { text: 'Medewerkers kunnen een artikel toevoegen aan een bestelling die al is verzonden. De bestelling gaat dan weer open voor een nalevering (of om af te halen). Is de bestelling al betaald of op een hele factuur gezet, dan komt er een bijfactuur voor de extra regel; bij een bestelling die per levering wordt gefactureerd volgt de factuur bij de nalevering.' },
      ],
    },
    {
      version: '1.87.3',
      date: '2026-12-16',
      title: 'Zoekwoorden in de Excel-export van artikelen',
      items: [
        { text: 'De Excel-export van artikelen heeft een kolom Zoekwoorden met de zoekwoorden van de webshop (alleen ter info; bij het inlezen wordt de kolom genegeerd).' },
      ],
    },
    {
      version: '1.87.2',
      date: '2026-12-16',
      title: 'Taak "Aanbetalingsfacturen versturen" terug op het dashboard',
      items: [
        { text: 'Een aanbetalingsfactuur die niet naar de klant kon (geen mailserver, geen e-mailadres of een fout bij versturen) staat weer als taak "Aanbetalingsfacturen versturen" op het dashboard, met de reden. Klik erop om de factuur te openen en te versturen.', for: ['facturen'] },
      ],
    },
    {
      version: '1.87.1',
      date: '2026-12-16',
      title: 'Offerte aanvragen met projectgegevens',
      items: [
        { text: 'Een zakelijke klant vult bij "Offerte aanvragen" in de webshop nu projectgegevens in: projectnaam, gewenste leverdatum, leveradres, contactpersoon, opmerking, OFA-aanvraagnummer en eventueel de projectlijst. Het concept in Offertes krijgt die gegevens (bron "Webshop-aanvraag", leveradres en referentie) en de projectlijst krijgt de status "offerte aangevraagd".' },
      ],
    },
    {
      version: '1.87.0',
      date: '2026-12-16',
      title: 'Offerteregel met alleen een code reserveert voorraad',
      items: [
        { text: 'Wordt een offerte een bestelling, dan krijgt een regel met alleen een artikelcode (bijvoorbeeld via de AI-koppeling) nu ook het artikel van die code. De bestelling reserveert de voorraad en de picker ziet de locatie.', for: ['offertes'] },
      ],
    },
    {
      version: '1.86.9',
      date: '2026-12-16',
      title: 'Geen betaallink in de factuurmail als online betalen uit staat',
      items: [
        { text: 'Staat "Online betalen" uit bij Webshop > Betalen, dan krijgt de factuurmail geen betaallink meer en weigert een oude link netjes. Zo krijgt een klant nooit een link die niet werkt.', for: ['facturen'] },
      ],
    },
    {
      version: '1.86.8',
      date: '2026-12-16',
      title: 'Ingediende tekeningen met offerte of wijziging blijven bewaard',
      items: [
        { text: 'De nachtelijke opruiming van ingediende tekeningen verwijdert alleen nog tekeningen waar 60 dagen na de controleaanvraag niets mee is gebeurd. Een tekening die na de aanvraag is aangepast, of waar al een verstuurde of geaccepteerde offerte bij hoort, blijft staan.', for: ['plannen.goedkeuren'] },
      ],
    },
    {
      version: '1.86.7',
      date: '2026-12-16',
      title: 'Plangeschiedenis, AI-gebruik en auditlog uit de oude app',
      items: [
        { text: 'De geschiedenis per plan, het AI-gebruik (AI-kosten en daglimiet) en het auditlog uit de oude app staan nu ook in de nieuwe app. Oude auditregels herken je aan `oud.` voor de naam.', for: ['beheer'] },
      ],
    },
    {
      version: '1.86.6',
      date: '2026-12-16',
      title: 'Picken afronden of annuleren alleen door degene die begon',
      items: [
        { text: 'Een bestelling die een collega aan het picken is, kun je niet meer per ongeluk afronden of annuleren. Dat kan alleen de picker die begon, of iemand met het recht Voorraad.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.86.5',
      date: '2026-12-16',
      title: 'Eigen eenheden en inkoopdocumenten uit de oude app',
      items: [
        { text: 'Eigen eenheden uit de oude app die nog bij geen artikel hoorden (zoals "big bag") staan nu ook in Artikelen > Eenheden.', for: ['voorraad'] },
        { text: 'De bewaarde leveranciers-PDF bij een inkooporder en de fabrikantnaam en opmerking per regel komen nu mee uit de oude app.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.86.4',
      date: '2026-12-16',
      title: 'Projectlijsten in de webshop',
      items: [
        { text: 'Zakelijke klanten kunnen hun winkelwagen in de webshop opslaan als projectlijst (knop "Opslaan als projectlijst" onder de winkelwagen). Bij Mijn account > Projectlijsten staan je lijsten met de prijzen van nu. Je zet een lijst erbij in de winkelwagen, vervangt de winkelwagen ermee of verwijdert hem. Artikelen die niet meer leverbaar zijn blijven in de lijst staan en gaan niet mee de winkelwagen in.' },
      ],
    },
    {
      version: '1.86.3',
      date: '2026-12-16',
      title: 'Categorieregels uit de oude app alsnog overgenomen',
      items: [
        { text: 'Prijsfactoren, zakelijke kortingen en levermethodes per categorie uit de oude app komen nu mee, ook als de oude webshop het standaardmenu gebruikte. Bij de volgende start worden de ontbrekende regels één keer aangevuld; wat je hier al hebt ingesteld blijft staan.', for: ['beheer'] },
      ],
    },
    {
      version: '1.86.2',
      date: '2026-12-16',
      title: 'Melding met foto in Mijn portaal werkt weer',
      items: [
        { text: 'Een melding met foto\'s in Mijn portaal wordt weer zonder foutmelding verstuurd, en opnieuw proberen maakt geen tweede melding meer. Mijn portaal en Artikelen samenvoegen passen weer op een telefoonscherm.', for: ['portaal'] },
      ],
    },
    {
      version: '1.86.1',
      date: '2026-12-16',
      title: 'Klanten openen hun overgenomen plannen weer',
      items: [
        { text: 'Een klant opent, bewerkt en biedt ter controle aan de plannen die uit de oude app zijn overgenomen; de link in Mijn portaal geeft geen foutpagina meer.', for: ['portaal'] },
      ],
    },
    {
      version: '1.86.0',
      date: '2026-12-16',
      title: 'Online betalen en bestellen als gast in de webshop op de nieuwe API',
      items: [
        { text: 'De webshop biedt weer online betalen (iDEAL) en bestellen zonder account aan zodra Mollie is ingesteld.', for: ['beheer'] },
      ],
    },
    {
      version: '1.85.9',
      date: '2026-12-16',
      title: 'Past bij met AI opzoeken',
      items: [
        { text: 'Bij Artikelen > Import/export kun je de AI Past bij-artikelen laten opzoeken voor artikelen zonder koppelingen. Het loopt op de achtergrond en voegt alleen bewezen, bestaande artikelen toe.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.85.8',
      date: '2026-12-16',
      title: 'Facturen en webshopbestellingen in het archief',
      items: [
        { text: 'Beheer > Archief kent nu ook facturen en webshopbestellingen: afgeronde stukken kun je archiveren en terughalen. Gearchiveerde stukken staan niet meer in de lijsten. Facturen en bestellingen worden hier niet definitief verwijderd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.85.7',
      date: '2026-12-16',
      title: 'Klant in groep Groothandel krijgt het groothandelsvenster',
      items: [
        { text: 'Een klant die je indeelt in een prijsgroep met "Groothandel" in de naam krijgt direct het groothandelsvenster in de webshop.', for: ['klanten'] },
      ],
    },
    {
      version: '1.85.6',
      date: '2026-12-16',
      title: 'Online factuurbetalingen van rond de overstap worden alsnog verwerkt',
      items: [
        { text: 'Een factuur die online is betaald via een betaallink uit de oude app wordt nu ook in de nieuwe app op betaald gezet. Elk uur kijkt de app bij Mollie na of er betalingen zijn gemist; de betaalpagina van Mollie is in het Nederlands.', for: ['facturen'] },
      ],
    },
    {
      version: '1.85.5',
      date: '2026-12-16',
      title: 'Zoekwoordenlijsten uit de meta-omschrijving omzetten',
      items: [
        { text: 'Artikelen waarvan de omschrijving voor zoekmachines een kommalijst met zoekwoorden is, kunnen nu naar het veld Zoekwoorden worden verplaatst. Je ziet eerst per artikel wat er verandert (voorvertoning). Het scherm staat bij Beheer > Webshop > Zoekmachines. De omschrijving blijft daarna leeg of kun je als zin schrijven. Zinnen blijven onaangeroerd.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.85.4',
      date: '2026-12-16',
      title: 'Projectlijsten voor zakelijke klanten (API)',
      items: [
        { text: 'Zakelijke webshopklanten kunnen straks hun winkelwagen opslaan als projectlijst. Deze eerste stap maakt de opslag en de koppeling klaar; de pagina\'s in de webshop volgen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.85.3',
      date: '2026-12-16',
      title: 'AI-koppeling: offertestatus, recente offertes en volledige voorraadlijst',
      items: [
        { text: 'De AI-koppeling geeft de status van een offerte weer (status_opvragen) en toont recente offertes op de klantkaart. Zonder het recht Alle offertes alleen je eigen offertes.', for: ['offertes'] },
        { text: 'Het voorraadlijst-rapport van de AI-koppeling bevat nu ook artikelen zonder verkoopprijs (prijs leeg).', for: ['voorraad'] },
      ],
    },
    {
      version: '1.85.2',
      date: '2026-12-16',
      title: 'Excel van Klantdossiers en Artikelen omzetten zoals in de oude app',
      items: [
        { text: 'De Excel van Klantdossiers heeft weer twee tabbladen: Locaties en Klantdossiers (met klantaccount en laatste activiteit).', for: ['werkorders'] },
        { text: 'Artikelen omzetten heeft weer een Excel-knop met de lijst zoals die op het scherm staat.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.85.1',
      date: '2026-12-16',
      title: 'Inkoopprijshistorie ook zonder leverancier',
      items: [
        { text: 'Elke wijziging van de inkoopprijs van een artikel staat nu in de prijsgeschiedenis, ook bij een artikel zonder leverancier.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.85.0',
      date: '2026-12-16',
      title: 'Klantkaart toont offertes, werkorders en facturen van de klant',
      items: [
        { text: 'Op de klantkaart staan weer de offertes, werkorders en facturen van de klant. Elke regel opent het document; je ziet alleen de blokken waar je het recht voor hebt.', for: ['klanten'] },
      ],
    },
    {
      version: '1.84.9',
      date: '2026-12-16',
      title: 'Werkorder met uren verwijderen vraagt om het nummer',
      items: [
        { text: 'Een werkorder met geboekte uren of materiaal verwijderen vraagt nu eerst om het werkordernummer te typen.', for: ['planning'] },
      ],
    },
    {
      version: '1.84.8',
      date: '2026-12-16',
      title: 'Inkooporder-PDF toont het adres van de leverancier',
      items: [
        { text: 'De PDF van een inkooporder toont onder de naam van de leverancier het adres, en achter elke regel de code van de fabrikant in plaats van de interne code (als die bekend is).', for: ['voorraad'] },
      ],
    },
    {
      version: '1.84.7',
      date: '2026-12-16',
      title: 'Subartikel van een groep zonder soort krijgt automatisch een code',
      items: [
        { text: 'Een subartikel toevoegen aan een groep zonder soort hoeft geen code meer: leeg laten geeft groepscode-waarde, bijvoorbeeld GRP-16.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.84.6',
      date: '2026-12-16',
      title: 'Offerte of factuur versturen zonder mailserver',
      items: [
        { text: 'Een offerte of factuur versturen zonder ingestelde mailserver geeft nu een duidelijke melding en de status blijft ongewijzigd.', for: ['offertes', 'facturen'] },
      ],
    },
    {
      version: '1.84.5',
      date: '2026-12-16',
      title: 'Losse factuur openen zonder foutmelding',
      items: [
        { text: '+ Losse factuur opent zonder foutmelding en toont meteen de totalen.', for: ['facturen'] },
      ],
    },
    {
      version: '1.84.4',
      date: '2026-12-16',
      title: 'Artikelscherm en Visma-instellingen geven geen serverfout meer',
      items: [
        { text: 'Het artikelscherm toont bij elke reservering het artikel en de laatste wijziging.', for: ['voorraad'] },
        { text: 'Visma-instellingen opslaan zonder gekoppelde omzetgroepen geeft geen foutmelding meer.', for: ['facturen'] },
      ],
    },
    {
      version: '1.84.3',
      date: '2026-12-16',
      title: 'Werkorder toont materiaalregels zonder voorraadartikel',
      items: [
        { text: 'Het blok Voorraad op een werkorder toont onder "Niet op voorraad" de materiaalregels zonder voorraadartikel, en onder "Maat kiezen" de regels met een artikelgroep. Voor deze regels wordt niets gereserveerd.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.84.2',
      date: '2026-12-16',
      title: 'Picken starten, annuleren en afronden op een bestelling',
      items: [
        { text: 'Op een bestelling in Picken staat nu "Picken starten". De bestelling krijgt dan de status In picking en kan niet meer door de klant of door medewerkers worden gewijzigd (alleen een artikel toevoegen blijft mogelijk via een bijfactuur). Met "Picken annuleren" is de bestelling weer open, met "Picken afronden" is hij Gepickt. Een vooruitbetaalde bestelling met een openstaande bijfactuur kun je niet starten.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.84.1',
      date: '2026-12-16',
      title: 'Excel-exports weer met de oude kolommen en bladen',
      items: [
        { text: 'Bestelvoorstel-Excel heeft weer locatie, gereserveerd, bestellen tot en backorder, plus het blad Per leverancier.', for: ['voorraad'] },
        { text: 'Inkooporders-Excel heeft weer Besteld op en het blad Per leverancier.', for: ['voorraad'] },
        { text: 'Webshop-bestellingen-Excel heeft weer Levertijd bij bestellen en Volgcode.', for: ['beheer'] },
        { text: 'Klanten-Excel heeft weer Inlog en Groothandelskorting %.', for: ['klanten'] },
      ],
    },
    {
      version: '1.84.0',
      date: '2026-12-16',
      title: 'Dashboardtaak voor artikelen onder het minimum zonder voorkeursleverancier',
      items: [
        { text: 'Het dashboard toont weer de taak "Artikelen onder het minimum zonder voorkeursleverancier" met het aantal. Een klik opent Voorraad met precies die artikelen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.83.9',
      date: '2026-12-16',
      title: 'Privacy-export van een klant met inlogaccount werkt weer',
      items: [
        { text: 'De privacy-export van een klant met een inlogaccount geeft geen foutmelding meer en bevat het telefoonnummer, de tweestapsverificatie en de aanmaakdatum van het account.', for: ['klanten'] },
      ],
    },
    {
      version: '1.83.8',
      date: '2026-12-16',
      title: 'Levermethode en levertijd per artikel bewerken',
      items: [
        { text: 'Op het artikelscherm staat weer het blok Levermethode en levertijd: regels per methode (DPD, pallet, eigen transport) met een aantalbereik en een eigen levertijd in dagen. Een subartikel zonder eigen regels volgt zijn artikelgroep.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.83.7',
      date: '2026-12-16',
      title: 'Offertemail bevat altijd de echte link',
      items: [
        { text: 'De offertemail aan de klant bevat nu altijd de echte link om de offerte te bekijken en te accorderen, ook bij een offerte die nog nooit gedeeld was.', for: ['offertes'] },
      ],
    },
    {
      version: '1.83.6',
      date: '2026-12-16',
      title: 'Voorraadlijst naar Excel en afstelling koppen in de werkorder-Excel',
      items: [
        { text: 'Artikelen > Voorraad heeft weer een Excel-export met op voorraad, gereserveerd, beschikbaar, minimum, bestellen tot, locatie, waarde en een kolom Geteld aantal, met dezelfde filters als het scherm.', for: ['voorraad'] },
        { text: 'De Excel van een werkorder bevat weer het blad Afstelling koppen voor de monteur.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.83.5',
      date: '2026-12-16',
      title: 'Pakbon per zending in het besteldetail',
      items: [
        { text: 'Op het detail van een bestelling staat bij elke zending een knop Pakbon (bij een nalevering de nalevering-pakbon).', for: ['orderpick'] },
      ],
    },
    {
      version: '1.83.4',
      date: '2026-12-16',
      title: 'Betalingen uit de oude app worden herkend',
      items: [
        { text: 'Een Mollie-betaling die in de oude app was gestart en bij de overstap nog openstond, wordt alsnog aan de juiste bestelling of factuur gekoppeld.', for: ['facturen'] },
      ],
    },
    {
      version: '1.83.3',
      date: '2026-12-16',
      title: 'Nieuwe zakelijke aanmeldingen indelen',
      items: [
        { text: 'Nieuw scherm Klanten > Nieuwe aanmeldingen: zakelijke aanmeldingen uit de webshop met de VIES-controle van het btw-nummer. Tot je indeelt betaalt de klant de normale prijs; met één keuze (Basis staat voorgesteld) en Indelen zet je de klant in de juiste prijsgroep en krijgt hij de mail dat zijn zakelijke account is goedgekeurd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.83.2',
      date: '2026-12-16',
      title: 'Voorraadtellingen en inkoopregeldetails uit de oude app overnemen',
      items: [
        { text: 'Voorraadtellingen uit de oude app (ook een lopende telling) komen nu mee naar de nieuwe app, met hun regels en invoer.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.83.1',
      date: '2026-12-16',
      title: 'Prijsafspraken gelden in winkelwagen, bestellingen en offertes',
      items: [
        { text: 'Zakelijke klanten betalen nu de prijs uit hun prijsafspraken: in de winkelwagen, bij bestellingen, bij het zoeken van artikelen in een offerte en in de AI-koppeling (prijs voor klant). Een opslag ziet de klant nergens: alleen de eindprijs. De bestaande categoriekortingen staan nu in prijsgroep Basis en klanten met een vaste groothandelskorting in een groep "Groothandel X%".', for: ['beheer'] },
        { text: 'Nieuw vinkje "Geen klantkorting" op het artikel: geen korting uit prijsgroep of categorieafspraak, een opslag en een afspraak op het artikel gelden wel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.83.0',
      date: '2026-12-16',
      title: 'Prijsafspraken op de klantkaart',
      items: [
        { text: 'Op de klantkaart van een zakelijke klant staat nu het blok Prijsafspraken: kies de prijsgroep, leg eigen afspraken vast per categorie of artikel (korting, opslag of nettoprijs, eventueel met einddatum) en controleer in de tabel welke prijs de klant per artikel krijgt en waar die vandaan komt. De prijzen gelden nog niet in de webshop en offertes; dat volgt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.82.9',
      date: '2026-12-16',
      title: 'Schepen van zendingen automatisch volgen',
      items: [
        { text: 'Zendingen volgen hun schip nu automatisch via het gratis aisstream.io: de verwachte aankomst en leverdatum schuiven mee. Een zelf ingevulde aankomst gaat altijd voor. De sleutel zet je in Beheer > Koppelingen > Scheepsvolging.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.82.8',
      date: '2026-12-16',
      title: 'Btw-nummer bij afrekenen vastleggen op de bestelling',
      items: [
        { text: 'Een btw-nummer dat een ingelogde particuliere klant bij het afrekenen invult, wordt door de API bij VIES gecontroleerd en met de uitslag op de bestelling bewaard. De btw blijft 21%.', for: ['beheer'] },
      ],
    },
    {
      version: '1.82.7',
      date: '2026-12-16',
      title: 'Prijsafspraken: prijsgroepen per categorie',
      items: [
        { text: 'Nieuw scherm Beheer > Prijsafspraken: prijsgroepen (Basis, Installateur S, M, L, Groothandel) toevoegen, hernoemen en verwijderen, en per groep en productcategorie een korting (15) of opslag (+10) in % op de brutoprijs. Een subcategorie erft de waarde van haar hoofdcategorie. De prijzen gelden nog niet in de webshop en offertes; dat volgt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.82.6',
      date: '2026-12-16',
      title: 'Tellijst met meer filters, waardeverschil en foutenbestand',
      items: [
        { text: 'De tellijst kun je nu beperken op leverancier, merk en alleen artikelen met voorraad. Bij het controleren van de telling zie je het waardeverschil, en de regels met een fout kun je als Excel-bestand downloaden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.82.5',
      date: '2026-12-16',
      title: 'Debiteurnummer, werkorder en website op de factuur-PDF',
      items: [
        { text: 'De PDF van een factuur toont weer het debiteurnummer en, bij een factuur uit een werkorder, het werkordernummer. Zonder opgeslagen bedrijfsgegevens staat het adres aquatechservice.nl op de documenten, zoals in de oude app.', for: ['facturen'] },
      ],
    },
    {
      version: '1.82.4',
      date: '2026-12-16',
      title: 'Prijsafspraken voorbereid',
      items: [],
    },
    {
      version: '1.82.3',
      date: '2026-12-16',
      title: 'Goederen ontvangen zonder inkooporder en vracht per regel',
      items: [
        { text: 'In de orderpick-app kun je goederen ontvangen zonder inkooporder: kies de leverancier, scan de artikelen, vul de aantallen in en boek. Prijzen zie je daar niet.', for: ['orderpick'] },
        { text: 'Op een ontvangen inkooporder of pakbon staan nu per regel de vracht en de kostprijs per eenheid inclusief vracht.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.82.2',
      date: '2026-12-16',
      title: 'Klant wijzigt een open bestelling zelf',
      items: [
        { text: 'In Mijn account kun je een open bestelling zelf wijzigen: aantallen aanpassen, regels verwijderen en een artikel toevoegen. Is de bestelling al betaald of zijn we begonnen met picken, dan kun je alleen nog toevoegen of een aantal verhogen. Het personeel kan wijzigen door de klant per bestelling uitzetten.' },
      ],
    },
    {
      version: '1.82.1',
      date: '2026-12-16',
      title: 'Bulk prijzen met ingangsdatum en alles binnen het filter kiezen',
      items: [
        { text: 'Bij Prijzen wijzigen kun je een ingangsdatum voor de inkoopprijs kiezen; de nieuwe prijs wordt dan ingepland en gaat op die dag in.', for: ['voorraad'] },
        { text: 'In de artikellijst kies je met één klik alle artikelen binnen het filter (maximaal 500 per keer), niet alleen de pagina.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.82.0',
      date: '2026-12-16',
      title: 'Mails van AquaTech Hub komen minder in de spam',
      items: [
        { text: 'Het logo in de mails staat niet meer als ingebed plaatje in elke mail, maar wordt opgehaald van de app zelf. Dat scheelt spamfilters.', for: ['beheer'] },
        { text: 'De uitnodigingsmail voor een nieuw account noemt nu wie je heeft uitgenodigd, wat AquaTech Hub is, toont de link ook als gewone tekst en zegt hoe lang de link geldig is.', for: ['beheer'] },
      ],
    },
    {
      version: '1.81.9',
      date: '2026-12-16',
      title: 'Excel-export van retouren en hersteltest',
      items: [
        { text: 'Op de pagina Retouren staat een knop Excel-export: één rij per teruggestuurde regel, met het gekozen statusfilter.', for: ['beheer'] },
        { text: 'In Beheer > Back-ups kun je de laatste hersteltest als Excel downloaden.', for: ['beheer'] },
      ],
    },
    {
      version: '1.81.8',
      date: '2026-12-16',
      title: 'Leveranciersbestellingen in het tabblad Backorders',
      items: [
        { text: 'In Webshopbestellingen > Backorders staan nu ook de bestellingen bij leveranciers voor klantorders, met status (Concept, Verstuurd, Track & trace, Ontvangen) en filters op leverancier en status.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.81.7',
      date: '2026-12-16',
      title: 'Btw-nummer opzoeken bij een nieuwe leverancier',
      items: [
        { text: 'Bij een nieuwe leverancier (of een gewijzigd btw-nummer) kun je het btw-nummer opzoeken in VIES. Een lege naam en een leeg adres worden aangevuld met wat VIES kent.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.81.6',
      date: '2026-12-16',
      title: 'Mailtekst zakelijk account bewerkbaar',
      items: [
        { text: 'Beheer > Mail-opmaak: ook de mails over een goed- of afgekeurde zakelijke aanvraag zijn nu te bewerken, en onderaan staan links naar de schermen waar de offerte-, factuur- en seizoensmails hun eigen tekst hebben.', for: ['beheer'] },
      ],
    },
    {
      version: '1.81.5',
      date: '2026-12-16',
      title: 'Updatecontrole meldt minder vaak een onbevestigde handtekening',
      items: [
        { text: '*Nu controleren op updates* geeft niet meer af en toe "handtekening niet bevestigd" bij een kortstondige storing: de server probeert de controle eerst nog twee keer.', for: ['beheer'] },
      ],
    },
    {
      version: '1.81.4',
      date: '2026-12-16',
      title: 'Volgcode meegeven bij handmatig verzenden',
      items: [
        { text: 'Bij het verzenden van een bestelling in Beheer kun je een volgcode invullen voor een pakket dat niet via een DPD-label gaat. De klant krijgt de code in de verzendmail.', for: ['beheer'] },
      ],
    },
    {
      version: '1.81.3',
      date: '2026-12-16',
      title: 'Mailteksten bewerken met voorbeeld',
      items: [
        { text: 'Beheer > Mail-opmaak heeft een lijst met alle mailteksten van de webshop (accountmails, orderbevestiging, betalingsherinnering, verzending, retour, weer op voorraad). Elke mail is standaard dichtgevouwen; open hem om onderwerp en tekst te wijzigen en bekijk het voorbeeld in je eigen opmaak.', for: ['beheer'] },
      ],
    },
    {
      version: '1.81.2',
      date: '2026-12-16',
      title: 'Vrachtfacturen boeken veiliger bij gelijktijdig gebruik',
      items: [],
    },
    {
      version: '1.81.1',
      date: '2026-12-16',
      title: 'Pakbon maken vanuit de bestelling',
      items: [
        { text: 'In het detail van een bestelling staat een knop Pakbon maken. Meerdere bestellingen tegelijk in één PDF blijft in Te picken.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.81.0',
      date: '2026-12-16',
      title: 'Wachtwoord opnieuw laten instellen is nu verplicht',
      items: [
        { text: 'Stuurt een beheerder iemand de mail om een wachtwoord in te stellen, dan moet die persoon het wachtwoord ook echt wijzigen voordat de app weer werkt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.80.9',
      date: '2026-12-16',
      title: 'Inloggen beter beveiligd tegen raden en verplicht nieuw wachtwoord',
      items: [
        { text: 'Na herhaald mislukt inloggen moet je steeds langer wachten voor je het opnieuw kunt proberen. Bij IPv6 telt het hele netwerk van het adres (/64) als één bezoeker.' },
        { text: 'Is je account uit de oude app overgenomen zonder bruikbaar wachtwoord, dan kun je eerst alleen een nieuw wachtwoord kiezen. Daarna werkt de app weer als gewoon.' },
      ],
    },
    {
      version: '1.80.8',
      date: '2026-12-16',
      title: 'Inkoopprijs met ingangsdatum en prijsgeschiedenis per artikel',
      items: [
        { text: 'Op een artikel kun je nu bij een leverancier een inkoopprijs met ingangsdatum toevoegen: vandaag geldt direct, een latere datum wacht tot die dag. De verkoopprijs volgt de prijsfactor.', for: ['voorraad'] },
        { text: 'Onder het artikel staat de geschiedenis van de inkoopprijzen (uit prijslijsten en met de hand ingevoerd), met de prijzen die nog moeten ingaan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.80.7',
      date: '2026-12-16',
      title: 'Artikelen-filters passen op de telefoon',
      items: [
        { text: 'Op de telefoon schuift de artikellijst niet meer opzij door een lange categorie- of leveranciersnaam.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.80.6',
      date: '2026-12-16',
      title: 'Zakelijk account aanvragen met spamcontrole en antwoordmail',
      items: [
        { text: 'Een klant die vanuit Mijn account een zakelijk account aanvraagt, wordt gecontroleerd op spam (lokveld en invultijd), net als bij registreren.' },
        { text: 'Keurt een beheerder een aanvraag voor een zakelijk account goed of af, dan krijgt de klant daar een mail over.' },
      ],
    },
    {
      version: '1.80.5',
      date: '2026-12-16',
      title: 'Spamcontrole op registreren, wachtwoord vergeten en afrekenen',
      items: [
        { text: 'De formulieren Registreren, Wachtwoord vergeten en Afrekenen (als gast) sturen nu een verborgen lokveld en de invultijd mee naar de webshop-API. Zonder die velden weigert de API het formulier.' },
      ],
    },
    {
      version: '1.80.4',
      date: '2026-12-16',
      title: 'Backorders in Mijn bestellingen',
      items: [
        { text: 'In de webshop zie je onder Mijn bestellingen welke artikelen nog in backorder staan, met de verwachte leverdatum of "Levertijd volgt". Op de pagina van een bestelling staat per regel wat al geleverd is, wat nog komt en de zendingen met volgcode.' },
      ],
    },
    {
      version: '1.80.3',
      date: '2026-12-16',
      title: 'Bron en offertenummer bij bestellingen',
      items: [
        { text: 'In Verkoop > Bestellingen staat een kolom Bron (Webshop, WhatsApp, Telefoon, E-mail, Balie, Offerte) met een filter erboven. Zoeken op een offertenummer vindt de bestelling die uit die offerte is gemaakt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.80.2',
      date: '2026-12-16',
      title: 'Knop Beheer in de webshop voor wie in de app is ingelogd',
      items: [
        { text: 'De knop Beheer staat weer in de webshop als je in de app bent ingelogd; een apart shopaccount is niet meer nodig.', for: ['beheer'] },
      ],
    },
    {
      version: '1.80.1',
      date: '2026-12-16',
      title: 'Zoekwoorden per artikel',
      items: [
        { text: 'Bij Webshop-gegevens van een artikel staat nu een veld Zoekwoorden. Zet er synoniemen en spelfouten in (bijvoorbeeld "presflo, drukschakelaar"); de zoekbalk van de webshop vindt het artikel er dan mee. Klanten zien de woorden nergens.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.80.0',
      date: '2026-12-16',
      title: 'Controle op de som van facturen per levering',
      items: [],
    },
    {
      version: '1.79.9',
      date: '2026-12-15',
      title: 'Artikelen met een oud id openen weer',
      items: [
        { text: 'Voorraad: artikelen die uit de oude app zijn overgenomen (zoals Aquatech Pressflow 230V | 13A) laden en openen weer, en mutaties boeken werkt weer.' },
        { text: 'Mail: de ingestelde Microsoft 365-gegevens worden nu echt gebruikt, ook als de server op alleen loggen staat.' },
      ],
    },
    {
      version: '1.79.8',
      date: '2026-12-15',
      title: 'Melding tijdens een update',
      items: [
        { text: 'Tijdens een update zie je bovenaan "Er wordt een update geïnstalleerd, even geduld…" in plaats van een foutmelding. Schermen laden daarna vanzelf opnieuw.' },
      ],
    },
    {
      version: '1.79.7',
      date: '2026-12-15',
      title: 'Dialogen sluiten niet meer per ongeluk',
      items: [
        { text: 'Een venster zoals Nieuw artikel sluit niet meer door Escape of een muisklik naast het venster, zodat ingevulde gegevens niet verloren gaan.' },
      ],
    },
    {
      version: '1.79.6',
      date: '2026-12-15',
      title: 'Hoofdbundel kleiner gemaakt',
      items: [],
    },
    {
      version: '1.79.5',
      date: '2026-12-14',
      title: 'KPI\'s Brutowinst en Marge op het Overzicht',
      items: [
        { text: 'Nieuwe KPI\'s voor het Overzicht: Brutowinst en Marge van het hele bedrijf (webshop plus werkorders met een definitieve factuur). Materiaal telt tegen inkoopprijs, uren tegen de kostprijs per uur. Wat geen bekende kostprijs heeft telt niet mee en wordt onder de tegel gemeld.', for: ['beheer'] },
      ],
    },
    {
      version: '1.79.4',
      date: '2026-12-14',
      title: 'Overzicht gebruikt de volle breedte',
      items: [
        { text: 'Het Overzicht gebruikt weer de volle breedte van het scherm en de kopbalk toont "Overzicht".' },
      ],
    },
    {
      version: '1.79.3',
      date: '2026-12-14',
      title: 'Kleuren kiezen werkt weer zichtbaar',
      items: [
        { text: 'Bij Beheer > Kleuren zie je nu per kleur een kleurvlak dat je kunt aanklikken, met de kleurcode ernaast. Een voorbeeld toont meteen hoe kopbalk, knop en accent eruitzien.', for: ['beheer'] },
        { text: 'Op een telefoon past het kruimelpad in de kopbalk nu netjes: alleen de huidige pagina staat er.' },
      ],
    },
    {
      version: '1.79.2',
      date: '2026-12-14',
      title: 'Factuurdetail ziet er weer uit als in de oude app',
      items: [
        { text: 'Een definitieve factuur heeft nu de knoppen (PDF, versturen, betaald, creditfactuur) rechtsboven bij de titel, met de status en datums eronder. Het totaal staat netjes rechts uitgelijnd.' },
      ],
    },
    {
      version: '1.79.1',
      date: '2026-12-14',
      title: 'Lijst "Geleverd, nog niet gefactureerd"',
      items: [
        { text: 'Op het dashboard staat bij Openstaande taken nu "Geleverd, nog niet gefactureerd": bestellingen waarvan een levering ouder is dan 30 dagen en waarvoor nog geen definitieve factuur is. Zo blijft er geen levering onbetaald liggen.' },
      ],
    },
    {
      version: '1.79.0',
      date: '2026-12-14',
      title: 'Beheer > Plannen blijft in Beheer',
      items: [
        { text: 'Beheer › Overzicht › Plannen opent nu het plannenoverzicht binnen Beheer, met het Beheer-menu ernaast, in plaats van door te sturen naar Planner & werk › Plannen.' },
        { text: 'De losse "Terug naar …"-knoppen op detailschermen zijn weg; het kruimelpad bovenaan doet dat werk.' },
      ],
    },
    {
      version: '1.78.9',
      date: '2026-12-14',
      title: 'Kruimelpad in de kopbalk',
      items: [
        { text: 'De balk bovenaan toont nu altijd waar je bent, bijvoorbeeld Artikelen › Artikelen › UD.KBI.20.12 of Beheer › Koppelingen › DPD verzendlabels. Elke stap is aanklikbaar. Op een telefoon blijven de laatste twee stappen over.' },
        { text: 'Op het artikelscherm staat het blok Verpakkingen nu over de volle breedte, zodat de tabel niet meer zijwaarts scrolt.' },
      ],
    },
    {
      version: '1.78.8',
      date: '2026-12-14',
      title: 'Automatisch factureren per klant',
      items: [
        { text: 'Op de klantkaart kun je per klant aanzetten of facturen automatisch worden gemaakt en gemaild. Staat het uit, dan blijft de factuur een concept om eerst te controleren.', for: ['klanten', 'facturen'] },
      ],
    },
    {
      version: '1.78.7',
      date: '2026-12-14',
      title: 'Microsoft 365-mail weer automatisch inrichten',
      items: [
        { text: 'Microsoft 365 (mail) staat nu onder Beheer > Koppelingen. Met *Automatisch inrichten met Microsoft* log je in met een Microsoft-beheerdersaccount; de app maakt dan zelf de app-registratie, de machtiging Mail.Send en het clientgeheim aan. Zelf een app-registratie maken in Entra is niet meer nodig.', for: ['beheer'] },
        { text: 'De AI-sleutel (met *Sleutel testen*, modellen en limieten) staat nu onder Beheer > Koppelingen > AI-sleutel.', for: ['beheer'] },
      ],
    },
    {
      version: '1.78.6',
      date: '2026-12-14',
      title: 'Modules aan/uit weer zoals voorheen',
      items: [
        { text: 'Beheer > Modules heeft weer de oude indeling: zoekveld, filter Alles/Aan/Uit, snelkeuze per categorie, kaarten met schakelaars en "Altijd aan".', for: ['beheer'] },
        { text: 'Beheer > Rollen: kolomkoppen breken niet meer midden in een woord en de uitleg staat nog maar één keer.', for: ['beheer'] },
      ],
    },
    {
      version: '1.78.5',
      date: '2026-12-14',
      title: 'Overal dezelfde indeling van schermen',
      items: [
        { text: 'Facturen, Debiteuren, Visma en Factuurinstellingen hebben nu dezelfde kop en tabbalk, en de titel staat altijd bovenin.' },
        { text: 'Kaarten (zoals bij het archief) hebben overal dezelfde ruimte tussen formulier, knoppen en tabel.' },
        { text: 'De knop "Bestand kiezen" heeft overal het uiterlijk van de app.' },
      ],
    },
    {
      version: '1.78.4',
      date: '2026-12-14',
      title: 'Bestelling openen door op de rij te klikken',
      items: [
        { text: 'Op alle lijsten opent een klik op de rij het item (bestelling, artikel, offerte, factuur, werkorder, klant, enzovoort).' },
        { text: 'Na een nieuwe versie werkt een geopende pagina weer: links laden de nieuwe versie automatisch.' },
      ],
    },
    {
      version: '1.78.3',
      date: '2026-12-14',
      title: 'Nieuwe contactpagina in de webshop',
      items: [
        { text: 'De contactpagina van de webshop heeft nu drie tegels (bellen, mailen, veelgestelde vragen) en een onderwerp met keuzeknoppen.' },
      ],
    },
    {
      version: '1.78.2',
      date: '2026-12-14',
      title: 'Updaten vanuit de nieuwe app herstellen',
      items: [],
    },
    {
      version: '1.78.1',
      date: '2026-12-14',
      title: 'Rooktests voor de nieuwe app',
      items: [],
    },
    {
      version: '1.78.0',
      date: '2026-12-14',
      title: 'Nieuws en versielogboek in de nieuwe app',
      items: [
        { text: 'Op de pagina Nieuws in de nieuwe app staan nu ook de berichten van je organisatie en het versielogboek "Wat is nieuw in de app", met een melding bij nieuwe versies. In Mijn profiel zie je het versienummer.' },
      ],
    },
    {
      version: '1.77.9',
      date: '2026-12-14',
      title: 'Servertaak voor de overstap naar de nieuwe app',
      items: [],
    },
    {
      version: '1.77.8',
      date: '2026-12-14',
      title: 'Updates in de nieuwe app',
      items: [
        { text: 'In de nieuwe app staat Beheer > Systeem > Updates: je ziet welke versie draait, kunt controleren op een nieuwe versie en die installeren, en automatisch bijwerken of het uitrolvenster instellen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.77.7',
      date: '2026-12-14',
      title: 'Sorteren ook op kolommen met eigen weergave',
      items: [
        { text: 'Kolommen met bedragen, datums en aantallen die anders getoond worden sorteren nu op de echte waarde.' },
      ],
    },
    {
      version: '1.77.6',
      date: '2026-12-14',
      title: 'Sorteren op elke kolom in tabellen',
      items: [
        { text: 'Elke tabel sorteert nu op elke kolom: klik op de kolomkop voor oplopend en aflopend.' },
      ],
    },
    {
      version: '1.77.5',
      date: '2026-12-14',
      title: 'Klant ziet backorders in Mijn account',
      items: [
        { text: 'Klanten zien in de webshop per bestelregel wat besteld, geleverd en nog in backorder is, met de verwachte leverdatum of "Levertijd volgt".' },
      ],
    },
    {
      version: '1.77.4',
      date: '2026-12-14',
      title: 'Alleen ondertekende versies van de nieuwe app',
      items: [],
    },
    {
      version: '1.77.3',
      date: '2026-12-14',
      title: 'Alle schermen via de nieuwe app',
      items: [
        { text: 'Alle schermen openen nu in de nieuwe app, ook de startpagina, werkorders, planning, portaal, orderpick en webshopbestellingen. Oude bladwijzers en links in mails blijven werken.', for: ['beheer'] },
      ],
    },
    {
      version: '1.77.2',
      date: '2026-12-14',
      title: 'Eerste kolom van tabellen blijft staan op de telefoon',
      items: [
        { text: 'Op een smal scherm blijft de eerste kolom van een tabel (meestal nummer of naam) staan als je de tabel opzij schuift, zoals in de vorige versie van de app.' },
      ],
    },
    {
      version: '1.77.1',
      date: '2026-12-14',
      title: 'Foutlog van de proefomgeving beter afgeschermd',
      items: [],
    },
    {
      version: '1.77.0',
      date: '2026-12-14',
      title: 'Levertijd van een leverancier als bereik (nieuwe app)',
      items: [
        { text: 'Bij de leveranciers van een artikel kun je de levertijd nu als bereik invullen, bijvoorbeeld 50-60 dagen. Een enkel getal werkt nog zoals voorheen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.76.9',
      date: '2026-12-14',
      title: 'Levertijd van een leverancier als bereik',
      items: [
        { text: 'Bij de leveranciers van een artikel kun je de levertijd nu als bereik invullen, bijvoorbeeld 50-60 dagen. Een enkel getal werkt nog zoals voorheen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.76.8',
      date: '2026-12-14',
      title: 'Basisblok van het artikel staat open',
      items: [
        { text: 'Op het artikelscherm staat het blok Basis nu standaard open. De andere blokken blijven dicht.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.76.7',
      date: '2026-12-14',
      title: 'Zendingen bij inkooporders (schermen)',
      items: [
        { text: 'Nieuw: Inkoop > Zendingen. Je ziet per zending de verwachte aankomst, de levering op ons magazijn en de uiterste ophaaldatum van de container, met een waarschuwing als die nadert. Op een inkooporder maak je met "Zending maken" een zending en zie je wanneer de goederen verwacht worden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.76.6',
      date: '2026-12-13',
      title: 'Zendingen bij inkooporders (backend)',
      items: [
        { text: 'Eerste stap voor zendingen bij inkooporders: de verwachte leverdatum wordt berekend uit productietijd, transporttijd en afhandelmarge, met een uiterste ophaaldatum voor de container (free time). Schermen volgen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.76.5',
      date: '2026-12-13',
      title: 'Modules aan/uit werkt nu overal, bewaartermijnen worden toegepast',
      items: [
        { text: 'Zet je in Beheer > Modules een module uit, dan verdwijnen de bijbehorende menu\'s en weigert de app ook het opslaan daarin: Artikelen en voorraad, inkoop, voorraadtelling, planning, afspraaklink, plan herkennen met AI, nieuws, KPI\'s en de webshop (bestellen, bestellen als gast, voorraadmelding).', for: ['beheer'] },
        { text: 'Automatische bestelvoorstellen worden weer elk uur bijgewerkt zolang die module aan staat.', for: ['beheer'] },
        { text: 'De bewaartermijnen uit Beheer > Instellingen worden nu elke nacht toegepast: IP-adressen in het auditlog en bij inlogsessies na de IP-bewaartermijn, auditregels en AI-kostenregels na de auditbewaartermijn.', for: ['beheer'] },
        { text: 'Foutopsporing in Beheer > Instellingen werkt weer: beheerders zien bij een fout de oorzaak en plek in de foutmelding.', for: ['beheer'] },
        { text: 'De limiet "AI-aanvragen per uur per bezoeker" geldt weer voor plan herkennen met AI.', for: ['beheer'] },
      ],
    },
    {
      version: '1.76.4',
      date: '2026-12-13',
      title: 'Retourmail noemt weer het nummer van de creditnota',
      items: [
        { text: 'Als een retour is afgehandeld, noemt de mail aan de klant weer het nummer van de creditnota ("Je creditnota … is aangemaakt"), net als in de oude webshop.', for: ['beheer'] },
      ],
    },
    {
      version: '1.76.3',
      date: '2026-12-13',
      title: 'Verwachte levertijd weer in de bestelbevestiging',
      items: [
        { text: 'De bestelbevestiging noemt weer de verwachte levertijd die de klant bij het afrekenen zag (bijvoorbeeld "ca. 1-2 dagen", of "op aanvraag"), net als in de oude webshop. De melding aan het bedrijf zegt wat aan de klant is doorgegeven.', for: ['beheer'] },
        { text: 'Ook de bestelpagina in de webshop toont de verwachte levertijd weer.', for: ['beheer'] },
      ],
    },
    {
      version: '1.76.2',
      date: '2026-12-13',
      title: 'Review-cache: volgorde van checkouts hersteld',
      items: [],
    },
    {
      version: '1.76.1',
      date: '2026-12-13',
      title: 'Kenmerken in bulk blijft niet hangen op een mislukt artikel',
      items: [
        { text: 'Het bulk opzoeken van kenmerken slaat een artikel dat onverwacht mislukt voortaan over in de volgende ronde.' },
      ],
    },
    {
      version: '1.76.0',
      date: '2026-12-13',
      title: 'Kenmerken van alle artikelen in één keer opzoeken',
      items: [
        { text: 'Op Import en export start je nu "Kenmerken opzoeken" voor alle artikelen zonder kenmerken. Het loopt op de achtergrond, je ziet de voortgang en kunt stoppen. Er geldt een dagelijks maximum.' },
      ],
    },
    {
      version: '1.75.9',
      date: '2026-12-13',
      title: 'Voorraadmelding, betalingsherinnering en accountmails gelijk aan de oude app',
      items: [
        { text: 'De mail "weer op voorraad", de betalingsherinnering van een onbetaalde webshopbestelling en de accountmails (e-mailadres bevestigen, nieuw wachtwoord, klantaccount staat klaar) hebben weer de tekst van de oude app.', for: ['beheer'] },
        { text: 'De betalingsherinnering noemt weer het bedrag en tot wanneer de artikelen gereserveerd zijn of de bestelling nog afgerekend kan worden; een antwoord komt bij het bedrijfsadres.', for: ['beheer'] },
        { text: 'Een klant die je uitnodigt krijgt weer de mail "Je klantaccount staat klaar" met de naam van je bedrijf, in plaats van de mail voor medewerkers.', for: ['klanten'] },
      ],
    },
    {
      version: '1.75.8',
      date: '2026-12-13',
      title: 'Artikelafbeeldingen uploaden en miniaturen',
      items: [
        { text: 'Een afbeelding of PDF bij een artikel uploaden werkt weer: het bestand ging onder de verkeerde naam naar de server.', for: ['voorraad'] },
        { text: 'De webshopkaartjes krijgen kleine afbeeldingen. Nieuwe afbeeldingen krijgen er automatisch een; voor bestaande staat onder Artikelen > Import en export de knop Miniaturen aanmaken.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.75.7',
      date: '2026-12-13',
      title: 'Kenmerken van een artikel opzoeken met AI',
      items: [
        { text: 'Bij Afbeelding en PDF\'s staat de knop Kenmerken opzoeken: de AI van je organisatie zoekt technische kenmerken op internet (bij voorkeur bosta.com) en voegt alleen toe wat een gevonden pagina letterlijk bewijst. Eigen specificaties worden nooit overschreven.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.75.6',
      date: '2026-12-13',
      title: 'Verzendmail webshop gelijk aan de oude app',
      items: [
        { text: 'De verzendmail van de webshop heeft weer de tekst van de oude webshop: wat er in de zending zit (met artikelnummer), de volgcode, het ophaaladres bij afhalen en bij een deellevering wat nog op backorder staat, met de verwachte datum als die bekend is.', for: ['beheer'] },
      ],
    },
    {
      version: '1.75.5',
      date: '2026-12-13',
      title: 'Retourmails webshop gelijk aan de oude app',
      items: [
        { text: 'De mails bij een retour hebben weer de tekst van de oude webshop: ontvangen, goedgekeurd (met retouradres), afgewezen (met reden) en afgehandeld (met de creditnota), met per artikel het artikelnummer en wat wel en niet is goedgekeurd. De melding aan het bedrijf noemt reden en toelichting.', for: ['beheer'] },
      ],
    },
    {
      version: '1.75.4',
      date: '2026-12-13',
      title: 'Past bij per artikel',
      items: [
        { text: 'Op de artikelkaart kun je nu per artikel of artikelgroep kiezen welke artikelen erbij passen (Past bij, hoogstens 8), als in de oude app.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.75.3',
      date: '2026-12-13',
      title: 'Bestelbevestiging webshop gelijk aan de oude app',
      items: [
        { text: 'De bestelbevestiging heeft weer de tekst van de oude webshop: regels met artikelnummer, totalen (zakelijk excl. btw met btw per tarief), verzending, aflever- en factuuradres, je opmerking en onderaan de tekst over het herroepingsrecht.', for: ['beheer'] },
        { text: 'Bij elke nieuwe webshopbestelling krijgt het bedrijfsadres weer een melding met de gegevens van de bestelling.', for: ['beheer'] },
      ],
    },
    {
      version: '1.75.2',
      date: '2026-12-13',
      title: 'Factuurmail gelijk aan de oude app',
      items: [
        { text: 'Een factuur voor een Engelstalige klant krijgt weer een Engelse mail, met datum en bedrag in Engelse schrijfwijze.', for: ['facturen'] },
        { text: 'Bij een creditfactuur staat in de mail weer "Het bedrag verrekenen wij met u.", bij een al betaalde factuur "Deze factuur is al voldaan, dank u wel."', for: ['facturen'] },
      ],
    },
    {
      version: '1.75.1',
      date: '2026-12-13',
      title: 'Orderpick-lijsten met dezelfde kop als voorheen',
      items: [
        { text: 'Te picken, Goederen ontvangen en Voorraad tellen hebben weer de titel met de knop Vernieuwen ernaast, in de donkere titelkleur van de oude app.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.75.0',
      date: '2026-12-13',
      title: 'Pariteitstest artikelcodes en levermethodes',
      items: [],
    },
    {
      version: '1.74.9',
      date: '2026-12-13',
      title: 'Tijdelijke prijsaanpassing als eigen kaart',
      items: [
        { text: 'Op de artikelkaart staat de tijdelijke prijsaanpassing nu in een eigen kaart, net als in de oude app. De groothandelsinstellingen staan bij Webshop.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.74.8',
      date: '2026-12-13',
      title: 'Boekhoudexport en Visma gelijk aan de oude app',
      items: [
        { text: 'De Excel-export voor de boekhouding heeft weer vier tabbladen: omzetregels, facturen, totalen per omzetcategorie en debiteuren.', for: ['facturen'] },
        { text: 'Aanbetalingen boeken weer op de omzetcategorie Overig, zoals in de oude app.', for: ['facturen'] },
      ],
    },
    {
      version: '1.74.7',
      date: '2026-12-13',
      title: 'Orderpick-kop en scanveld nog dichter bij de oude app',
      items: [
        { text: 'Het scanveld bij picken is weer even hoog als voorheen en de kop toont alleen het ordernummer.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.74.6',
      date: '2026-12-13',
      title: 'Bedragen rekenen gelijk aan de oude app',
      items: [
        { text: 'Factuur- en offertetotalen, prijsfactor en actieprijzen zijn naast de oude app gelegd en rekenen nu gelijk. Drie afrondingsverschillen zijn rechtgezet.', for: ['facturen', 'beheer'] },
      ],
    },
    {
      version: '1.74.5',
      date: '2026-12-13',
      title: 'Artikelenlijst met voorraadtegels en marge',
      items: [
        { text: 'De artikelenlijst toont weer de voorraadtegels bovenaan en per artikel de code met naam, locatie, voorraad, gereserveerd, beschikbaar, minimum, verkoopprijs en marge, zoals in de oude app. De importknoppen zijn weer knoppen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.74.4',
      date: '2026-12-13',
      title: 'Artikeldetail in twee kolommen',
      items: [
        { text: 'Het artikelscherm heeft weer twee kolommen: links Basis, Voorraad en locatie en Verpakkingen, rechts Prijzen en Afbeelding. Elke kaart heeft zijn eigen knop Opslaan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.74.3',
      date: '2026-12-13',
      title: 'Artikel: merk, zoektitel, zoekomschrijving en filter Alleen concepten',
      items: [
        { text: 'Bij een artikel staan nu Merk, Titel voor zoekmachines en Omschrijving voor zoekmachines onder Webshop.' },
        { text: 'De artikellijst heeft weer het filter Alleen concepten: artikelen die nog niet in de webshop staan.' },
      ],
    },
    {
      version: '1.74.2',
      date: '2026-12-13',
      title: 'Orderpick-schermen hebben dezelfde kop als voorheen',
      items: [
        { text: 'Bij picken, ontvangen en tellen staat bovenaan weer een knop "← Terug" naast het ordernummer, en de kopbalk toont "Orderpick" zoals in de oude app.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.74.1',
      date: '2026-12-13',
      title: 'Artikelen omzetten in reeksen',
      items: [
        { text: 'Bij Artikelen > Omzetten kom je met Volgende reeks ook bij de artikelen die niet in de eerste 1000 pasten; artikelen die niet omgezet kunnen worden houden de rest niet meer tegen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.74.0',
      date: '2026-12-13',
      title: 'Pickkaart ziet er uit als in de oude app',
      items: [
        { text: 'De open regel bij het picken is groen na een scan en heeft een grote aantalkiezer met grote knoppen OK en Niet aanwezig naast elkaar, zoals voorheen.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.73.9',
      date: '2026-12-13',
      title: 'Artikelkaart met voorraadcijfers en voorraadlagen',
      items: [
        { text: 'Op het artikel zie je bovenaan weer de voorraad, het gereserveerde aantal, wat beschikbaar is, de locatie en de waarde. Een ontvangst, telling of correctie boek je direct op het artikel. Onderaan staan de voorraadlagen met inkoopprijs, de reserveringen op werkorders en de mutaties van dit artikel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.73.8',
      date: '2026-12-13',
      title: 'Bestaande artikelen omzetten naar sprekende codes',
      items: [
        { text: 'Artikelen > Omzetten: bestaande artikelen krijgen een sprekende code (merk.soort.diameter.draadmaat). Soort, diameter en draadmaat worden uit de omschrijving gelezen; u controleert en zet om. De oude code blijft als oud nummer vindbaar.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.73.7',
      date: '2026-12-13',
      title: 'Een wachtende pick wordt nooit dubbel geboekt',
      items: [
        { text: 'Een pick die zonder verbinding wacht en daarna opnieuw wordt verstuurd, boekt de voorraad niet twee keer af.', for: ['orderpick'] },
        { text: 'Picken toont één open regel met grote knoppen en daaronder alle regels compact, zoals in de oude app.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.73.6',
      date: '2026-12-13',
      title: 'Offertemail in het Engels zonder Nederlands woord',
      items: [
        { text: 'De bevestigingsmail van een Engelstalige offerte zegt nu "at" in plaats van "om" bij de tijd.', for: ['offertes'] },
        { text: 'Artikelen > Prijsfactor meldt het als het overzicht niet laadt, in plaats van "geen artikelen" te tonen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.73.5',
      date: '2026-12-13',
      title: 'Mail bij akkoord of afwijzing van een offerte',
      items: [
        { text: 'Zodra een klant een offerte accepteert, krijgt de klant een bevestiging (in de taal van de offerte) en krijgt het bedrijf een melding. Bij een afwijzing krijgt het bedrijf een melding met de reden.', for: ['offertes'] },
        { text: 'Op Artikelen > Prijsfactor blijft het overzicht laden ook als de instellingen een fout geven, en het ververst na opslaan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.73.4',
      date: '2026-12-13',
      title: 'Prijsfactor-overzicht met Excel-export',
      items: [
        { text: 'Artikelen > Prijsfactor toont een overzicht van alle artikelen die de factor volgen, met inkoop, factor, nieuwe verkoopprijs en marge. Artikelen met een opmerking staan bovenaan. Het overzicht is ook als Excel te downloaden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.73.3',
      date: '2026-12-13',
      title: 'Orderpick ziet er weer uit als voorheen',
      items: [
        { text: 'Orderpick heeft weer dezelfde smalle kolom, een scanveld zonder kader en compacte regels met een vinkje of rondje als in de oude app.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.73.2',
      date: '2026-12-13',
      title: 'Mutaties als Excel downloaden',
      items: [
        { text: 'Op Artikelen > Mutaties staat de knop "Excel-export": alle mutaties van de gekozen soort en periode in één Excel-bestand (hoogstens de nieuwste 20.000).' },
      ],
    },
    {
      version: '1.73.1',
      date: '2026-12-13',
      title: 'Specificaties van een artikel uit de PDF\'s lezen',
      items: [
        { text: 'Bij een artikel met PDF\'s staat de knop "Specificaties uit PDF lezen". De AI van je organisatie leest de technische kenmerken (werkdruk, aansluiting, materiaal) uit de PDF\'s. Alleen wat letterlijk in het document staat en nog niet bij het artikel staat wordt toegevoegd; eigen specificaties blijven altijd staan.' },
      ],
    },
    {
      version: '1.73.0',
      date: '2026-12-13',
      title: 'Snellere CI met merge queue en review-cache',
      items: [],
    },
    {
      version: '1.72.9',
      date: '2026-12-13',
      title: 'Archief in Beheer',
      items: [
        { text: 'Beheer > Systeem > Archief: oude plannen, offertes, werkorders en klanten naar het archief, terughalen en (met wachtwoord en code) definitief verwijderen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.72.8',
      date: '2026-12-13',
      title: 'Orderpick: Tellen',
      items: [
        { text: 'In Orderpick staat nu het tabblad Tellen: kies een locatie van de lopende voorraadtelling, scan of tik een artikel en vul in wat je ziet. Je ziet nooit hoeveel er volgens de administratie ligt.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.72.7',
      date: '2026-12-13',
      title: 'Prijzen van artikelen in bulk wijzigen met controle vooraf',
      items: [
        { text: 'In de artikellijst staat bij gekozen artikelen de knop "Prijzen wijzigen": inkoopprijs, verkoopprijs of factor wijzigen naar, verhogen met of verlagen met (€ of %). Je ziet eerst per artikel de oude en nieuwe waarde en een waarschuwing bij afwijkende factoren; pas daarna voer je door. De verkoopprijs van artikelen op factor volgt vanzelf.' },
      ],
    },
    {
      version: '1.72.6',
      date: '2026-12-13',
      title: 'Artikelscherm: webshoptekst en voorraadweergave in eigen blok',
      items: [
        { text: 'Op het artikelscherm staan voorraadweergave in de webshop en de omschrijving nu in een eigen blok "Webshoptekst en weergave", zoals in de oude app; Basis houdt de gewone gegevens en notities.' },
      ],
    },
    {
      version: '1.72.5',
      date: '2026-12-13',
      title: 'Orderpick werkt zonder verbinding',
      items: [
        { text: 'Orderpick werkt nu ook zonder verbinding: picks en tellingen wachten en worden verstuurd zodra er weer verbinding is.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.72.4',
      date: '2026-12-13',
      title: 'Artikelen samenvoegen tot een artikelgroep',
      items: [
        { text: 'Nieuw onder Artikelen > Beheer: Samenvoegen. De app stelt voor om losse artikelen die alleen in maat of kleur verschillen (bijvoorbeeld PE-buis 16 mm, 20 mm en 25 mm) samen te voegen tot één artikelgroep met subartikelen. Je past code, omschrijving, kenmerk en waarden aan voordat je samenvoegt. Code, voorraad en prijzen van de artikelen blijven gelijk.' },
      ],
    },
    {
      version: '1.72.3',
      date: '2026-12-13',
      title: 'Orderpick: Goederen ontvangen',
      items: [
        { text: 'In Orderpick staat nu het tabblad Ontvangen: kies een bestelde inkooporder of scan het ordernummer, de referentie of een artikel, scan de artikelen en boek de ontvangst.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.72.2',
      date: '2026-12-13',
      title: 'Artikelkaart met Voorraad en locatie, kopie van verstuurde mail',
      items: [
        { text: 'Op het artikel staat weer het blok "Voorraad en locatie" (locatie, minimumvoorraad, bestellen tot), net als in de oude app.' },
        { text: 'Heb je bij Mijn profiel "Stuur mij een kopie van verstuurde mail" aan, dan krijg je een blinde kopie van offertes en afspraakmails die je verstuurt.' },
      ],
    },
    {
      version: '1.72.1',
      date: '2026-12-13',
      title: 'Te picken: Afdrukken zoals voorheen',
      items: [
        { text: 'Op Te picken staat nu de knop "Afdrukken (n)" met uitleg, zoals in de oude app.' },
      ],
    },
    {
      version: '1.72.0',
      date: '2026-12-13',
      title: 'Webshop-inhoud via de nieuwe app',
      items: [],
    },
    {
      version: '1.71.9',
      date: '2026-12-13',
      title: 'Pakbonnen in bulk afdrukken en factuur bij verzenden van een bestelling op rekening',
      items: [
        { text: 'Bij Te picken kies je meerdere bestellingen en maak je er één PDF met pakbonnen van, op volgorde van de magazijnlocatie. Een bestelling waarvan de pakbon al is afgedrukt krijgt het label Pakbon afgedrukt.', for: ['orderpick'] },
        { text: 'Een bestelling op rekening krijgt vanzelf een factuur zodra hij helemaal is verzonden. In het orderdetail zie je de factuur en kun je hem zo nodig zelf maken.', for: ['facturen'] },
      ],
    },
    {
      version: '1.71.8',
      date: '2026-12-13',
      title: 'Voorraadmelding, zakelijke aanvraag beantwoorden en btw-nummer opnieuw controleren',
      items: [
        { text: 'Een zakelijke aanvraag van een klant beantwoord je op de klantkaart met Goedkeuren of Afwijzen. Een nieuwe aanvraag komt ook per mail binnen op het bedrijfsadres.', for: ['beheer'] },
        { text: 'In het orderdetail zie je het btw-nummer van de klant met de VIES-uitkomst en controleer je het opnieuw. De btw van de bestelling verandert daardoor niet.', for: ['beheer'] },
        { text: 'In het orderdetail staat tot wanneer de voorraad van een openstaande bestelling vastligt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.71.7',
      date: '2026-12-13',
      title: 'Webshop-inhoud via de nieuwe app',
      items: [],
    },
    {
      version: '1.71.6',
      date: '2026-12-13',
      title: 'Voorraad van onbetaalde en openstaande bestellingen komt vanzelf vrij',
      items: [
        { text: 'Een onbetaalde online bestelling houdt de voorraad 30 minuten vast, een bestelling op rekening het aantal dagen dat je bij Beheer > Webshop > Betalen instelt. Daarna komt de voorraad vrij; de bestelling blijft staan en de voorraad wordt opnieuw vastgelegd zodra de klant naar de betaalpagina gaat of betaalt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.71.5',
      date: '2026-12-13',
      title: 'Eerste start in het scherm in plaats van op de server',
      items: [
        { text: 'Bij een nieuwe installatie maak je het eerste account nu in een scherm aan, met de setupcode van de server. Daarna stel je bij het eerste inloggen de tweestapsverificatie in.', for: ['beheer'] },
      ],
    },
    {
      version: '1.71.4',
      date: '2026-12-13',
      title: 'Voorbeeld-PDF bij Documentopmaak en juiste AI-prijzen',
      items: [
        { text: 'Bij Documentopmaak kun je een voorbeeld-PDF bekijken met de opmaak zoals je hem nu hebt ingevuld, voordat je opslaat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.71.3',
      date: '2026-12-13',
      title: 'Gebruiker verwijderen of uitloggen en sleutels testen',
      items: [
        { text: 'Bij Gebruikers kun je een account nu overal uitloggen of definitief verwijderen (met je eigen wachtwoord).', for: ['beheer'] },
        { text: 'Bij Instellingen en Captcha en spam staat weer een knop Sleutel testen voor de AI-sleutel en de captcha-sleutel.', for: ['beheer'] },
      ],
    },
    {
      version: '1.71.2',
      date: '2026-12-13',
      title: 'Offerte-opvolging in Beheer',
      items: [
        { text: 'Beheer > Instellingen > Offerte-opvolging: een gemailde offerte zonder reactie krijgt na het gekozen aantal dagen automatisch een vriendelijke herinnering met de link naar de offerte.', for: ['beheer'] },
      ],
    },
    {
      version: '1.71.1',
      date: '2026-12-13',
      title: 'Debiteuren naar Excel, vervaldatum aanpassen en VIES-limiet bij offertes',
      items: [
        { text: 'Debiteuren kunnen naar Excel, met dezelfde zoekopdracht als op het scherm.', for: ['facturen'] },
        { text: 'Bij een conceptfactuur kun je de vervaldatum zelf kiezen. Leeg betekent factuurdatum plus betaaltermijn.', for: ['facturen'] },
      ],
    },
    {
      version: '1.71.0',
      date: '2026-12-13',
      title: 'Aanvragen-historie in Beheer',
      items: [
        { text: 'Beheer > Organisatie & gebruikers > Aanvragen toont de historie van alle plannen en aanvragen met filters op actie, gebruiker, periode en tekst; open een kopie in de planner of exporteer naar Excel.', for: ['beheer'] },
      ],
    },
    {
      version: '1.70.9',
      date: '2026-12-13',
      title: 'Debiteuren, Visma-status en offerteadres gelijk aan de oude app',
      items: [
        { text: 'Debiteuren toont weer het aantal facturen, het openstaande bedrag en de laatste factuur per debiteur.', for: ['facturen'] },
        { text: 'Facturen > Visma toont alleen de stand, Nu doorsturen en het logboek; de instellingen staan in Beheer > Koppelingen > Visma.', for: ['facturen'] },
      ],
    },
    {
      version: '1.70.8',
      date: '2026-12-13',
      title: 'Logboek in Beheer',
      items: [
        { text: 'Beheer > Systeem > Logboek toont fouten, trage verzoeken, mislukte taken en bewakingsmeldingen; zoek op foutcode of verzoek-id en exporteer naar Excel.', for: ['beheer'] },
      ],
    },
    {
      version: '1.70.7',
      date: '2026-12-13',
      title: 'Offerte-instellingen verwijzen naar de bedrijfsgegevens',
      items: [
        { text: 'In de offerte-instellingen staat een blok Bedrijfsgegevens dat naar de gedeelde gegevens bij Facturen > Instellingen verwijst.' },
      ],
    },
    {
      version: '1.70.6',
      date: '2026-12-13',
      title: 'Factuurinstellingen van de oude app overgenomen',
      items: [
        { text: 'Facturen > Instellingen heeft weer het eerste debiteurnummer, de keuze om bij Gereed een conceptfactuur klaar te zetten en de keuze om een creditfactuur van een retour direct bij goedkeuren te maken.' },
      ],
    },
    {
      version: '1.70.5',
      date: '2026-12-13',
      title: 'Compacte offerteregels',
      items: [
        { text: 'In de offerte-editor staan omschrijving, aantal, eenheid, prijs, btw, soort en totaal per regel op één rij, zoals in de oude app.' },
      ],
    },
    {
      version: '1.70.4',
      date: '2026-12-13',
      title: 'Nieuwe app: AI-kosten in Beheer',
      items: [
        { text: 'Beheerders zien weer de AI-kosten per periode, functie, model en gebruiker, met de losse verzoeken en een Excel-export.' },
      ],
    },
    {
      version: '1.70.3',
      date: '2026-12-13',
      title: 'Offertes en facturen sorteren op kolomkop',
      items: [
        { text: 'In de overzichten van offertes en facturen sorteer je door op een kolomkop te klikken (nummer, omschrijving, status, bedragen, data); nog een klik draait de volgorde om.' },
        { text: 'In de offerte-editor kies je per regel de soort: Vast, Optie of Optie (aan), zoals in de oude app.' },
      ],
    },
    {
      version: '1.70.2',
      date: '2026-12-13',
      title: 'Rollen als rechtenmatrix',
      items: [
        { text: 'Beheer > Rollen toont weer alle rechten per rol in één overzicht; een vinkje slaat direct op.', for: ['beheer'] },
      ],
    },
    {
      version: '1.70.1',
      date: '2026-12-13',
      title: 'Werkorder: afspraakblok, voorraadblok sorteren en pagineren, klantkeuze',
      items: [
        { text: 'Werkorder: het blok Afspraak met de klant ziet er weer uit zoals in de oude app (stand in de kop, linkregel met Kopiëren en Openen, knop Afspraak naar de klant).' },
        { text: 'Werkorder: het voorraadblok sorteert op een kolomkop en pagineert bij veel artikelen.' },
        { text: 'Werkorder: de klantkeuze heeft weer de oude opmaak (scrollende lijst, groene markering).' },
      ],
    },
    {
      version: '1.70.0',
      date: '2026-12-13',
      title: 'Nieuwe app: Inkooporders met datumfilter en Excel, Bestelvoorstel als platte secties',
      items: [
        { text: 'Inkooporders: filter op datum (Van / Tot en met) en een Excel-knop met dezelfde filters.' },
        { text: 'Bestelvoorstel: platte secties zoals in de oude app, met Nu vernieuwen en Excel-export van het voorstel.' },
      ],
    },
    {
      version: '1.69.9',
      date: '2026-12-13',
      title: 'Proefomgeving volgt nieuwe versies van de huidige app',
      items: [
        { text: 'Nieuwe servertaak voor de proefomgeving: daarna haalt de proef ook nieuwe versies van de huidige app (zoals de webshop) zelf op.', for: ['beheer'] },
      ],
    },
    {
      version: '1.69.8',
      date: '2026-12-13',
      title: 'Werkorder: zones en materialen opnieuw overnemen, werkbon afdrukken',
      items: [
        { text: 'In het menu van een werkorder: zones en afstelling opnieuw uit het plan, en materialen opnieuw uit de offerte.' },
        { text: 'Werkbon / PDF drukt nu een nette werkbon af met klant, zone-indeling, kopafstelling, werkstappen, materialen en handtekeningregels.' },
      ],
    },
    {
      version: '1.69.7',
      date: '2026-12-13',
      title: 'Werkorder: koppentabel, uren en materiaal wijzigen, definitief wissen',
      items: [
        { text: 'Werkorder toont de afstelling van de koppen (sector, sproeihoek, worp, positie).' },
        { text: 'Geboekte uren en materiaal zijn te wijzigen; met het recht Planning kies je bij uren boeken de medewerker.' },
        { text: 'Voorraadblok toont per artikel een status (tekort, gereserveerd, afgeboekt) en een knop om alles af te boeken wat gereserveerd staat.' },
        { text: 'Een beheerder kan een werkorder definitief wissen; het nummer komt niet terug.' },
      ],
    },
    {
      version: '1.69.6',
      date: '2026-12-13',
      title: 'Nieuwe app: auditlog in Beheer',
      items: [
        { text: 'Beheerders zien weer het auditlog: inloggen, 2FA, gebruikers en instellingen, met zoeken op gebeurtenis.' },
      ],
    },
    {
      version: '1.69.5',
      date: '2026-12-13',
      title: 'Nieuwe app, Inkooporders met filter voor ontvangstbonnen',
      items: [
        { text: 'Inkooporders: vinkje "Alleen ontvangstbonnen" en de knop heet nu "+ Inkooporder", zoals in de oude app.' },
      ],
    },
    {
      version: '1.69.4',
      date: '2026-12-13',
      title: 'Openbare offerte: documentlayout zoals in de oude app',
      items: [
        { text: 'De openbare offerte toont het offertedocument zoals de klant het kent: kopbalk, klantblok, tabel per sectie met optieregels, groene totaalbalk, voorwaarden en een Akkoord-kaart met handtekeningvak.' },
      ],
    },
    {
      version: '1.69.3',
      date: '2026-12-13',
      title: 'Offerte - nieuwe klant aanmaken',
      items: [
        { text: 'In de offerte kun je bij Klant direct een nieuwe klant aanmaken (naam, e-mail, telefoon, adres via postcode en huisnummer); de klant wordt meteen gekozen.' },
      ],
    },
    {
      version: '1.69.2',
      date: '2026-12-13',
      title: 'Offerte-editor: kopknoppen en marge zoals in de oude app',
      items: [
        { text: 'De offerte heeft in de kop een statuskeuze, PDF / afdrukken, Excel en een menu ⋯ (Versturen, Kopie maken, Archiveren, Verwijderen), zoals in de oude app.' },
        { text: 'De marge staat als drie kaarten (Opbrengst, Kosten, Marge) met een gele waarschuwing voor regels zonder kostprijs.' },
      ],
    },
    {
      version: '1.69.1',
      date: '2026-12-13',
      title: 'Nieuwe app: leveranciersvelden uit de oude app',
      items: [
        { text: 'Bij een leverancier kun je weer bank, BIC, crediteurnummer, valuta, ophaaladres, vooruitbetaling, aanbetaling, productie- en transporttijd, incoterm en een notitie over de korting vastleggen.' },
        { text: 'Bij de overstap uit de oude app komen de bestaande waarden van deze velden mee.' },
      ],
    },
    {
      version: '1.69.0',
      date: '2026-12-13',
      title: 'Nieuwe app: Klantdossiers',
      items: [
        { text: 'Klantdossiers in het menu Verkoop: per adres alle installaties, foto\'s, meldingen, offertes en geplaatst materiaal, met zoeken op adres of klant.' },
      ],
    },
    {
      version: '1.68.9',
      date: '2026-12-13',
      title: 'Factuur in verpakkingen omrekenen naar stukprijs',
      items: [
        { text: 'Bij *Factuur inlezen* op een inkooporder: telt de factuur een verpakking per doos of zak, dan rekent de app aantal en prijs om naar stuks. Onder het aantal zie je wat er op de factuur stond.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.68.8',
      date: '2026-12-13',
      title: 'Nieuwe app: klant ziet alleen de kopbalk',
      items: [
        { text: 'Een klant in Mijn portaal ziet geen zijmenu meer, alleen de kopbalk met logo, "Mijn portaal" en het gebruikersmenu, zoals in de oude app.' },
      ],
    },
    {
      version: '1.68.7',
      date: '2026-12-13',
      title: 'Nieuwe app: vracht op de inkooporder',
      items: [
        { text: 'Een ontvangen inkooporder toont nu welke vracht in de kostprijs zit en laat een vrachtfactuur boeken, zoals in de oude app. De order heeft ook weer "Excel voor de leverancier".' },
      ],
    },
    {
      version: '1.68.6',
      date: '2026-12-13',
      title: 'Nieuwe app: telstaat met alleen verschillen',
      items: [
        { text: 'Bij een voorraadtelling kun je de telstaat ook downloaden met alleen de regels met een verschil.' },
      ],
    },
    {
      version: '1.68.5',
      date: '2026-12-13',
      title: 'Nieuwe app: klanten verwijderen vanuit de lijst',
      items: [
        { text: 'Klanten: knop Verwijderen… bij een selectie (alleen beheerders, met uw wachtwoord). Klanten met stukken of een inlog blijven bewaard en komen terug met de reden.' },
      ],
    },
    {
      version: '1.68.4',
      date: '2026-12-13',
      title: 'Inkoopverpakking op de regel van een inkooporder',
      items: [
        { text: 'Bestelt het bestelvoorstel in dozen of zakken van de leverancier, dan staat elke verpakking nu als eigen regel op de inkooporder ("1 × doos van 40 st"), met het artikelnummer van die verpakking. De bestelbon voor de leverancier toont het aantal verpakkingen en de prijs per verpakking. Voeg je zelf een artikel toe, dan kies je meteen *Los* of een verpakking van de leverancier. Voorraad en kostprijs blijven per stuk.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.68.3',
      date: '2026-12-13',
      title: 'Latere factuur inlezen op een ontvangen inkooporder',
      items: [
        { text: 'Komt de factuur van de leverancier later dan de levering? Lees hem in op de ontvangen inkooporder (kaart *Factuur inlezen*). Je ziet per regel de afwijking in aantal en prijs; na bevestigen worden de inkoopprijs, de kostprijs van de voorraad die er nog ligt en de inkoopprijs van het artikel bijgewerkt. Wat al verkocht is houdt zijn kostprijs.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.68.2',
      date: '2026-12-13',
      title: 'Werkorder-scherm: Oplevering en foto\'s gelijk aan de oude app',
      items: [
        { text: 'Het werkorderscherm heeft een blok Oplevering (opmerkingen na uitvoering, opgeleverd op, afgetekend door de klant). De foto\'s staan per fase gegroepeerd met een label of de klant de foto ziet, met Foto maken, Foto\'s kiezen, fase en zichtbaarheid vooraf.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.68.1',
      date: '2026-12-13',
      title: 'Werkorder-scherm: Excel per werkorder en nacalculatie-opmaak',
      items: [
        { text: 'In het menu van een werkorder staat Excel (gegevens, werkstappen, zones, materiaal, uren en materiaalverbruik) en, bij een werkorder uit een plan, Plan openen in de planner. De nacalculatie toont de marge in de kop, heeft Vernieuwen en een inklapbaar materiaaloverzicht.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.68.0',
      date: '2026-12-13',
      title: 'Webshop op de nieuwe API toont artikelen zonder categorie onder hun oude webshopcategorie',
      items: [],
    },
    {
      version: '1.67.9',
      date: '2026-12-13',
      title: 'Werkorder-scherm: uren en materiaal in één blok met tabbladen',
      items: [
        { text: 'Uren en materiaalverbruik staan op het werkorderscherm in één blok met kentallen (uren geboekt van gepland, materiaalregels) en tabbladen Uren en Materiaal. Bij uren boeken kies je optioneel de werkstap; die staat daarna in de lijst.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.67.8',
      date: '2026-12-13',
      title: 'Offerte: blok Digitale offerte bovenaan',
      items: [
        { text: 'De offerte-editor opent met het blok Digitale offerte: uitleg, Versturen per e-mail en Link maken, zoals in de oude app.' },
      ],
    },
    {
      version: '1.67.7',
      date: '2026-12-13',
      title: 'Werkorder-scherm: werkstappen en materialen bewerkbaar per fase',
      items: [
        { text: 'In het overzicht sorteer je op de kolomkop. Op het werkorderscherm staan de werkstappen per fase (voorbereiding, uitvoering, oplevering) met toelichting, geplande en werkelijke uren, en de materialen als afvinklijst met aantal en eenheid. Stappen en materialen kun je toevoegen en weghalen. Een blok Voorraad toont per artikel gepland, afgeboekt, gereserveerd en op voorraad, met Afboeken en Retour.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.67.6',
      date: '2026-12-13',
      title: 'Werkorder-scherm: bovenkant gelijk aan de oude app',
      items: [
        { text: 'Het werkorderscherm heeft weer de bekende indeling: status bovenin, een kaart Klant en adres (klant zoeken, koppelen en ontkoppelen, adres via postcode, route) naast een kaart Planning met de afspraak met de klant, en een menu met Factuur maken en Verwijderen.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.67.5',
      date: '2026-12-13',
      title: 'Offertescherm in de nieuwe app: opbouw gelijk aan de oude',
      items: [
        { text: 'De offerte-editor heeft weer de volgorde van de oude app: Klant en Gegevens naast elkaar, Sjabloon, Inleiding, Regels, Totaal, Marge, Betaling in termijnen, Voorwaarden en Interne notitie.' },
      ],
    },
    {
      version: '1.67.4',
      date: '2026-12-13',
      title: 'Offertes in de nieuwe app: overzicht gelijk aan de oude',
      items: [
        { text: 'Het offertesoverzicht heeft weer de kaarten bovenaan (aantal, openstaand, akkoord), de filterbalk met "Van alle gebruikers" en archiefkeuze, en de knop Nieuwe offerte uit plan.' },
        { text: 'Offertes selecteren, per e-mail versturen, afsluiten als afgewezen en exporteren naar Excel werkt zoals in de oude app.' },
      ],
    },
    {
      version: '1.67.3',
      date: '2026-12-13',
      title: 'Factuurscherm in de nieuwe app gelijk aan de oude',
      items: [
        { text: 'Een definitieve factuur toont bovenaan de status met de knoppen PDF, Opnieuw versturen, Betaald en Creditfactuur, zoals in de oude app.' },
        { text: 'De regels tonen weer code, eenheid en omzetgroep.' },
      ],
    },
    {
      version: '1.67.2',
      date: '2026-12-13',
      title: 'Facturen: tabbalk op Debiteuren, Visma en Instellingen',
      items: [
        { text: 'Debiteuren, Visma en Factuurinstellingen tonen dezelfde tabbalk als het facturenoverzicht, zodat je net als in de oude app tussen die schermen schakelt.' },
      ],
    },
    {
      version: '1.67.1',
      date: '2026-12-13',
      title: 'Facturen in de nieuwe app: overzicht gelijk aan de oude',
      items: [
        { text: 'Het facturenoverzicht heeft weer dezelfde kaarten bovenaan (openstaand, over de vervaldatum, deze maand, concepten) en dezelfde tabbladen (Facturen, Debiteuren, Visma, Export boekhouding, Instellingen).' },
        { text: 'Facturen selecteren en in één keer per e-mail versturen, en het overzicht exporteren naar Excel, werkt zoals in de oude app. De tabel toont ook wanneer een factuur is verstuurd en wat er met de boekhouding gebeurd is.' },
      ],
    },
    {
      version: '1.67.0',
      date: '2026-12-13',
      title: 'Opruiming deellevering en verpakkingen',
      items: [],
    },
    {
      version: '1.66.9',
      date: '2026-12-13',
      title: 'Document van de leverancier bewaren bij de ontvangstbon',
      items: [
        { text: 'Een ingelezen leveranciersdocument (pakbon of factuur) wordt bij de ontvangstbon bewaard en kan daar weer geopend worden.' },
      ],
    },
    {
      version: '1.66.8',
      date: '2026-12-13',
      title: 'Bestelvoorstel met backorder en inkoopverpakkingen',
      items: [
        { text: 'In het bestelvoorstel telt een openstaande backorder van klantbestellingen mee, ook als een artikel boven zijn minimumvoorraad zit. Bij de regel staan de ordernummers.' },
        { text: 'Heeft de voorkeursleverancier inkoopverpakkingen, dan toont het bestelvoorstel de goedkoopste combinatie, bijvoorbeeld 1 doos van 40 + 2 zakken van 10.' },
      ],
    },
    {
      version: '1.66.7',
      date: '2026-12-13',
      title: 'Werkorders: archief verbergen, tonen en archiveren',
      items: [
        { text: 'In het overzicht Werkorders kunnen beheerders gereed of geannuleerde werkorders archiveren en terughalen, en kiezen of het archief verborgen, ook getoond of alleen getoond wordt.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.66.6',
      date: '2026-12-13',
      title: 'Offerte omzetten naar bestelling',
      items: [
        { text: 'Bij een leverancier kies je voor de inkooporder nu ook *Automatisch*: Nederlands in Nederland, anders Engels. Kies je Nederlands, dan blijft het Nederlands.', for: ['voorraad'] },
        { text: 'Een geaccordeerde offerte zet je met één knop om naar een bestelling op rekening, met dezelfde regels en bedragen. Voorraad die er is wordt gereserveerd, de rest wacht op levering. Levert de leverancier een artikel rechtstreeks, dan staat ook die inkooporder klaar.', for: ['beheer'] },
      ],
    },
    {
      version: '1.66.5',
      date: '2026-12-13',
      title: 'Nieuwe app: zoeken in het menu, bel en openstaande taken',
      items: [],
    },
    {
      version: '1.66.4',
      date: '2026-12-13',
      title: 'Nieuwe app, tabelkoppen kunnen sorteren',
      items: [
        { text: 'Tabellen in de nieuwe app: kolomkoppen zijn klikbaar om te sorteren (waar het scherm dat aanzet).' },
      ],
    },
    {
      version: '1.66.3',
      date: '2026-12-13',
      title: 'Nieuwe app: componenten en Klanten gelijk aan de oude',
      items: [
        { text: 'De knoppen, velden, tabellen en labels in de nieuwe app zien er nu hetzelfde uit als in de oude.' },
        { text: 'Klanten heeft dezelfde indeling als de oude app: filters op één rij, selectiebalk en paginering.' },
      ],
    },
    {
      version: '1.66.2',
      date: '2026-12-13',
      title: 'Nieuwe app, Artikelen en Voorraad zien eruit als de oude',
      items: [
        { text: 'Artikelen en Voorraad: figuurkaarten bovenaan en een filterrij zonder kader, zoals in de oude app.' },
      ],
    },
    {
      version: '1.66.1',
      date: '2026-12-13',
      title: 'Nieuwe app, Artikelen toont voorraad in de lijst',
      items: [
        { text: 'Artikelen: de lijst toont nu ook voorraad, gereserveerd, beschikbaar, minimum en locatie, zoals "Alle artikelen" in de oude app.' },
      ],
    },
    {
      version: '1.66.0',
      date: '2026-12-13',
      title: 'Klantorder laten leveren door de leverancier',
      items: [
        { text: 'Op een artikel zet je *Laten leveren door leverancier* aan. Bestelt een klant zo\'n artikel in de webshop, dan staat er per leverancier een inkooporder klaar met het afleveradres van de klant.', for: ['voorraad'] },
        { text: 'Op de inkooporder keur je zo\'n order goed en verstuur je hem in één stap als mail met PDF. Elke inkooporder kun je ook als PDF downloaden of opnieuw mailen. PDF en mail gaan in de taal die bij de leverancier staat: Nederlands, Engels of Duits.', for: ['voorraad'] },
        { text: 'Vul je de volgcode van de leverancier in, dan krijgt de klant die per mail. In de webshopbestelling zie je welke leveranciersbestellingen erbij horen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.65.9',
      date: '2026-12-13',
      title: 'Werkorders-overzicht weer zoals voorheen',
      items: [
        { text: 'Het overzicht Werkorders heeft weer de tegels bovenaan (nieuw, gepland, komende 7 dagen, in uitvoering, gereed), de filters, de kolommen Uitvoerder, Uren en Laatst gewijzigd, Exporteer naar Excel, de Prullenbak en Koppel op naam.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.65.8',
      date: '2026-12-13',
      title: 'Planning-agenda weer als tijdraster',
      items: [
        { text: 'De Planning heeft weer de agenda met tijdraster per dag (uitvoerders naast elkaar) of werkweek, de maandweergave, de tegels bovenaan, het paneel Klant vraagt ander moment, de lijst In te plannen, slepen naar een tijdstip (op een telefoon: kies een werkorder en tik op een moment) en Excel.', for: ['planning'] },
      ],
    },
    {
      version: '1.65.7',
      date: '2026-12-13',
      title: 'Verpakkingen en voorraadweergave in de nieuwe app',
      items: [
        { text: 'Verpakkingscode mag zo lang zijn als een artikelcode (tot 40 tekens, met punt en streepje).', for: ['voorraad'] },
        { text: 'Per verpakking zie je de voorraad (basisvoorraad gedeeld door het aantal, naar beneden afgerond) en de kostprijs (kostprijs basis maal aantal), alleen ter info. Onder het blok staat de voorraad in verpakkingen, bijvoorbeeld 12 × Doos + 4 × Zak + 3 los.', for: ['voorraad'] },
        { text: 'Per artikel of artikelgroep kies je hoe de webshop de voorraad toont: automatisch, op voorraad, met aantal, in nalevering (met dagen), niet leverbaar of wordt samengesteld. Een subartikel op automatisch volgt zijn artikelgroep.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.65.6',
      date: '2026-12-13',
      title: 'Deellevering per bestelling aan of uit',
      items: [
        { text: 'Bij een open bestelling kun je nu aanvinken of een deellevering is toegestaan. Staat het uit, dan kan de picker alleen de hele bestelling in één keer klaarzetten.' },
      ],
    },
    {
      version: '1.65.5',
      date: '2026-12-13',
      title: 'Prijslijst van een leverancier met kortingen en ingangsdatum',
      items: [
        { text: 'Bij een leverancier leg je inkoopkortingen vast per categorie of per artikel. Een prijslijst met brutoprijzen rekent per artikel met de juiste korting.', for: ['voorraad'] },
        { text: 'Een prijslijst kan een ingangsdatum krijgen. Ligt die later, dan worden de prijzen klaargezet en gaan ze op die dag vanzelf in. Klaargezette prijzen zie en schrap je bij het inlezen.', for: ['voorraad'] },
        { text: 'Een onbekende regel uit de prijslijst kun je koppelen aan een bestaand artikel (met voorstellen op naam) of toevoegen als nieuw artikel. Artikelen die niet meer in de lijst staan kun je archiveren.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.65.4',
      date: '2026-12-13',
      title: 'Opmaak in de webshoptekst van een artikel',
      items: [
        { text: 'Boven het veld Omschrijving van een artikel staan knoppen voor vet, kop en opsomming, met een voorbeeld eronder. Regels met een *, - of • worden een lijstpunt, ## maakt een tussenkop.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.65.3',
      date: '2026-12-13',
      title: 'Overzicht van backorders',
      items: [
        { text: 'Nieuw scherm Artikelen > Backorders: alle regels van gedeeltelijk geleverde bestellingen met besteld, geleverd, nog te leveren, nu leverbaar en de reden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.65.2',
      date: '2026-12-13',
      title: 'Leveranciersdocument inlezen bij ontvangst zonder order',
      items: [
        { text: 'Bij Ontvangst zonder order kun je een PDF van de leverancier inlezen (orderbevestiging, proforma of factuur). Leverancier, nummer, regels met prijs na korting en vracht worden ingevuld; jij controleert en boekt. Artikelen koppel je automatisch alleen op artikelnummer, code of EAN; een omschrijving is een voorstel dat je zelf controleert. Vrachtkosten vul je ook met de hand in.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.65.1',
      date: '2026-12-13',
      title: 'Actieprijs en transportkosten invullen bij een artikel',
      items: [
        { text: 'Bij een artikel staat een blok Webshop: zet het artikel in de webshop en geef een tijdelijke prijsaanpassing op (verlagen of verhogen, in procenten of een bedrag, met start- en einddatum). In de artikellijst zie je welke actie actief of gepland is.', for: ['voorraad'] },
        { text: 'In het blok Prijs vul je de transportkosten van de inkoop per eenheid in. Alleen voor intern gebruik; na een vrachtfactuur volgt het veld de laatste levering.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.65.0',
      date: '2026-12-13',
      title: 'Nieuwe artikelen importeren met een vast sjabloon',
      items: [
        { text: 'Op Import en export staat nu "Nieuwe artikelen importeren": een Excel-sjabloon met twaalf kolommen en een blad met toegestane waarden. Je ziet eerst per regel wat nieuw, bestaand of fout is, kunt de fouten als Excel downloaden en daarna de goede regels opslaan. Nieuwe artikelen staan niet in de webshop; een bestaande code verandert alleen de inkoopprijs.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.64.9',
      date: '2026-12-13',
      title: 'Reden en historie bij backorder in de orderpick-app',
      items: [
        { text: 'Laat je bij het picken een regel op backorder staan, dan kies je de reden: onvoldoende voorraad, of voorraad klopte niet. Bij "voorraad klopte niet" vul je de werkelijke voorraad in en wordt de voorraad daarop gecorrigeerd. Op de bestelling staat een Backorder-historie met wie, wanneer en waarom.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.64.8',
      date: '2026-12-13',
      title: 'Toolsoverzicht AI-koppeling en btw-controle bij leveranciers',
      items: [
        { text: 'Op het scherm AI-koppeling staat voor beheerders nu een overzicht van wat een AI-app kan: per tool de soort, het vereiste recht en of hij beschikbaar is.', for: ['beheer'] },
        { text: 'Bij een leverancier kun je het btw-nummer controleren met VIES. Het resultaat, de datum en de naam die VIES kent blijven bij de leverancier staan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.64.7',
      date: '2026-12-13',
      title: 'Nieuwe app: kopbalk, menu en dashboard als in de oude app',
      items: [],
    },
    {
      version: '1.64.6',
      date: '2026-12-13',
      title: 'Toolsoverzicht AI-koppeling en btw-controle bij leveranciers',
      items: [
        { text: 'Op het scherm AI-koppeling staat voor beheerders nu een overzicht van wat een AI-app kan: per tool de soort, het vereiste recht en of hij beschikbaar is.', for: ['beheer'] },
        { text: 'Bij een leverancier kun je het btw-nummer controleren met VIES. Het resultaat, de datum en de naam die VIES kent blijven bij de leverancier staan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.64.5',
      date: '2026-12-12',
      title: 'Nieuw artikel met alle velden',
      items: [
        { text: 'Het scherm Nieuw artikel heeft nu dezelfde velden als het bewerkscherm: omschrijving, EAN, gewicht, inkoop-, verkoop- en zakelijke prijs en notities. Leveranciers, verpakkingen en subartikelen volgen na het opslaan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.64.4',
      date: '2026-12-12',
      title: 'Leveranciersblok met productnaam, notitie en inkoopverpakkingen',
      items: [
        { text: 'Het blok Leveranciers bij een artikel heeft per leverancier de productnaam bij de fabrikant en een notitie voor de fabrikant.', for: ['voorraad'] },
        { text: 'Levert een fabrikant hetzelfde product in meer verpakkingen (zak, doos), voeg ze toe met + Inkoopverpakking, met inhoud, artikelnummer en prijs per verpakking.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.64.3',
      date: '2026-12-12',
      title: 'Artikelen in bulk bewerken en tellijst downloaden',
      items: [
        { text: 'In de artikellijst kies je meerdere artikelen en archiveer je ze, haalt ze uit het archief of wijzigt categorie, eenheid en voorraadbeheer in één keer.', for: ['voorraad'] },
        { text: 'Bij Telling importeren download je een Excel-tellijst per categorie met de kolommen om in te vullen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.64.2',
      date: '2026-12-12',
      title: 'Contactpagina in de webshop',
      items: [
        { text: 'De webshop heeft een contactpagina (`/contact/`) met een navy balk om direct te bellen of te mailen en een formulier eronder. Het bericht komt als mail binnen op het bedrijfsadres; met Beantwoorden reageer je direct aan de klant. De link Contact in de voet gaat nu naar deze pagina.' },
        { text: 'Het formulier is beschermd tegen spam: een onzichtbaar lokveld, een minimale invultijd, een limiet per bezoeker en (als hij aan staat) de onzichtbare captcha. Er wordt niets bewaard.' },
      ],
    },
    {
      version: '1.64.1',
      date: '2026-12-12',
      title: 'Artikelscherm: blokken inklapbaar en categorie aanmaken',
      items: [
        { text: 'Op het artikelscherm klapt elk blok los open en dicht en staat standaard dicht; het blok Afbeelding en PDF\'s staat bovenaan.', for: ['voorraad'] },
        { text: 'Vanaf het artikelscherm en het venster Nieuw artikel maak je direct een nieuwe hoofd-, tweede of derde categorie aan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.64.0',
      date: '2026-12-12',
      title: 'Leveranciersblok met productnaam, notitie en inkoopverpakkingen',
      items: [
        { text: 'Het blok Leveranciers bij een artikel past nu op het scherm zonder schuifbalk. Per leverancier staat er een tweede regel met de productnaam bij de fabrikant, Bestellen per en een notitie voor de fabrikant.', for: ['voorraad'] },
        { text: 'Levert een fabrikant hetzelfde product in meer verpakkingen (zak, doos), voeg ze toe met + Inkoopverpakking. Het bestelvoorstel kiest dan de goedkoopste combinatie, bijvoorbeeld 60 stuks = 1 doos van 40 + 2 zakken van 10, als aparte regels op de inkooporder.', for: ['voorraad'] },
        { text: 'De inkooporder (PDF en mail) toont de productnaam en notitie voor de fabrikant en komt in het Engels (of Duits) bij een leverancier die dat als taal heeft of buiten Nederland zit, met vertaalde eenheden zoals st. = pcs en doos = box.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.63.8',
      date: '2026-12-12',
      title: 'Duidelijke melding bij een mislukte offerteaanvraag',
      items: [
        { text: 'Lukt een offerteaanvraag vanuit de winkelwagen niet, dan ziet de klant nu een duidelijke melding op de winkelwagen (komt niet in aanmerking, daglimiet bereikt of tijdelijke fout) in plaats van een stille terugkeer.' },
      ],
    },
    {
      version: '1.63.7',
      date: '2026-12-12',
      title: 'Alle blokken op het artikelscherm inklapbaar',
      items: [
        { text: 'Op het artikelscherm en bij een nieuw artikel zijn alle blokken los van elkaar in- en uit te klappen met het pijltje bij de kop. Bij het openen staat alles dicht; een blok met een foutmelding klapt vanzelf open.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.63.6',
      date: '2026-12-12',
      title: 'Meldingen, installatiedossier en seizoensherinneringen in de nieuwe versie',
      items: [
        { text: 'In de nieuwe versie betaalt een klant een open factuur direct online vanuit Mijn portaal.', for: ['portaal'] },
        { text: 'Klanten melden een storing, vragen onderhoud aan of stellen een vraag in Mijn portaal, met foto\'s. Ze zien per adres hun installatiedossier.', for: ['portaal'] },
        { text: 'Onder Werk > Meldingen behandel je de meldingen: status, antwoord aan de klant, interne notitie en met één knop een werkorder met de foto\'s.', for: ['werkorders'] },
        { text: 'Seizoensherinneringen (voorjaar en najaar) stel je in onder Meldingen > Seizoensherinneringen; klanten kunnen de mails in Mijn portaal uitzetten.', for: ['beheer'] },
      ],
    },
    {
      version: '1.63.5',
      date: '2026-12-12',
      title: 'Oorzaak van een mislukte proefverversing zichtbaar',
      items: [
        { text: 'Mislukt het verversen van de proefomgeving, dan toont Beheer > Systeem > Updates de oorzaak en de laatste logregels. Wachtwoorden en sleutels staan daar niet in.', for: ['beheer'] },
      ],
    },
    {
      version: '1.63.4',
      date: '2026-12-12',
      title: 'Facturen online betalen en automatische betalingsherinneringen in de nieuwe versie',
      items: [
        { text: 'In de nieuwe versie staat in de factuurmail een betaallink: de klant betaalt direct online en de factuur gaat vanzelf op betaald.', for: ['facturen'] },
        { text: 'Betalingsherinneringen en aanmaningen gaan vanzelf uit als een factuur na de vervaldatum open staat. Dagen, onderwerp en tekst stel je in onder Facturen > Instellingen. Op de factuur zie je welke herinneringen en online betalingen er waren.', for: ['facturen'] },
      ],
    },
    {
      version: '1.63.3',
      date: '2026-12-12',
      title: 'Webshop: zakelijk bestellen in de API-stand',
      items: [],
    },
    {
      version: '1.63.2',
      date: '2026-12-12',
      title: 'Webshop: geen dubbele bestelling na een time-out',
      items: [],
    },
    {
      version: '1.63.1',
      date: '2026-12-12',
      title: 'Webshop: retour, factuur en account op de bestelpagina in API-stand',
      items: [],
    },
    {
      version: '1.63.0',
      date: '2026-12-12',
      title: 'Webshop: offerte aanvragen vanuit de winkelwagen in de API-stand',
      items: [],
    },
    {
      version: '1.62.9',
      date: '2026-12-12',
      title: 'Webshop: levermethode, levertijd en dropshipping in de API-stand',
      items: [],
    },
    {
      version: '1.62.8',
      date: '2026-12-12',
      title: 'Proefomgeving van de nieuwe app verversen',
      items: [
        { text: 'In Beheer > Systeem > Updates staat de knop *Proefomgeving verversen* zodra de proefomgeving van de nieuwe app is ingericht. Hij zet een verse kopie van de gegevens in de proefomgeving en toont de voortgang.', for: ['beheer'] },
      ],
    },
    {
      version: '1.62.7',
      date: '2026-12-12',
      title: 'Nacalculatie per werkorder',
      items: [
        { text: 'Op elke werkorder zie je nu de nacalculatie: begroot tegen werkelijk (uren, materiaal, korting), de kosten, de opbrengst en de marge, ook als Excel.', for: ['nacalculatie'] },
      ],
    },
    {
      version: '1.62.6',
      date: '2026-12-12',
      title: 'Mijn portaal voor klanten',
      items: [
        { text: 'In *Mijn portaal* zie je je offertes, werkorders, facturen en plannen op één plek. Je geeft akkoord op een offerte, bevestigt een afspraak en downloadt je facturen.', for: ['portaal'] },
      ],
    },
    {
      version: '1.62.5',
      date: '2026-12-12',
      title: 'Alle instellingen uit de oude app gaan mee naar de nieuwe versie',
      items: [
        { text: 'Bij de overstap neemt de nieuwe versie vanzelf alle instellingen uit de oude app over: AI-sleutel, Mollie, DPD, bedrijfsgegevens, facturatie, documentopmaak, kleuren, webadressen en welke modules aan staan. Ook eigen rollen en alle accounts komen mee, van medewerkers en van webshopklanten. Iedereen logt in zoals voorheen: met dezelfde gebruikersnaam of hetzelfde e-mailadres, hetzelfde wachtwoord en dezelfde authenticator-app. Alleen de herstelcodes zijn nieuw. Persoonlijke voorkeuren, zoals de startpagina, gaan ook mee.', for: ['beheer'] },
      ],
    },
    {
      version: '1.62.4',
      date: '2026-12-12',
      title: 'Uren en materiaal boeken zonder verbinding',
      items: [
        { text: 'Geen bereik op de klus? Geboekte uren en materiaal wachten op de telefoon en gaan vanzelf mee zodra er weer verbinding is. Een werkorder die je eerder opende blijft leesbaar.', for: ['werkorders'] },
        { text: 'Nieuwe foto\'s zijn standaard alleen intern; vink *Klant ziet* aan om een foto met de klant te delen.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.62.3',
      date: '2026-12-12',
      title: 'Planning, afspraaklink en foto\'s in de nieuwe app',
      items: [
        { text: 'Nieuw scherm Planning: werkorders per week, dag of maand, inplannen door te slepen.', for: ['planning'] },
        { text: 'Afspraaklink: stuur de klant een link om de afspraak te bevestigen of een ander moment te vragen.', for: ['planning'] },
        { text: 'Foto\'s bij een werkorder (voor, tijdens, na) en een blok Vandaag op de startpagina.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.62.2',
      date: '2026-12-12',
      title: 'Offerte maken uit een beregeningsplan',
      items: [
        { text: 'In de Beregeningsplanner maakt de knop *Offerte maken van dit plan* weer meteen een concept-offerte: materiaal uit de stuklijst met jullie prijzen, arbeid en voorrijkosten. De offerte opent direct.', for: ['offertes'] },
        { text: 'Via de AI-koppeling kun je een plan weer laten omzetten naar een concept-offerte of een werkorder.', for: ['offertes'] },
      ],
    },
    {
      version: '1.62.1',
      date: '2026-12-12',
      title: 'Werkorder vanzelf klaar bij akkoord',
      items: [
        { text: 'Zodra een offerte akkoord is, staat er vanzelf een werkorder klaar om in te plannen. Uit te zetten bij Modules (*Werkorder automatisch klaarzetten bij akkoord*).', for: ['werkorders'] },
      ],
    },
    {
      version: '1.62.0',
      date: '2026-12-12',
      title: 'Offertes in de nieuwe stack',
      items: [
        { text: 'Offertes werken na de overstap zoals je gewend bent: maken, versturen per mail, de klant accordeert online en je maakt er met één klik een factuur van. Bestaande offertes en links die klanten al hebben gaan vanzelf mee.', for: ['offertes'] },
        { text: 'Via de AI-koppeling (bijvoorbeeld Claude) kun je weer een concept-offerte laten maken.', for: ['offertes'] },
      ],
    },
    {
      version: '1.61.9',
      date: '2026-12-12',
      title: 'Planner terug naar de webshop in de nieuwe versie',
      items: [
        { text: 'In de nieuwe versie staat in de planner weer de link terug naar de webshop en de knop *Alles in winkelwagen* onder de stuklijst, als de webshop aan staat.', for: ['plannen'] },
      ],
    },
    {
      version: '1.61.8',
      date: '2026-12-12',
      title: 'Plan herkennen en tekening indienen in de nieuwe versie',
      items: [
        { text: 'In de nieuwe versie leest de planner een tuintekening ook weer met AI, met de eigen AI-sleutel van de organisatie. Dezelfde tekening een tweede keer kost niets.', for: ['plannen'] },
        { text: 'Klanten kunnen in de nieuwe versie een tekening indienen zonder account, als je dat aanzet onder Beheer > Modules. Je krijgt een mail en het plan staat klaar ter controle.', for: ['beheer'] },
      ],
    },
    {
      version: '1.61.7',
      date: '2026-12-12',
      title: 'AI-koppeling boekt geen dubbele uren meer bij een herhaalde vraag',
      items: [],
    },
    {
      version: '1.61.6',
      date: '2026-12-12',
      title: 'Werkorders, uren en materiaal in de nieuwe versie',
      items: [
        { text: 'In de nieuwe versie staan werkorders, uren boeken, materiaal boeken en de urenstaat (Excel). Bestaande werkorders en geboekte uren gaan bij de overstap vanzelf mee.', for: ['werkorders'] },
        { text: 'De AI-koppeling kan weer een concept-werkorder maken, uren en materiaal boeken en de urenstaat als Excel geven.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.61.5',
      date: '2026-12-12',
      title: 'Beregeningsplanner in de nieuwe versie',
      items: [
        { text: 'De beregeningsplanner draait in de nieuwe versie op de nieuwe server. Hij werkt en ziet eruit zoals je gewend bent; plannen, je eigen artikelen en prijzen komen uit de nieuwe versie.', for: ['plannen'] },
      ],
    },
    {
      version: '1.61.4',
      date: '2026-12-12',
      title: 'Plannenoverzicht en sproeierbeheer in de nieuwe versie',
      items: [
        { text: 'In de nieuwe versie staan de beregeningsplannen in een eigen overzicht: zoeken, filteren op status, details met de tijdlijn, goedkeuren en exporteren naar Excel.', for: ['plannen'] },
        { text: 'Beheer > Sproeiers staat in de nieuwe versie: de sproeierbibliotheek als Excel downloaden, aanpassen en weer inlezen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.61.3',
      date: '2026-12-12',
      title: 'Webshop kan op de nieuwe API draaien',
      items: [],
    },
    {
      version: '1.61.2',
      date: '2026-12-12',
      title: 'Beregeningsplannen via de AI-koppeling in de nieuwe stack',
      items: [
        { text: 'In de nieuwe versie maakt de AI-koppeling (bijvoorbeeld Claude) weer een beregeningsplan uit een tekening en vat hij een bestaand plan samen. Bestaande plannen en de eigen sproeiers gaan bij de overstap vanzelf mee.', for: ['plannen'] },
      ],
    },
    {
      version: '1.61.1',
      date: '2026-12-12',
      title: 'AI-koppeling (MCP-server) in de nieuwe stack',
      items: [
        { text: 'De AI-koppeling (bijvoorbeeld Claude) werkt na de overstap gewoon door: bestaande koppelingen gaan vanzelf mee. Klanten zoeken en aanmaken, artikelen en prijzen opzoeken, openstaande facturen en Excel-rapporten werken meteen; offertes, werkorders, uren en de planner via de AI volgen later.', for: ['beheer'] },
      ],
    },
    {
      version: '1.61.0',
      date: '2026-12-12',
      title: 'Creditfactuur bij een afgeronde retour',
      items: [
        { text: 'Rondt u in de nieuwe app een webshopretour af, dan komt er vanzelf een creditfactuur voor de teruggestuurde artikelen. Stuurt een particuliere klant alles terug, dan staan de verzendkosten er ook op.', for: ['facturen'] },
      ],
    },
    {
      version: '1.60.9',
      date: '2026-12-12',
      title: 'Visma-koppeling in de nieuwe app',
      items: [
        { text: 'De koppeling met Visma eAccounting staat in de nieuwe app onder Beheer > Koppelingen > Visma: verbinden, artikel per omzetcategorie kiezen, facturen doorsturen en het logboek bekijken.', for: ['facturen'] },
      ],
    },
    {
      version: '1.60.8',
      date: '2026-12-12',
      title: 'Nieuwe stack: begrensde uitgang naar internet',
      items: [],
    },
    {
      version: '1.60.7',
      date: '2026-12-12',
      title: 'Facturen in de nieuwe app',
      items: [
        { text: 'Facturen maken, definitief maken, crediteren, als betaald markeren, als PDF bekijken en mailen kan nu ook in de nieuwe app.', for: ['facturen'] },
        { text: 'Een betaalde webshopbestelling krijgt in de nieuwe app vanzelf een factuur.', for: ['facturen'] },
      ],
    },
    {
      version: '1.60.6',
      date: '2026-12-12',
      title: 'Scherm Overname oude app in Beheer',
      items: [
        { text: 'Onder Beheer > Systeem staat nu "Overname oude app": per onderdeel zie je of het is overgenomen, wanneer en hoeveel, en of een poging mislukte.', for: ['beheer'] },
      ],
    },
    {
      version: '1.60.5',
      date: '2026-12-12',
      title: 'Retouren, terugbetalen en verzendmail in de nieuwe app',
      items: [
        { text: 'De nieuwe app kan retouren van webshopbestellingen afhandelen en online betalingen via Mollie terugbetalen.', for: ['beheer'] },
        { text: 'Klanten krijgen per zending een verzendmail met de track & trace-link.' },
      ],
    },
    {
      version: '1.60.4',
      date: '2026-12-12',
      title: 'Eerste-start-overname uit de oude app compleet',
      items: [
        { text: 'Klanten en artikelen komen bij de overstap ook vanzelf mee uit de oude app, in vaste volgorde, en de voortgang per stap is op te vragen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.60.3',
      date: '2026-12-12',
      title: 'Webshop-API levert foto\'s en PDF\'s',
      items: [],
    },
    {
      version: '1.60.2',
      date: '2026-12-12',
      title: 'Inkoop en voorraad overnemen uit de oude app',
      items: [
        { text: 'Bij de overstap naar de nieuwe app komen de voorraadstanden, minimumvoorraad, locaties, inkooporders en prijslijsten vanzelf mee uit de oude app.', for: ['beheer'] },
      ],
    },
    {
      version: '1.60.1',
      date: '2026-12-12',
      title: 'Klantaccounts en bevestigingsmails op de nieuwe webshop-API',
      items: [
        { text: 'De nieuwe app kan klantaccounts van de webshop aan: inloggen, registreren, wachtwoord vergeten en e-mail bevestigen. Klanten krijgen een bevestigingsmail van hun bestelling.', for: ['beheer'] },
      ],
    },
    {
      version: '1.60.0',
      date: '2026-12-12',
      title: 'Mailinstellingen in de nieuwe app en overnemen uit de oude',
      items: [
        { text: 'In de nieuwe app staan de gegevens van de mail (Microsoft Graph) bij Instellingen, met een knop om een testmail naar jezelf te sturen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.59.9',
      date: '2026-12-12',
      title: 'Inkoop in de nieuwe app',
      items: [
        { text: 'In de nieuwe app staan nu Inkooporders en het Bestelvoorstel. Ontvangen en het bestelvoorstel werken zodra de voorraad ook is overgezet.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.59.8',
      date: '2026-12-12',
      title: 'Orderpick en DPD-labels in de nieuwe app',
      items: [
        { text: 'Nieuw scherm Orderpick in de nieuwe app: bestellingen picken met scanner of camera, ook op de telefoon, met pakbon en DPD-label per zending.', for: ['orderpick'] },
        { text: 'De DPD-koppeling voor verzendlabels staat in de nieuwe app onder Beheer > Koppelingen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.59.7',
      date: '2026-12-12',
      title: 'Mailinstellingen in de nieuwe app en overnemen uit de oude',
      items: [
        { text: 'In de nieuwe app staan de gegevens van de mail (Microsoft Graph) bij Instellingen, met een knop om een testmail naar jezelf te sturen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.59.6',
      date: '2026-12-12',
      title: 'Mollie-sleutel en webadres van de webshop in de instellingen',
      items: [
        { text: 'In de nieuwe app staan het webadres van de webshop en de Mollie-sleutel bij Instellingen; daarmee werkt online betalen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.59.5',
      date: '2026-12-12',
      title: 'Voorraad reserveren voor webshopbestellingen',
      items: [
        { text: 'Een webshopbestelling houdt nu de voorraad vast; bij annuleren of een verlopen betaling komt die weer vrij.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.59.4',
      date: '2026-12-12',
      title: 'Telstaat, telformulier en telrapport',
      items: [
        { text: 'Bij een telling kun je nu de telstaat en het blanco telformulier als PDF downloaden en het telrapport als Excel-bestand.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.59.3',
      date: '2026-12-12',
      title: 'Webshopbestellingen in de nieuwe app',
      items: [
        { text: 'De nieuwe app kan webshopbestellingen aannemen en online betalingen via Mollie controleren.', for: ['beheer'] },
        { text: 'Nieuw scherm Bestellingen in de nieuwe app: zoeken, bekijken en een onbetaalde bestelling annuleren.', for: ['beheer'] },
      ],
    },
    {
      version: '1.59.2',
      date: '2026-12-12',
      title: 'Artikelen in en uit Excel, afbeelding en PDF\'s per artikel',
      items: [
        { text: 'Nieuwe pagina Import en export onder Artikelen: alle artikelen naar Excel, een importsjabloon en artikelen inlezen met eerst een controle.', for: ['voorraad'] },
        { text: 'Op een artikel kun je een afbeelding en PDF\'s zetten; een PDF kun je tonen op de productpagina.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.59.1',
      date: '2026-12-12',
      title: 'Voorraad en telling in de nieuwe app',
      items: [
        { text: 'Voorraad heeft een eigen scherm met KPI\'s: op voorraad, onder minimum, tekort en waarde.', for: ['voorraad'] },
        { text: 'Mutaties en reserveringen zie je per artikel en in een eigen lijst.', for: ['voorraad'] },
        { text: 'Een voorraadtelling start, tel en sluit je af in de nieuwe app; tellers zien geen verwacht aantal.', for: ['voorraad'] },
        { text: 'Bij Artikelen kies je onder Toon nu ook *Met voorraad* en *Onder minimum*.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.59.0',
      date: '2026-12-12',
      title: 'Webshopprijzen in de nieuwe app',
      items: [
        { text: 'De nieuwe app rekent de webshopprijzen voor particulieren, zakelijke klanten en groothandel op één plek.', for: ['beheer'] },
      ],
    },
    {
      version: '1.58.9',
      date: '2026-12-12',
      title: 'Klanten in de nieuwe app compleet',
      items: [
        { text: 'Klanten kies je nu per stuk of per pagina en archiveer je in één keer.', for: ['klanten'] },
        { text: 'Klanten importeer je uit een Excel-bestand: eerst een controle, dan pas opslaan.', for: ['klanten'] },
        { text: 'Een adres zoek je op met postcode en huisnummer; het wordt bewaard zoals het BAG het schrijft.', for: ['klanten'] },
        { text: 'Op de klantkaart exporteer je alle gegevens van een klant, en wist een beheerder ze op verzoek.', for: ['klanten'] },
      ],
    },
    {
      version: '1.58.8',
      date: '2026-12-12',
      title: 'Prijzen in de webshop incl. of excl. btw',
      items: [
        { text: 'Bovenin de webshop staat een schakelaar *Incl. btw | Excl. btw*. Alle prijzen (productkaarten, productpagina met keuzelijsten, aanbiedingen, winkelwagenregels) wisselen mee en de keuze wordt onthouden. Standaard ziet iedereen prijzen incl. btw; een zakelijke klant ziet standaard excl. btw. Het te betalen bedrag verandert nooit.' },
      ],
    },
    {
      version: '1.58.7',
      date: '2026-12-12',
      title: 'Artikelen in bulk bewerken',
      items: [
        { text: 'Op Alle artikelen kun je nu filteren op leverancier en, na het aanvinken van artikelen, op *Bulk bewerken* klikken. Je kiest per veld "Geen verandering", "Wijzig naar", "Verhoog met" of "Verlaag met" (in euro of procenten) voor verkoopprijs, inkoopprijs en factor, en daarnaast voor aanbieding, afbeelding, eenheid, merk, categorie, voorraadstatus en archiveren. Eerst zie je per artikel de prijs nu en na de wijziging, met een waarschuwing voor artikelen met een afwijkende factor; pas daarna wordt er iets opgeslagen. Een inkoopprijsverhoging in procenten kan per een gekozen datum ingaan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.58.6',
      date: '2026-12-12',
      title: 'Voorraadtelling via Excel',
      items: [
        { text: 'Voorraadtelling via Excel: de voorraad-export bevat nu de kolommen Geteld aantal, Inkoopdatum en Opmerking telling. Vul ze in (samen met de Inkoopprijs), importeer het bestand met de knop Telling importeren (Excel) en controleer eerst de voorvertoning. Staat een artikel op meer regels, dan wordt elke regel een eigen voorraadlaag met eigen inkoopprijs. Op Alle artikelen kun je ook filteren op Alleen met voorraad.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.58.5',
      date: '2026-12-12',
      title: 'Tijdelijke prijsaanpassing per artikel',
      items: [
        { text: 'Bij een artikel kun je nu een tijdelijke prijsaanpassing (actie of verhoging, in procenten of een bedrag) met een start- en einddatum instellen. De vaste verkoopprijs blijft ongewijzigd en de aanpassing gaat vanzelf in en uit.', for: ['voorraad'] },
        { text: 'Bij een verlaging ziet een particuliere klant in de webshop de oude prijs doorgestreept met de aanduiding "Aanbieding" en het voordeel in procenten en euro\'s. Een verhoging toont alleen de nieuwe prijs. Zakelijke klanten houden hun korting over de gewone prijs en betalen nooit meer dan de actieprijs.' },
      ],
    },
    {
      version: '1.58.4',
      date: '2026-12-12',
      title: 'Nieuwe artikelen importeren met een compact Excel-sjabloon',
      items: [
        { text: 'Op Alle artikelen staan nu de knoppen Importsjabloon downloaden en Artikelen importeren. Je vult het sjabloon met 12 kolommen in, ziet eerst een controle en slaat daarna pas op.', for: ['voorraad'] },
        { text: 'Nieuwe artikelen zijn direct bruikbaar maar blijven verborgen in de webshop. Bestaat de code al, dan wordt alleen de inkoopprijs bijgewerkt. Regels met een fout (met rijnummer en reden) kun je als Excel downloaden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.58.3',
      date: '2026-12-12',
      title: 'Webshop toont variantnaam en zet voorraadlabel bij de prijs',
      items: [
        { text: 'De productpagina toont de volledige naam van de gekozen uitvoering of verpakking als titel, in het kruimelpad en in het tabblad.' },
        { text: 'Het voorraadlabel staat in de webshop niet meer over de productfoto, maar tussen de keuzelijst en de prijs, met vaste ruimte zodat kaarten niet verspringen.' },
      ],
    },
    {
      version: '1.58.2',
      date: '2026-12-12',
      title: 'Btw-nummer controleren via VIES',
      items: [
        { text: 'Bij een klant of leverancier controleer je het btw-nummer met één knop bij VIES. Is het geldig, dan vult het systeem een lege naam en een leeg adres in en zie je wat VIES anders noemt, voordat je opslaat. De uitslag en de datum staan bij de relatie.', for: ['klanten', 'voorraad'] },
        { text: 'In de webshop kunnen ingelogde klanten bij het afrekenen een btw-nummer invullen. Het nummer wordt gecontroleerd en vult de bedrijfsnaam en het adres vooraf in; de bestelling blijft met 21% btw. Lukt de controle niet, dan markeert het beheer de bestelling met "btw-nummer nog controleren".' },
      ],
    },
    {
      version: '1.58.1',
      date: '2026-12-12',
      title: 'Derde categorie onder een tweede categorie',
      items: [
        { text: 'Categorieën hebben nu een optioneel derde niveau: onder een tweede categorie maak je een derde categorie aan (Artikelen > Categorieën), en bij een artikel kies je optioneel een derde categorie. Meer dan drie niveaus kan niet.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.58.0',
      date: '2026-12-12',
      title: 'Prijslijst van de leverancier inlezen met korting en ingangsdatum',
      items: [
        { text: 'Bij Leveranciers vind je de knop *Prijslijst importeren*: kies een Excel-bestand, wijs de kolommen aan (de keuze wordt onthouden), vul de ingangsdatum in en controleer wat er verandert vóór je iets doorvoert. De inkoopprijs is bruto min de inkoopkorting; de verkoopprijs volgt via de prijsfactor.', for: ['voorraad'] },
        { text: 'Een leverancier heeft nu een standaard inkoopkorting met een notitie, en uitzonderingen per categorie of per artikel.', for: ['voorraad'] },
        { text: 'Het controleoverzicht toont per regel de oude en nieuwe inkoop- en verkoopprijs, apart de artikelen die met de hand zijn aangepast sinds de vorige import, onbekende codes (overslaan, koppelen of nieuw artikel, nooit automatisch) en vervallen artikelen (optioneel archiveren).', for: ['voorraad'] },
      ],
    },
    {
      version: '1.57.6',
      date: '2026-12-12',
      title: 'Elke verpakking heeft een eigen pagina in de webshop',
      items: [
        { text: 'Een verpakking (bijvoorbeeld Doos 12 st) heeft nu een eigen link in de webshop. Handig om te delen en voor zoekmachines. Kies je een verpakking in de keuzelijst, dan ga je naar die link.', for: ['beheer'] },
      ],
    },
    {
      version: '1.57.5',
      date: '2026-12-11',
      title: 'Bestelling bij de leverancier vanuit een klantorder',
      items: [
        { text: 'Bij een artikel staat nu het vinkje "Laten leveren door leverancier" (blok Leveranciers). Een klantorder met zo\'n artikel zet automatisch een concept-bestelling klaar bij de voorkeursleverancier, één per leverancier. Er wordt niets verstuurd zonder jouw goedkeuring.', for: ['voorraad'] },
        { text: 'In de geopende bestelling staat het blok "Bestelling bij leverancier": het concept aanpassen (aantallen, regels weghalen, opmerking), het afleveradres kiezen (adres van de klant, ons magazijn of een ander adres zoals een doorstuurpartij) en "Goedkeuren en versturen". De leverancier krijgt een e-mail met PDF, wij een kopie. Met de knop "Bestelling naar leverancier" maak je het concept aan als het er nog niet is. Het tabblad Backorders toont alle bestellingen bij leveranciers met status Concept, Verstuurd of Track & trace ontvangen.', for: ['beheer'] },
        { text: 'De volgcode van de leverancier sla je op bij de leveranciersbestelling. Gaat de levering naar de klant, dan krijgt de klant daarna automatisch een e-mail met de track & trace. Het veld bij de eigen verzending heet nu algemeen "Volgcode".', for: ['beheer'] },
      ],
    },
    {
      version: '1.57.4',
      date: '2026-12-11',
      title: 'Per orderregel een deel of alles in backorder zetten',
      items: [
        { text: 'In een geopende bestelling kies je per regel hoeveel er nu meegaat. Wat minder is dan besteld gaat in backorder, met een reden: onvoldoende voorraad of voorraad klopte niet. Bij "voorraad klopte niet" vul je het werkelijke aantal in en wordt de voorraad gecorrigeerd en gelogd.', for: ['beheer'] },
        { text: 'Een nalevering krijgt een eigen pakbon "Nalevering bij bestelling ..." met alleen de regels van die zending, en een backorder-historie per bestelling.', for: ['beheer'] },
        { text: 'Openstaande backorders komen bovenop het bestelvoorstel, met het ordernummer erbij.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.57.3',
      date: '2026-12-11',
      title: 'Per orderregel een deel of alles in backorder zetten',
      items: [
        { text: 'In een geopende bestelling kies je per regel hoeveel er nu meegaat. Wat minder is dan besteld gaat in backorder, met een reden: onvoldoende voorraad of voorraad klopte niet. Bij "voorraad klopte niet" vul je het werkelijke aantal in en wordt de voorraad gecorrigeerd en gelogd.', for: ['beheer'] },
        { text: 'Een nalevering krijgt een eigen pakbon "Nalevering bij bestelling ..." met alleen de regels van die zending, en een backorder-historie per bestelling.', for: ['beheer'] },
        { text: 'Openstaande backorders komen bovenop het bestelvoorstel, met het ordernummer erbij.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.57.2',
      date: '2026-12-11',
      title: 'Document inlezen bij een ontvangst',
      items: [
        { text: 'Bij Inkoop > Inkooporders kun je een PDF van de leverancier (orderbevestiging, proforma of factuur) inlezen, ook door hem op het scherm neer te zetten. Leverancier, nummer, regels met aantal en prijs na korting en de vrachtkosten worden ingevuld; jij controleert en boekt zelf. Artikelen worden alleen automatisch gekoppeld op artikelnummer, code, EAN of oud nummer; een omschrijving is altijd een voorstel dat je bevestigt.', for: ['voorraad'] },
        { text: 'Het document wordt bij de ontvangstbon bewaard en is daar te openen. Komt de factuur later, dan lees je hem in op de bon: je ziet de afwijkingen in prijs en aantal en na bevestigen worden inkoopprijs en kostprijs bijgewerkt. Ook een vrachtfactuur (PDF) kun je inlezen voor het bedrag.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.57.1',
      date: '2026-12-11',
      title: 'Ontvangstbon met vracht',
      items: [
        { text: 'Goederen ontvangen zonder inkooporder kan bij Inkoop > Inkooporders met Bewaren en inboeken. Die ontvangst heet nu een ontvangstbon, met een eigen markering in de lijst. Je kunt de vracht van de zending meteen invullen; die wordt over de artikelen verdeeld.', for: ['voorraad'] },
        { text: 'Inkooporders zijn te filteren op leverancier en datum, en op alleen ontvangstbonnen. Bij een ontvangen order of bon boek je later de vrachtfactuur (ook meerdere); die vervangt het bedrag van de bon en werkt de kostprijs bij.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.57.0',
      date: '2026-12-11',
      title: 'Vracht verdeeld over de kostprijs',
      items: [
        { text: 'Nieuw tabblad Inkoop > Vracht: boek een vrachtfactuur op een of meer ontvangsten en de vracht wordt automatisch over de artikelen verdeeld, zodat de kostprijs klopt. Zonder factuur rekent het systeem met een schatting (standaard 3% van de inkoopwaarde); per artikel, artikelgroep of categorie kun je een eigen percentage of een aantal stuks per eenheid (bijv. per europallet) instellen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.56.9',
      date: '2026-12-11',
      title: 'Verpakking van verpakkingen, met voorraad en kostprijs per verpakking',
      items: [
        { text: 'Een verpakking kan nu uit een andere verpakking bestaan: een doos van 13 zakken van 100 stuks is 1300 stuks. Bij Verpakkingen kies je "Bestaat uit" en het aantal; het totaal rekent zichzelf uit (hoogstens drie niveaus).', for: ['voorraad', 'beheer'] },
        { text: 'Bij Verpakkingen zie je per verpakking de voorraad en de kostprijs (alleen ter info), en de voorraad van het artikel in verpakkingen, bijvoorbeeld 12 × Doos + 4 × Zak. Een verpakking heeft geen eigen voorraad of voorraadwaarde; verkoop van een doos boekt altijd af in stuks.', for: ['voorraad', 'beheer'] },
      ],
    },
    {
      version: '1.56.8',
      date: '2026-12-11',
      title: 'Verpakking kiezen op de productkaart, met prijs per stuk en voordeel',
      items: [
        { text: 'De code van een verpakking mag nu net zo lang zijn als een artikelcode (bijvoorbeeld ATN.PF230V13A-D12).', for: ['voorraad'] },
        { text: 'In de winkel kies je op de productkaart (categorie en zoekresultaten) direct een verpakking, zoals doos of pallet. De prijs wordt de totaalprijs van de verpakking, met eronder de prijs per stuk en het voordeel. Je ziet alleen verpakkingen die voor jouw klantgroep zijn bedoeld.' },
      ],
    },
    {
      version: '1.56.7',
      date: '2026-12-10',
      title: 'Voorraadweergave in de webshop per artikel instellen',
      items: [
        { text: 'Per artikel kies je nu wat de klant in de webshop onder de prijs ziet: automatisch, op voorraad, op voorraad met aantal, in nalevering (met levertijd in dagen), niet leverbaar of wordt samengesteld. Bestellen blijft zoals het was.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.56.6',
      date: '2026-12-10',
      title: 'Nieuwe categorie aanmaken vanaf het artikel',
      items: [
        { text: 'Op het artikelscherm (bewerken en nieuw artikel) kies je onderaan de keuzelijst Hoofdcategorie of Tweede categorie voor "+ Nieuwe…". Je typt de naam, de categorie wordt aangemaakt en meteen gekozen. Wat je al had ingevuld blijft staan.', for: ['beheer'] },
      ],
    },
    {
      version: '1.56.5',
      date: '2026-12-10',
      title: 'Leveranciers met adres, financiële gegevens en contactpersonen',
      items: [
        { text: 'Leveranciers hebben nu een eigen leverancierscode, een volledig adres, aparte e-mailadressen (algemeen en voor bestellingen), financiële gegevens, leveringscondities (productie- en transporttijd, Incoterm, franco-grens) en meerdere contactpersonen met functie.', for: ['voorraad'] },
        { text: 'Een leverancier opslaan kan alleen met naam, land, valuta en het e-mailadres voor bestellingen. Inkooporders gaan naar dat bestel-e-mailadres.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.56.4',
      date: '2026-12-10',
      title: 'Bedrijfsnaam ophalen bij het btw-nummer',
      items: [
        { text: 'Vul je bij een zakelijke klant een btw-nummer in, dan controleert het systeem het nummer bij VIES en vult de bedrijfsnaam automatisch in als die nog leeg is. Staat er al een andere naam, dan zie je de naam van VIES en kies je zelf of je die overneemt.', for: ['klanten'] },
        { text: 'Een klant die in de webshop een zakelijk account aanvraagt krijgt de naam van VIES voor als die afwijkt van wat is ingevuld, en kiest zelf welke naam gebruikt wordt.' },
      ],
    },
    {
      version: '1.56.3',
      date: '2026-12-10',
      title: 'Archiveren telt artikelgroepen niet meer mee',
      items: [
        { text: 'Bij het selecteren van artikelen tellen artikelgroepen niet meer mee in "geselecteerd" en "Archiveren". Een artikelgroep wordt alleen gearchiveerd als al zijn subartikelen gearchiveerd zijn.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.56.2',
      date: '2026-12-09',
      title: 'Webshopmenu volgt de artikelcategorie',
      items: [
        { text: 'Een artikel met een categorie staat in de webshop onder die categorie. De opmaak van het menu (volgorde, verbergen, afbeeldingen, teksten) blijft apart en wordt nooit overschreven.', for: ['voorraad', 'beheer'] },
      ],
    },
    {
      version: '1.56.1',
      date: '2026-12-09',
      title: 'Artikelen in bulk indelen in categorieën',
      items: [
        { text: 'In Alle artikelen kun je filteren op categorie, ook op "Zonder categorie". Selecteer artikelen en kies een categorie om ze in één keer in te delen.', for: ['voorraad'] },
        { text: 'De Excel-export en -import hebben de kolommen Hoofdcategorie en Tweede categorie.', for: ['voorraad'] },
        { text: 'Op het dashboard staat een taak met het aantal artikelen zonder categorie.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.56.0',
      date: '2026-12-09',
      title: 'Categorie kiezen bij een artikel',
      items: [
        { text: 'In het artikelformulier kies je nu een hoofdcategorie en een tweede categorie. Bij een nieuw artikel is dat verplicht en bij het wijzigen van een artikel ook. Subartikelen nemen de categorie van hun artikelgroep over; wijzig je die bij de artikelgroep, dan gaan alle subartikelen mee.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.9',
      date: '2026-12-09',
      title: 'Artikelcategorieën beheren',
      items: [
        { text: 'Nieuw onderdeel Artikelen > Categorieën: een eigen indeling in hoofdcategorieën en tweede categorieën. Je kunt ze toevoegen, hernoemen, verplaatsen en uitzetten, en de eerste indeling overnemen uit het webshopmenu. Artikelen worden in een volgende stap ingedeeld.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.8',
      date: '2026-12-09',
      title: 'Transportkosten bij de inkoop vastleggen',
      items: [
        { text: 'Bij een artikel kun je onder Prijzen en prijsbepaling de transportkosten van de inkoop invullen (euro per eenheid). Alleen voor intern gebruik: klanten zien het nergens. Het veld zit ook in de import en export met Excel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.7',
      date: '2026-12-09',
      title: 'Nieuw artikel opslaan betrouwbaarder',
      items: [
        { text: 'Een nieuw artikel opslaan wacht nu altijd op de lijst met webshopcategorieën, zodat een artikel niet per ongeluk zonder categorie live gaat.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.6',
      date: '2026-12-09',
      title: 'Verzendlabels van DPD in de orderpick-app',
      items: [
        { text: 'Bij een DPD-zending maakt de orderpick-app nu het verzendlabel: de picker tikt op de knop voor het label, drukt het af en de volgcode komt bij de bestelling en in de verzendmail. De inloggegevens van DPD vul je in bij Beheer > Koppelingen > DPD verzendlabels. De koppeling staat eerst in testmodus.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.55.5',
      date: '2026-12-09',
      title: 'Nieuw artikel met alle velden in één keer',
      items: [
        { text: 'Bij "+ Artikel" vul je nu alles in één keer in: ook de webshopgegevens (categorie, titel, omschrijving, specificaties, levermethodes en levertijd), de afbeelding en de PDF\'s. Na het opslaan blijf je in het scherm van het artikel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.4',
      date: '2026-12-09',
      title: 'Blokken in het artikelscherm inklapbaar',
      items: [
        { text: 'In het artikelscherm klap je de blokken Producttekst, PDF\'s van de leverancier en Subartikelen open en dicht met een klik op de kop. De kop toont een korte samenvatting. Een leeg blok staat open, de rest is standaard ingeklapt en je keuze wordt onthouden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.3',
      date: '2026-12-09',
      title: 'Opmaak in de webshoptekst van een artikel',
      items: [
        { text: 'De omschrijving in de webshop heeft knoppen voor vet, kop en opsomming en een voorbeeld. Regels met * of - zijn nu ook lijstpunten.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.2',
      date: '2026-12-09',
      title: 'Visma-instellingen staan nu in Beheer',
      items: [
        { text: 'De instellingen van Visma eAccounting (verbinden, app-gegevens, artikel per omzetcategorie, automatisch doorsturen, pauzeren) staan nu in Beheer > Koppelingen > Visma eAccounting. Doorsturen en het logboek blijven bij Facturen > Visma.', for: ['beheer'] },
      ],
    },
    {
      version: '1.55.1',
      date: '2026-12-09',
      title: 'Afbeelding staat nu bovenaan het artikelscherm',
      items: [
        { text: 'Bij een artikel staat het blok Afbeelding nu in de rechterkolom onder Prijzen en prijsbepaling, zodat je de afbeelding ziet en wijzigt zonder te scrollen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.55.0',
      date: '2026-12-09',
      title: 'Eerste cel selecteert de rij',
      items: [
        { text: 'In elke tabel met selectievakjes zet een klik in de eerste cel (naast het vakje) de rij aan of uit, zonder de rij te openen.' },
        { text: 'In Artikelen selecteert het vinkje van een artikelgroep al zijn subartikelen (ook ingeklapt); een deel gekozen geeft een halfvol vinkje.' },
      ],
    },
    {
      version: '1.54.9',
      date: '2026-12-09',
      title: 'AI-koppeling blijft verbonden',
      items: [
        { text: 'De AI-koppeling (MCP) blijft verbonden zolang je hem gebruikt: opnieuw koppelen is pas nodig na een half jaar zonder gebruik, of als je hem zelf intrekt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.54.8',
      date: '2026-12-09',
      title: 'Overzicht van AI-tools in Beheer',
      items: [
        { text: 'Beheer > Instellingen > AI-koppeling toont nu alle tools die de AI mag gebruiken, met per tool wat hij doet, of hij alleen leest of ook iets aanmaakt, en welk recht nodig is.', for: ['beheer'] },
      ],
    },
    {
      version: '1.54.7',
      date: '2026-12-09',
      title: 'Openstaande webshopbestellingen opvragen via de AI-koppeling',
      items: [
        { text: 'Via de AI-koppeling kun je nu een overzicht van de openstaande webshopbestellingen opvragen, met nummer, klant, datum, bedrag en status. Filteren op status kan ook.', for: ['beheer'] },
      ],
    },
    {
      version: '1.54.6',
      date: '2026-12-09',
      title: 'Artikelgroep: opties in plaats van kenmerken, geen samenvoegknop meer',
      items: [
        { text: 'Op een artikelgroep heten de kenmerken nu opties (Diameter, Draad) en is de knop Samenvoeging ongedaan maken weg.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.54.5',
      date: '2026-12-07',
      title: 'Subartikelen en webshopcategorie',
      items: [
        { text: 'Een artikel openen werkt weer volledig: de artikelgroep toont zijn subartikelen (klein naar groot) en je kunt er met één veld een subartikel bijzetten.', for: ['voorraad'] },
        { text: 'Maten van subartikelen staan met een ×-teken ertussen, bijvoorbeeld 50 × 25 × 50 mm, en de naam van de artikelgroep houdt geen losse "x x" meer over. Bestaande namen en maten zijn aangepast; artikelcodes blijven gelijk.', for: ['voorraad'] },
        { text: 'Bij een nieuw artikel kies je de webshopcategorie (met een voorstel uit de naam). Zonder categorie kwam een artikel onder Overig in de webshop.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.54.4',
      date: '2026-12-01',
      title: 'Uitgaande mail gaat niet meer verloren bij een tijdelijke storing',
      items: [
        { text: 'Bestelbevestigingen, verzendmails, betalingsherinneringen en seizoensherinneringen worden bij een tijdelijke mailstoring bewaard en automatisch opnieuw geprobeerd. Lukt het uiteindelijk niet, dan krijgt de beheerder een melding in Bewaking.' },
      ],
    },
    {
      version: '1.54.3',
      date: '2026-12-01',
      title: 'Codescan-melding in de lastmeting opgelost',
      items: [],
    },
    {
      version: '1.54.2',
      date: '2026-12-01',
      title: 'Bedragen worden overal op dezelfde manier afgerond',
      items: [
        { text: 'Bedragen op offertes en facturen worden overal op dezelfde manier afgerond (half cent van nul af). Een creditfactuur is daardoor precies het spiegelbeeld van de factuur.' },
      ],
    },
    {
      version: '1.54.1',
      date: '2026-12-01',
      title: 'Omgevingsvariabelen worden bij het opstarten gecontroleerd',
      items: [],
    },
    {
      version: '1.54.0',
      date: '2026-12-01',
      title: 'Kwaliteitspoorten voor modulegrenzen en toegankelijkheid',
      items: [],
    },
    {
      version: '1.53.9',
      date: '2026-12-01',
      title: 'Zware lijsten sneller en in porties',
      items: [
        { text: 'Het overzicht van backorders, de lijst Te picken en de orderpick-app laden sneller bij veel bestellingen.', for: ['orderpick'] },
        { text: 'Beheer > Gebruikers en het mutatielogboek van Artikelen laden in porties met *Meer laden*; de Excel-export van mutaties bevat nog steeds alles.', for: ['beheer', 'voorraad'] },
      ],
    },
    {
      version: '1.53.8',
      date: '2026-12-01',
      title: 'Zware lijsten blokkeren de server niet meer',
      items: [
        { text: 'Grote lijsten in Beheer (voorraad, bestellingen, gebruikers, auditlog, artikelkeuze, bestelvoorstel, mutaties) laden vlotter en houden de rest van de app snel, ook als er veel gegevens zijn.' },
      ],
    },
    {
      version: '1.53.7',
      date: '2026-11-30',
      title: 'WAL-archivering inrichten werkt weer',
      items: [
        { text: 'De inrichting van de WAL-archivering (servertaak 024) liep vast op één databaseopdracht; dat is verholpen.' },
      ],
    },
    {
      version: '1.53.6',
      date: '2026-11-30',
      title: 'Herstel tot op een moment (WAL-archivering)',
      items: [
        { text: 'De database wordt nu continu gearchiveerd: bij een ernstige fout is herstel tot op ongeveer 5 minuten nauwkeurig mogelijk in plaats van tot de nachtelijke back-up. De bewaking meldt als dat niet goed gaat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.53.5',
      date: '2026-11-30',
      title: 'Dashboard laadt sneller',
      items: [
        { text: 'Het beheerdersdashboard (kengetallen en openstaande taken) laadt vloeiender, ook als er veel tegelijk gebeurt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.53.4',
      date: '2026-11-30',
      title: 'Uitrolvenster en proefrun van migraties',
      items: [
        { text: 'In Beheer > Systeem > Updates stel je een uitrolvenster in (bijvoorbeeld \'s nachts): nieuwe versies worden dan alleen binnen die uren automatisch geïnstalleerd. Nu updaten werkt altijd meteen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.53.3',
      date: '2026-11-30',
      title: 'Typecontrole voor server.js en store.js',
      items: [
        { text: 'Een verborgen fout in het uurlijkse onderhoud is hersteld: tijdelijke schema\'s van afgebroken back-ups en terugzettests werden nooit opgeruimd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.53.2',
      date: '2026-11-30',
      title: 'Typecontrole voor de API-routes',
      items: [],
    },
    {
      version: '1.53.1',
      date: '2026-11-30',
      title: 'Doelgroeptags in het nieuws rechtgezet',
      items: [],
    },
    {
      version: '1.53.0',
      date: '2026-11-30',
      title: 'Typecontrole in kleine stappen',
      items: [],
    },
    {
      version: '1.52.9',
      date: '2026-11-30',
      title: 'Terugzetten waarschuwt voor niet nagespeelde migraties, uitbesteden kiest de aanvrager',
      items: [
        { text: 'Bij het uitbesteden van een open aanbod krijgt de aanvrager zelf de werkorder, ook als er in zijn organisatie meer accounts met dezelfde naam zijn.', for: ['beheer'] },
      ],
    },
    {
      version: '1.52.8',
      date: '2026-11-30',
      title: 'Artikelcodes en concept afgedwongen, updates ook zonder draaiende app',
      items: [
        { text: 'Een artikel met een gekozen soort krijgt alleen nog een code die met merk en soort begint; een afwijkende code wordt geweigerd met een duidelijke melding.', for: ['voorraad'] },
        { text: 'Artikelen uit een Excel-import komen als concept binnen en zijn dus niet meteen zichtbaar in de webshop.', for: ['voorraad'] },
        { text: 'Bewaking waarschuwt als de vertrouwde proxy op de server niet is ingesteld.', for: ['beheer'] },
        { text: 'Servertaak 022: een update rolt ook uit als de huidige versie niet meer start (de back-up vooraf gebruikt dan een eenmalige container).', for: ['beheer'] },
      ],
    },
    {
      version: '1.52.7',
      date: '2026-11-30',
      title: 'Grote imports in porties, back-ups alleen door hoofdbeheerder, extra indexen',
      items: [
        { text: 'Een grote Excel-import van artikelen of een leveranciersprijslijst verwerkt de regels in porties, zodat de webshop, de orderpick-app en betalingen tijdens de import gewoon blijven werken.', for: ['voorraad'] },
        { text: 'De bewaartermijn van de back-ups kan alleen nog een hoofdbeheerder wijzigen, en een bewaartermijn van 0 (back-ups uit) geeft nu een waarschuwing in Bewaking.', for: ['beheer'] },
      ],
    },
    {
      version: '1.52.6',
      date: '2026-11-30',
      title: 'Artikelscherm, terugzetten van artikelen en openbare tekeningen',
      items: [
        { text: 'Een voorraadmutatie of inkoopprijs op het artikelscherm kan niet meer dubbel geboekt worden door twee keer te klikken, en wat je in het bewerkformulier typt blijft staan als je daarna een mutatie boekt.', for: ['voorraad'] },
        { text: 'Een artikel dat uit een back-up wordt teruggezet krijgt zijn oude nummers en PDF\'s weer terug.', for: ['voorraad'] },
        { text: 'Een openbaar ingediende tekening waar al mee gewerkt is (bewerkt, of er is een offerte verstuurd) wordt niet meer na 60 dagen opgeruimd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.52.5',
      date: '2026-11-30',
      title: 'Afspraakmail in de documenttaal van de klant',
      items: [
        { text: 'De afspraakmail aan een klant met documenttaal Engels krijgt nu een Engelse knoptekst, en een Engels standaardonderwerp als het onderwerp leeg is (via de API). De voorgestelde tekst in het verstuurvenster blijft voorlopig Nederlands en kun je zelf aanpassen.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.52.4',
      date: '2026-11-30',
      title: 'Alles selecteren pakt alleen wat in beeld is',
      items: [
        { text: 'Het vinkje bovenaan een lijst kiest nu alleen de regels die op de huidige pagina staan, zodat archiveren, AI-teksten schrijven of pakbonnen afdrukken niet per ongeluk ook verborgen regels op andere pagina\'s raken.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.52.3',
      date: '2026-11-30',
      title: 'Inloggen bij een andere organisatie in dezelfde browser',
      items: [
        { text: 'Wie al is ingelogd bij de ene organisatie kan in dezelfde browser weer inloggen bij een andere, en een klantlink (offerte of afspraak) werkt gewoon, ook als er nog een sessie van een andere organisatie openstaat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.52.2',
      date: '2026-11-30',
      title: 'Aangenomen opdracht reserveert direct voorraad',
      items: [
        { text: 'Neemt een organisatie een uitbestede opdracht aan, of bevestigt de uitbesteder een aanvraag, dan is het materiaal van die werkorder meteen gereserveerd in de voorraad van de ontvanger.', for: ['beheer'] },
      ],
    },
    {
      version: '1.52.1',
      date: '2026-11-30',
      title: 'Offline tellen houdt het echte telmoment',
      items: [
        { text: 'Een telling die zonder verbinding is ingevoerd, bewaart nu het moment waarop er geteld is, niet het moment van synchroniseren. Pickers en ontvangsten tussen tellen en synchroniseren zetten de correctie bij het afsluiten daardoor niet meer scheef.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.52.0',
      date: '2026-11-30',
      title: 'Retour van een vrije offerteregel voorkomen',
      items: [
        { text: 'Bij een retour worden alleen nog echte artikelen aangeboden. Arbeid of vrije tekst uit een offertebestelling kan niet meer als retour worden ingediend, zodat afronden met terugboeken niet meer vastloopt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.51.9',
      date: '2026-11-30',
      title: 'Akkoord zet altijd werkorder en aanbetaling klaar',
      items: [
        { text: 'Een offerte die meteen als akkoord wordt aangemaakt krijgt nu ook de werkorder en de aanbetalingsfactuur. Als het klaarzetten van de werkorder mislukt, wordt de aanbetalingsfactuur toch gemaakt.', for: ['offertes'] },
      ],
    },
    {
      version: '1.51.8',
      date: '2026-11-30',
      title: 'Pakbon niet per ongeluk dubbel inboeken',
      items: [
        { text: 'Bij direct inboeken van een pakbon of factuur waarschuwt de app nu als hetzelfde documentnummer van dezelfde leverancier al is ingeboekt, en een herhaalde klik boekt nooit dubbel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.51.7',
      date: '2026-11-30',
      title: 'Bedrijf krijgt bericht bij afspraakreactie in het portaal',
      items: [
        { text: 'Bevestigt een klant een afspraak, of vraagt hij een ander moment, via het klantportaal? Dan krijgt het bedrijf nu ook een bericht, net als bij de afsprakenlink.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.51.6',
      date: '2026-11-30',
      title: 'Verbruikte optie komt op de factuur',
      items: [
        { text: 'Een optionele offerteregel die de klant niet koos maar die wel is verbruikt, komt nu als meerwerk op de factuur.', for: ['facturen'] },
      ],
    },
    {
      version: '1.51.5',
      date: '2026-11-30',
      title: 'Klantimport herkent gearchiveerde klanten',
      items: [
        { text: 'De klantimport ziet nu ook gearchiveerde klanten. Een regel voor zo\'n klant maakt geen dubbele klant meer en geeft een duidelijke melding: haal de klant eerst uit het archief.', for: ['klanten'] },
      ],
    },
    {
      version: '1.51.4',
      date: '2026-11-30',
      title: 'Servertaak voor de aparte databaserol',
      items: [
        { text: 'Nieuwe servertaak *Aparte databaserol voor de draaiende app*: de app verbindt daarna met een databaserol die alleen gegevens mag lezen en schrijven. Voer de openstaande servertaken uit om hem te activeren.', for: ['beheer'] },
      ],
    },
    {
      version: '1.51.3',
      date: '2026-11-30',
      title: 'Aparte databaserol voor de draaiende app',
      items: [],
    },
    {
      version: '1.51.2',
      date: '2026-11-30',
      title: 'Visma stuurt een factuur nooit twee keer door',
      items: [
        { text: 'Een factuur die je handmatig naar Visma stuurt terwijl er tegelijk een doorstuurronde loopt, komt maar één keer in Visma.' },
      ],
    },
    {
      version: '1.51.1',
      date: '2026-11-30',
      title: 'Beheer > Gebruikers alleen voor personeel',
      items: [
        { text: 'Beheer > Gebruikers toont alleen nog personeel, met zoeken en een rolfilter. Klanten staan op de pagina Klanten.', for: ['beheer'] },
      ],
    },
    {
      version: '1.51.0',
      date: '2026-11-30',
      title: 'Webshopaccount pas actief na bevestigen e-mailadres',
      items: [
        { text: 'Wie zich in de webshop registreert, krijgt eerst een mail met een bevestigingslink. Inloggen kan pas daarna. Dit geldt zodra een mailserver en het webadres van de shop zijn ingesteld; tot die tijd werkt registreren zoals voorheen.' },
        { text: 'Een bestaande klant die zijn e-mailadres nog niet heeft bevestigd, krijgt bij het inloggen een nieuwe link en kan na het bevestigen weer verder.' },
      ],
    },
    {
      version: '1.50.9',
      date: '2026-11-30',
      title: 'Tweestapsverificatie verplicht voor beheerders',
      items: [
        { text: 'Beheerders en hoofdbeheerders moeten voortaan tweestapsverificatie gebruiken. Wie dat nog niet heeft, komt na het inloggen op Mijn profiel en kan pas verder als het aan staat. Andere rollen merken er niets van.', for: ['beheer'] },
      ],
    },
    {
      version: '1.50.8',
      date: '2026-11-30',
      title: 'Fouten van de bezoeker tellen niet meer als serverfout',
      items: [
        { text: 'Een verzoek met een onleesbaar adres, onbekende compressie of afgebroken upload geeft een nette melding in plaats van een foutcode, en telt niet meer mee in de bewaking van serverfouten.' },
        { text: 'Een terugbetaling die Mollie meteen als mislukt teruggeeft blijft als "terugbetalen nodig" staan.' },
      ],
    },
    {
      version: '1.50.7',
      date: '2026-11-30',
      title: 'Servertaken draaien niet meer op de Proxmox-host',
      items: [
        { text: 'Het vaste commando voor de servertaken installeert eenmalig een starter op de Proxmox-host. De taken zelf draaien daarna alleen nog op de app-server, nooit op de host. Nieuwe servertaak: .env alleen leesbaar voor root en de handtekening van het image verplicht.', for: ['beheer'] },
      ],
    },
    {
      version: '1.50.6',
      date: '2026-11-30',
      title: 'Betalingen en terugbetalingen blijven kloppen',
      items: [
        { text: 'Een online betaalde factuur die je bewust terugzet op openstaand springt niet meer vanzelf terug op betaald.' },
        { text: 'Een terugbetaling die bij Mollie alsnog mislukt of wordt geannuleerd staat niet meer als terugbetaald; de bestelling vraagt dan weer om terugbetalen.' },
      ],
    },
    {
      version: '1.50.5',
      date: '2026-11-30',
      title: 'Klanten uitnodigen alleen door een beheerder',
      items: [
        { text: 'Een uitnodiging naar een klant sturen kan alleen nog een beheerder.', for: ['beheer'] },
      ],
    },
    {
      version: '1.50.4',
      date: '2026-11-30',
      title: 'Auditlog bij artikelwijzigingen en kortere voorraadreservering',
      items: [
        { text: 'Wijzigingen aan een artikel (prijs, code, naam, btw, archief) staan nu in het auditlog.' },
        { text: 'Een onbetaalde online bestelling houdt de voorraad nog maar beperkt vast als de betaalpagina steeds opnieuw wordt geopend.' },
      ],
    },
    {
      version: '1.50.3',
      date: '2026-11-30',
      title: 'Kleine beveiligings- en privacyverbeteringen',
      items: [
        { text: 'Bij het anonimiseren van een klant wordt nu ook de geüploade pakbon van diens bestellingen gewist.' },
      ],
    },
    {
      version: '1.50.2',
      date: '2026-11-30',
      title: 'Een tweede factuur uit dezelfde werkorder trekt de aanbetaling niet nog een keer af',
      items: [
        { text: 'Maak je een tweede factuur uit dezelfde werkorder, dan wordt de aanbetaling niet opnieuw afgetrokken en staat er een waarschuwing.', for: ['facturen'] },
      ],
    },
    {
      version: '1.50.1',
      date: '2026-11-30',
      title: 'De offline wachtrij toont een leesbare foutmelding',
      items: [
        { text: 'Een offline verstuurde wijziging die de server weigert, toont een melding in gewone taal in plaats van "HTTP 500".', for: ['werkorders'] },
      ],
    },
    {
      version: '1.50.0',
      date: '2026-11-30',
      title: 'Update wacht niet onnodig op een migratie die al is mislukt',
      items: [
        { text: 'Mislukt een databasemigratie tijdens een update, dan draait de update meteen terug in plaats van tot 30 minuten te wachten.', for: ['beheer'] },
      ],
    },
    {
      version: '1.49.9',
      date: '2026-11-30',
      title: 'Lijsten met paginering van de server krijgen geen tweede paginabalk meer',
      items: [
        { text: 'In het auditlog, de historie, Klanten, de webshopbestellingen, de AI-verzoeken, het logboek en de telregels staat nu alles wat is geladen in beeld, zonder een extra paginabalk eroverheen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.49.8',
      date: '2026-11-30',
      title: 'Past bij-taak met opnieuw opzoeken begint na een herstart niet van voren af aan',
      items: [
        { text: 'Een Past bij-ronde met "opnieuw opzoeken" gaat na een herstart verder met wat nog niet is opgezocht, in plaats van alles nog eens te betalen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.49.7',
      date: '2026-11-29',
      title: 'Zware databasemigraties mislukken niet meer door de tijdsgrens',
      items: [
        { text: 'Een update met een zware databasemigratie wordt niet meer teruggedraaid omdat die langer dan 30 seconden duurt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.49.6',
      date: '2026-11-29',
      title: 'Back-up leest tabellen met grote bestanden in kleinere porties',
      items: [
        { text: 'De dagelijkse back-up gebruikt minder geheugen bij veel PDF\'s, afbeeldingen en pakbonnen. [back-up]' },
      ],
    },
    {
      version: '1.49.5',
      date: '2026-11-29',
      title: 'Webshop bepaalt de artikellijst staat standaard uit',
      items: [
        { text: 'De webshopkoppeling archiveert of herstelt geen artikelen meer tenzij je "Webshop bepaalt de artikellijst" zelf aanzet; artikelen die je in de Hub maakt blijven altijd staan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.49.4',
      date: '2026-11-29',
      title: 'Visma boekt een eindfactuur met korting en aanbetaling op het juiste bedrag',
      items: [
        { text: 'Een eindfactuur met korting en afgetrokken aanbetaling komt nu met hetzelfde bedrag in Visma als op de factuur die de klant kreeg.', for: ['facturen'] },
      ],
    },
    {
      version: '1.49.3',
      date: '2026-11-29',
      title: 'Artikel uit het archief herstelt de reservering van open werkorders',
      items: [
        { text: 'Een artikel dat je uit het archief haalt, wordt weer gereserveerd voor open werkorders die het nodig hebben.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.49.2',
      date: '2026-11-29',
      title: 'Offerte met werkorder blijft staan, aanbetaling telt als omzet',
      items: [
        { text: 'Een offerte waar een werkorder of aanbetalingsfactuur aan hangt is niet meer te verwijderen; zo blijft de eindfactuur kloppen en ziet de klant zijn werkorder.', for: ['offertes'] },
        { text: 'De nacalculatie telt de aanbetalingsfactuur mee zodra de eindfactuur er is, zodat de marge bij een werkorder met aanbetaling niet te laag uitvalt.', for: ['nacalculatie'] },
      ],
    },
    {
      version: '1.49.1',
      date: '2026-11-29',
      title: 'Prullenbak voor verwijderde werkorders',
      items: [
        { text: 'Een verwijderde werkorder staat in de Prullenbak (knop op het werkorderoverzicht, voor planner en beheerder) en is daar terug te zetten, met zijn voorraadreservering.', for: ['planning'] },
      ],
    },
    {
      version: '1.49.0',
      date: '2026-11-29',
      title: 'PostgreSQL-dump vóór elke update en dump-leeftijd bewaken',
      items: [
        { text: 'Vóór elke update maakt de server nu ook een verse database-dump, zodat terugzetten na een mislukte update met één commando kan. De hersteltest meldt voortaan een te oude dagelijkse back-up.', for: ['beheer'] },
      ],
    },
    {
      version: '1.48.9',
      date: '2026-11-29',
      title: 'Akkoord door een medewerker ligt vast',
      items: [
        { text: 'Zet een medewerker een offerte op Akkoord, dan wordt dat ook als digitaal akkoord vastgelegd (met naam, tijdstip en een kenmerk van de inhoud). De offerte ligt daarna vast; wijzigen kan in een kopie.', for: ['offertes'] },
      ],
    },
    {
      version: '1.48.8',
      date: '2026-11-29',
      title: 'Eén route per offerte: werkorder of bestelling, niet beide',
      items: [
        { text: 'Een offerte met een werkorder of aanbetalingsfactuur kun je niet meer omzetten naar een bestelling; zo reserveert en factureert niets dubbel.', for: ['offertes'] },
        { text: 'Ook met de hand maak je geen werkorder of aanbetalingsfactuur meer van een offerte die al naar een bestelling is omgezet.', for: ['offertes'] },
        { text: 'Terug van Akkoord naar een andere status kan niet meer zolang er een werkorder of aanbetalingsfactuur aan de offerte hangt.', for: ['offertes'] },
        { text: 'Akkoord kiezen in de offerte vraagt eerst een bevestiging, want er gaat direct een werkorder en bij een aanbetaling een factuur uit.', for: ['offertes'] },
      ],
    },
    {
      version: '1.48.7',
      date: '2026-11-29',
      title: 'Werkorder met uren, materiaal of factuur verwijderen vraagt bevestiging',
      items: [
        { text: 'Een werkorder met uren, materiaal, factuur of de status Gereed verwijder je alleen nog als planner of beheerder, door het werkordernummer te typen.', for: ['planning'] },
      ],
    },
    {
      version: '1.48.6',
      date: '2026-11-29',
      title: 'E-mailadres wijzigen vraagt het huidige wachtwoord',
      items: [
        { text: 'Een e-mailadres in je profiel wijzigen vraagt nu je huidige wachtwoord.' },
      ],
    },
    {
      version: '1.48.5',
      date: '2026-11-29',
      title: 'Plannerplan weigert onveilige id\'s en kleuren',
      items: [
        { text: 'Een ingediende of opgeslagen tekening met vreemde tekens in id\'s of zonekleuren wordt geweigerd.', for: ['plannen'] },
      ],
    },
    {
      version: '1.48.4',
      date: '2026-11-29',
      title: 'Omzetten met bevestiging en deelcredit laat het restant openstaan',
      items: [
        { text: 'Bestaande artikelen omzetten vraagt nu eerst om bevestiging en vinkt niets meer vanzelf aan.', for: ['voorraad'] },
        { text: 'Een gedeeltelijke creditfactuur laat de rest van de factuur gewoon openstaan; klanten betalen online het restbedrag.', for: ['facturen'] },
      ],
    },
    {
      version: '1.48.3',
      date: '2026-11-29',
      title: 'Inloggen telt alleen mislukte pogingen, nieuwe PDF\'s standaard niet openbaar',
      items: [
        { text: 'Collega\'s achter dezelfde internetaansluiting sluiten elkaar niet meer buiten bij het inloggen: alleen mislukte pogingen tellen mee.', for: ['beheer'] },
        { text: 'Een nieuw toegevoegde PDF bij een artikel staat niet meer meteen als download op de productpagina; zet hem bewust aan met "Downloaden".', for: ['voorraad'] },
      ],
    },
    {
      version: '1.48.2',
      date: '2026-11-29',
      title: 'Merken, Terugzetten uit back-up en teksten van subartikelen hersteld',
      items: [
        { text: 'De lijst met merken in Merken & soorten toont weer de merken en is te wijzigen.', for: ['voorraad'] },
        { text: 'Zoeken in een back-up (Terugzetten uit back-up) toont de gevonden records weer in het herstelscherm.', for: ['beheer'] },
        { text: 'Artikelgroepen tonen weer "subartikelen" in plaats van een verkeerd woord.', for: ['voorraad'] },
        { text: 'De knop voor ontbrekende webshopartikelen zet een subartikel op concept niet meer terug in de webshop.', for: ['voorraad'] },
        { text: 'Een aanbetaling van een rond bedrag (bijv. € 100,00) geeft een aanbetalingsfactuur met precies dat bedrag, geen cent minder.', for: ['offertes'] },
      ],
    },
    {
      version: '1.48.1',
      date: '2026-11-29',
      title: 'Kleine fixes uit de audit',
      items: [
        { text: 'Het formulier "Vaak samen besteld" in de webshop werkt weer.' },
      ],
    },
    {
      version: '1.48.0',
      date: '2026-11-29',
      title: 'Omgezette artikelcodes blijven werken in lopende werkorders en offertes',
      items: [
        { text: 'Na het omzetten naar sprekende codes blijven open werkorders en offertes met de oude code gewoon werken: reserveren, afboeken, factureren en nacalculatie vinden het artikel via het oude nummer.', for: ['voorraad', 'werkorders'] },
      ],
    },
    {
      version: '1.47.9',
      date: '2026-11-29',
      title: 'Volledig terugzetten van een back-up werkt ook met voorraadmeldingen en webshopstatistiek',
      items: [
        { text: 'Een app-back-up (ook de kopie in Google Drive) is nu altijd volledig terug te zetten, ook als er AI-tekstconcepten, voorraadmeldingen of webshopstatistiek in staan.', for: ['beheer'] },
      ],
    },
    {
      version: '1.47.8',
      date: '2026-11-28',
      title: 'Sorteren in de artikellijst',
      items: [
        { text: 'In de artikellijst kun je nu op elke kolom sorteren door op de kop te klikken: oplopend, aflopend of weer zoals het was. Een artikelgroep blijft bij zijn subartikelen en je keuze wordt onthouden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.47.7',
      date: '2026-11-28',
      title: 'Artikelen als concept',
      items: [
        { text: 'Een artikel kan nu een Concept zijn: het staat dan niet in de webshop. Een nieuw artikel begint als concept; haal het vinkje Concept weg om het te publiceren. In de artikellijst staat een label Concept en een filter Alleen concepten.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.47.6',
      date: '2026-11-28',
      title: 'Teruggezette subartikelen weer zichtbaar in de eigen webshop',
      items: [
        { text: 'Subartikelen die uit het archief zijn teruggezet of aan een webshopproduct zijn gekoppeld, staan nu ook in de eigen webshop en zijn bestelbaar.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.47.5',
      date: '2026-11-27',
      title: 'Sorteren in tabellen',
      items: [
        { text: 'Je kunt in de tabellen nu sorteren door op een kolomkop te klikken: eerst oplopend, dan aflopend, dan weer zoals het was. Een pijl laat zien waarop gesorteerd is en je keuze blijft per tabel bewaard. Het sorteren geldt voor de hele lijst, niet alleen voor de pagina die je ziet.' },
      ],
    },
    {
      version: '1.47.4',
      date: '2026-11-27',
      title: 'Specificaties uit de PDF van de leverancier lezen',
      items: [
        { text: 'In het artikelformulier staat bij de PDF\'s een knop Specificaties uit PDF lezen: de AI leest de PDF en zet de technische kenmerken (materiaal, druk, afmetingen) bij de specificaties van het artikel. Eigen specificaties blijven staan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.47.3',
      date: '2026-11-27',
      title: 'PDF\'s van de leverancier beheren in het artikelformulier',
      items: [
        { text: 'In het artikelformulier staat nu een blok PDF\'s van de leverancier: PDF toevoegen, kiezen of hij als download op de productpagina staat, en weghalen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.47.2',
      date: '2026-11-27',
      title: 'Productinformatie als PDF downloaden in de webshop',
      items: [
        { text: 'Bij een product in de webshop staat nu een blok Downloads met de PDF\'s van de leverancier (bijvoorbeeld een technische fiche), zodra een PDF voor de webshop is vrijgegeven.' },
      ],
    },
    {
      version: '1.47.1',
      date: '2026-11-27',
      title: 'PDF\'s bij artikelen bewaren',
      items: [],
    },
    {
      version: '1.47.0',
      date: '2026-11-27',
      title: 'Alle lange tabellen met paginering',
      items: [
        { text: 'Alle lange lijsten tonen nu 25, 50, 100 of 300 regels per pagina met Vorige en Volgende, of alles tegelijk. Je keuze geldt voor alle lijsten en wordt onthouden.' },
      ],
    },
    {
      version: '1.46.9',
      date: '2026-11-27',
      title: 'Ontbrekende webshopartikelen: subartikelen terugzetten en koppelen',
      items: [
        { text: '*Ontbrekende uit webshop toevoegen* zet nu ook gearchiveerde subartikelen terug en koppelt subartikelen die nog niet aan hun webshopproduct hangen. Zo komen ook de artikelen terug die bij het samenvoegen in een artikelgroep zijn gekomen. De Excel (tabblad *Teruggezet*) toont per artikel wat er is gebeurd.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.8',
      date: '2026-11-27',
      title: 'Oude artikelnummers vindbaar in de shop en de AI-koppeling',
      items: [
        { text: 'Een artikel dat een nieuwe sprekende code kreeg, is in de webshop en via de AI-koppeling ook nog te vinden op zijn oude nummer.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.7',
      date: '2026-11-27',
      title: 'Bestaande artikelen omzetten naar sprekende codes',
      items: [
        { text: 'Onder Artikelen > Beheer staat Bestaande omzetten: elk bestaand artikel krijgt een voorstel voor soort, diameter, draadmaat en nieuwe code. Je past aan wat niet klopt, vinkt aan en zet om. De oude code blijft als zoeknaam bestaan, en de lijst is als Excel te bewaren.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.6',
      date: '2026-11-27',
      title: 'Orderhistorie uit WordPress naar Import en export',
      items: [
        { text: 'De orderhistorie uit WordPress staat niet meer onder *Past bij* maar onder *Import en export*, bij de tijdelijke webshopknoppen. Na *Ontbrekende uit webshop toevoegen* worden de orderregels zonder artikel meteen opnieuw gekoppeld.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.5',
      date: '2026-11-27',
      title: 'Past bij: aantal regels per pagina kiezen',
      items: [
        { text: 'Bij Artikelen > Past bij kies je nu hoeveel regels je per pagina ziet, net als bij de artikellijst. De keuze geldt voor beide lijsten.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.4',
      date: '2026-11-27',
      title: 'Gearchiveerde webshopartikelen terugzetten',
      items: [
        { text: '*Ontbrekende uit webshop toevoegen* zet artikelen die wel bestaan maar gearchiveerd zijn (bijvoorbeeld 110-12) weer terug als de webshop ze nog verkoopt, en koppelt ze aan het webshopproduct. Prijs en voorraad blijven zoals ze waren. De Excel heeft een tabblad *Teruggezet*; voor wat overblijft staat de reden duidelijker in *Overgeslagen* (bijvoorbeeld al een subartikel van een artikelgroep).', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.3',
      date: '2026-11-27',
      title: 'Subartikelen van klein naar groot en oude nummers in de keuzelijst',
      items: [
        { text: 'In de artikellijst en de keuzelijst (offerte, werkorder) zoek je ook op oude nummers, en subartikelen staan van klein naar groot.', for: ['voorraad'] },
        { text: 'Het formulier Nieuw voorraadartikel sluit nu bij het wisselen van pagina en blijft niet meer staan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.2',
      date: '2026-11-27',
      title: 'Reden per overgeslagen webshopartikel',
      items: [
        { text: '*Ontbrekende uit webshop toevoegen* toont nu per overgeslagen artikel waarom het niet is toegevoegd (code bestaat al, ongeldige of te lange code, hoofdproduct ontbreekt). Het venster telt de redenen en de Excel heeft een tabblad *Overgeslagen* met sku, voorgestelde code, omschrijving, reden en webshopadres.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.1',
      date: '2026-11-27',
      title: 'Artikelen: code laten voorstellen en oude nummers zoeken',
      items: [
        { text: 'Bij een nieuw artikel kies je een soort, diameter en draadmaat en het formulier stelt de code voor (bijvoorbeeld UD.KBI.20.34). Een uitgegeven code verandert niet meer.', for: ['voorraad'] },
        { text: 'In de artikellijst zoek je ook op oude nummers.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.46.0',
      date: '2026-11-27',
      title: 'Merken en soorten voor sprekende artikelcodes',
      items: [
        { text: 'Nieuw onderdeel Artikelen > Merken & soorten: leg merken (bijvoorbeeld UD) en soorten (bijvoorbeeld KBI) vast waaruit de artikelcodes worden opgebouwd, met of zonder merk (UD.KBI.20.12 of KBI.20.12). Je kunt er een codevoorstel proberen met diameter en draadmaat in duimen. Het artikelformulier zelf volgt in de volgende stap.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.45.6',
      date: '2026-11-26',
      title: 'Artikelgroepen en subartikelen overal dezelfde naam',
      items: [
        { text: 'Een artikel met maten heet overal een artikelgroep, en de maten eronder heten subartikelen. Er verandert niets aan hoe je werkt.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.45.5',
      date: '2026-11-26',
      title: 'Specificaties in één keer vullen in plaats van AI-teksten',
      items: [
        { text: 'Artikelen > Teksten: *Specificaties vullen* zoekt technische kenmerken op (bij voorkeur bij bosta.com) en zet ze als overzicht bij het artikel. Eigen specificaties blijven staan.', for: ['voorraad'] },
        { text: 'Door de AI geschreven omschrijvingen worden in de webshop niet meer getoond; de specificaties staan wel op de productpagina. De teksten blijven bewaard.' },
      ],
    },
    {
      version: '1.45.4',
      date: '2026-11-26',
      title: 'Artikelen overzichtelijker met subpagina\'s in de zijbalk',
      items: [
        { text: 'Artikelen is opgedeeld: in de zijbalk staan onder Artikelen nu subpagina\'s (Alle artikelen, Voorraad: Gereserveerd en Telling, Inhoud: Specificaties en teksten, Afbeeldingen en Past bij, Beheer: Import en export en Eenheden). De lijst zelf houdt alleen zoeken, filters, + Artikel en Excel-export; de overige knoppen staan op de pagina Import en export.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.45.3',
      date: '2026-11-26',
      title: 'Ontbrekende webshopproducten toevoegen met voortgang',
      items: [
        { text: '*Ontbrekende uit webshop toevoegen* loopt nu op de achtergrond: je ziet de voortgang (ophalen, variaties, toevoegen) en een lijst van de binnengehaalde artikelen, ook als Excel. Het werk gaat door als je het venster sluit.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.45.2',
      date: '2026-11-26',
      title: 'Cookieverklaring met alle gebruikte diensten',
      items: [
        { text: 'De webshop heeft een pagina Cookieverklaring (link onderaan, naast de privacyverklaring). Per dienst en per cookie staat erin wat er wordt gebruikt: aanbieder, doel, cookienamen, bewaartermijn, doorgifte buiten de EU en het privacybeleid van de aanbieder. Google Analytics, Microsoft Clarity, reCAPTCHA, bestellen als gast en Mollie staan er alleen in als ze aan staan.', for: ['beheer'] },
      ],
    },
    {
      version: '1.45.1',
      date: '2026-11-26',
      title: 'Ontbrekende webshopproducten als artikel toevoegen',
      items: [
        { text: 'Bij Artikelen staat een knop *Ontbrekende uit webshop toevoegen*: die maakt artikelen aan voor producten uit de oude webshop die hier nog niet staan, zonder iets te archiveren of te wijzigen. De knop is tijdelijk, zolang WooCommerce nog draait.', for: ['voorraad'] },
        { text: 'Artikelen met de code WC-<nummer> (producten zonder sku) worden weer aan hun webshopproduct gekoppeld.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.45.0',
      date: '2026-11-26',
      title: 'Bewerken-knop alleen met voorraadrecht',
      items: [],
    },
    {
      version: '1.44.9',
      date: '2026-11-26',
      title: 'Aantal artikelen per pagina kiezen',
      items: [
        { text: 'In de artikellijst kies je nu hoeveel artikelen er per pagina staan (25, 50, 100, 300 of alles) en blader je met Vorige en Volgende. Je keuze wordt onthouden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.44.8',
      date: '2026-11-26',
      title: 'Product bewerken vanuit de webshop',
      items: [
        { text: 'Op een productpagina in de webshop staat voor medewerkers een knop *Bewerken in beheer* die direct de artikelkaart opent.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.44.7',
      date: '2026-11-26',
      title: 'WordPress-bestellingen zichtbaar bij Webshopbestellingen',
      items: [
        { text: 'Bij Webshopbestellingen staan nu ook de bestellingen uit de oude WordPress-webshop, met het label WordPress en een filter op bron. Ze zijn alleen om te bekijken: er gaat niets terug naar WordPress en er raakt geen voorraad, factuur of mail aan vast.', for: ['voorraad', 'beheer'] },
      ],
    },
    {
      version: '1.44.6',
      date: '2026-11-26',
      title: 'Betere vindbaarheid van productteksten',
      items: [
        { text: 'AI-omschrijvingen beginnen met wat het artikel is, het merk en het belangrijkste gegeven, en krijgen een eigen zoekmachine-omschrijving per artikel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.44.5',
      date: '2026-11-26',
      title: 'Archief in de overzichten',
      items: [
        { text: 'In de overzichten van offertes, werkorders, facturen, webshopbestellingen en plannen kun je met het filter Archief het archief ook tonen of alleen het archief bekijken. Vink stukken aan en kies Archiveren of Terughalen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.44.4',
      date: '2026-11-26',
      title: 'Orderhistorie uit WordPress voor Vaak samen besteld',
      items: [
        { text: 'Vaak samen besteld is meteen gevuld: onder Artikelen > Past bij haal je de orders van de oude WordPress-webshop op. Ze worden aan je artikelen gekoppeld, ook aan varianten van samengevoegde producten, en daarna werkt AquaTech Hub ze elk uur zelf bij. Er gaat niets terug naar WordPress en het zijn geen echte bestellingen (geen voorraad, factuur of mail, niet in omzet of marge).', for: ['voorraad'] },
      ],
    },
    {
      version: '1.44.3',
      date: '2026-11-26',
      title: 'Klanten archiveren en verwijderen vanuit het overzicht',
      items: [
        { text: 'In het klantenoverzicht vink je klanten aan en kies je Archiveren of Terughalen. Met het filter *Actieve klanten / Gearchiveerd / Alles* bekijk je het archief.', for: ['klanten'] },
        { text: 'Beheerders kunnen aangevinkte klanten ook definitief verwijderen (met wachtwoord). Klanten met offertes, werkorders, facturen of bestellingen blijven bewaard en worden met een reden overgeslagen; archiveren is dan het alternatief.', for: ['beheer'] },
      ],
    },
    {
      version: '1.44.2',
      date: '2026-11-26',
      title: 'Achtergrondtaken met AI gaan na een herstart vanzelf verder',
      items: [
        { text: 'Het schrijven van omschrijvingen in bulk en het opzoeken bij Past bij gaan na een herstart van de server (bijvoorbeeld door een update) vanzelf verder met wat nog aan de beurt is. Je hoeft niets opnieuw te starten.', for: ['voorraad'] },
        { text: 'Bij Beheer > Instellingen > AI staan nu de dagplafonds voor omschrijvingen in bulk en voor Past bij opzoeken.', for: ['beheer'] },
      ],
    },
    {
      version: '1.44.1',
      date: '2026-11-26',
      title: 'Nummers van gewiste offertes en werkorders komen nooit terug',
      items: [
        { text: 'Als een offerte of werkorder op verzoek definitief wordt gewist (AVG), krijgt een nieuw document nooit meer dat nummer.', for: ['beheer'] },
      ],
    },
    {
      version: '1.44.0',
      date: '2026-11-26',
      title: 'Archief voor testgegevens',
      items: [
        { text: 'Nieuw: Beheer > Systeem > Archief. Plannen, offertes, werkorders, facturen, webshopbestellingen en klanten (bijvoorbeeld testgegevens vóór go-live) haal je daar in bulk uit de lijsten en KPI\'s, zonder ze te wissen. Je kunt op datum of zoekterm selecteren, eerst een voorbeeld bekijken en alles terughalen. Nummers blijven bezet; wat de planner heeft geleerd blijft staan.', for: ['beheer'] },
        { text: 'Het archief kun je ook definitief verwijderen. Definitieve facturen blijven zeven jaar bewaard (bewaarplicht) en worden overgeslagen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.43.0',
      date: '2026-11-26',
      title: 'Productomschrijvingen in één keer schrijven met AI',
      items: [
        { text: 'Artikelen > Teksten heeft nu *Alles in één keer schrijven*: de AI zoekt de kenmerken van elk artikel op in de bron van de fabrikant en schrijft daar één natuurlijke omschrijving van, alleen met feiten uit die bron en de gegevens van Past bij. Je ziet vooraf de geschatte kosten en kunt het model kiezen (Sonnet is de standaard).', for: ['voorraad'] },
        { text: 'Heeft een artikel al een omschrijving, dan beoordeelt de AI of de nieuwe beter is. Alleen dan wordt hij vervangen; per artikel staat zichtbaar of de tekst nieuw, overschreven of behouden is, en de vorige tekst kun je terugzetten. Een tekst met een getal of bewering die niet in de gegevens staat gaat niet live maar wordt een concept.', for: ['voorraad'] },
        { text: 'Schrijven van omschrijvingen en het opzoeken bij Past bij draaien nu als taak op de server: ze lopen door als je het venster of de browser sluit, en je ziet de voortgang terug als je weer terugkomt. Stoppen kan met de knop Stop.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.42.3',
      date: '2026-11-26',
      title: 'Betaalmethoden in de voet van de webshop instelbaar',
      items: [
        { text: 'In Beheer > Webshop > Betalen stel je in welke betaalmethoden onderaan de webshop staan, inclusief Bitcoin.', for: ['beheer'] },
      ],
    },
    {
      version: '1.42.2',
      date: '2026-11-26',
      title: 'Assortiment op de startpagina compacter op de telefoon',
      items: [
        { text: 'Op de telefoon staat het assortiment op de startpagina van de webshop nu in een compacte rij die je opzij veegt, in plaats van grote tegels onder elkaar.' },
      ],
    },
    {
      version: '1.42.1',
      date: '2026-11-26',
      title: 'AI-kosten tellen Past bij niet meer als mislukt',
      items: [
        { text: 'Bij AI-kosten stonden alle opzoekingen van Past bij ten onrechte als mislukt. Dat is hersteld, ook voor de oude regels. De tekst boven het scherm noemt nu het standaardmodel en meldt dat Past bij een eigen model heeft.', for: ['beheer'] },
      ],
    },
    {
      version: '1.42.0',
      date: '2026-11-26',
      title: 'Cookies en mailvelden veiliger uitlezen',
      items: [],
    },
    {
      version: '1.41.9',
      date: '2026-11-26',
      title: 'Planner zonder account: nettere balk en rondleiding',
      items: [
        { text: 'De balk Tekenen zonder account in de planner is opgeruimd: één groene knop Tekening indienen en daaronder gelijke knoppen Bewaren en Inloggen.' },
        { text: 'Nieuwe bezoekers krijgen de eerste keer een korte rondleiding van zes kaarten. Via Hoe werkt het? in de balk open je hem opnieuw.' },
      ],
    },
    {
      version: '1.41.8',
      date: '2026-11-26',
      title: 'Werkorderschermen extra beschermd',
      items: [],
    },
    {
      version: '1.41.7',
      date: '2026-11-26',
      title: 'Bovengrens op schrijfacties',
      items: [],
    },
    {
      version: '1.41.6',
      date: '2026-11-26',
      title: 'Foutlog beter beschermd',
      items: [],
    },
    {
      version: '1.41.5',
      date: '2026-11-26',
      title: 'Kleiner en veiliger image',
      items: [],
    },
    {
      version: '1.41.4',
      date: '2026-11-26',
      title: 'Planner direct gebruiken zonder account',
      items: [
        { text: 'De knop Planner in de webshop opent de planner meteen, zonder eerst een account te maken. Je tekent, plaatst sproeiers en zet het materiaal in je winkelwagen. Een account heb je pas nodig om je ontwerp te bewaren of te bestellen.' },
        { text: 'In de planner zonder account staat de knop Ontwerp bewaren met account. Na registreren of inloggen staat je ontwerp er gewoon.' },
      ],
    },
    {
      version: '1.41.3',
      date: '2026-11-26',
      title: 'Gerelateerde artikelen: maximaal vier zichtbaar',
      items: [
        { text: 'In de webshop toont het blok "Past bij" (en "Vaak samen besteld") voortaan vier artikelen. De rest staat achter de knop *Bekijk meer*.' },
      ],
    },
    {
      version: '1.41.2',
      date: '2026-11-26',
      title: 'Startpagina: uitlijning en nieuwe quote',
      items: [
        { text: 'Op de startpagina van de webshop vullen de assortimentstegels nu de volle breedte en loopt het plannerblok even breed als de blokken erboven.' },
        { text: 'De quote onder Onze merken staat nu in een kaart met drie kernpunten.' },
      ],
    },
    {
      version: '1.41.1',
      date: '2026-11-26',
      title: 'Nieuw ontwerp voor de startpagina van de webshop',
      items: [
        { text: 'De startpagina van de webshop heeft een nieuw ontwerp: gesplitste kop met foto, assortiment in een navy blok, een plannerblok met drie stappen, afgeronde kaarten voor voordelen en merken.' },
      ],
    },
    {
      version: '1.41.0',
      date: '2026-11-25',
      title: 'Gerelateerde artikelen op de productpagina',
      items: [
        { text: 'Bij elk artikel kun je instellen welke artikelen erbij passen ("Past bij"). De webshop toont ze op de productpagina, alleen als ze leverbaar zijn, met de gewone prijzen.', for: ['voorraad'] },
        { text: 'Onder "Vaak samen besteld" toont de webshop automatisch wat klanten echt samen bestellen, op relevantie en niet alleen op populariteit, met de knop *Alles in winkelwagen*.', for: ['voorraad'] },
        { text: 'Met één knop laat de AI "Past bij" voor alle artikelen invullen op basis van echte specificaties van internet. Bij elke koppeling staat de bron met de letterlijke zin; zonder gevonden specificatie wordt er niets gekoppeld.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.40.8',
      date: '2026-11-25',
      title: 'Retour per regel goedkeuren of afwijzen',
      items: [
        { text: 'Bij een webshopretour kun je nu per regel kiezen: goedkeuren, afwijzen of een deel van het aantal goedkeuren. De creditfactuur, de voorraad en de mail aan de klant gaan alleen over wat is goedgekeurd. De klant ziet per regel wat is goedgekeurd of afgewezen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.40.7',
      date: '2026-11-25',
      title: 'Artikelen samenvoegen zonder handmatige webshopkoppelingen',
      items: [
        { text: 'Artikelen samenvoegen tot één variabel artikel blokkeert niet meer als ze aan een webshopproduct hangen. Aquatech zet het hoofdartikel zelf als één variabel product in de webshop en zet de oude losse producten op concept (niet verwijderd). Lukt het niet in de webshop, dan wordt er niets samengevoegd.', for: ['voorraad'] },
        { text: 'Nieuwe knop *Alles samenvoegen*: één overzicht met alle voorstellen ter bevestiging, daarna worden ze één voor één uitgevoerd met een uitkomst per voorstel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.40.6',
      date: '2026-11-25',
      title: 'Creditfactuur van een retour direct bij goedkeuren',
      items: [
        { text: 'Nieuwe instelling in Facturen > Instellingen: de creditfactuur van een webshopretour kan nu al bij het goedkeuren worden gemaakt, in plaats van pas bij Afronden. Standaard staat dit uit.', for: ['facturen', 'beheer'] },
      ],
    },
    {
      version: '1.40.5',
      date: '2026-11-25',
      title: 'Develop-branch en stagingcode opgeruimd',
      items: [],
    },
    {
      version: '1.40.4',
      date: '2026-11-25',
      title: 'Stagingomgeving verwijderd',
      items: [],
    },
    {
      version: '1.40.3',
      date: '2026-11-25',
      title: 'Staging probeert bij een handmatige run altijd opnieuw',
      items: [],
    },
    {
      version: '1.40.2',
      date: '2026-11-25',
      title: 'Staging botst niet meer met de testomgeving',
      items: [],
    },
    {
      version: '1.40.1',
      date: '2026-11-25',
      title: 'Servertaken: schijf vergroten vóór staging',
      items: [],
    },
    {
      version: '1.40.0',
      date: '2026-11-25',
      title: 'Servertaak: schijf van apps01 vergroten',
      items: [],
    },
    {
      version: '1.39.9',
      date: '2026-11-25',
      title: 'Staging verbindt met een unieke databasehost',
      items: [],
    },
    {
      version: '1.39.8',
      date: '2026-11-25',
      title: 'Stagingomgeving op apps01',
      items: [],
    },
    {
      version: '1.39.7',
      date: '2026-11-25',
      title: 'Stagingomgeving herkenbaar en niet indexeerbaar',
      items: [],
    },
    {
      version: '1.39.6',
      date: '2026-11-25',
      title: 'Servertaak voor de stagingomgeving',
      items: [],
    },
    {
      version: '1.39.5',
      date: '2026-11-25',
      title: 'Aanbetaling op de offerte',
      items: [
        { text: 'Op een offerte kun je nu een aanbetaling vragen (percentage of vast bedrag, incl. btw). Zodra de klant akkoord geeft, gaat er automatisch een aanbetalingsfactuur met betaallink naar de klant. De eindfactuur uit de werkorder trekt die aanbetaling weer af, dus de klant betaalt alleen het restant.', for: ['offertes', 'facturen'] },
        { text: 'Is er geen mailserver of e-mailadres, dan blijft de aanbetalingsfactuur definitief maar onverstuurd en staat er een taak in Openstaande taken. Automatisch versturen is uit te zetten in Beheer > Modules; de factuur is dan met een knop op de offerte te maken.', for: ['facturen'] },
      ],
    },
    {
      version: '1.39.4',
      date: '2026-11-24',
      title: 'Openbare planner: eigen rekenrij voor tekeningen van bezoekers',
      items: [
        { text: 'Tekeningen van bezoekers zonder account kunnen de berekening van AI-plannen niet meer ophouden: ze hebben een eigen, kleine rekenrij en worden vooraf op grootte gecontroleerd.' },
      ],
    },
    {
      version: '1.39.3',
      date: '2026-11-24',
      title: 'Planner zonder account: prijs, bestellen en offerte-lead',
      items: [
        { text: 'Een tekening die iemand zonder account indient, levert nu meteen een concept-offerte op met materiaal en arbeid uit het plan. Je vindt hem in Offertes en verstuurt hem zelf.', for: ['offertes'] },
        { text: 'Bezoekers van de planner zonder account zien nu een prijsindicatie van hun materiaal en kunnen het in één keer laten bezorgen via de webshop, of een offerte voor de aanleg aanvragen.' },
      ],
    },
    {
      version: '1.39.2',
      date: '2026-11-24',
      title: 'Werkorder automatisch klaar bij akkoord',
      items: [
        { text: 'Zodra een offerte akkoord is, staat de werkorder er automatisch: het materiaal is gereserveerd en hij wacht onder In te plannen. Je hoeft niet meer op Werkorder maken te klikken. In Openstaande taken zie je welke werkorders nog ingepland moeten worden. Uit te zetten in Beheer > Modules (Werkorders).', for: ['werkorders', 'planning'] },
      ],
    },
    {
      version: '1.39.1',
      date: '2026-11-24',
      title: 'Prijslijst inlezen: gearchiveerde leverancier en atomair verwerken',
      items: [],
    },
    {
      version: '1.39.0',
      date: '2026-11-24',
      title: 'Prijslijst van de leverancier inlezen',
      items: [
        { text: 'Een prijslijst van een leverancier lees je nu in één keer uit Excel in (Artikelen > Leveranciers > Prijslijst inlezen), met eerst een controle. De verkoopprijzen volgen daarna automatisch via de prijsfactor.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.38.0',
      date: '2026-11-24',
      title: 'Klanten en artikelen importeren uit Excel',
      items: [
        { text: 'Klanten importeer je nu uit een Excel-bestand: je krijgt een voorbeeldbestand, een controle (wat is nieuw, wat wijzigt, wat klopt niet) en verwerkt daarna alles in één keer.', for: ['klanten'] },
        { text: 'Artikelen importeren of in bulk wijzigen kan nu ook uit Excel, met dezelfde controle vooraf.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.37.3',
      date: '2026-11-24',
      title: 'Marge zichtbaar in de offerte',
      items: [
        { text: 'In de offerte zie je nu de marge: per regel en onder de totalen, met een waarschuwing als de marge onder je minimum ligt. Het minimum stel je in bij Bedrijfsgegevens. De marge staat nooit op het klantdocument.', for: ['nacalculatie', 'beheer'] },
      ],
    },
    {
      version: '1.37.2',
      date: '2026-11-24',
      title: 'Prijsindicatie en bestellen in de planner zonder account',
      items: [
        { text: 'In de planner zonder account ziet een bezoeker straks een prijsindicatie van het materiaal en kan hij het in één keer in de winkelwagen zetten om te laten bezorgen, of een offerte voor de aanleg aanvragen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.37.1',
      date: '2026-11-24',
      title: 'Server en toegangscode aangescherpt',
      items: [
        { text: 'Met de toegangscode kun je weer inloggen als iemand anders eerder de gezamenlijke pogingengrens vol deed.' },
      ],
    },
    {
      version: '1.37.0',
      date: '2026-11-24',
      title: 'Account- en instellingenroutes aangescherpt',
      items: [
        { text: 'Tweestapsverificatie aanzetten vraagt nu je wachtwoord, net als uitzetten.' },
      ],
    },
    {
      version: '1.36.9',
      date: '2026-11-24',
      title: 'Gasten beter begrensd',
      items: [
        { text: 'Gasten (zonder account) kunnen in het klantportaal niets meer indienen of bevestigen; daarvoor is een account nodig.' },
      ],
    },
    {
      version: '1.36.8',
      date: '2026-11-24',
      title: 'Lange lijsten blijven snel',
      items: [
        { text: 'Bij heel veel gegevens toont een lijst de nieuwste en meldt dat er meer zijn, zodat de pagina snel blijft.', for: ['offertes', 'werkorders', 'facturen'] },
      ],
    },
    {
      version: '1.36.7',
      date: '2026-11-24',
      title: 'Offertes en werkorders: veiliger akkoord en minder zichtbare gegevens',
      items: [
        { text: 'Een klant tekent nooit meer voor een offerte die ondertussen is aangepast: de pagina vraagt dan eerst om opnieuw te laden.', for: ['offertes'] },
        { text: 'Als het mailen van een offerte of afspraak mislukt, blijft de offerte een concept en is er geen losse link in omloop.', for: ['offertes'] },
        { text: 'Het gewone opslaan van een werkorder verplaatst geen afspraken meer zonder het recht Planning.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.36.6',
      date: '2026-11-24',
      title: 'Veiliger mail, klantlinks en AI-koppeling',
      items: [
        { text: 'Nieuw: Beheer > Instellingen > Openbaar adres van de app. Klantlinks in mails (digitale offerte, afspraak) en de AI-koppeling gebruiken dat adres. Vul het eenmalig in; zonder dit adres (en zonder webadres van de webshop) maakt de app geen klantlinks meer.', for: ['beheer'] },
        { text: 'E-mail: de Exchange-connector is er alleen nog voor de hoofdorganisatie, de testmail is beperkt tot 5 per 10 minuten en er geldt een dagmaximum voor uitgaande mail.', for: ['beheer'] },
      ],
    },
    {
      version: '1.36.5',
      date: '2026-11-24',
      title: 'Back-up en herstel veiliger',
      items: [
        { text: 'Een back-up verwijderen en de koppeling met Google Drive verbreken of opnieuw koppelen vragen nu je wachtwoord, net als terugzetten. De nieuwste back-up kan niet meer handmatig worden verwijderd.', for: ['beheer'] },
        { text: 'Bewaking meldt als de databaseafscherming per organisatie uitstaat en als een back-up handmatig is verwijderd.', for: ['beheer'] },
        { text: 'Terugzetten uit een back-up is sneller: een geopende back-up blijft vijf minuten bewaard in plaats van bij elke stap opnieuw te worden ingelezen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.36.4',
      date: '2026-11-24',
      title: 'Beheer-menu: één groep tegelijk open',
      items: [
        { text: 'In het Beheer-menu staat nog maar één groep tegelijk open, net als in de zijbalk.', for: ['beheer'] },
      ],
    },
    {
      version: '1.36.3',
      date: '2026-11-24',
      title: 'Visma, KPI\'s, openstaande taken en voorraadmelding apart aan of uit',
      items: [
        { text: 'In Beheer > Modules aan/uit staan nu ook de koppeling met Visma, de KPI\'s en de openstaande taken van het dashboard en de voorraadmelding van de webshop. Wat uit staat verdwijnt uit het scherm en doet niets meer op de achtergrond.', for: ['beheer'] },
      ],
    },
    {
      version: '1.36.2',
      date: '2026-11-24',
      title: 'Onderdelen van Magazijn en inkoop apart aan of uit',
      items: [
        { text: 'In Beheer > Modules aan/uit kun je bij Artikelen en voorraad nu ook Etiketten, Voorraadtelling, Goederenontvangst en Inkooporder inlezen met AI apart uitzetten. Wat uit staat verdwijnt uit het scherm.', for: ['beheer'] },
      ],
    },
    {
      version: '1.36.1',
      date: '2026-11-24',
      title: 'Modules: nacalculatie, offertesjablonen, afspraaklink en meer apart uit te zetten',
      items: [
        { text: 'In Beheer > Modules staan zes nieuwe schakelaars: Nacalculatie, Offertesjablonen, Online betalen van facturen (klantportaal en betaallink), Plan herkennen met AI, Afspraaklink voor de klant en Installatiedossier per adres. Alles staat aan, tot je het zelf uitzet.', for: ['beheer'] },
        { text: 'Zet je zo\'n onderdeel uit, dan verdwijnt het van het scherm (bijvoorbeeld het blok Nacalculatie op de werkorder) en weigert de server het ook. Wat al bewaard is blijft staan.', for: ['beheer'] },
      ],
    },
    {
      version: '1.36.0',
      date: '2026-11-24',
      title: 'Nieuw scherm Modules: alles per categorie aan of uit',
      items: [
        { text: 'Beheer > Modules is vernieuwd: per categorie een kaart per module met een schakelaar, en daaronder de onderdelen met een eigen schakelaar (bijvoorbeeld offerte-opvolging, betalingsherinneringen, automatische bestelvoorstellen, bestellen als gast, Google Analytics en de AI-koppeling). Je kunt zoeken, filteren op aan of uit en ziet in één oogopslag hoeveel er aan staat.', for: ['beheer'] },
        { text: 'Een onderdeel volgt zijn module: staat de module uit, dan zijn de onderdelen grijs. Gegevens en instellingen blijven bewaard. Bij een onderdeel met meer instellingen staat de link Instellen.', for: ['beheer'] },
        { text: 'Na het opslaan past het menu links zich direct aan, zonder de pagina te verversen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.35.1',
      date: '2026-11-24',
      title: 'Modules: onderdelen met een eigen schakelaar (voorbereiding nieuw scherm)',
      items: [
        { text: 'De Webshopbestellingen staan alleen nog in het menu als de eigen webshop aan staat, en Uitbesteden alleen als Werkorders aan staat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.35.0',
      date: '2026-11-24',
      title: 'Webshop: knoppen en pictogram op mobiel hersteld',
      items: [
        { text: 'De winkelwagenknop op productkaarten toont op een smal scherm weer het winkelwagenpictogram, de voorraadtekst is beter leesbaar en de zoekknop is groter om aan te tikken.' },
      ],
    },
    {
      version: '1.34.9',
      date: '2026-11-24',
      title: 'Planner met grotere knoppen op mobiel',
      items: [
        { text: 'In de planner zijn de werkbalkknoppen, ongedaan maken/opnieuw en de stappen op een telefoon groter en makkelijker te raken.', for: ['plannen'] },
      ],
    },
    {
      version: '1.34.8',
      date: '2026-11-24',
      title: 'Beheer en kopbalk netter op de telefoon',
      items: [
        { text: 'Beheer > Webshop-inhoud scrolt op de telefoon niet meer zijwaarts.', for: ['beheer'] },
        { text: 'De kopbalk past op een smal scherm ook met de organisatiewisselaar en de belknop is groter om te tikken.' },
        { text: 'Brede tabellen (zoals Beheer > Gebruikers) tonen op de telefoon een schaduw aan de rand waar je nog kunt schuiven.', for: ['beheer'] },
      ],
    },
    {
      version: '1.34.7',
      date: '2026-11-24',
      title: 'Betalingen: opnieuw proberen, terugstorten gemeld en voorraad sneller vrij',
      items: [
        { text: 'Mislukt de bevestigingsmail of de factuur na een online betaling, dan probeert de app het later vanzelf opnieuw.', for: ['beheer'] },
        { text: 'Betaalt een klant een bestelling die al vervallen of geannuleerd was, of twee keer, dan krijgt hij een mail dat het bedrag teruggaat. Lukt terugstorten niet vanzelf, dan staat dat in Bewaking.', for: ['beheer'] },
        { text: 'De voorraad van een online bestelling die niet betaald wordt komt nu binnen een half uur vrij (controle elke vijf minuten).', for: ['beheer'] },
        { text: 'Een online betaling op een factuur die intussen gecrediteerd is staat in het logboek en in Bewaking.', for: ['facturen'] },
      ],
    },
    {
      version: '1.34.6',
      date: '2026-11-24',
      title: 'Webshop: retour na account maken, pakbon-upload en afrekenlimiet',
      items: [
        { text: 'Een retour die je als gast hebt aangevraagd kun je ook intrekken nadat je een account hebt gemaakt.' },
        { text: 'De upload van een eigen pakbon (dropshipping) en het afrekenen zijn beter begrensd tegen overbelasting.', for: ['beheer'] },
      ],
    },
    {
      version: '1.34.5',
      date: '2026-11-24',
      title: 'Crediteren, betaald zetten en de Visma-redirect steviger',
      items: [
        { text: 'Een factuur kan niet meer vaker of voor meer gecrediteerd worden dan er gefactureerd is. Een volgende creditfactuur begint met wat er nog niet gecrediteerd is.', for: ['facturen'] },
        { text: 'Betaald of weer openstaand zetten staat nu in het logboek. Een factuur die de klant online heeft betaald gaat pas na een bevestiging terug naar openstaand.', for: ['facturen'] },
        { text: 'Visma: de redirect URI volgt uit het webadres van de omgeving als je hem leeg laat; een adres dat niet klopt wordt geweigerd in plaats van stil vervangen.', for: ['facturen'] },
      ],
    },
    {
      version: '1.34.4',
      date: '2026-11-24',
      title: 'Image-handtekening controleren bij een update',
      items: [],
    },
    {
      version: '1.34.3',
      date: '2026-11-24',
      title: 'Online betalen in de webshop steviger',
      items: [
        { text: 'Een online bestelling die nog niet betaald is houdt de voorraad nog maar een half uur vast. Daarna komt de voorraad vrij; de klant kan tot de bewaartijd nog afrekenen zolang de voorraad strekt, en bij het betalen wordt opnieuw gereserveerd.', for: ['beheer'] },
        { text: 'Een gast kan hoogstens twee onbetaalde bestellingen tegelijk open hebben staan per e-mailadres (drie per bezoeker).', for: ['beheer'] },
        { text: 'Wordt een bestelling betaald nadat hij is vervallen of geannuleerd, of komt er een tweede betaling binnen op dezelfde bestelling, dan gaat het bedrag automatisch terug via Mollie. De klant krijgt dan geen bevestiging en er komt geen factuur. Lukt terugbetalen niet, dan staat bij de bestelling dat het nog moet.', for: ['beheer'] },
        { text: 'Een terugbetaling staat direct bij de bestelling, ook als het antwoord van Mollie uitblijft. De app kijkt dan zelf bij Mollie na of hij is uitgevoerd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.34.2',
      date: '2026-11-23',
      title: 'Vingerafdruk van de hoofdsleutel in Beheer',
      items: [
        { text: 'Bij Beheer > Back-ups staat nu een vingerafdruk van de hoofdsleutel. Noteer die bij de kopie van de sleutel in je wachtwoordkluis: zo controleer je altijd dat die kopie bij deze server hoort.', for: ['beheer'] },
      ],
    },
    {
      version: '1.34.1',
      date: '2026-11-23',
      title: 'Mediabibliotheek en knoppen netter',
      items: [
        { text: 'Het tabblad Afbeeldingen bij Artikelen laadt weer.', for: ['voorraad'] },
        { text: 'Kleine knoppen zijn op de telefoon makkelijker aan te tikken en gebruiken overal het huislettertype.' },
      ],
    },
    {
      version: '1.34.0',
      date: '2026-11-23',
      title: 'Veiliger terugvallen na een mislukte update',
      items: [
        { text: 'Mislukt een update en moet de vorige versie terug, dan start die niet meer stilletjes op een nieuwere database. Je krijgt de melding dat een back-up hersteld moet worden.', for: ['beheer'] },
      ],
    },
    {
      version: '1.33.9',
      date: '2026-11-23',
      title: 'AVG-wissen, inkoopontvangst en netwerkfilter aangescherpt',
      items: [
        { text: 'Een klant wissen (AVG) vraagt nu je wachtwoord opnieuw en waarschuwt voor werkorders die alleen op naam aan de klant gekoppeld zijn. De inzage-Excel bevat ook het akkoordbewijs van offertes en het afspraaklogboek.', for: ['beheer'] },
        { text: 'Een inkooporder ontvangen via Artikelen boekt nooit meer dubbel: een herhaling of tweede tabblad wordt geweigerd, en meer ontvangen dan besteld vraagt om een bevestiging.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.33.8',
      date: '2026-11-23',
      title: 'Veiliger zonder inlog en gecrediteerde facturen niet meer betaalbaar',
      items: [
        { text: 'Een gecrediteerde factuur staat in het portaal als Gecrediteerd en kan niet meer online betaald worden.', for: ['portaal'] },
      ],
    },
    {
      version: '1.33.7',
      date: '2026-11-23',
      title: 'Hostscripts draaien op een zichtbare, vaste commit',
      items: [],
    },
    {
      version: '1.33.6',
      date: '2026-11-23',
      title: 'Back-ups met integriteitscontrole',
      items: [
        { text: 'De dagelijkse database-back-up krijgt een controlebestand (HMAC) ernaast. Terugzetten en de hersteltest weigeren een back-up waarvan de controle niet klopt; een back-up zonder controlebestand (van vóór deze maatregel) krijgt alleen een waarschuwing.', for: ['beheer'] },
      ],
    },
    {
      version: '1.33.5',
      date: '2026-11-23',
      title: 'Veiligere standaarden in de voorbeeld-installatie',
      items: [],
    },
    {
      version: '1.33.4',
      date: '2026-11-23',
      title: 'Uitbesteden veiliger',
      items: [
        { text: 'Een opdracht die je aan alle organisaties aanbiedt, gaat pas naar de aanvrager nadat jij die hebt bevestigd. Tot die tijd krijgt niemand de klantgegevens.', for: ['uitbesteden'] },
        { text: 'Je kunt maximaal 20 opdrachten per uur aanbieden, en een organisatie krijgt per werkorder hoogstens één mail.', for: ['uitbesteden'] },
      ],
    },
    {
      version: '1.33.3',
      date: '2026-11-23',
      title: 'Updates stoppen als de back-up mislukt',
      items: [],
    },
    {
      version: '1.33.2',
      date: '2026-11-23',
      title: 'Strengere toegangsregels',
      items: [
        { text: 'De toegangscode en de gastentoegang kan alleen nog een hoofdbeheerder wijzigen, en back-ups zijn alleen voor hoofdbeheerders.', for: ['beheer'] },
        { text: 'Streepjescodes scannen met de camera werkt weer in de orderpick-app.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.33.1',
      date: '2026-11-23',
      title: 'Noodherstel uit de Google Drive-back-up',
      items: [
        { text: 'Gaat de server verloren, dan is de hele database terug te zetten uit de back-up op Google Drive. Het draaiboek staat in de serverdocumentatie en het terugzetten wordt elke week al getest.', for: ['beheer'] },
      ],
    },
    {
      version: '1.33.0',
      date: '2026-11-22',
      title: 'Voorraad tellen werkt ook zonder verbinding',
      items: [
        { text: 'Tellers kunnen in de orderpick-app ook tellen waar geen bereik is: de ingaven wachten op het toestel en worden verstuurd zodra er weer verbinding is.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.32.9',
      date: '2026-11-22',
      title: 'Beregeningsplanner: controle en indienen in een eigen bestand',
      items: [],
    },
    {
      version: '1.32.8',
      date: '2026-11-22',
      title: 'Beheer: herinneringen en etiketten in eigen bestanden',
      items: [],
    },
    {
      version: '1.32.7',
      date: '2026-11-22',
      title: 'Facturen: Visma-scherm in een eigen bestand',
      items: [],
    },
    {
      version: '1.32.6',
      date: '2026-11-22',
      title: 'Voorraadtelling: tellen met verpakkingen',
      items: [
        { text: 'Bij het tellen van een artikel met verpakkingen (bijvoorbeeld bundels of pallets) vul je het aantal per verpakking in, naast losse stuks. De app rekent het totaal voor je uit.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.32.5',
      date: '2026-11-22',
      title: 'Orderpick: terugknop gaat naar de lijst',
      items: [
        { text: 'De terugknop van je telefoon of browser brengt je in een bestelling nu terug naar de lijst met bestellingen, in plaats van de app te verlaten.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.32.4',
      date: '2026-11-22',
      title: 'Werkorderlijst laadt via de pool',
      items: [],
    },
    {
      version: '1.32.3',
      date: '2026-11-22',
      title: 'Offertemails: limiet per ontvanger',
      items: [
        { text: 'Binnen één organisatie gaan naar één e-mailadres hoogstens 5 offertemails per uur, zodat een klant niet overspoeld wordt.', for: ['offertes'] },
      ],
    },
    {
      version: '1.32.2',
      date: '2026-11-21',
      title: 'Database: id\'s en verwijzingen zijn echte uuid\'s',
      items: [],
    },
    {
      version: '1.32.1',
      date: '2026-11-21',
      title: 'Database: reserveringen verwijzen echt naar hun werkorder of bestelling',
      items: [],
    },
    {
      version: '1.32.0',
      date: '2026-11-21',
      title: 'Database: gegevensveld van bestellingen, werkorders, facturen en offertes is JSONB',
      items: [],
    },
    {
      version: '1.31.9',
      date: '2026-11-21',
      title: 'Database: tijdstippen zijn echte tijdstippen',
      items: [],
    },
    {
      version: '1.31.8',
      date: '2026-11-20',
      title: 'Hersteltest Google Drive controleert nu ook de app zelf',
      items: [
        { text: 'De hersteltest van de back-up op Google Drive zet de back-up nu ook terug in een tijdelijke database en start daarop een tijdelijke kopie van de app, die inlogt en gegevens ophaalt. Zo is ook de Drive-kopie bewezen bruikbaar. Na het uitrollen: servertaak 007 uitvoeren in Beheer > Systeem > Updates.', for: ['beheer'] },
      ],
    },
    {
      version: '1.31.7',
      date: '2026-11-20',
      title: 'Zijbalk houdt maximaal één groep open',
      items: [
        { text: 'In de zijbalk staat nog maar één groep tegelijk open: klap je een groep open, dan klapt de vorige dicht. Dat houdt het menu compact.', for: ['beheer'] },
      ],
    },
    {
      version: '1.31.6',
      date: '2026-11-20',
      title: 'Servertaak voor databasegroottes en indexgebruik',
      items: [],
    },
    {
      version: '1.31.5',
      date: '2026-11-20',
      title: 'Database: vlaggen mogen alleen 0 of 1 zijn',
      items: [],
    },
    {
      version: '1.31.4',
      date: '2026-11-20',
      title: 'Database: typeparsers voor de volgende kolomtypen',
      items: [],
    },
    {
      version: '1.31.3',
      date: '2026-11-20',
      title: 'Webshopsync schrijft in bulk en alleen bij verschillen',
      items: [
        { text: 'De synchronisatie met de oude webshop is veel lichter voor de database: een ronde zonder wijzigingen doet nog maar een handvol queries in plaats van duizenden.', for: ['beheer'] },
      ],
    },
    {
      version: '1.31.2',
      date: '2026-11-20',
      title: 'Database: foreign keys op de belangrijkste verwijzingen',
      items: [],
    },
    {
      version: '1.31.1',
      date: '2026-11-20',
      title: 'Database: geldbedragen en hoeveelheden exact opgeslagen',
      items: [],
    },
    {
      version: '1.31.0',
      date: '2026-11-20',
      title: 'Database: extra indexen en controles op statussen',
      items: [],
    },
    {
      version: '1.30.9',
      date: '2026-11-20',
      title: 'Hersteltest controleert nu ook de app zelf',
      items: [
        { text: 'De wekelijkse hersteltest van de back-up start nu ook een tijdelijke kopie van de app op de teruggezette gegevens, logt daarin in en haalt een paar gegevens op. Pas als dat lukt is de back-up bewezen bruikbaar. Na het uitrollen: servertaak 005 uitvoeren in Beheer > Systeem > Updates.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.8',
      date: '2026-11-20',
      title: 'Update-controle zonder 429 voor beheerders',
      items: [
        { text: 'Een handmatige update-controle in Beheer > Systeem > Updates kan nu altijd, praktisch zonder melding over te veel verzoeken.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.7',
      date: '2026-11-20',
      title: 'Dagelijkse database-back-up werkt weer',
      items: [
        { text: 'De dagelijkse back-up van de database wordt niet langer ten onrechte afgekeurd. Een servertaak in Beheer > Systeem > Updates installeert de reparatie en maakt meteen een back-up.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.6',
      date: '2026-11-20',
      title: 'Terugzetten vanaf Google Drive',
      items: [
        { text: 'Terugzetten uit een back-up kan nu ook vanaf Google Drive. In Beheer > Systeem > Terugzetten uit back-up staan de back-ups op Drive als aparte groep in de keuzelijst; de app haalt de gekozen back-up eerst op en bewaart hem een kwartier tijdelijk. Verder werkt het hetzelfde: eerst een voorbeeld, wachtwoord ter bevestiging en vooraf een nieuwe back-up.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.5',
      date: '2026-11-20',
      title: 'Hersteltest voor de back-up op Google Drive',
      items: [
        { text: 'Nieuw in Beheer > Systeem: *Hersteltest Google Drive*. Elke week haalt de app de nieuwste back-up van Google Drive op, zet hem tijdelijk terug naast de database en vergelijkt hem met de echte gegevens. Zo weet je zeker dat de kopie op Drive ook echt bruikbaar is. Dit staat los van de hersteltest van de lokale back-up.', for: ['beheer'] },
        { text: 'De lokale hersteltest maakt zelf een back-up als er nog geen is, en geeft duidelijker aan wat er mis is.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.4',
      date: '2026-11-20',
      title: 'Rustiger logboek en betere Excel-export',
      items: [
        { text: 'Het logboek meldt lange taken (back-up naar Google Drive, webshopsynchronisatie) niet meer als trage taak zolang ze binnen hun normale duur blijven.', for: ['beheer'] },
        { text: 'Een trage bewakingsronde laat nu zien welke controle of melding hem ophoudt.', for: ['beheer'] },
        { text: 'De Excel-export van het logboek heeft echte datum- en tijdkolommen, aparte kolommen voor queries en externe aanroepen, een kolom Bereik, een filter en een vaste kopregel.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.3',
      date: '2026-11-20',
      title: 'Hersteltest maakt zelf een back-up als er geen is',
      items: [
        { text: 'De hersteltest van de back-up meldt nu duidelijk wat er mis is als er geen back-up op de server staat, en laat er eerst zelf één maken.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.2',
      date: '2026-11-20',
      title: 'Opruimen van een ongebruikte tabel en een extra index',
      items: [],
    },
    {
      version: '1.30.1',
      date: '2026-11-20',
      title: 'Wekelijkse hersteltest van de back-up',
      items: [
        { text: 'De server test elke week of de nieuwste back-up echt terug te zetten is, in een aparte wegwerpcontainer. De uitslag staat in Beheer > Systeem > Hersteltest, met de dag en tijd in te stellen en een knop *Nu testen*.', for: ['beheer'] },
        { text: 'Mislukt de hersteltest, of is hij al meer dan 9 dagen niet gedraaid, dan meldt de bewaking dat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.30.0',
      date: '2026-11-20',
      title: 'Klantlinks altijd op het openbare webadres en limiet op losse mails',
      items: [
        { text: 'Links naar offertes en afspraken gebruiken altijd het webadres uit Beheer, ook als een medewerker de app via een intern adres opent.' },
      ],
    },
    {
      version: '1.29.9',
      date: '2026-11-20',
      title: 'Backupleverancier zichtbaar bij een niet-leverbare voorkeur',
      items: [
        { text: 'Staat de voorkeursleverancier van een artikel op niet leverbaar, dan zie je dat op het artikel zelf, met de backup waar het bestelvoorstel nu bestelt.', for: ['voorraad'] },
        { text: 'In het blok met automatische voorstellen staat bij elke regel die bij een backup wordt besteld een melding met het meerprijsverschil.', for: ['voorraad'] },
        { text: 'Bij de leveranciers van een artikel maak je met één klik een andere leverancier de voorkeur.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.29.8',
      date: '2026-11-20',
      title: 'Aantalknoppen op productkaarten',
      items: [
        { text: 'Op de productkaarten in de webshop staan nu − en + knoppen naast het aantal.' },
      ],
    },
    {
      version: '1.29.7',
      date: '2026-11-20',
      title: 'Offerte-, factuur- en debiteurenlijsten laden sneller bij drukte',
      items: [],
    },
    {
      version: '1.29.6',
      date: '2026-11-20',
      title: 'Analytisch staat vooraf aan in de cookie-instellingen',
      items: [
        { text: 'Het vakje Analytisch in de cookie-instellingen van de webshop staat vooraf aan zolang een bezoeker nog niets koos. Er wordt niets geladen voordat de bezoeker zelf op een knop drukt.' },
      ],
    },
    {
      version: '1.29.5',
      date: '2026-11-20',
      title: 'Microsoft Clarity beter te vinden in Beheer',
      items: [
        { text: 'Zoeken in Beheer op "clarity", "heatmap" of "cookiebanner" brengt je nu bij Webshop, waar de Clarity-instelling onder Google Analytics staat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.29.4',
      date: '2026-11-20',
      title: 'Cookiebanner volgens de AVG en Microsoft Clarity in de webshop',
      items: [
        { text: 'De webshop heeft een nieuwe cookiebanner: Accepteren en Weigeren zijn even duidelijk, bezoekers kiezen per categorie (Noodzakelijk of Analytisch) en kunnen hun keuze altijd wijzigen of intrekken via *Cookie-instellingen* onderaan de pagina.', for: ['beheer'] },
        { text: 'Microsoft Clarity staat in de webshop en laadt pas nadat de bezoeker Analytisch toestaat. Zet hem aan met je project-ID in Beheer > Webshop > Microsoft Clarity.', for: ['beheer'] },
      ],
    },
    {
      version: '1.29.3',
      date: '2026-11-20',
      title: 'Nieuwspunt over Uitbesteden alleen voor beheerders',
      items: [],
    },
    {
      version: '1.29.2',
      date: '2026-11-20',
      title: 'Ontvangst in de zijbalk opent direct Ontvangen',
      items: [
        { text: 'Vanuit de zijbalk opent Ontvangst nu direct het tabblad Ontvangen, ook als je al op de Orderpick-pagina staat.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.29.1',
      date: '2026-11-20',
      title: 'PDF-knop in Mijn portaal netjes op de rij',
      items: [
        { text: 'In Mijn portaal staat de PDF-knop van een factuur weer op één lijn met de rest van de rij.', for: ['portaal'] },
        { text: 'Het blok Contact onderaan Mijn portaal is weggehaald.', for: ['portaal'] },
      ],
    },
    {
      version: '1.29.0',
      date: '2026-11-20',
      title: 'Automatische controle op uitlijning van alle schermen',
      items: [],
    },
    {
      version: '1.28.9',
      date: '2026-11-20',
      title: 'Kleine uitlijnfouten op mobiel hersteld',
      items: [
        { text: 'Op een telefoon loopt de pagina AI-kosten (Beheer) en de tabbladbalk van Uitbesteden niet meer buiten het scherm, en lange productnamen in de webshop worden niet meer afgekapt midden in een woord.', for: ['beheer', 'uitbesteden'] },
      ],
    },
    {
      version: '1.28.8',
      date: '2026-11-20',
      title: 'Mooiere productkaarten in de webshop',
      items: [
        { text: 'Productkaarten in de webshop hebben een nieuw ontwerp: foto\'s op een vaste hoogte met het voorraadlabel erop, titel, variantkeuze, prijs en winkelwagenknop staan in elke kaart op dezelfde plek, en op de home staan de producten in een raster van vier kolommen.' },
      ],
    },
    {
      version: '1.28.7',
      date: '2026-11-20',
      title: 'Eigen Over ons-tekst uit Beheer in de nieuwe opmaak',
      items: [
        { text: 'Een eigen tekst voor Over ons uit Beheer staat nu ook in het nieuwe ontwerp van de webshop.' },
      ],
    },
    {
      version: '1.28.6',
      date: '2026-11-20',
      title: 'Nieuw ontwerp voor de pagina Over ons in de webshop',
      items: [
        { text: 'De pagina Over ons in de webshop heeft een nieuw ontwerp met bedrijfsgegevens en een contactblok.' },
      ],
    },
    {
      version: '1.28.5',
      date: '2026-11-20',
      title: 'Offertes-script opgesplitst',
      items: [],
    },
    {
      version: '1.28.4',
      date: '2026-11-20',
      title: 'Werkorders-scherm opgesplitst in meerdere bestanden',
      items: [],
    },
    {
      version: '1.28.3',
      date: '2026-11-20',
      title: 'Tenantfilter op gastaccount bij ingediende tekening',
      items: [],
    },
    {
      version: '1.28.2',
      date: '2026-11-20',
      title: 'Artikelen-scherm in kleinere bestanden',
      items: [],
    },
    {
      version: '1.28.1',
      date: '2026-11-20',
      title: 'Geen onterechte webshopsync-waarschuwing meer',
      items: [
        { text: 'Bewaking waarschuwt niet meer dat de webshop "al uren niet gesynchroniseerd" is als de koppeling bewust maar één keer per nacht synchroniseert.', for: ['beheer'] },
      ],
    },
    {
      version: '1.28.0',
      date: '2026-11-20',
      title: 'Gegevenslaag opgesplitst',
      items: [],
    },
    {
      version: '1.27.9',
      date: '2026-11-20',
      title: 'Mail via Microsoft Graph versturen na automatisch instellen',
      items: [
        { text: 'Mailen via Microsoft Graph lukt nu ook direct na het instellen: een net verleende machtiging werd soms nog niet herkend. De foutmeldingen noemen nu de gebruikte afzender en dat een nieuwe machtiging tot ongeveer 15 minuten kan duren.', for: ['beheer'] },
      ],
    },
    {
      version: '1.27.8',
      date: '2026-11-20',
      title: 'Voorraadcode opgesplitst',
      items: [],
    },
    {
      version: '1.27.7',
      date: '2026-11-20',
      title: 'Serverroutes verdeeld over bestanden',
      items: [],
    },
    {
      version: '1.27.6',
      date: '2026-11-20',
      title: 'Drive-back-uproutes naar eigen bestand',
      items: [],
    },
    {
      version: '1.27.5',
      date: '2026-11-20',
      title: 'Rollenroutes naar eigen bestand',
      items: [],
    },
    {
      version: '1.27.4',
      date: '2026-11-19',
      title: 'Leveranciers met backup instellen en terugzien',
      items: [
        { text: 'Bij een artikel zet je de leveranciers nu in volgorde (voorkeur, backup 1, backup 2) en geef je per leverancier aan of het artikel leverbaar is.', for: ['voorraad'] },
        { text: 'Het bestelvoorstel en de inkooporder laten zien als er bij een backup wordt besteld, met het meerprijsverschil ten opzichte van de voorkeur.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.27.3',
      date: '2026-11-19',
      title: 'Meerdere leveranciers per artikel met backup',
      items: [
        { text: 'Een artikel kan meerdere leveranciers hebben met een eigen artikelnummer en inkoopprijs, in volgorde van prioriteit: voorkeur, backup 1, backup 2.', for: ['voorraad'] },
        { text: 'Per leverancier kun je zetten of het artikel leverbaar is. Is de voorkeursleverancier niet leverbaar, dan bestelt het bestelvoorstel automatisch bij de eerste backup, met het prijsverschil erbij.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.27.2',
      date: '2026-11-19',
      title: 'Telstaat en telformulier als pdf',
      items: [
        { text: 'Bij een voorraadtelling kun je nu een telstaat als pdf downloaden (ook met alleen de verschillen) voor de boekhouding.' },
        { text: 'Voor tellen op papier is er een blanco telformulier: per locatie een blad met de artikelen en een leeg vak, zonder verwacht aantal of prijs.' },
      ],
    },
    {
      version: '1.27.1',
      date: '2026-11-19',
      title: 'Mail via Microsoft Graph automatisch instellen werkt weer',
      items: [
        { text: 'Automatisch instellen van Microsoft Graph-mail (Beheer > Instellingen > E-mail) werkt weer: Microsoft weigerde de eerder gebruikte inlog-app. Bij een fout staat er nu een duidelijke melding met verwijzing naar de handleiding in hetzelfde scherm.', for: ['beheer'] },
      ],
    },
    {
      version: '1.27.0',
      date: '2026-11-19',
      title: 'Artikelscherm overzichtelijker',
      items: [
        { text: 'Het artikelscherm is opnieuw ingedeeld: Gegevens staan in groepen naast elkaar (Basis, Prijzen en prijsbepaling, Voorraad en locatie, Verpakking en staffel, Webshop) en Mutatie boeken is een compacte balk over de volle breedte.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.26.9',
      date: '2026-11-19',
      title: 'Voorraad tellen in de orderpick-app',
      items: [
        { text: 'Magazijnmedewerkers kunnen in de orderpick-app voorraad tellen: kies een locatie, scan of tik het artikel aan en vul het getelde aantal in. Je ziet niet hoeveel er volgens de administratie ligt.' },
      ],
    },
    {
      version: '1.26.8',
      date: '2026-11-19',
      title: 'Voorraadtelling in Artikelen',
      items: [
        { text: 'Nieuw tabblad Telling bij Artikelen: een jaarlijkse of tussentijdse voorraadtelling starten, de voortgang per locatie volgen, regels met een groot verschil laten hertellen, afsluiten en alles als Excel downloaden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.26.7',
      date: '2026-11-19',
      title: 'Voorraadtelling (jaartelling) voorbereid',
      items: [
        { text: 'De voorraadtelling voor de boekhouding is voorbereid: een telling bevriest de lijst op een peildatum, tellers tellen blind per locatie en afsluiten boekt de verschillen. De schermen volgen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.26.6',
      date: '2026-11-19',
      title: 'Verkoopprijs volgt de factor automatisch',
      items: [
        { text: 'De verkoopprijs van artikelen met prijs volgens factor wordt automatisch bijgewerkt bij een nieuwe inkoopprijs of een andere factor. Prijsvoorstellen en goedkeuren zijn vervallen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.26.5',
      date: '2026-11-19',
      title: 'Strengere limieten op herstel- en bevestigingsmails',
      items: [
        { text: 'De webshop beperkt nu hoe vaak één e-mailadres een wachtwoordherstelmail kan krijgen en hoe vaak een account een nieuwe bevestigingsmail kan aanvragen.' },
      ],
    },
    {
      version: '1.26.4',
      date: '2026-11-19',
      title: 'Nieuwe productkaarten in de webshop',
      items: [
        { text: 'Productkaarten in de webshop zijn compacter en even hoog: geen grote witte vlakken meer, de keuzelijst voor uitvoeringen staat netjes onder de naam en de knop *In winkelwagen* past op elke kaart (op een telefoon als winkelwagenicoon).' },
      ],
    },
    {
      version: '1.26.3',
      date: '2026-11-19',
      title: 'Offertes in bulk mailen',
      items: [
        { text: 'In het offerteoverzicht kun je meerdere offertes aanvinken en in één keer per e-mail versturen. Elke klant krijgt het standaardbericht met de link; vooraf zie je het aantal en offertes zonder e-mailadres worden overgeslagen.', for: ['offertes'] },
      ],
    },
    {
      version: '1.26.2',
      date: '2026-11-19',
      title: 'Bulkacties in de factuurlijst',
      items: [
        { text: 'In het factuuroverzicht kun je meerdere facturen aanvinken, ze in één keer per e-mail versturen en de selectie naar Excel exporteren.', for: ['facturen'] },
      ],
    },
    {
      version: '1.26.1',
      date: '2026-11-19',
      title: 'Conceptfactuur klaar zodra een werkorder Gereed is',
      items: [
        { text: 'Zet je een werkorder op Gereed, dan staat er meteen een conceptfactuur klaar met de offerteregels, uren en materiaal. Je controleert hem en maakt hem zelf definitief. Uit te zetten bij Facturen > Instellingen.', for: ['facturen'] },
      ],
    },
    {
      version: '1.26.0',
      date: '2026-11-19',
      title: 'AVG-inzage en wissen per persoon',
      items: [
        { text: 'Op de klantkaart staat een kaart Privacy (AVG): met één klik een Excel met alle persoonsgegevens van de klant (inzage), en een wisfunctie die de gegevens anonimiseert na bevestiging met de naam van de klant. Definitieve facturen en de stukken waarop ze rusten blijven zeven jaar bewaard.', for: ['beheer'] },
      ],
    },
    {
      version: '1.25.9',
      date: '2026-11-19',
      title: 'SQLite is uit het systeem gehaald',
      items: [
        { text: 'De app draait alleen nog op PostgreSQL. Back-ups hebben een nieuw formaat; oude back-ups (SQLite) kunnen niet meer in de app worden teruggezet.', for: ['beheer'] },
      ],
    },
    {
      version: '1.25.8',
      date: '2026-11-19',
      title: 'Graph-mail automatisch instellen',
      items: [
        { text: 'Graph-mail stel je automatisch in: je krijgt een Microsoft-code en -link, logt in als globale beheerder en de app maakt zelf de registratie, de machtiging en het geheim aan.', for: ['beheer'] },
        { text: 'Een maand voordat het clientgeheim van de Graph-mail verloopt (en zodra het verlopen is) geeft Bewaking een melding.', for: ['beheer'] },
      ],
    },
    {
      version: '1.25.7',
      date: '2026-11-19',
      title: 'KPI\'s op het dashboard zelf kiezen',
      items: [
        { text: 'Kies zelf welke KPI\'s je op het dashboard ziet, in welke volgorde en over welke periode (Beheer > Modules > Dashboard: KPI\'s). Er zijn nu ook KPI\'s voor gefactureerde omzet, geaccepteerde offertes, open werkorders, webshopbestellingen, voorraad onder het minimum en inkooporders onderweg. Bezetting staat standaard uit.', for: ['beheer'] },
      ],
    },
    {
      version: '1.25.6',
      date: '2026-11-19',
      title: 'Offertesjablonen',
      items: [
        { text: 'Offertesjablonen: kies in de offerte een sjabloon met een vaste inleiding, voorwaarden en standaardregels (bijv. voorrijkosten) in plaats van alles te typen. De beheerder bewaart een offerte als sjabloon met één klik.', for: ['offertes'] },
      ],
    },
    {
      version: '1.25.5',
      date: '2026-11-19',
      title: 'Hoofdbeheer-routes in eigen bestand',
      items: [],
    },
    {
      version: '1.25.4',
      date: '2026-11-19',
      title: 'Bulkacties in de artikelenlijst',
      items: [
        { text: 'In de artikelenlijst kun je meerdere artikelen aanvinken en in één keer archiveren of er etiketten voor printen (aantal per artikel en sjabloon te kiezen).', for: ['voorraad'] },
      ],
    },
    {
      version: '1.25.3',
      date: '2026-11-19',
      title: 'Servertaken alleen tonen als er iets openstaat',
      items: [
        { text: 'Het blok Servertaken onder Updates verschijnt alleen nog als er een taak openstaat; afgeronde taken staan ingeklapt onderaan. Vinkje en titel staan nu links uitgelijnd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.25.2',
      date: '2026-11-19',
      title: 'Offertes volgen zichzelf op',
      items: [
        { text: 'Offerte-opvolging: heeft een klant niet gereageerd op een gemailde offerte, dan stuurt AquaTech na het ingestelde aantal dagen vanzelf een vriendelijke herinnering met de knop naar de offerte. Instellen onder Beheer > Instellingen > Offerte-opvolging (standaard uit).', for: ['beheer'] },
      ],
    },
    {
      version: '1.25.1',
      date: '2026-11-19',
      title: 'Bulkacties in de offertelijst',
      items: [
        { text: 'In het offerteoverzicht kun je meerdere offertes aanvinken: exporteer alleen de selectie naar Excel of sluit alle open offertes in één keer af als afgewezen.', for: ['offertes'] },
      ],
    },
    {
      version: '1.25.0',
      date: '2026-11-19',
      title: 'Beheer-code overzichtelijker opgedeeld',
      items: [],
    },
    {
      version: '1.24.9',
      date: '2026-11-19',
      title: 'MCP-tools in kleinere bestanden',
      items: [],
    },
    {
      version: '1.24.8',
      date: '2026-11-19',
      title: 'Webshop-kop netjes uitgelijnd',
      items: [],
    },
    {
      version: '1.24.7',
      date: '2026-11-19',
      title: 'Eén zoekveld voor alles',
      items: [
        { text: 'Bovenaan de zijbalk staat nu een zoekveld (sneltoets Ctrl+K of /) dat in één keer klanten, offertes, werkorders, facturen en artikelen doorzoekt, op naam, nummer, adres of artikelcode. Je ziet alleen de soorten waar je het recht voor hebt; een klik opent het item direct.', for: ['offertes', 'werkorders', 'facturen', 'voorraad', 'klanten'] },
      ],
    },
    {
      version: '1.24.6',
      date: '2026-11-19',
      title: 'Klanten zoeken houdt de server niet meer op',
      items: [],
    },
    {
      version: '1.24.5',
      date: '2026-11-19',
      title: 'Automatische betalingsherinneringen en aanmaningen',
      items: [
        { text: 'AquaTech mailt de klant nu automatisch een betalingsherinnering en aanmaningen als een factuur over de vervaldatum is. Je stelt het in onder Beheer > Modules > Facturen: betalingsherinneringen (aan/uit, na hoeveel dagen per stap). Standaard staat het uit.', for: ['facturen', 'beheer'] },
        { text: 'Op de factuur zie je welke herinnering of aanmaning is verstuurd, en in de lijst staat de laatste stap bij de status.', for: ['facturen'] },
        { text: 'Op de klantkaart zet je de automatische herinneringen voor één klant uit.', for: ['facturen', 'klanten'] },
        { text: 'De teksten van de herinnering en aanmaningen pas je aan onder Mail-opmaak (groep Facturen).', for: ['beheer'] },
      ],
    },
    {
      version: '1.24.4',
      date: '2026-11-19',
      title: 'Draaiboek voor de verhuizing naar een VPS',
      items: [
        { text: 'Beheer > Systeem heeft een afvinkbaar draaiboek voor de verhuizing naar een VPS: voorbereiden, inrichten, proefverhuizing, verhuisdag, controle en terugvallen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.24.3',
      date: '2026-11-19',
      title: 'Kengetallen op het beheerdersdashboard',
      items: [
        { text: 'Het startscherm toont voor beheerders vier kengetallen: openstaand bedrag, vervallen facturen, open offertes en de bezetting van deze week.', for: ['beheer'] },
      ],
    },
    {
      version: '1.24.2',
      date: '2026-11-19',
      title: 'Betaallink in de factuurmail',
      items: [
        { text: 'De factuurmail bevat een link waarmee de klant de factuur direct online kan betalen (iDEAL en andere methodes via Mollie), ook zonder in te loggen. Na betaling staat de factuur automatisch op betaald.', for: ['facturen'] },
      ],
    },
    {
      version: '1.24.1',
      date: '2026-11-19',
      title: 'Mail versturen via Microsoft 365 (Graph)',
      items: [
        { text: 'Mail kan nu via Microsoft 365 (Graph) worden verstuurd in plaats van SMTP. Dat gaat over HTTPS, dus een geblokkeerde mailpoort bij de internetprovider is geen probleem meer. In Beheer > Instellingen > E-mail staat een stappenplan voor de app-registratie in Microsoft Entra, inclusief het beperken van de app tot één mailbox.', for: ['beheer'] },
      ],
    },
    {
      version: '1.24.0',
      date: '2026-11-19',
      title: 'Kleiner image en opgeschoonde documentatie',
      items: [],
    },
    {
      version: '1.23.9',
      date: '2026-11-19',
      title: 'Servertaken als afvinklijst',
      items: [
        { text: 'Commando\'s die op de server uitgevoerd moeten worden staan nu in Beheer > Systeem > Updates als afvinklijst, met één vast commando en een kopieerknop. Het dashboard toont wat nog openstaat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.23.8',
      date: '2026-11-19',
      title: 'Duidelijkere mailfouten bij de testmail',
      items: [
        { text: 'Als de testmail of een andere mail niet lukt, noemt de melding nu de mailserver en poort en zegt ze wat er mis is: geen antwoord (vaak een geblokkeerde poort), geweigerde verbinding of onbekende servernaam.', for: ['beheer'] },
      ],
    },
    {
      version: '1.23.7',
      date: '2026-11-19',
      title: 'Lange back-uplijsten klappen in',
      items: [
        { text: 'De lijst met back-ups en de lijsten bij Back-ups naar Google Drive (bestanden en logboek) tonen nu de nieuwste vijf regels, met de knop "Toon alle" voor de rest.', for: ['beheer'] },
      ],
    },
    {
      version: '1.23.6',
      date: '2026-11-19',
      title: 'Facturen online betalen in het klantportaal',
      items: [
        { text: 'In het klantportaal staat nu het blok Facturen met uw definitieve en betaalde facturen, met een PDF per factuur.' },
        { text: 'Staat online betalen aan, dan betaalt u een openstaande factuur met de knop "Nu betalen" via iDEAL of een andere methode van Mollie. Na de betaling staat de factuur meteen op betaald, ook bij de debiteuren van het bedrijf.' },
      ],
    },
    {
      version: '1.23.5',
      date: '2026-11-19',
      title: 'Meldingenbelletje met teller in de kopbalk',
      items: [
        { text: '[voorraad] In de kopbalk staat nu een belletje met het aantal openstaande taken (bestellingen verwerken, bestelvoorstellen, prijsvoorstellen). Een klik toont de lijst en brengt je direct naar het juiste scherm; bij één openstaand punt ga je meteen naar dat punt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.23.4',
      date: '2026-11-19',
      title: 'Snellere en stabielere testsuite',
      items: [],
    },
    {
      version: '1.23.3',
      date: '2026-11-19',
      title: 'Logboek: herhaalde meldingen als één regel',
      items: [
        { text: 'In het Logboek staat een herhaalde melding (bijvoorbeeld een trage taak of stilstand) nu als één regel met het aantal en de eerste en laatste keer, ook in de Excel-export.', for: ['beheer'] },
      ],
    },
    {
      version: '1.23.2',
      date: '2026-11-19',
      title: 'Openstaande taken op het dashboard',
      items: [
        { text: 'Op het startscherm staat nu een blok "Openstaande taken" met de binnengekomen webshopbestellingen die nog niet verzonden zijn (de oudste vijf, met link naar elke bestelling).', for: ['beheer'] },
        { text: 'Hetzelfde blok toont de bestelvoorstellen die klaarstaan bij lage voorraad, artikelen onder het minimum zonder voorkeursleverancier en open prijsvoorstellen. Zonder openstaande taken verdwijnt het blok.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.23.1',
      date: '2026-11-19',
      title: 'Snellere pagina\'s door verkleinde scripts en stijlen',
      items: [
        { text: 'Pagina\'s laden sneller: de scripts en stijlen van de app zijn verkleind.' },
      ],
    },
    {
      version: '1.23.0',
      date: '2026-11-19',
      title: 'Handmatig controleren op updates',
      items: [
        { text: 'In Beheer > Systeem > Updates kun je nu met één klik controleren of er een nieuwe versie klaarstaat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.22.9',
      date: '2026-11-19',
      title: 'Rustigere kop in de webshop',
      items: [],
    },
    {
      version: '1.22.8',
      date: '2026-11-19',
      title: 'Webshopsynchronisatie standaard één keer per nacht',
      items: [
        { text: 'De volledige vergelijking met de webshop draait nu standaard één keer per nacht in plaats van elke 10 minuten. In Beheer > Webshop kies je ook elk uur of elke 10 minuten.', for: ['beheer'] },
      ],
    },
    {
      version: '1.22.7',
      date: '2026-11-19',
      title: 'Google-verificatie voor de webshop',
      items: [],
    },
    {
      version: '1.22.6',
      date: '2026-11-19',
      title: 'Nieuw ontwerp voor de winkelwagen van de webshop',
      items: [
        { text: 'De winkelwagen in de webshop is overzichtelijker: de regels staan in een nette kaart, het totaal valt beter op en de knop "Naar afrekenen" is groot en makkelijk te raken, ook op mobiel.' },
      ],
    },
    {
      version: '1.22.5',
      date: '2026-11-19',
      title: 'Orderpick: wisselen tussen Picken en Ontvangen werkt weer',
      items: [
        { text: 'Van Ontvangen terug naar Picken laat nu alleen het pickscherm zien, in plaats van beide schermen onder elkaar.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.22.4',
      date: '2026-11-19',
      title: 'Nieuw ontwerp voor de productpagina van de webshop',
      items: [
        { text: 'De productpagina in de webshop is overzichtelijker: grotere foto, duidelijke prijs en voorraad en een hoge winkelwagenknop die ook op mobiel makkelijk te raken is.' },
      ],
    },
    {
      version: '1.22.3',
      date: '2026-11-19',
      title: 'Stappenplan voor Google Drive-back-ups',
      items: [
        { text: 'Beheer > Systeem > Back-ups naar Google Drive heeft bovenaan een stappenplan om de Google-app in te stellen, en de velden staan netjes op één lijn.', for: ['beheer'] },
      ],
    },
    {
      version: '1.22.2',
      date: '2026-11-19',
      title: 'Nieuw ontwerp voor de categoriepagina van de webshop',
      items: [
        { text: 'Categoriepagina\'s in de webshop zijn rustiger en overzichtelijker: grotere productkaarten met duidelijke prijs en voorraad, nette filters en grotere knoppen op mobiel.' },
      ],
    },
    {
      version: '1.22.1',
      date: '2026-11-19',
      title: 'Prijsvoorstel goedkeuren bij het artikel',
      items: [
        { text: 'Na een nieuwe inkoopprijs zie je bij het artikel direct "Nieuwe verkoopprijs voorgesteld: oud → nieuw" met de knoppen Goedkeuren en Negeren. In de artikellijst staat een label Voorstel bij de verkoopprijs. De prijs verandert nooit vanzelf.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.22.0',
      date: '2026-11-19',
      title: 'Tabellen op mobiel houden de artikelkolom in beeld',
      items: [
        { text: 'Op een telefoon blijft in alle tabellen de eerste kolom (artikel, nummer of naam) links staan als je de rest opzij schuift, zodat je altijd ziet om welk item het gaat.' },
      ],
    },
    {
      version: '1.21.9',
      date: '2026-11-19',
      title: 'Levertijd zichtbaar in shop, mail en Beheer',
      items: [
        { text: 'De webshop toont bij een artikel in gewone taal welke levermethode bij welk aantal geldt, bijvoorbeeld "pallet vanaf 100 stuks".' },
        { text: 'De bestelpagina en de orderbevestigingsmail noemen de verwachte levertijd, steeds als indicatie en niet als toezegging.' },
        { text: 'Bij een webshopbestelling staan de levermethode en de levertijd bij het bestellen, ook in de Excel-export.', for: ['beheer'] },
        { text: 'Bij een artikel toont Beheer per levermethode de aantallen en de levertijd, op voorraad en niet op voorraad.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.21.8',
      date: '2026-11-19',
      title: 'Miniaturen van artikelfoto\'s maken ook in Safari',
      items: [
        { text: '*Afbeeldingen en miniaturen* maakt de miniaturen nu ook in Safari (iPhone, iPad, Mac). Safari kan geen WebP maken, dus daar wordt de miniatuur een JPEG. Bij een eerdere poging gemaakte afbeeldingen krijgen bij een nieuwe run alsnog hun miniatuur.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.21.7',
      date: '2026-11-19',
      title: 'Logboek in Beheer',
      items: [
        { text: 'Nieuw: Beheer > Systeem > Logboek. Zoek op foutcode of verzoek-id en filter op niveau, bron en periode; exporteren naar Excel kan ook. De bewaartermijn van het logboek stel je in bij Sessies en bewaartermijnen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.21.6',
      date: '2026-11-19',
      title: 'Centraal logboek voor fouten en traagheid',
      items: [
        { text: 'Fouten, trage verzoeken en storingen worden nu bewaard in een centraal logboek (zoeken en bekijken in Beheer volgt). Elke foutmelding noemt ook een verzoek-id, zodat de beheerder precies kan terugvinden wat er gebeurde.', for: ['beheer'] },
      ],
    },
    {
      version: '1.21.5',
      date: '2026-11-19',
      title: 'Afbeeldingen uit de oude webshop overnemen werkt ook met AVIF',
      items: [
        { text: '*Afbeeldingen en miniaturen* neemt nu ook de foto\'s over die de oude webshop als AVIF aanbiedt (dat waren alle foto\'s). Je browser zet ze om naar JPEG en maakt meteen de miniatuur. Een eerdere poging die alles als mislukt toonde, kun je gewoon opnieuw starten.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.21.4',
      date: '2026-11-18',
      title: 'Startpagina van de webshop laadt veel lichter',
      items: [
        { text: 'De grote afbeeldingen op de startpagina van de webshop (hoofdbanner, banners en het zakelijke blok) zijn nu ongeveer 70 procent kleiner, op een telefoon nog meer. De pagina laadt daardoor merkbaar sneller.' },
      ],
    },
    {
      version: '1.21.3',
      date: '2026-11-18',
      title: 'Snellere productkaartjes met miniaturen',
      items: [
        { text: 'Productkaartjes in de webshop gebruiken nu een kleine miniatuur van de foto (ongeveer een tiende van de grootte), zodat overzichten sneller laden, vooral op een telefoon. Nieuwe foto\'s krijgen er automatisch een. Voor bestaande foto\'s klik je onder Artikelen op *Afbeeldingen en miniaturen*.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.21.2',
      date: '2026-11-18',
      title: 'Webshop is na een update meteen snel',
      items: [
        { text: 'Na een update of herstart warmt de webshop zichzelf op, zodat de eerste bezoekers niet 1 tot 3 seconden extra wachten.' },
      ],
    },
    {
      version: '1.21.1',
      date: '2026-11-18',
      title: 'Webshop opent ook na een rustig moment snel',
      items: [
        { text: 'De webshop opent nu ook voor de eerste bezoeker na een rustig moment snel: pagina\'s wachten niet meer op het opnieuw opbouwen van het assortiment.' },
      ],
    },
    {
      version: '1.21.0',
      date: '2026-11-18',
      title: 'Mail-opmaak en mailteksten zelf instellen',
      items: [
        { text: 'Nieuw: Beheer > Mail-opmaak. Stel het logo, de kleuren en de voettekst van je e-mails in en pas per soort mail het onderwerp en de tekst aan (orderbevestiging, verzending, retour, betalingsherinnering, account, inkooporder). Je ziet meteen een voorbeeld en kunt een testmail naar jezelf sturen.', for: ['beheer'] },
        { text: 'Alle mails aan klanten staan nu in de huisstijl van je organisatie, met je logo erin.' },
      ],
    },
    {
      version: '1.20.2',
      date: '2026-11-18',
      title: 'Betalingsherinnering ook voor gasten en inkooporders mailen',
      items: [
        { text: 'Een bestelde inkooporder stuur je met één knop (*Versturen naar leverancier*) per e-mail naar de leverancier. Je ziet eerst de ontvanger, het onderwerp en de tekst en kunt ze aanpassen; de inkooporder gaat als PDF mee. Er gaat nooit iets vanzelf weg, en op de order staat wanneer en naar wie hij is verstuurd.', for: ['voorraad'] },
        { text: 'Ook wie als gast bestelt en de online betaling niet afrondt, krijgt na een uur één herinnering met een link om af te rekenen, op het adres dat bij het afrekenen is ingevuld.' },
      ],
    },
    {
      version: '1.20.1',
      date: '2026-11-18',
      title: 'Tabellen kloppen op de telefoon en producttekst bij het artikel',
      items: [
        { text: 'Tabellen (zoals de prijshistorie en voorraadlagen van een artikel) blijven op de telefoon binnen hun kaart en scrollen zijdelings.' },
        { text: 'De producttekst van een artikel schrijf, controleer en keur je nu goed in het artikel zelf. Het tabblad Teksten blijft voor in bulk concepten schrijven en opent het artikel om te beoordelen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.20.0',
      date: '2026-11-18',
      title: 'Werkorders hangen aan een klant',
      items: [
        { text: 'Een werkorder hangt nu echt aan een klant uit de klantenlijst. In de werkorder kies je de klant (adres, e-mail en telefoon worden ingevuld) of ontkoppel je hem weer; de werkorder staat dan ook op de klantkaart.', for: ['werkorders', 'klanten'] },
        { text: 'Bestaande werkorders zijn gekoppeld via hun offerte of melding. Met *Koppel op naam* in het werkorderoverzicht koppel je de rest als de naam bij precies één klant past (alleen als je op de knop klikt, dus een bewuste ontkoppeling blijft staan); werkorders zonder klant krijgen het label *Niet gekoppeld* en zijn te filteren.', for: ['werkorders', 'klanten'] },
        { text: 'De AI-koppeling zet bij een werkorder de gekozen klant (klantId) nu ook echt vast.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.19.9',
      date: '2026-11-18',
      title: 'Drempelbedrag voor Offerte aanvragen instelbaar',
      items: [
        { text: 'In Beheer > Webshop > Betalen stel je in vanaf welk bedrag (excl. btw) een zakelijke klant in de winkelwagen een offerte kan aanvragen (standaard 500 euro), of zet je Offerte aanvragen helemaal uit.', for: ['beheer'] },
      ],
    },
    {
      version: '1.19.8',
      date: '2026-11-18',
      title: 'Eigen koopfunnelteller in de webshop',
      items: [
        { text: 'Webshopbestellingen heeft een tabblad Funnel: hoe vaak bezoekers een productpagina bekeken, iets in de winkelwagen legden, afrekenen openden, bestelden en online betaalden, met het aandeel ten opzichte van de vorige stap, per periode (7, 30, 90 dagen of 12 maanden) en met Excel-export. Het zijn aantallen, geen unieke bezoekers, en er wordt nooit bewaard wie het was.', for: ['beheer'] },
      ],
    },
    {
      version: '1.19.7',
      date: '2026-11-18',
      title: 'Offerte aanvragen en opnieuw bestellen in de webshop',
      items: [
        { text: 'Een zakelijke klant met een winkelwagen vanaf 500 euro excl. btw kan een offerte aanvragen in plaats van af te rekenen. Dat maakt een concept in Offertes (alleen zichtbaar voor medewerkers, bij "alle offertes") en je krijgt een mail. Je controleert het concept en verstuurt de offerte zelf.', for: ['beheer'] },
        { text: 'Klanten kunnen een eerdere bestelling met één klik opnieuw bestellen: de artikelen komen in de winkelwagen met de actuele prijzen en voorraad; wat niet meer te koop is wordt gemeld.' },
      ],
    },
    {
      version: '1.19.6',
      date: '2026-11-18',
      title: 'Planner promoten in de webshop',
      items: [
        { text: 'De webshop prijst de gratis planner aan: een blok "Ontwerp je beregening gratis, bestel de complete lijst" op de startpagina en in de beregeningscategorieën. Het blok verdwijnt als je de planner uitzet in de instellingen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.19.5',
      date: '2026-11-18',
      title: 'Herinnering bij niet afgeronde betaling',
      items: [
        { text: 'Een klant die een online betaling niet afrondt, krijgt na een uur één herinneringsmail met een link om alsnog te betalen, zolang de reservering loopt. Je zet dit uit in Beheer > Webshop > Betalen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.19.4',
      date: '2026-11-18',
      title: 'Zoeksuggesties en zoektermen zonder resultaat',
      items: [
        { text: 'In de webshop verschijnen onder het zoekveld na twee tekens een paar passende producten. Bezoekers komen zo sneller bij het goede artikel.', for: ['beheer'] },
        { text: 'Bij Webshopbestellingen staat een nieuw tabblad Zoektermen: wat bezoekers zochten zonder iets te vinden, met een Excel-export. Zo zie je welk artikel ontbreekt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.19.3',
      date: '2026-11-18',
      title: 'Beter zoeken in de webshop',
      items: [
        { text: 'Zoeken in de webshop zet de juiste treffer bovenaan: een exacte artikelnummer (ook met streepje of spatie) komt eerst. Vind je niets precies, dan zoekt de webshop ook op meervouden, verwante woorden (sproeier en sprinkler) en kleine typefouten.' },
      ],
    },
    {
      version: '1.19.2',
      date: '2026-11-18',
      title: 'Voorraad in de webshop en voorraadmelding',
      items: [
        { text: 'Bij een kleine voorraad toont de webshop nu "Nog 3 op voorraad". Is een artikel uitverkocht, dan kan een bezoeker zijn e-mailadres achterlaten en krijgt één mail zodra het weer te bestellen is; het adres wordt daarna gewist.' },
      ],
    },
    {
      version: '1.19.1',
      date: '2026-11-18',
      title: 'Winkelwagen en afrekenen duidelijker',
      items: [
        { text: 'De winkelwagen toont nu al de verzendkosten, de levertijd en hoeveel er nog aan gratis bezorging ontbreekt.' },
        { text: 'Bij het afrekenen kies je de verzendmethode uit kaarten met prijs en levertijd, en staat er een strook met levertijd, gratis-vanaf, bedenktijd en het telefoonnummer.' },
        { text: 'Het aantal in de winkelwagen wordt direct bijgewerkt en op een telefoon staat elke regel als kaart. Verder winkelen brengt je terug naar de laatst bekeken categorie.' },
        { text: 'Een zoekopdracht zonder resultaat geeft tips, de categorieën en ons telefoonnummer. Het blok Dropshipping zien alleen zakelijke klanten.' },
      ],
    },
    {
      version: '1.19.0',
      date: '2026-11-18',
      title: 'Producttekst laten schrijven door de AI',
      items: [
        { text: 'Nieuw tabblad Teksten bij Artikelen: de AI schrijft een concept van de omschrijving en de zoekmachineteksten, alleen met de gegevens die bij het artikel staan. Jij controleert en keurt goed; niets gaat vanzelf live.', for: ['voorraad'] },
        { text: 'Getallen, eenheden en beweringen (zoals keuren of garantie) in een concept die niet in de artikelgegevens staan worden gemarkeerd. Goedkeuren vraagt dan een uitdrukkelijke bevestiging.', for: ['voorraad'] },
        { text: 'Concepten schrijven kan voor één artikel of voor een selectie (bijvoorbeeld een categorie of alle artikelen zonder tekst); je keurt ze één voor één of in bulk goed of wijst ze af.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.18.1',
      date: '2026-11-18',
      title: 'Webshoppagina\'s bouwen met blokken',
      items: [
        { text: 'Nieuwe pagina\'s voor de webshop maak je nu zonder code in Beheer > Webshop-inhoud > Pagina\'s: bouw ze uit blokken (tekst, afbeelding, artikelen, veelgestelde vragen en een knop met tekst), zet ze in de gewenste volgorde en bekijk eerst het voorbeeld.', for: ['beheer'] },
        { text: 'Veelgestelde vragen op een pagina komen ook als gestructureerde gegevens (FAQPage) in de pagina, en pagina\'s met een korte omschrijving staan met die omschrijving in llms.txt (zodra de webshop is vrijgegeven voor zoekmachines).', for: ['beheer'] },
      ],
    },
    {
      version: '1.18.0',
      date: '2026-11-18',
      title: 'Levermethode en levertijd per artikel',
      items: [
        { text: 'Per artikel of productcategorie bepaal je welke bezorgmethodes mogen, met een aantalgrens (bijvoorbeeld vanaf 100 stuks alleen pallet). Een bestelling met artikelen die verschillende methodes vragen gaat met de zwaarste methode (pallet) mee.', for: ['beheer', 'voorraad'] },
        { text: 'Pallet en eigen transport kunnen een aantalstaffel krijgen naast de weegklassen. Per methode stel je de levertijd in, in kalender- of werkdagen.', for: ['beheer'] },
        { text: 'De webshop toont een indicatieve levertijd bij het product en bij het afrekenen; is die niet bekend, dan staat er "Levertijd op aanvraag". Een artikel kan een eigen levertijd hebben, en als het niet op voorraad is volgt de levertijd uit de inkooporder of de levertijd van de leverancier.' },
      ],
    },
    {
      version: '1.17.3',
      date: '2026-11-18',
      title: 'SEO-opties voor de webshop',
      items: [
        { text: 'Per artikel stel je nu een eigen titel en omschrijving voor zoekmachines in, plus het merk. Laat je ze leeg, dan maakt de webshop er zelf een goede van.', for: ['beheer', 'voorraad'] },
        { text: 'Ook categorieën (Webshop-inhoud > Menu) en pagina\'s krijgen een eigen titel voor zoekmachines.', for: ['beheer'] },
        { text: 'Nieuw: Beheer > Webshop > Zoekmachines. Zolang je dat niet aanzet, blijft de webshop onzichtbaar voor Google: elke pagina op noindex, robots.txt blokkeert alles en de sitemap bestaat niet. Zet het aan zodra de webshop live gaat.', for: ['beheer'] },
      ],
    },
    {
      version: '1.17.2',
      date: '2026-11-18',
      title: 'Pagina\'s openen niet meer vast tijdens de back-up',
      items: [
        { text: 'De dagelijkse back-up draait voortaan los van de app, zodat pagina\'s niet meer tientallen seconden kunnen blijven hangen terwijl de database wordt gekopieerd.', for: ['beheer'] },
      ],
    },
    {
      version: '1.17.1',
      date: '2026-11-14',
      title: 'Bestellen in de webshop zonder account',
      items: [
        { text: 'Klanten kunnen in de webshop afrekenen zonder account: alleen naam, e-mailadres en adres invullen en direct online betalen. Je volgt je bestelling met de persoonlijke link in de bevestigingsmail en kunt daar ook een retour aanvragen of de factuur downloaden.' },
        { text: 'Na de bestelling kan een klant alsnog een account maken door alleen een wachtwoord te kiezen; de bestelling staat dan in zijn account.' },
        { text: 'Onder Beheer > Webshop > Betalen staat een schakelaar *Bestellen zonder account toestaan*. Zakelijk bestellen, op rekening betalen en dropshipping blijven alleen met een account.', for: ['beheer'] },
      ],
    },
    {
      version: '1.17.0',
      date: '2026-11-14',
      title: 'Onzichtbare captcha op openbare formulieren',
      items: [
        { text: 'Nieuw in Beheer > Toegang & beveiliging: *Onzichtbare captcha*. Met een sleutel van Google reCAPTCHA v3 beschermt de app de inlogpagina, tekening indienen en de webshopformulieren (inloggen, registreren, wachtwoord vergeten, zakelijk aanvragen, afrekenen) tegen robots, zonder dat klanten iets hoeven te doen. Zonder sleutels werkt alles zoals voorheen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.16.9',
      date: '2026-11-14',
      title: 'Google Analytics in de webshop',
      items: [
        { text: 'Je kunt Google Analytics 4 aanzetten voor de webshop (Beheer > Webshop > Google Analytics). Bezoekers krijgen eerst een cookiemelding; zonder toestemming wordt er niets gemeten of van Google geladen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.16.8',
      date: '2026-11-14',
      title: 'Opmaak ook voor offerte, werkbon en klantdossier',
      items: [
        { text: 'De Documentopmaak uit Beheer geldt nu ook voor de offerte (ook de link die de klant opent), de werkbon en het klantdossier: logo, kopstijl, kleuren, lettertype en voettekst zijn overal gelijk.', for: ['beheer'] },
      ],
    },
    {
      version: '1.16.7',
      date: '2026-11-14',
      title: 'Opmaak van factuur en pakbon aanpassen',
      items: [
        { text: 'Nieuw in Beheer: Documentopmaak. Kies je eigen logo, de positie van het logo, een gekleurde of witte kop, de kleuren, het lettertype en een eigen voettekst voor de factuur en de pakbon. Het voorbeeld ernaast past zich meteen aan.', for: ['beheer'] },
      ],
    },
    {
      version: '1.16.6',
      date: '2026-11-14',
      title: 'Goederen ontvangen met de scanner in de orderpick-app',
      items: [
        { text: 'In de orderpick-app staat nu naast Picken het tabblad Ontvangen: kies een bestelde inkooporder of scan het ordernummer, de leveranciersreferentie of een artikel, scan de artikelen, bevestig de aantallen en boek de ontvangst. Een deel ontvangen kan ook; de rest blijft open staan.', for: ['orderpick'] },
        { text: 'Na het ontvangen worden wachtende backorders van webshopbestellingen die nu kunnen worden verzonden meteen weer klaargezet onder Picken.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.16.5',
      date: '2026-11-14',
      title: 'Plan uit de AI-koppeling omzetten naar offerte of werkorder',
      items: [
        { text: 'Via Claude of ChatGPT kun je een gemaakt beregeningsplan nu direct omzetten naar een concept-offerte (materiaal, arbeid en voorrijkosten) of een nieuwe werkorder; je controleert alles daarna in AquaTech.', for: ['plannen', 'offertes', 'werkorders'] },
      ],
    },
    {
      version: '1.16.4',
      date: '2026-11-14',
      title: 'Beregeningsplan maken via de AI-koppeling',
      items: [
        { text: 'Geef Claude of ChatGPT een tekening of foto van de tuin: de AI leest de vlakken af en AquaTech maakt er een beregeningsplan van met sproeiers, zones en een stuklijst met jouw prijzen. Je krijgt een verslag met aandachtspunten om in de chat na te kijken en bij te sturen; het plan staat als concept in de Beregeningsplanner. Je moet de AI-koppeling opnieuw koppelen om dit te kunnen gebruiken.', for: ['plannen'] },
      ],
    },
    {
      version: '1.16.3',
      date: '2026-11-14',
      title: 'Rapporten als Excel via de AI-koppeling',
      items: [
        { text: 'Via Claude of ChatGPT kun je nu een urenstaat, de openstaande facturen of een voorraadlijst als Excel-bestand laten maken. Je krijgt een link die 15 minuten werkt, alleen voor jou en alleen als je in AquaTech bent ingelogd. Je moet de AI-koppeling opnieuw koppelen om dit te kunnen gebruiken.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.16.2',
      date: '2026-11-14',
      title: 'Uren en materiaal boeken via de AI-koppeling',
      items: [
        { text: 'Via Claude of ChatGPT kun je nu uren en verbruikt materiaal op een werkorder boeken, op je eigen naam. Bij twijfel of een dubbele boeking vraagt de AI eerst terug. In AquaTech kun je de regels gewoon wijzigen of verwijderen. Je moet de AI-koppeling opnieuw koppelen om dit te kunnen gebruiken.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.16.1',
      date: '2026-11-14',
      title: 'Concept-werkorder via de AI-koppeling',
      items: [
        { text: 'Via Claude of ChatGPT kun je nu een werkorder laten klaarzetten, bijvoorbeeld voor onderhoud of een reparatie. Hij staat als Nieuw klaar, zonder planning en zonder uitvoerder; jij plant hem zelf in. Je moet de AI-koppeling opnieuw koppelen om dit te kunnen gebruiken.', for: ['werkorders'] },
      ],
    },
    {
      version: '1.16.0',
      date: '2026-11-13',
      title: 'Bewaking en meldingen bij storingen',
      items: [
        { text: 'Nieuw in Beheer > Systeem > Bewaking: de app controleert zelf of de database, back-ups, updates en koppelingen (Google Drive, mail, Mollie, Visma, webshop, AI) werken en meldt een storing per e-mail of webhook, met een herstelmelding en herinneringen.', for: ['beheer'] },
        { text: 'Een extern heartbeat-adres laat je weten als de app of de server zelf uitvalt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.15.7',
      date: '2026-11-13',
      title: 'Automatische bestelvoorstellen',
      items: [
        { text: 'Zakt een artikel onder de minimumvoorraad, dan zet AquaTech elk uur per voorkeursleverancier een concept-inkooporder klaar. Je ziet ze onder Inkoop > Bestelvoorstel, met een label Voorstel bij de Inkooporders. Er wordt nooit iets besteld zonder jouw goedkeuring: goedkeuren, aanpassen of per artikel op "Niet bestellen" zetten.' },
        { text: 'Wat al onderweg is en wat op backorder staat telt mee, zodat niets dubbel wordt besteld. Uitzetten kan in Beheer > Modules > Artikelen: bestelvoorstellen.' },
      ],
    },
    {
      version: '1.15.6',
      date: '2026-11-13',
      title: 'Vijvers en huizen aan de tuinrand beter herkend zonder AI',
      items: [
        { text: 'Plannen lezen zonder AI herkent een lichtblauwe vijver nu als water en een huis dat tegen de rand van de tuin staat als bebouwing.' },
      ],
    },
    {
      version: '1.15.5',
      date: '2026-11-13',
      title: 'Betere herkenning van huis en terras zonder AI',
      items: [
        { text: 'Plannen lezen zonder AI herkent een woning (wit vak met omtrek) en egale terrassen (baksteen, hout) nu als verharding in plaats van als beplanting of niets, zodat daar geen sproeiers of druppelslang komen.' },
      ],
    },
    {
      version: '1.15.4',
      date: '2026-11-13',
      title: 'Verzonnen tuinplannen om de herkenning te meten',
      items: [],
    },
    {
      version: '1.15.3',
      date: '2026-11-13',
      title: 'Tekeningen bewaren om de herkenning te verbeteren',
      items: [
        { text: 'Nieuwe instelling *Tekeningen bewaren om de herkenning te verbeteren* (Beheer → Koppelingen → AI-herkenning, standaard uit). Bij een goedgekeurd plan bewaart de app dan de tekening (versleuteld) en het eindplan, zodat de planner zonder AI steeds beter plannen kan lezen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.15.2',
      date: '2026-11-13',
      title: 'Meetlat voor de planherkenning zonder AI',
      items: [],
    },
    {
      version: '1.15.1',
      date: '2026-11-13',
      title: 'Compactere webshopkop op mobiel',
      items: [
        { text: 'Op de telefoon staan logo, klantenservice, beheer, account en winkelwagen van de webshop nu op één rij met de zoekbalk er direct onder; de mededelingenbalk is kleiner.' },
      ],
    },
    {
      version: '1.15.0',
      date: '2026-11-13',
      title: 'Orderregels afzonderlijk terugzetten uit een back-up',
      items: [
        { text: 'Beheer > Terugzetten uit back-up: bij een offerte of webshopbestelling kun je nu ook losse regels terugzetten (een verwijderde of gewijzigde regel), zonder de rest van het record aan te raken. Het totaal wordt opnieuw berekend en bij een bestelling volgt de voorraadreservering. Een bestelling die al in behandeling is (verzonden, deels geleverd of online betaald) en een geaccordeerde offerte blijven met rust.', for: ['beheer'] },
      ],
    },
    {
      version: '1.14.9',
      date: '2026-11-13',
      title: 'Terugzetten uit een back-up (deels of per record)',
      items: [
        { text: 'Beheer > Terugzetten uit back-up: open een back-up (alleen lezen), zoek een offerte, werkorder, factuur, bestelling, inkooporder, artikel, leverancier, klant of tuinplan en zet hem terug, helemaal of alleen de velden die je kiest. Je ziet eerst precies wat er verandert, en vóór het terugzetten wordt automatisch een nieuwe back-up gemaakt. Je bevestigt met je wachtwoord.', for: ['beheer'] },
      ],
    },
    {
      version: '1.14.8',
      date: '2026-11-13',
      title: 'Back-ups automatisch naar Google Drive',
      items: [
        { text: 'Beheer > Back-ups naar Google Drive: elke nieuwe back-up wordt automatisch (versleuteld) naar je eigen Google Drive gekopieerd. Je verbindt eenmalig met Google, kiest de mapnaam en hoeveel back-ups er blijven staan, en ziet daar ook de bestanden op Drive en een logboek. Gaat er iets mis, dan zie je een waarschuwing.', for: ['beheer'] },
      ],
    },
    {
      version: '1.14.7',
      date: '2026-11-13',
      title: 'Database naar een eigen PostgreSQL naast de app',
      items: [],
    },
    {
      version: '1.14.6',
      date: '2026-11-13',
      title: 'De app heet nu AquaTech Hub',
      items: [
        { text: 'De app heet nu **AquaTech Hub**: de naam staat in het tabblad van je browser en bij het installeren op je telefoon. De Beregeningsplanner blijft een onderdeel (module) van de Hub; de webshop blijft AquaTech Shop.' },
      ],
    },
    {
      version: '1.14.5',
      date: '2026-11-13',
      title: 'Orderpick werkt ook zonder verbinding',
      items: [
        { text: 'Orderpick werkt nu ook in een hoek van het magazijn zonder bereik: de bestellingen die al geladen waren blijven openen en een afgemelde pick wordt bewaard en verstuurd zodra je weer online bent. Pakbon en label maak je daarna onder *Net gepickt*.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.14.4',
      date: '2026-11-13',
      title: 'Orderpick-scherm voor het magazijn',
      items: [
        { text: 'Nieuw scherm *Orderpick* voor het magazijn: kies een bestelling, loop de regels af op volgorde van locatie en scan elk artikel met een scanner of de camera. Groen is goed, rood met trillen is fout. Het aantal staat al ingevuld; bevestig met OK of meld *Niet aanwezig*.', for: ['orderpick'] },
        { text: 'Met *Order gepickt* gaat de bestelling weg met wat er echt gepickt is (de rest blijft op backorder), en maak je meteen de pakbon en, zodra de DPD-koppeling er is, het verzendlabel.', for: ['orderpick'] },
      ],
    },
    {
      version: '1.14.3',
      date: '2026-11-13',
      title: 'Updates installeren vanuit Beheer',
      items: [
        { text: 'Nieuw in Beheer > Systeem > Updates: je ziet welke versie draait en welke klaarstaat, met wat er nieuw is. Met *Nu updaten* (en je wachtwoord ter bevestiging) installeert de server de nieuwe versie meteen. *Automatisch bijwerken* kun je daar ook uitzetten.', for: ['beheer'] },
        { text: 'Tijdens een update staat de site ongeveer een minuut in onderhoudsmodus: bovenin staat een melding, bekijken kan en opslaan even niet. Start de nieuwe versie niet goed, dan gaat de server vanzelf terug naar de vorige versie.' },
      ],
    },
    {
      version: '1.14.2',
      date: '2026-11-13',
      title: 'Nieuwe rol Picker voor het magazijn',
      items: [
        { text: 'Nieuwe rol *Picker* voor medewerkers in het magazijn: die mogen alleen bestellingen picken (de orderpick-app volgt) en zien geen prijzen, adressen of instellingen.', for: ['beheer'] },
        { text: 'Een bestelling die in het magazijn wordt gepickt gaat met de echt gepickte aantallen weg; wat er niet is blijft op backorder staan. De pakbon van die zending toont wat er nu meegaat en wat nog volgt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.14.1',
      date: '2026-11-12',
      title: 'Winkelwagenknop op alle artikelkaarten en verpakking kiezen',
      items: [
        { text: 'In de webshop kun je nu bij elk artikel in het overzicht meteen het aantal invullen en op In winkelwagen drukken.' },
        { text: 'Artikelen met uitvoeringen (zoals maten) staan als gewone kaart in het overzicht, met een keuzelijst voor de uitvoering op de kaart zelf.' },
        { text: 'Op de productpagina kies je de verpakking (per stuk, doos of pallet); prijs en winkelwagen volgen je keuze.' },
      ],
    },
    {
      version: '1.14.0',
      date: '2026-11-12',
      title: 'Backorders en deelleveringen',
      items: [
        { text: 'Webshopbestellingen kunnen nu in delen worden geleverd: per regel zie je besteld, geleverd en backorder, en je verzendt alleen wat er is. Met *Deellevering toestaan* bepaal je per bestelling of een deel alvast mee mag.', for: ['beheer'] },
        { text: 'Nieuw tabblad Backorders bij Webshopbestellingen met de verwachte leverdatum uit je inkooporders en een Excel-export.', for: ['beheer'] },
        { text: 'Komt er voorraad binnen voor een backorder, dan staat de bestelling weer in Te picken met een nieuwe pakbon. De pakbon laat zien wat nu wordt geleverd en wat nog volgt.', for: ['beheer'] },
        { text: 'De klant krijgt bij een deellevering een mail met wat onderweg is en wat nog op backorder staat, met de verwachte datum.' },
      ],
    },
    {
      version: '1.13.3',
      date: '2026-11-12',
      title: 'Uitverkoop-sectie uit de webshop',
      items: [
        { text: 'De uitverkoop-sectie op de webshop is verwijderd. De standaardkolom Uitverkoop is verdwenen van de startpagina.' },
      ],
    },
    {
      version: '1.13.2',
      date: '2026-11-12',
      title: 'Mijn profiel netjes uitgelijnd',
      items: [
        { text: 'Op Mijn profiel staan de kaarten en velden nu netjes onder elkaar op één lijn, op computer en telefoon. Kaarten in een rij zijn even hoog en de knoppen staan onderaan.' },
      ],
    },
    {
      version: '1.13.1',
      date: '2026-11-12',
      title: 'Verzendmethode kiezen bij het afrekenen',
      items: [
        { text: 'Bij het afrekenen in de webshop kies je de verzendmethode in een keuzelijst: bezorging door DPD, per pallet, met eigen transport, of Afhalen in Nunspeet (gratis). Afhalen staat nooit vooraf gekozen. De kosten staan als verzendregel op de bestelling.' },
        { text: 'In Beheer > Instellingen > Verzending zet je per methode aan of uit, geef je hem een eigen naam en stel je de tarieven per land en gewicht in, met gratis vanaf een bedrag. Pallet en eigen transport staan standaard uit.', for: ['beheer'] },
      ],
    },
    {
      version: '1.13.0',
      date: '2026-11-12',
      title: 'Instellingen van uitgezette modules verborgen',
      items: [
        { text: 'Zet je een module uit bij Beheer > Modules aan/uit, dan verdwijnen de bijbehorende instellingen uit Beheer (etiketten bij Artikelen, sproeierbibliotheek bij de planner, Uitbesteden, Seizoensherinneringen). Je bewaarde instellingen blijven staan en komen terug zodra je de module weer aanzet.', for: ['beheer'] },
      ],
    },
    {
      version: '1.12.9',
      date: '2026-11-12',
      title: 'Dropshipping met de eigen pakbon van de klant',
      items: [
        { text: 'Klanten van de webshop kunnen een bestelling als dropshipping plaatsen: we bezorgen rechtstreeks bij hun eigen klant. Ze geven een e-mailadres op voor het afleverbewijs en uploaden na het bestellen hun eigen pakbon (PDF) op de pagina van de bestelling.' },
        { text: 'Bij een dropshippingbestelling komt de pakbon van de klant in *Te picken* en *Alles afdrukken* in plaats van onze eigen pakbon (met het bestelnummer erop). Zonder geüploade pakbon staat de bestelling niet in de lijst, maar wel in een melding erboven.', for: ['beheer'] },
        { text: 'De verzendmail met de volgcode gaat bij dropshipping ook naar het e-mailadres voor het afleverbewijs.', for: ['beheer'] },
      ],
    },
    {
      version: '1.12.8',
      date: '2026-11-12',
      title: 'Klant zonder KvK-nummer en buitenlandse klant',
      items: [
        { text: 'Een zakelijke klant kan nu zonder KvK-nummer worden aangemaakt, bijvoorbeeld een buitenlands bedrijf.', for: ['klanten'] },
        { text: 'Bij een btw-nummer uit een ander EU-land dat bij VIES geldig is, typ je het adres van de klant zelf in.', for: ['klanten'] },
      ],
    },
    {
      version: '1.12.7',
      date: '2026-11-12',
      title: 'Geen dubbel e-mailadres meer',
      items: [
        { text: 'Een e-mailadres kan maar bij één actief account horen. Ook als je een adres op de klantkaart wijzigt of een uitgeschakeld account weer inschakelt, krijg je een duidelijke melding als een ander account het adres al heeft.', for: ['beheer'] },
      ],
    },
    {
      version: '1.12.6',
      date: '2026-11-12',
      title: 'Prijsvoorstellen bij een nieuwe inkoopprijs',
      items: [
        { text: 'Een nieuwe inkoopprijs past de verkoopprijs niet meer vanzelf aan. Bij artikelen met prijs volgens factor komt er een prijsvoorstel (op basis van de ingestelde factor en afronding) onder Inkoop > Prijsfactor. Je keurt het per artikel of voor alles tegelijk goed, of wijst het af. Een afgewezen voorstel komt pas terug als de inkoopprijs verandert. Goedgekeurde prijzen gaan naar de webshop.', for: ['beheer'] },
      ],
    },
    {
      version: '1.12.5',
      date: '2026-11-12',
      title: 'Pakbonnen en de lijst Te picken',
      items: [
        { text: 'Nieuw tabblad *Te picken* bij Webshopbestellingen: alle nieuwe bestellingen die klaarstaan, met één knop om alle pakbonnen in één PDF af te drukken.', for: ['beheer'] },
        { text: 'Elke webshopbestelling heeft een pakbon (PDF, zonder prijzen, met het afleveradres en de artikelen op volgorde van magazijnlocatie). Knop *Pakbon* in het detail van de bestelling.', for: ['beheer'] },
      ],
    },
    {
      version: '1.12.4',
      date: '2026-11-12',
      title: 'AI-koppeling vraagt terug bij onduidelijkheid',
      items: [
        { text: 'De AI-koppeling raadt niet meer: bij meerdere klanten of artikelen, een onbekende artikelcode, een ontbrekende prijs, maat of klant vraagt de AI het eerst aan jou voordat er een concept-offerte komt.', for: ['offertes'] },
      ],
    },
    {
      version: '1.12.3',
      date: '2026-11-12',
      title: 'Menubalk van de webshop altijd op één regel',
      items: [
        { text: 'De menubalk van de webshop (met Groothandel erbij) blijft op één regel; op smallere schermen worden ruimte en letter iets kleiner.' },
      ],
    },
    {
      version: '1.12.2',
      date: '2026-11-12',
      title: 'Offerte omzetten naar een bestelling',
      items: [
        { text: 'Een geaccordeerde offerte zet u met één knop om in een bestelling: *Omzetten naar bestelling*. De regels, de korting, btw verlegd, de betaaltermijn, de documenttaal, de klant en het afleveradres van de offerte gaan mee. De offerte staat daarna als *Omgezet* in de lijst, met een link naar de bestelling (en andersom), en ligt vast.', for: ['beheer'] },
        { text: 'De factuur van zo\'n bestelling houdt de betaaltermijn en de taal van de offerte aan.', for: ['beheer'] },
      ],
    },
    {
      version: '1.12.1',
      date: '2026-11-12',
      title: 'Prijsfactor op de inkoopprijs',
      items: [
        { text: 'Nieuw tabblad Prijsfactor onder Inkoop: de verkoopprijs wordt de inkoopprijs maal een factor. Je stelt een standaardfactor in, en eventueel een eigen factor per categorie, per leverancier of per artikel. Het artikel zelf gaat voor de leverancier, de leverancier voor de categorie en de categorie voor de standaard.', for: ['voorraad'] },
        { text: 'Bij een artikel kies je Prijsbepaling: een vaste verkoopprijs (zoals altijd) of inkoopprijs maal factor. De marge staat nu in de artikellijst en in het artikelformulier.', for: ['voorraad'] },
        { text: 'Prijzen afronden op de cent, 5 of 10 cent, 50 cent, hele euro\'s of eindigend op ,95 of ,99 (naar het dichtstbijzijnde of naar boven). Een voorbeeld toont per artikel de huidige en nieuwe prijs en de marge; pas na Doorvoeren veranderen de prijzen en gaan ze naar de webshop. Het voorbeeld kun je naar Excel exporteren.', for: ['beheer'] },
      ],
    },
    {
      version: '1.12.0',
      date: '2026-11-12',
      title: 'Afwijkend afleveradres bij bestellingen en offertes',
      items: [
        { text: 'Bij afrekenen in de webshop staat nu "Afleveradres gelijk aan factuuradres" standaard aan. Haal het vinkje weg om een ander afleveradres op te geven; de factuur gaat dan naar het factuuradres en het pakket naar het afleveradres.' },
        { text: 'In een offerte kun je een afwijkend afleveradres invullen. Het staat op het offertedocument.', for: ['offertes'] },
      ],
    },
    {
      version: '1.11.9',
      date: '2026-11-12',
      title: 'Kortingen per productcategorie voor zakelijke klanten',
      items: [
        { text: 'Onder Beheer > Webshop > Zakelijke kortingen geef je zakelijke klanten een korting op een hele productcategorie. De prijzen in de webshop, de winkelwagen, de bestelling en de factuur volgen. Een artikel met een eigen zakelijke prijs houdt die prijs; bij groothandelsklanten telt de hoogste korting.', for: ['beheer'] },
      ],
    },
    {
      version: '1.11.8',
      date: '2026-11-12',
      title: 'Versie en releasenotes worden automatisch bijgewerkt',
      items: [],
    },
    {
      version: '1.11.7',
      date: '2026-11-12',
      title: 'Webshop-inhoud laadt weer',
      items: [
        { text: 'Beheer → Webshop → Webshop-inhoud gaf een foutmelding bij het laden. Dat is opgelost: ontbrekende blokken van de startpagina worden aangevuld met de standaard.', for: ['beheer'] },
      ],
    },
    {
      version: '1.11.6',
      date: '2026-11-12',
      title: 'Inkoop in de zijbalk',
      items: [
        { text: 'In de zijbalk staat nu een eigen kopje Inkoop met Bestelvoorstel, Inkooporders, Leveranciers en Mutaties. Het Bestelvoorstel is een scherm geworden waarop je ziet wat er besteld moet worden, met een knop voor concept-orders en voor Excel.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.11.5',
      date: '2026-11-12',
      title: 'Dozen en pallets in de winkelwagen',
      items: [
        { text: 'Artikelen met een verpakking (doos, pallet) kunnen als verpakking in de winkelwagen en bestelling staan, met eigen prijs. De voorraad wordt in stuks afgeboekt.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.11.4',
      date: '2026-11-12',
      title: 'Leveranciersdocument inlezen',
      items: [
        { text: 'In Inkooporders kun je een PDF of foto van een offerte, orderbevestiging, pakbon of factuur laten inlezen. De regels worden aan je artikelen gekoppeld; jij controleert alles en bewaart het als concept, of boekt het meteen in de voorraad. De artikelnummers van de leverancier worden onthouden, zodat de volgende keer meer regels vanzelf goed staan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.11.3',
      date: '2026-11-12',
      title: 'AI-koppeling op de juiste plek in Beheer',
      items: [
        { text: 'De instelling AI-koppeling (Claude en ChatGPT) stond per ongeluk onder Artikelen: etiketten. Je vindt hem nu onder Beheer → Koppelingen → AI-koppeling (MCP).', for: ['beheer'] },
      ],
    },
    {
      version: '1.11.2',
      date: '2026-11-12',
      title: 'Verpakkingen per artikel',
      items: [
        { text: 'Bij een artikel kun je nu verpakkingen instellen, bijvoorbeeld een doos of een pallet van 144 stuks, met een eigen prijs, een eigen EAN en de klantgroep die ze ziet. De voorraad blijft in stuks staan. In de winkel verschijnen ze in de volgende versie.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.11.1',
      date: '2026-11-12',
      title: 'Etiketten met streepjescode',
      items: [
        { text: 'Bij een artikel kun je nu de EAN (de streepjescode van de fabrikant) invullen en etiketten afdrukken: open het artikel, kies bij Etiketten het sjabloon en het aantal en druk de PDF af op je labelprinter (bijvoorbeeld Zebra). Zonder EAN krijgt het etiket de artikelcode als streepjescode.', for: ['voorraad'] },
        { text: 'De etiketformaten en wat erop staat (omschrijving, artikelcode, prijs) stel je in bij Beheer → Instellingen → Artikelen: etiketten.', for: ['beheer'] },
      ],
    },
    {
      version: '1.11.0',
      date: '2026-11-12',
      title: 'Inkooporders',
      items: [
        { text: 'In Artikelen staat nu een tabblad Inkooporders. Je maakt een bestelling bij een leverancier (ook met één klik uit het bestelvoorstel), zet hem op besteld en boekt de ontvangst per regel: de voorraad en de inkoopprijs worden meteen bijgewerkt. Wat nog onderweg is telt mee in het bestelvoorstel, zodat je niets dubbel bestelt.', for: ['voorraad'] },
        { text: 'Per order is er een Excel voor de leverancier, en de lijst heeft een Excel met een overzicht per leverancier.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.10.9',
      date: '2026-11-12',
      title: 'Bestelvoorstel per leverancier',
      items: [
        { text: 'Het bestelvoorstel in Artikelen rekent nu met je voorkeursleverancier: de hoeveelheid wordt afgerond op de bestelhoeveelheid (bijvoorbeeld hele dozen), de inkoopprijs van de leverancier wordt gebruikt en de Excel is gegroepeerd per leverancier, met een tabblad met het totaal per leverancier.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.10.8',
      date: '2026-11-12',
      title: 'Leveranciers bij artikelen',
      items: [
        { text: 'In Artikelen staat nu een tabblad Leveranciers. Per artikel kun je zetten wie het levert, met het artikelnummer van de leverancier, een eigen inkoopprijs, de bestelhoeveelheid (bijvoorbeeld per doos van 25) en je voorkeursleverancier.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.10.7',
      date: '2026-11-12',
      title: 'Vragen stellen aan AquaTech via Claude of ChatGPT',
      items: [
        { text: 'Via de AI-koppeling kun je nu ook vragen stellen: de klantkaart met betaaltermijn en openstaand bedrag, wat een klant betaalt voor een artikel, de status van een offerte, werkorder, factuur of bestelling op nummer en wie er nog moet betalen. De AI ziet alleen wat jouw rol mag zien. Had je al gekoppeld? Koppel dan opnieuw om deze vragen toe te staan.', for: ['offertes'] },
      ],
    },
    {
      version: '1.10.6',
      date: '2026-11-12',
      title: 'Korting als bedrag, met bijschrift',
      items: [
        { text: 'Bij een offerte en een factuur kun je de korting nu als vast bedrag (excl. btw) geven in plaats van een percentage, en er een bijschrift bij zetten (bijvoorbeeld "seizoensactie"). Het bijschrift staat naast de korting op het document.', for: ['offertes', 'facturen'] },
      ],
    },
    {
      version: '1.10.5',
      date: '2026-11-11',
      title: 'Duidelijker controleren van AI-regels',
      items: [
        { text: 'Bij een regel waar de AI over twijfelt klik je op "Markeer als gecontroleerd". De regel krijgt dan een groene status Gecontroleerd en de notitie blijft voor jou zichtbaar; met Ongedaan maken zet je hem terug. De klant ziet dit nooit.', for: ['offertes'] },
      ],
    },
    {
      version: '1.10.4',
      date: '2026-11-11',
      title: 'Interne notitie bij een offerte',
      items: [
        { text: 'Onderaan een offerte staat nu een interne notitie voor jezelf en collega\'s. De klant ziet hem nooit: niet in de offerte, de pdf, de mail of het portaal.', for: ['offertes'] },
        { text: 'Maak je een werkorder uit de offerte, dan staat de notitie ook in de werkorder (en kun je hem daar aanpassen).', for: ['werkorders'] },
      ],
    },
    {
      version: '1.10.3',
      date: '2026-11-11',
      title: 'Handleiding voor de AI-koppeling',
      items: [
        { text: 'Bij de AI-koppeling (Beheer > Instellingen en Mijn profiel) staat nu een stap-voor-stap handleiding voor Claude en ChatGPT, met een knop om het adres te kopiëren.', for: ['offertes', 'beheer'] },
      ],
    },
    {
      version: '1.10.2',
      date: '2026-11-11',
      title: 'Offertes en facturen in het Engels',
      items: [
        { text: 'Bij een klant kies je de documenttaal (Nederlands of Engels). De offerte, het akkoordformulier, de factuur-PDF en de bijbehorende mails staan dan in die taal.', for: ['klanten', 'offertes', 'facturen'] },
        { text: 'In de offerte kun je de taal per offerte aanpassen.', for: ['offertes'] },
      ],
    },
    {
      version: '1.10.1',
      date: '2026-11-11',
      title: 'Offerte maken met Claude of ChatGPT',
      items: [
        { text: 'Koppel AquaTech aan Claude of ChatGPT (ook in de app op je telefoon): spreek een gesprek in en de AI zoekt de klant en de artikelen en zet een concept-offerte klaar. Jij controleert en verstuurt hem zelf.', for: ['offertes'] },
        { text: 'Regels waar de AI over twijfelt krijgen een gele notitie in de offerte; klik op Gecontroleerd als het klopt. De klant ziet die notities nooit.', for: ['offertes'] },
        { text: 'Beheer zet de AI-koppeling per omgeving aan onder Instellingen. In Mijn profiel zie je welke apps gekoppeld zijn en trek je een koppeling in.', for: ['beheer', 'offertes'] },
      ],
    },
    {
      version: '1.10.0',
      date: '2026-11-11',
      title: 'Betaaltermijn per klant',
      items: [
        { text: 'Bij een klant stel je een eigen betaaltermijn in (in dagen). Zonder eigen termijn geldt de standaard uit de factuurinstellingen.', for: ['klanten'] },
        { text: 'De betaaltermijn staat op de offerte, wordt vastgelegd bij het akkoord en bepaalt de vervaldatum van de factuur.', for: ['offertes', 'facturen'] },
      ],
    },
    {
      version: '1.9.9',
      date: '2026-11-11',
      title: 'Nieuwe klant en btw verleggen in de offerte',
      items: [
        { text: 'In de offerte maak je met één knop een nieuwe klant aan (particulier of zakelijk) en kies je hem meteen.', for: ['offertes', 'klanten'] },
        { text: 'Btw verleggen voor een zakelijke klant in een ander EU-land: vul het btw-nummer in, het wordt bij VIES gecontroleerd en de offerte en factuur gaan zonder btw.', for: ['offertes'] },
      ],
    },
    {
      version: '1.9.8',
      date: '2026-11-11',
      title: 'Klant kiezen in de offerte',
      items: [
        { text: 'Offerte maken gaat sneller: kies bovenaan een klant uit de klantenlijst en naam, adres, e-mail en telefoon worden meteen ingevuld.', for: ['offertes'] },
        { text: 'Het formulier voor een nieuwe klant is overzichtelijker: het adres staat als gewone tekst, en bedrijfsgegevens zie je alleen bij een zakelijke klant.', for: ['klanten'] },
      ],
    },
    {
      version: '1.9.7',
      date: '2026-11-11',
      title: 'Klanten op één plek',
      items: [
        { text: 'Nieuwe pagina Klanten (onder Verkoop): zoeken op naam, bedrijf, e-mail, telefoon of adres, filteren op particulier, zakelijk of groothandel, en exporteren naar Excel.', for: ['klanten'] },
        { text: 'Een klant aanmaken kan nu zonder inlog, met het adres via postcode en huisnummer. Wil je dat de klant zelf kan inloggen, vink dan de uitnodiging aan: de klant krijgt een mail om een wachtwoord te kiezen.', for: ['klanten'] },
        { text: 'De klantkaart toont de gegevens, de offertes, werkorders en facturen van de klant. Klantgroep, groothandelskorting en het goedkeuren van een zakelijke aanvraag staan daar nu, niet meer in de gebruikerslijst.', for: ['klanten'] },
        { text: 'Gebruiker toevoegen in Beheer is opgeruimd: vier velden op een rij en de uitleg per rol ingeklapt. De gebruikerslijst is korter geworden.', for: ['beheer'] },
      ],
    },
    {
      version: '1.9.6',
      date: '2026-11-11',
      title: 'Kleine verbeteringen',
      items: [
        { text: 'Verbinding met Visma verbreken is nu betrouwbaarder: tijdens het verbreken wordt er niets meer doorgestuurd. Pauzeren werkt ook als je het precies tijdens het doorsturen doet.', for: ['facturen'] },
        { text: 'Een account uit een testomgeving kan de kleuren van de live-omgeving niet meer wijzigen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.9.5',
      date: '2026-11-11',
      title: 'Visma-koppeling zelf bedienen',
      items: [
        { text: 'Bij Facturen > Visma kun je de koppeling nu pauzeren en hervatten, en facturen, creditfacturen en het aanmaken van klanten los aan of uit zetten. Elke wijziging staat in het logboek.', for: ['facturen'] },
        { text: 'Verbinding verbreken trekt de toegang nu ook bij Visma in. Lukt dat niet, dan zie je dat en kun je het zelf bij Visma doen.', for: ['facturen'] },
      ],
    },
    {
      version: '1.9.4',
      date: '2026-11-11',
      title: 'Visma-koppeling inzichtelijk',
      items: [
        { text: 'Bij Facturen > Visma staat nu in gewone taal welke toestemmingen Visma gaf, wat er heen en weer gaat en wat de koppeling niet doet.', for: ['facturen'] },
        { text: 'Nieuw logboek bij Visma: wat er wanneer naar Visma is gestuurd of ervan gelezen, ook de fouten. Een fout die steeds terugkomt staat één keer, met een teller.', for: ['facturen'] },
      ],
    },
    {
      version: '1.9.3',
      date: '2026-11-11',
      title: 'Kleuren en Visma per organisatie',
      items: [
        { text: 'De kleuren van de app stel je nu in via Beheer > Kleuren, voor je eigen organisatie. Hoofdbeheer bevat alleen nog wat voor het hele platform geldt.', for: ['beheer'] },
        { text: 'Elke organisatie vult de app-gegevens van Visma nu zelf in, onder Facturen > Visma, en heeft dus een eigen koppeling.', for: ['facturen'] },
      ],
    },
    {
      version: '1.9.2',
      date: '2026-11-11',
      title: 'Snel van de webshop naar het beheer',
      items: [
        { text: 'Ben je als medewerker of beheerder ingelogd in de webshop? Dan staat er in de kop een knop Beheer die je meteen naar de app brengt.', for: ['werkorders', 'beheer'] },
      ],
    },
    {
      version: '1.9.1',
      date: '2026-11-11',
      title: 'Kleine verbetering in foutmeldingen bij instellingen',
      items: [],
    },
    {
      version: '1.9.0',
      date: '2026-11-11',
      title: 'Duidelijkere meldingen bij betalen en facturen in de webshop',
      items: [
        { text: 'Lukt terugbetalen via Mollie of het maken van een factuur bij een webshopbestelling niet, dan zie je nu of Mollie even niet bereikbaar is of dat het in de app misging, zonder technische tekst.', for: ['facturen', 'beheer'] },
      ],
    },
    {
      version: '1.8.9',
      date: '2026-11-11',
      title: 'Begrijpelijke meldingen als iets niet lukt',
      items: [
        { text: 'Lukt een actie niet, dan zie je nu wat er aan de hand is (bijvoorbeeld geen verbinding, geen rechten of niet meer ingelogd) in plaats van een technische code zoals "HTTP 500".' },
      ],
    },
    {
      version: '1.8.8',
      date: '2026-11-11',
      title: 'Kleine verbeteringen in de meldingen bij e-mail',
      items: [
        { text: 'Bij een mislukte e-mail staat nu duidelijker of het aan de mailserver ligt of aan de app.', for: ['offertes', 'werkorders', 'facturen'] },
      ],
    },
    {
      version: '1.8.7',
      date: '2026-11-11',
      title: 'Duidelijkere meldingen als een e-mail niet verstuurd kan worden',
      items: [
        { text: 'Lukt het versturen van een offerte, afspraak of factuur niet, dan zie je nu waar het aan ligt, bijvoorbeeld een verkeerd wachtwoord van de mailserver of een poort die niet klopt, met wat je kunt controleren.', for: ['offertes', 'werkorders', 'facturen'] },
      ],
    },
    {
      version: '1.8.6',
      date: '2026-11-11',
      title: 'Duidelijkere meldingen bij de webshopkoppeling',
      items: [
        { text: 'Weigert de webshop een artikel (bijvoorbeeld omdat de artikelcode daar al bestaat), dan zie je nu de reden die de webshop geeft in plaats van alleen een statuscode.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.8.5',
      date: '2026-11-11',
      title: 'Duidelijkere foutmeldingen en een debugmodus',
      items: [
        { text: 'Gaat er onverwacht iets mis, dan krijg je een melding met een foutcode. Geef die code door aan de beheerder: daarmee is de fout terug te vinden.' },
        { text: 'Nieuw in Beheer > Instellingen > Foutopsporing: de debugmodus. Staat die aan, dan zie je als beheerder bij een fout een paneel met de details (wat er misging en waar), dat je met één klik kunt kopiëren. Klanten en medewerkers zien die details nooit.', for: ['beheer'] },
      ],
    },
    {
      version: '1.8.4',
      date: '2026-11-11',
      title: 'Controle van wijzigingen door CodeRabbit',
      items: [],
    },
    {
      version: '1.8.2',
      date: '2026-11-11',
      title: 'Controle van wijzigingen door Claude',
      items: [],
    },
    {
      version: '1.8.0',
      date: '2026-11-11',
      title: 'Multitenancy uit te zetten',
      items: [
        { text: 'Werk je met één organisatie, dan staat multitenancy nu standaard uit: geen organisatiecode bij het inloggen en geen tenantbeheer. Testomgevingen blijven gewoon werken. Een hoofdbeheerder zet het weer aan via Hoofdbeheer > Multitenancy.', for: ['hoofdbeheer'] },
      ],
    },
    {
      version: '1.7.9',
      date: '2026-11-10',
      title: 'Testomgeving verwijderen werkt weer',
      items: [
        { text: 'Een testomgeving of tenant verwijderen of leegmaken lukt weer. Gaat het toch mis, dan staat in de melding wat de oorzaak is en is er niets gewist.', for: ['beheer'] },
      ],
    },
    {
      version: '1.7.8',
      date: '2026-11-10',
      title: 'Overzichtelijker zijbalk',
      items: [
        { text: 'De zijbalk is opnieuw ingedeeld: Verkoop, Artikelen, Planner & werk en Beheer zijn nette, inklapbare groepen met compactere regels. Alleen de groep waarin je zit staat open en de actieve pagina is duidelijk gemarkeerd.', for: ['beheer'] },
        { text: 'Het menu binnen Beheer is ook inklapbaar en compacter; de webshopinstellingen staan nu bij elkaar in een eigen groep.', for: ['beheer'] },
        { text: 'Onderaan de zijbalk staan nu de webshop, Hoofdbeheer en je profiel bij elkaar.', for: ['beheer'] },
      ],
    },
    {
      version: '1.7.7',
      date: '2026-11-10',
      title: 'Sneller bij drukte',
      items: [
        { text: 'De app en de webshop wachten minder op elkaar: het controleren van je sessie en het laden van de webshopcatalogus gaan nu via meerdere databaseverbindingen tegelijk, zodat andere verzoeken intussen doorlopen.' },
      ],
    },
    {
      version: '1.7.6',
      date: '2026-11-10',
      title: 'Herstelcode makkelijker invoeren',
      items: [
        { text: 'Inloggen met een herstelcode op je telefoon: het codeveld toont nu een gewoon toetsenbord, zodat je ook letters en het streepje kunt typen.' },
      ],
    },
    {
      version: '1.7.5',
      date: '2026-11-10',
      title: 'Tweestapsverificatie, productomschrijvingen en slimmer reserveren',
      items: [
        { text: 'Productpagina’s in de webshop tonen nu een omschrijving en een tabel met specificaties. Zolang je bij een artikel niets invult, komt de tekst uit de oude webshop.' },
        { text: 'Artikelen: nieuwe velden Omschrijving en Specificaties voor de webshop, met een knop om de tekst uit de oude webshop over te nemen en aan te passen.', for: ['voorraad'] },
        { text: 'Een bestelling op rekening houdt de voorraad nu een vast aantal dagen vast (standaard 14, in te stellen bij Beheer > Webshop > Betalen). Daarna komt de voorraad weer vrij in de shop; de bestelling blijft staan en kan nog verzonden worden.', for: ['beheer'] },
        { text: 'Je kunt je account nu extra beveiligen met tweestapsverificatie: zet het aan bij Mijn profiel en scan de QR-code met een authenticator-app. Bij het inloggen vraagt de app dan ook om de code van je telefoon. Bewaar de herstelcodes voor als je je telefoon kwijt bent.' },
        { text: 'Beheer > Gebruikers: is een collega de telefoon kwijt, dan kun je diens tweestapsverificatie uitzetten met de knop 2FA uitzetten.', for: ['beheer'] },
        { text: 'Inloggen: na drie verkeerde wachtwoorden wacht elke volgende poging iets langer. Na een tikfout merk je er niets van; raden wordt zo erg traag.' },
      ],
    },
    {
      version: '1.7.4',
      date: '2026-11-10',
      title: 'Veiliger en slimmer: webshop, inloggen en testomgeving',
      items: [
        { text: 'Wachtwoord vergeten in de webshop? Vraag een nieuw wachtwoord aan via de link bij Inloggen; je krijgt een mail met een link die één uur en één keer werkt. Bij een nieuw account bevestig je je e-mailadres via een mail.', for: ['portaal'] },
        { text: 'Staat je adres niet in de lijst, bijvoorbeeld bij nieuwbouw? Bij afrekenen kun je straat en woonplaats nu zelf invullen. De bevestiging van je bestelling gaat altijd naar het e-mailadres van je account.', for: ['portaal'] },
        { text: 'Alles in winkelwagen vanuit de planner kijkt nu naar de eenheid: verkopen we een artikel per rol, dan rekent de winkel de meters om naar rollen (als bij het artikel de inhoud per eenheid is ingevuld), anders zie je welk artikel je zelf moet kiezen.' },
        { text: 'Artikelen: nieuw veld Inhoud per eenheid, bijvoorbeeld 50 voor een rol van 50 meter. De planner gebruikt dat om meters om te rekenen naar rollen.', for: ['voorraad'] },
        { text: 'Retouren: stuurt een particuliere klant alles terug, dan gaan de verzendkosten mee in de creditnota. Online betaalde bestellingen betaal je terug met één knop (Terugbetalen via Mollie) bij de retour of bij een geannuleerde bestelling, en terugboekingen door de bank zie je bij de bestelling.', for: ['beheer'] },
        { text: 'Btw verleggen voor zakelijke klanten in de EU gebeurt alleen nog met het goedgekeurde btw-nummer en na een controle bij VIES (de btw-database van de EU). De uitkomst staat bij de bestelling als bewijs.', for: ['beheer'] },
        { text: 'Een nieuwe testomgeving neemt de koppelingen met de webshop, betalen, mail en de boekhouding niet meer over, en ook geen sleutels of wachtwoorden. Testen kan zo nooit de echte webshop, boekhouding of klanten raken.', for: ['beheer'] },
        { text: 'Inloggen: iemand die het wachtwoord van een ander probeert te raden, blokkeert alleen zichzelf en niet meer de echte gebruiker. De toegangscode moet minstens 12 tekens zijn.', for: ['beheer'] },
        { text: 'Tekening indienen zonder account staat standaard uit (aanzetten in Beheer > Instellingen). Links naar offertes en afspraken verlopen na een tijd, en onbehandelde ingediende tekeningen worden na 60 dagen gewist.', for: ['beheer'] },
        { text: 'Een artikel dat in een open webshopbestelling zit kan niet meer worden verwijderd of gearchiveerd, zodat de bestelling gewoon verzonden kan worden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.7.3',
      date: '2026-11-08',
      title: 'Van de planner naar de webshop',
      items: [
        { text: 'In de planner staat nu een knop Webshop bovenin, zodat je met één klik terug bent in de winkel.' },
        { text: 'Bij de stuklijst staat de knop Alles in winkelwagen: al het materiaal uit je plan staat dan meteen in je winkelwagen, met de prijzen en de voorraad van dat moment. Nogmaals klikken zet niets dubbel.' },
      ],
    },
    {
      version: '1.7.2',
      date: '2026-11-07',
      title: 'Webshop beter te vinden',
      items: [
        { text: 'De webshop is nu klaargezet voor Google, Bing en AI-zoekers zoals ChatGPT en Perplexity: producten, prijzen en voorraad staan in een vorm die zij goed kunnen lezen.' },
        { text: 'Er is een sitemap, een samenvatting voor AI (llms.txt) en een productfeed voor Google Merchant Center. Vul bij Beheer > Betalen het webadres van de webshop in, dan gebruiken ze het juiste adres.', for: ['beheer'] },
        { text: 'Zet een pagina met de naam "veelgestelde-vragen" in Beheer > Webshop-inhoud: elke kop is een vraag, de tekst eronder het antwoord. Zoekmachines tonen die dan als vraag en antwoord.', for: ['beheer'] },
      ],
    },
    {
      version: '1.7.1',
      date: '2026-11-07',
      title: 'De webshop is de startpagina',
      items: [
        { text: 'De webshop staat nu op de hoofdpagina (aquatech.den-hollander.com). De app, met planner, offertes, werkorders en Beheer, staat onder /app/. Oude adressen worden doorgestuurd.' },
        { text: 'Staat de webshop uit (Beheer > Instellingen > Toegang), dan stuurt de hoofdpagina door naar /app/. Gebruik voor links in offertes en seizoensherinneringen het adres met /app/.', for: ['beheer'] },
      ],
    },
    {
      version: '1.7.0',
      date: '2026-11-06',
      title: 'Menu van de webshop zelf aanpassen',
      items: [
        { text: 'Submenu\'s in de webshop klappen nu naar rechts open; alleen als er rechts geen ruimte meer is gaan ze naar links.' },
        { text: 'In Beheer > Webshop-inhoud staat een tabblad Menu: je hernoemt, verplaatst, voegt toe of verbergt categorieën en subcategorieën, met uitleg en afbeelding per categorie. Pas na Publiceren staat het live; met Voorbeeld bekijken zie je het eerst.', for: ['beheer'] },
      ],
    },
    {
      version: '1.6.9',
      date: '2026-11-06',
      title: 'Overzichtelijker menu en categoriepagina\'s in de webshop',
      items: [
        { text: 'Het menu van de webshop heeft nu submenu\'s per niveau: je klapt een hoofdcategorie open en kiest direct de juiste subcategorie, zonder tussenpagina.' },
        { text: 'Categoriepagina\'s lijken nu op die van aquatechshop.nl: met zijbalk, prijsfilter, uitleg, blokken met subcategorieën, sorteren en meerdere pagina\'s.' },
      ],
    },
    {
      version: '1.6.8',
      date: '2026-11-06',
      title: 'Nieuwe startpagina voor de webshop',
      items: [
        { text: 'De startpagina van de webshop lijkt nu op die van aquatechshop.nl: met meest verkochte producten, twee bannerblokken, kolommen met producten en een formulier voor een zakelijk account.' },
        { for: ['beheer'], text: 'Bij Webshop-inhoud pas je de banners, de kolommen met producten, het citaat en het zakelijke formulier zelf aan. Aanvragen voor een zakelijk account komen per mail binnen.' },
      ],
    },
    {
      version: '1.6.7',
      date: '2026-11-06',
      title: 'Voorraad in de webshop klopt weer',
      items: [
        { text: 'Producten die in de oude webshop op voorraad staan maar waar geen aantal van wordt bijgehouden, staan nu ook in de nieuwe webshop op voorraad.' },
        { for: ['voorraad'], text: 'Zodra je voor zo\'n artikel voorraad ontvangt of telt, houdt Aquatech de voorraad bij en telt het aantal.' },
      ],
    },
    {
      version: '1.6.6',
      date: '2026-11-05',
      title: 'Sneller winkelen en artikelen openen',
      items: [
        { text: 'De winkelwagen en het afrekenen in de webshop rekenen de beschikbare voorraad sneller uit.' },
        { for: ['voorraad'], text: 'Een artikel met maten of kleuren opent sneller.' },
      ],
    },
    {
      version: '1.6.5',
      date: '2026-11-05',
      title: 'Veiliger en sneller',
      items: [
        { text: 'Foto\'s en afbeeldingen die je uploadt worden nu altijd ontdaan van verborgen gegevens zoals de locatie, ook bij PNG- en WebP-bestanden.' },
        { for: ['voorraad'], text: 'Productfoto\'s in de webshop laden sneller, vooral als veel bezoekers dezelfde categorie bekijken.' },
      ],
    },
    {
      version: '1.6.4',
      date: '2026-11-05',
      title: 'Duidelijker bij het overnemen van afbeeldingen',
      items: [
        { for: ['voorraad'], text: 'Bij het overnemen van afbeeldingen uit de webshop zie je nu hoeveel afbeeldingen er echt zijn bewaard. Dezelfde foto staat maar één keer opgeslagen, ook als veel artikelen hem gebruiken.' },
      ],
    },
    {
      version: '1.6.3',
      date: '2026-11-05',
      title: 'Kleine correctie in de inkoopprijs bij retouren',
      items: [],
    },
    {
      version: '1.6.2',
      date: '2026-11-05',
      title: 'Inkoopprijzen en een margerapportage voor de webshop',
      items: [
        { text: 'Bij elk artikel staat nu het blok Inkoopprijs en voorraadlagen. Een nieuwe inkoopprijs voeg je toe met een datum; de oude prijs blijft bewaard, zodat je ziet hoe de prijs zich ontwikkelt. Bij een ontvangst kun je de inkoopprijs van die levering meteen invullen.', for: ['voorraad'] },
        { text: 'De voorraad werkt volgens FIFO: elke levering is een eigen partij met zijn eigen inkoopprijs en bij verkoop of verbruik gaat de oudste partij eerst. Stijgt de inkoopprijs, dan houden eerdere verkopen de prijs waarvoor ze echt zijn ingekocht. Is de inkoopprijs van een partij onbekend, dan staat dat er zo bij en kun je hem achteraf invullen.', for: ['voorraad'] },
        { text: 'Nieuw tabblad Rapportage bij Webshopbestellingen: omzet, inkoopwaarde, brutowinst en marge over een periode naar keuze, met een grafiek over de tijd, de artikelen en categorieën met de meeste winst, de voorraadwaarde en een export naar Excel.', for: ['beheer'] },
      ],
    },
    {
      version: '1.6.1',
      date: '2026-11-04',
      title: 'Groothandelsvenster voor bestellen in bulk',
      items: [
        { text: 'Bestel je in bulk? Als groothandelsklant heb je in de webshop een eigen venster Groothandel. Daar staan alle artikelen en varianten in één lijst met een aantalvak per regel: zoek of filter op categorie, vul de aantallen in en klik één keer op Alles in winkelwagen. Je ziet je groothandelsprijzen excl. btw, met de staffelprijzen eronder.' },
        { text: 'Bestellen op artikelcode: plak een lijst met per regel een artikelcode en een aantal (bijvoorbeeld uit Excel) en alles staat in één keer in je winkelwagen. Met Opnieuw bestellen zet je een eerdere bestelling met één klik terug in de wagen.' },
        { text: 'Sommige artikelen hebben een verpakkingseenheid of minimale afname (bijvoorbeeld alleen per 25). Een aantal dat daar niet bij past, ronden we voor je naar boven af en we melden dat erbij. In de winkelwagen kun je nu ook meer dan 99 stuks van een artikel kiezen.' },
        { text: 'In Beheer > Gebruikers kun je bij een zakelijke klant Groothandel aanvinken en eventueel een vaste korting instellen; bij een staffelkorting geldt steeds de hoogste van de twee. Bij een artikel (Artikelen) stel je de verpakkingseenheid, de minimale afname en de staffelkorting in, bijvoorbeeld 50:10, 100:15 voor 10% vanaf 50 stuks en 15% vanaf 100 stuks.', for: ['beheer', 'voorraad'] },
      ],
    },
    {
      version: '1.6.0',
      date: '2026-11-04',
      title: 'Zakelijke klanten zien prijzen excl. btw',
      items: [
        { text: 'Bestel je zakelijk bij de webshop? Vink bij het registreren Zakelijke klant aan en vul je bedrijfsnaam en KvK-nummer in (het btw-nummer mag ook). Heb je al een account, dan vraag je het aan op Mijn account. Zodra AquaTech Service je aanvraag goedkeurt, zie je in de hele shop de prijzen exclusief btw, met eronder in het klein wat het incl. btw is. Winkelwagen, afrekenen en factuur rekenen de btw gewoon bij, behalve bij een levering met DPD naar een ander EU-land met een geldig btw-nummer: dan wordt de btw verlegd (0% over artikelen en verzending).' },
        { text: 'Bij Afrekenen staan je bedrijfsnaam en btw-nummer al ingevuld.' },
        { text: 'In Beheer > Gebruikers staat bij een klant nu een keuze Particulier of Zakelijk, de knop Bedrijfsgegevens (bedrijfsnaam, KvK- en btw-nummer) en bij een openstaande aanvraag de knoppen Goedkeuren en Afwijzen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.5.9',
      date: '2026-11-04',
      title: 'Samenvoegen van artikelen terugdraaien',
      items: [
        { text: 'Heb je artikelen samengevoegd tot een variabel artikel en wil je dat terug? Open het hoofdartikel en kies onder Varianten Samenvoeging ongedaan maken. Na een bevestiging worden de varianten weer losse artikelen met hun eigen code, prijzen, voorraad (ook wat er sinds het samenvoegen is binnengekomen of verbruikt) en afbeelding, en verdwijnt het hoofdartikel.', for: ['voorraad'] },
        { text: 'Heeft een artikel vóór het samenvoegen een eigen webshopkoppeling gehad, dan komt die terug. Bij samenvoegingen die al zijn gedaan voordat deze functie er was, worden de varianten wel losgemaakt, maar komen de oude webshopkoppelingen niet terug. Is het hoofdartikel inmiddels in de webshop gezet, dan haal je dat product daar eerst weg.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.5.8',
      date: '2026-11-04',
      title: 'Artikelen samenvoegen tot een variabel artikel',
      items: [
        { text: 'Onder Artikelen staat een nieuwe knop Samenvoegen tot variabel artikel. Losse artikelen die eigenlijk maten of kleuren van één product zijn (bijvoorbeeld PE-buis 16, 20 en 25 mm) maak je zo tot één variabel artikel met varianten. Het systeem stelt zelf groepen voor; je kunt ook zelf artikelen aanvinken.', for: ['voorraad'] },
        { text: 'Voor het samenvoegen controleer je eerst code, omschrijving en de maat per artikel. Voorraad, prijzen, afbeelding en alle verwijzingen in werkorders, offertes en facturen blijven gewoon bestaan. Is een artikel apart aan een webshopproduct gekoppeld, dan zet je daarna het hoofdartikel in de webshop als één variabel product.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.5.7',
      date: '2026-11-04',
      title: 'Afbeeldingen bij artikelen',
      items: [
        { text: 'Je kunt nu een afbeelding uploaden bij een artikel, zowel bij een nieuw artikel als bij een bestaand artikel. Grote foto\'s worden automatisch verkleind. De afbeelding staat in de webshop bij het product.', for: ['voorraad'] },
        { text: 'Onder Artikelen staat een knop Afbeeldingen uit webshop: die neemt de afbeeldingen die nu nog van de oude webshop komen over in dit systeem. Het kan zo vaak als je wilt; alleen wat nog ontbreekt wordt opgehaald.', for: ['voorraad'] },
        { text: 'Nieuw tabblad Afbeeldingen bij Artikelen: de mediabibliotheek met alle productafbeeldingen, bij welke artikelen ze horen en welke artikelen nog geen afbeelding hebben. Klik op een afbeelding om het artikel te openen.', for: ['voorraad'] },
        { text: 'In het formulier Nieuw voorraadartikel staan de knoppen Toevoegen en Annuleren nu ruimer onder de velden.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.5.6',
      date: '2026-11-02',
      title: 'Adres alleen via postcode en huisnummer',
      items: [
        { text: 'Het adres is niet meer met de hand te typen: vul alleen postcode, huisnummer en eventueel een toevoeging in, dan staan straat en woonplaats er automatisch. Zo klopt elk adres, ook bij offertes, werkorders, facturen, meldingen en het afrekenen in de webshop. Bestaande adressen blijven zichtbaar. Vindt het systeem geen adres, dan staat er een melding en kun je pas verder als de postcode en het huisnummer kloppen.' },
      ],
    },
    {
      version: '1.5.5',
      date: '2026-11-02',
      title: 'Adres invullen met postcode en huisnummer',
      items: [
        { text: 'Vul een postcode en huisnummer in en straat en woonplaats staan er meteen. Dat voorkomt typefouten. Je vindt het bij het afrekenen in de webshop en bij elk adresveld van klanten: offertes, werkorders, facturen en debiteuren en het meldingsformulier in het klantportaal.' },
        { text: 'Bij het afrekenen werkt het totaal zich nu vanzelf bij als je een ander land of een btw-nummer kiest. De knop Totaal bijwerken is niet meer nodig.' },
        { text: 'Het adres blijft altijd handmatig aan te passen. Is de adresdienst even niet bereikbaar of vindt hij niets, dan staat er een melding en kun je het adres zelf invullen.', for: ['beheer', 'werkorders'] },
      ],
    },
    {
      version: '1.5.4',
      date: '2026-11-02',
      title: 'Webshop: afrekenen, retouren en mededelingenbalk',
      items: [
        { text: 'Webshopbestellingen en -retouren staan nu onder Verkoop, naast Offertes en Facturen.', for: ['beheer'] },
        { text: 'Bij afrekenen werkt het overzicht en het totaal direct bij als de klant kiest tussen bezorgen en ophalen: één klik op Bestelling plaatsen is genoeg. Verzendkosten staan er nu met "incl. btw" of "excl. btw" bij.', for: ['beheer'] },
        { text: 'In de webshop zie je bij een product met varianten nu "3 varianten", de voorraadregel staat op elke kaart onderaan en op de productpagina staat het aantal varianten netjes bij de keuzelijst.', for: ['beheer'] },
        { text: 'Het retourformulier en de eerdere retouren van een klant hebben dezelfde opmaak als de rest van de webshop. Een afgewezen retour kan niet opnieuw worden ingediend; na intrekken kan dat wel.', for: ['beheer'] },
        { text: 'Het retourdetail in Beheer is netter opgemaakt: artikelnaam en artikelnummer onder elkaar, tekstvak en knoppen in de stijl van Beheer.', for: ['beheer'] },
        { text: 'De mededelingenbalk bovenaan de webshop kun je nu ook een andere achtergrondkleur geven, naast het aanpassen van de tekst en het aan- of uitzetten (Beheer, Webshop-inhoud).', for: ['beheer'] },
      ],
    },
    {
      version: '1.5.3',
      date: '2026-10-31',
      title: 'Online betalen in de webshop',
      items: [
        { text: 'Klanten kunnen in de webshop nu online betalen met iDEAL of een andere betaalmethode (via Mollie), naast bestellen op rekening. De bestelling wordt bevestigd zodra de betaling binnen is.', for: ['beheer'] },
        { text: 'Bij Beheer, Webshop, Betalen vul je je Mollie-sleutel in (begin met een testsleutel) en kies je of op rekening nog mag. Een onbetaalde online bestelling kun je pas verzenden als hij betaald is en vervalt na een instelbare tijd.', for: ['beheer'] },
        { text: 'Bij Bestellingen zie je of een bestelling betaald is. Een online betaalde bestelling krijgt al bij de betaling een betaalde factuur.', for: ['beheer'] },
      ],
    },
    {
      version: '1.5.2',
      date: '2026-10-31',
      title: 'Voorwaarden en privacy in de webshop',
      items: [
        { text: 'De webshop heeft nu algemene voorwaarden, een privacyverklaring en een pagina Herroepingsrecht met modelformulier, te vinden onderaan elke pagina. Het zijn standaardteksten: laat ze door de eigenaar controleren.', for: ['beheer'] },
        { text: 'Bij Beheer, Webshop-inhoud, Pagina\'s pas je die teksten aan met de knop naast de pagina; na Publiceren gaat jouw versie voor.', for: ['beheer'] },
        { text: 'Bij afrekenen moet de klant akkoord gaan met de voorwaarden. Dat akkoord (met tijdstip) wordt bij de bestelling bewaard.', for: ['beheer'] },
      ],
    },
    {
      version: '1.5.1',
      date: '2026-10-30',
      title: 'Retouren in de webshop',
      items: [
        { text: 'Klanten kunnen binnen 14 dagen na verzending een retour aanvragen op hun bestelpagina: artikelen, aantal en reden. Ze kunnen een aangevraagde retour ook weer intrekken.', for: ['beheer'] },
        { text: 'Bij Beheer, Webshopretouren keur je een retour goed of wijs je hem af. Bij Retour ontvangen gaan de artikelen terug op voorraad en maakt Aquatech de creditnota; de klant krijgt bij elke stap een mail.', for: ['beheer'] },
      ],
    },
    {
      version: '1.5.0',
      date: '2026-10-30',
      title: 'Verzendmail en bestelhistorie',
      items: [
        { text: 'Zodra je een webshopbestelling op Verzonden zet, krijgt de klant een mail met de volgcode van DPD (of dat de bestelling klaarstaat om op te halen). Voeg je de volgcode later toe, dan volgt één mail met die code.', for: ['beheer'] },
        { text: 'Klanten zien onder Mijn account al hun bestellingen, met verloop, volgcode en de factuur als PDF.', for: ['beheer'] },
      ],
    },
    {
      version: '1.4.9',
      date: '2026-10-30',
      title: 'Facturen voor webshopbestellingen',
      items: [
        { text: 'Zodra je een webshopbestelling op Verzonden zet, maakt Aquatech automatisch een definitieve factuur met de klant als debiteur. Bij btw verlegd staat dat op de factuur. Visma en het mailen van de factuur volgen je bestaande instellingen.', for: ['beheer', 'facturen'] },
        { text: 'Bij Beheer, Bestellingen zie je de factuur van een bestelling en kun je hem zo nodig opnieuw laten maken. Zet de factuur zelf op betaald in Facturen zodra de klant heeft betaald.', for: ['beheer', 'facturen'] },
        { text: 'In Facturen, Instellingen kies je of dit automatisch gebeurt en of de factuur meteen definitief wordt.', for: ['facturen'] },
      ],
    },
    {
      version: '1.4.8',
      date: '2026-10-30',
      title: 'Zakelijke klanten in de webshop',
      items: [
        { text: 'Je kunt een klant als zakelijk markeren bij Beheer, Gebruikers (kolom Klantgroep). Zo iemand ziet in de winkelwagen de zakelijke prijs excl. btw en moet een bedrijfsnaam invullen.', for: ['beheer'] },
        { text: 'Bij Artikelen vul je optioneel een zakelijke prijs excl. btw in. Zonder zakelijke prijs geldt de gewone verkoopprijs.', for: ['beheer', 'voorraad'] },
        { text: 'Een zakelijke klant met een btw-nummer uit het land van aflevering (buiten Nederland, binnen de EU) krijgt de btw verlegd. We controleren alleen het formaat van het nummer; controleer het zelf voordat je factureert.', for: ['beheer'] },
      ],
    },
    {
      version: '1.4.7',
      date: '2026-10-30',
      title: 'Verzending in de webshop',
      items: [
        { text: 'Klanten kiezen bij het afrekenen tussen ophalen (gratis, zonder adres) en bezorging door DPD. De verzendkosten hangen af van het land en het gewicht, en boven een bedrag naar keuze is bezorgen gratis.', for: ['beheer'] },
        { text: 'Je stelt ophalen en de DPD-tarieven in bij Beheer, Webshop en WooCommerce, Verzending. Het gewicht per artikel vul je in bij Artikelen.', for: ['beheer'] },
        { text: 'Bij Verzonden kun je de DPD-volgcode invullen (of later toevoegen). De klant ziet dan een link om het pakket te volgen.', for: ['beheer'] },
      ],
    },
    {
      version: '1.4.6',
      date: '2026-10-30',
      title: 'Bestellen in de webshop',
      items: [
        { text: 'Klanten kunnen in de webshop artikelen in de winkelwagen leggen en bestellen op rekening. Je zet dit aan bij Beheer, Webshop en WooCommerce.', for: ['beheer'] },
        { text: 'Nieuwe bestellingen zie je bij Beheer, Webshopbestellingen. Een bestelling reserveert de voorraad; bij Verzonden worden de artikelen afgeboekt en bij Annuleren komt de voorraad weer vrij. De klant krijgt een bevestiging per mail.', for: ['beheer'] },
        { text: 'Je kunt de bestellingen exporteren naar Excel.', for: ['beheer'] },
      ],
    },
    {
      version: '1.4.5',
      date: '2026-10-30',
      title: 'Voorraad in de webshop',
      items: [
        { text: 'De webshop toont per artikel (en per variant) of het op voorraad is, op basis van de voorraad bij Artikelen min wat voor werkorders is gereserveerd. In een categorie of zoekresultaat kun je kiezen voor Alleen op voorraad.', for: ['beheer', 'voorraad'] },
        { text: 'Staat alles in de webshop op "Niet op voorraad", dan is bij die artikelen nog geen voorraad ingevuld bij Artikelen. Zodra je de voorraad telt of boekt, verschijnt die in de webshop.', for: ['beheer', 'voorraad'] },
      ],
    },
    {
      version: '1.4.4',
      date: '2026-10-30',
      title: 'Beheer overal gelijk uitgelijnd',
      items: [
        { text: 'In Beheer staat het menu links nu strak uitgelijnd en heeft de inhoud op elk tabblad dezelfde plek en breedte, zodat er bij het wisselen niets meer heen en weer springt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.4.3',
      date: '2026-10-30',
      title: 'Artikelen met varianten in de webshop',
      items: [
        { text: 'In de webshop staat een artikel met varianten (bijvoorbeeld een koppeling in meerdere maten) nu als één regel met een keuzelijst. Kies je een maat, dan wisselen artikelnummer, prijs en voorraad meteen.', for: ['beheer', 'voorraad'] },
      ],
    },
    {
      version: '1.4.2',
      date: '2026-10-30',
      title: 'Webshop zelf bewerken',
      items: [
        { text: 'Je kunt de teksten en afbeeldingen van de webshop nu zelf aanpassen bij Beheer, onder Webshop-inhoud: de mededeling bovenaan, de grote afbeelding, de voordelen, de merken, het zakelijke blok en de contactgegevens.', for: ['beheer'] },
        { text: 'Je kunt eigen pagina\'s maken, zoals Klantenservice of Verzending & retour, met een eenvoudige editor en eigen afbeeldingen. Eerst een concept bekijken en dan pas publiceren kan ook.', for: ['beheer'] },
      ],
    },
    {
      version: '1.4.1',
      date: '2026-10-30',
      title: 'Webshop netter uitgelijnd en Over ons',
      items: [
        { text: 'In de webshop staan de producten en regels nu netjes op één lijn: titel, prijs en voorraad staan op elke kaart op dezelfde plek. De lichte streep boven de foto is weg.' },
        { text: 'De webshop heeft een eigen pagina Over ons, met het verhaal van Aquatechshop.nl.' },
      ],
    },
    {
      version: '1.4.0',
      date: '2026-10-30',
      title: 'Voorraadbeheer heet nu Artikelen',
      items: [
        { text: 'Voorraadbeheer heet overal Artikelen: in het menu, op het dashboard, in de rollen en in de verwijzingen vanuit werkorders, de planner en Beheer. Het adres is nu artikelen/; opgeslagen links naar het oude adres blijven werken.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.3.9',
      date: '2026-10-30',
      title: 'Beheer en menu overzichtelijker',
      items: [
        { text: 'Beheer heeft een eigen menu met zes groepen (Organisatie & gebruikers, Modules, Integraties, Toegang & beveiliging, Systeem en Overzicht). Elke instelling staat op één plek en je kunt ze opzoeken met het zoekveld.', for: ['beheer'] },
        { text: 'Het menu links is opgedeeld in Ontwerpen, Verkoop en Uitvoering. Klik een kopje open of dicht; de app onthoudt wat je open had.', for: ['beheer'] },
        { text: 'Voorraadbeheer heet in het menu nu Artikelen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.3.8',
      date: '2026-10-30',
      title: 'Nieuwe opzet webshop',
      items: [
        { text: 'De webshop heeft de opzet van aquatechshop.nl gekregen: een foto bovenaan, populaire producten met plaatjes, merken en een duidelijker menu met het klantenservicenummer.' },
        { text: 'Een oude opmaak uit de browser kan de webshop niet meer verstoren na een nieuwe versie.' },
      ],
    },
    {
      version: '1.3.7',
      date: '2026-10-30',
      title: 'Account in de webshop',
      items: [
        { text: 'Klanten kunnen zich in de webshop registreren en inloggen. Het is hetzelfde account als in de planner en het klantportaal.' },
        { text: 'In de webshop staat een kopje Planner: met alleen naam, e-mail en wachtwoord maak je een account en ga je meteen door naar de planner. Aan of uit te zetten in Beheer → Instellingen → Toegang.', for: ['beheer'] },
      ],
    },
    {
      version: '1.3.6',
      date: '2026-10-30',
      title: 'Bekijken als klant',
      items: [
        { text: 'In een testomgeving kun je in Beheer → Gebruikers de app bekijken zoals een klant hem ziet. Bovenin staat dan een balk met Terug naar beheer. Start en einde staan in het auditlog.', for: ['beheer'] },
      ],
    },
    {
      version: '1.3.5',
      date: '2026-10-30',
      title: 'Nieuw ontwerp voor de webshop',
      items: [
        { text: 'De webshop heeft een echt ontwerp gekregen: kopbalk met zoekveld, menu met productgroepen en subcategorieën, uitgelichte producten met foto en een voet. Zoeken op productnaam of artikelnummer werkt al; de winkelwagen volgt later.', for: ['beheer'] },
        { text: 'Tekens als &amp; staan niet meer letterlijk in categorie- en productnamen van de webshop.', for: ['beheer'] },
        { text: 'Het nieuwe icoon staat als favicon in de browser en als logo in de ingeklapte zijbalk.' },
      ],
    },
    {
      version: '1.3.4',
      date: '2026-10-30',
      title: 'Varianten: kleine correcties',
      items: [
        { text: 'Bij een hoofdartikel telt een werkorder met twee maten nu als één werkorder.', for: ['voorraad'] },
        { text: 'Een losse factuur met de code van een hoofdartikel boekt geen voorraad meer af op het hoofdartikel; kies op de factuur de maat (variant).', for: ['facturen'] },
      ],
    },
    {
      version: '1.3.3',
      date: '2026-10-30',
      title: 'Artikelen met varianten',
      items: [
        { text: 'Een artikel kan nu **varianten** hebben, bijvoorbeeld per maat of lengte. Geef op de artikelpagina de kenmerken op (bijv. Maat: 16 mm, 20 mm); elke combinatie wordt een variant met een eigen code, prijs, inkoopprijs, voorraad, minimum en bestelniveau. In de voorraadlijst klap je een hoofdartikel uit naar zijn varianten.', for: ['voorraad'] },
        { text: 'Met **+ Uit voorraad** kies je in een werkorder of offerte eerst het artikel en daarna de maat. Staat er een artikel met varianten op, dan zie je de knop **Kies maat**.', for: ['werkorders', 'offertes'] },
        { text: 'De webshopkoppeling kent nu variabele producten: variaties komen als varianten binnen, prijs en voorraad gaan per variant heen en weer, en een nieuwe variant uit Aquatech verschijnt vanzelf in de webshop. Met **In webshop zetten** maak je een artikel (met varianten) als nieuw product in de webshop aan.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.3.2',
      date: '2026-10-30',
      title: 'Eenheden beheren',
      items: [
        { text: 'In Voorraadbeheer kies je de eenheid van een artikel nu uit een lijst. Via de knop **Eenheden** maak je zelf eenheden aan (bijv. rol of pallet). De knoppen op de artikelpagina hebben ook meer ruimte gekregen.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.3.1',
      date: '2026-10-29',
      title: 'Eerste opzet eigen webshop',
      items: [
        { text: 'De eigen webshop heeft een eerste opzet: een openbare startpagina, categorieën en productpagina\'s op winkel/ (alleen bekijken, nog niet bestellen). Zet hem aan in Beheer → Instellingen → Toegang.', for: ['beheer'] },
      ],
    },
    {
      version: '1.3.0',
      date: '2026-10-29',
      title: 'Voorraad vult zich uit de webshop',
      items: [
        { text: 'Met een webshopkoppeling neemt **Alles uit webshop** in Voorraadbeheer alle producten over, ook zonder SKU (die krijgen de code WC-<id>). Artikelen die niet in de webshop staan worden gearchiveerd.', for: ['voorraad'] },
      ],
    },
    {
      version: '1.1.1',
      date: '2026-10-29',
      title: 'Inloggen met testaccounts',
      items: [
        { text: 'Inloggen met een **testaccount** (bijv. klant) lukt nu ook als de organisatiecode leeg is of van de vorige keer komt.', for: ['beheer'] },
      ],
    },
    {
      version: '1.0.1',
      date: '2026-10-29',
      title: 'Planner gebruikt de volle breedte',
      items: [],
    },
    {
      version: '0.72.1',
      date: '2026-10-28',
      title: 'Kleine verbetering klantportaal',
      items: [],
    },
    {
      version: '0.72.0',
      date: '2026-10-28',
      title: 'Seizoensherinneringen voor klanten',
      items: [
        { text: 'Klanten met een installatie krijgen in het voorjaar en het najaar een **herinnering per mail** om de beregening op te starten of winterklaar te maken. Zet het aan en pas de datums en teksten aan in Beheer > Instellingen.', for: ['beheer'] },
        { text: 'In je portaal staat in het voorjaar en najaar een **herinnering voor onderhoud**, met een knop om direct een afspraak aan te vragen. Wil je de mails niet meer? Zet ze uit met het vinkje eronder.', for: ['portaal'] },
      ],
    },
    {
      version: '0.71.0',
      date: '2026-10-28',
      title: 'Nacalculatie per werkorder',
      items: [
        { text: 'Op elke werkorder staat nu een **Nacalculatie**: begroot volgens de offerte naast de geboekte uren en het materiaalverbruik, met het verschil, de kosten, wat er gefactureerd is en de marge. Ook als Excel te downloaden.', for: ['nacalculatie'] },
        { text: 'Vul bij Offertes > Bedrijfsgegevens de **kostprijs per uur** in en in de voorraad de inkoopprijzen, dan klopt de marge.', for: ['nacalculatie'] },
      ],
    },
    {
      version: '0.70.2',
      date: '2026-10-28',
      title: 'Installatiedossier per locatie',
      items: [
        { text: 'In **Klantdossiers** staat nu ook een overzicht **per locatie**: per adres de tekening, offertes, werkorders, opleverfoto\'s, meldingen en de gebruikte materialen bij elkaar.', for: ['werkorders'] },
        { text: 'In uw **portaal** ziet u per adres het **installatiedossier**: wat er is aangelegd, de foto\'s van de oplevering en uw meldingen.', for: ['portaal'] },
      ],
    },
    {
      version: '0.70.1',
      date: '2026-10-28',
      title: 'Opgeschoonde code (planner)',
      items: [],
    },
    {
      version: '0.70.0',
      date: '2026-10-27',
      title: 'Bestelvoorstel bij lage voorraad',
      items: [
        { text: 'In **Voorraadbeheer** maakt de knop **Bestelvoorstel** een Excel met elk artikel dat onder de minimumvoorraad zit en hoeveel je moet bestellen. Per artikel stel je in tot welk aantal je aanvult (**Bestellen tot**, leeg = 2× het minimum).', for: ['voorraad'] },
      ],
    },
    {
      version: '0.69.1',
      date: '2026-10-27',
      title: 'Opgeschoonde code (deel 3 van de schermen)',
      items: [],
    },
    {
      version: '0.69.0',
      date: '2026-10-23',
      title: 'Veiligheid verder aangescherpt',
      items: [
        { text: 'Log je uit, of gebruikt iemand anders daarna dezelfde browser, dan blijft het **lokale concept van de planner** van jou: een volgende gebruiker ziet het niet meer.', for: ['plannen'] },
        { text: 'Wijzigingen die **zonder verbinding** zijn bewaard, worden alleen nog verstuurd onder het account dat ze maakte.', for: ['werkorders'] },
        { text: 'De beregeningsplanner is alleen nog te gebruiken met het recht **Beregeningsplanner** (Beheer > Rollen).', for: ['beheer'] },
      ],
    },
    {
      version: '0.68.6',
      date: '2026-10-22',
      title: 'Opgeschoonde code (deel 2 van de schermen)',
      items: [],
    },
    {
      version: '0.68.5',
      date: '2026-10-22',
      title: 'Opgeschoonde code (deel 1 van de schermen)',
      items: [],
    },
    {
      version: '0.68.4',
      date: '2026-10-22',
      title: 'Opgeschoonde tests',
      items: [],
    },
    {
      version: '0.68.3',
      date: '2026-10-22',
      title: 'Opgeschoonde servercode (deel 3)',
      items: [],
    },
    {
      version: '0.68.2',
      date: '2026-10-22',
      title: 'Opgeschoonde servercode (deel 2)',
      items: [],
    },
    {
      version: '0.68.1',
      date: '2026-10-22',
      title: 'Opgeschoonde servercode (deel 1)',
      items: [],
    },
    {
      version: '0.68.0',
      date: '2026-10-22',
      title: 'Automatisch plaatsen: zo groen mogelijk met zo min mogelijk koppen',
      items: [
        { text: '**Automatisch plaatsen** stuurt nu op een groene neerslagkaart: elke plek die te weinig (geel) of te veel (blauw) water krijgt, telt mee bij het kiezen. Op onregelmatige gazons is gemiddeld zo’n 95% groen, waar dat eerst rond de 80% lag.', for: ['plannen'] },
        { text: 'Teken je een vlak **Moet droog blijven** (huis, terras), dan houdt de planner daar extra rekening mee: water daarop telt zes keer zo zwaar als op beplanting.', for: ['plannen'] },
      ],
    },
    {
      version: '0.67.2',
      date: '2026-10-22',
      title: 'Nettere mappenindeling van de server',
      items: [],
    },
    {
      version: '0.67.1',
      date: '2026-10-22',
      title: 'Afspraken voor nette, leesbare code',
      items: [],
    },
    {
      version: '0.67.0',
      date: '2026-10-22',
      title: 'Automatisch het beste sproeiertype, en een rustigere indeling',
      items: [
        { text: 'Nieuw sproeiertype **Automatisch: beste type per gazon**: de planner rekent rotators, sproeiers en turbines door en kiest per gazon de indeling met de minste koppen, het minste water op terras en bestrating en de minste gele of droge plekken. Alleen wat in je assortiment zit en bij de waterdruk past. Dit is de standaard voor nieuwe plannen.', for: ['plannen'] },
        { text: '**Automatisch plaatsen** is rustiger: geen kluitjes koppen meer op elk trapje of hoekje van een terrasrand, overbodige koppen gaan eruit en water dat ver naast het gazon valt (bijv. van turbines) telt volledig mee. Op een voorbeeldtuin met een getrapt terras gaat het van 20 naar 12 rotators met een gelijkmatigere neerslag.', for: ['plannen'] },
        { text: 'De **neerslagkaart** kleurt elk gazon nu ten opzichte van zijn eigen gemiddelde. Een gazon met rotators naast een gazon met turbines kleurt daardoor niet meer onterecht geel.', for: ['plannen'] },
      ],
    },
    {
      version: '0.66.0',
      date: '2026-10-21',
      title: 'Sproeiers kiezen uit een bibliotheek, en minder koppen met een grotere worp',
      items: [
        { text: '**Automatisch plaatsen** benut nu waar het kan de volle breedte van het gazon: grote rotators (bijv. MP3000/MP3500) langs de randen in plaats van een raster kleine koppen. Op een gemiddeld gazon scheelt dat een derde van de koppen.', for: ['plannen'] },
        { text: 'Kies zelf een **behuizing** (bijv. Rain Bird 1800 of Hunter Pro-Spray van 10, 15 of 30 cm, of een Rain Bird 5004/5012) en een passende **nozzle** (MP Rotator, HE-VAN, Rain Curtain) en plaats die in de tekening. Worp en sproeihoek stel je in binnen wat die nozzle kan; debiet, neerslag, druk en stuklijst rekenen met de echte gegevens.', for: ['plannen'] },
        { text: 'Bij automatisch plaatsen kies je ook de behuizing voor gazon en beplanting; de werkbon toont per kop de behuizing.', for: ['plannen'] },
        { text: 'Nieuw in **Beheer → Sproeiers**: download de sproeierbibliotheek als Excel, vul aan met je eigen sproeiers en nozzles (worp, sproeihoeken, druk en debiet uit de tabel van de fabrikant) en lees hem weer in.', for: ['beheer'] },
      ],
    },
    {
      version: '0.65.0',
      date: '2026-10-21',
      title: 'Facturen gaan rechtstreeks naar Visma eAccounting',
      items: [
        { text: 'Verbind je eigen **Visma eAccounting**-administratie in **Facturen → Visma**. Een definitieve factuur gaat dan als verkoopfactuur naar Visma, en een nieuwe debiteur wordt daar een klant met hetzelfde nummer. Per omzetcategorie kies je het Visma-artikel, dat de grootboekrekening en btw bepaalt.', for: ['facturen'] },
        { text: 'Zelf de controle houden: doorsturen gaat met de knop **Naar Visma** op een factuur of **Nu doorsturen**. Automatisch doorsturen zet je aan als je wilt, vanaf een datum die je kiest, zodat facturen die al in Visma staan er niet dubbel in komen.', for: ['facturen'] },
      ],
    },
    {
      version: '0.64.2',
      date: '2026-10-21',
      title: 'Inzoomen: tekening en vlakken scherp en op hun plek',
      items: [
        { text: 'Bij het automatisch herkennen van een plan volgen de vlakken nu ook **bochten** in de tekening. Eerder werden randen te hard rechtgetrokken, waardoor ze ingezoomd tot een halve meter naast de tekening lagen. De randen van vlakken zijn ook beter zichtbaar.' },
        { text: 'Ingezoomd op de **iPhone** blijft de tekening scherp en op zijn plek: fijne lijnen vallen niet meer weg en vlakken verspringen niet meer ten opzichte van de tekening.' },
      ],
    },
    {
      version: '0.64.1',
      date: '2026-10-21',
      title: 'Kopbalk past weer op de telefoon',
      items: [
        { text: 'Op de telefoon staat bovenin nu alleen de paginanaam naast het menu, zodat de organisatiekiezer en je profielrondje altijd volledig in beeld zijn. Het logo zie je in het menu en op het overzicht.' },
      ],
    },
    {
      version: '0.64.0',
      date: '2026-10-21',
      title: 'De planner werkt met je eigen artikelen',
      items: [
        { text: 'Staan er artikelen in **Voorraadbeheer** of zijn er webshopproducten gekoppeld, dan gebruikt de planner alleen die artikelen: sproeiers, rotatorkoppen, buisdiameters en hulpstukken. Ontbreekt een onderdeel, dan kiest de planner een alternatief dat je wel hebt of toont het onder **Niet in je assortiment**, zodat het niet ongemerkt in de stuklijst of offerte komt. Organisaties zonder eigen artikelen houden de standaardcatalogus.', for: ['offertes', 'voorraad'] },
        { text: 'Verkoopprijzen uit Voorraadbeheer gelden nu ook in de planner en offertes als er geen webshop is gekoppeld.', for: ['offertes', 'voorraad'] },
      ],
    },
    {
      version: '0.63.0',
      date: '2026-10-21',
      title: 'Webshopbestellingen worden facturen, en facturen gaan vanzelf per mail',
      items: [
        { text: 'Een **afgeronde bestelling in de webshop** wordt vanzelf een factuur, met de klant als debiteur. Betaald via iDEAL? Dan staat de factuur meteen op betaald. Zet het aan bij **Facturen → Instellingen**, met de datum vanaf wanneer (oudere bestellingen zijn al gefactureerd).', for: ['facturen'] },
        { text: 'Facturen **versturen per e-mail** met de factuur als **PDF** in de bijlage, met de knop *Versturen* of automatisch zodra een factuur definitief is. Onderwerp en tekst stel je zelf in.', for: ['facturen'] },
        { text: 'Nieuw tabblad **Debiteuren**: elke klant met een factuur krijgt een debiteurnummer, met het aantal facturen en wat er openstaat. Het nummer gaat ook mee in de export voor Visma.', for: ['facturen'] },
      ],
    },
    {
      version: '0.62.0',
      date: '2026-10-21',
      title: 'Vlakken corrigeren en verschuiven tijdens het tekenen',
      items: [
        { text: 'Een getekend vlak (bijv. het gazon) pas je achteraf aan: selecteer het, sleep een hoekpunt, sleep een middenstip voor een extra punt, of tik een hoekpunt aan en kies **Punt verwijderen**. Met **Opnieuw tekenen** teken je de vorm opnieuw; naam en type blijven. Sproeiers op de rand zitten daarbij niet meer in de weg.' },
        { text: 'Tijdens het tekenen kun je het plan verschuiven zonder je vorm kwijt te raken: met **✋ Schuiven** in de tekenbalk, het scrollwiel of touchpad, de spatiebalk of de pijltjestoetsen. Zoomen doe je met Ctrl + scrollen of door te knijpen.' },
        { text: 'Leidingen hebben duidelijkere kleuren (geen groen meer op het gazon) en een witte rand, zodat ze op elke ondergrond zichtbaar zijn.' },
      ],
    },
    {
      version: '0.61.0',
      date: '2026-10-21',
      title: 'Facturen, verkoopprijzen en de webshop vanuit AquaTech',
      items: [
        { text: 'Nieuwe module **Facturen**: maak een factuur met één klik vanuit een werkorder (de offerteregels, plus meerwerk dat op de werkorder is geboekt) of als losse verkoop. Een concept pas je vrij aan; definitief krijgt hij een doorlopend factuurnummer. Afdrukken of opslaan als PDF, betaald markeren en crediteren.', for: ['facturen'] },
        { text: 'Export voor de boekhouding: een Excel-bestand voor **Visma** met per factuur de omzet per categorie (bijv. *Omzet producten hoog 21%*) en de grootboekrekening, plus de debiteuren. Naam en rekeningnummer per categorie stel je zelf in.', for: ['facturen'] },
        { text: 'In **Voorraadbeheer** heeft elk artikel nu een verkoopprijs, btw-tarief en omzetgroep. Met de webshopkoppeling aan gaan prijs en voorraad vanzelf naar de webshop, en wat in de webshop verkocht is, wordt hier afgeboekt. Producten uit de webshop neem je met één klik over als artikel.', for: ['voorraad'] },
      ],
    },
    {
      version: '0.60.0',
      date: '2026-10-21',
      title: 'Storing of onderhoud melden via het portaal',
      items: [
        { text: 'Werkt er iets niet of wilt u onderhoud? In **Mijn portaal** meldt u nu zelf een storing of onderhoudsverzoek, met een omschrijving en foto\'s. U ziet daar ook onze reactie en wanneer we komen.', for: ['portaal'] },
        { text: 'Nieuwe module **Meldingen**: storingen en onderhoudsverzoeken van klanten met hun foto\'s. Stuur de klant een reactie of maak er met één klik een werkorder van; de gegevens van de installatie en de foto\'s gaan mee, en de klant ziet de afspraak in zijn portaal.', for: ['werkorders'] },
      ],
    },
    {
      version: '0.59.0',
      date: '2026-10-21',
      title: 'Voorraadbeheer',
      items: [
        { text: 'Nieuwe module **Voorraadbeheer**: wat er op voorraad ligt, met locatie, minimumvoorraad en voorraadwaarde. Artikelen neem je met één klik over uit de catalogus van de stuklijst. Ontvangsten, tellingen en correcties boek je per artikel, en alles is als Excel te exporteren.', for: ['voorraad'] },
        { text: 'Een werkorder **reserveert** zijn materialen zolang hij open staat, en wordt hij **Gereed**, dan worden ze vanzelf van de voorraad **afgeboekt**. Op de werkorder zie je in het blok **Voorraad** wat er nodig is, wat er ligt en waar een tekort is; daar kun je ook zelf afboeken of een retour boeken.', for: ['werkorders'] },
      ],
    },
    {
      version: '0.58.0',
      date: '2026-10-21',
      title: 'Werken zonder bereik op locatie',
      items: [
        { text: 'AquaTech is nu als **app op je telefoon** te zetten: kies in de browser *Toevoegen aan beginscherm* (iPhone: deelknop) of *App installeren* (Android).', for: ['werkorders'] },
        { text: 'Geen bereik op locatie? Je **startscherm en werkorders blijven werken**. De klussen van vandaag staan al op je toestel zodra je het overzicht met verbinding hebt geopend. Afvinken, uren, notities en **foto\'s** worden bewaard en vanzelf verstuurd zodra er weer verbinding is. Rechtsonder zie je wat er nog wacht.', for: ['werkorders'] },
        { text: 'Heeft kantoor dezelfde werkorder intussen ook gewijzigd, dan worden beide wijzigingen samengevoegd. Alleen als jullie hetzelfde veld anders invulden, kies je zelf welke versie blijft.', for: ['werkorders'] },
      ],
    },
    {
      version: '0.57.0',
      date: '2026-10-21',
      title: 'Uren en materiaal boeken op de werkorder',
      items: [
        { text: 'In elke werkorder staat nu **Uren en materiaalverbruik**: boek per dag je gewerkte uren (begin, eind en pauze, of gewoon een aantal uren), reistijd en meerwerk, en het materiaal dat je hebt gebruikt of retour neemt. Je ziet meteen hoeveel er geboekt is tegenover de planning.', for: ['werkorders'] },
        { text: 'Geen bereik op de klus? Wat je boekt, blijft op je telefoon bewaard en wordt vanzelf verstuurd zodra je weer verbinding hebt.', for: ['werkorders'] },
        { text: 'Met de knop **Urenstaat** in Werkorders exporteer je de uren en het materiaalverbruik over een periode naar Excel, per medewerker en per dag. Planners en beheerders boeken ook voor een collega en zien de uren van iedereen.', for: ['werkorders'] },
      ],
    },
    {
      version: '0.56.0',
      date: '2026-10-21',
      title: 'Herkennen zonder AI leert van de AI',
      items: [
        { text: 'Herkennen **zonder AI** is veel beter op gekleurde tuinontwerpen: getekende planten en bomen worden geen gazon meer, tekst of een watermerk over het gras snijdt geen stukken uit het gazon, en een logo of legenda naast de tuin wordt genegeerd. Daardoor komen de sproeiers weer netjes langs de randen.' },
        { text: 'Dezelfde tekening geeft met AI nu **altijd hetzelfde resultaat**, en de tweede keer kost het geen API-tegoed. Klopt het resultaat niet, dan kan het in stap 1 opnieuw met **Opnieuw herkennen met AI**.' },
        { text: 'De herkenning zonder AI **leert** van elke AI-herkenning en van elk goedgekeurd plan in je organisatie: welke kleuren en texturen gazon, beplanting, haag of bestrating zijn. Er gaat geen afbeelding mee, alleen kleurtellingen. Hoe vaker er met AI herkend en goedgekeurd wordt, hoe beter het zonder AI gaat.' },
      ],
    },
    {
      version: '0.55.0',
      date: '2026-10-21',
      title: 'Legenda in de tekening',
      items: [
        { text: 'De beregeningsplanner toont nu in elke stap een **legenda** rechtsboven in de tekening: welk vlak wat is (met oppervlak), druppelslang en druppelaars, sproeiers, zones en de systeemelementen. In te klappen met een klik.' },
        { text: 'De legenda staat ook naast de tekening bij **Plan als PNG**, in de Excel-export en op de afdruk.' },
      ],
    },
    {
      version: '0.54.0',
      date: '2026-10-21',
      title: 'AI-kosten in beeld en modelkeuze',
      items: [
        { text: 'Nieuw in Beheer: **AI-kosten**. Je ziet per dag of maand, per gebruiker en per model hoeveel het automatisch herkennen van plannen kost, en per verzoek hoeveel tokens het gebruikte en hoe lang het duurde. Ook te exporteren naar Excel.', for: ['beheer'] },
        { text: 'Kies in **Beheer → Instellingen** welk AI-model plannen herkent: Opus 5.5 (aanbevolen), het goedkopere Sonnet 5.5 of Haiku 5.5, of het krachtigste Fable 5.1.', for: ['beheer'] },
        { text: 'Elke organisatie gebruikt voor AI een **eigen API-sleutel** van Anthropic; vul die in bij Beheer → Instellingen.', for: ['beheer'] },
      ],
    },
    {
      version: '0.53.0',
      date: '2026-10-21',
      title: 'Slimmere sproeierplaatsing en instelbare rotators',
      items: [
        { text: '**Automatisch plaatsen** maakt nu een nette kop-tot-kopindeling: hoeken, randen en binnenin in lijn, met minder koppen, een gelijkmatigere neerslag en veel minder water op terras en paden. Herkende vlakken worden eerst rechtgetrokken.' },
        { text: 'Elke **meerstraalsrotator** wordt automatisch optimaal afgesteld: de juiste kop (MP1000 t/m MP3500 of MP Corner), worp, sproeihoek en richting. Ook bij handmatig plaatsen en verslepen. Bijstellen kan in het paneel of door in de tekening aan de grepen te slepen.' },
        { text: 'De **werkorder** toont per sproeikop de afstelling (kop, sector, sproeihoek, worp en linkerrand), ook op de afgedrukte werkbon en in Excel.', for: ['werkorders'] },
      ],
    },
    {
      version: '0.52.0',
      date: '2026-10-21',
      title: 'Tekening indienen en plannen goedkeuren',
      items: [
        { text: 'Klanten kunnen zonder account **direct een tekening maken** (knop op de inlogpagina) en die ter controle indienen met hun contactgegevens en een vraag.' },
        { text: 'Plannen hebben een **status**: concept, ter controle of goedgekeurd. Een plan van een klant is pas definitief als een installateur het heeft goedgekeurd; een offerte maak je alleen van een goedgekeurd plan.', for: ['plannen.alle', 'offertes'] },
        { text: 'Klaar met tekenen? Met **Ter controle aanbieden** laat je je plan nakijken door een installateur.', for: ['portaal'] },
        { text: 'In het **Plannenoverzicht** zie je met het filter *Ter controle* welke tekeningen op je wachten, met de vraag en de contactgegevens.', for: ['plannen.goedkeuren'] },
        { text: 'Tekening indienen zonder account zet je aan of uit in **Beheer → Instellingen → Toegang**.', for: ['beheer'] },
      ],
    },
    {
      version: '0.51.0',
      date: '2026-10-21',
      title: 'Nieuws en wat is nieuw',
      items: [
        { text: 'Nieuwe pagina **Nieuws**: berichten van je organisatie en een overzicht van wat er in de app is veranderd. Een stip bij Nieuws laat zien dat er iets nieuws is sinds je vorige bezoek.' },
        { text: 'Beheerders plaatsen zelf **nieuwsberichten** voor alle collega\'s (of ook voor klanten), kunnen een bericht bovenaan vastzetten en het desgewenst ook per e-mail versturen.', for: ['nieuws'] },
      ],
    },
    {
      version: '0.50.0',
      date: '2026-10-21',
      title: 'E-mailinstellingen in Beheer',
      items: [
        { text: 'De instellingen voor het versturen van e-mail staan nu in **Beheer → Instellingen**, met ondersteuning voor een Exchange Online-connector (Office 365) en een korte handleiding.', for: ['beheer'] },
      ],
    },
    {
      version: '0.49.0',
      date: '2026-10-20',
      title: 'Rollen zelf instellen',
      items: [
        { text: 'Onder **Beheer → Rollen** stel je per rol in wat iemand mag, wijzig je de naam en maak je eigen rollen aan.', for: ['beheer'] },
        { text: 'Nieuwe rol **Planner**: plant klussen in de agenda en regelt afspraken met klanten, zonder toegang tot offertes of beheer.', for: ['beheer', 'planning'] },
      ],
    },
    {
      version: '0.48.0',
      date: '2026-10-20',
      title: 'Werk uitbesteden',
      items: [
        { text: 'Te veel werk? Bied een werkorder aan bij een andere organisatie op het platform, of neem opdrachten van anderen aan. Nieuwe module **Uitbesteden**; de beheerder zet het aan in de instellingen.', for: ['uitbesteden', 'beheer'] },
        { text: 'Een andere organisatie ziet pas na het aannemen de gegevens van de klant. Jij volgt daarna de voortgang bij de werkorder.', for: ['uitbesteden', 'beheer'] },
      ],
    },
    {
      version: '0.47.0',
      date: '2026-10-20',
      title: 'Sneller',
      items: [
        { text: 'De app reageert sneller: pagina\'s halen minder en alleen de nodige gegevens op.' },
      ],
    },
    {
      version: '0.46.1',
      date: '2026-10-20',
      title: 'Beveiliging',
      items: [
        { text: 'Extra beveiliging bij inloggen en bij de openbare offerte- en afspraaklinks.', for: ['beheer'] },
      ],
    },
    {
      version: '0.46.0',
      date: '2026-10-20',
      title: 'Geen tussenstappen meer',
      items: [
        { text: 'Een offerte of werkorder die je vanuit een ander onderdeel opent, verschijnt meteen. De terugknop brengt je terug naar waar je vandaan kwam.' },
        { text: 'Pagina\'s laden vlotter en de app opent direct op je eigen startpagina.' },
      ],
    },
    {
      version: '0.45.0',
      date: '2026-10-20',
      title: 'Planning overzichtelijker',
      items: [
        { text: 'Elke afspraak in de planning laat kort zien wat er gedaan moet worden, en een klik opent meteen de werkorder.', for: ['planning', 'werkorders'] },
      ],
    },
    {
      version: '0.44.0',
      date: '2026-10-20',
      title: 'Eigen kleuren',
      items: [
        { text: 'De kleuren van de app zijn aan te passen aan de huisstijl van de organisatie; te lichte kleuren worden geweigerd zodat alles leesbaar blijft.', for: ['hoofdbeheer'] },
      ],
    },
    {
      version: '0.43.0',
      date: '2026-10-20',
      title: 'Mijn profiel',
      items: [
        { text: 'Via het rondje met je initialen rechtsboven open je **Mijn profiel**: naam, e-mailadres, telefoonnummer en wachtwoord wijzigen op één plek.' },
        { text: 'Kies een **startpagina**: de app opent dan meteen in het onderdeel waar je het meest mee werkt.' },
        { text: 'Ontvang desgewenst een kopie van de offertes en afspraken die je per e-mail verstuurt.', for: ['offertes', 'werkorders'] },
      ],
    },
    {
      version: '0.42.0',
      date: '2026-10-20',
      title: 'Startscherm voor de installateur',
      items: [
        { text: 'Het overzicht begint met **Vandaag**: je klussen van de dag met adres, route, bellen, instructies en voortgang. Gemaakt voor de telefoon.', for: ['werkorders'] },
      ],
    },
    {
      version: '0.40.0',
      date: '2026-10-20',
      title: 'Planning als agenda',
      items: [
        { text: 'De planning is een agenda met een dag-, werkweek- en maandweergave. Sleep een werkorder naar een tijdstip; de duur volgt uit de uren in de offerte.', for: ['planning'] },
      ],
    },
    {
      version: '0.38.0',
      date: '2026-10-20',
      title: 'Foto\'s en klantdossiers',
      items: [
        { text: 'Maak bij een werkorder foto\'s van voor, tijdens en na de aanleg, rechtstreeks met de camera van je telefoon.', for: ['werkorders'] },
        { text: 'Nieuwe module **Klantdossiers**: per klant alle installaties met foto\'s, materialen en zones, af te drukken als opleverrapport.', for: ['werkorders'] },
        { text: 'In je portaal staan nu ook de foto\'s van de aanleg in het opleverdossier.', for: ['portaal'] },
      ],
    },
    {
      version: '0.37.0',
      date: '2026-10-20',
      title: 'Mijn portaal',
      items: [
        { text: 'In **Mijn portaal** ziet u alles over uw tuinberegening op één plek: offertes, afspraken, de voortgang van de aanleg en het opleverdossier.', for: ['portaal'] },
      ],
    },
    {
      version: '0.36.0',
      date: '2026-10-20',
      title: 'Planning en afspraken',
      items: [
        { text: 'Nieuwe module **Planning**: werkorders inplannen door ze naar een dag en uitvoerder te slepen.', for: ['planning', 'werkorders'] },
        { text: 'De klant bevestigt de afspraak via een link, of vraagt om een ander moment.', for: ['planning', 'werkorders'] },
        { text: 'U krijgt een link om de afspraak voor de aanleg te bevestigen of een ander moment te vragen.', for: ['portaal'] },
      ],
    },
  ];

  /**
   * De versies met alleen de punten die iemand met deze rechten ziet.
   * @param {string[]} rights Rechten van de gebruiker.
   * @returns {object[]} De versies met zichtbare punten (lege versies vallen weg).
   */
  function visibleFor(rights) {
    /**
     * Mag de gebruiker een punt zien?
     * @param {string[]} [list] Rechten waarvan er één nodig is (leeg = iedereen).
     * @returns {boolean} true als het punt zichtbaar is.
     */
    const has = (list) => !list || list.some((right) => (rights || []).includes(right));
    return RELEASES
      .map((release) => ({ ...release, items: release.items.filter((item) => has(item.for)).map(({ text }) => ({ text })) }))
      .filter((release) => release.items.length);
  }

  /**
   * Vergelijkt twee versienummers ('0.9.0' < '0.10.0').
   * @param {string} left Eerste versie.
   * @param {string} right Tweede versie.
   * @returns {number} Negatief, 0 of positief (zoals bij sort).
   */
  function compare(left, right) {
    const leftParts = String(left || '0').split('.').map(Number);
    const rightParts = String(right || '0').split('.').map(Number);
    for (let i = 0; i < 3; i++) if ((leftParts[i] || 0) !== (rightParts[i] || 0)) return (leftParts[i] || 0) - (rightParts[i] || 0);
    return 0;
  }

  const api = { RELEASES, visibleFor, compare, latest: RELEASES[0].version };
  root.AquatechReleases = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
