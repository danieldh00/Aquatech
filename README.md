# AquaTech Hub

AquaTech Hub is een modulair, ERP-achtig pakket voor beregeningsbedrijven, met een eigen webshop. Na het inloggen
kom je op een dashboard met een tegel per module (beheerders krijgen een zijbalk), voor beheerders een blok *KPI's* (een catalogus van vaste KPI's: openstaand bedrag, vervallen facturen, gefactureerd, open en geaccepteerde offertes, open werkorders, webshopbestellingen en -omzet, voorraad onder het minimum, inkooporders onderweg en bezetting; per omgeving kies je in Beheer > Modules > *Dashboard: KPI's* welke aan staan, in welke volgorde en over welke periode; `GET /api/kpis`, per tegel het eigen recht en de module moet aan staan) en een blok *Openstaande taken*
(webshopbestellingen verwerken, bestelvoorstellen goedkeuren; volgt de rechten, `GET /api/tasks`; hetzelfde aantal staat als belletje met teller in de kopbalk). Alles draait als één
webserver in Docker (poort 3300) met PostgreSQL als enige database (een eigen container naast de app, of een externe server zoals Supabase).

| Onderdeel | Wat het doet |
|---|---|
| **Webshop** (`/`) | Eigen winkel met categoriemenu, zoeken, artikelkaarten met aantal en winkelwagenknop (ook voor artikelen met subartikelen) en verpakkingskeuze op de productpagina (elke verpakking heeft een eigen link `product/<naam>/<verpakking>/` met eigen titel en canonical), groothandelsvenster, kortingen per productcategorie voor zakelijke klanten (Beheer > Webshop > Zakelijke kortingen), online betalen (Mollie), op rekening, bestellen als gast (zonder account, als particulier en met direct online betalen; persoonlijke link in de bevestigingsmail, na de bestelling optioneel een account maken; een nieuw account kan pas inloggen na het bevestigen van het e-mailadres (zodra mailserver en webadres zijn ingesteld); Beheer > Webshop > Betalen; daar kies je ook welke betaalmethoden, incl. Bitcoin, onderaan de webshop staan), retouren, SEO (eigen titel en omschrijving voor zoekmachines per artikel, categorie en pagina, merk en EAN in de gestructureerde gegevens, sitemap, JSON-LD, productfeed; de webshop blijft op `noindex` en robots.txt blokkeert alles tot je zoekmachines vrijgeeft in Beheer > Webshop > Zoekmachines), zoeken met relevantievolgorde (exacte artikelnummer eerst) en een ruimere ronde voor meervouden, verwante woorden en typefouten, suggesties onder het zoekveld en een overzicht van zoektermen zonder resultaat (Beheer > Webshopbestellingen > Zoektermen), een eigen koopfunnelteller zonder persoonsgegevens (Beheer > Webshopbestellingen > Funnel), eigen pagina's zonder code bouwen uit blokken (tekst, afbeelding, artikelen, veelgestelde vragen met FAQPage-gegevens en een knop; Beheer > Webshop-inhoud > Pagina's, ook in llms.txt zodra de webshop is vrijgegeven), een cookiebanner volgens de AVG (Accepteren en Weigeren gelijkwaardig, categorieën Noodzakelijk en Analytisch, keuze met datum en versie bewaard en via *Cookie-instellingen* in te trekken; de pagina Cookieverklaring beschrijft per dienst en cookie wat er gebruikt wordt en noemt alleen wat aan staat), Google Analytics 4 met koopfunnel-meting (Beheer > Webshop > Google Analytics) en Microsoft Clarity (Beheer > Webshop > Microsoft Clarity); zonder toestemming van de bezoeker wordt er niets van Google of Microsoft geladen, onzichtbare captcha (Google reCAPTCHA v3, Beheer > Toegang & beveiliging > Onzichtbare captcha; zonder sleutels werken alle formulieren zoals voorheen). Winkelwagen en afrekenen tonen vooraf verzendkosten, levertijd en een drempelbalk naar gratis bezorging, verzendmethodes als keuzekaarten, een vertrouwensstrook (levertijd, gratis vanaf, bedenktijd, telefoon, betalen), het aantal werkt direct bij en *Verder winkelen* keert terug naar de laatst bekeken lijst. De productpagina toont "Nog N op voorraad" bij een kleine voorraad (per artikel te vervangen door een vaste voorraadweergave: op voorraad, met aantal, in nalevering met levertijd, niet leverbaar of wordt samengesteld; Artikelen > artikel > Voorraadweergave in de webshop) en een voorraadmelding ("Mail mij als hij weer binnen is") bij een uitverkocht artikel; het adres wordt na de ene mail gewist. Een niet afgeronde online betaling krijgt na een uur één herinneringsmail zolang de reservering loopt: een account op het bevestigde adres, een gast op het adres dat bij het afrekenen is ingevuld (hoogstens één per adres per 24 uur; uit te zetten in Beheer > Webshop > Betalen). Een zakelijke klant met een winkelwagen vanaf een instelbaar bedrag (standaard 500 euro excl. btw; Beheer > Webshop > Betalen) kan een offerte aanvragen (maakt een concept in Offertes) en elke klant kan een eerdere bestelling opnieuw bestellen. De startpagina en de beregeningscategorieën prijzen de gratis planner aan (verdwijnt als de planner uit staat). Staat standaard uit; dan stuurt `/` door naar de app. Ingelogde medewerkers en beheerders zien in de kop een knop *Beheer* naar `/app/`. |
| **App** (`/app/`) | Dashboard en modules. Openbare offerte- en afspraaklinks staan ook onder `/app/`. |
| Beregening | De beregeningsplanner (hieronder), met *Alles in winkelwagen* vanuit de stuklijst. |
| Plannen, Offertes, Facturen | Plannen met goedkeuring, bulkacties in de offertelijst (selectie exporteren, mailen of afsluiten) en het factuuroverzicht (selectie mailen of exporteren), offertesjablonen met vaste inleiding, voorwaarden en standaardregels om te kiezen in plaats van te typen (bewaren door de beheerder), digitale offerte met akkoord, met automatische opvolging als de klant niet reageert (Beheer > Instellingen > Offerte-opvolging: een herinneringsmail na een instelbaar aantal dagen, één of twee keer, nooit voor een beantwoorde of verlopen offerte) (klant kiezen of meteen aanmaken vult de gegevens in; btw verleggen naar een EU-klant met VIES-controle; betaaltermijn en documenttaal NL/EN per klant op offerte, factuur en mails; interne notitie per offerte (nooit voor de klant); afwijkend afleveradres naast het factuuradres, ook bij afrekenen in de webshop; korting als percentage of vast bedrag met bijschrift; een geaccordeerde offerte omzetten naar een bestelling (status Omgezet, link naar beide kanten, één keer); aanbetaling op de offerte (percentage of vast bedrag: bij akkoord gaat automatisch een aanbetalingsfactuur met betaallink weg, de eindfactuur trekt hem af; uit te zetten in Beheer > Modules); marge in de offerte-editor (per regel en in totaal, met waarschuwing onder een instelbare minimummarge; alleen intern, met het recht Nacalculatie); concept-offerte maken vanuit Claude of ChatGPT via de AI-koppeling, die bij onduidelijkheid eerst terugvraagt), facturen (een conceptfactuur komt klaar zodra een werkorder Gereed gaat, uit te zetten in de factuurinstellingen; PDF, mail, automatische betalingsherinnering en aanmaningen bij vervallen facturen (Beheer > Modules, teksten in Mail-opmaak, per klant uit te zetten, per factuur zichtbaar), Visma eAccounting met overzicht van de toestemmingen, een logboek en bediening: pauzeren, onderdelen aan/uit, intrekken), debiteuren. |
| Werkorders, Planning | Werkorders uit een offerte (automatisch klaargezet zodra de offerte akkoord is, met gereserveerd materiaal en onder *In te plannen*; uit te zetten in Beheer > Modules) of melding, gekoppeld aan een klant uit de klantenlijst (zichtbaar op de klantkaart), agenda, afspraaklink voor de klant, uren en materiaal, foto's, nacalculatie, een prullenbak met terugzetten voor verwijderde werkorders (planner en beheerder). |
| Artikelen en Inkoop | In de zijbalk staat Inkoop (bestelvoorstel, inkooporders, prijsfactor, vracht, leveranciers, mutaties) naast Artikelen. In de artikelenlijst kies je het aantal artikelen per pagina (25, 50, 100, 300 of alles; de keuze wordt onthouden) en kun je meerdere artikelen aanvinken en in één keer archiveren of er etiketten voor printen. Artikelen met subartikelen en afbeeldingen (losse artikelen samenvoegen tot één variabel artikel, per voorstel of met *Alles samenvoegen* na één overzicht; hangen ze aan webshopproducten, dan zet Aquatech de artikelgroep zelf als één variabel product in de webshop en de oude producten op concept, mits de REST-koppeling met "Aquatech is de bron" aanstaat), voorraad met FIFO-kostprijs, leveranciers per artikel (in volgorde van prioriteit met backups en een voorraadstatus per leverancier: is de voorkeur niet leverbaar, dan bestelt het voorstel bij de eerste leverbare backup, met het meerprijsverschil erbij; de verkoopprijs blijft bij de voorkeur), bestelvoorstel per leverancier (automatische concept-inkooporders bij te weinig voorraad, elk uur bijgewerkt; je keurt goed of wijst af, nooit automatisch besteld), inkooporders met ontvangst, inlezen van leveranciersdocumenten met AI en per knop (*Versturen naar leverancier*) mailen naar de leverancier met de inkooporder als PDF (eerst nakijken en aanpassen; er gaat nooit iets automatisch weg, en op de order staat wanneer en naar wie), producttekst door de AI (in het artikel zelf schrijven, controleren en goedkeuren; tabblad Teksten voor concepten in bulk, alleen uit de artikelgegevens, met feitencontrole van getallen en beweringen; met *Alles in één keer schrijven* zoekt de AI eerst de kenmerken van elk artikel op in de bron van de fabrikant (met bronadres en zin, bewaard per artikel) en schrijft daarna één natuurlijke Nederlandse omschrijving uit alleen die bekende gegevens, na een kostenschatting en met Sonnet als standaardmodel; een bestaande omschrijving wordt beoordeeld en alleen vervangen als de nieuwe beter is, met markering per artikel en terugzetten van de vorige tekst; een tekst met een waarschuwing van de feitencontrole gaat nooit live maar wordt een concept), EAN en etiketten met streepjescode (PDF voor een labelprinter, sjablonen in Beheer), verpakkingen per artikel (zak, doos, pallet, ook een doos van zakken; eigen prijs, EAN en doelgroep, ook in winkelwagen en bestelling van de webshop; voorraad en kostprijs per verpakking worden getoond maar zijn afgeleid van het artikel, een verpakking heeft geen eigen voorraad of voorraadwaarde), PDF's van de leverancier per artikel (als download op de productpagina; de AI kan er de technische kenmerken uit lezen als specificaties, met bron per kenmerk), koppeling met WooCommerce. Een artikelgroep toont zijn subartikelen (klein naar groot) met *Subartikel toevoegen*, maten staan met een ×-teken (50 × 25 × 50 mm), en bij een nieuw artikel kies je de webshopcategorie (voorstel uit de naam; zonder categorie staat het onder Overig). Verkoopprijzen met prijs volgens factor volgen de inkoopprijs en de factor automatisch (geen goedkeuring), met elke wijziging in het auditlog. Vracht zit in de kostprijs: tabblad Inkoop > Vracht boekt een vrachtfactuur op ontvangsten en verdeelt het bedrag over de artikelen (per artikel, artikelgroep of categorie een percentage of stuks per eenheid met laadmeters; zonder regel het standaardpercentage), zonder factuur geldt een schatting. Een ontvangst zonder inkooporder (Bewaren en inboeken) is een ontvangstbon: met de vracht van de zending erbij, te filteren op leverancier en datum, en later te koppelen aan een vrachtfactuur. Een PDF van de leverancier (orderbevestiging, proforma, factuur) vul je met AI in het ontvangstformulier in (ook slepen), met alleen koppelen op code, EAN of leveranciersnummer en omschrijving als voorstel; het document blijft bij de bon bewaard en een latere factuur toont de afwijkingen voordat prijzen en kostprijs worden bijgewerkt. |
| Webshopbestellingen | Bestellingen (verzendmethode DPD, pallet, eigen transport of Afhalen in Nunspeet, tarieven, aantalstaffel voor pallet en levertijd per methode in Beheer > Webshop > Verzending; toegestane methodes per artikel of categorie met aantalgrenzen, bijvoorbeeld vanaf 100 stuks alleen pallet, in Beheer > Webshop > Levermethodes; een indicatieve levertijd bij het product en bij het afrekenen, anders *Levertijd op aanvraag*; de beperking per artikel in gewone taal op de productpagina, de verwachte levertijd als indicatie op de bestelpagina en in de orderbevestiging (invulveld `{levertijd}` in Beheer > Mail-opmaak) en in Beheer de levermethode en levertijd bij de bestelling en per artikel), betalingen, terugbetalen, pakbonnen en de lijst *Te picken* (alle pakbonnen in één PDF; bij dropshipping de eigen pakbon van de klant), backorders en deelleveringen (per regel besteld, geleverd en backorder, *Deellevering toestaan*, verwachte datum uit inkoop; in de geopende bestelling per regel *Te leveren nu* met een reden voor wat in backorder gaat, bij *Voorraad klopte niet* met voorraadcorrectie; de tweede en volgende zending krijgt een eigen pakbon *Nalevering*; openstaande backorders komen bovenop het bestelvoorstel), bestellingen bij leveranciers voor een klantorder (vinkje *Laten leveren door leverancier* bij het artikel: een klantorder zet per leverancier een concept klaar, dat je in de geopende bestelling aanpast, van een afleveradres voorziet (klant, eigen magazijn of een ander adres) en goedkeurt; de leverancier krijgt een mail met PDF, wij een kopie, en de volgcode van de leverancier gaat automatisch naar de klant), retouren (per regel of deels goedkeuren in Beheer > Webshopretouren, de creditfactuur gaat dan alleen over het goedgekeurde; met de instelling *Creditfactuur van een retour direct bij goedkeuren maken* in Facturen > Instellingen; standaard komt de creditfactuur bij Afronden) en de margerapportage. Het magazijn pickt met de rol *Picker* (recht `orderpick`, API `/api/orderpick`, zonder prijzen of klantgegevens): gepickte aantallen worden verzonden, minder gepickt blijft op backorder, de pakbon komt per zending en het DPD-label komt uit de koppeling met DPD (Beheer > Koppelingen > DPD verzendlabels: Delis ID, wachtwoord, depot, afzender en testmodus). |
| Gerelateerde artikelen | Per artikel stel je *Past bij* in (handmatig, of met één knop door de AI op basis van opgezochte specificaties met bron en letterlijke zin; zonder gevonden specificatie geen koppeling, de code beslist met vaste regels) en de webshop toont onder *Vaak samen besteld* automatisch wat uit de orderhistorie op relevantie volgt, met de knop *Alles in winkelwagen*. Alleen leverbare artikelen, prijzen volgens de gewone regels; aan/uit via de module *gerelateerde-artikelen*. Zolang de eigen webshop nog leeg is haal je onder Artikelen > Past bij de orderhistorie van de oude WordPress-webshop op (alleen lezen, serverjob, daarna elk uur bijgewerkt): de klanten worden aangemaakt en de regels aan artikelen gekoppeld, ook aan subartikelen van samengevoegde producten; het zijn geen echte bestellingen, maar ze staan wel (alleen lezen, met het label WordPress en een bronfilter) in de lijst bij Webshopbestellingen. |
| Artikelen importeren | Knop *Importeren uit Excel* bij Artikelen: voorbeeldbestand, controle (nieuw, wijzigt, ongewijzigd, fouten met reden) en daarna verwerken; herkend op artikelcode, een lege cel laat een bestaand artikel ongemoeid, de beginvoorraad geldt alleen voor nieuwe artikelen. Ook bruikbaar voor bulkwijzigingen van prijzen en minima. |
| Nieuwe artikelen importeren | Op Alle artikelen de knoppen *Importsjabloon downloaden* en *Artikelen importeren*: een sjabloon met 12 kolommen (interne code, omschrijving, leverancier, inkoopprijs, eenheid, categorie, merk, voorraadstatus, prijsbepaling), eerst een controle met rijnummer en reden per fout (als Excel te downloaden), daarna verwerken. Nieuwe artikelen zijn direct bruikbaar maar verborgen in de webshop; een bestaande code krijgt alleen een nieuwe inkoopprijs. Er wordt niets nieuws aangemaakt (eenheid, categorie, merk en leverancier moeten bestaan). |
| Prijslijst van de leverancier | Bij Artikelen > Leveranciers de knop *Prijslijst importeren*: een Excel-prijslijst (fabrikantcode, EAN of eigen code, brutoprijs of netto inkoopprijs) met kolomkeuze (onthouden per leverancier), ingangsdatum en inkoopkorting (standaard per leverancier, uitzonderingen per categorie of artikel) en eerst een controle in groepen: gewijzigd (oud en nieuw inkoop en verkoop), handmatig aangepast, onbekend (overslaan, koppelen of nieuw artikel, nooit automatisch) en vervallen (optioneel archiveren). Een ingangsdatum in de toekomst zet de prijzen klaar. Bij de voorkeursleverancier wordt het ook de inkoopprijs van het artikel en volgt de verkoopprijs via de prijsfactor; een backup-leverancier verandert de artikelprijs niet. Een leverancier heeft zelf adres, e-mail voor bestellingen, financiële gegevens, leveringscondities (productie- en transporttijd, Incoterm, franco-grens) en meerdere contactpersonen; naam, land, valuta en bestel-e-mail zijn verplicht. |
| Merken & soorten (artikelcodes) | Bij Artikelen > Merken & soorten leg je merken (hoofdgroepen, bijv. UD) en soorten (subgroepen, bijv. KBI) vast waaruit sprekende artikelcodes worden opgebouwd: `MERK.SOORT.DIAMETER.DRAADMAAT` (UD.KBI.20.12) of zonder merk (KBI.20.12), met de draadmaat in duimen als cijfers (¾" = 34). Een codevoorstel controleert direct of de code nog vrij is; een uitgegeven code verandert niet meer. Oude nummers en EAN blijven als zoeknaam bewaard. Bij Artikelen > Bestaande omzetten krijgen bestaande artikelen een voorstel voor soort, diameter, draadmaat en nieuwe code; je past aan, vinkt aan en zet om (de oude code blijft als zoeknaam, de lijst is als Excel te bewaren). |
| Categorieën (artikelen) | Bij Artikelen > Categorieën beheer je de indeling van artikelen in een hoofdcategorie, een tweede categorie en optioneel een derde categorie (hoogstens drie niveaus): toevoegen, hernoemen, verplaatsen, uitzetten (een categorie met artikelen verwijder je niet). De eerste indeling neem je eenmalig over uit het webshopmenu. In het artikelformulier kies je de hoofd- en tweede categorie (verplicht bij nieuw en wijzigen) en optioneel een derde categorie (subartikelen erven die van de artikelgroep). In Alle artikelen filter je op categorie (ook *Zonder categorie*) en deel je geselecteerde artikelen in één keer in; Excel-export en -import hebben de kolommen Hoofdcategorie, Tweede categorie en Derde categorie, en het dashboard toont de taak *Artikelen zonder categorie indelen*. De webshop plaatst een artikel onder zijn eigen categorie (zonder eigen categorie geldt de oude webshopcategorie); de menu-opmaak blijft apart. |
| Voorraadtelling | Jaartelling voor de boekhouding en tussentijdse tellingen: de lijst wordt op een peildatum bevroren (verwachte aantallen, prijs per eenheid), tellers tellen blind per locatie, regels boven een drempel gaan terug naar de teller en afsluiten (met wachtwoord) boekt de verschillen als `telling`-mutaties, alles of niets. Een verschuivende voorraad tijdens het tellen geeft geen vals verschil. API: `/api/stock-counts` (beheer) en `/api/orderpick/counts` (tellers). Beheerscherm: tabblad Telling bij Artikelen (starten, voortgang per locatie, hertellen, afsluiten, Excel). Tellers tellen in de orderpick-app (tab Tellen: locatie kiezen, scannen, aantal invullen, blind), ook zonder verbinding: ingaven wachten op het toestel en gaan mee zodra er weer bereik is. Telstaat (pdf, ook alleen de verschillen) en blanco telformulier per locatie voor tellen op papier (blind, zonder verwacht aantal of prijs) via de knoppen bij de telling. |
| Orderpick | Het scherm voor het magazijn (`orderpick/`, rol *Picker*): te picken bestellingen, de regels op volgorde van magazijnlocatie, scannen met scanner of camera (groen of rood met trillen), aantal vooraf ingevuld met OK en +/−, *Niet aanwezig*, *Order gepickt* met pakbon en DPD-verzendlabel (A6, met volgcode bij de bestelling). De voortgang blijft op het toestel bewaard en een pick zonder verbinding wacht in de offline wachtrij tot er weer bereik is. Dezelfde pagina heeft het tabblad *Ontvangen* (goederenontvangst, `orderpick/#ontvangst`): een bestelde inkooporder kiezen of het ordernummer, de leveranciersreferentie of een artikel scannen, de artikelen scannen en aantallen bevestigen (deelontvangst, meer dan besteld alleen met waarschuwing), waarna de voorraad stijgt (FIFO) en backorders van webshopbestellingen weer in Te picken komen. De picker ziet daar geen prijzen. Niet offline. |
| Klanten | Klantenlijst met zoeken, Excel-export, **bulkacties met vinkjes** (archiveren, terughalen en, voor beheerders met wachtwoord, definitief verwijderen van klanten zonder offertes, werkorders, facturen of bestellingen; de rest blijft bewaard) en **import uit Excel** (voorbeeldbestand, eerst een controle met nieuw/wijzigt/ongewijzigd/fouten, daarna in één keer verwerken; herkend op e-mailadres of naam, adres bij PDOK gecontroleerd, zakelijke klanten alleen door een beheerder), klant aanmaken (adres via postcode, met of zonder inlog, op verzoek een uitnodiging) en een klantkaart met offertes, werkorders en facturen. Een e-mailadres hoort bij hoogstens één actief account. Een zakelijke klant hoeft geen KvK-nummer te hebben; bij een door VIES geldig bevonden btw-nummer uit een ander EU-land is het adres vrij te typen. Een ingevuld btw-nummer wordt bij VIES gecontroleerd en vult een lege bedrijfsnaam; wijkt een ingevulde naam af, dan wordt de VIES-naam voorgesteld (ook voor een klant die in de webshop een zakelijk account aanvraagt) en kiest de gebruiker zelf. Beheerders kunnen per klant een AVG-inzage als Excel downloaden (met akkoordbewijs en afspraaklogboek) en de persoonsgegevens anonimiseren (definitieve facturen blijven bewaard); wissen vraagt het wachtwoord opnieuw en waarschuwt voor werkorders die alleen via het klantrecord (mogelijk op naam) gekoppeld zijn. |
| Meldingen, Klantportaal, Klantdossier | Storingen en onderhoud melden, opleverdossier en installatiedossier per locatie; in het portaal ook facturen met PDF en online betalen via Mollie (de factuurmail bevat ook een betaallink). |
| Uitbesteden, Nieuws, Profiel | Werk tussen organisaties, berichten en versielogboek, eigen voorkeuren en tweestapsverificatie. |
| Globaal zoeken | Zoekveld bovenaan de zijbalk (Ctrl+K of /) dat klanten, offertes, werkorders, facturen en artikelen tegelijk doorzoekt (`GET /api/search`); per soort alleen met het recht van die module. |
| Beheer, Hoofdbeheer | Instellingen, gebruikers en rollen, back-ups, updates installeren vanuit de app, testomgevingen; platform: organisaties, hoofdbeheerders, multitenancy. Archief (Beheer > Systeem > Archief: testgegevens zoals plannen, offertes, werkorders, facturen, bestellingen en klanten in bulk uit de lijsten en KPI's halen, terughalen, of het archief definitief verwijderen; facturen zeven jaar bewaard, planner-leerdata blijft). Kleuren, de opmaak van alle documenten (factuur, pakbon, offerte, werkbon, klantdossier: logo, kop, lettertype, voettekst, met voorbeeld), de mail-opmaak (Beheer > Mail-opmaak: logo, kleuren, voettekst en per soort mail het onderwerp en de tekst met invulvelden, met voorbeeld en testmail) en de Visma-koppeling zijn per organisatie. |

### Beheer in het kort

- **Instellingen** (Beheer → Instellingen) staan in de database en werken zonder herstart: AI-sleutel, het openbare adres van de app (basis van klantlinks en AI-koppeling; zonder dit adres maakt de app geen klantlinks), mail (SMTP, Exchange-connector (alleen hoofdorganisatie; testmail 5 per 10 minuten, dagmaximum voor uitgaande mail) of Microsoft 365 via Graph: HTTPS, dus geen SMTP-poorten nodig; *Automatisch instellen* laat de beheerder inloggen met een Microsoft-code en maakt dan zelf de app-registratie, de machtiging Mail.Send en het geheim aan, met een stappenplan als terugval; Bewaking waarschuwt een maand voordat het clientgeheim verloopt),
  webshop, Mollie, seizoensherinneringen enz. (Visma eAccounting staat onder Beheer → Instellingen → Visma; doorsturen en logboek onder Facturen → Visma). Docker-omgevingsvariabelen zijn alleen startwaarden.
  Geheimen worden versleuteld opgeslagen en nooit volledig getoond.
- **Testomgeving**: elke organisatie kan een testomgeving maken met eigen gegevens en testdata. Koppelingen naar
  buiten (webshop, Mollie, mail, Visma) gaan daar niet mee.
- **Multitenancy** (Hoofdbeheer → Multitenancy, standaard uit): uit = één organisatie, zonder organisatiecode bij
  het inloggen. Aan = meer organisaties naast elkaar, elk met eigen gegevens (afgeschermd met `tenant_id` en
  row-level security in PostgreSQL).
- **Foutopsporing** (Beheer → Instellingen → Foutopsporing, per omgeving, standaard uit): elke onverwachte fout
  krijgt een **foutcode** (ook in het serverlog). Met de debugmodus aan ziet een beheerder bij een fout een paneel
  met de oorzaak (melding, databasecode, plek in de code), met een knop Kopiëren. Klanten en medewerkers zien die
  details nooit; wachtwoorden en sleutels worden er altijd uit gehaald.
- **AI-koppeling** (Beheer → Instellingen → AI-koppeling, per omgeving, standaard uit): voeg het adres
  `https://<server>/app/mcp` toe als connector in Claude of ChatGPT. Na inloggen en toestemming kan de AI klanten
  en artikelen zoeken, een particuliere klant aanmaken en een **concept**-offerte of een nieuwe werkorder (status Nieuw, niet ingepland, zonder offerte) klaarzetten; uren en materiaal boeken op een werkorder (altijd op je eigen naam, met een vraag terug bij twijfel of een dubbele boeking); een urenstaat, de openstaande facturen of een voorraadlijst als Excel-bestand (link van 15 minuten, alleen voor jou); versturen en inplannen doet de
  medewerker zelf. Ook vragen kan: de klantkaart (betaaltermijn, openstaand bedrag), de prijs voor een klant, de status
  van een offerte, werkorder, factuur of bestelling op nummer en wie nog moet betalen, telkens alleen wat de rol mag zien. Ook een **beregeningsplan**: de AI leest een tekening of foto en geeft de vlakken in meters door; AquaTech plaatst de sproeiers, deelt de zones in, maakt de stuklijst met prijzen uit je eigen assortiment en bewaart het als concept (met verslag en aandachtspunten om in de chat te controleren en bij te sturen) en zet het daarna om naar een concept-offerte of een werkorder. Alleen voor medewerkers (klanten kunnen niet koppelen); elke medewerker koppelt zijn eigen account met de
  rechten van zijn rol. Een stap-voor-stap handleiding voor Claude en ChatGPT staat bij de instelling en in Mijn profiel,
  waar ook de gekoppelde apps staan en in te trekken zijn.
- **Herstel tot op een moment**: naast de nachtelijke dump archiveert PostgreSQL elk logboeksegment (WAL), met elke nacht een
  versleutelde basisback-up en elke week een proefherstel. Het herstelpunt is zo ongeveer 5 minuten in plaats van tot 24 uur;
  herstellen gaat met `db-local.sh restore-pitr "<tijd>"` vanaf de Proxmox-host (zie `deploy/apps01/README.md`, servertaak 024).
  De bewaking meldt een falend archief of een mislukte proef.
- **Updates** (Beheer → Systeem → Updates, alleen de beheerder van de hoofdorganisatie; met multitenancy alleen een
  hoofdbeheerder): toont de draaiende en de beschikbare versie met wat er nieuw is. *Nu updaten* (met je wachtwoord ter
  bevestiging) laat de server de nieuwe versie meteen installeren; *Automatisch bijwerken* (standaard aan) installeert
  een nieuwe versie zelf binnen een kwartier, of met het **uitrolvenster** (bijvoorbeeld 22:00 tot 06:00, Nederlandse tijd)
  alleen binnen die uren, zodat klanten niet midden in het afrekenen een onderbreking zien (*Nu updaten* gaat altijd meteen).
  Vóór elke uitrol probeert `update.sh` de nieuwe migraties op een wegwerpkopie van de nieuwste dump
  (`migration-dry-run.sh`); faalt of duurt een migratie daar te lang, dan wordt die versie niet uitgerold. Tijdens de update staat de site ongeveer een minuut in onderhoudsmodus
  (bekijken kan, opslaan niet); start de nieuwe versie niet goed, dan gaat de server terug naar de vorige. De app
  rolt zelf niets uit: het updatescript op de server pakt de aanvraag op (zie `deploy/apps01/README.md`, eenmalig
  inrichten met `setup-app-update.sh`). Onder de update-knop staat de **afvinklijst Servertaken**: wat er op de
  Proxmox-host nog moet gebeuren, met één vast commando (kopieerknop; dat installeert eenmalig een vaste starter die de taken alleen op apps01 uitvoert, nooit op de host zelf); de server vinkt gelukte taken zelf af, handmatig
  afvinken kan ook, en het dashboard toont de open taken. Het image wordt bij het bouwen met cosign ondertekend en `update.sh`
  controleert die handtekening vóór een uitrol (zodra cosign op de server staat, servertaak 011; `IMAGE_SIGNATURE` in `.env`).
- **Logboek** (Beheer > Systeem > Logboek): één plek voor fouten, trage verzoeken, stilstand van de server, mislukte taken en
  bewakingsmeldingen. Elke foutmelding in de app noemt een foutcode en verzoek-id; zoek die in het logboek (filters op niveau,
  bron, periode en tekst, Excel-export). Gebufferd en begrensd opgeslagen in de database (`app_logs`), bewaartermijn instelbaar
  bij Sessies en bewaartermijnen (standaard 14 dagen, fouten 30). Wachtwoorden, sleutels, e-mailadressen en IBAN's komen er nooit in.
- **Bewaking en meldingen** (Beheer > Systeem > Bewaking): de app controleert zelf elke 5 minuten of de database, de schijf, de
  lokale back-up, de hersteltest, de update, de serverfouten, Google Drive, de mailserver, Mollie, Visma, de webshopsynchronisatie en de
  AI-dienst werken. Bij een storing komt er een incident in Beheer en een melding per e-mail en/of webhook; bij herstel volgt
  een herstelmelding en een herinnering zolang het open blijft. Een extern *heartbeat*-adres (bijvoorbeeld healthchecks.io)
  vangt het geval dat de app of de server zelf uitvalt. Alles is instelbaar in de app (ontvangers, drempels, dempen per controle).
- **Uitgaande mail met herhaalpogingen**: klantmails die zonder toezicht verstuurd worden (bestelbevestiging, verzendmail, betaal- en seizoensherinneringen) worden bij een tijdelijke mailstoring versleuteld bewaard en na 5 min, 30 min, 2 u en 6 u opnieuw geprobeerd; blijft het mislukken, dan meldt Bewaking dat. Een blijvende fout (geen mailserver, ongeldig adres) geeft meteen een fout, zoals altijd.
- **Trage verzoeken en stilstand** (serverlog): elk verzoek of elke achtergrondtaak vanaf `SLOW_REQUEST_MS` (standaard 1000 ms) komt met
  `[traag]` in het log, met genormaliseerd pad (zonder id's of querystring), status, omgeving, aantal databasequeries en
  -tijd en externe aanroepen. Stilt de hele server `SLOW_STALL_MS` (standaard 1000 ms) of langer, dan volgt een regel
  `[stilstand]` met wat er toen liep. Zoek ze met `docker logs <container> | grep -E '\[(traag|stilstand)\]'`. De dagelijkse
  versleutelde back-up draait in een eigen proces met lagere prioriteit, zodat het kopiëren van de database de pagina's niet stilzet.
- **Beveiliging**: sessies alleen als hash, wachtwoorden met scrypt, tweestapsverificatie (TOTP; verplicht voor beheerders en hoofdbeheerders, noodschakelaar `ADMIN_TOTP_REQUIRED=0`), versleutelde
  back-ups (dagelijks, ook vóór elke update, optioneel automatisch naar Google Drive vanuit Beheer; losse records, velden of orderregels terugzetten uit een back-up in Beheer, ook rechtstreeks vanaf Google Drive; elke week een automatische hersteltest van de nieuwste back-up in een wegwerp-Docker-container waarin ook een tijdelijke kopie van de app start, inlogt en gegevens ophaalt, met uitslag in Beheer > Systeem > Hersteltest en een melding van de bewaking bij falen; los daarvan een wekelijkse hersteltest van de nieuwste back-up op Google Drive, die de app zelf ophaalt, in een tijdelijk schema naast de database inleest en daarna ook in een wegwerpdatabase met een tijdelijke kopie van de app laat inloggen en gegevens ophalen, Beheer > Systeem > Hersteltest Google Drive; bij verlies van de server een gedocumenteerd noodherstel uit de Drive-kopie met `db-local.sh restore-app`, zie `deploy/apps01/README.md`), auditlog. Zie *Beveiliging en privacy* in `hub/DOCS.md`.

## Beregeningsplanner

Webapplicatie om een automatische tuinberegening te ontwerpen, geïnspireerd op de werkwijze van de DVS Beregnungsplaner: gebieden tekenen → systeemelementen → sproeiers → zones en leidingen → stuklijst.

De openbare planner (`?tekenen`, zonder account) is ook een verkoopkanaal: bij de stuklijst staat een prijsindicatie incl. btw, met *Materiaal bestellen* (winkelwagen, alleen als de webshop open staat en bestellen aan is) en *Offerte voor aanleg aanvragen*. Elke ingediende tekening wordt een lead met een concept-offerte (alleen met de module Offertes aan; hoogstens 20 per organisatie per uur, daarboven komt de tekening wel binnen maar zonder offerte).

De planner zelf is volledig client-side (HTML/JS, geen build-stap). Er zijn twee manieren om hem te draaien:

| Manier | Hoe |
|---|---|
| **Eigen server** (Docker) | `docker compose up -d --build` in de root → `http://<server>:3300/app/`; bij de eerste aanmelding maak je het eerste beheerdersaccount aan. Zie *Server (Docker)* in `hub/DOCS.md`. |
| **Lokaal** | `hub/frontend/index.html` (dashboard) of `hub/frontend/beregening/index.html` direct in de browser openen |

## Stappen

| Stap | Functie |
|---|---|
| 1. Project & ondergrond | **Beregeningsmethode** per soort vlak (druppelslang, druppelaars, sproeiers of geen); **Plan laden en concept maken**: plan (JPG/PNG/PDF) wordt gelezen (schaal + vlakken), lokaal zonder AI (kleur + tekstherkenning) of met AI en er wordt direct een volledig concept gemaakt (optioneel bewaart de organisatie goedgekeurde tekeningen versleuteld als meetcorpus, Beheer → Koppelingen → AI-herkenning, om de herkenning zonder AI te meten en te verbeteren: `npm run recog-bench`, `tools/corpus-export.js`); of alleen als ondergrond laden en de schaal zelf kalibreren |
| 2. Gebieden tekenen | Gazon, beplanting/border, haag, plantenbak, *mag nat worden*, *moet droog blijven*; **toverstaf** (vlak op kleur uittrekken), vrije vorm of rechthoek, hoekpunten verslepen/toevoegen |
| 3. Systeemelementen | Wateraansluiting (dynamische druk + debiet, emmertest-tip), besturing, ventielkast, waterpunten |
| 4. Sproeiers | Automatisch kop-tot-kop plaatsen of handmatig (sproeihoek wordt op rand/hoek automatisch bepaald); neerslagsimulatie met gelijkmatigheid (DU), droge plekken en water op vlakken die droog moeten blijven |
| 5. Zones & leidingen | Automatische zone-indeling per sproeiergroep binnen het beschikbare debiet; leidingtracé (MST) met PE-diameterkeuze en drukverlies |
| 6. Stuklijst & export | Uitvoeringsniveau Basis / Standaard / Premium, beregeningsschema (looptijd per zone) en **export naar Excel** |

## Excel-export

Het `.xlsx`-bestand bevat de tabbladen:

- **Project** – uitgangspunten, aandachtspunten en een afbeelding van het plan
- **Stuklijst** – artikelcode, omschrijving, aantal, eenheid, prijs, totaal (formules), subtotaal, btw 21% en totaal
- **Zones** – debiet, druk na ventiel, druk op kritisch punt, status, neerslag en looptijd per beurt
- **Sproeiers** – positie, worpwijdte, boog, richting, debiet, berekende druk en kop
- **Leidingen** – per leidingdeel diameter, lengte, debiet, snelheid en drukverlies

## Rekenmodel (indicatief)

- Sproeierdebiet: `Q [l/u] = neerslag [mm/u] × r² × sproeihoek/360` (gelijke neerslag bij vierkantsverband); strooksproeier `Q = neerslag × lengte × breedte`.
- Neerslagsimulatie: driehoeksprofiel per sproeier op een raster van 0,15–0,5 m.
- Max. zonedebiet: 90% van het opgegeven beschikbare debiet.
- Drukverlies: Hazen-Williams (C = 140, PE PN6), +10% voor hulpstukken, 0,3 bar voor filter/terugstroombeveiliging/hoofdkraan en 0,2 bar per magneetventiel. Hoogteverschillen worden niet meegenomen.
- Diameterkeuze: kleinste PE-buis met stroomsnelheid ≤ 1,5 m/s.

## Aanpassen

- **Artikelen en prijzen**: `hub/frontend/beregening/js/catalog.js` → `C.articles` (prijzen zijn indicatief, excl. btw).
- **Sproeiertypes, druppelslang, buizen en hydraulische uitgangspunten**: eveneens in `hub/frontend/beregening/js/catalog.js`.

## Opslag

Ingelogd wordt een plan op de server bewaard (met historie); zonder server wordt het project in de browser (localStorage) bewaard. Met **Opslaan/Openen** werk je met een `.aquaplan.json`-bestand, zodat je projecten kunt archiveren of delen.

## Nieuwe module toevoegen

1. Maak `hub/frontend/<id>/index.html` met eigen css/js in die
   map en laad `../shared/brand.css` voor de huisstijl, `../shared/common.js` in de `<head>`, daarna
   `../dashboard/modules.js` en `../shared/sidebar.js`. Alle URL's relatief; terug naar het dashboard met `href="../"`.
2. Zet de module in `hub/frontend/dashboard/modules.js` op
   `status: 'actief'` met `href: '<id>/'`.
3. Klaar: de server serveert elke map met een `index.html` als module (ook
   `<id>` zonder slash en diepe paden). Tests controleren de verwijzingen.
4. Heeft de module eigen instellingen in Beheer of eigen instellings-API's? Vul dan `configuration` in
   `modules.js` in (`sections`, `settings`, `routes`). Staat de module uit (Beheer > Modules aan/uit), dan
   verdwijnen die secties uit Beheer en weigert de server wijzigingen daarvan (409 `module_off`). Bewaarde waarden
   blijven staan.
5. Is de functie niet essentieel? Geef haar een schakelaar in Beheer > Modules: `category` + `summary` op de module, of een regel
   in `FEATURES` voor een onderdeel zonder eigen pagina (standaard aan). De server volgt hem met `ModuleTools.isOn`.

## Structuur

```
docker-compose.yml, .env.example     de server als Docker-container (poort 3300)
deploy/apps01/                       uitrol op de server (update.sh, compose.yml)
changes/                             releasenotes per PR (worden bij de release versie + changelog)
hub/                               de app (AquaTech Hub; de planner is module `frontend/beregening/`)
  Dockerfile, CHANGELOG.md, DOCS.md
  backend/
    src/server.js                    Express: pagina's, modules, login en alle /api-routes
    src/backup.js                    versleutelde back-ups (ook als opdracht: node src/backup.js create)
    src/paths.js                     vaste mappen (frontend, pagina's)
    src/paginas/                     inloggen, eerste beheerder, wachtwoord wijzigen
    src/database/                    PostgreSQL: verbinding, schema en migraties, rijen uitvoeren/inlezen (back-ups)
    src/beveiliging/                 sessies, versleuteling, limieten, netwerkcontrole, meekijken
    src/platform/                    gebruikers/tenants (store), instellingen, rollen, mail, nieuws, foutmeldingen, testdata
    src/beregening/                  plan herkennen (AI), geleerde herkenning, tekening indienen, sproeiers
    src/verkoop/                     offertes, facturen (+ PDF en mail), debiteuren, Visma
    src/webshop/                     eigen webshop (storefront-*), betalen (Mollie), bestellingen, retouren, SEO, WooCommerce
    src/uitvoering/                  werkorders, uren/materiaal, foto's, uitbesteden, meldingen, klantportaal
    src/artikelen/                    artikelen en voorraad
    test/                            node --test (ook tegen PostgreSQL met TEST_DATABASE_URL)
    tools/codestyle.js               controle op de codestijl (npm run codestyle)
    tools/typecheck.js               typecontrole met // @ts-check en tsc (npm run typecheck)
    tools/generate-row-types.js      genereert src/database/row-types.js uit het schema (npm run row-types)
    tools/tenant-filter.js           controle dat elke query op tenant_id filtert (npm run tenant-filter)
  frontend/                          alle paden relatief, gewone <script>-tags (werkt ook via file://)
    index.html, dashboard/           startpagina en moduleregister (dashboard/modules.js)
    shared/                          huisstijl, zijbalk, rollen, thema, offline, gedeelde hulpfuncties
    sw.js, manifest.json             offline werken (PWA)
    beregening/                      de beregeningsplanner (index.html, css/, js/, vendor/)
    beheer/, hoofdbeheer/            beheer van de organisatie en van het platform
    offertes/, facturen/             verkoop (rekenkern: quote-core.js, invoice-core.js)
    werkorders/, planning/           uitvoering (rekenkern: workorder-core.js, worklog-core.js)
    artikelen/, webshop-bestellingen/, uitbesteden/, meldingen/, klantdossier/, plannen/, nieuws/, profiel/, portaal/
    openbaar/                        pagina's zonder login (digitale offerte, afspraak)
```

Elke module is een map onder `frontend/` met een eigen `index.html`; de
serverkant van een module staat in de map van het onderwerp onder
`backend/src/`. Een `*-core.js` in de frontend is UMD en wordt ook door de
server geladen (dezelfde berekening aan beide kanten).

## Ontwikkelen

```sh
cd hub/backend && npm install
# PostgreSQL is verplicht (docker compose up -d postgres in de root start er een; zie docker-compose.yml)
DATABASE_URL=postgres://aquatech:<wachtwoord>@127.0.0.1:5432/aquatech DATA_DIR=/tmp/bp PORT=3300 node src/server.js   # http://localhost:3300/app/ -> eerste beheerder aanmaken
# Optioneel (aanvalsanalyse AV-11): DATABASE_MIGRATE_URL=<eigenaar> migreert bij de start; DATABASE_URL is dan een rol die alleen gegevens leest en schrijft.
TEST_DATABASE_URL=postgres://… npm test         # node --test tegen PostgreSQL (zonder TEST_DATABASE_URL falen de tests met een duidelijke melding)
```

- `master` is productie. Elke wijziging gaat via een eigen branch en een pull request; een wijziging in
  `hub/` vraagt een bestand `changes/<naam>.md` met releasenotes (zie `changes/README.md`); het
  versienummer, `CHANGELOG.md` en `frontend/nieuws/releases.js` worden na het mergen automatisch bijgewerkt. Werk dit README bij als een PR features of de installatie wijzigt.
- Een PR merget pas als de tests (tegen PostgreSQL), de releasenotes-controle en de verplichte controles **Claude code
  review** en **Claude security review** (`.github/workflows/claude-review.yml`) groen zijn. CodeRabbit is uitgeschakeld;
  vóór go-live volgt eenmalig een handmatige deep scan met CodeRabbit.
- **Beveiligingsscans** (`.github/workflows/security.yml`): gitleaks (geheimen in de historie) en een Trivy-scan van het image (hoog/kritiek met beschikbare oplossing); bij code-wijzigingen in een PR, op master en wekelijks. CodeQL (`.github/workflows/codeql.yml`, JavaScript/TypeScript en de workflows, regelset security-extended, bij elke PR, op master en wekelijks) is weer terug (besluit Daniël 2026-11-26, naast de Claude security review). Secret scanning en push protection staan in de GitHub-repo-instellingen (Settings > Code security).
- **Rooktests na elke uitrol** (`tests/smoke`, workflow `rooktests.yml`): Playwright tegen de live omgeving, alleen lezen; secrets en werking in `tests/smoke/README.md`.
- Na het mergen verhoogt `release.yml` de versie (+1 patch) en bouwt het image `ghcr.io/danieldh00/aquatech:<versie>`; de server
  (`deploy/apps01/`) rolt het binnen 15 minuten uit (of meteen met *Nu updaten* in Beheer; automatisch bijwerken kan
  daar uit), met onderhoudsmodus, een back-up vooraf en rollback bij een fout.
- **Omgevingsvariabelen** staan met type, standaard en uitleg in `hub/backend/src/config.js`; een foute waarde stopt het opstarten (`PORT`) of staat als waarschuwing in het log. `npm run coverage` geeft een dekkingsrapport, `tools/module-boundaries.js` bewaakt de afhankelijkheden tussen backendmappen en de layoutcheck test de shopschermen met axe-core op toegankelijkheid. `tests/layout/e2e-flows.js` (`npm run e2e`, met `TEST_DATABASE_URL`) loopt twee volledige klantreizen in een echte browser: bestellen als gast met betalen (nagebootste Mollie) en een offerte ondertekenen tot en met de factuur.
- Werkafspraken (codestijl, queries, beveiliging, mappen) staan in `CLAUDE.md`.
