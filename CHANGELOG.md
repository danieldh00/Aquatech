# Changelog

## 1.152.1

De omgekeerde richting van "Past bij" (TAK-0134) is vervallen: het veld `fitted_by` is uit de catalogus van de webshop en de helptekst van het blok klopt weer. Keuzes in offertes gebruikten die richting niet en blijven gelijk. Melding: TAK-0690.

## 1.152.0

`PdfReader` weigert een PDF met een objectstream die niet uit te pakken is (ASCII85Decode, ASCIIHexDecode of DecodeParms) in plaats van de objecten daarin stil weg te laten. Zo'n PDF krijgt de bestaande melding dat hij niet kan worden gelezen en het origineel blijft bewaard. Melding: TAK-0692.

## 1.151.9

Server task 0033 and the commands `artikelgegevens:exporteren` and `artikelgegevens:overnemen` bring the article data and stock of a production Hub in use up to date with the test stand, matched on id, all or nothing, with a trial and a way back (ADR 0200). VPS task 019 runs only the trial. Melding: TAK-0687.

## 1.151.8

`POST /api/stock/bulk-book` geeft `receipts` terug, het aantal echt geboekte ontvangsten; alleen dan opent de kaart "Bestanden bij deze ontvangst". De kop "Leverancier (nummer)" in het importbestand voor nieuwe artikelen viel samen met "Leverancier" en heet nu "Nummer leverancier". Het scherm verwachtte bij deze import de velden `hidden` en `sheet`, die alleen de gewone import stuurt. Melding: TAK-0689.

## 1.151.7

`PdfRebuild` haalt ASCII85Decode en ASCIIHexDecode van streams af (`PdfAscii`) en controleert het resultaat opnieuw op decompressiebommen; LZW en RunLength blijven geweigerd. De catalogus laat een PDF van een subartikel weg als het hoofdproduct hetzelfde bestand toont. De zijbalk houdt op pagina's zonder groep de stand die hij had. Melding: TAK-0682, TAK-0683, TAK-0681.

## 1.151.6

VPS task 018 fetches the requests of the old website into the production Hub (`0031 --aanvragen`), each request once. It does nothing on the test stand or when the old website is no longer on the server. Melding: TAK-0685.

## 1.151.5

De code van de leverancier (`article_suppliers.supplier_sku`) heet overal "Leverancierscode": artikelscherm, inkooporder (scherm, PDF, Excel), besteladvies, prijslijst, "Specificaties in Excel" en het voorbeeld voor nieuwe artikelen. De prijslijst leest "Fabrikantcode" nooit als code van de leverancier, ook niet via de onthouden kolomkeuze (`ignores_manufacturer_code`). "Voorraad boeken" leest een oude kolom "Fabrikantcode" niet meer en meldt dat in de controle. Geen migratie. (Melding: TAK-0676)

## 1.151.4

Bestanden (PDF, JPG, PNG, WebP en Excel) bij ontvangsten, inkooporders en vrachtfacturen, in de blokken Inkoop en Vracht, alleen voor wie inkoopprijzen mag zien. Het ene document per inkooporder is hierin opgegaan. Nieuwe tabel `stock_files` (migratie 0710). Melding: TAK-0677.

## 1.151.3

Server task 0031 refuses to take over the website again once its public address leads to this Hub, because that would replace the visits the Hub counted itself; `--aanvragen` and `--vergelijken` still work. The check is shared with 0032. Melding: TAK-0680.

## 1.151.2

Het vak voor nieuwe codes staat boven de lijst Subartikelen in plaats van onder de laatste rij. (Melding: TAK-0643)

## 1.151.1

Het Excel-bestand van Voorraad boeken toont de transportkosten per eenheid in vier decimalen. Vul je alleen aantallen in, dan blijft de exacte schatting van de vracht staan. Halve centen worden naar boven afgerond. Melding: TAK-0679.

## 1.151.0

De artikelexport en -import hebben de kolommen Merk, Fabrikantcode, Bestellen per webshop, Minimum en Maximum voorraad, het tabblad "Leveranciers" (`SupplierSheet`) en het tabblad "Keuzes" voor de keuzelijsten. De export kent `search`, `brand` en `category_id`. De import gaat tot 5000 artikelen en slaat een groot bestand in delen op (`next`, `from`). Een onbekend merk of een onbekende leverancier is een fout. De kolom "Fabrikantcode" is nu de code van de fabrikant; het nummer van de leverancier heet "Leverancierscode". Geen migratie. (Melding: TAK-0674) Een nummer dat later op een oude inkooporder wordt ingevuld, blijft staan bij het opruimen van vervoerdersgegevens.

## 1.150.7

Voorraad boeken leest "Transportkosten per eenheid" uit het Excel-bestand en zet die op de ontvangst. Nieuwe soort "Transportkosten aanvullen" doet dat voor ontvangsten die al geboekt zijn, zonder mutatie. Een vrachtfactuur gaat voor. Kolommen die niet worden ingelezen heten "(alleen info)". Melding: TAK-0679.

## 1.150.6

Voorraad heeft een categoriefilter, ook bij "Stand op" en in het Excel-bestand. De tegels volgen zoeken, categorie en "Toon" over alle gevonden artikelen. Zonder filter blijft de waarde die van alle voorraad. Melding: TAK-0678.

## 1.150.5

Tellijst, Voorraad boeken (scherm en Excel) en Nieuwe telling: een subartikel zonder eigen categorie telt mee in de categorie van zijn artikelgroep, in de tellijst ook voor het merk (`Article::ownOrOfGroup`). Melding: TAK-0675.

## 1.150.4

Waarschuwing en afrondknop bij conceptregels die geen veelvoud van `order_qty` zijn (`order-quantities.ts`, `GET /api/purchasing/suppliers/{supplier}/order-quantities`). (Melding: TAK-0672)

## 1.150.3

"Bulk bewerken" heeft het veld "Leverancier" met "Toevoegen" of "Vervangen" (`POST /api/articles/bulk-supplier`, met `preview` voor de controle). De verkoopprijs verandert niet; een andere factor geeft een voorstel bij Prijzen na te kijken. Geen migratie. (Melding: TAK-0673)

## 1.150.2

Pompcurve wordt ingevuld bij elk nieuw subartikel (`NewSubItemCurves`, `ReadSeriesCurvesJob`, migratie 0709); `group_documents` in de media van een artikel. (Melding: TAK-0668)
Bij "Hier plakken" onder Subartikelen vult een PDF die dan pas gelezen wordt niets meer in bij de bestaande rijen, en een klik op "Opslaan" of "Annuleren" gaat niet meer verloren na het typen van een code. (Melding: TAK-0643)

## 1.150.1

Leeg vak onder de lijst Subartikelen dat alleen nieuwe rijen maakt (`useSubItemSheet.ts`, `addNumbers`). (Melding: TAK-0643)

## 1.150.0

Pakketten worden gevolgd bij de vervoerder zelf: `DhlEcommerceClient` (zonder sleutel) en `DhlUnifiedClient` (sleutel bij Beheer, hoogstens 240 vragen per dag, nummers na 30 dagen gewist) vervangen 17TRACK. Migratie 0707 ruimt de oude sleutel op. Nieuwe hosts in het uitgaande filter: `api-gw.dhlparcel.nl` en `api-eu.dhl.com`, servertaak 050 (apps01) en 016 (VPS). (Melding: TAK-0649) Pakketten, leverancierslink en `{invullink}` voor elke inkooporder, veld `tracking` in de lijst. (Melding: TAK-0659) `customer_delivery` op een concept, het concept volgt het adres van de klantorder en bestellen of mailen met een onvolledig adres wordt geweigerd. (Melding: TAK-0661)

## 1.149.0

Elke webshopklant kan vooraf per bank betalen (Melding: TAK-0660, ADR 0173). De bestelling volgt de bestaande vooraf betaalde verkooporder: niet picken voor de betaling, factuur bij "Betaling ontvangen", herinnering na 7 dagen en voorraad vast zolang als bij op rekening. Conceptbestellingen bij de leverancier komen er pas na de betaling. Zulke bestellingen tellen voor de betaling niet mee in de KPI's "Te verzenden bestellingen" en "Webshop-omzet". Het aantal onbetaalde bestellingen per bezoeker en per klant is begrensd. De tekst "Betaling" in de voorwaarden is aangepast.

## 1.148.3

- Servertaak 0021: `--sleutel-overnemen <andere stack>` neemt de hoofdsleutel van een andere stack op dezelfde server over en maakt de
  back-ups daarna opnieuw, met controle. `--sleutel-zetten` weigert een app-sleutel (Melding: TAK-0663).
- Servertaak 0025 (`aquatech-servertaken controle`) vindt de containers op dienst in plaats van op naam, dus ook na een update zonder
  onderbreking (Melding: TAK-0663).

## 1.148.2

`deploy/vps/servertaken.sh`: taak 003 controleert of het token echt de gegevens van een tunnel bevat, haalt het ook uit het hele installatiecommando en vraagt het opnieuw na een verkeerde plak. Zolang de stack nooit gestart is, vraagt een volgende run het token opnieuw. Melding: TAK-0662.

## 1.148.1

Geen webshoppagina is nog breder dan een telefoon (Melding: TAK-0657). Lange woorden breken af, flex- en gridblokken mogen krimpen en de verborgen knop "Wijzig" in de winkelwagen neemt geen plaats meer in. De e2e-test `shop-width.spec.ts` tekent alle soorten webshoppagina's op 360 en 390 px, ook met een woord van 150 tekens in elke tekst.

## 1.148.0

- Tweestapsverificatie is verplicht met elk recht op klanten, offertes, verkooporders of facturen, ook als alleen die persoon het heeft; wie werkorders uitvoert mag klanten bekijken zonder (ADR 0198). Instellen beëindigt de andere aanmeldingen van het account. (Melding: TAK-0653)
- De controle op gelekte wachtwoorden bereikt haar dienst nu ook op de servers, en de rooktest bewaakt dat. Een e-mailadres van een winkelaccount geldt pas als bevestigd na bewijs. Een test bewaakt de lijst van routes zonder inloggen. (Melding: TAK-0652)
- De link in de mail van een gastbestelling werkt tot 2 jaar na de bestelling. Overgenomen teksten van de website worden na de controle opgeschoond. De controle op geheimen kijkt ook in de tests. Dependabot houdt Docker-images en GitHub Actions bij. (Melding: TAK-0654)

## 1.147.6

Pump curve on the product page: only the curves with the same highest flow as the shown variant, and a height axis that follows the shown pump (Melding: TAK-0656).

## 1.147.5

Een lezing van de PDF's van een hoofdproduct vult de lege vakken "Fabrikantcode" als voorstel (`useSubItemSheet.ts`, `proposeAll`), met een melding per rij; een PDF zonder codes geeft een korte tekst. (Melding: TAK-0643)

## 1.147.4

"Toevoegen" bij een ontbrekende variant slaat direct op als het voorstel volledig en zeker is; het venster opent alleen bij een markering, een twijfelgeval, een leeg voorstel of een geweigerde naam of waarde (`useSeriesVariants.ts`). (Melding: TAK-0639)

## 1.147.3

Het label "Fabrikantnummer" is overal "Fabrikantcode"; alleen de naam, de Excel-bestanden zijn gelijk gebleven. (Melding: TAK-0643)

## 1.147.2

"Toevoegen" bij een ontbrekende variant toont eerst een voorstel voor naam en optiewaarde naar het voorbeeld van de bestaande subartikelen (`VariantTitle.php`); getallen die de PDF niet noemt worden gemarkeerd en opslaan kan pas zonder markering. (Melding: TAK-0639)

De webserver wacht nu ook bij het lezen van ontbrekende varianten en van pompcurves 130 in plaats van 60 seconden op het AI-antwoord (`ops/docker/web/nginx.conf`), zodat een lange PDF niet halverwege wordt afgebroken. (Melding: TAK-0639, TAK-0637)

## 1.147.1

De regel over leidingverlies en druk onder de pompcurve in de webshop is weg. (Melding: TAK-0637)

## 1.147.0

Track & trace van leveranciers: tabel `purchase_order_parcels` (migratie 0703), nummer en vervoerder uit de geplakte link, elk uur de status via 17TRACK (`FollowParcelsJob`, alleen nummer en vervoerder gaan mee) en het blok "Levering" op de bestelpagina. De mail met de code (`tracking_*`) is vervallen. (Melding: TAK-0649) Openbare pagina `/app/track` voor de leverancier met een geheim in het adresdeel na `#`, 90 dagen geldig en in te trekken. (Melding: TAK-0650) Bezorglocaties (`delivery_locations`, migratie 0702) op inkooporder en leverancier, met extra werkdagen voor de datum van de klant. (Melding: TAK-0651)

## 1.146.4

Het laatste AI-antwoord over de varianten wordt per hoofdproduct bewaard (`series_readings`, migratie 0705) en zonder nieuwe AI-vraag opnieuw getoond. (Melding: TAK-0639)

## 1.146.3

Boven de grafiek staat "Dit is de opgave van de fabrikant."; de regel "Gegevens van de fabrikant (50 Hz)." eronder is weg. (Melding: TAK-0637)

## 1.146.2

Teksten op het scherm naar het Nederlands als voorstel (`SpecDutch`, POST `/api/articles/{article}/specs/dutch`), en een compacte bronregel in het raster. (Melding: TAK-0641)
Het nog niet uitgebrachte kenmerktype "Bereik" is weer verwijderd; migratie 0704 maakt er een tekst van met behoud van de waarden. (Melding: TAK-0640)

## 1.146.1

Zet iemand een artikel-PDF zelf aan of uit terwijl de eenmalige ronde ermee bezig is, dan staat hij niet meer als "verborgen gebleven" in het auditlog. Twee tests lezen het auditlog nu in vaste volgorde. (Melding: TAK-0644)

## 1.146.0

- Melding: TAK-0647. `POST /api/articles/{id}/link-items` en `POST /api/articles/merge` nemen met `move` ook subartikelen van een ander hoofdproduct aan: allemaal of geen, onder een slot.

## 1.145.0

- Melding: TAK-0643. `POST /api/articles/{id}/documents/variants` geeft ook `numbers` en `pdf`. Het losse blok met ontbrekende varianten is vervallen; de rijen staan in `ArticleSubItems.vue`.

## 1.144.1

Nieuwe artikel-PDF's zijn standaard zichtbaar in de webshop, met de bestaande controle en herbouw; lukt dat niet, dan blijft de PDF verborgen met de reden erbij. Bestaande PDF's worden eenmalig zichtbaar gemaakt (migratie 0701, taak `artikel-pdfs-zichtbaar`), met een regel per PDF in het auditlog. (Melding: TAK-0644)

## 1.144.0

- Melding: TAK-0643. Nieuwe kolom `articles.manufacturer_code` (migratie 0700, uniek per bedrijf zonder spaties en voorloopnullen), los van het artikelnummer van de leverancier. `POST /api/articles/{id}/sub-items/check` beoordeelt de rijen, `PUT /api/articles/{id}/sub-items` bewaart ze allemaal of geen.

## 1.143.2

Veld "Zoektermen en aanwijzingen" per kenmerk (`spec_attributes.search_hints`, migratie 0699), gebruikt bij het uitlezen van PDF's en foto's en bij het opzoeken. (Melding: TAK-0642)

## 1.143.1

Uitlezen van specificaties: ingevulde waarden wijzen de rij aan, een keuze bij meer rijen per variant en een reden bij een leeg veld. (Melding: TAK-0641)

## 1.143.0

Na het uitlezen van de PDF's van een hoofdproduct een lijst met ontbrekende varianten, met Toevoegen, Niet voeren en Toch voeren (migratie 0698). Een variant met een voorlopige code blijft buiten de webshop. (Melding: TAK-0639)

## 1.142.9

Voorstellen voor specificaties: Nederlandse tekst, één schrijfwijze per gegeven (`SpecWording`), gegevens van de hele serie bij elke variant, en hergebruik van een schrijfwijze die al in gebruik is. (Melding: TAK-0641)

## 1.142.8

Pompcurve per artikel: schakelaar per categorie (`item_categories.pump_curve`), punten in `article_pump_curves` (migratie 0696), blok op het artikelscherm met voorstel uit de PDF, en een grafiek met tabel op de productpagina (`shop-assets/pompcurve.js`). (Melding: TAK-0637) Een opengeklapte tabel "Specificaties" blijft open bij wisselen tussen incl. en excl. btw. (Melding: TAK-0638)

## 1.142.7

Productpagina: een tabel "Specificaties" met meer dan 8 rijen begint met de eerste 8 en de knop "Toon alle specificaties" / "Toon minder" (`shop-assets/specificaties.js`, `winkel.css`). Alle rijen staan in de pagina; zonder script en op papier is de tabel volledig. (Melding: TAK-0638)

## 1.142.6

Server task 0031 compares an image on a page by its file name and alt text, whatever the order of its attributes. It stopped on one page whose image was the same but had its attributes in another order after the import cleaned the texts. Melding: TAK-0635.

## 1.142.5

Server task 0032 refused to stop the old containers of the website, because Laravel leaves the slash at the end of the redirect of `/login` out; it now accepts both. The web container stops with a message when the volume `/srv/kept` is there but cannot be written, instead of keeping uploads in memory; a server without that volume still starts. Melding: TAK-0671.

## 1.142.4

The web image starts again on a server whose server files (`ops/compose.yaml`) are older than the image. Since the website in the Hub it needed the volume `/srv/kept`, so an update stopped and the previous version kept running. Without that volume it now uses an empty folder in `/tmp` (`ops/docker/web/website-kept.envsh`); the smoke test starts the image that way too. Melding: TAK-0637.

## 1.142.3

Website in the Hub, part 5: server tasks 0031 and 0032 take over aquatechservice.nl from its own containers (content, keys, figures and, as a step of its own, the requests of visitors), compare every page and later remove the old containers. `/login` is no longer in the sitemap of the website, and a title with special characters is escaped (@inertiajs/vue3 3.12). Melding: TAK-0635.

## 1.142.2

Website in the Hub, part 4: visits, Google Search Console and Clarity with their history, the work area, searches per page and the background work for them. Melding: TAK-0635.

## 1.142.1

Website in the Hub, part 3c: SEO tips with link check, choices for the sitemap, proposals of AI and the settings of the website. Melding: TAK-0635.

## 1.142.0

Website in de Hub: afbeeldingen (waar gebruikt, alt-tekst, lichtere versie), archief met terugzetten en definitief verwijderen, en plaatspagina's in bulk
als concept, met een voorbeeld op de website dat een uur werkt. Melding: TAK-0635.

## 1.141.0

Beheer van de inhoud van aquatechservice.nl: lijsten, formulieren, afbeeldingen en een paginabouwer, met de rechten `website.inzien`,
`website.bewerken` en `website.volledig`. De paginabouwer van de webshop staat nu in `frontend/src/page-builder/` en wordt door beide gebruikt.
`website:inlezen` weigert zodra er in de Hub iets is aangepast. De lettertypen van de website komen van de eigen server. Melding: TAK-0635.

## 1.140.5

De Hub toont aquatechservice.nl op de adressen in `WEBSITE_HOSTS`: eigen routes, pagina's, build, webserverregels, PHP-workers en paginacache, met
dezelfde opmaak en adressen als de huidige website. Zonder die instelling verandert er niets. Nieuwe pakketten voor dezelfde opmaak: jQuery,
Slick, Lightbox, Font Awesome en animate.css (alleen in de build van de website). ADR 0196. Melding: TAK-0635.

## 1.140.4

Als de Hub aquatechservice.nl toont, staat een ingevuld contact- of offerteformulier meteen bij Aanvragen > Aquatechservice, met de foto en
waar de bezoeker vandaan kwam (Google, advertentie met campagne, enzovoort). Daarna gaat er een mail naar de ontvangers uit de instellingen van
de website en een bevestiging naar de bezoeker. Ook zonder mail blijft de aanvraag bewaard. Melding: TAK-0635.

## 1.140.3

Tabellen voor aquatechservice.nl (`site_*`) en het commando `website:inlezen`, dat inhoud, afbeeldingen, instellingen, sleutels en cijfers
rechtstreeks uit de container van de website overneemt en daarna alles terugleest en vergelijkt. Nog zonder scherm. ADR 0196.
Melding: TAK-0635.

## 1.140.2

`components/SignInFrame.vue` frames the sign-in, first start, choose-a-password and Microsoft return screens; `AppHeader.vue` leaves its bar out there. The code step has a way back to the password (Melding: TAK-0667).

## 1.140.1

The push services of Apple, Google and Mozilla are allowed in the outgoing filter (`egress.conf`, aliases in `compose.yaml`), with server task 051 (apps01) and 017 (VPS). `POST /api/push/test` sends during the request and answers with `problems` (Melding: TAK-0666).

## 1.140.0

Mobile app: aanvragen of both sites with conversation, reply, status and handler, push notification for a new aanvraag, and the website figures with the new right `mobiel.rapportages`. A reply carries an idempotency key, so a retry never mails twice (Melding: TAK-0665).

## 1.139.1

WordPress-shop: de database houdt vanaf 8 GB 512 MB aan tabellen in het geheugen (was 128 MB) en mag 1024 MB gebruiken. `0024 --installeren` vervangt de database nu zelf,
achter de onderhoudspagina van WordPress, en zet hem terug als hij niet start. `0024 --diagnose` toont het geheugen van alle containers en de grootte van de database. Melding: TAK-0636.

## 1.139.0

- Melding: TAK-0634. `article_images` krijgt `position` en is uniek per artikel en inhoud (migratie 0693); de bestaande afbeelding wordt de hoofdfoto. Kopieën bij subartikelen die gelijk zijn aan de afbeelding van het hoofdproduct zijn weg: de webshop en het artikelscherm lezen die van het hoofdproduct. Bulk bewerken voegt de afbeelding toe als hoofdfoto in plaats van te vervangen.

## 1.138.0

- Melding: TAK-0633. Nieuwe kolom `articles.stock_display_days_min` (migratie 0692), `stock_display_days` blijft de bovengrens. Eén zin voor elke levertijd (`ShippingQuote::leadSentence`), overal werkdagen; de keuze "Soort dagen" is weg. De levertijd bij "In nalevering" telt nu ook mee in de winkelwagen en bij het afrekenen, en staat bij nog te leveren artikelen zonder verwachte datum. Uitleg achter de "?" in `shipping.lead_help`.

## 1.137.0

Default specification value per category (Melding: TAK-0629): `category_spec_attributes.default_values` (migration 0691), worked out while reading in `SpecSchema`; used by the article grid, the shop catalogue and the Excel download, where it is marked "(standaard categorie)". It never switches on a filter.

## 1.136.0

- Melding: TAK-0632. Nieuw veld `customer_help` bij een kenmerk (migratie 0690), één keer in de catalogus van de webshop en getoond met `SpecHelp.vue` en `uitleg.js`.

## 1.135.0

- Melding: TAK-0631. `POST /api/articles/{article}/specs/lookup` vraagt nu `articles` en `attributes` en geeft voorstellen terug, net als het lezen van een PDF (`ArticleSpecReading::lookUp`, `AnthropicArticleSpecSearcher`). Er komen geen concepten meer uit het opzoeken bij één artikel; opzoeken in bulk is niet veranderd.

## 1.134.0

"Websitecijfers" (Melding: TAK-0628, ADR 0195): migration 0689 (`site_figures`), `PUT /api/site-figures/aquatechservice` (token of the website), `GET /api/site-figures`.

## 1.133.0

- Melding: TAK-0631. `POST /api/articles/{article}/documents/specs` leest alleen de gevraagde kenmerken van de categorie uit PDF's en foto's en geeft voorstellen terug (`SpecProposals`, `SpecUnit`); er wordt niets opgeslagen en er komen geen concepten meer uit een PDF.
- De knop "Specificaties uit PDF lezen" bij de PDF's is weg.
- `SpecShopFeed`: vrije specificaties en de afmetingen staan niet meer onder ingevulde kenmerken.

## 1.132.0

"Eerder gehad" and "Geleerd" (Melding: TAK-0627, ADR 0194): migration 0688 (`inquiry_lessons`, `inquiries.lesson_id`, generated column `inquiries.words`), `GET /api/inquiries/{id}/earlier`, `PUT`/`DELETE /api/inquiries/{id}/lesson`, `PUT /api/inquiries/{id}/lesson/{lesson}`, `GET`/`PUT`/`DELETE /api/inquiry-lessons`.

## 1.131.0

Conversations of an aanvraag by mail (Melding: TAK-0626, ADR 0193): migration 0687 (`inquiry_messages`, `inquiry_files`), `POST /api/inquiries/{id}/replies`, `.../retry`, `GET .../files/{file}`, `GET /api/admin/inquiry-mail` with automatic setup, a round every two minutes over two shared mailboxes with an app registration that Exchange limits to them, check `aanvraag-postvakken` in Bewaking and the push topic `aanvragen`.

## 1.130.1

- `aquatech-servertaken productie` makes the stack `hub-prod` next to `hub-test` on the VPS, and servertaak 0030 fills it once (`startgegevens:exporteren` | `startgegevens:inlezen`) and makes the first account (ADR 0192).
- With two stacks the fixed command of the VPS handles both; backup and disk units of a production stack with its own database get the prefix `hub-prod`.
- Shop pages follow the module Webshop (`CloseShopPages`): off means `/` redirects to `/app/` and a shop page is a 404.

Melding: TAK-0625

## 1.130.0

The old WordPress shop passes on its two forms to the Hub with a must-use plugin (Melding: TAK-0623): kept first, sent in the background and tried again until the Hub has it. New kind `zakelijk` for aanvragen.

## 1.129.0

Aanvragen of other sites (Melding: TAK-0622): `POST /api/site-inquiries/{site}` with a bearer token per site, once per key, with address and photo (migration 0686, table `inquiry_photos`, encrypted). `GET|POST /api/admin/inquiry-tokens/{site}` and `GET /api/inquiries/{id}/photo`.

## 1.128.1

Several specification attributes per category in one go (Melding: TAK-0630): the dropdown "Kenmerk toevoegen" on Beheer > Artikelen: specificaties is now a dialog with checkboxes, search and "Alles selecteren".

## 1.128.0

Parts of the company (Melding: TAK-0621): `src/part.ts` holds the choice per user, `forPart` and `zonesOf` in `navigation.ts` group the menu of the app and the planner, and `usePartKind` sets the filter Soort of the four lists. No change in rights or API.

## 1.127.0

- Servertaak 0002 start `app`, `ssr`, `web` en `uitgang` naast de draaiende versie en zet bezoekers in één stap over als de nieuwe werkt (ADR 0190, `ops/servertaken/switch-lib.sh`, `ops/switch-test.sh`).
- Lopende verzoeken worden afgemaakt (`process_control_timeout`, `stop_grace_period`), migraties wachten hooguit 5 seconden op een bezette tabel, en de stilstand wordt gemeten met echte verzoeken.
- Servertaken 046 (apps01) en 013 (VPS) zetten de serverbestanden één keer over. Melding: TAK-0624.

## 1.126.0

Aanvragen (Melding: TAK-0620, ADR 0191): new domain `Inquiries` with table `inquiries` (migration 0684), `GET /api/inquiries`, `GET|PUT /api/inquiries/{id}` and counts per site in `/api/me`. The contact form of the webshop keeps the message before the mail goes out, so it is no longer refused when mail is not set up. Export, erasing and the archive cover aanvragen.

## 1.125.7

WordPress-shop: kleine lichte teksten op categorieën, blog, over ons en zoekresultaten zijn beter leesbaar. Een categorie, product, bericht
of pagina zonder omschrijving voor Google krijgt er vanzelf een; een ingevulde omschrijving gaat altijd voor. Gaat live met servertaak 0024.

## 1.125.6

WordPress-shop: het pijltje naar boven staat nu boven de WhatsApp-knop. Eerst zat het er grotendeels achter en opende een tik erop
WhatsApp. Gaat live met servertaak 0024.

## 1.125.5

WordPress-shop: de stijlbestanden van iconen, editorblokken, de vergelijktabel en de WhatsApp-knop houden het eerste beeld niet meer tegen.
Gaat live met servertaak 0024.

## 1.125.4

WordPress-shop: kleine groene en grijze teksten, de zoekknop en het label "Uitverkocht" zijn net iets donkerder, zodat ze goed te lezen
zijn. "Sold out" en "Back to top" staan er nu in het Nederlands. Logo en grote koppen blijven gelijk. Gaat live met servertaak 0024.

## 1.125.3

WordPress-shop: productpagina's laden Stripe niet meer zolang de knoppen van Apple Pay en Google Pay daar uit staan, dus ook geen cookies
van Stripe vóór toestemming. Winkelwagen en afrekenen blijven gelijk. Sitediagnose noemt de Consent API niet meer zolang de cookiebanner
werkt. Gaat live met servertaak 0024.

## 1.125.2

WordPress-shop: Sitediagnose herkent de paginacache van nginx, noemt een ontbrekende koppeling met WordPress.com niet meer als kritiek
probleem, en de shop meldt zich daar niet opnieuw aan. Gaat live met servertaak 0024.

## 1.125.1

WordPress-shop: de prijs incl. btw staat onder de prijs excl. btw, en de winkelwagen rekent meteen met Nederlandse btw en verzending. iDEAL
staat bovenaan bij het afrekenen, zonder het formulier voor een zakelijk account eronder. Op de telefoon liggen de cookieknop en WhatsApp niet
meer over de prijs en de knop naar afrekenen. De homepage toont geen lege kopjes en lege sterren meer. Gaat live met servertaak 0024.

## 1.125.0

WordPress-shop: inzoomen kan weer op een telefoon, en een schermlezer of het toetsenbord vindt de inhoud, de koppen, het aantalveld en de
links. Het uiterlijk blijft gelijk. Gaat live met servertaak 0024.

## 1.124.9

WordPress-shop: de eerste foto van een product is direct zichtbaar in plaats van na alle scripts, en de pagina verspringt niet meer als
de fotoslider start. Gaat live met servertaak 0024.

## 1.124.8

- WordPress-shop: de back-up van elke nacht, met de database en alle bestanden, staat nu ook versleuteld op de Proxmox. De statusmonitor waarschuwt als die kopie te oud wordt. (Melding: TAK-0608)

## 1.124.7

- WordPress-shop: de statusmonitor controleert elk kwartier of een artikel in het mandje kan, of de afrekenpagina opent en of er een betaalmethode staat, zonder bestelling of betaling. Een betaalmethode die verdwijnt, wordt ook gemeld. (Melding: TAK-0607)
- WordPress-shop: PHP-fouten waar bezoekers op stuiten, staan in de statusmonitor. Een fout bij het bestellen geeft meteen een waarschuwing. (Melding: TAK-0607)
- WordPress-shop: twee gemiste back-ups tellen in de statusmonitor als storing, zodat er een waarschuwing komt. (Melding: TAK-0607)

## 1.124.6

- WordPress-shop: registreren en reviews van bezoekers zonder account krijgen dezelfde controle van Cloudflare Turnstile als het contactformulier. Inloggen en afrekenen blijven zonder controle. (Melding: TAK-0606)

## 1.124.5

- WordPress-shop: het contactformulier en het formulier voor een zakelijk account kunnen bezoekers controleren met Cloudflare Turnstile. De controle laadt pas als iemand een formulier gebruikt en staat uit tot de sleutels in WordPress zijn ingevuld. (Melding: TAK-0606)

## 1.124.4

- WordPress-shop: `/health` en `/health/logs` voor de statusmonitor, met een geheim token en buiten WordPress om. Controleert database, homepagina, achtergrondtaken, back-up en schijf. (Melding: TAK-0604)
- WordPress-shop: de monitor meldt ook een geweigerde inlog bij de maildienst, mails die niet verstuurd konden worden en mails die terugkwamen. (Melding: TAK-0604)
- Servertaak 0024 maakt het token bij de eerste keer `--installeren`; een nieuw token komt met `--status-token`. (Melding: TAK-0604)

## 1.124.3

- WordPress-shop: het zijmenu van wp-admin toont alleen wat vaak nodig is. Onderaan staat een knop voor het volledige menu; er is niets uitgezet. (Melding: TAK-0605)

## 1.124.2

- Servertaak 0028: als `--terug` halverwege stopt, blijft de shop dicht en maakt een tweede `--terug` het af. `--status` meldt een afgebroken ronde ook als WordPress zelf niet meer start.

## 1.124.1

De uitleg achter het vraagteken en de status onder een veld zijn met `aria-describedby` gekoppeld op de 22 plekken waar dat nog ontbrak (Melding: TAK-0602). `UiHelp` geeft daarvoor `describedBy` aan zijn slot. Een test bewaakt de velden binnen `UiHelp` en `UiField`; staat een veld ernaast, dan verwijst het zelf naar het `id` van de uitleg.

## 1.124.0

- WordPress-shop: Google wacht ook met Elementor 4.4 op de cookiekeuze, en de lichtere foto's werken daar weer. (Melding: TAK-0601)
- WordPress-shop: de cookiemelding staat meteen in beeld en de lettertypen komen van de eigen server in plaats van Google. Stijlbestanden die het eerste scherm niet nodig heeft, laden later. (Melding: TAK-0601)
- WordPress-shop: de paginacache vult zichzelf nadat hij geleegd is, en één pagina geldt voor alle landen. (Melding: TAK-0601)
- Servertaak 0024 vervangt de tunnel alleen nog als er iets aan gewijzigd is. (Melding: TAK-0601)

## 1.123.9

Uitleg achter een vraagteken op de laatste schermen van Beheer (Melding: TAK-0592): KPI's op het dashboard, Modules, Zoekmachines en de rechten van een rol of gebruiker gebruiken nu ook `UiHelp`.

## 1.123.8

- Servertaak 0028 werkt met `--groot` alle gratis plugins van de WordPress-shop bij, waaronder WooCommerce 11.4.2, Stripe en Elementor. Eerst draait `--proef` dat op een afgesloten kopie zonder internet, met een proefbestelling, de tekst van alle pagina's, het beheer, de snelheid en de weg terug. Het formulier in de footer gaat van Elementor Pro naar Contact Form 7, en Elementor Pro gaat uit (Melding: TAK-0598).

## 1.123.7

Uitleg achter een vraagteken (Melding: TAK-0592): nieuw onderdeel `UiHelp`, gebruikt door `UiField` (`hint`), `UiCard` (`help`) en bij vinkjes. Werkt met muis, klik, tik en toetsenbord, sluit met Escape of een klik elders en valt nooit buiten het scherm. `UiField` heeft een nieuwe eigenschap `status` voor tekst die zichtbaar moet blijven; de losse ⓘ-tekens zijn vervangen.
Naslag op de webshopfoto's (Melding: TAK-0594): een kleinere versie wordt geweigerd als de foto intussen is vervangen, en een mislukte achtergrondronde probeert het bij de volgende start opnieuw.

## 1.123.6

- WordPress-shop: Google, Clarity en Leadinfo laden pas nadat een bezoeker cookies accepteert. Wie weigert of niets kiest, telt niet mee in de cijfers. (Melding: TAK-0600)
- WordPress-shop: prijs en voorraad op een productkaart openen het product, en de WhatsApp-knop ligt niet meer over "Alles afwijzen". (Melding: TAK-0600)
- WordPress-shop: achtergrondfoto's van Elementor als WebP, en de foto in de footer laadt pas als de rest er is. Gaat in met servertaak 0024. (Melding: TAK-0600)

## 1.123.5

Google Ads (conversion with label) and Google Tag Manager in the shop behind a new consent category Marketing in `analytiek.js`; with Tag Manager on, the direct Google Ads tag is left out. Automatic user data detection of Google is switched off in the page. New modules `webshop-ads` and `webshop-tagmanager` (off by default). The IDs moved from Beheer > Webshop > Zoekmachines to Beheer > Koppelingen > Google en meten. Cookie and privacy statement and the Content-Security-Policy follow what is on (ADR 0188). Melding: TAK-0596

## 1.123.4

- Servertaak 0028 werkt WooCommerce in de WordPress-shop bij naar 10.3.9 (beveiligingsfixes, zonder databasestappen) en zet WP Bestandsbeheer uit. De taak maakt eerst een back-up, vergelijkt pagina's, prijzen, btw, winkelwagen en betaalmethoden voor en na, en zet bij een verschil alles zelf terug (Melding: TAK-0597).

## 1.123.3

Productpagina sneller (Melding: TAK-0594): een middelgrote versie (1100 px, WebP of JPEG) van elke artikelafbeelding op `/artikelfoto/<id>/middel`, gemaakt in de browser zoals de miniatuur; migratie 0683. Ontbrekende versies worden gemaakt zodra iemand met het recht `artikelen.volledig` de app open heeft, één per 3 seconden. De hoofdfoto krijgt `fetchpriority="high"`, productafbeeldingen krijgen `width` en `height`, drie lettertypen worden vooraf geladen en alle lettertypen blijven een jaar in de browser. De server leest per verzoek alleen nog de gevraagde versie uit de database.

## 1.123.2

- De homepagina, productpagina's, categorieën en gewone pagina's zoals Over ons van de WordPress-shop laden minder: foto's als WebP, geen slider die nergens staat, geen muiszoom op telefoons en geen Stripe bij een uitverkocht product. De winkelmelding verschuift de pagina niet meer, en browsers bewaren plaatjes en scripts 7 tot 30 dagen. Gaat in met servertaak 0024 (Melding: TAK-0595).

## 1.123.1

- wp-admin van de WordPress-shop slaat twee trage onderdelen over: het meldingencijfer van Google for WooCommerce (0,9 tot 1,1 seconde per pagina) en het volgscript van WooCommerce Tax (0,3 seconde). De plugins zelf blijven aan (`ops/wpshop/wordpress/beheer.php`). Het tijdelijke meetscript is weg. Gaat in met servertaak 0024 (Melding: TAK-0593).

## 1.123.0

- Uitlopende artikelen (`articles.phase_out`, `phase_out_archived`, migratie 0682): uitgesloten van bestelvoorstel, automatische inkooporders en levering door de leverancier; grens op de vrije voorraad bij webshop, handmatige bestelling, orderwijziging en offerte (`PhaseOutLimit`); automatisch archiveren en terughalen na elke boeking of reservering en elk kwartier (`PhaseOut`); label in de webshop, geen levertijd en geen voorraadmelding; 301 naar hoofdproduct of categorie; filter, bulk en waarschuwingen in de app; dashboardtaak voor een uitlopend onderdeel van een samengesteld product dat op is (ADR 0187, Melding: TAK-0589).

## 1.122.0

- Tijdelijk meetscript voor wp-admin van de WordPress-shop (`ops/wpshop/wordpress/meting.php`): een beheerder die `?wpshop_meting=1` achter het adres van een beheerpagina zet, ziet onderaan waar de tijd blijft (per fase, per plugin, database, andere diensten, processor). Bewaart niets, toont geen gegevens van klanten en doet zonder die toevoeging niets. Gaat in met servertaak 0024 (Melding: TAK-0588).

## 1.121.9

- PHP in de WordPress-shop op de VPS krijgt meer ruimte voor vertaalde code: OPcache van 192 naar 320 MB, de buffer voor teksten van 16 naar 48 MB (`ops/wpshop/wordpress/php.ini`). Hij zat vol, waardoor wp-admin bij elke klik een deel van de plugins opnieuw vertaalde. De geheugengrens van de container blijft gelijk; er werken nu 4 processen tegelijk in plaats van 6 (vanaf 8 GB 8 in plaats van 12), zodat het geheugen ook op het drukste moment past en een bezoeker geen fout 502 krijgt. Gaat in met servertaak 0024 (Melding: TAK-0587).

## 1.121.8

- De WordPress-shop op de VPS toont geen laadscherm van het thema meer over de pagina, en de winkelmelding staat boven de header in plaats van over logo, winkelwagen en menu (`ops/wpshop/wordpress/bezoek.php`). Bezoekers met een cookie van Clarity of Leadinfo, of die de melding hebben weggeklikt, krijgen pagina's weer uit de paginacache. Servertaak 0024 leegt die cache na nieuwe instellingen (Melding: TAK-0586).

## 1.121.7

- `deploy/vps/servertaken.sh` haalt eerst zijn nieuwste versie op en controleert daarna pas de actie. Een ouder geïnstalleerd commando weigerde daardoor `bijwerken`. De opgehaalde versie vervangt voortaan ook het geïnstalleerde commando, behalve bij `status` en `controle` (Melding: TAK-0585).

## 1.121.6

- Kaart "Versie" op Updates: de waarde staat onder het label, zodat er niets meer midden in een woord afbreekt (Melding: TAK-0582).
- Kaart "Servertaken" op een losse server: `sudo aquatech-servertaken` zodra er een taak is gedaan; de lange regel die het commando installeert alleen daarvoor (Melding: TAK-0583).

## 1.121.5

- Servertaak 0026 meldt bij elke ronde de vingerafdrukken van de hoofdsleutel en de app-sleutel (nooit de sleutels zelf). De kaart "Sleutels voor herstel" vergelijkt ze met die van de server, en de nieuwe controle `sleutels-thuis` waarschuwt bij een verschil. `0022 --app-sleutel-zetten` weigert een verkeerd geplakte waarde met de reden, bijvoorbeeld een vingerafdruk of een sleutel zonder `base64:` (Melding: TAK-0581).

## 1.121.4

- `/health` geeft twee controles erbij: `back-up` (de laatste back-up op de server) en `back-up-kopie` (de kopie op de Proxmox en op Google Drive), met de grenzen van Bewaking en het laatste moment. Zonder geslaagde kopie is `back-up-kopie` nooit ok (Melding: TAK-0579).

## 1.121.3

- Een mislukte stap van het automatisch inrichten geeft 422 met de reden in plaats van 502, waarvan het scherm de tekst niet toonde (Melding: TAK-0580).
- Nieuwe stand `EGRESS=test` voor een server met een kopie van productie: koppelingen werken met testaccounts, mail met een knop gaat echt weg en automatische mail blijft in het log. Te kiezen met servertaak 0027 (ADR 0185).

## 1.121.2

- Servertaak 0026 haalt op de VM van de hersteltest elk uur nieuwe back-ups op via de pull-API, controleert ze met de hoofdsleutel en bewaart ze: dumps 30 dagen, volledige back-ups met WAL 14 dagen (ADR 0184, Melding: TAK-0577).
- `POST /api/backups/copy-result`, kaart "Kopie op de Proxmox" en Bewaking-controle `kopie-thuis`.

## 1.121.1

- Instelling `microsoftLoginTrustMfa` (standaard uit, alleen Beheerder, ADR 0183): na inloggen met Microsoft geen eigen code, ook als Microsoft geen tweede stap meldt. Een andere tenant zet hem weer uit (Melding: TAK-0576).
- Auditlog toont welke inlogmethoden Microsoft meldde.

## 1.121.0

- Inloggen met Microsoft Entra ID (OpenID Connect, ADR 0182) naast wachtwoord met tweestapsverificatie, met een eigen app-registratie en tenant per organisatie (Melding: TAK-0574).
- Koppelen en ontkoppelen in Mijn profiel; automatisch inrichten deelt de code met de mailkoppeling.
- Bewaking waarschuwt een maand voordat het clientgeheim verloopt.

## 1.120.0

- Melding: TAK-0545. One composable `useListAddress` keeps search, filters, sort and page of every list in the address and replaces the watchers per screen. The trail in the top bar and a screen that closes itself go back to the last list with its filters (`listReturn.ts`). `UiTable` has `v-model:row-sort`; `UiPager` goes to the last page when the page asked for does not exist.
- Sidebar search has the groups Bestellingen, Inkooporders, Zendingen and Leveranciers, each only with its right and module and within the own organisation. The customer card has the latest ten sales orders.

## 1.119.1

- Melding: TAK-0567. A shipping price incl. VAT keeps its own VAT from the settings to the order (`shipping_vat_cents`) instead of 21% of the rounded amount excl. VAT. Cart, checkout, order, payment, invoice, Visma, order change, dropped rest and return all use that stored amount. Business prices (excl. VAT), shipping classes and orders placed before this version do not change.

## 1.119.0

- Melding: TAK-0546. Cart forms post in the background (`in-winkelwagen.js`, JSON answer of `ShopCartFormController`), with the ordinary form as fallback. One filter form for price and specifications. Offer line on product cards. Best sellers from the orders of the last 180 days. `ManualOrders::totals` is the one calculation for checkout and order; a shipping price incl. VAT that cannot be split exactly is shown as it is charged (for example € 9,99 for a setting of € 10,00).
- Content cache per organisation with a version, prepared search index in the catalogue cache, `g:gtin` in the product feed, prefilled contact form from an order, pictures resized in the browser, edit link only with the right `artikelen.inzien`.

## 1.118.0

- One offline queue (`frontend/src/offline/queue.ts`) for work orders and the orderpick app, sent and shown by the shell. Bookings on the Werkbon in the mobile app go through it. Drafts on the phone per user (Melding: TAK-0542).
- Stock on a date, owners of reservations, documents behind movements, waiting orders in turn after a receipt, counting per location and a daily check of stock against movements, layers and reservations (Melding: TAK-0543).

## 1.117.3

- `taak 0024 --installeren` probeert nu ook nginx uit voordat er iets wordt vervangen. Wordt het commando afgebroken, dan blijven de laatste werkende bestanden bewaard. Lukt het na `--stoppen` niet met de nieuwe instellingen, dan start de shop op de oude.

## 1.117.2

Melding: TAK-0540, TAK-0539 en TAK-0547.
- Facturen: `Invoice::undelivered()` bepaalt welke facturen de klant nog niet heeft (filter `status=niet_verstuurd`); `handed_over_at` en `no_reminder_until` via `PUT /api/invoices/{id}/follow-up` (migratie 0675). Mislukte mails als open taak met `POST /api/tasks/mail/{kind}/{id}`. Betaalherinnering voor verkooporders die vooraf betaald worden (mailtekst `reminder_prepaid`).
- Livegang en herstel: servertaak 0025 (`aquatech-servertaken controle`) en `bijwerken` op de VPS; `back-ups:sleutelproef` en 0022 `--app-sleutel-zetten` bewijzen de app-sleutel; `RestoreLoss` vergelijkt na een terugzetting; 0002 stopt eerst alleen `queue` en `scheduler` en meet de stilstand; controles `database-grootte` en `serverbestanden`.
- Tests: rechten op zoeken, AI-tools en pushberichten; elke tekstkolom rond een klant na het wissen; lijsten achter vaste regels; twee met de hand uitgerekende tuinen; `FakePayments`; `stubFetch(...).sent()` controleert wat een scherm verstuurt.
- AVG: `PriceAgreementPersonData` (blad Prijsafspraken in de export); `users.username`, notities bij terugbetalingen en vervoerdersteksten worden gewist.
- Beveiligingsupdate van `egulias/email-validator` naar 4.0.7 (twee adviezen van 2026-12-28).

## 1.117.1

- `taak 0024 --installeren` start WordPress met de nieuwe instellingen eerst in een proefcontainer. Werkt dat niet, dan komen de oude bestanden terug en merken bezoekers er niets van. Een gestopte container van een eerdere poging start niet meer met oude instellingen.

## 1.117.0

- Melding: TAK-0541. Quote states (`QuoteStates`) in the list and on the dashboard, bulk extension, today's prices on a concept, undo of a removed line, reminder per quote, restore of a deleted quote, renewal request by the customer. The margin comes with the preview; `POST /api/quotes/margin` is removed.
- Melding: TAK-0544. Sales orders: details can be corrected (`PUT /orders/{order}/details`), a change shows its prices first (`changes/preview`), mails for a cancelled and a lapsed order, confirmation again, order again, filters on period and payment (also in the Excel export).

## 1.116.5

- `taak 0024 --installeren` vervangt de containers van de WordPress-shop zonder dat bezoekers er iets van merken. Antwoordt de server of de tunnel niet, dan toont een Cloudflare Worker onze eigen wachtpagina in plaats van een foutmelding van Cloudflare.

## 1.116.4

- De paginacache van de WordPress-shop bewaart pagina's 8 uur en leegt zichzelf bij een wijziging van prijs, voorraad, tekst, menu, thema, plugin of instelling. Tijdens een voorraadsync hooguit eens per 5 minuten. Toepassen zonder terugzetten: `taak 0024 --installeren`.

## 1.116.3

- nginx voor de WordPress-shop bewaart pagina's voor bezoekers zonder winkelwagen, offertelijst of login (30 minuten, op schijf). Winkelwagen, afrekenen, account, beheer en API's komen nooit uit de cache. Toepassen zonder terugzetten: `taak 0024 --installeren`.

## 1.116.2

- De WordPress-container krijgt geheugen en Apache-workers naar de grootte van de server (4 GB: 1400 MB en 6, vanaf 8 GB: 2600 MB en 12), alle processorkernen met voorrang voor de Hub, en een grotere opcache. Toepassen zonder terugzetten: `taak 0024 --installeren`.

## 1.116.1

Melding: TAK-0534 en TAK-0551 (auditbevindingen).
- Werkorder: opslaan vóór factuur en afdruk; dezelfde sleutel bij een nieuwe poging om te boeken; een mislukte verversing lijkt niet meer op een mislukte boeking; samenvoegen van ingevulde onderdelen na een conflict; alle onderdelen met eigen invoer doen mee in de vraag bij verlaten.
- Planning: `movedStart` verschuift een meerdaagse klus vanaf de opgepakte dag; het filter op uitvoerder vult een lege uitvoerder.
- Afspraakpagina: `respond` vraagt het getoonde moment en antwoordt 409 `moment_changed` als het is gewijzigd.
- Mobiele app: soort uren, vraag bij verlaten en uitloggen, melding bij mislukt uitloggen, en Snelle offerte slaat geen prijzen van een andere klant of soort op.
- Geweigerde offline boekingen staan op Vandaag en het startscherm (`QueuedBookings`).
- Tweestapsverificatie: de herstelcodes zijn na het instellen niet meer met alleen het wachtwoord te zien of te vernieuwen; nieuwe route `POST /api/account/two-factor/recovery-codes`.
- Bestelling: twee wijzigingen binnen dezelfde seconde staan in het logboek altijd met de nieuwste bovenaan.

## 1.116.0

Melding: TAK-0550.
- Bezoekers op een scherm tot 760 px krijgen de stappen uit `frontend/src/planner/guest/` (Vue, los geladen): vorm en maten, emmertest, plan met prijs, bestellen of offerte aanvragen. De antwoorden blijven in de browser bewaard en de terugknop van de telefoon gaat één stap terug.
- `designGarden` in de planner maakt van de vlakken en het debiet in één keer een compleet ontwerp met de bestaande rekenregels.
- "Zelf aanpassen" opent het tekenscherm met een kleine bovenbalk, een groter tekenvlak en één paneel met knoppen per soort vlak.
- Opgelost op de telefoon: de tekenbalk viel buiten beeld, meldingen en de legenda lagen over de knoppen, de kaart van een vlak bedekte "Vorige" en "Volgende", de rondleiding startte vanzelf, de hint liep van het scherm en met de webshop aan viel de menuknop voor medewerkers buiten beeld.
- Bezoekers zien geen teksten voor medewerkers meer in de stuklijst en hebben in het menu een weg terug naar de webshop. "1 zone" staat in het enkelvoud.
- Meer contrast in de grijze en oranje teksten van de planner.

## 1.115.6

- Servertaak 0024 accepteert een back-up van een shop in onderhoudsmodus (HTTP 503) als het inlogscherm werkt, en meldt dat. De mailcontrole leest de instellingen via WP Mail SMTP zelf en meldt ook als die plugin uit staat.

## 1.115.5

- Servertaak 0024 toont na het terugzetten en met `--diagnose` hoe WP Mail SMTP verstuurt en of die mailserver vanaf de VPS bereikbaar is. Het draaiboek heeft nu de volgorde voor het overzetten van de shop en de weg terug.

## 1.115.4

- De WordPress-container gebruikt dezelfde PHP-instellingen als gewone hosting, zodat een losse lege regel in een plugin `/wp-admin/` niet meer wit maakt. Servertaak 0024 meldt na het terugzetten en met `--diagnose` welk bestand die tekst meestuurt.

## 1.115.3

- Servertaak 0024 haalt het token uit een geplakte installatieregel van Cloudflare, weigert tekst die geen tunnel-token is en meldt na het terugzetten of de tunnel verbonden is. `--diagnose` toont ook de log van de tunnel.

## 1.115.2

- Servertaak 0024 herstelt een `installer.php` die bij het downloaden tekens vooraan kreeg en achteraan afgekapt is, en vraagt `vervangen` als een back-up van de testkopie de echte shop zou vervangen.

## 1.115.1

- Servertaak 0024 en stack `ops/wpshop` (MariaDB, WordPress, nginx, eigen tunnel; ADR 0181): terugzetten als afgeschermde testkopie of met `--live`, nachtelijke back-up en terugzetten daarvan. Regel 011 in het vaste commando van de VPS.

## 1.115.0

Melding: TAK-0532 en TAK-0533 (auditbevindingen).
- Inkoop: `ReceivedPrices` zet de prijs van de leverancier (los of per verpakking) na ontvangst en toegepaste factuur; een nieuwere prijslijst gaat voor. Verpakkingsnamen tot 60 tekens (migratie). `POST /api/purchasing/orders/{order}/delivered` rondt een rechtstreekse levering af. Documentregels in verpakkingen worden omgerekend naar stuks. AIS-ETA telt alleen bij een herkende loshaven. Leveranciers: kortingen gaan mee met Opslaan, een laat VIES-antwoord wordt genegeerd.
- Winkelwagen en afrekenen: artikelcodes in kleine letters en oude nummers vinden het artikel; "Niet leverbaar" geldt ook voor de verpakking, projectlijsten, opnieuw bestellen en een bestelling wijzigen; wat niet mee kan, staat op de winkelwagen; dubbel klikken op bestellen geeft één order.
- Adressen: 301 van een oud productadres en van een kennisbankartikel met een andere rubriek.
- Snelheid: de cache van de catalogus staat in delen, productkaarten gebruiken de kleine foto (`/artikelfoto/<id>/miniatuur`), groothandel zoekt en bladert op de server boven 200 artikelen.
- Pagina-editor: concepten houden onaffe blokken en lange teksten; de winkel en het voorbeeld laten ze weg.
- Mijn profiel: naam, telefoon en e-mailadres gaan ook naar de klantkaart; een adres dat bij een andere klant hoort, wordt geweigerd.
- Toegankelijkheid: link "Naar de inhoud", menu met toetsenbord, kolomnamen in tabellen op de telefoon.
- Beveiligingsupdate van `league/commonmark` naar 2.12.0.

## 1.114.9

- Persoonsgegevens: extra velden in `QuotePersonData`, `ServiceRequestPersonData`, `WebshopPersonData`, `InvoicePersonData`, `GuestInvoiceData` en `PlanPersonData`; nieuw `GuestDrawingData` en `PersonDataWarnings`.
- `DebtorRegistry` koppelt op naam alleen nooit aan een debiteur met klantkaart; `UpdateCustomerController` bewaart de gegevens van een open zakelijke aanvraag.
- `RecordRestore`: `never_new`, `undelete` en `customer` per soort record.
- Inloggen: vertraging per account op de tweede stap (`LoginDelay`), mail `WrongCodesMail`, `GuardTwoFactorRoutes` op de Fortify-routes, `AdminGuard::workingAdmins`, `PushDevices::forgetAll`.
- Seizoensherinneringen: getekende afmeldlink `/account/seizoensherinneringen/`.
- MCP: `DuplicateDraft` voor offerte, werkorder en plan omzetten (`ookAlsHetDubbelLijkt`).
- `AppLog`: een databasefout komt zonder query, waarden en argumenten in het serverlog.
- Melding: TAK-0531

## 1.114.8

Melding: TAK-0530 en TAK-0548 (auditbevindingen).
- Tellen buiten het telscherm (Voorraad boeken, Mutatie boeken, Excel-telling, 'Voorraad klopte niet') telt mee wat uit het schap is maar nog niet is afgeboekt (`ShelfGoods`). De controle en de mutatie noemen de werkorder of order.
- Een regel die na het tellen al is gecorrigeerd, wordt bij het afsluiten van de telling niet nog een keer geboekt.
- Order gepickt weigert bij een open bijfactuur (een gecrediteerde bijfactuur telt niet als open) en bij een order die een collega pickt, tenzij die bewust wordt overgenomen.
- GO!: label per levering, ook na Order gepickt; de vragen over te groot en opnieuw aanmelden werken op de telefoon; op de pc eerst de zendingseenheden opslaan.
- DPD: na een verloren antwoord vraagt AquaTech eerst om een controle in het DPD-portaal, zodat er geen tweede betaald pakket komt.
- Ontvangen zonder inkooporder: gescand tijdens het boeken blijft staan, en een verloren antwoord leidt niet meer tot dubbel boeken.
- Tellen op de telefoon: een traag antwoord wist niet meer wat je bij een ander artikel typt.

## 1.114.7

Melding: TAK-0528 en TAK-0529 (auditbevindingen).
- Werkorders: nacalculatie, archiveren en facturatie volgens ADR 0170, zie `docs/features/work-orders.md` en `docs/features/archive.md`.
- Bestellingen: tekort bij plaatsen telt mee in Backorders en Bestelvoorstel; wijzigen volgt de regels van de kassa (`OrderChangeTerms`).
- `POST /api/webshop/orders/{order}/drop-rest`: rest laten vervallen met creditnota en terugbetaling.
- Terugbetalingen: `uncounted_reason` (migratie 0673), annuleren na volledige terugbetaling, openstaande punten voor mislukte en niet-gecrediteerde terugbetalingen.
- Idempotency-Key op terugbetalen en op bevestigen van een handmatige bestelling; een concept wordt één keer bevestigd.
- Schermen: getallen via `inputToInt`, getypte aantallen en volgcodes blijven staan, vraag bij verlaten op Nieuwe bestelling, Verzenden en Zending.

## 1.114.6

Audit 2026-12-27, Melding: TAK-0526 (planner) and TAK-0527 (operations, backups, updates). Migrations 0671 (`mail_error`) and 0672 (end date of the mail secret). New servertaken 044 (apps01) and 010 (VPS). Details: `docs/stand/2026-12-28-planner-en-back-ups-tak0526-0527.md`.

## 1.114.5

Melding: TAK-0523 en TAK-0524 (auditbevindingen).
- Facturen: één definitie van het openstaande bedrag (`OpenAmount`), `version` op concepten (409 `changed_elsewhere`), vraag bij een oudere factuurdatum, telefoonnummer blijft bewaard, prijscorrectie boekt geen voorraad, aanbetaling nooit te veel gecrediteerd.
- Retouren: creditnota en voorgestelde terugbetaling met het aandeel in de offertekorting, over meerdere deelretouren samen nooit te veel.
- Rapportage: leest in blokken in plaats van alles in het geheugen; verborgen bedragen vallen uit de grafiek.
- Visma: van sandbox naar productie vergeet de nummers van de sandbox; terug naar sandbox kan niet meer zodra er iets in de echte administratie staat, zodat facturen nooit dubbel gaan.
- Offertes: eerst opslaan bij verlaten, `draft_version` op opslaan, antwoorden van een andere offerte worden genegeerd, prijsvraag bij een andere klant, kopie zonder oude termijndatum, opties uit een sjabloon staan uit, reiskosten als eigen regel als er alleen opties zijn, verzendkosten blijven volgen.
- Openbare offerte: nieuwe versie op dezelfde pagina, duidelijke tekst zonder geldige link.
- Openbare offerte op de telefoon: kolom Totaal blijft zichtbaar bij een regelkorting. Toetsenbordfocus blijft in een vraagvenster dat net opent.
- Filter Handel/Installatie op facturen gebruikt weer de index onder row-level security.

## 1.114.4

Stock count (Melding: TAK-0538): `GET /api/stock-counts/{count}` returns `write_off` (uncounted lines with stock, value, ten largest), computed with the same rule as closing with
`open: nul`. The closing window shows it and reloads the count when it opens. Without the right on purchase prices there is no value and the order is by quantity.

## 1.114.3

Excel import and export (Melding: TAK-0522): `XlsxReader` reads numbers in 15 significant digits and texts up to 32,767 characters; count import checks headings and
moved stock; price list up to 5000 rows and ambiguous text prices refused; cost price history and planned prices follow an import; `has_errors` and `useImportFile`.
Articles and prices (Melding: TAK-0525): optimistic checks (409 `changed`) on the article, the price settings and the price groups; `keep-typed.ts` keeps typed fields;
weight, options and specifications are no longer emptied; EAN of 12 and 13 digits match; article codes match without capitals; supplier filter finds groups;
margin on the Kostprijs; freight units keep their key (migration 0670 repairs the rules for containers).

## 1.114.2

Stock count (ADR 0180, Melding: TAK-0520): difference = counted + goods off the shelf but not booked (registered material of work orders without a final nacalculatie,
orders in picking) - expected. Stored per line in `stock_count_lines.off_shelf` (migration 0669), shown in the count screen, statement PDF and report.

## 1.114.1

`nesbot/carbon` 3.15.2 -> 3.17.0 (GHSA-5cvh-686p-h46c, GHSA-3hfg-7jjg-93f8), lock file only, so `composer audit --locked` passes again.

## 1.114.0

New AI models with prices (also a higher price for long prompts), new defaults for organisations without an own choice, rewritten prompt and
schema of plan recognition (scale may be empty, ratio 1:N is passed on), effort set on every AI call, answers that do not follow the schema are
refused with a readable message, more room for long answers. "Sleutel testen" now tests the chosen model instead of always the default.
Instruction files for Claude (CLAUDE.md, AGENTS.md, skills, agents, working method) rewritten: outdated and double rules removed.
Melding: TAK-0497.

## 1.113.1

Removed from Beheer: Zakelijke kortingen (screen, `/api/webshop/category-discounts` and the category discount in `ShopPricer`), Overname oude app
(screen and `/api/admin/overname`) and the second entry Plannen; the old addresses redirect. The table `shop_category_discounts` stays and is read by nothing.
The 13 part switches of the mobile app are gone from `ModuleRegistry`: screens, API and push kinds follow the module they are about.
The Beheer menu has entries with tabs (`beheer-menu.ts`, `BeheerLayout.vue`), and `BeheerLayout` guards unsaved input of the forms in it.
Melding: TAK-0469, TAK-0470, TAK-0471.

## 1.113.0

The work order screen opens as a summary: `WorkOrderNextStep` (rules in `next-step.ts`), read cards for customer and planning with their own
edit mode, and all other parts as closed lines in three groups. New shared components `UiFoldGroup` and `UiFoldCard`; a closed part stays mounted and shows unsaved input or an error.
Melding: TAK-0472.

## 1.112.4

Shop: the price fields of the category filter stay inside their form. `CatalogueFeed` also carries brand and texts for search engines of a main product;
`ProductPageModel` uses them for title, description and JSON-LD `brand`, `ShopSeoFiles` writes `g:brand`. The article screen shows SEO suggestions
by fixed rules (`article-seo.ts`) and the AI proposal covers title, brand and product text; a brand that is not in the facts is dropped. Place pages
(ADR 0178): page kinds `plaats` and `sjabloon`, `PlacePages`, `/beregening/` and `/beregening/<place>/`, bulk add and bulk publish, noindex without 80 own words.
Melding: TAK-0461, TAK-0462, TAK-0463, TAK-0464.

## 1.112.3

The autosave of the live page editor looks at the open conflict question when it saves, not when the change is made. The browser hides that dialog
up to a frame before its `close` event, and a change in between was not saved by itself.
Melding: TAK-0460.

## 1.112.2

Dialogs used with a fixed `open` now handle `update:open`, so the screen knows it when the browser closes them (second Escape in a row): conflict
question and new page in the live editor, unsaved changes, kind of a quote. Archiving (single and bulk) leaves an article that is already archived
alone; a second archive time on a group kept its sub-articles in the archive after a restore.
Melding: TAK-0459, TAK-0460.

## 1.112.1

Page editor follow-up (ADR 0177): block `space` (four heights), space per block that is always smaller or larger than normal, distance to the footer.
The shop's own files carry the build in `?v=` (`ShopModelSource::assetVersion`): a new build without a new release (test environment) kept the old
styles in the browser for a year. Category addresses accept an underscore (`ContentSanitizer::CATEGORY_SLUG`).
Melding: TAK-0457, TAK-0458.

## 1.112.0

Live page editor for Beheer > Webshop-inhoud (ADR 0177). The start page is stored as a list of blocks (`home` in `shop_content`, migration
0668 takes over the fixed sections); start page and CMS pages share one set of blocks (`BlockSanitizer`, `BlockModels`, `ShopBlock.vue`).
The editor (`/beheer/webshop/inhoud/bewerken/:slug?`) draws the page with the shop's own components in a `srcdoc` frame, from
`POST /api/webshop/content/preview`. New endpoints `PUT content/home`, `POST content/preview`, `GET content/products`; a draft that
someone else changed answers 409. The old block form and the start page form are gone.
Melding: TAK-0457.

## 1.111.2

Archiving and un-archiving articles (article screen, bulk actions, vanished articles of a price list) check and write under
`Compositions::lock()`, so an active composed article never gets an archived part when a composition is saved at the same moment.
Melding: TAK-0455.

## 1.111.1

`RecordRestore::checkComposition` also refuses a restore that leaves an active composed article with an archived part: the
composed article itself (`Compositions::restoreProblems`) or a part that comes back as archived (`usedIn`).
Melding: TAK-0454.

## 1.111.0

The planner and the page editor use the shared dialog instead of `confirm` and `prompt` (Melding: TAK-0453). `ask-confirm.ts` has a new `askText`, and a question can name its cancel button. Keys pressed in an open question no longer reach the drawing.

## 1.110.9

`OrderPayments::coveredByDeposit` leaves out what was added after the payment, cancelling is refused with `addition_paid` while the
invoice of an addition is paid, no additional invoice is made for a cancelled order, and the order screen uses `prepayment.covered`
of the API for *Annuleren*. Melding: TAK-0449.

## 1.110.8

One style on all screens. New shared parts: `askConfirm` (question in `UiDialog` instead of `window.confirm`), `UiTabs` (underlined
page tabs) and `shortDay` (a day as "12 dec 2026"); view switches use `ChoiceSwitch`. Main buttons, page and card titles, text
areas and delete buttons follow the most used style. `LocalDay::label` gives the open tasks the same dates. Webshop buttons use
the dark shop green (white text at 4.5:1 or more).
Melding: TAK-0442.

## 1.110.7

Security update of `spomky-labs/pki-framework` from 1.6.4 to 1.6.5 (GHSA-p4fv-3wh4-fgcj, medium), a package that comes with
Fortify. Only the lock file changes.
Melding: TAK-0451.

## 1.110.6

`RecordRestore` removes the live lines before it writes the main row, so the price trigger of composed products no longer replaces
the restored cost price; it checks the composition afterwards and brings `quote_instalments` back. Melding: TAK-0445.
`QuotePersonData` erases and exports the free text of posts and unplaced parts, `InstalmentPlans::store` knows the moments of the
quote a copy was made of, the mobile quote sends `price_manual`, and `DocumentKind::find` filters on the tenant. Melding: TAK-0447.

## 1.110.5

Display: the Modules and Nieuws screens used CSS variables that only the planner defines; `css-variables.spec.ts` now checks
the app and the planner apart. Stock: `SalesReport` falls back to the cost price for articles without stock keeping and
`StockReturnStock` skips them; saving a composition repeats its check under a lock per organisation. Lost input: the planner
waits for the save before it switches plans and the unsaved draft in the browser is saved before a plan from the list opens; a
late automatic distance lookup no longer replaces typed kilometres.
Melding: TAK-0441, TAK-0446, TAK-0448.

## 1.110.4

`InstallationCalculator` drops the link of a fixed labour post to an optional material line; an optional labour post always counts
it. The editor no longer offers that link. Melding: TAK-0443.
`OrderPayments::registerBankPayment` checks the order status again under the lock, `OrderConfirmations` leaves additions made
after the payment out of the paid amount, `PrepaymentInstructions` asks an open deposit first and `OnAccount` counts the new
order together with the other orders of its quote. Melding: TAK-0444.

## 1.110.3

`POST /api/webshop/sales-shipments` refuses a cancelled order (422, checked under the lock of the order), the order shows no
"Zending maken" any more and the shipment screen shows the reason. `GoPanel` reports a registration or cancellation, so the
sales and purchase cards read the shipment again. The checkout reserves room for the longest result of the VAT check.
Melding: TAK-0440, TAK-0438, TAK-0437.

## 1.110.2

Spacing solved in the shared styles (dialogs, plain forms, table cells, `--space-*` variables that were used but never
defined) with an automatic check on every screen and dialog at 1440 and 375 px. Used or expired shop reset links say so
when opened, without telling whether an account exists. Open tasks need the right to edit. Orderpick sends its queue from
every screen. Online quote: errors at the button, colours of the kind. Mail text preview embeds the logo.
A reopened draft quote or invoice shows "Btw verlegd" from the customer's approved foreign VAT number, not from the saved choice.
A draft invoice keeps the real VAT rate of its lines with reverse charge; finalising writes 0%. Every answer of the shop
password reset takes equally long.
Melding: TAK-0426, TAK-0429, TAK-0430, TAK-0431, TAK-0434, TAK-0435,
TAK-0436.

## 1.110.1

Melding: TAK-0411, TAK-0417, TAK-0433. `result.planning` on an Installatie quote (time on site, travel, total, days, installers), `installation.workshop_minutes_hundredths` and `prefab` on material lines and parts; `data.workshop_hours`, `data.materials.*.prefab` and `data.travel.installers` on a work order, `day_hours` (one working day, travel included) in its list. Stored in the existing jsonb columns, no migration. A work order from a quote without a crew takes the days of the quote; its nacalculatie then counts the travel of all installers in the price. An empty title of a work order is accepted and becomes "Werkorder" (TAK-0433).

## 1.110.0

- Payment plans per quote (`quote_instalments`, migration 0667, setting `paymentSchedules`, hourly `offertes-betaalmomenten`), every instalment as a deposit invoice and the last one as the final invoice (ADR 0176, TAK-0402).
- Mail templates `instalment_request` and `instalment_reminder` per kind; payment reminders compare plain dates.
- Payee name on a transfer and QR code follows the company block of the kind; notice on the payment reminders card.
- The kind switch of a quote changes after the click event, so the browser no longer puts the old dot back.

## 1.109.3

- Handleidingen: a guide per new feature with its modules, rights and settings, on the test environment only (`GET /api/guides`, `/app/handleidingen`, button in the top bar) (Melding: TAK-0401).
- Test data: articles have the unit `st` from the unit list, so they can be saved; existing test articles are repaired (Melding: TAK-0415).
- Articles list: "+ Artikel" needs `artikelen.bewerken`, "Import / export" needs `artikelen.importexport` (Melding: TAK-0419).
- Order page reloads the shipments after a cancel; checkout starts with a complete Dutch address of the customer card; quote header with an unreadable number (Melding: TAK-0425).
- Price list import: rows that withdraw a waiting price (`drops_waiting`) can be saved without another change (Melding: TAK-0388).

## 1.109.2

De pagina van de werkorder volgt de kaart Foto's (`#fotos`) tot alle blokken geladen zijn of de gebruiker zelf scrolt; eerder bleef hij te hoog staan (Melding: TAK-0395).

## 1.109.1

Klanten, AVG, archief, AI-koppeling, mail en Visma (Melding: TAK-0394) en verzending, portaal en dashboard (Melding: TAK-0395): alle bevindingen van de code review van 2026-12-23, elk met een test. Nieuw: `GET /api/webshop/sales-shipments/defaults`, `App\Support\LocalDay` voor de Nederlandse dag van een opgeslagen moment. `ArchiveKind::OWNED` naast `REFERENCES`, bewaakt tegen de foreign keys. De organisatie wordt na een verbroken databaseverbinding direct opnieuw gezet. Bijlagen tot 3 MB per mail. Geen migratie.

## 1.109.0

- Layout and company block per kind of sale (`documentLayoutInstallation`, `DocumentKind::find`, `ForSalesKind`), used by quote, invoice, order confirmation and appointment (ADR 0175, TAK-0405).
- General terms per kind with versions (`quote_terms_files`, migration 0666), attached to the quote mail and kept with the acceptance (TAK-0400).
- Mail templates with versions per kind and per language; quote follow-up, acceptance, appointment and purchase order texts are editable (TAK-0406, TAK-0408).
- Readable field names for invoice lines, one payment line on a new sales order, and the log line of a partly credited return names the right codes.

## 1.108.3

- Webshopsessies eindigen bij elke wachtwoordwijziging, bij uitloggen door een beheerder of op andere toestellen, en bij de noodremmen.
- Uitnodigingen hebben een eigen tabel `invitation_tokens` (migratie, lopende uitnodigingen gaan mee); een nieuw wachtwoord trekt alle open links van het account in.
- Geen metingen op pagina's die uit een persoonlijke link in een mail openen.
- Webshop: klantprijzen voor artikelen met een code van alleen cijfers, geannuleerde bestellingen niet meer bij de laatste vijf in het groothandelvenster, Nederlandse datum, juiste naam bij Ophalen, gekozen verzendmethode in de meting, een vreemd teken in het adres geeft geen fout meer.
- App: gegevens die alvast zijn geladen vervallen bij uitloggen en na 10 seconden; offline kopieën gaan ook weg als de sessie elders is beëindigd; een fout wachtwoord bij het uitzetten van tweestapsverificatie wordt benoemd.
- Mijn profiel: een e-mailadres met hoofdletters wordt net zo gecontroleerd als zonder.

## 1.108.2

- Nacalculatie: quote lines below zero are revenue, not a cost line (Melding: TAK-0422).
- Meerwerk approved after the invoice joins the open `meerwerk` draft (`InvoiceBook::addLines`) (Melding: TAK-0422).
- `GuestWorkOrderData` joins the guest access export, erasure and retention; a guest order with an open work order waits for the retention; erasing a work order clears the internal note and who signed (Melding: TAK-0422).
- `WorkOrderBook::reconcileRestored` after a record restore; the results read quotes, orders and material of all work orders with a fixed number of queries (Melding: TAK-0422).
- Mobile app: the planning places a work order on its own work days instead of moving every earlier one to the first day (Melding: TAK-0393).
- Mobile app: switching notifications on also clears the flag that would switch them on again after sign-in (Melding: TAK-0393).

## 1.108.1

- Checkout refused for stock goes back to `/winkelwagen/?tekort=<codes>`; the cart names those articles (TAK-0420).
- Confirmation before a transport order that GO! no longer cancels is closed by hand (TAK-0388).
- The day a ship was last seen on the shipment page is the day in Amsterdam (TAK-0388).
- The article page says "De subartikelen zijn bijgewerkt." after every change of the list, also after Losmaken (TAK-0391); the count import names its real limit of 5000 rows (TAK-0389).

## 1.108.0

- Artikelen (TAK-0391): blokken op de artikelpagina overschrijven elkaars invoer niet, bulk bewerken voert een gelukte stap niet twee keer door, artikel zoeken filtert op de server, knoppen volgen de rechten.
- Voorraad (TAK-0389, TAK-0407): artikelen zonder voorraad bijhouden worden niet gereserveerd of afgeboekt, handmatige boekingen en samenstellen hebben een `client_id`, bulk boeken alleen voor de gecontroleerde invoer, telling bevriest onder een vergrendeling, Excel tot 5000 regels.
- Inkoop (TAK-0388): vracht van gedeelde inkooporders wordt opgeteld (`shipments.freight_applied_at`), bestelhoeveelheid en levertijd wachten mee met een latere prijs, een bij GO! aangemelde opdracht wordt alleen bij GO! geannuleerd, bestelvoorstellen worden vergrendeld bij het bijwerken.

## 1.107.9

- Quotes: findings of the code review solved with tests (Melding: TAK-0383): plan link kept on save, save before every action, draft deposit blocks the final invoice, automatic deposit invoice resumes after an error, real VAT rate kept with reverse charge, removed shipping line stays away, template prices kept for a user who may not see them, no line prices in the public answer with layout "totaal", deposit limits validated, planned days recalculated with the options the customer chose, no empty final invoice.
- `Quotes/Installation/PostContents` decides what the customer reads of a post (Melding: TAK-0410).
- Labour of loose material lines in a generated line (Melding: TAK-0362); total with labour and free stock per row of a post (Melding: TAK-0361).
- Label "Werkadres" on Installatie quotes and work orders (Melding: TAK-0398).
- Order block right after acceptance and choice categories in tree order (Melding: TAK-0409).

## 1.107.8

- Work orders: one live work order per order and quote ignores cancelled ones (migration 0664), no sales shipment while the order is `werkorder` (422), an order with a shipment keeps its material (Melding: TAK-0404).
- Resultaat per project: own hours and margin per own hour per row, project and total, in the Excel too; `PUT /api/workorders-results/owner` stores whose hours (Melding: TAK-0403).
- Work order invoice and nacalculatie: material delivered by the sales order not billed twice, fixed discount as lines per VAT rate next to Meerwerk, credited deposit does not zero the revenue; purge clears mail addresses; typed input survives every action on the page; planning ignores late answers (Melding: TAK-0390).
- Mobile app: idempotency keys for hours, material and photos, sign-in after an expired session, recovery from a missing release file, push stops at sign-out, late answers ignored in planning and quote (Melding: TAK-0393).

## 1.107.7

Fixes from the code review of 2026-12-23 (Melding: TAK-0387): payment checks lock the order and book in one transaction, the payment webhook answers 503 when the provider is silent, late payments are refunded on the payment itself, a refund is looked up before it fails, partly shipped orders cannot be cancelled, orders via a work order count for the on-account limit until invoiced, a reopened order gets a new reservation time, VAT per rate on the confirmation, guest token cookie after every guest checkout, wholesale prices in chunks, packaging factor on orders from a quote.

Invoices (Melding: TAK-0382): quote orders and their invoices in prices excl. VAT, `is_deposit` kept on update, credits per invoice of a return (migration 0662), last partial credit takes the remainder, proportional fixed discount, additional invoice dated today, reminders ask the outstanding amount, export marking bound to the downloaded file, debtors per customer, double online payment audited, finalize locks before reading, credited invoices out of open and overdue, unsaved guard on invoice and work order.

## 1.107.6

- Every moment goes to PostgreSQL with its own offset (`MomentConnection`, `MomentGrammar`) and the database session runs on UTC. Before, a time without zone was read in the time zone of the database server: one hour (summer: two hours) too early on a server on Europe/Amsterdam, and values in Dutch time were off on a server on UTC. Existing rows are not changed (Melding: TAK-0414).
- The customer notes in the privacy export and the completion day of a work order at a location are shown in Dutch time (Melding: TAK-0414).

## 1.107.5

- `http.ts` refuses a form or JSON body above 12 MB before sending (same text as a 413): over HTTP/3 the browser never got the early 413 of nginx (Melding: TAK-0386).
- Planner: a save without an answer is remembered per plan; when the server turns out to have it, the next save continues from that revision (Melding: TAK-0384).

## 1.107.4

Server answers that the screens refused (schemas aligned, `null` defaults on new purchase orders and counts), recorded API answers
parsed by the frontend schemas in CI, and an idempotency key on creating a purchase order and a direct receipt. One number reader
(`utils/number-input.ts`) for every typed number; unreadable text stops saving with a message at the field. The specification import
keeps the decimals of number cells. Melding: TAK-0380, TAK-0381.

## 1.107.3

- Planner: background stored with the plan, `revision` per plan with 409 `plan_changed` (migration 0661), local copy never over a newer version, history per plan, head placement by simulation in the server kernel too, fittings in the pipe's own size (Melding: TAK-0384).
- Article import/export: price mode of composed products kept, export and count sheet ordered by code and id, first sale price for new articles on a factor, bulk preview equals the result, composed products guard archiving by price list and group, category merge counts installation time and shipping class, code conversion follows in open documents, wide or damaged Excel files refused with a message (Melding: TAK-0385).
- Backups: purchase packs in the article restore, no old customer link on a restored work order, quote lock under the row lock, Drive copy follows the real folder content, listing up to 200 pages (Melding: TAK-0386).
- Bewaking: scheduler reads the host status, WAL archive and weekly trial of the shared database server, cursor paging of the history (Melding: TAK-0386).
- Ops: servertaak 0002 finishes an update that was cut off, 0009 checks disk space and reports a failed rollback, point-in-time restore refuses a gap in the WAL, migration dry run can be stopped, queue gets 120 s to finish, upload limit 12 MB. Host task 043 and VPS task 009 (Melding: TAK-0386).

## 1.107.2

- `share.url` of a quote is null without `offertes.versturen` in every staff answer (Melding: TAK-0376).
- Document chain: a sales shipment needs `verkooporders.inzien` or `inkoop.inzien`, the same rights as its screen.
- Packagings: without `artikelen.prijzen` prices are kept by packaging id first, then by code; the screen sends the id.

## 1.107.1

Composed products (ADR 0174): `article_components`, price mode `onderdelen` kept by database triggers, movement kind `samenstellen`,
`POST /api/stock/articles/{article}/assemblies`, `POST /api/articles/composition/preview`, derived reservations of parts
(`ComponentDemand`) and one allocator (`StockBudget`) for shop, orders, picking and shipping. Melding: TAK-0373.

## 1.107.0

- Returns: consumers and guests only, period from receipt, setting `shopReturnOptions`; staff entry on the order (`entered_by`). ADR 0173, Melding: TAK-0370.
- On account: `customers.on_account_allowed` and `on_account_limit_cents`, decided on the server for shop, manual and quote orders; other orders are paid up front, bank payments are registered by staff. The setting `shopPayment.on_account` is gone. Melding: TAK-0371.
- Terms: policy page with fixed anchors, footer links, redirect of `herroepingsrecht` once replaced, checkout agreement with versioned texts (`shop_terms_versions`). Melding: TAK-0372.

## 1.106.1

Choice fields in installation templates with combinations per post, and `POST /api/quotes/installation-choices`; the plan keeps
the hours of parts outside the own assortment. Melding: TAK-0366, TAK-0367.

## 1.106.0

Quote kinds Handel and Installatie with installation posts, installation times, travel costs, crew and quotes from a plan
(ADR 0172). Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364, TAK-0365, TAK-0366. Migration 0657.

## 1.105.3

- `CostingRequest` accepteert omschrijvingen tot 500 tekens, gelijk aan meerwerk, materiaal en offerteregels.

## 1.105.2

- Klik op de kop van een menugroep met startpagina klapt de groep nooit meer dicht; knoppen op `/app/installatie` komen uit dezelfde lijst als het menu (Melding: TAK-0351).

## 1.105.1

Melding: TAK-0368: `fetchCatalogue()` en `fetchShippingClasses()` leveren de categorieën in boomvolgorde (`categoryTreeOrder`); de schermen sorteren niet meer zelf. `GET /api/webshop/shipping-classes` geeft per categorie ook `sort`.
Melding: TAK-0369: `BookSheetExport` zet alleen de artikelnaam in Omschrijving en krijgt de kolom Hoofdproduct (smal, via de nieuwe optie `maxWidths` van `XlsxWriter`); het inlezen verandert niet.

## 1.105.0

- Werkorder uit offerte, bestelling of leeg; overige kosten en losse materiaalregels met prijs (Melding: TAK-0353). Bestelstatus `werkorder`.
- Meerwerk met goedkeuring (`work_order_extras`), één keer op de factuur (Melding: TAK-0354).
- Nacalculatie (`work_order_costings`) is de enige afboeking van werkordermateriaal (ADR 0170, Melding: TAK-0356).
- Resultaat per project, `GET /api/workorders-results` met xlsx (Melding: TAK-0357).
- Migratie 0656.

## 1.104.0

- Rechten per persoon (ADR 0171, Melding: TAK-0350): `users.right_changes` (migratie 0655) naast de rol; rechtenpagina per gebruiker met dezelfde editor als Rollen.
- `Rights::ADMIN_ONLY`: domein Inkoop, inkoopprijzen, marges en nacalculatie alleen voor Beheerder, ook bij opslaan, bij bestaande rollen en in exports, imports, app en AI-koppeling. Sjabloon "Inkoper" vervalt.
- `gegevens.verkoopprijzen` gesplitst in `gegevens.artikelprijzen` en `gegevens.projectbedragen`.
- Ontvangst zonder prijs met `voorraad.bewerken`; prijskolommen in een import van een medewerker worden geweigerd.
- Menugroep Installatie met startpagina `/app/installatie` en `GET /api/installation` (Melding: TAK-0351).
- Planner zonder icoonbalk: knop "Menu" met het hele hoofdmenu als paneel, ook Beheer en Vracht (Melding: TAK-0352).

## 1.103.0

- Rechten per domein met niveaus en gevoelige gegevens (ADR 0168, Melding: TAK-0338): catalogus `Team\Rights`, middleware `right:<domein>` kiest het niveau op methode, `HideSensitiveFields` laat velden weg in elk JSON-antwoord, exports, pdf's en MCP-tools volgen dezelfde rechten.
- Migratie 0653 zet bestaande rollen om zonder verlies van toegang.
- Webshopbestellingen, retouren, webshop-inhoud, instellingen en systeem vragen niet langer het recht `beheer`, maar hun eigen domein.
- Rol-editor met matrix, sjablonen en samenvatting; `UiEditArea` maakt een scherm alleen-lezen.

## 1.102.2

- Scheduled rounds that ask Mollie or GO! Express (unpaid orders, refunds, invoice payments, transport status) run as a job on the queue for long work, so a slow service no longer holds up the scheduler (Melding: TAK-0337).
- One statement instead of three sets the organisation of a new database connection (Melding: TAK-0337).
- Servertaak 0002 only starts an app and a web image of the same commit; host task 041 and VPS task 007 put it on the servers (Melding: TAK-0336).
- Smoke tests on the Playwright version of the frontend (two known vulnerabilities gone) and included in Renovate (Melding: TAK-0336).
- Remains of the old test environment removed: `egress.proef.conf` and its check (Melding: TAK-0337).

## 1.102.1

- Back-ups overview: `host.wal` for a server with a WAL archive, own explanation in the schedule and restore-test cards, long file names wrap, no "Laatst gelukt" without a Drive connection (Melding: TAK-0346).
- Servertaak 0010: with `KEEP_HUB_DUMPS` below 3 only dumps on Google Drive (reported with their .hmac) are removed, otherwise the newest 3 stay (Melding: TAK-0335).
- `deploy/vps/servertaken.sh`: fixed command with numbered tasks and ledger for a stand-alone server; list in `backend/resources/servertaken/vps.txt`, shown in Updates.
- Servertaak 0015 installs git and openssl; 0021 `--sleutel-zetten` stores the key in the stack's own backup directory; 0022 names servertaak 0011 when an image cannot be pulled.
- Expired rate-limit cache files are removed every hour.

## 1.102.0

- Migratie 0654 geeft de databaserol `app` opnieuw rechten op alle tabellen en op tabellen van latere migraties. Servertaak 0017 verwijderde die standaardrechten samen met het schema, waardoor `/api/me` een 500 gaf op `customer_notes` (Melding: TAK-0349).
- Servertaak 0017 zet de standaardrechten zelf terug en houdt het auditlogboek alleen-toevoegen.

## 1.101.9

Melding: TAK-0343: tabel `customer_notes` (migratie 0652), domein `CustomerNotes`, pushonderwerp `klantnotities`, modulevakken `pwa-klantnotities` en `pwa-push-klantnotities`, instelling `customerNoteDefaultUser`, AVG-bron `CustomerNotePersonData`, `/api/me` kent `customer_notes_mine`, PWA-scherm `/pwa/klanten/:id/notitie`, klantkaart en Klanten > Notities op de pc.
Melding: TAK-0340: `ShopSpecFilters::apply()` maakt bij een actief filter per passend subartikel een losse kaart (`variantCode`); sorteren op prijs houdt de kaarten van een groep bij elkaar; pariteitsfixture `winkelmodellen-zoeken.json` (3 gevallen) opnieuw uit PHP gegenereerd.

## 1.101.8

- `php artisan testdata:vullen` (ADR 0167): herkenbare testdata (TEST-nummers, @example.test) met klanten, artikelen, bestellingen in elke status, retouren, offertes, werkorders en facturen; `--opnieuw` en `--weg` halen de set met alles wat er tijdens het testen bij kwam weg. Alleen met `TESTDATA=aan` in de stack.
- Servertaken: kanaal `develop` met handtekeningcontrole per kanaal (een master-stack accepteert alleen master-builds), testdata aanvullen na een update, servertaak 0023 `ontwikkelomgeving` en host-taak 040.

## 1.101.7

- Frontend: `useBarcodeCamera` gebruikt het native `BarcodeDetector` waar dat bestaat en anders de ponyfill `barcode-detector` (zxing-wasm, eigen `.wasm`-bestand, lazy geladen). Formaten: EAN-13/8, UPC, Code 128/39 en QR. Nieuwe dependency: `barcode-detector` (iOS Safari heeft geen BarcodeDetector; een eigen decoder voor 1D + QR is niet te onderhouden).
- ops: CSP van de SPA (`spa-headers.conf`, `smoke-test.sh`) krijgt `'wasm-unsafe-eval'` voor het compileren van de WebAssembly-decoder.
- Backend: `Barcode::forArticle` geeft bij `auto` een QR-code (EAN, anders artikelcode, max. 60 tekens) met foutcorrectie H; `ean` en `code128` blijven 1D. `LabelPdf` tekent de QR als vierkantjes en weigert een etiket dat te laag is voor leesbare vierkantjes (0,25 mm).

## 1.101.6

- Melding: TAK-0332 (audit F-02): shop pages show a signed-in business customer the prices of its Prijsafspraken (`ShopPricer::customerCatalogue` / `unitPrices`, `CustomerShopPrices`, `ShopCatalogue::withBusinessPrices`); the wholesale window prices every row and tier with the cart's own line price and drops the fixed-discount note.
- Melding: TAK-0332 (audit F-03): `ManualOrders::totals` computes VAT once per rate over lines plus shipping (as `InvoiceMath`); `OrderPlacer` and `OrderEditor` use it, `OrderEditor` also updates `shipping_vat_cents`.
- Melding: TAK-0339: Subartikelen card uses `UiTable` (new `rowAttrs` prop), new shared `UiRowMenu` and `UiField` + `UiSelect` for the dropdown preview.

## 1.101.5

Audit 1.101.2 (Melding: TAK-0331, TAK-0333, TAK-0334).
- F-01: `WorkOrderStock::bookUsage` nets material lines against what Gereed booked (`gereed:<number>`).
- F-04: fractional quote lines keep their article (`fraction_article_id`); `OrderStock::issueFractions` / `returnFractions` book the quantity off at conversion and back at cancel.
- F-07: `QuoteStockOwner`; `InvoiceLifecycle::bookStock` books the final invoice of a quote without work order or live order.
- F-05: `bulk-book` takes a batch key (source `bulk-boeken:<key>`), skips articles already booked under it, answers `booked` and `already_booked`.
- F-06: `GuestDataSource` + `GuestOrderData` + `GuestInvoiceData`, endpoints `customers/guest-privacy-export` and `customers/guest-anonymize`, setting `guestOrderRetentionDays` and the daily retention task.

## 1.101.4

Melding: TAK-0329, TAK-0330 (audit 1.101.2).

- `0002-stack-bijwerken.sh`: pre-update backup + migration dry run for every stack with backups (`DB_MODE=bestaand`, `hub-prod`, or `BACKUP_HOME` in `.env`), was only `DB_MODE=bestaand`.
- `0001-stack-aanmaken.sh`: a new stack follows channel `master` (no `stable` tag is published), so disaster recovery of `hub-prod` can pull images.
- `0009-back-ups-beheren.sh --noodherstel-wal <folder>`: scripted restore from base backup + WAL for `DB_MODE=eigen`, with rollback to the kept data. Fix: the decrypted backup stayed in `<stack>/.herstel-*` after a restore (EXIT trap used function locals).
- `0022-hersteltest-proxmox.sh`: waits and retries on 429 (`Retry-After`), runs the migrations with the image of the build production reports (`production.build` in `GET /api/backups/latest`), cosign-verified and pulled by digest, never a stale local copy. `lib.sh`: shared `cosign_digest` and `install_cosign`.
- `0021-wal-archief-vps.sh --diagnose`: fingerprint of the master key.
- `compose.yaml` passes `MAIL_SETTINGS_WIN`; `compose.uitgang-dicht.yaml` switches the copied mail settings off; `0017` sets `MAIL_SETTINGS_WIN=false`, always wipes `oauth_grants`, `shop_sessions` and the settings `healthApi`/`backupPullApi`, and deletes the copy after use; `0020` skips copied token hashes and deletes archive + key.
- Host task 039 puts the servertaken of hub-prod on the fixed commit. Docs: noodherstel runbook, `docs/vps-develop.md`, ADR 0166 corrected.

## 1.101.3

- Melding: TAK-0328. New screen `MollieView.vue` (route `/beheer/koppelingen/mollie`, right `beheer`, module `webshop`) with the existing settings `mollieApiKey` and `shopPublicUrl` via the shared `SettingsForm`; section "Webshop: online betalen" removed from Instellingen. Same setting keys, so no migration and no change to the payment flow. Beheer search finds Mollie under Koppelingen; Webshop > Betalen points to the new place.

## 1.101.2

ADR 0165. Servertaak 0021 (VPS, DB_MODE=eigen): master key, BACKUP_HOME/BACKUP_CHAIN=off/KEEP_HUB_DUMPS=1, archive_command into `<stack>/wal-spool`, nightly dump timer, WAL and newest full backup into the read-only mirror (`backups/wal`, `backups/base`), local retention only after the Drive round lists a file in `update/request/drive-gekopieerd.json`; 0005/0008/0009/0010 accept a stack with its own database (`require_backup_stack`, `backup_home`). compose.db.yaml mounts `/backups` in app/queue/scheduler and `/wal-spool` in db. Drive round copies `wal/` and `base/` subfolders and prunes them (DriveArchiveCopy). Pull API with its own bearer token (`/api/backups/latest`, `/files/{name}`, `/restore-test-result`), token storage and gate shared with the health API (`app/Support/ApiToken`). Servertaak 0022 on the home Proxmox: dump restore + production migrations and base + WAL replay, results via the API (RestoreTest merges them). Bewaking check `wal-archief`.

## 1.101.1

- Melding: TAK-0323: `POST /api/articles/{group}/sub-items` geeft naast de groep ook `created_id`; het scherm "Nieuw subartikel" nam de groep voor het concept en probeerde die te archiveren/verwijderen (422). Het concept wordt pas opnieuw gemaakt als het typen stopt. Subartikelen-blok herontworpen (⋯-menu, statuslabel, mobiele kaartweergave).
- Melding: TAK-0324: `SizeFormat::normalize` niet meer toegepast bij opslaan/kopiëren/samenvoegen/koppelen van optiewaarden, bij de standaardnaam van een subartikel en in de webshop-weergave; alleen de handmatige omzetter "Maten omzetten" gebruikt het nog.
- Melding: TAK-0325: nieuwe route `PUT /api/articles/{id}/name` (`RenameArticleController`) en inline bewerken van Naam in het blok Subartikelen.

## 1.101.0

Melding: TAK-0322. Nieuwe pagina `/artikelen/voorraad-boeken` en API `GET /api/stock/book-lines`, `GET /api/stock/book-sheet`, `POST /api/stock/bulk-book` (domein Stock, `Stock\Booking`). Boekt per artikel één mutatie via `StockLedger::bookFor` (ontvangst, afboeking als correctie met reden, telling); het Excel-bestand werkt ook `supplier_sku`, `order_qty`, `min_qty` en `reorder_qty` bij. `POST /api/stock-counts` accepteert `categories[]` en `supplier` voor een tussentelling. `CategoryScope` (Articles) geeft een categorie met onderliggende categorieën.

## 1.100.1

- Melding: TAK-0319, TAK-0320. `--topbar-height` is 60px (was 56px) en op de telefoon `max(56px, safe-area + 44px)`; `html { scroll-padding-top }` houdt ankers en focus onder de balk. Sticky offsets in BeheerLayout (ook `max-height` met eigen scroll), ModulesView en werkorders (`.pg-head`) volgen de balk. Bewaking: unit-test `sticky-offsets.spec.ts` (elke sticky `top` gebruikt `--topbar-height`) en e2e `findHeaderOverlap` per scherm op 1440 en 375. De e2e-mock van Back-ups was verouderd (`restore_test` ontbrak) en toont nu de echte pagina. Back-ups Overzicht: kaarten `align-items: start`, `<details>` voor hersteltest-details en schijfverdeling, `<meter>` voor schijfgebruik. Geen backendwijziging.

## 1.100.0

- Melding: TAK-0316 (vervolg). `BackupsView.vue` toont de onderdelen in tabs; de open tab volgt de hash in het adres (`#terugzetten`, `#hersteltest`, `#drive`), dus `/beheer/systeem/back-ups#drive` en de terugkeer van Google openen de Drive-tab. Geen backendwijziging.

## 1.99.9

- Health log (Melding: TAK-0318): the same unhandled exception stored at `error` 5 times within 10 minutes adds one `critical` entry (fingerprint `http.500.<exception fingerprint>`, context `count` and `window_minutes`), at most one per kind per window. One-off errors stay at `error`; contract v1 and the default `min_level` (critical) are unchanged.

## 1.99.8

- Melding: TAK-0316. De Google Drive-verbinding en -instellingen zijn verplaatst van Beheer > Koppelingen naar Beheer > Systeem > Back-ups (component `DriveSection.vue`, sectie `#drive`). Menu-item en route `google-drive` vervallen, `/beheer/koppelingen/google-drive` stuurt door. Het terugkeeradres `/beheer/koppelingen/google-drive/terug` blijft ongewijzigd. Geen backendwijziging.

## 1.99.7

- New secured health API, contract v1 (Melding: TAK-0314, ADR 0163): `GET /health` and `GET /health/logs` with a bearer token (SHA-256 hash only, `hash_equals`, 60/min, empty 401), checks database, queue, scheduler heartbeat, disk and open Bewaking errors; urgent log store `health_log_entries` (migration 0651) filled by a Monolog handler, scrubbed, pruned to 30 days / 5,000 entries.
- Token screen: card Health-API in Beheer > Systeem > Bewaking (`GET|POST /api/admin/health-token`).
- The public `GET /api/health` is gone: the mobile app reads `GET /api/release` (signed in), the fixed server command `php artisan health:version`, the smoke tests `/health` with secret `HEALTH_API_TOKEN`.

## 1.99.6

Melding: TAK-0308 deel 3. Geen gedragswijziging.
- `ShopCatalogue`, `NativeShopPages` en `OrderPageModel` (elk boven 800 regels) gesplitst met de traits `FeedValues`, `AccountShopPages` en `OrderApiMapping`.
- Bewerkbare rijen (tiers, leveringsregels, kortingsregels, transporteenheden, contactpersonen, vrachteenheden, extra zendingsbenen, site- en pagina-items) gebruiken een stabiele `rowKey` in plaats van de index; 9 bestanden uit de index-key-baseline.
- `signal` (annuleren bij verlaten van het scherm) in de lijst- en detailschermen van facturen en inkooporders.
- Factories bewust niet toegevoegd: geen enkele test heeft ze nodig (beslisladder stap 1).

## 1.99.5

Melding: TAK-0308 deel 2. Geen gedragswijziging, geen visuele wijziging.
- `FactuurView` (1256 -> 652 regels): `InvoiceCustomerCard`, `InvoiceLinesCard`, `InvoiceFinalBlock`, `InvoiceTotalsCard`, `InvoiceMailDialog`, gedeelde types in `invoice-form.ts`.
- `InkooporderView` (1167 -> 706 regels): `OrderLinesTable`, `OrderArticleAdd`, `OrderDocumentFields`, `OrderActions`, regeltypes in `order-lines.ts`.
- `ArtikelView` (1576 -> 992 regels): `ArticleBasisCard`, `ArticlePriceCard`, `ArticleShopTextCard`, formuliertypes in `article-form.ts`.
- Zoek-timers en zoekresultaten wonen nu in de onderdelen die ze gebruiken (opruimen bij unmount blijft gelijk).

## 1.99.4

- Melding: TAK-0311 (go-live audit S-04, mockup optie C).
- Migration 0650 `articles.specifications_draft` (jsonb, default `[]`). `ArticleSpecResearch` and `ArticleSpecReading` store validated rows (name, value, source, quote) there through `SpecDrafts::store`; `SpecValidator` checks names against own specifications and drafts. `specifications` (shop, feed, JSON-LD) is untouched until accepted.
- `POST /api/articles/{article}/specs/drafts` (`DecideSpecDraftsController`): accept or reject, all or by name; audit events `articles.spec_drafts_accepted` / `articles.spec_drafts_rejected`.
- List filter `spec_drafts=1`, `spec_draft_count` per list row, `specification_drafts` on the article detail, catalogue `kpis.spec_draft_articles` and `spec_draft_specs`.
- Frontend: `ArticleSpecDrafts.vue` card, banner and pill on `ArtikelenView`.
- Melding: TAK-0308 (best-practice follow-ups, part 1; no visible change). `eslint-plugin-vuejs-accessibility` (dev dependency, approved on the melding) runs in `npm run lint`; files with findings are listed in `eslint.config.ts` as a baseline, new files are checked in full. Four index `:key`s replaced by stable ids (conventions baseline lowered). `fetchArticles`/`fetchArticle`/`fetchCatalogue` take a `signal`; `ArtikelenView` and `ArtikelView` use `useLeaveSignal`. `IndelingView` (983 -> 510 lines) split into `IndelingCategoryDialog`, `IndelingBrandDialog`, `IndelingKindDialog`. `PriceListImport` (792 -> 567 lines) split into `PriceListColumns` and `PriceListSuggestions`.

## 1.99.3

- Melding: TAK-0311 (go-live audit S-06, T-01, T-07, T-09, N-08).
- S-06: `ArticleMedia::setPublic` rebuilds a PDF with `PdfRebuild` (max 10 MB, 200 pages) before it goes public and stores the rebuilt bytes; unusable PDF = 422 on `public`, stays private.
- T-07: the `bewaking` schedule is defined first in routes/console.php (ScheduleOrderTest).
- T-01: `require_disk` (ops/servertaken/lib.sh) needs `REQUIRE_DISK_MIN_GB` (default 8) GB free instead of 20%; status.json carries `diskFreeGb` (API `disk_free_gb`); Bewaking `schijf` errors below 8 GB and warns below 12 GB. Host task 037 puts the new lib.sh on the server.
- T-09: status.json carries `containers` (restart count + OOMKilled per compose service, lib.sh `container_health_json`); new Bewaking check `containers` alerts on a restart since the previous round (error on OOM).
- N-08: npm `overrides` for js-beautify (editorconfig 4.0.3, glob 15.0.9): `npm audit` clean (dev only).

## 1.99.2

- Database: migration 0649 enables row-level security with policy `tenant_isolation` (`tenant_id = app.tenant_id`) on every table with tenant_id; runtime role `app` owns no table and has NOBYPASSRLS (ENABLE without FORCE: owner and postgres keep migrations, dumps and restores working). ADR 0162 (Melding: TAK-0306).
- `TenantDatabaseSession` sets `app.tenant_id` before the first query of every (re)connected database connection and again after a rollback that undid it. `RowLevelSecurityTest` guards the policy on every tenant table and the behaviour as a non-owner role; the compose smoke test checks the real roles.

## 1.99.1

- TAK-0303: `Strict-Transport-Security` op elk https-antwoord (SPA, PWA, planner, `/api/*`), met een smoke-test die het afdwingt.
- TAK-0304: de oude token-API `/api/shop/*` (`shp_`-tokens), `ShopClient`, `AuthenticateShopClient` en de Beheer-endpoints voor winkelclients zijn verwijderd; migratie 0648 verwijdert `shop_clients`. De Vue-winkel draait de controllers in hetzelfde proces en werkt ongewijzigd. ADR 0161.
- TAK-0307: `/api/status` geeft alleen `{"status":"ok"}`; de mobiele app leest het release-nummer van `/api/health`.

## 1.99.0

- Ops: queue container `mem_limit` 256m to 512m; each of the two workers runs with `memory_limit=224M` (entrypoint.sh), so both fit with process overhead. Host task 036 puts the new compose file on apps01 (0001 + 0002 --force). Memory budget in docs/schaalgrens.md (Melding: TAK-0305).
- Tests: `CheckoutMollieFlowTest` covers the whole guest checkout end to end through the real routes and the real Mollie gateway with only api.mollie.com faked: cart, Afrekenen, order with server totals and shipping, payment start, webhook to paid, thank-you page (Melding: TAK-0302).

## 1.98.9

- Backups: `UpdateDriveRequest` asks the own password when Drive is on and client ID, redirect URI, folder or a different client secret is sent (Melding: TAK-0309). First-time setup with the copy off stays without password.
- Webshop: `LoginController` refuses a shop session to a `beheer` user without confirmed 2FA (`RequireConfirmedTwoFactor::isMissingFor`), same 403 `two_factor` answer; `AppStaffSession::isStaffUser` (used by `ShopPreview` and the staff button) excludes such users and disabled accounts (Melding: TAK-0310).

## 1.98.8

- `deploy/apps01/wal/pitr-restore.sh test` (Melding: TAK-0204): de wegwerpdatabase start met `hot_standby=off`. Met hot standby aan breekt PostgreSQL het herstel af omdat `max_connections` (10) lager is dan op productie (60): "recovery aborted because of insufficient parameter settings". Lokaal nagespeeld met PostgreSQL 16 (aan: afgebroken, uit: hersteld en gepromoveerd).
- Bij een mislukt herstel toont de melding nu de FATAL/DETAIL-regels in plaats van de laatste afsluitregels, en "stopte tijdens het herstel" in plaats van "niet klaar binnen 15 minuten" als de container al gestopt is.

## 1.98.7

- Servertaak `0014-oud-schema-verwijderen.sh` (Melding: TAK-0205): kolomdefaults, triggers, policies en regels hebben geen eigen schema; de controle zag ze daardoor als "buiten schema aquatech" en stopte ten onrechte. Nu telt het schema van hun tabel. Getest tegen een echte PostgreSQL (zonder afhankelijkheden: leeg; met view, default, foreign key en trigger in `hub`: gevonden).

## 1.98.6

- Servertaak `0014-oud-schema-verwijderen.sh` (hosttaak 035, Melding: TAK-0205): maakt een versleutelde, gecontroleerde laatste dump van het oude schema `aquatech` (MAC, volledig ontsleutelen, zelfde aantal tabellen) en verwijdert het schema daarna in één transactie; stopt als er nog iets van afhangt of er sessies van de oude rollen open zijn. Oude inlogrollen verliezen LOGIN.
- `pg-backup.sh` maakt een back-up van de schema's die bestaan (`hub` verplicht); `pitr-restore.sh` controleert tabellen van `hub` en stopt/start de app-diensten van `hub-prod` bij een echt herstel; `wal-setup.sh` raakt de oude app niet meer aan (Melding: TAK-0204).
- `servertaken.sh` herbouwd voor de nieuwe stack: `status`, `update`, `migraties`, `pitr-test`, `pitr-herstel`; oude-app-taken zijn no-ops. Oude-app-scripts, units en tests verwijderd (`update.sh`, `restore-test*.sh`, `migration-dry-run.sh`, `runtime-role.sh`, `local-db.sh`, `pve/db-local.sh`, diagnose-scripts).
- `.claude/hooks`: regels voor `hub/` verwijderd (frozen-domain, post-edit, hub-paden in guard en regels).
- Ongebruikte config `database.legacy_schema` en `legacy_master_key_file` verwijderd. ADR 0160.

## 1.98.5

- `ArticleToGroupDialog`: with a fixed group, an extra `ArticlePicker` (kind `group`, excluding the group itself) emits `mergeGroup`.
- `ArticleSubItems` opens the existing `ArticleGroupsMergeDialog` (TAK-0194, `POST /api/articles/merge-groups`) with this group and the chosen one; new prop `preferredKeepId` makes the open group the default that stays. If the user keeps the other group, the app opens that group's page.
- No backend change.

## 1.98.4

- Shop API (Melding: TAK-0203): `POST /api/shop/prices` and `POST /api/shop/orders` refuse a `customer_id` without the customer's shop session (401 `shop_session_required`); `OrderAccess` opens a customer order only through `X-Shop-Session`; `/api/shop/customers/{id}/orders|backorders` removed (the account routes stay). The Laravel shop passes the visitor's session to the in-process order API.
- `?voorbeeld=1` concept preview in Laravel (`ShopPreview`): drafts for staff with `beheer` signed in to the app; `no-store`, noindex, no measurement.
- Removed the one-time take-over code from the old app: all `*:import-oud` commands, `import:nieuws`, their importers and tests. Beheer keeps the read-only take-over list.
- Ops: test environment `hub-proef` removed (servertaak 0003, `compose.proef.yaml`, `DB_MODE=proef`, the old-app image pin in 0002); host tasks 025/026 are no-ops, 028/029 install 0006 for `hub-prod` only.

## 1.98.3

Melding: TAK-0201. Removed `hub/` (old Node app and storefront) from the repository.
- nginx: every `/app/` path goes to the SPA (`/app/api/` 404), every shop address to Laravel; `@old_shop`, the `:8082` view-model server, `/__old_shop_seen`, `spa-routes.conf`, `old-app.conf` and `OLD_APP_UPSTREAM` removed. SPA router catch-all to the start page.
- Backend: `OldShopPage`, `OldShopTraffic`, `OldShopSeenController`, `ShopSwitch`, `ProductPageRenderer`, the `shopVue*`/`shopPhpModels` settings and the Bewaking check `oude-winkel-verkeer` removed; shop controllers draw `NativeShopPages` directly. `?voorbeeld=1` shows published content.
- Shop parity tests read golden answers; shop assets live in `frontend/shop-assets/`.
- Release tooling in `scripts/release/` writing `VERSION`, `CHANGELOG.md` and `backend/resources/releases/releases.js`.
- App entrypoint no longer runs `*:import-oud --auto`; the stack no longer mounts the old master key.
- Servertaak 034 (`ops/servertaken/0013-oude-app-verwijderen.sh`): final database backup, old app units off, `compose.zonder-oude-app.yml`, old container and images removed, `app_migrate` rights on schema `aquatech` revoked. Database, backups, WAL, tunnel and old data stay.
- Host script tests moved to `deploy/apps01/tests/`; docs rewritten for the stack without `hub/`.

## 1.98.2

FAQ-blok krijgt een optioneel `topic` per vraag (ContentSanitizer, CmsPageModel, Beheer-editor). `CmsBlocks.vue` groepeert op onderwerp met ankerchips; CSS in `storefront.css`. Migratie 0647 groepeert de ongewijzigde standaardpagina en voegt een contactblok toe. Melding: TAK-0200.

## 1.98.1

Databasesleutels op de koppelingen naar werkorders en webbestellingen (TAK-0199, vervolg op TAK-0193):
- Migratie 0646: foreign keys van facturen (werkorder, webbestelling, levering, retour, wijziging), voorraadreserveringen, voorraadmutaties, inkooporders (klantorder) en werkorders (offerte, plan). Verwijzingen naar een rij die niet meer bestaat worden eerst opgeruimd (reservering weg, andere koppeling leeg). Elke opgeruimde rij wordt eerst met de oude waarden bewaard in de tabel `fk_orphans` en Beheer > Systeem > Bewaking toont het aantal (controle *Opgeruimde koppelingen*). Daarna komt de sleutel er `NOT VALID` en wordt hij gevalideerd.
- Overnemen uit de oude app: een koppeling naar een werkorder, webbestelling, offerte of plan die nog niet is overgenomen blijft eerst leeg; de import van die werkorders, bestellingen, offertes of plannen vult hem daarna aan (`LegacyLinks`). Reserveringen komen mee met hun order.

## 1.98.0

Opruiming zonder gedragsverandering (TAK-0193 deel 4):
- `OfferteView` (2150 -> 489 regels) en `WerkorderView` (2130 -> 424): de logica staat in `useQuoteEditor` / `useWorkOrderEditor` (provide/inject), grote blokken zijn eigen componenten (`Quote*Card`, `QuoteDialogs`, `WorkOrder*Card`, `WorkOrderDialogs`). De gerenderde DOM is voor en na vergeleken en gelijk.
- 16 controllers valideren via een FormRequest (baseline inline-validatie 22 -> 6; over zijn alleen de HTML-formulieren van de winkel).
- `ShopContentController` geeft de gevalideerde invoer door in plaats van `$request->all()`; elke `DB::table()` zonder `tenant_id` heeft nu een reden of een filter (`CustomerOrderChanges` filtert op `tenant_id`). Beide baselines leeg.
- Offertes, werkorders en planning breken hun GET-verzoeken af bij verlaten van het scherm (`signal` op 7 fetch-functies).

## 1.97.9

Voet: link `pagina/veelgestelde-vragen/` in ShopFooter.vue. Sticky footer in storefront.css: body flex-kolom met min-height 100vh, `#app` display contents, `.shop-main` flex 1. Migratie 0645 maakt de gepubliceerde pagina `veelgestelde-vragen` (FAQ-blok) voor elke organisatie met shop_content, alleen als hij nog niet bestaat; voorheen was dit een 404 tot iemand hem in Beheer schreef.

## 1.97.8

`content.css`: `.sc-form` is een flex-kolom met vaste gap; `.sc-pair` lijnt onderaan uit; ruimere `.pb-block`, `.pb-fields`, toolbar en toevoeg-knoppen.

## 1.97.7

IndelingView: eenheden als chip met ×-knop (aria-label ongewijzigd), tweestapsbevestiging behouden.

## 1.97.6

Opruiming zonder gedragsverandering (TAK-0193): composable `useLeaveSignal` (AbortSignal die afgaat bij verlaten van het scherm) en `isAbortError`; eerste gebruik in Prijsfactor (`fetchPriceOverview(client, signal)`). ArticleSuppliers-verpakkingsrijen kregen een stabiele key in PR 1122.

## 1.97.5

Opruiming zonder gedragsverandering (TAK-0193): de inline `$request->validate([...])` van 31 controllers is verplaatst naar een eigen FormRequest naast de controller (zelfde regels, zelfde 422-antwoorden). De baseline van `ConventionsTest` is korter geworden. Overgeslagen met reden: controllers met dynamische regels, meerdere validaties of een check vóór de validatie (andere volgorde van 403 en 422).

## 1.97.4

- Melding: TAK-0192, TAK-0191, TAK-0193.
- F-03: deposit invoice lines are gross (`prices_incl`), the final invoice deducts the exact net that gives the same gross (`QuoteDeposits::exactNet`).
- F-04: `WorkOrderInvoicer` ignores quote codes that sales orders already invoiced when it looks for "Meerwerk".
- F-07: `Quote::isExpired` and `WorkOrderBook` use Europe/Amsterdam.
- F-08: `RecordRestore` restores article aliases, suppliers and packagings and re-syncs work order reservations.
- F-01/F-02/F-06/F-09: migration 0644 adds the safe missing foreign keys (quotes, plans; orphans cleaned first, DEFERRABLE) and lookup indexes.
- S-03: `UpdateDriveRequest`, `DisconnectDriveRequest` and `ScheduleRequest` ask the own password when weakening (`ChecksPassword::checkPassword`); S-08: `verify_dump` refuses a server dump without `.hmac`.
- T-09: php-fpm `pm.max_children` 6 (container 512 MB).
- TAK-0193: convention guards (`ConventionsTest`, `conventions.spec.ts`) with baselines that only get shorter.
- TAK-0191: `docs/hub-verwijderen-blokkades.md`, new-stack sections in the PostgreSQL version switch and scale limit docs, root `CLAUDE.md` and `AGENTS.md` point to the live stack.

## 1.97.3

- TAK-0186: `back-up-lib.sh` estimates the size of a backup/restore test (`estimate_backup_kb`, `estimate_restore_kb`, `enough_space_for`); 0009 and 0007 skip with state `overgeslagen` when less than 10% of the disk would stay free; back-ups.json carries `space`. New servertaak `0010-schijfruimte-vrijmaken.sh` (dry run, `--uitvoeren`, daily timer; fixed retention, never chains, key or pgdata). Bewaking: host disk below 25% = waarschuwing, below 20% = fout, next full backup does not fit = waarschuwing; new check `fysieke-back-up`. Host task 033.
- TAK-0187: 0002 (production, new app image) makes or reuses a backup of the last hour and runs `php artisan migrate` of the new image on a throw-away copy (internal network, 600 s limit) before anything changes; a failure stops the update and marks the images failed. `MIGRATION_DRYRUN=off` skips only the dry run. 0006 shows the preparation in run.json. `0009 --noodherstel <file>` and runbook `docs/noodherstel-nieuwe-stack.md` (ADR 0158).
- TAK-0188: `PersonDataSource` for quotes, work orders, service requests, plans, webshop and invoices (tagged); export has a sheet per domain, erase blocks on open work and keeps final invoices; convention test: every table with a personal column is covered or exempt.

## 1.97.2

- Melding: TAK-0196.
- `ShopCatalogue::rowsOf` read `sub_values` only when it was an array, but `CatalogueFeed::build` writes it as an object (so an empty one stays `{}` in JSON). Since the shop pages are built in-process from that feed (TAK-0183 parts 3 and 4) it stayed a `stdClass`, every sub-article looked like it had no values and the label fell back to the article code. New `ShopCatalogue::mapOf` accepts both. Test: `ShopCatalogueInProcessFeedTest`.
- Docblock of `NativeShopPages::missing()` back above the function (review note on TAK-0194/0195).

## 1.97.1

- Melding: TAK-0194, TAK-0195.
- `POST /api/articles/merge-groups` (right `voorraad`, `MergeGroupsController`/`MergeGroupsRequest`, `SubItemLinks::mergeGroups`): sub-articles of the chosen groups go under the group that stays, in the given order with an option value each (case-insensitive unique, a list that differs from the groups' real sub-articles is refused); the other groups are archived. Id, code, stock, prices and history of the sub-articles stay.
- `POST /api/articles/categories/merge/preview` and `/merge` (right `beheer`, `CategoryMerge`): articles and sub-articles move to the target, subcategories of a merged category move under it (levels shift, max five, a name already under the target refuses), merged categories are deleted (rules that hang on them cascade: price factor, discounts, freight, specification attributes; the preview counts them). The target cannot be (inside) a merged category and must be level 2 or deeper when articles move.
- Migration 0643 `shop_redirects` and `ShopRedirects`: merged groups and categories get a permanent redirect (301) from their old shop address (`/product/…`, `/groep/…`, `/categorie/…`) to the page that replaced them; `NativeShopPages` answers it where it used to answer 404. Redirects that pointed at a page that now moves are repointed.
- Frontend: `ArticleGroupsMergeDialog` (selection bar), `CategoryMergeDialog` and a checkbox column in `IndelingView`.

## 1.97.0

- TAK-0185: `WorkOrderStock` counts earlier Gereed bookings (source `gereed:<number>`) as booked off; no second booking on a later save, reopen + Gereed books only the difference. Bewaking check `werkorder-dubbel-afgeboekt` names old double bookings (read-only).
- TAK-0190: queue connection `database_long` (retry_after 3900 s) with its own worker in the `queue` container for Drive, AI lookups and Visma; every queued class sets `$tries` and `$timeout` (convention test); Drive jobs `ShouldBeUnique`; scheduler dispatches Drive work and runs `visma:sync` in the background; stock count number = highest + 1 under an advisory lock (ADR 0157).
- TAK-0189: Composer patch updates (Symfony 7.4.27, serializer 8.1.15, Guzzle 8.8.1; `composer audit` clean); Laravel trusts only X-Forwarded-For/-Proto; nginx no longer passes client X-Forwarded-Host/-Port/-Prefix; `TRUSTED_PROXIES` = private ranges; CORS only for `api/mcp` and `api/oauth/*`.

## 1.96.9

Back-ups: `UiPager` (10/25/50) op de Drive- en servertabel; keuzelijst Back-up beperkt nachtelijke items tot de nieuwste 10 met schakelaar voor alles.

## 1.96.8

- App-image (`ops/docker/app/Dockerfile`): PHP-basisimage `php:8.5-fpm-alpine` van 8.5.13 naar 8.5.14 (beveiligingsrelease van 17 december 2026), vastgezet op de nieuwe digest.

## 1.96.7

- Melding: TAK-0183 (part 6). Laravel builds the view models of /afrekenen/ and /bestelling/<id>/ (OrderPageModel), the planner sign-up page (AccountPageModel::planner) and the default legal pages (ShopLegalPages, ShopCookieNotice), proven equal to the old storefront on 440 checkout/order and 120 legal page cases.
- ShopFallback answers every other shop address like the old app: 404 page, no-slash redirects, old app addresses, /sw.js; /api/health from Laravel. nginx: @shop_fallback for location / and every 418, no more 5xx fallback to the old storefront.
- Bewaking check oude-winkel-verkeer (nginx mirror of @old_shop and :8082 view models to /__old_shop_seen) replaces shop-ssr-snelheid.
- Security: POST /api/shop/prices with a shop session (X-Shop-Session) prices only for that session's customer; without the header (the old storefront's server call) unchanged until that storefront is removed.
- The product funnel counts a visit only after the page was drawn.

## 1.96.6

- Melding: TAK-0183 (part 5). Laravel builds the view models of /winkelwagen/, /zoeken/, /groothandel/ and the account pages (also under /test/) itself: CartPageModel, SearchPageModel (+ NativeShopPages::search with the 40/min limit and search-miss recording) (+ CartPrices, CheckoutCarts::fromPriced), WholesalePageModel and AccountPageModel; NativeShopPages::cart, ::wholesale, ::account and ::frame. Refused wholesale, account and quote forms and the account login wall redraw from these models, without the old storefront.
- Proven equal to the old storefront on generated cases: 240 cart, 200 search, 120 wholesale and 240 account cases (winkelmodellen.mjs -> winkelmodellen-winkelwagen.json, -zoeken.json, -groothandel.json, -account.json).
- Fix: the last-list cookie length counts UTF-16 units like the storefront did. Pickup is off by default (ShippingSettings).

## 1.96.5

- Melding: TAK-0184. nginx serves the shop's static files from the web image (`shop-assets.mjs` copies them at build time, same Cache-Control as the storefront); Laravel serves artikelfoto, media, artikel-pdf, robots.txt, sitemap.xml, llms.txt, productfeed.xml, zoeken/suggesties, adres, btw and uitloggen (ShopFileController, ShopUtilityController, ShopSeoController, ShopLookupController, ShopGate).
- Catalogue\ShopSearch is a port of the storefront search (stems, typo distance, tiers); Catalogue\ShopSeoFiles builds sitemap, llms.txt and the Merchant Center feed. Proven byte-equal to the old storefront on 30 generated cases and 180 searches (scripts/omzetting/pariteit/zoekenenseo.mjs + ZoekenEnSeoTest).
- Same answers, limits (240/min, suggesties 120/min, adres 30/min, btw 10/min), 405/404 behaviour, weak ETag/304 and headers as the storefront. Deviations are listed in docs/stand/2026-12-17-shop-routes-zonder-oude-app.md.
- Form POSTs of the shop are Laravel's (nginx 419 -> @shop_form): ShopAccountFormController, ShopCartFormController, ShopContactFormController, ShopWholesaleFormController, through the same API controllers in-process (ShopAccountApi). Vue WholesalePage shows the action outcome and keeps the pasted list.

## 1.96.4

- Melding: TAK-0183 (part 4). Laravel builds the view model of /product/<slug>/ and /product/<slug>/<verpakking>/ (also under /test/) itself: ProductPageModel (port of productRoute + productPageModel + relatedModelOf in API mode) and ShopProductFeed (detailsOf, leadInfoOf, relatedFromFeed, shippingSettingOf + the parts of sanitizeShipping the page reads). ShopModelSource caches the product parts of the feed next to the catalogue (cache key version 3). A visit counts in the funnel (step product), not for robots or staff.
- Proven equal to the old storefront on 260 generated product cases (subartikelen, packaging pages incl. hidden and staff-only, descriptions, specifications, EAN, PDFs, delivery rules, lead times, related articles and bundle, stock alerts, VAT choice, odd addresses) (winkelmodellen.mjs -> winkelmodellen-producten.json, WinkelmodellenProductenTest).
- Still from the old storefront: an unknown product or packaging (404 page) and a preview (?voorbeeld=1).

## 1.96.3

- Melding: TAK-0183 (part 3). Laravel builds the view model of /groep/<slug>/ and /categorie/<slug>/ (also under /test/) itself: BrowsePageModel (port of groupRoute/categoryRoute + browsePageModel), ShopSpecFilters (applySpecFilters/specQuery), ShopListPackagings (packagingsForMany in API mode), ShopQuery + JsList + QueryObject (the address query exactly as Express/qs read it). The page remembers itself as last list (cookie aquatech_laatste_lijst) when ordering is on. ShopModelSource also caches the list-page parts of the feed (articles by code, specification attributes and filters).
- Proven equal to the old storefront on 220 generated category cases (filters, prices, stock, sorting, paging, packagings incl. staff-only, specification filters, odd addresses) and 1500 query strings (winkelmodellen.mjs -> winkelmodellen-lijsten.json, WinkelmodellenLijstenTest).
- Still from the old storefront: an unknown category (404 page) and a preview (?voorbeeld=1).

## 1.96.2

- Melding: TAK-0183 (part 2). Laravel builds the view models of the home page (HomePageModel) and the CMS pages (CmsPageModel: over-ons, kennisbank index/rubriek/artikel, advies index/landing, pagina/<slug> of kind informatie) itself, with shared helpers JsValue, ShopImages, ShopCards, ShopKnowledge and ShopPrices; ShopModelSource now caches the whole catalogue (30 s).
- Proven equal to the old storefront on 160 generated home and CMS cases (winkelmodellen.mjs cmsCases + WinkelmodellenTest).
- Still from the old storefront: default legal pages without own page (pagina/algemene-voorwaarden etc.), previews and 404 pages.

## 1.96.1

- Melding: TAK-0183 (part 1). Laravel builds the view model of the contact page itself (NativeShopPages, Storefront/Models) instead of fetching it from the old storefront's /__shop-vm/: catalogue from the API feed (ShopCatalogue, port of catalogFromFeed/buildCatalog/placeIn), published content (ShopPublicContent), layout and head (ShopLayout), visitor flags and page headers (ShopPageState, AppStaffSession).
- Proven equal to the old storefront on generated feeds, menus, content and visitor flags (scripts/omzetting/pariteit/winkelmodellen.mjs + Pariteit/WinkelmodellenTest).
- ShopPageRenderer::draw draws a model built here; new setting shopPhpModels (default on, emergency off); a preview (?voorbeeld=1) keeps the storefront path.

## 1.96.0

- Melding: TAK-0182. ADR 0156. Servertaak 0009 (schema, incrementele PostgreSQL 17-back-ups, volledig terugzetten, bronschema voor terugzetten per record) en 0007 herschreven (volledig systeem in een wegwerp-compose-project, tijden per stap, historie). Hosttaak 032 installeert beide.

## 1.95.1

- Melding: TAK-0181 (part 3, last part). Laravel handles POST /afrekenen/ itself (CheckoutFormController) instead of forwarding it to the old storefront: same order of checks, texts, statuses, limits, redirects and cookies; placing goes through OrderPlacer with an idempotency key.
- New Webshop/Checkout (ShippingQuote, CheckoutTotals, CheckoutCarts, CheckoutFields, CheckoutView): PHP port of the storefront's shipping quote and order totals, incl. shipping classes and Waddeneilanden; proven equal to the storefront on 200 generated carts (scripts/omzetting/pariteit/afrekenen.mjs + Pariteit/AfrekenenTest).
- The checkout page shows the shipping options and totals worked out in PHP, so the shown total is the checked total.
- PdfRebuildTest: deeply nested objects are refused without exhausting the stack.

## 1.95.0

- Melding: TAK-0181 (part 2). Laravel handles GET /bestelling/<id>/betalen/ and factuur.pdf (OrderPaymentFormController), POST /bestelling/<id>/pakbon (PackingSlipFormController) and POST /bestelling/<id>/account (GuestAccountFormController) itself instead of forwarding them to the old storefront; same texts, statuses, redirects, cookies and limits.
- New App\Support\Pdf\PdfRebuild (+ PdfReader): PHP equivalent of the storefront's inspectSlip; rebuilds an uploaded packing slip from its page tree only (no annotations, actions, forms, metadata, embedded files), refuses non-Flate filters, compression bombs and odd page sizes. Verified against the storefront on real and generated PDFs.
- Accounts/GuestAccounts shared by the shop API and the order page form.

## 1.94.9

- Melding: TAK-0181. Laravel handles POST /planner/ (PlannerSignupController), POST /winkelwagen/planner/ (PlannerCartController, new nginx location) and POST /bestelling/<id>/retour[/<rid>/intrekken]/ (ReturnFormController) itself instead of forwarding them to the old storefront; same texts, statuses, redirects, cookies and limits.
- Shared registration service Accounts/ShopRegistration (shop API and planner form); ShopCaptcha follows the new-stack captcha setting (reCAPTCHA) on the page (site key + CSP) and in the check.
- Fix: error pages drawn with the layout of a storefront page (Mijn profiel, e-mail change, form answers) read that layout with GET; before, a form's body was posted to the storefront address, which has no handler there.
- Vue: "Bevestig je e-mailadres" answer (kind check-mail) in AccountFormAnswer, equal to checkMailPage.

## 1.94.8

- Checkout `/afrekenen/`, order page `/bestelling/<id>/` and planner sign-up `/planner/` drawn with Vue + Inertia SSR (Melding: TAK-0179): setting `shopVueCheckout` (default on), planner follows `shopVueAccount`; previews under `/test/`. The checkout, guest-account, return, return-withdraw, packing slip upload and planner forms go through Laravel to the old handler at `/__shop-vm/<address>` byte for byte; a re-render comes back as view model, everything else passes through. nginx `@shop_form` has no error interception, so a POST is never re-sent; a failure is a 502 page. The payment redirect `betalen/` and the invoice PDF go the same way (no fallback).
- Checkout at 375 px no longer 460-530 px wide: `.address-lookup` grid columns `minmax(0, 1fr)` (Melding: TAK-0180).

## 1.94.7

Melding: TAK-0177. `storefront.css`: `.cart-actions form.inline` is een flexrij met label, tekstveld (zelfde padding, rand en radius als `.button`) en knop; onder 720 px staat het onder elkaar. Edge en web nginx: `keepalive_timeout` 120 s (langer dan de 90 s idle-timeout van cloudflared), tegen af en toe hangende assetverzoeken die de rooktests lieten falen (issue 1099).

## 1.94.6

- Shop quote request form `/winkelwagen/offerte/` in Vue (Melding: TAK-0176): `accountRoute` with view model `quoteFormModel` (storefront-vue-account-model.js), Vue component `AccountQuoteForm.vue`, Laravel route under switch `shopVueAccount`, test address `/test/winkelwagen/offerte/`, nginx exact locations (GET/HEAD to Laravel, the form POST stays with the old storefront). DOM equality in `account-page.test.ts`, routing in `ShopAccountPageTest`, inventory rows proven.
- Shop account forms in Laravel, live without switch (Melding: TAK-0176): `backend/app/Domains/Webshop/Storefront/Forms/` handles POST `/account/projectlijsten/<id>/winkelwagen|verwijderen/`, GET `/account/offertes/<id>/offerte.pdf`, POST `/account/offertes/<id>/akkoord/`, POST `/bestelling/<id>/opnieuw|wijzigen/`, GET `/bestelling/<id>/pakbon.pdf` (account forms also under `/test/`) with the redirects, notices and cart cookie of the old storefront; ownership, cross-site check and per-account limits on the server. `CustomerOrderChanges` shared with the shop API. nginx sends these paths to Laravel for every method. Tests `ShopFormsTest`.

## 1.94.5

- Settings `shopVueProduct|Browse|Search|Cart|Contact|Wholesale|Cms|Home|Account` default to on (Melding: TAK-0178); a value saved in Beheer still wins, so the switches stay an emergency off. `btw-wissel.js` no longer morphs `.card-order` forms: `kaartaantal.js` wraps the quantity field in buttons and the morph added a second plain field next to it. Test in `vat-switch.test.ts`.

## 1.94.4

- New shop pages (Melding: TAK-0174): `provideShop` fills `layout.can` from the visitor flags when the storefront that built the view model is older than the page (separate releases); a missing flag counts as no right. `ssr.ts` now fails the render when a component reports an error (`render-guard.ts`), because Vue's server renderer otherwise returns a cut-off page with status 200. Tests in `render-guard.test.ts`.

## 1.94.3

- New shop script `btw-wissel.js` (Melding: TAK-0173): a click on the VAT switch stores the choice through the same `btw/incl|excl/` link (cookie stays the only source, `redirect: manual`), fetches the current page again and morphs only the differences into the page (new parts are added, vanished VAT parts removed, nodes added by other scripts stay), so scroll, typed input and the other scripts stay. The sub-article and packaging selects get a `change` event to recompute. Without script, with a modified click or on any error the link works as before. Only the new shop head loads it; the DOM comparison tests ignore this one script tag. Test `vat-switch.test.ts`.

## 1.94.2

Layout only. `AccountProfile.vue`: three `.profile-block` cards in `.profile-grid` (3 columns from 900 px). `orderPage()` in `storefront-order-pages.js`: `.order-layout` with the lines card and an aside (Aflevering, Betaling en status, dropshipping); status shown as pill. New CSS at the end of `storefront.css`. Same content and forms as before.

## 1.94.1

- Contact and wholesale pages behind settings `shopVueContact` and `shopVueWholesale` (default off, ADR 0154 addendum, Melding: TAK-0171): nginx exact locations to Laravel, `Live*PageController` draws `Shop/ContactPage`/`Shop/WholesalePage` with SSR when on, otherwise (and on failure, POST, other paths) `X-Accel-Redirect: @old_shop`. View models on `/__shop-vm/contact/` and `/__shop-vm/groothandel/`; the old GET routes became `contactHandler`/`wholesaleHandler`.
- Rights in the new shop (Melding: TAK-0171): the view model layout carries a server-computed `can` map (`beheer`, `stock`, `businessPrices`, `wholesale`); Vue pages hide by it (Beheer button, article edit link, wholesale menu item). Business price fields (`priceBusiness`, `priceBusinessIncl`) are left out of every item for visitors who are not business customers. Test `shop-vm-rechten.test.js` proves per role (visitor, private, business, staff) the model content and that personal answers are `private, no-store`.

## 1.94.0

- Melding: TAK-0170. `RejectCustomerAccount` middleware (403 `customer_account` on the api group for klant-role users, except `api/shop/*`, `api/public/*`); Fortify login refuses klant-role users; SPA forwards to `/account/`.
- Melding: TAK-0166. New article/sub-article screen shows all blocks with a pending card until the draft exists.
- Melding: TAK-0165. Kostprijs = purchase + transport per unit as factor base and margin base; migration 0174 `articles.price_proposal_dismissed_cents`; `PriceProposals` + `GET|POST /api/articles/price-proposals[/accept|/dismiss]`; indirect reprices become proposals; screen Prijzen na te kijken.

## 1.93.9

- Mijn profiel for shop customers at `/account/profiel/` (Melding: TAK-0172), new stack only: `ProfilePageController` + `EmailChangePageController` (`/account/profiel/e-mail/`), `ShopProfile` (session from the storefront cookie, own account, customers only), Vue `AccountProfile.vue`/`AccountEmailChange.vue` via `Shop/AccountPage` (SSR, layout borrowed from the `e-mail-bevestigen/` view model, query not forwarded), nginx `location ^~ /account/profiel/`. Cross-site forms refused (Sec-Fetch-Site/Origin), limits per account and visitor, audit events, mail templates `account_email_change` and `account_email_change_notice`. `ShopPageRenderer::render()` takes an optional model transform.
- Old storefront: Mijn account shows *Mijn profiel* (`profiel/`) for customers; the checkout e-mail hint links to `../account/profiel/`.

## 1.93.8

- Account pages behind setting `shopVueAccount` (default off, ADR 0154 addendum, Melding: TAK-0168): nginx regex locations for `/inloggen/`, `/registreren/`, `/wachtwoord-vergeten/`, `/wachtwoord-herstellen/`, `/e-mail-bevestigen/`, `/account/`, `/bestellingen/` (and `/test/…`) to Laravel; `LiveAccountPageController` draws `Shop/AccountPage` with SSR when on, otherwise (and on failure, POST, `offerte.pdf`, deeper paths) `X-Accel-Redirect: @old_shop`. View models `storefront-vue-account-model.js` on `/__shop-vm/<address>`; the old GET routes became `accountRoute`/`sendAccount`. Login page timed in `shop-ssr-snelheid`.
- Mijn account: Naar de planner and Mijn profiel only for staff, Mijn portaal removed (Melding: TAK-0170).

## 1.93.7

- Shop catalogue feed carries `sub_sort` per article; the shop sorts sub-articles by it (set order first, rest by value as before) (Melding: TAK-0167).
- Artikelgroepen count as published for "Past bij" when a sub-article is; the feed gives groups their own `related` and `fitted_by`, and the shop maps group ids to the group code (Melding: TAK-0169).

## 1.93.6

- Cart page behind setting `shopVueCart` (default off, ADR 0154 addendum, Melding: TAK-0164): nginx `location = /winkelwagen/` and `= /test/winkelwagen/` to Laravel, `LiveCartPageController` draws `Shop/CartPage` with SSR when on, otherwise (and on failure, POST, every other path below `/winkelwagen/`) `X-Accel-Redirect: @old_shop`. View model `storefront-vue-cart-model.js` on `/__shop-vm/winkelwagen/`; the old GET route became `cartHandler`. Forms on the `/test/` page post to the real cart. The cart has no timing sample in `shop-ssr-snelheid` (it needs a visitor's cookie).

## 1.93.5

- Migration 0642: `spec_attributes`, `category_spec_attributes` (required, filter, filter order, filter mode range/steps), `article_spec_values` (Melding: TAK-0160). API under `/api/articles`: `spec-attributes`, `categories/{id}/specs`, `{article}/specs`, `specs/export`, `specs/import` (preview, then apply).
- Shop catalogue feed: structured rows in `specifications`, `spec_values`, `spec_category_id` per article and `specs` (attributes, filters per category). `XlsxWriter` sheets can carry drop-down lists.
- New shop only (Melding: TAK-0162): `storefront-spec-filters.js`, `specFilters` in the browse and search view models, `SpecFilters.vue`/`SpecFilterChips.vue`; `api-storefront-data.js` gets `specsOf` (owner approval in the thread).

## 1.93.4

- Home page behind setting `shopVueHome` (default off, ADR 0154 addendum, Melding: TAK-0163): nginx `location = /` and `= /test/` to Laravel, `LiveHomePageController` draws `Shop/HomePage` with SSR when on, otherwise (and on failure, other methods) `X-Accel-Redirect: @old_shop`. View model `storefront-vue-home-model.js` on `/__shop-vm/`; the old `/` route became `cmsRoute('/')`. Check `shop-ssr-snelheid` also times the home page.

## 1.93.3

Mobiele app: het scherm is zelf de scroller tussen de bovenbalk en de tabbalk, de pagina erachter beweegt niet (Melding: TAK-0150).

## 1.93.2

- CMS pages behind setting `shopVueCms` (default off, ADR 0154 addendum, Melding: TAK-0161): nginx locations for `/over-ons/`, `/pagina/`, `/kennisbank/`, `/advies/` (and `/test/…`) to Laravel, `LiveCmsPageController` draws `Shop/CmsPage` with SSR when on, otherwise (and on failure, other methods, deeper addresses, no trailing slash) `X-Accel-Redirect: @old_shop`. View models in `storefront-vue-cms-model.js` on the internal `/__shop-vm/…`; the old routes became `cmsRoute`/`sendCms` (same redirect, 404 and visibility rules).
- Monitoring check `shop-ssr-snelheid` (`ShopSsrTiming`): hourly median of the old and the new page per kind, shown on the Bewaking screen (a passing check can now carry an `info` line), warning above +100 ms.

## 1.93.1

- Melding: TAK-0156, TAK-0157, TAK-0159. Migration 0641 limits `articles.stock_display` to auto, op_voorraad, nalevering, niet_leverbaar (rows on met_aantal/samengesteld become auto). Shop: `stockText` without the cap of 5, `stockLabelOf` (card, product page, Vue model `stockLabel`, card option data attributes for the switch script), `shopStockDisplay` maps removed choices to auto; heading and meta of sub-article choices fixed to "Variant". Backend: `PUT /api/articles/{id}/sub-value`, optional `attribute_name` on link, regroup and merge, `SubItemInheritance` on a new sub-article and when linking. Frontend: inline edit and preview in `ArticleSubItems`, label "Optiewaarde in dropdown" with `UiField` info, no option-name field in the merge dialogs.

## 1.93.0

- Real `/zoeken/` page behind setting `shopVueSearch` (default off, ADR 0154 addendum, Melding: TAK-0158): nginx `location = /zoeken/` to Laravel, `LiveSearchPageController` draws with SSR (`Shop/SearchPage`) when on, otherwise (and on failure, other methods, other paths such as the suggestions, an address without trailing slash) `X-Accel-Redirect: @old_shop`. View model `searchPageModel` on the internal `/__shop-vm/zoeken/`; `/test/zoeken/` sends `X-Shop-Test` so test visits are not recorded as searches without result. `ShopPageRenderer` answers `Server-Timing`. The "Alles / Alleen op voorraad" line is now the shared component `StockFilter`.

## 1.92.9

- Real `/groep/<name>/` and `/categorie/<name>/` pages behind setting `shopVueBrowse` (default off, ADR 0154 addendum, Melding: TAK-0155): nginx location to Laravel, `LiveBrowsePageController` draws with SSR (`Shop/BrowsePage`) when on, otherwise (and on failure, other methods, other paths, an address without trailing slash) `X-Accel-Redirect: @old_shop` serves the old storefront. View model `browsePageModel` on the internal `/__shop-vm/groep|categorie/`. `ShopPageRenderer` is shared with the product page; product cards in lists get the Verpakking choice as a Vue component. The product page switch now also hands an address without trailing slash to the old storefront (it redirects). Inventory of the old shop (`docs/shop-ssr/`) with a guard test.

## 1.92.8

- Shop registration: an existing customer without account with the same address gets its own set-password mail (409 `customer_invited`, registrant's input discarded), else 409 `customer_exists`; shop API 500s get a Dutch message (Melding: TAK-0152).
- Shipping classes: migration 0495 (class limits, `articles.shipping_class_auto`), `AutoClass`, reasons per unit on the article card, bulk and Excel value `automatisch` (Melding: TAK-0153).

## 1.92.7

- Real `/product/` page behind setting `shopVueProduct` (default off, ADR 0154 addendum, Melding: TAK-0154): nginx `location /product/` to Laravel, `LiveProductPageController` draws with SSR when on, otherwise (and on failure, other methods, other paths) `X-Accel-Redirect: @old_shop` serves the old storefront for the same request. Shop locations include `laravel-fastcgi.conf` without nginx noindex, so the storefront decides indexing. `ProductPageRenderer` shared with the test address.

## 1.92.6

- App image: `icu-data-full` added, because Alpine ships English ICU data only and the SSR container (and PHP intl) fell back to a decimal point for `nl-NL`; smoke test checks Dutch number formatting in the `ssr` container (Melding: TAK-0151).

## 1.92.5

- Shop product page as Vue components with Inertia SSR on `/test/product/<slug>/` (ADR 0154, Melding: TAK-0151): storefront view model on internal `/__shop-vm/product/...` (`storefront-vue-model.js`, nginx `:8082` only), Laravel `ProductPageController` (no `web` middleware, headers of the storefront copied, 302 to the old page on failure), SSR container `ssr` (`hub-ssr:13714`), DOM equality test old vs new, servertaak 031 rolls out the compose change.

## 1.92.4

Melding: TAK-0150 (vervolg). `PwaInvoiceView.vue` + route `/facturen/:id` (alleen lezen, `fetchInvoice`, pdf via `downloadInvoicePdf`); `PwaInvoicesView.vue` linkt elke rij naar de factuur. `PwaApp.vue`: `.pwa-account-card` links uitgelijnd, `touch-action: pan-x pan-y`. `main.ts` stopt de iOS `gesture*` events.
 `LoginView.vue`: `Ingelogd blijven` standaard aan als `terug` met `/pwa` begint.

## 1.92.3

Melding: TAK-0135. `packagingsForMany` in storefront.js prijst voor een medewerker (shopaccount of app-sessie) de verpakkingen met doelgroep zakelijk apart als zakelijke klant en voegt ze met label toe aan de keuzes; de weergave voor gasten en klanten blijft gelijk.

## 1.92.2

Melding: TAK-0150. `PwaApp.vue`: `.app-main` is een flex-kolom met `min-height: 100dvh`, `.pwa-content` en `.pwa-start` vullen met `flex: 1 0 auto` in plaats van een calc() die de safe-area één keer te weinig aftrok. `PwaActionBar.vue`: zonder acties alleen een ronde terugknop (`pwa-actionbar--bare`). Tests: `e2e/pwa-shell.spec.ts`, `src/pwa/__tests__/pwa-shell-css.spec.ts`.

## 1.92.1

- Categorieën tot vijf niveaus (Melding: TAK-0140): `Category::MAX_LEVEL` = 5, check `item_categories_level_check` 1-5; artikelfilter neemt alle onderliggende niveaus mee, Excel-import nieuwe artikelen accepteert een dieper pad in "Categorie".
- Migratie 0640 bouwt per organisatie met webshopgegevens de categorieboom uit het gepubliceerde webshopmenu (anders het standaardmenu), voegt bestaande categorieën met dezelfde naam samen en plaatst artikelen zonder categorie op de diepste passende menuplek (`ShopCategoryTree`). Wat er veranderde staat in `category_tree_imports`; `down()` zet alles exact terug.
- Indeling toont de boom in diepte-eerst volgorde (`categoryTreeOrder`), ook in het categoriefilter van de artikellijst.

## 1.92.0

Melding: TAK-0148. Dagen in `SalesReport`, `KpiValues` en de datumfilters van Logboek, Archief en Inkoop-aandacht werden als Amsterdamse klokstring aan UTC-kolommen gebonden (1-2 uur verschoven). Grenzen gaan nu als UTC-moment mee. Test met vaste klok om 23:30 UTC.

## 1.91.9

- Deelomzetting offerte (Melding: TAK-0144): `POST /api/quotes/{id}/order` neemt `lines` [{line_id, quantity_hundredths}] en `mail`; `GET` geeft `orders` en `open` (per regel besteld en open). `web_order_lines.quote_line_id` + `quote_hundredths` (migratie 0639), de unieke index één order per offerte is vervangen door een gewone index. Arbeid gaat via `WorkOrderOnAcceptance::create(..., labourOnly: true)` naar de werkorder; alleen een werkorder met materiaal blokkeert omzetten.
- Aanbetaling (Melding: TAK-0144): `Invoices\QuoteDeposits` rekent per btw-tarief het nog open bedrag uit (aanbetalingsfacturen min alle `is_deposit`-regels op facturen van offerte en orders, advisory lock per offerte); `WebOrderInvoicer` en `QuoteInvoicer` trekken het af, nooit meer dan de factuur zelf bevat. Eindfactuur van de offerte naast verkooporders: alleen arbeid.
- Orderbevestiging (Melding: TAK-0144): `OrderConfirmationPdf`, bijlagen in `OrderConfirmationMail` (PDF + aanbetalingsfacturen) voor orders die niet uit de webshop komen; "Uw offerte" op orderbevestiging en factuur-PDF.
- Documentketen (Melding: TAK-0144): `GET /api/document-chain?kind=&id=` (`Quotes\DocumentChain`), per document alleen met het recht van dat scherm; `DocumentChain.vue` op offerte, bestelling, werkorder, factuur en verkoopzending.
- Slepen (Melding: TAK-0143): `useDragOrder` met invoegplekken (bovenste/onderste helft van een regel, de kop = eerste plek) en een invoeglijn (`markOf`); `ArticleToGroupDialog` en `ArticleSubItems`.
- Zoeken (Melding: TAK-0143): `grouped=1` op `/api/articles` geeft bij een zoekterm de artikelgroep van een gevonden subartikel; de artikellijst klapt die open. Kiezers zoeken zonder en krijgen nog steeds subartikelen.
- Samenvoegen (Melding: TAK-0143): kaart "Zelf samenstellen" met `ArticlePicker` op `ArtikelenSamenvoegenView`.
- Artikellijst (Melding: TAK-0145): filter `supplier_delivers=aan|uit` op `/api/articles` en `/api/articles/ids`; bij `aan` staan subartikelen zelf in de lijst.

## 1.91.8

- Web Push in de mobiele app (Melding: TAK-0146, ADR 0153): eigen RFC 8291/VAPID-versleuteling op PHP openssl (geen nieuwe dependency), tabel `push_subscriptions` (migratie 0638, versleuteld), routes `/api/push`, module-onderdelen `pwa-push`, `pwa-push-werkorders`, `pwa-push-aandacht`, `pwa-push-meldingen`, job `SendWebPush` (versleuteld in de wachtrij), triggers bij inplannen/verzetten van een werkorder, een nieuwe melding en elke 5 minuten Aandacht nodig. Scherm `/pwa/meldingen`, service worker toont meldingen.
- Mobiele app (Melding: TAK-0147): Inkooporder, Artikel en Gesprek in de stijl van deel 8; werkbon-stap kan na wisselen van werkbon niet meer op de verkeerde werkbon landen; Snelle offerte en Notities sturen een `Idempotency-Key` (dubbel tikken of opnieuw proberen slaat niet twee keer op).

## 1.91.7

Melding: TAK-0137 (deel B). `ArtikelView.vue` leest `?groep=<id>`, maakt het concept via `POST /api/articles/{groep}/sub-items` en kopieert de leveranciers van de groep. `ArticleSubItems.vue` krijgt de knop en verliest het inline formulier.

## 1.91.6

- PWA (Melding: TAK-0036): `PwaActionBar.vue` (terugpijl + `#pwa-action-slot` boven de tabbalk, niet op Start); schermen teleporteren hun hoofdacties (`ACTION_SLOT`, `inPwa()` in `src/pwa/in-pwa.ts`). Bovenste terugpijl en de links "← …" in de schermen vervallen.
- Startscherm: lezen bovenin, tegels (met icoon) en zoeken onderin, sticky boven de tabbalk.
- Avatar met initialen in de bovenbalk; popup met naam en Uitloggen.
- Orderpick-schermen in de app: geen Vernieuwen, verversen elke minuut en bij terugkeer naar de voorgrond; op de pc ongewijzigd.
- Tabbalk max. 5 plekken; meer schermen = "Meer" met een lijst boven de balk.

## 1.91.5

- PWA deel 8 (Melding: TAK-0036): schermen Planning, Werkbon, Klanten, Voorraad, Snelle offerte, Notities en Facturen onder /pwa; hergebruiken bestaande API's.
- Moduleonderdelen `pwa-planning`, `pwa-werkbon`, `pwa-klanten`, `pwa-voorraad`, `pwa-offerte`, `pwa-notities`, `pwa-facturen`, `pwa-inkoop`, `pwa-magazijn` met eigen schakelaar.
- Rechten `pwa.planning`, `pwa.werkbon`, `pwa.klanten`, `pwa.offerte`, `pwa.notities`, `pwa.facturen`; de beheerdersrol krijgt ze via een migratie.
- Nieuwe tabel `notes` (eigen taken en notities met versleutelde foto) en routes `/api/notes`.
- Instelling `pwaAttentionDays` (standaard 3) voor Aandacht nodig; /pwa-schermen in de e2e-lay-out- en axe-controle; vinkjes in de app 24 px.

## 1.91.4

- Nieuw: `GET /api/purchasing/suppliers/{supplier}/logbook` (recht voorraad): logboekregels van alle orders van de leverancier en gesprekken op de leverancier zelf, nieuwste eerst, max. 200, met `order_id` en `order_number` (Melding: TAK-0036).
- `GET /api/purchasing/orders/{order}/timeline` vraagt nu alleen recht voorraad (lezen); statusknoppen en datums blijven `pwa.inkoop`.
- Frontend: `OrderTimelineCard.vue` op het inkooporderscherm, `SupplierLogbook.vue` in het leveranciersvenster, gedeelde `PurchaseLogbookList.vue`; `src/pwa/api/timeline.ts` verhuisd naar `src/api/order-timeline.ts`.

## 1.91.3

TAK-0142: variantwaarden tot 200 tekens (`ArticleFields::VALUE_MAX`), melding met artikelcode, voorstel in stijl van bestaande subartikelen, bredere dialoog. TAK-0139: voorraadweergave `op_voorraad`/`met_aantal` van de nieuwe app wordt in `storefront-data.js` vertaald naar de namen van de winkelpagina's. TAK-0141: `SizeFormat`, maatnotatie in de winkel en kaart "Maten omzetten" met voorbeeldlijst.

## 1.91.2

- PWA (Melding: TAK-0036): `apple-touch-startup-image` per iPhone-maat (`frontend/public/pwa/icon-splash-*.png`) en `apple-mobile-web-app-capable`.
- Service worker `/pwa/sw.js` (cache `aquatech-pwa-v2`): app-pagina network-first met terugval na 2,5 s op de laatste kopie, `/app/spa-assets/` en fonts uit de cache, `huisstijl.css`/`app-shell.css`/`/api/theme.css`/logo stale-while-revalidate. Geen andere API-antwoorden in de cache. Opent de app uit de kopie terwijl er een nieuwe release live is, dan meldt de service worker dat (`aquatech-pwa-new-build`) en laadt de app direct de nieuwe versie (`watchServiceWorker` in app-update.ts). De cache heeft een versie in de naam; een nieuwe naam ruimt de oude op.

## 1.91.1

Melding: TAK-0134. De catalogus-feed heeft per artikel `fitted_by` (artikelen die dit artikel in hun Past bij-lijst hebben, op naam, `RelatedForShop::fittedBy`). De shop toont ze in het blok Past bij van de productpagina (max. 8, alleen leverbaar); `relatedFor` leest de feed in plaats van de oude opslag.

## 1.91.0

Melding: TAK-0137 (deel A). `POST /api/articles/{id}/copy` (`CopySubItemController`, `CopySubItemRequest` op basis van `StoreSubItemRequest`), `SubItemLinks::placeAfter`, dialoog `ArticleSubItemCopy.vue`, `nameForValue` voor de naam.

## 1.90.9

Melding: TAK-0136. `StoreSubItemRequest` accepteert een waarde die niet in de lijst van de optie staat en vult de opties van de groep aan (`grownOptions`); fouten staan onder `values.<optie>`. Het formulier toont per veld de reden (`fieldErrorText`).

## 1.90.8

Melding: TAK-0135. Nieuwe controle `webshop-verpakkingen` in `MonitoringChecks` (elk uur): niet-gearchiveerde artikelen met verpakkingen zonder één actieve verpakking voor iedereen. De bewaking telt nu 13 controles.

## 1.90.7

Melding: TAK-0136. `StoreSubItemRequest` accepteert een waarde die niet in de lijst van de optie staat en vult de opties van de groep aan (`grownOptions`); fouten staan onder `values.<optie>`. Het formulier toont per veld de reden (`fieldErrorText`).

## 1.90.6

Pagina's in `shop_content` (`page:<slug>`) krijgen de velden `type` (informatie|artikel|landing), `rubriek`, `intro`, `cover`, `publishedOn`, `codes`, `categories` en `column` (voetkolom; zonder kolom beslist de oude voetvlag). `ContentSanitizer::page` en `SaveShopPageRequest` kennen ze, de limiet van 30 pagina's is 300. Beheer: soort/rubriek/omslag/koppelingen/voetkolom in de paginaeditor, lijst met zoeken en filters, drie knoppen voor nieuwe pagina's. Shop (alleen storefront*): `storefront-knowledge-core.js` (zichtbaarheid, adressen, voetkolommen), `storefront-knowledge.js` (overzicht, artikel, advies, landing), routes /kennisbank/, /kennisbank/<rubriek>/, /kennisbank/<rubriek>/<naam>/, /advies/, /advies/<naam>/, voet met kolom Kennisbank en copyright, "Handig om te lezen" op de productpagina en sitemap. Concept en toekomstige publicatiedatum geven 404; /pagina/ toont alleen informatiepagina's. `normalizePage` in shop-content.js bewaart de nieuwe velden (zelfde regels als de PHP-sanitizer). Melding: TAK-0048.

## 1.90.5

- Artikelen: `POST /api/articles/bulk` (actie `set`) neemt `shipping_class_id` en `shipping_class_clear`; `GET /api/articles/catalogue` geeft `shipping_classes` voor de keuzelijst. Excel-export/import heeft kolom Verzendklasse (`ArticleImport::fields`, klassennaam of "volgt", onbekende naam geeft een fout in de controle). Melding: TAK-0080 (deel 4).

## 1.90.4

Melding: TAK-0049 en TAK-0042 (restpunten). Migratie 0635: `stock_locations` (code uniek per organisatie, `position`) en `article_packagings.location`. `WarehouseLocations` (lijst, toevoegen, hernoemen verplaatst artikelen en verpakkingen mee, verwijderen alleen als ongebruikt, herordenen), routes `/api/stock/locations` (lezen `voorraad`, wijzigen `beheer`), poortmethode `ShipmentStock::routeOrder`, `ArticleDirectory::mainCategoryNames`. `Picking::detail` sorteert gereed eerst, dan op looproute (code buiten de route daarna natuurlijk), zonder locatie onderaan op hoofdcategorie en code; de verpakkingslocatie gaat voor de artikellocatie. Bestelscherm: `picking` in `GET /api/webshop/orders/{order}` en pil. Review-restpunten GO!: `goOf` rekent beschikbaarheid één keer, extra tests voor 404 andere organisatie en onvolledig adres.

## 1.90.3

- Webshop (shop op de webshop-API): `priceCart` stuurt land en postcode van de aflevering mee naar `POST shop/prices` en neemt `shipping_class` over; `shippingQuote` zet de klasse over de bezorgopties (prijs, gratis-drempel, geblokkeerd). Het afrekenscherm stuurt de postcode mee bij het bijwerken van het totaal. De API rekent bij het plaatsen zelf de klassekosten en weigert met 409 `shipping_class_blocked` als de klassen bezorgen uitsluiten. Uitzondering op de bevroren `api-web-orders.js` met akkoord van de eigenaar. Melding: TAK-0080 (deel 2b).

## 1.90.2

- Nieuw: verzendklassen (`Webshop\ShippingClasses\*`, ADR 0152): tabel `shipping_classes` (migratie 0493) en kolommen `articles.shipping_class_id|shipping_switch_qty|shipping_switch_class_id|shipping_packaging_classes`, `item_categories.shipping_class_id` (migratie 0494). Routes `GET|PUT /api/webshop/shipping-classes` (recht `beheer`, audit `webshop.shipping_classes_updated`) en `GET|PUT /api/articles/{id}/shipping-class` (recht `voorraad`, audit `articles.shipping_class_updated`). Instellingen `shippingIslands` en `shippingClassesSeeded` (intern). Rekenkern `ClassResolver` (klasse per regel: zwaarste van verpakking, artikel en aantalgrens; artikel volgt artikelgroep en categorieketen) en `ClassShipping` (zwaarste klasse één keer, drempel per klanttype, alleen afhalen, Waddeneilanden). Schermen: kaart `ShippingClassesCard.vue` op Verzenden, kaart `ArticleShippingClass.vue` op het artikel. Melding: TAK-0080 (deel 1).

## 1.90.1

- Nieuw: `POST /api/quotes/shipping-class` (recht `offertes`) en `POST /api/webshop/manual-orders/shipping-class` (recht `beheer`) rekenen de verzendklasse van de regels (`CartShipping`, alleen Nederland; slaat niets op). Offerte-editor: regel met code `VERZENDKOSTEN` in Overig volgt de berekening tot er een ander bedrag staat; Nieuwe bestelling vult het veld Verzendkosten. Gedeelde weergave `ClassShippingHint.vue`. Melding: TAK-0080 (deel 3).

## 1.90.0

Melding: TAK-0036. `frontend/src/pwa/PwaTabBar.vue` vervangt `PwaMenu.vue`; `PwaApp.vue`: terugpijl, gecentreerd logo, accountpopup met uitloggen, balkhoogte via `--pwa-bar-h`; router `scrollBehavior` naar boven; `OrderpickModes.vue` verbergt de schakelaar in de app; `orderpick.css` kop wrapt; icons en favicon uit `hub/frontend/shared/icons`.

## 1.89.9

Melding: TAK-0042. Poort `Orderpick\GoLabels` (implementatie `Webshop\SalesShipments\GoOrderLabels`), routes `/api/orderpick/orders/{order}/go[/prepare|/label]`, `UnitProposal::for` met aantallen per orderregel, kaart `OrderpickGoLabel` in het pickscherm.

## 1.89.8

Melding: TAK-0133. `frontend/index.html` en `frontend/pwa/index.html`: viewport met `minimum-scale=1.0`. `frontend/public/app-shell.css`: `overflow-x: clip` op html/body, en onder 900 px krijgen datum- en tijdvelden `min-width: 0; max-width: 100%; appearance: none` (iOS Safari maakte ze breder dan het scherm). Commentaar in app-shell.css naar het Engels vertaald.

## 1.89.7

Melding: TAK-0036. `GET /api/purchasing/attention` (aandacht + recent, recht `pwa.inkoop`) en `GET /api/purchasing/articles/{article}/incoming` (open aantal per geplaatste magazijnorder, rechten `voorraad` en `pwa.artikel`). Recht `pwa.artikel` (vereist `pwa` en `voorraad`), migratie 0633 zet het bij de beheerdersrol; migratie 0634: index voor Recent vastgelegd. Scherm `/pwa/artikelen/:id`; zoektreffers naar artikelen en inkooporders openen in de app.

## 1.89.6

Melding: TAK-0036. Menu en snelknoppen uit `frontend/src/pwa/pwa-screens.ts` (vervangt `menu-links.ts` en `quick-links.ts`); Picken, Ontvangen en Tellen tonen de orderpick-schermen in de app (`PwaWarehouseView`). Zoektreffers die de app niet opent vallen weg. Installatie-uitleg `PwaInstallTip` (onthouden in localStorage, niet getoond als de app van het beginscherm draait). `POST /api/team/users/{user}/app-invite` (recht `beheer`, module `pwa`, eigen limiet 5 per minuut, 422 als de rol het recht `pwa` niet heeft), mail `AppInviteMail` met `app.url` + `/pwa/`, audit `team.user_app_invited`. Datumvelden in de app met `appearance: none`, en `overflow-x: clip` op de pagina. Nieuwe versie: `frontend/src/pwa/app-update.ts` vergelijkt `GET /api/status` bij terugkeer naar de voorgrond en elke 10 minuten, `PwaUpdateBanner` laadt opnieuw (bij invoer eerst een tikbalk). Manifest en icoon in `pwa/index.html` wijzen weer naar `/pwa/` (Vite zette er `/app/` voor; plugin `pwa-public-urls` in vite.config.ts, smoke-test controleert het).

## 1.89.5

Melding: TAK-0132. `NavItem.device: 'phone'`: `visibleNavigation` laat zulke items weg in het pc-menu. De mobiele app heeft een eigen menu met Picken, Ontvangen en Tellen. Groep Magazijn gemarkeerd. Routes en rechten ongewijzigd.

## 1.89.4

- Nieuw: `Transport\Go\GoTracking` (uurtaak `transport-go-status`): leest de status per vrachtbrief (max. 200 per ronde, 30 dagen), vertaalt die naar een vaste status en laat de verkoopzending volgen via `SalesShipments::update` (volglink, onderweg, afgeleverd met klantmail). Een geweigerde inlog stopt de ronde. Melding: TAK-0035 (deel 4).

## 1.89.3

TAK-0079: `quote_lines.discount_type|discount_bp|discount_cents` (migratie 0322), `Quotes/LineDiscount`, netto prijs per stuk in totalen, marge, PDF, openbare offerte en in de factuur/bestelling/werkorder uit de offerte.

## 1.89.2

TAK-0075: staffels bewerken in `ArticleShopTerms`. TAK-0077: `SupplierQuickAdd` dialoog in `ArticleSuppliers`. TAK-0053: `useUnsavedChanges` (router-guard, beforeunload, per-blok vergelijking met de laatste opgeslagen stand) op het artikelscherm en nieuw artikel; alleen frontend.

## 1.89.1

- Nieuw: GO! Express (`Transport\Go\*`): instelling `goExpress` (intern, wachtwoord versleuteld), routes `GET|PUT /api/admin/go-express` + `POST …/test` (recht `beheer`), `GET /api/purchasing/transport-orders/{id}/go[/label]` en `POST …/go/register|cancel` (recht `voorraad`, eigen limiet). Kolommen `carrier_*` op `shipment_transport_orders` (migratie 0632); label versleuteld opgeslagen. `CarrierLimits` haalt de grenzen uit de koppeling. Uitgaand verkeer naar ws.api.general-overnight.com en ws-tst.api.general-overnight.com toegestaan. Scherm `GoExpressView.vue`, paneel `GoPanel.vue`. Melding: TAK-0035 (deel 3).

## 1.89.0

Melding: TAK-0036. Tabel `purchase_order_photos` (migratie 0630: soort pakbon/cmr/schade, opmerking, beeld en miniatuur versleuteld, hoogstens 50 per order) met per foto een regel `foto` in `purchase_order_events`; tijdlijn geeft `photo_id`. Routes `GET|POST …/photos` en `GET …/photos/{photo}` onder `/api/orderpick/receipts/{order}` (recht `orderpick`) en `/api/purchasing/orders/{order}` (recht `voorraad`, toevoegen ook `pwa.inkoop`). Nieuw recht `pwa.ontvangst` (heeft `pwa` en `orderpick` nodig; migratie 0631 geeft het de vaste rol beheerder). Scherm `/pwa/ontvangst[/:id]` toont de ontvangstschermen van de orderpick-app; blok Foto's op de ontvangst en op de inkooporder in de app.

## 1.88.9

- Nieuw: `shipment_transport_orders.units` (jsonb, migratie 0629). Routes `GET|PUT /api/purchasing/transport-orders/{id}/units`, `POST …/units/suggest` en `POST /api/purchasing/transport-units/stack` (recht `voorraad`). Service `Transport\Units\ShipmentUnits` (opschonen, gordelmaat, stapelingen, controle per dienst), `UnitProposal` (voorstel uit verkooporderregels of openstaande inkoopregels, rollen in elkaar), poort `CarrierLimits` (nu zonder grenzen; de GO!-koppeling vult die). Paneel `TransportUnitsPanel.vue` lazy in beide transportkaarten. Melding: TAK-0035 (deel 2).

## 1.88.8

Melding: TAK-0036. `POST /api/purchasing/conversations/recognize` (schrijft niets; leverancier via ordernummer, telefoonnummer van leverancier of contactpersoon, naam zonder rechtsvorm of contactpersoon; met open orders) en `POST /api/purchasing/conversations` (regel `gesprek` in `purchase_order_events`, met order wijzigen de aangevinkte datums; order moet van die leverancier en open zijn, anders 409). Beide met de rechten `voorraad` en `pwa.inkoop`. Migratie 0627: kolom `topic` (nieuwe_datum, afspraak, prijs, opmerking). Scherm `/pwa/gesprek`, `share_target` in het manifest, datums lezen in de browser (`conversation-text.ts`).

## 1.88.7

- Nieuw: `articles.shipping_specs` (jsonb, migratie 0627) met per eenheid vorm en maten in mm; het gewicht van de basiseenheid blijft `articles.weight_grams`. Routes `GET|PUT /api/articles/{id}/shipping` (recht `voorraad`), service `Articles\ShippingSpecs` (validatie, terugval artikelgroep en verpakking, buitenmaat). Kaart `ArticleShipping.vue` op het artikelscherm. Melding: TAK-0035 (deel 1).

## 1.88.6

- Migration `0624_add_milestones_and_events_to_purchase_orders` renamed to `0626_…`: it shared number 0624 with `0624_create_sales_shipments_tables` (two PRs merged at the same time), which fails `MigrationNumberingTest`. Every step now checks whether the columns and table already exist, so an installation that ran it under the old name skips it. Melding: TAK-0036.

## 1.88.5

Melding: TAK-0034. Migratie 0624: `sales_shipments`, `sales_shipment_mails`; `shipment_transport_orders` krijgt `sales_shipment_id`, `kind` en de statussen prijsaanvraag/offerte_ontvangen/niet_gekozen (`shipment_id` nullable, precies één van de twee). API onder `/api/webshop/sales-shipments`; mailtekst in `SalesShipmentText`.

## 1.88.4

Melding: TAK-0036. Inkooporders krijgen de datums bevestigd/gereed/verzonden en een mijlpaal, plus een logboek `purchase_order_events` (migratie 0624); routes `GET /api/purchasing/orders/{id}/timeline`, `POST …/milestone`, `PUT …/dates` (rechten `voorraad` en `pwa.inkoop`). Nieuw recht `pwa.inkoop` (heeft `pwa` en `voorraad` nodig; migratie 0625 voor de rol beheerder). Schermen `/pwa/inkooporders` en `/pwa/inkooporders/{id}`.

## 1.88.3

Melding: TAK-0044. `GET /api/shop/account/quotes/{quote}/pdf` (eigen offerte, JSON met base64) en shoproute `/account/offertes/:id/offerte.pdf` met knop "Download als PDF" op de offertepagina. Tests: `ShopQuotesTest`, `storefront-shop-quotes.test.js`.

## 1.88.2

Melding: TAK-0039. `search.js`: extra score per zoekwoord dat in de productnaam staat (`NAME_WORD_BONUS`), zodat een naamtreffer boven een treffer op zoekwoorden/oude nummers (`aliases`) komt. Test in `shop-search.test.js`.

## 1.88.1

Melding: TAK-0036. Eigen pagina `/pwa/` van de frontend-build (entry `pwa/index.html`, `src/pwa/`), manifest/iconen/service worker in `public/pwa/`, nginx-locaties voor `/pwa`. Module `pwa` en recht `pwa` (migratie 0623 voor de rol beheerder). ADR 0151.

## 1.88.0

Melding: TAK-0131. `ArticleExport` laat de kolommen leeg die een artikelgroep niet heeft (`ArticleImport::NOT_FOR_GROUP`). Test in `ArticleTransferTest`.

## 1.87.9

Melding: TAK-0039. `POST /api/webshop/articles/{article}/seo-suggestion` (recht voorraad) via `SeoSuggester` (Anthropic, eigen sleutel van de organisatie, dagelijks AI-maximum), opgeschoond door `SeoSuggestion::clean`; slaat niets op. Gebruik als feature `zoekwoorden_voorstel`.

## 1.87.8

Melding: TAK-0044. API `GET /api/shop/account/quotes[/{quote}]` en `POST …/{quote}/accept` (`ShopQuoteController`; alleen zakelijk, eigen offertes, module webshop-offerte). Het akkoord loopt via `QuoteFlow::respond` (via `webshop`, zonder handtekening); adres en notitie staan in het akkoordbewijs (`order_address`, `order_note`) en gaan naar de bestelling (`QuoteOrderConverter`, `QuoteOrderPlacer`). Shop: `storefront-shop-quotes.js` en `storefront-shop-quote-pages.js`, routes `/account/offertes/`.

## 1.87.7

Melding: TAK-0130. In API-stand (`SHOP_API_URL`) stuurt de Node-shop zoektermen zonder resultaat, funnelstappen en voorraadmeldingen naar `POST /api/shop/search-misses|events|stock-alerts` in plaats van naar de oude database (`webshop/storefront-api-insights.js`, bedraad in `server.js`). Zonder `SHOP_API_URL` verandert niets. Uitrolvolgorde: eerst of tegelijk het shop-image (deze wijziging), want de API-routes bestaan al.

## 1.87.6

Melding: TAK-0039. `Zoekwoorden` is nu een gewoon importveld (`ArticleImport::fields()`), geschoond via `KeywordLists::clean` (max. 500 tekens), geschreven naar `shop_article_terms.keywords`; de export zet de kolom bij de veldkolommen.

## 1.87.5

Melding: TAK-0044. Migratie 0622 `quotes.source` (`webshop` of leeg, gezet bij het aanmaken; bestaande aanvragen herkend aan de notitie). Filter `source=webshop` op `GET /api/quotes`, veld `source` in de offerte, melding bovenaan de offerte-editor.

## 1.87.4

Melding: TAK-0041. `OrderEditor::change`: staff `add` on a `verzonden` order reopens it (`nieuw`, picking columns and pre-pick slip reset) and dispatches `WebOrderSupplemented`; `WebOrderInvoicer::supplement` only counts a whole-order invoice (`web_order_shipment_id` null) as original, so shipment-invoiced orders invoice the added line with the next shipment. Order screen: `edit.open` also for `verzonden`. No migration.

## 1.87.3

Melding: TAK-0039. Export: kolom `Zoekwoorden` (info-kolom, niet ingelezen; `ArticleExport`, `ArticleImport::INFO_HEADINGS`).

## 1.87.2

Melding: TAK-0129. `OpenTasks` telt definitieve facturen met `deposit` zonder `sent_at`, `paid_at` en `credited_at` (recht en module `facturen`), zoals `unsentDeposits` in de oude app. Test in `OpenTasksTest`.

## 1.87.1

Melding: TAK-0044 deel 3a. `POST /api/shop/account/quote-requests` neemt optioneel `project` {name, wish_date, address, contact_name, contact_phone, remark, ofa_number, project_list_id} aan (`QuoteRequests::request`, geen migratie): titel, `reference` (OFA), leveradres en interne notitie "Bron: Webshop-aanvraag"; een lijst van een andere klant geeft 404; de lijst gaat op `offerte_aangevraagd`. Shop: formulier `GET/POST /winkelwagen/offerte/` (`quoteFormPage`, `requestQuote` in `storefront-project-lists.js`); zonder projectgegevens blijft de oude directe aanvraag werken.

## 1.87.0

Melding: TAK-0128. `QuoteOrderConverter` zoekt voor regels zonder `article_id` het artikel op code via `ArticleDirectory::byCodes` (oude nummers tellen mee; geen artikelgroep of gearchiveerd artikel). Test in `QuoteOrderTest`.

## 1.86.9

Melding: TAK-0127. `InvoicePayments::enabled` vraagt nu ook `PaymentOptions::onlineOn()` (zoals `configOf(...).online` in de oude app); geldt voor mail, betaallink en portaal. Test in `InvoicePaymentsTest`.

## 1.86.8

Melding: TAK-0126. `DrawingSubmissions::pruneStale` rekent vanaf `review_requested_at`, slaat plannen over met `updated_at > review_requested_at` en plannen met een offerte voorbij concept (zelfde eigenaar of `plan_id`); indienen zet `updated_at` gelijk aan het aanvraagmoment. Test in `DrawingSubmissionTest`.

## 1.86.7

- Takeover (TAK-0098): new step `historie:import-oud` (entrypoint after `import:nieuws`, `historyImport`, Beheer > Overname step "historie") copies old `history` to `plan_history`, `ai_usage` and `audit` to `audit_log` with the same ids; idempotent by id. Staff matched on e-mail, customers stay without user; old audit actions as `oud.<action>`, nested detail flattened to JSON text.
- Takeover: the stock count step now records its failure under its own step key `tellingen`.

## 1.86.6

Melding: TAK-0042. `Picking::cancel`/`finish` weigeren met 409 `picking_not_yours` als iemand anders dan de starter (zonder recht `voorraad`) het probeert; test in `PickingStatusTest`.

## 1.86.5

- Takeover (TAK-0098): `artikelen:import-oud` also reads old `stock_units` (own units no article uses yet); `--auto` takes the units once more on an installation that already ran the step (`units_retried_at`).
- `inkoop:import-oud --auto` runs `LegacyPurchaseOrderExtras` once after the orders (`purchaseExtrasImport`): old `purchase_order_documents` (opened with LEGACY_MASTER_KEY_FILE, same id, one per order here, waits for the key) and `supplier_product_name`/`supplier_note` of lines that are still empty here.
- Stock layers: only open layers (remaining > 0) are taken over by design (ADR 0037); the parity difference 44 | 43 is a used-up layer.

## 1.86.4

Projectlijsten deel 2 (Melding: TAK-0044): shoppagina's `/account/projectlijsten/`, `/account/projectlijsten/<id>/` en acties winkelwagen/verwijderen, formulier `winkelwagen/projectlijst/`; logica in `storefront-project-lists.js` en `storefront-project-list-pages.js`, bedraden in `storefront.js` en `server.js`; praat met `/api/shop/account/project-lists`.

## 1.86.3

- Takeover (TAK-0098): `LegacyMenuCategories` matches an old webshop menu slug to an article category on the slug of its name, else on the name of the old menu node (published, else draft, else the default tree in `ContentDefaults`).
- Business discounts and delivery rules per category are taken over by `artikelen:import-oud --auto` after the categories exist (`categoryRulesImport`); the settings step runs before the articles and found no categories. Unmatched slugs are reported.
- Price factors per category: a run that skipped categories retries only the category factors once (`categories_retried_at`), filling only empty factors.

## 1.86.2

- Melding: TAK-0122. `POST /api/portal/requests` geeft de melding opnieuw gelezen terug (`reply`/`handled_by_name` waren `null` en braken het schema in de SPA, waarna de foto's niet volgden). `PortalMeldingForm` onthoudt de gemaakte melding en het aantal verstuurde foto's: opnieuw proberen maakt geen tweede melding.
- `.pt-page` één kolom `minmax(0, 1fr)`: een brede tabel scrolt in zijn eigen vak; vinkje en link "Alle plannen" 24 px (WCAG doelgrootte). Samenvoegen: tabel in een eigen scrollvak.
- e2e-mock: de klant heeft tweestapsverificatie aan, zodat de schermcontrole echt Mijn portaal meet (daarvoor kwam de test op de 2FA-pagina uit).

## 1.86.1

- Melding: TAK-0121. `PlanStore::find` en `PlanView::list` tellen naast `owner_id` ook plannen van de klantkaart van het account (`customer_id` via `customers.user_id`, niet geanonimiseerd); verwijderen door de eigenaar volgt dezelfde regel (`PlanStore::isOwner`). Een andere klant krijgt nog steeds 404.

## 1.86.0

- Melding: TAK-0120. `GET /api/shop/catalogue` geeft `payments.online` (aan in Beheer > Webshop > Betalen, Mollie-sleutel en webadres van de winkel); de Node-winkel las die sleutel al en bood zonder alleen "op rekening" en geen gastbestelling.

## 1.85.9

New background round for "Past bij" links (migration 0619, `related_looked_up_at`), ceiling `relatedAiDailyItems`. Melding: TAK-0106.

## 1.85.8

Migration 0620 `archived_at` on invoices and web_orders; kinds `facturen` and `webshopbestellingen` in ArchiveKind (no purge); invoice and order lists skip archived rows; the legacy importers keep `archived_at`. Melding: TAK-0125.

## 1.85.7

Placing a sign-up or saving a customer's price group sets `customers.wholesale` from the group (name starts with Groothandel; an unchanged group leaves a hand-set mark). Melding: TAK-0123.

## 1.85.6

- Melding: TAK-0124. Het oude webhookadres `/app/api/public/invoice-payment/{id}/webhook` gaat via nginx naar Laravel (`invoices.payments.webhook-old`, zelfde controller). Een betaling zonder rij in `invoice_payments` wordt overgenomen als Mollie zelf bevestigt dat hij bij die factuur hoort (metadata, bedrag > 0, definitieve factuur).
- Nieuwe ronde `facturen-betalingen-afstemmen` (elk uur, 7 dagen terug): open pogingen en onbekende betalingen van onze facturen worden bij Mollie nagevraagd (`InvoicePaymentGateway::since`, alleen pagina's op api.mollie.com); idempotent, audit `factuurbetalingen_afgestemd` met aantallen.
- Mollie-betaling voor een factuur vraagt `locale: nl_NL`, zoals de oude app.
- Rooktest controleert dat het oude webhookadres Laravel bereikt.

## 1.85.5

Zoekwoorden deel 2 (Melding: TAK-0039): `GET /api/webshop/keyword-lists` (voorvertoning) en `POST /api/webshop/keyword-lists {ids}` (verplaatsen), recht `voorraad`; scherm `KeywordListsCard`; `KeywordLists` herberekent per gekozen artikel uit de database.

## 1.85.4

Projectlijsten deel 1 (Melding: TAK-0044): migration 0618 `shop_project_lists` en `shop_project_list_lines`; `GET|POST /api/shop/account/project-lists`, `GET|PUT|DELETE /api/shop/account/project-lists/{list}`, `POST …/{list}/copy` (alleen zakelijke klant met shopsessie, prijzen altijd actueel).

## 1.85.3

`McpLookups::quoteStatus|recentQuotes`, `StatusTool` soort offerte, `CustomerDetailsTool` recenteOffertes, `ArticleCatalogue::unpriced` in `ExcelReportTool::stockList` (Melding: TAK-0108).

## 1.85.2

`ExportLocationsController` bouwt de bladen Locaties en Klantdossiers; `ArtikelenOmzettenView` exporteert de regels via `loadExcel` (Melding: TAK-0112).

## 1.85.1

New table `article_cost_history` (migration 0618) written by the article form, receipts, counts, bulk changes and imports; the price history of an article shows it. Melding: TAK-0118.

## 1.85.0

`GET /api/customers/{customer}` geeft `quotes`, `work_orders` en `invoices` per recht (`CustomerCard::documents`); blok `CustomerDocumentsCard.vue` (Melding: TAK-0104).

## 1.84.9

`DELETE /api/workorders/{id}` answers 409 `confirm_required` when hours or material are booked and `?confirm=<number>` does not match; the work order screen asks for the number. Melding: TAK-0115.

## 1.84.8

`SupplierDirectory::contact` geeft adres, postcode en plaats; `PurchaseOrderPdf` tekent ze onder de naam en gebruikt `supplier_sku` tussen haakjes (Melding: TAK-0107).

## 1.84.7

`StoreSubItemRequest::proposedCode` stelt `<groepscode>-<waarden>` voor als er geen code is getypt; een uitgegeven code verandert nooit (Melding: TAK-0119).

## 1.84.6

Quote and invoice send return 409 `mail_not_configured` when no mail server is set up; auto-send of invoices skips silently. Melding: TAK-0114.

## 1.84.5

FactuurView: `previewTimer` declared before the immediate route watch (ReferenceError on client-side navigation to /facturen/nieuw). Melding: TAK-0117.

## 1.84.4

`ShowStockArticleController` selecteert `article_id` en `updated_at` van reserveringen; `UpdateVismaSettingsController` leest `articles` via `$request->array()` (Melding: TAK-0109).

## 1.84.3

`GET /api/workorders/{id}/stock` geeft ook `not_in_stock` en `choose_sub_item` (`WorkOrderStock::unreserved`); blok Voorraad in `WerkorderView.vue` (Melding: TAK-0105).

## 1.84.2

Orderpick status (Melding: TAK-0042, deel 1): migration 0617 `web_orders.picking_started_at|picking_started_by|picked_at`; `POST /api/orderpick/orders/{order}/picking/{start|cancel|finish}` (recht `orderpick`), `OrderSource::setPicking|hasOpenSupplement`, lock in `OrderEditor` and shop order response; component `OrderpickPickingBar`.

## 1.84.1

Kolommen en bladen van `ExportProposalController`, `ExportOrdersController` (inkoop en webshop) en `ExportCustomersController`, header-test per export (Melding: TAK-0112, deel 2). Nog open: Klantdossiers/Locaties (Klantaccount, Laatste activiteit, tweede blad) en Bestaande omzetten.

## 1.84.0

Taak `zonder-leverancier` in `OpenTasks`, filter `show=zonder-leverancier` op `GET /api/stock` en de export, Voorraad leest `?show=` (Melding: TAK-0100).

## 1.83.9

`Customer::account` laadt `phone`, `two_factor_confirmed_at` en `created_at`; test met strikte modellen (Melding: TAK-0102).

## 1.83.8

Kaart `ArticleDelivery` op het artikelscherm met `GET|PUT /api/articles/{id}/delivery` (Melding: TAK-0101).

## 1.83.7

`QuoteSender::send` vervangt de tijdelijke tekst `QuoteSender::LINK_PLACEHOLDER` uit het concept door de echte link (Melding: TAK-0110).

## 1.83.6

`GET /api/stock/export` (`ExportStockController`) en blad `Afstelling koppen` in `ExportWorkOrderController` (Melding: TAK-0112, deel 1). Nog open: Bestelvoorstel/Inkooporders/Webshop-orders/Klanten/Klantdossiers/Bestaande omzetten.

## 1.83.5

Kolom Pakbon in het blok Zendingen van `BestellingView` via `downloadPackingSlip` (Melding: TAK-0113). De pakbon van de hele bestelling bestond al (Pakbon maken).

## 1.83.4

`MollieGateway` en `MollieInvoiceGateway` lezen naast `metadata.order_id` / `invoice_id` ook `orderId` / `invoiceId` van de oude app (Melding: TAK-0111). Idempotency-Key, locale en refund-metadata niet aangepast.

## 1.83.3

Prijsafspraken deel 5 (Melding: TAK-0043, ADR 0150): `GET /api/price-agreements/sign-ups`, `POST /api/price-agreements/sign-ups/{customer}` (recht `beheer`); event `BusinessRequested` bij registratie of aanvraag met btw-nummer, listener `PlaceSignUpByVat` (slaat alleen de VIES-uitslag op); scherm `NieuweAanmeldingenView`.

## 1.83.2

TAK-0098 (deel 1): `tellingen:import-oud --auto` (stap `tellingen` in de overname, setting `stockCountImport`) neemt `stock_counts`, `stock_count_lines` en `stock_count_entries` over met dezelfde id's; herhaalbaar, een tweede lopende telling of een tweede jaartelling van hetzelfde jaar wordt overgeslagen. De inkoopimport neemt voortaan ook de fabrikantsnaam en de notitie van een orderregel mee (alleen bij een nieuwe inkoopimport; bestaande regels worden niet aangepast). Nog open in TAK-0098: inkooporder-documenten, planhistorie, AI-gebruik, eigen eenheden, auditlog, een laag, zakelijke kortingen en prijsfactor per categorie.

## 1.83.1

Prijsafspraken deel 4 (Melding: TAK-0043, ADR 0150): `ShopPricer` rekent zakelijke klanten met klantkaart via `CustomerPriceRules`; `GET /api/quotes/articles?customer_id=` geeft de klantprijs (`CustomerPrices`); artikelveld `no_customer_discount`; migratie 0551 zet categoriekortingen en vaste groothandelskortingen om naar prijsgroepen.

## 1.83.0

Prijsafspraken deel 3 (Melding: TAK-0043, ADR 0150): API `GET|PUT /api/customers/{customer}/price-agreements` en `POST /api/customers/{customer}/price-check` (recht `beheer`, alleen zakelijke klanten); blok `CustomerPriceAgreementsCard` op `KlantView` met afsprakenregels en controletabel.

## 1.82.9

TAK-0088: `ShipTracking` (uurlijks commando `inkoop:schepen-volgen`), `WebSocketAisFeed`, migratie 0616 (AIS-kolommen op etappes en zendingen), `ais_eta_on` in `ShipmentSchedule`, instellingen `aisStream`, host `stream.aisstream.io` in de uitgang.

## 1.82.8

TAK-0095: `POST /api/shop/orders` accepteert `vat_number`; `VatShift::typed` controleert het bij VIES (ongeldig formaat = ongeldig zonder VIES-vraag, storing = onbereikbaar) en `OrderPlacer` bewaart nummer + `vat_check` op de bestelling. Gasten blijven particulier: hun `vat_number` wordt genegeerd. De Node-shop (`storefront-vat-evidence.js`) stuurt het ingevulde nummer van een ingelogde particuliere klant mee.

## 1.82.7

Prijsafspraken deel 2 (Melding: TAK-0043, ADR 0150): migratie 0550 maakt de standaardgroepen; API `GET /api/price-agreements`, `PUT /api/price-agreements/rules`, `POST|PATCH|DELETE /api/price-agreements/groups` (recht `beheer`, verwijderen met `move_to` als de groep klanten heeft); scherm `PrijsafsprakenView` met matrix, overerving grijs, korting en opslag in een eigen kleur.

## 1.82.6

TAK-0096: `GET /api/stock/count-sheet` kent `supplier`, `brand` en `only_with_stock`; `CountSheet` leest ook de kop "Inkoopprijs per eenheid (excl. btw)"; de preview van `POST /api/stock/count-import` geeft `value_difference_cents` per regel en `totals`; `errors_file=1` geeft de foutregels als xlsx. De bestaande tellijst-indeling blijft (de 24-koloms voorraadexport is niet uitgebreid).

## 1.82.5

TAK-0099: `InvoicePdf` zet Debiteurnummer en Werkorder (NL en EN) in het gegevensblok; `CompanyProfile` valt terug op de website `aquatechservice.nl` als er geen bedrijfsprofiel is opgeslagen (geldt ook voor inkooporder-, telstaat- en telformulier-PDF).

## 1.82.4

Prijsafspraken deel 1 (Melding: TAK-0043, ADR 0150): tabellen `price_groups`, `price_group_rules`, `customer_price_agreements`, kolommen `customers.price_group_id` en `articles.no_customer_discount` (migratie 0549), en de prijsregel `PriceAgreements\CustomerPriceRules` (klant+artikel > klant+categorie > zakelijke prijs > prijsgroep+categorie > normaal; opslag zonder actie of staffel). Nog nergens in gebruik.

## 1.82.3

TAK-0093: `DirectReceiptController` (leveranciers, artikel op scan, boeken via `PurchaseOrders::createReceived`), scherm `OrderpickReceiveDirectView`, `FreightInvoices::linesForSource` en `freight_cents`/`cost_incl_freight_cents` per regel in `OrderData::detail`.

## 1.82.2

TAK-0041 deel 3: formulier "Bestelling wijzigen" op de bestelpagina (`storefront-order-pages.js`, `POST /bestelling/:id/wijzigen`) naar de webshop-API `POST /api/shop/account/orders/:id/changes`. Vaste foutmeldingen, geen prijs van de klant.

## 1.82.1

TAK-0092: `article_cost_changes` (migratie 0615) + uurlijkse ronde, `cost_effective_on` op de bulk-prijzen, `GET /api/articles/ids` met gedeelde `ArticleListFilter`.

## 1.82.0

- Mail-logo via publiek adres `/api/mail-logo/{hash}.png` in plaats van base64 in de HTML.
- Uitnodigingsmail (SetPasswordMail) met uitnodiger, bedrijfsnaam, uitleg en link als tekst.

## 1.81.9

TAK-0071: `GET /api/webshop/returns/export` (status filter, max 5000 retouren) en `GET /api/admin/backups/restore-test/export` (404 zolang de test nooit draaide), beide rechts `beheer`. De export van het prijsfactor-overzicht bestond al (`GET /api/articles/price-overview/export`). De hersteltest bewaart één run (geen historie), dus de export bevat alleen de laatste run.

## 1.81.8

TAK-0094: `BackorderSupplierOrders` in `WebshopBackordersView`, gebruikt `GET /api/purchasing/customer-orders`.

## 1.81.7

TAK-0073: `GET /api/suppliers/vat-lookup?vat_number=` (recht `voorraad`, eigen limiet leveranciers-vies) zoekt een btw-nummer op zonder iets op te slaan; `VatCheckResult` en de klanten-lookup geven nu ook het VIES-adres. Op een opgeslagen, ongewijzigd nummer blijft de knop het resultaat bewaren. De herhaalde VIES-controle op een webbestelling bestond al; de bulkprijswijziging valt onder TAK-0051.

## 1.81.6

`BusinessDecisionMail` gebruikt `MailTexts::resolve` (sjablonen `business_approved|rejected`), `MailTemplateCatalog` uitgebreid, link-sectie in `MailTemplatesPanel`.

## 1.81.5

- Servertaak 0002 (`resolve`): een mislukte `cosign verify` op de kanaal-tag wordt tot 3 keer geprobeerd (wachttijd `HUB_SIGN_RETRY_DELAY`, standaard 20 s) voordat de run stopt met "handtekening … niet bevestigd". Vangt tijdelijke fouten van Rekor/TUF/registry en het korte venster waarin `images.yml` de tag `master` al had gepusht maar nog niet ondertekend. Test in `ops/servertaken/tests/0002.test.sh`.

## 1.81.4

TAK-0056: `POST /api/orderpick/orders/{order}/pick` accepteert optioneel `tracking_code`, die op de zending wordt gezet. De verzendmail toont een volgcode voor elke vervoerder (zonder link buiten DPD). Het bestaande verzenden per regel, de volgcode achteraf en de annulering blijven; geen vrije statuswijziging (voorraad en reserveringen blijven zo kloppen).

## 1.81.3

Instelling `mailTemplates` (alleen gewijzigde sjablonen), `MailTexts::resolve` in de tekstklassen, `MailTemplateCatalog`, routes `/api/admin/mail-templates`.

## 1.81.2

TAK-0068: `FreightInvoices::book` vergrendelt eerst de ontvangstlagen (vaste volgorde) en telt daarna pas de facturen per laag op, zodat twee gelijktijdige vrachtfacturen geen update verliezen. Een dubbel factuurnummer dat langs de controle glipt (unieke index) geeft 409 `duplicate_invoice` in plaats van 500. Tests toegevoegd.

## 1.81.1

TAK-0070: knop Pakbon maken in `BestellingView` (zelfde `POST /api/orderpick/packing-slips` als Te picken, dus dezelfde dropshipping-regel). Bulk-PDF van een selectie bestond al in Te picken.

## 1.81.0

`InviteUserController` zet `must_change_password` (TAK-0066 gap): een beheerder-reset forceert een nieuw wachtwoord. Test toegevoegd.

## 1.80.9

Melding: TAK-0066. API: `LoginDelay` (stijgende wachttijd per account+bezoeker en per bezoeker na 5 resp. 20 mislukte pogingen, 60 s oplopend tot 15 min; IPv6 per /64), middleware `DelayFailedLogins` op de inlogroute (429 `login_delayed`, `Retry-After`), `RecordLoginDelay` telt `Failed` en wist het account bij een geslaagde login. De limiters `login`, `fortify` en `two-factor` gebruiken dezelfde bezoeker. `RequirePasswordChange` (api-groep, vóór de 2FA-poort): 403 `password_change_required` voor een gebruiker met `must_change_password`, behalve `account.me`, `status` en het thema; `UpdateUserPassword` wist de vlag. De SPA toont de melding van die 403; een aparte omleiding past niet in het hoofdbundelbudget.

## 1.80.8

Melding: TAK-0065. Migratie 0611 `supplier_price_history` (alleen een nieuwe tabel). `PriceListImport::commit` schrijft elke doorgevoerde prijs naar de geschiedenis (bron `prijslijst` of `handmatig`); `enterPrice` voert een getypte prijs direct door of zet hem klaar in `supplier_price_changes` (zonder prijslijst). Routes `POST /api/purchasing/articles/{article}/prices` en `GET …/price-history` (recht `voorraad`). Frontend: kaart `ArticlePriceHistory` op het artikel. Prijzen van vóór deze wijziging staan niet in de geschiedenis.

## 1.80.7

Filterselects in `.art-filters` krijgen `max-width: 100%` en mogen krimpen; e2e-test `art-filters.spec.ts`.

## 1.80.6

Melding: TAK-0064. Storefront (Node): het formulier *Zakelijk account aanvragen* op Mijn account heeft een verborgen veld `opened` (`formStamp`) en `api-shop-accounts.js` `requestBusiness` stuurt `website` (leeg) en `form_ms` mee. API: `BusinessRequestController` roept `SpamGuard` aan (actie `business_request`, invultijd verplicht, captcha niet verplicht); `UpdateCustomerController` mailt de klant via `BusinessDecisionNotice`/`BusinessDecisionMail` als een beheerder een openstaande aanvraag goedkeurt of afwijst (alleen bij een open aanvraag en met mailinstellingen). De mail naar het bedrijf bij een aanvraag bestond al (`BusinessRequestNotice`).

## 1.80.5

Melding: TAK-0063. Storefront (Node): `form-fill.js` (`formStamp`, `fillMsOf`) zet een verborgen veld `opened` in de formulieren Registreren, Planner-aanmelding, Wachtwoord vergeten en Afrekenen; `api-shop-accounts.js` en `api-web-orders.js` sturen `website` (leeg) en `form_ms` mee. De captcha controleert de shop zelf (een token kan maar één keer worden gecontroleerd) en wordt niet doorgestuurd. API: `SpamGuard::check(…, $required, $captchaRequired)`; register, forgot-password en gastbestelling zijn `required` (invultijd verplicht), zonder captchatoken verplicht.

## 1.80.4

Webshop (Melding: TAK-0087): `api-web-orders.js` neemt het blok `fulfilment` van de bestelling en `backordersForUser` (`shop/customers/{id}/backorders`) over; `storefront-order-pages.js` toont het blok Openstaande backorders in de bestelhistorie en het blok Levering op de bestelpagina. Een fout bij het ophalen van de backorders laat de historie gewoon laden. Factuur- en pakbondownloads per bestelling volgen later.

## 1.80.3

- Migratie 0490: `web_orders.source` (default `webshop`, bestaande bestellingen uit een offerte krijgen `offerte`). `GET /api/webshop/orders` en de Excel-export kennen `source`; zoeken (`q`) zoekt ook op het offertenummer. Melding: TAK-0040 (deel 1; handmatig bestelling invoeren, VO-nummering, automatisch aanmaken bij online akkoord en gecombineerde mail volgen).

## 1.80.2

Melding: terugval na de omzetting. De shop kende alleen de eigen shopsessie, niet de app-sessie van Laravel. Nieuw: `GET /api/shop/staff` (shopsleutel + sessiecookie van de app, geeft alleen `{ staff }`); de Node-shop vraagt dit alleen als de cookie `XSRF-TOKEN` van de app aanwezig is, stuurt de eigen shopcookies niet mee en onthoudt het antwoord 30 s (`accounts.appStaff`). De legacy-import van verpakkingen kapt codes niet meer af op 10 tekens (migratie 0168 maakte 40 mogelijk). Tests: `shop-api-mode`, `ShopAccountsTest`, `LegacyArticleImportTest`.

## 1.80.1

- Migratie 0607: `shop_article_terms.keywords` (nullable, 500 tekens). Veld in `ArticleShopTerms.vue`, opslag via de terms-route, en `CatalogueFeed` voegt de zoekwoorden van artikel en artikelgroep toe aan `aliases`, zodat de bestaande zoekfunctie ze meeneemt. Melding: TAK-0039 (deel 1; AI-concept, migratie van bestaande meta-omschrijvingen en Excel volgen).

## 1.80.0

Een bestelling op rekening die volledig is verzonden, krijgt een controle: de facturen per levering samen moeten gelijk zijn aan het besteltotaal. Bij een verschil komt er een waarschuwing in het log (`WebOrderInvoicer::checkSum`); er wordt niets automatisch aangepast. Melding: TAK-0045.

## 1.79.9

SPA: Zod `z.uuid()` is strict (RFC-versie- en variantbits) en weigerde ids die migratie 97 van de oude app als `md5(...)::uuid` maakte: de response gaf "De server gaf een onverwacht antwoord". Alle API-schema's gebruiken nu `z.guid()` (8-4-4-4-12 hex). Test in `stock.spec.ts`. Melding: voorraad laadt niet.

Mail: met MAIL_MAILER=log winnen de Microsoft Graph-gegevens van de organisatie nu (config mail.settings_win; de testomgeving zet MAIL_SETTINGS_WIN=0). Beheer > Koppelingen > Microsoft 365 waarschuwt als mail alleen naar het logboek gaat.

## 1.79.8

SPA API client: a 502/503/504, a connection failure or an HTML page instead of JSON is the update gap. GET requests retry with backoff (about two minutes) while `UpdateNotice` shows a banner; writes are never repeated and fail with a Dutch update message (input stays). `/up` is polled to hide the banner. Melding: update zichtbaar maken.

## 1.79.7

`UiDialog` (frontend/) negeert Escape (`cancel` wordt geblokkeerd) en backdrop-kliks, ook een tekstselectie die op de backdrop eindigt. Alleen de eigen knoppen sluiten het venster. Test in `UiDialog.spec.ts`.

## 1.79.6

Frontend: de controle van oude `?id=`-links in de router is een eigen chunk en de `warm`-regels in `screens.ts` gebruiken één helper, zodat de hoofdbundel weer onder de budgetgrens van 50 KB valt.

## 1.79.5

Nieuwe stack: KpiCatalog `winst` en `marge` (recht nacalculatie): SalesReport (FIFO) plus WorkOrderCosting per werkorder met factuur in de periode (max. 100); eenheid `percent` in `kpis.ts`.

## 1.79.4

Nieuwe stack: `.dash` zonder max-width, `crumbsFor('/')` geeft de stap "Overzicht"; e2e-test bewaakt de breedte.

## 1.79.3

Nieuwe stack: `KleurenView.vue` met kleurvlak + hex-veld per kleur en live voorbeeld; `.crumbs` in `app-shell.css` toont op smal scherm alleen de laatste stap.

## 1.79.2

Nieuwe stack: `FactuurView.vue` zet de acties van een definitieve factuur in de paginakop, de status-pill en meta-regel in één rij, een statusregel en hint in de Betaling-kaart en een smalle, rechts uitgelijnde Totaal-kaart.

## 1.79.1

Nieuwe stack: taak `nog-niet-gefactureerd` in `OpenTasks` (leveringen ouder dan 30 dagen zonder definitieve factuur, per levering of voor de hele bestelling; recht `facturen`).

## 1.79.0

Nieuwe route `/beheer/plannen` (`beheer-plans`) in het Beheer-chunk, zelfde `PlannenView`; menu-item Plannen wijst daarheen. De terug-knoppen op detailschermen (artikel, factuur, offerte, werkorder, bestelling, retour, inkooporder, zending, klant, klantdossier e.a.) zijn verwijderd.

## 1.78.9

Nieuwe stack: kruimelpad in `AppHeader` (`src/breadcrumbs.ts`, afgeleid van de zijbalk en het Beheer-menu; detailschermen noemen het record via `useRecordLabel`) en `ArticlePackagings` onder het tweekolomsraster van `ArtikelView`.

## 1.78.8

Melding: TAK-0045. Migration 0113 adds `customers.auto_invoice` (default true). `WebOrderInvoicer` only finalizes (and so mails) when the setting and the customer flag are both on; otherwise a concept stays. Exposed on the customer card and its update request (optional field).

## 1.78.7

- Nieuwe stack: automatische Graph-inrichting overgenomen uit de oude app (`hub/backend/src/platform/mail-graph-setup.js`): `POST /api/admin/mail/graph-setup`, `POST …/{id}/poll`, `DELETE …/{id}` (recht `beheer`, limieten 10/uur en 30/min). Device code flow met de openbare client "Microsoft Graph Command Line Tools"; maakt app "AquaTech Hub mail" (tag `aquatech-hub-mail`, een app met dezelfde naam zonder tag wordt niet aangeraakt), app-identiteit, Mail.Send (toepassing) en een clientgeheim van 12 maanden. Sessie versleuteld in de cache (max. 15 min), gebonden aan organisatie en gebruiker; het geheim gaat alleen versleuteld in de instellingen, nooit naar de browser. Audit `mail.graph_setup_done`.
- Frontend: schermen Beheer > Koppelingen > Microsoft 365 (mail) en AI-sleutel; Instellingen toont die velden niet meer. Gedeeld formulier `SettingsForm.vue`. Verwijzingen "Beheer > Instellingen > AI/E-mail" bijgewerkt.

## 1.78.6

Frontend: `ModulesView` rebuilt as category sections with a card grid, switches, search/filter bar, per-category "Alles aan/uit" and the fixed "Altijd aan" list (same API). `RollenView`: column headers wrap only between words, duplicate intro sentence removed.

## 1.78.5

Frontend: `UiCard` body is a flex column with a 12 px gap; global `input[type=file]::file-selector-button` style in main.css; invoice tabs share `INVOICE_TITLE`/`INVOICE_SUBTITLE` header above `SalesTabs`; the Facturen nav item covers `/facturen/*` so the top bar title shows on every tab.

## 1.78.4

Hele rij klikbaar (UiTable `rowTo`) op 13 lijsten; eenmalige herlaad bij een verouderd schermbestand (`router/chunk-reload.ts`).

## 1.78.3

Webshop `/contact/` optie C (TAK-0032): `contactPage()` tekent `.contact-tiles` en onderwerp-chips (radio + label, zonder script) in plaats van de navy balk en keuzelijst; zelfde veldnamen en onderwerpsleutels. Vangrail `frozen-domain` kent een `*`-uitzondering en laat de storefront-bestanden toe.

## 1.78.2

Servertaak `029-nieuwe-app-updaten-herstellen` in de lijst servertaken (`hub/backend/src/platform/host-tasks.js`, de enige toegestane wijziging in de bevroren oude app): zet het updaten vanuit de nieuwe app (knoppen op Beheer > Systeem > Updates) opnieuw in voor elke bestaande stack en toont een diagnose. Geen effect op de oude app.

## 1.78.1

Rooktests (`tests/smoke/rooktests.spec.js`) gebruiken de selectors van de Vue-inlogpagina (`#email`, `#password`, knop *Inloggen*) en het dashboard (`.dash h1`) in plaats van die van de oude app. `SMOKE_ORG` vervalt (de nieuwe login heeft geen organisatiecode).

## 1.78.0

Nieuwe stack: tabel `release_notes` (migratie 0072) gevuld uit `hub/frontend/nieuws/releases.js` via `nieuws:versies-bijwerken` (elk uur door de scheduler), `news_reads.seen_release` (migratie 0073), `GET /api/news` geeft `releases` en `seen_release`, het aantal ongelezen in `/api/me` telt nieuwe versies mee. `import:nieuws --auto` neemt berichten en bezoeken (ook `seenRelease`) bij de eerste start over. Mijn profiel toont het versienummer uit het logboek met de build erachter.

## 1.77.9

- Servertaak `027-overstap-nieuwe-app`: maakt de stack `hub-prod` naast de oude app op de bestaande PostgreSQL (`DB_MODE=bestaand`, `DB_HOST=aquatech-postgres`, databasenetwerk en tunnelnetwerk zelf gedetecteerd, `IMAGE_CHANNEL=master`) en draait daarna `ops/servertaken/0004-overstap.sh hub-prod`. De oude app blijft als terugval.
- `0004-overstap.sh` zet na de overstap `hub-prod-bijwerken.timer` aan (0002 elk kwartier, zoals de oude app zichzelf bijwerkt); `--terugval` zet hem uit. Taak 027 draait daarna `0005 hub-prod --installeren`.

## 1.77.8

Servertaak 028 (`hosttask_028_nieuwe_app_updaten_vanuit_de_app` in `deploy/apps01/pve/servertaken.sh`, `HOST_TASKS` in `host-tasks.js`) richt `ops/servertaken/0006-updaten-vanuit-de-app.sh` in voor de nieuwe stack. De oude app verandert verder niet.

## 1.77.7

UiTable: column option `sortKey` (row field) and `sortValue(row)` for slot-filled columns; an unsorted column without any value in the rows gets no sort button. `sortKey` set on slot columns of 19 uncontrolled lists. Melding: TAK-0047.

## 1.77.6

UiTable: every labelled column sorts by default (`sortable: false` opts out; unlabeled columns and `head-<key>` slots never sort). Without `v-model:sort` the table sorts the given rows itself (nl locale, numeric text, nl dates, money/percentages, empty last); with `v-model:sort` the screen still sorts and only `sortable: true` columns get a button. Melding: TAK-0047.

## 1.77.5

Melding: TAK-0046. Shop API: `GET /api/shop/orders/{order}` krijgt `fulfilment` (per regel ordered/delivered/backorder/status/expected_on, zendingen met track & trace). De lijst `…/customers/{id}/orders` en `/api/shop/account/orders` krijgen `has_backorder` per bestelling. Nieuw: `GET /api/shop/customers/{id}/backorders` en `GET /api/shop/account/backorders` (open backorderregels over alle eigen bestellingen). Verwachte datum uit `IncomingDeliveries`.

## 1.77.4

- Servertaak 0002 start de nieuwe app alleen met images die door `nieuw-images.yml` op master met cosign zijn ondertekend (zelfde regel als de oude app, B-03): cosign zet de kanaal-tag om naar een gecontroleerde digest, alleen die digest wordt gepulld. Zonder geldige handtekening of zonder cosign verandert er niets. Noodschakelaar `IMAGE_SIGNATURE=off` in de `.env` van de stack.

## 1.77.3

- `spa-routes.conf`: alle overige SPA-schermen (`/app/`, `/app/login`, werkorders, planning, afspraak, portaal, meldingen, klantdossiers, orderpick, bestellingen, retouren, zendingen, inkoop, profiel, eerste-start, Beheer-subpagina's, artikelen samenvoegen/omzetten/backorders). `/app/beheer/` zelf, `/app/api/` en de webshop blijven bij de oude app.
- nginx: `/app/mcp`, `/app/oauth/(register|authorize|token|revoke)` en `/.well-known/oauth-*` naar Laravel via `$laravel_uri` (`REQUEST_URI`); doorsturen van `/app/artikelen/`, `/app/klantdossier/`, `/app/webshop-bestellingen/`; `/app/sw.js` ruimt de oude service worker op.
- SPA: oude links `<module>/?id=<uuid>` gaan naar `/<module>/<uuid>` (`router/legacy-links.ts`).
- Rooktest uitgebreid.

## 1.77.2

- `UiTable` (nieuwe app): onder 700 px is de eerste kolom `position: sticky` met schaduwrand; staat er een selectievakje in de eerste kolom, dan blijft de tweede kolom staan. Zelfde regel als `.tablewrap` in `hub/frontend/shared/brand.css`.

## 1.77.1

- Servertaak 0003 (proefomgeving verversen) maskeert in het foutlog nu ook `Basic`-inloggegevens, gequote waarden met spaties (`password = "a b c"`, ook enkele quotes) en wachtwoorden in adressen tot de laatste `@`.
- `readFailureLog` (platform/proefomgeving.js) opent het foutlog met `O_NONBLOCK`: een FIFO op die plek laat de server niet meer wachten en wordt geweigerd.
- Test dat elke geheime instelling (`type: 'secret'` in settings.js) uit de proefkopie gewist wordt, of bewust blijft (AI-sleutel, Graph-geheim).

## 1.77.0

Melding: TAK-0038, nieuwe stack. Migratie 0171: `article_suppliers.lead_days_min` (ondergrens; leeg = gelijk aan `lead_days`, dat de bovengrens blijft, dus berekeningen gebruiken het maximum). De API geeft en neemt `lead_days_min` en `lead_days`; een bereik met een ondergrens boven de bovengrens of zonder bovengrens geeft 422. Het veld in het leveranciersblok is een tekstveld ("50-60" of "50"). De import uit de oude database neemt `lead_days_min` mee als de kolom bestaat.

## 1.76.9

Melding: TAK-0038. Migratie 126: `item_suppliers.lead_days_min` (ondergrens; leeg = gelijk aan `lead_days`). `lead_days` blijft de bovengrens, dus alle berekeningen (levertijd in de webshop) gebruiken het maximum. `sanitizeItemSuppliers` leest een getal of een bereik (`parseLeadRange`); het veld in het leveranciersblok is een tekstveld dat "50-60" toont. Prijslijst-import zet min en max gelijk.

## 1.76.8

`UiCard` krijgt de prop `start-open`; het blok Basis in `ArtikelView.vue` gebruikt die (Melding: TAK-0037). Het formulier Nieuw artikel is een dialoog en was al open.

## 1.76.7

TAK-0033 deel 2: Vue-schermen voor zendingen (lijst en formulier), blok Zendingen op de inkooporder, menu-item Inkoop > Zendingen en API-client `api/shipments.ts`.

## 1.76.6

Backend van TAK-0033 deel 1: tabellen `shipments` en `shipment_orders` (migratie 0279), `ShipmentSchedule` (berekende datums, handmatige datum wint), routes onder `/api/purchasing/shipments` en `/api/purchasing/orders/{order}/shipments`.

## 1.76.5

Modules-schakelaars worden op de server afgedwongen via één lijst (`Settings\ModuleRoutes`, middleware `EnforceModuleRoutes`); menu en schermroutes volgen de module. Test bewaakt dat elke ingelogde route een recht heeft (`RouteRightsTest`).
Bewaartermijnen (AVG): dagelijkse ronde `Audit\Retention`, databasefunctie `audit_log_apply_retention` (auditlog blijft verder alleen-toevoegen), `model:prune` en `auth:clear-resets invitations` ingepland.
Foutopsporing (`debugMode`, middleware `Logboek\AddDebugDetails`), uurlimiet `aiHourlyPerIp` bij plan herkennen, webshop-schakelaars planner/Analytics/Clarity als `features` in `GET /api/shop/content`.

## 1.76.4

- De afhandelmail van een retour gaat niet meer direct na het afronden, maar uit `CreditCompletedWebReturn` nadat de creditnota is gemaakt (of niet nodig is); zo staat het nummer erin. Lukt crediteren na alle pogingen niet, dan gaat de mail toch (`failed`), zonder nummer.
- Test: `WebReturnCreditTest` (mail met creditnotanummer; zonder definitieve factuur "Je ontvangt de creditnota van ons").

## 1.76.3

- Migratie `0528`: `web_orders.eta` (jsonb, nullable) met `{text, min, max, day_type}`, zoals oud `data.shipping.eta`.
- `POST /api/shop/orders` neemt `eta` aan (tekst ≤ 40, dagen 0-365 of null, `max ≥ min`, `calendar|working`); `OrderData::full` geeft `eta` terug. De shop (`api-web-orders.js`) stuurt de levertijd van de gekozen verzendoptie mee en zet `eta` weer om naar `shipping.eta` voor de bestelpagina.
- `OrderConfirmationText::etaSentence` = oud `DeliveryTimes.etaSentence`: `{levertijd}` in de bevestiging en "Aan de klant doorgegeven: …" in de melding aan het bedrijf.
- `webshop:import-oud` neemt `data.shipping.eta` over.
- Gouden test `bestelmail.json` opnieuw gemaakt met levertijden (80 gevallen).

## 1.76.2

CI: in `claude-review.yml` komt de checkout van `basis/` (cache-script) na de volledige checkout, die de map eerder opruimde waardoor de review-cache nooit een sleutel kreeg.

## 1.76.1

- Mislukte artikelen krijgen een opzoekmarkering; het starten van een ronde is vergrendeld.

## 1.76.0

- Achtergrondtaak voor het opzoeken van kenmerken (max. 500 artikelen per run, stopt bij limiet of fout); kolom `specs_looked_up_at` op artikelen.

## 1.75.9

- `StockAlertText`, `OrderPaymentReminderText`, `AccountMailText` (nieuw): onderwerp en alinea's van de mailtypes `weer_op_voorraad`, `betalingsherinnering`/`betalingsherinnering_mislukt` en `account_bevestigen`/`account_wachtwoord`/`account_uitnodiging`, woord voor woord als oud `web-orders-mail.js` en `shop-accounts.js`.
- `OrderPaymentReminderMail`: tekst uit `OrderPaymentReminderText` (veilige naam, bedrag, reservering tot "13 december 2026 om 21:05" in Amsterdamse tijd, na vrijgeven "zolang de voorraad strekt", mislukte betaling eigen aanhef), reply-to bedrijfsadres. Een online bestelling is afrekenbaar tot plaatsen + bewaartijd, zoals oud `reservedUntilOf`.
- `AccountMail` heeft soort `invite`; `Invitation::sendCustomer` stuurt die bij Klanten > Uitnodigen. Medewerkers houden de mail "wachtwoord instellen".
- Ongebruikte vertaalsleutels `webshop.mail_verify_*`, `mail_reset_*`, `mail_stock_alert_*`, `mail_reminder_*` weg.
- Test: `tests/Unit/Pariteit/WinkelmailsTest.php` met 120 gouden gevallen uit de oude app (`scripts/omzetting/pariteit/winkelmails.mjs`).

## 1.75.8

Fix: de frontend stuurde het bestand in het veld `file`, de server leest `image` of `document`. Nieuw: kolom `article_images.thumb` (migratie 0605, versleuteld), optionele `thumb` bij `POST /api/articles/{article}/image`, `PUT /api/articles/{article}/image/thumb`, `GET /api/articles/image-thumbs`; de shopafbeelding geeft met `?size=klein` de miniatuur. De miniatuur wordt in de browser gemaakt (WebP of JPEG, hoogstens 480 px en 100 kB; de server heeft geen beeldbibliotheek).

## 1.75.7

`POST /api/articles/{article}/specs/lookup` (throttle 20/min, right `voorraad`): `ArticleSpecResearch` zoekt via de Anthropic web search met de sleutel van de organisatie (nooit een abonnement), neemt een verzoek uit het dagmaximum (terug bij een fout van de dienst) en valideert met `SpecValidator` tegen de https-adressen die de zoekopdracht echt teruggaf (bron, bronzin, alle getallen en eenheden in de zin). Gebruiksfeature `kenmerken_zoeken` in AI-kosten. Frontend: knop in `ArticleMedia.vue`.

## 1.75.6

- `ShipmentText`: onderwerp en alinea's van mailtypes `verzonden`, `verzonden_volgcode`, `klaar_ophalen` en de `deel_`-varianten, woord voor woord als oud `web-orders-mail.js` `sendShipment`. Bewust anders: pallet en eigen bezorging noemen geen DPD en beloven geen volgcode.
- `ShipmentMails`: backorderregels met verwachte datum (`IncomingDeliveries`), ophaaladres uit het bedrijfsprofiel, persoonlijke link alleen voor een gast, antwoorden naar het bedrijfsadres.
- Test: `tests/Unit/Pariteit/VerzendmailTest.php` met 90 gouden zendingen uit de oude app (`scripts/omzetting/pariteit/verzendmail.mjs`).

## 1.75.5

- `ReturnText`: onderwerp en alinea's van mailtypes `retour_ontvangen`, `retour_goedgekeurd`, `retour_afgewezen`, `retour_afgehandeld` en de melding aan het bedrijf, woord voor woord als oud `web-returns-mail.js`.
- `ReturnStatusMail` rendert die alinea's (`MailTemplate`), antwoorden gaan naar het bedrijfsadres. De zin over het terugbetaalde bedrag (stond niet in de oude mail) is weg.
- Test: `tests/Unit/Pariteit/RetourmailTest.php` met 80 gouden retouren uit de oude app (`scripts/omzetting/pariteit/retourmail.mjs`).

## 1.75.4

Backend: tabel `article_related` (migratie 0604), `GET|PUT /api/articles/{article}/related` (module `gerelateerde-artikelen`: schrijven geeft 409 `module_off` als de module uit staat; subartikelen en zichzelf worden geweigerd). Frontend: kaart `ArticleRelated.vue`, verborgen als de module uit staat.

## 1.75.3

- `OrderConfirmationText`: onderwerp en alinea's van mailtypes `order_betaald`/`order_rekening` en de melding aan het bedrijf, woord voor woord als oud `web-orders-mail.js` `sendPlaced`; persoonlijke link alleen voor een gast, antwoorden naar het bedrijfsadres.
- `OrderNoticeMail` (nieuw): melding "Nieuwe webshopbestelling" aan het e-mailadres uit het bedrijfsprofiel.
- `MailTemplate` (nieuw, domein Mail): alinea's vullen en tonen zoals oud `fillParagraphs`/`renderMail`.
- Test: `tests/Unit/Pariteit/BestelmailTest.php` met 80 gouden bestellingen uit de oude app (`scripts/omzetting/pariteit/bestelmail.mjs`).
- Nog niet: de levertijdzin (`{levertijd}`); de nieuwe stack bewaart de verwachte levertijd nog niet bij de bestelling.

## 1.75.2

- `InvoiceSender::values`/`draft`: zelfde invulwaarden als oud `invoice-mail.js` `valuesOf`: Engels onderwerp en Engelse tekst voor een Engels document (de ingestelde teksten zijn Nederlands), `{soort_klein}` zonder "de", `{betaling}` voor credit en betaald, `{klant}` valt terug op "klant", `{datum}`/`{vervaldatum}` als 5-3-2026 (nl) of 05/03/2026 (en), `{bedrag}` in de notatie van de documenttaal met vaste spatie.
- `InvoicePdf::money`/`date`: notatie per documenttaal; een Engelse PDF toont bedragen weer als €1,234.50.
- Test: `tests/Feature/Pariteit/FactuurmailTest.php` met 120 gouden gevallen uit de oude app (`scripts/omzetting/pariteit/factuurmail.mjs`).

## 1.75.1

Lijstschermen van Orderpick gebruiken `.op-head` (titel + Vernieuwen) in plaats van de gedeelde paginakop; titelkleur alleen binnen Orderpick; ongebruikte `.op-back` verwijderd.

## 1.75.0

- Pariteitstest: `scripts/omzetting/pariteit/artikelcode-levering.mjs` legt de oude regels voor sprekende artikelcodes (`article-code.js`) en geblokkeerde levermethodes (`delivery-rules.js` `blockedMethods`) vast; `tests/Unit/Pariteit/ArtikelcodeLeveringTest.php` vergelijkt `ArticleCode` en `DeliveryTerms::blockedMethods`. Geen verschillen, behalve de bewuste volgorde van een kale artikelgroepcode.

## 1.74.9

Frontend: `ArticleShopTerms.vue` toont twee kaarten (Webshop, Tijdelijke prijsaanpassing) met één gedeelde staat en één opslagactie.

## 1.74.8

- `InvoiceExport`: werkboek met de vier bladen van de oude export (`Omzetregels`, `Facturen`, `Totalen per categorie`, `Debiteuren`); de nieuwe export had alleen de omzetregels.
- `QuoteInvoicer`: aanbetalingsfactuur en aftrekregel op de eindfactuur in omzetgroep `overig` (oud `invoice-core` `fromQuoteDeposit`/`fromWorkOrder`); nieuw boekte ze op `producten`, dus op een andere grootboekrekening.
- `VismaPayload::invoice`: kortingsfractie per regel is korting / gewoon subtotaal met teken; op een creditfactuur werd hij negatief (oud `visma.js` positief).
- Tests: `tests/Unit/Pariteit/VismaFactuurTest.php`, uitbreiding `QuotesTest` en `InvoicesTest`.

## 1.74.7

Scanveld 52 px hoog, pickkop zonder verzendmethode (alleen "nalevering" als notitie).

## 1.74.6

- Pariteitstest rekenkernen: `scripts/omzetting/pariteit/rekenkernen.mjs` maakt met de oude kernen (`invoice-core`, `quote-core`, `price-factor`, `item-promo`, `wholesale`) een vaste set gevallen in `backend/tests/Fixtures/Pariteit/rekenkernen.json`; `tests/Unit/Pariteit/RekenkernenTest.php` legt de nieuwe PHP-kernen ernaast.
- `InvoiceMath`: korting in procenten per omzetcategorie zelf (zoals oud per regel) en btw per categorie via `rateShares`; regels die elkaar bijna opheffen gaven tientallen centen verschil per categorie en tot 8 cent in de btw.
- `PriceRounding::priceFrom`: inkoopprijs x factor in hele getallen (839,70 x 1,15 = 965,66, was 965,65).
- `Promo::apply`: rondt de actieprijs af, niet de korting (2989,31 -50% = 1494,66, was 1494,65).
- Bewust verschil (ADR 0009): btw per tarief en totaal hoogstens 1 cent anders, omdat de nieuwe app de btw over het getoonde, afgeronde bedrag neemt.

## 1.74.5

Artikelenlijst (frontend): tegels uit GET /api/stock (alleen met recht voorraad), kolom Marge, kolom Artikel met code en naam onder elkaar; kolom Inkoopprijs en Categorie-kolom vervallen (categorie staat onder de naam).

## 1.74.4

ArtikelView splitst het formulier in drie formulieren (Basis, Prijzen, Webshoptekst) die dezelfde opslagactie gebruiken; foutmelding bovenaan; leveranciers staan onder het raster.

## 1.74.3

- Migratie 0548: `brand`, `seo_title`, `seo_description` op `shop_article_terms`; de catalogusfeed levert ze mee en de import van de oude app neemt ze over.
- `GET /api/articles?concept=1` toont artikelen zonder gepubliceerde webshopvoorwaarden.

## 1.74.2

`OrderpickHead` (terugknop, titel, grijze notitie) vervangt de terugkoppeling en paginakop op de detailschermen Picken, Ontvangen en Tellen per locatie; navigatie-item Orderpick krijgt `under: ['/orderpick']` zodat de kopbalktitel op alle orderpick-schermen blijft staan.

## 1.74.1

GET /api/articles/code-conversion?after=<code> geeft de volgende reeks en `next_after`; POST /api/articles/code-conversion neemt per organisatie een adviesslot, zodat twee gelijktijdige aanvragen nooit dezelfde code uitgeven.

## 1.74.0

Pickscherm: kaart wordt groen na scan, naam 20 px, `Besteld`-regel, aantalkiezer met −/+ en "van N", knoppen naast elkaar (rood Niet aanwezig), samenvatting zonder kader, kolom 760 px breed. Het succesbericht na een scan vervalt (de kaart zelf toont het).
Pick met een sleutel die al gebruikt is voor andere aantallen geeft 409 `changed` in plaats van de eerste zending; de SPA geeft andere aantallen of keuzes een nieuwe sleutel.

## 1.73.9

Artikelscherm (frontend): kaarten Mutatie boeken, Inkoopprijs en voorraadlagen (FIFO), Gereserveerd op werkorders en Mutaties uit GET /api/stock/articles/{id}; geen nieuwe API.

## 1.73.8

Artikelen: GET en POST /api/articles/code-conversion (recht voorraad; hoogstens 1000 per keer, 10 per minuut). Voorstel uit de naam (`CodeReading`), omzetten in één transactie per aanvraag met nieuwe controle per regel; oude code wordt een oud nummer (`article_aliases`), audit `articles.codes_converted`.

## 1.73.7

`POST /api/orderpick/orders/{order}/pick` neemt een optionele `client_id` (uuid, migratie 0527, uniek per order). Dezelfde sleutel nogmaals geeft de eerste zending terug zonder boeking; de SPA stuurt de sleutel mee bij direct versturen en bij de offline wachtrij. Raakt ADR 0142 (geen sleutel op een wachtende pick).
Pickscherm: één open regel als kaart (locatie, scanstatus, aantal met − en +, OK, Niet aanwezig, bevestigen zonder scan) met daaronder de compacte regelrijen van de oude app; scannen opent de passende regel, OK mag pas na scan.

## 1.73.6

QuoteDecisionNotifier: tijdformaat per taal. Prijsfactor-overzicht: aparte foutmelding bij laadfout.

## 1.73.5

Offertes: `QuoteAccepted` (zonder medewerker) en het nieuwe `QuoteDeclined` sturen via queue-listeners `QuoteDecisionMail` (klant: bevestiging nl/en; bedrijf: akkoord of afwijzing met reden, adres uit het offerteprofiel). Antwoorden door een medewerker sturen niets. Prijsfactor-overzicht laadt apart en ververst na opslaan.

## 1.73.4

Voorraad: GET /api/articles/price-overview en /export (nieuwe stack), recht voorraad, hoogstens 5000 artikelen.

## 1.73.3

Orderpick (picken, ontvangen, tellen): smalle gecentreerde kolom, scanveld zonder kaart, regelrijen met status en aantal.

## 1.73.2

Voorraad: GET /api/stock/movements/export met dezelfde filters als de lijst (artikel, soort, periode), recht voorraad.

## 1.73.1

Artikelen: POST /api/articles/{article}/documents/specs (recht voorraad), eigen API-sleutel van de organisatie, deelt het dagelijkse AI-maximum, verbruik als "Specificaties uit PDF lezen" in AI-kosten. Een kenmerk telt alleen met bronbestand, bronzin en de getallen uit die zin.

## 1.73.0

CI: verplichte workflows draaien ook op `merge_group`; de Claude-reviews hergebruiken een eerder akkoord als de eigen diff van de PR (patch-id) gelijk blijft (`.github/scripts/review-cache.sh`). Alleen CI/documentatie, geen effect op de app.

## 1.72.9

Archief (nieuwe app, ADR 0134): `ArchiveKind`-register en routes `/api/admin/archive[...]` (recht `beheer`, zonder migratie) en scherm Beheer > Systeem > Archief.

## 1.72.8

Blind tellen in de orderpick-app; de blinde telregels geven verpakkingen (naam en factor, geen prijzen) en per locatie het aantal te hertellen regels.

## 1.72.7

Artikelen: POST /api/articles/bulk-prices/preview en POST /api/articles/bulk-prices, dialoog Prijzen wijzigen in de bulkbalk.
Inkoop: ontvangen via het inkoopscherm weigert een leverancierslevering rechtstreeks naar de klant (409 not_receivable), zoals Orderpick Ontvangen.

## 1.72.6

Artikelscherm: velden voorraadweergave en omschrijving verplaatst naar een eigen kaart (geen functionele wijziging).

## 1.72.5

Orderpick: cache en wachtrij voor picken en tellen (ADR 0142).

## 1.72.4

Artikelen: GET /api/articles/merge-suggestions en POST /api/articles/merge, scherm Artikelen samenvoegen (voorstellen op naam, zelfde eenheid, btw en omzetgroep).

## 1.72.3

Goederenontvangst in de orderpick-app (`/api/orderpick/receipts`), zonder prijzen; boeken via de bestaande inkoopontvangst.

## 1.72.2

Artikelscherm: kaart Voorraad en locatie, kaartvolgorde als oud. Offerte- en afspraakmail: bcc naar de verzender bij voorkeur mailCopy.

## 1.72.1

Te picken: knop Afdrukken primair, Naar Orderpick secundair; pakbon-id's worden hoofdletterongevoelig ontdubbeld.

## 1.72.0

- De webshop haalt in API-stand de blokken van de startpagina, de menuboom, de pagina's en de geüploade afbeeldingen uit de nieuwe app (`GET /api/shop/content`, `GET /api/shop/content/images/{id}`), met een cache van 30 s (voorbeeld 2 s). Zonder gepubliceerde inhoud blijven de vaste standaardteksten staan.
- Nieuwe app: tabellen `shop_content` en `shop_images`, beheer-API onder `/api/webshop/content` (concept, publiceren, weggooien, terugzetten, pagina's, afbeeldingen) en de overnamestap `webshop-inhoud` (ADR 0138).

## 1.71.9

`POST /api/orderpick/packing-slips` (`PrePickSlips`, `web_orders.packing_slip_printed_at`, migratie 0526), `InvoiceShippedWebOrder` bij `OrderShipped`, `WebOrderInvoicer` maakt ook een factuur voor een verzonden bestelling op rekening, `GET|POST /api/webshop/orders/{order}/invoice`. ADR 0140.

## 1.71.8

Voorraadmelding (`shop_stock_alerts`, migratie 0525, `POST /api/shop/stock-alerts`, ronde `webshop-voorraadmelding` elke 15 min), `business_decision` op `PATCH /api/customers/{id}` plus melding aan het bedrijfsadres (`BusinessRequestNotice`), btw-bewijs op bestellingen zonder verlegging en `POST /api/webshop/orders/{id}/vat-check`. ADR 0139.

## 1.71.7

- De webshop haalt in API-stand de blokken van de startpagina, de menuboom, de pagina's en de geüploade afbeeldingen uit de nieuwe app (`GET /api/shop/content`, `GET /api/shop/content/images/{id}`), met een cache van 30 s (voorbeeld 2 s). Zonder gepubliceerde inhoud blijven de vaste standaardteksten staan.
- Nieuwe app: tabellen `shop_content` en `shop_images`, beheer-API onder `/api/webshop/content` (concept, publiceren, weggooien, terugzetten, pagina's, afbeeldingen) en de overnamestap `webshop-inhoud` (ADR 0138).

## 1.71.6

Voorraadhold per bestelling (`stock_hold_until`, `reserved_until`, `reservation_released_at`, migratie 0524), ronde `webshop-voorraad-vrijgeven` elke 5 minuten (`OrderReservations`), instelling `account_hold_days` in `shopPaymentOptions` (ook uit de oude `accountHoldDays`), betalingsherinnering controleert bij het claimen opnieuw dat de bestelling onbetaald is. ADR 0138.

## 1.71.5

- `GET /api/setup` (is het scherm open) en `POST /api/setup` (code, naam, e-mail, wachtwoord): alleen zolang er geen account bestaat en de server `SETUP_CODE` heeft; anders 404. Foute code: 422 en audit `owner.setup_refused` (nooit de code zelf); 5 pogingen per 15 minuten.
- `auth:create-owner` blijft als terugval; beide gebruiken `OwnerSetup` (één transactie met slot).
- Scherm `/eerste-start`; de inlogpagina stuurt er naartoe zolang het open is.

## 1.71.4

- `POST /api/admin/document-layout/preview` maakt een voorbeeldofferte (verzonnen regels) met de opmaak uit het formulier; er wordt niets opgeslagen.
- AI-kosten: cache-lezen voor Sonnet 5.5 is 0,10 dollar per miljoen tokens; Fable 5.2 staat in de prijslijst.

## 1.71.3

- `DELETE /api/team/users/{user}` (wachtwoord, nooit het eigen account of de laatste beheerder; verwijzingen worden door de database leeggemaakt) en `POST /api/team/users/{user}/logout`.
- `POST /api/admin/settings/test-ai` (leest alleen modelgegevens, kost niets) en `POST /api/admin/captcha/test`.
- Beheer-schermen laden uit een eigen chunk (`screens-beheer.ts`): hoofdbundel van 50,0 naar 47,1 KB.

## 1.71.2

Offerte-opvolging (nieuwe app, ADR 0133): migratie 0603 (`quotes.followup_count`, `followup_at`), uurlijkse ronde `QuoteFollowUps`, instelling via `GET|PUT /api/admin/quote-follow-up` (recht `beheer`, module Automatische opvolging) en scherm Beheer > Instellingen > Offerte-opvolging.

## 1.71.1

`GET /api/debtors/export` (Excel, hoogstens 5000 rijen); veld `due_date` in het conceptfactuurformulier; `SaveQuoteRequest` stelt hoogstens 20 VIES-vragen per minuut per gebruiker; extra tests voor het buitenlandse offerteadres, een andere organisatie bij `invoices/articles` en bij debiteuren.

## 1.71.0

Aanvragen (nieuwe app): `GET /api/admin/plan-requests` en `/api/admin/plan-requests.xlsx` (recht `beheer`) lezen `plan_history` samen met `plans` (geen migratie). Filters: actie, gebruiker, dag van/tot (Europe/Amsterdam), zoeken op titel, klant en adres. Export is begrensd op 5000 rijen en wordt in het auditlog vastgelegd (`aanvragen_export`). Scherm Beheer > Aanvragen.

## 1.70.9

Debiteurenlijst met `invoice_count`, `open_cents` en `last_invoice`; Visma-scherm met `view` status of settings (routes `visma` en `visma-settings`); indexen op de sorteerkolommen van facturen en offertes (migraties 0414 en 0321); offerteadressen worden bij opslaan tegen de BAG gecontroleerd (`SaveQuoteRequest`).

## 1.70.8

Logboek (nieuwe app, ADR 0132): tabel `app_logs` (migratie 0602), schrijven via `AppLog` (schoongemaakt: geen geheimen, e-mailadressen of IBAN's) vanuit gerapporteerde uitzonderingen (met foutcode), trage verzoeken (`LOG_SLOW_REQUEST_MS`), mislukte jobs en nieuwe bewakingsincidenten. `GET /api/admin/logs` en `/api/admin/logs.xlsx` met het recht `beheer`; bewaartermijn via `logErrorRetentionDays` (foutregels) en `logRetentionDays` (rest). Scherm Beheer > Systeem > Logboek.

## 1.70.7

- Offerte-instellingen: blok Bedrijfsgegevens met link; soort-regel keuze in de offerte-editor heeft weer een uitleg bij de optie.

## 1.70.6

- Facturen: instellingen debiteurnummer-start, conceptfactuur bij werkorder Gereed (alleen met geboekte regels) en creditfactuur bij goedkeuren van een retour; overname uit de oude app.

## 1.70.5

- Offerteregel: soort en regeltotaal als kolommen in de regelrij; verwijderen met een kruisje.

## 1.70.4

- Migratie 0601 `ai_usage`; elk AI-verzoek (plan herkennen, inkoopdocument inlezen) wordt met tokens en kosten vastgelegd (`AiUsageRecorder`, prijzen in `AiModels::PRICES`).
- `GET /api/admin/ai-usage` en `/export` (recht `beheer`), scherm `AiKostenView` onder Beheer > Systeem.

## 1.70.3

- Offertes- en facturenlijst: sorteerbare kolomkoppen, sortering op de server zodat het over alle pagina's klopt (vaste volgorde bij gelijke waarden).
- Offerte-editor: keuze Soort regel (Vast, Optie, Optie aan) in plaats van twee losse vinkjes.

## 1.70.2

Rollen (nieuwe app): rechtenmatrix boven de rollenlijst, zoals in de oude app. Een vinkje bewaart de rol meteen via `PUT /api/team/roles/{id}` met de rechten die het nodig heeft; de vaste rol en vaste rechten zijn uitgeschakeld, een recht dat niet bij de soort past toont een streepje.

## 1.70.1

- Frontend: `WerkorderAfspraak` als vlak blok zonder kaart, `UiTable` sorteren en `UiPager` in het voorraadblok, CSS van klantkeuze.

## 1.70.0

- API: `GET /api/purchasing/orders` kent `from` en `to` (aanmaakdatum); `GET /api/purchasing/orders/export` en `GET /api/purchasing/proposal/export` geven Excel. Meer dan 5000 orders geeft een melding in plaats van een afgekapt bestand.
- Filterrij: invoervelden en keuzelijsten houden hun breedte (specificiteit in `main.css`).

## 1.69.9

- Servertaak 026 zet de servertaken van de proefomgeving op de vaste commit en werkt de proef bij; `0002-stack-bijwerken.sh` pint bij `DB_MODE=proef` ook de oude app (`OLD_APP_IMAGE`) op de digest van `:latest`, zodat een nieuwe release van de oude app de proef bijwerkt.

## 1.69.8

- Backend: `POST /api/workorders/{id}/rezones` en `/rematerials` (`WorkOrderRefresh`), `PlanSource` met `PlanWorkOrderSource` (Planner), plannerkern `workOrderZones` en CLI-methode.
- Frontend: menu-acties (materialen met bevestiging), aandachtspunten van het plan, afdrukweergave `WerkorderPrint`.

## 1.69.7

- Frontend: koppentabel, wijzigen van uren en materiaal, medewerker bij uren, status en "alles afboeken" in het voorraadblok, kolomkoppen bij werkstappen.
- Backend: `DELETE /api/admin/workorders/{id}` (recht beheer) wist foto's, uren, materiaal en persoonsgegevens; de lege regel houdt het nummer vast.

## 1.69.6

- `GET /api/admin/audit` (recht `beheer`, gepagineerd, filter `q`) en scherm `AuditView` onder Beheer > Toegang & beveiliging.

## 1.69.5

- Inkooporders in de Vue-app: filter op herkomst ontvangst (bestaande API-parameter origin).

## 1.69.4

- Frontend: OpenbareOfferteView in documentlayout (infobalk met PDF / afdrukken, sectietabel, totaalbalk, Voor akkoord); op smal scherm blijven omschrijving, aantal en totaal staan.
- Backend: de openbare offerte (en Mijn portaal) geeft `reference` en `plan` {title, lawn_m2, sprinklers, zones} mee, alleen die velden van het gekoppelde plan; frontend toont "Uw referentie" en de ontwerpbalk.

## 1.69.3

- Offerte-editor: knop + Nieuwe klant met dialoog, zoals in de oude app.

## 1.69.2

- Frontend: autosave van een bestaande offerte (geen Opslaan-knop meer, "Opgeslagen" in de kop; Nieuwe offerte maakt de offerte meteen aan). OfferteView kop met statusselect (bevestigingsdialoog blijft), Excel-export (`quote-excel.ts`, bedragen uit de server), menu ⋯; kaart Status verdwijnt zonder verstuurd/fout/archief; margekaarten.
- Frontend: adres en afleveradres van de offerte via postcode en huisnummer (BAG, `AddressLookupFields`); het adres zelf is alleen-lezen zoals in de oude app.
- Frontend: sectiekop in de regels met het sectietotaal rechts; knoppen "+ Regel materiaal / arbeid / overig".

## 1.69.1

- Migratie 0143: elf kolommen op `suppliers`; `SupplierRequest` controleert ze.
- `LegacyArticleImporter::importSuppliers` neemt de elf velden over uit de oude database.
- Formulier in `LeveranciersView` uitgebreid.

## 1.69.0

- Nieuwe schermen `/klantdossiers` en `/klantdossiers/:key` op de bestaande `/api/locations` (recht werkorders, module klantdossier). Offertetotalen alleen zichtbaar met recht offertes (zoals de API al deed).

## 1.68.9

- Nieuwe stack, Melding: TAK-0030 (aanvulling ADR 0131, geen migratie): `InvoiceComparison` rekent een factuurregel in verpakkingen (eenheid = naam van de verpakking, of aantal × stuks per verpakking = geboekt) om naar stuks en stukprijs; `document_pack` in het antwoord en onder het aantal in `OrderInvoiceCard`. Koppelen op aantal houdt ook rekening met verpakkingen.

## 1.68.8

- `AppHeader`: rol-soort klant krijgt geen zijbalk, geen menuknop en vaste paginatitel "Mijn portaal".

## 1.68.7

- Inkooporder-detail: blok "Vracht in de kostprijs" (`OrderFreightPanel`) op `GET /api/purchasing/orders/{id}` (veld `freight`) en `POST …/freight-invoices`.
- `GET /api/purchasing/orders/{id}/excel` (OrderExcelController) en knop in `SupplierOrderPanel`.

## 1.68.6

- Link "Alleen verschillen (PDF)" in `TellingView` op `statement.pdf?only=differences` (de API kon dit al).

## 1.68.5

- API: `POST /api/customers/bulk` kent de actie `delete` (wachtwoord verplicht, alleen recht beheer). Wat aan een klant hangt wordt uit de databasecatalogus gehaald (`CustomerReferences`), zodat nieuwe domeinen vanzelf meetellen.

## 1.68.4

- Nieuwe stack, Melding: TAK-0030 (ADR 0131, migratie 0278): `purchase_order_lines.pack_name|pack_qty`, unieke index per artikel en verpakking; `AutoProposals::linesOf` maakt per verpakking een regel (prijs per stuk), `PurchaseOrders` neemt `pack_name`/`pack_qty` aan en vult artikelnummer en prijs uit `PurchasePrices::supplierPacks`; `OrderData` geeft `pack` {name, qty, count}; bestel-PDF per verpakking; oude import neemt verpakkingen mee; `GET /api/purchasing/suppliers/{supplier}/packs` voor de keuze in het scherm. Reviewpunten ADR 0130: factuurregel koppelt per artikel aan de regel met hetzelfde aantal, niet-ontvangen regels tellen niet als ontbrekend, artikelrij vergrendeld vóór de controle op nieuwste ontvangst, `changed` telt alleen echte wijzigingen.

## 1.68.3

- Nieuwe stack, Melding: TAK-0021 (ADR 0130): `POST /api/purchasing/orders/{order}/invoice/read` vergelijkt een ingelezen factuur met de ontvangst (`InvoiceComparison`, schrijft niets); `POST …/invoice/apply` zet bevestigde prijzen door (`InvoicePrices`: orderregel, `CostLayers::reviseUnitCost` op de lagen van de order, artikelprijs alleen bij de nieuwste ontvangst en geen back-upleverancier). Lezen met AI gedeeld in `SupplierDocumentReading`; `OrderDocumentMatcher::match` kan een vaste leverancier krijgen. Kaart `OrderInvoiceCard` op de inkooporder.

## 1.68.2

- Frontend: `data.report` bewerkbaar en opgeslagen met Opslaan; fotoblok herindeeld.

## 1.68.1

- Nieuw: `GET /api/workorders/{id}.xlsx` (recht werkorders).
- Frontend: menu-acties Excel en Plan openen; nacalculatie-opmaak.

## 1.68.0

- Webshop in API-stand (`SHOP_API_URL`): een artikel zonder eigen categorie krijgt in de shop de oude webshopcategorie (`legacy_category_names` uit de catalogus van de nieuwe stack), zoals de shop zonder API al deed. Alleen weergave: de artikelcategorie blijft leeg (TAK-0005).

## 1.67.9

- Frontend: blok Uren en materiaalverbruik met `UiStats` en tabbladen; `step_id` wordt bij het boeken van uren meegestuurd.

## 1.67.8

- Frontend: kaart "Link voor de klant" is "Digitale offerte" met knop Versturen per e-mail, en staat boven Status.

## 1.67.7

- Frontend: werkstappen en gepland materiaal zijn bewerkbaar en worden met Opslaan (of bij afvinken) in `data` bewaard.
- Nieuw: `GET /api/workorders/{id}/stock` (recht werkorders).
- Werkorders-overzicht: sorteren op de kolomkop (nummer, klant, gepland, uitvoerder, status, voortgang, uren, laatst gewijzigd) binnen de geladen pagina.
- Werkorderscherm toont Omzetting en zone-indeling (gazon, sproeiers, zones, druk, per zone debiet, leiding en druk).
- Opslaan van stappen of materialen wist de zone-indeling uit het plan niet meer.

## 1.67.6

- Frontend: werkorderdetail met kop (status, werkbon afdrukken, menu), klantkoppeling via `customer_id`, adresopzoek en tweekoloms indeling.

## 1.67.5

- Frontend: kaarten van de offerte-editor opnieuw gegroepeerd; Inleiding, Voorwaarden, Betaling in termijnen en Interne notitie als eigen kaart.

## 1.67.4

- API: `GET /api/quotes` geeft `stats`, kent `archive` (verberg|toon|alleen) en `all`.
- Offertesoverzicht in de nieuwe app: kaarten, filterbalk, plankeuze, bulkacties, kolommen Gebruiker, Incl. btw en Laatst gewijzigd.

## 1.67.3

- Factuurscherm (definitief): toolbar met status en acties, kolommen Code, Eenh. en Omzetgroep, terugknop "← Facturen".

## 1.67.2

- Frontend: `SalesTabs` met `INVOICE_TABS` boven Debiteuren, Visma en Factuurinstellingen.

## 1.67.1

- API: `GET /api/invoices` geeft `stats` (over alle facturen) en per regel `send_error`, `reminder` en `visma`.
- Facturenoverzicht in de nieuwe app: kaarten, tabbladen, filterbalk, selectie met bulk-mail, kolommen Datum, Excl. btw, Verstuurd en Boekhouding.

## 1.67.0

- Deellevering omzetten gebeurt nu in één voorwaardelijke update op status nieuw; het vinkje springt terug na een mislukte wijziging; tenanttest voor de route. Melding: TAK-0023.

## 1.66.9

- Nieuwe tabel `purchase_order_documents` (versleuteld, één PDF per inkooporder), routes `POST|GET /api/purchasing/orders/{order}/document`, veld `document` in het orderdetail en een veld "Document van de leverancier" op het inkoopordersscherm. Melding: TAK-0021.

## 1.66.8

- `BackorderDemand` (Orderpick) voedt `ReorderProposal`; voorstel is minstens backorder min onderweg; `backorder` en `backorder_orders` in `GET /api/purchasing/proposal`. Melding: TAK-0023.
- `PackPlan` kiest de goedkoopste combinatie van inkoopverpakkingen (`pack_plan` in het voorstel, bedrag en aantal volgen het plan). Melding: TAK-0030.

## 1.66.7

- Nieuw: `POST /api/workorders/archive` (recht beheer, hoogstens 500 id's, alleen Gereed of Geannuleerd) en het filter `archief` (verberg, toon, alleen) op `GET /api/workorders`; de lijst verbergt het archief standaard (agenda en offertekoppeling zien alles).
- Werkorder-JSON geeft `archived`.

## 1.66.6

- Leveranciers: taal van de inkooporder kan op *Automatisch* (Nederlands in Nederland, anders Engels); Nederlands blijft Nederlands (migratie 0142). Een volgcode die al gemaild is gaat na wissen en opnieuw invullen niet nog eens naar de klant (migratie 0277).
- Nieuwe stack (ADR 0129): offerte → webshopbestelling (`GET|POST /api/quotes/{id}/order`), migratie 0487 `web_orders.quote_id`; geweigerd naast een werkorder of factuur.

## 1.66.5

Nieuwe stack: `GET /api/search` en `GET /api/tasks`, zoekveld in de zijbalk, bel en blok Openstaande taken (ADR 0125).

## 1.66.4

- UiTable: optionele kolom-eigenschap `sortable` en `v-model:sort` ({ key, direction }), met aria-sort op de kop.

## 1.66.3

- Gedeelde componenten (knop, veld, keuzelijst, tabel, label, kaart, paginering) naar het oude uiterlijk.
- Klanten: oude indeling; smalle kopbalk met paginatitel op modulepagina's.

## 1.66.2

- Nieuw gedeeld onderdeel UiStats (figuurkaarten) in de Vue-app, gebruikt door Artikelen, Voorraad en Telling.
- Filterrij van Artikelen en Voorraad inline zonder kaartomlijsting.

## 1.66.1

- GET /api/articles geeft per voorraadartikel een veld `stock` mee (voorraad, gereserveerd, beschikbaar, minimum, locatie, onder minimum).

## 1.66.0

- Nieuwe stack, Melding: TAK-0022 (ADR 0128): klantorder → leveranciersbestelling met PDF, mail en volgcode; migraties 0141, 0170 en 0275; PDF en mail in Nederlands, Engels of Duits.

## 1.65.9

- `GET /api/workorders` geeft `counts` (per status, komende 7 dagen, zonder klantrecord) en kent het filter `unlinked`.
- Nieuw: `GET /api/workorders.xlsx` (zelfde filters, hoogstens 5000 regels) en `POST /api/workorders/link-customers` (koppelt op exacte naam aan precies één klant, rechten werkorders en klanten, audit `werkorders_klanten_gekoppeld`).
- Werkorders-scherm (SPA) volgt de oude indeling; statuskleuren zoals in de oude app.

## 1.65.8

- Nieuw: `GET /api/planning.xlsx?from&to[&assignee_id]` (recht planning, een regel per werkdag).
- Werkorder-JSON geeft `appointment_reason` (reden van de klant bij een ander moment).
- Planning-scherm (SPA) volgt de oude indeling; tijdrekenwerk in `planningGrid.ts`.

## 1.65.7

Nieuwe stack: migratie 0168 (code verpakking `varchar(40)`), `ArticleData` geeft per verpakking `stock` en `cost_price_cents` plus `stock_split` en `stock_loose`; migratie 0169 `articles.stock_display` en `stock_display_days`, catalogusfeed `stock.display` en `stock.display_days` (met overerving van de groep via `ArticleDirectory::stockDisplays`), de Node-shop leest ze nu uit de feed in plaats van altijd `auto`. Melding: TAK-0010, TAK-0011.

## 1.65.6

- `web_orders.allow_partial` (standaard aan), `PUT /api/webshop/orders/{order}/allow-partial` (alleen status nieuw), picken weigert met 409 `partial_not_allowed` als er minder dan het restant wordt gepickt. Melding: TAK-0023.

## 1.65.5

- Nieuwe stack, Melding: TAK-0015 (ADR 0127): migratie 0274 (`supplier_discount_rules`, `supplier_price_changes`, `supplier_price_lists.effective_on|archived`); `PriceListImport` met kortingsregels, `effective_on`, `links`/`creates`/`archive`, voorstellen en vervallen artikelen; routes `/api/purchasing/suppliers/{id}/discount-rules` en `/api/purchasing/price-changes`; uurronde `inkoop-prijswijzigingen`; `inkoop:import-oud` neemt kortingsregels en klaargezette prijzen mee.

## 1.65.4

Nieuwe stack: `DescriptionEditor` met knoppenbalk en voorbeeld (geen v-html), parser `utils/description-format.ts` met dezelfde regels als de shop. Melding: TAK-0003.

## 1.65.3

Nieuwe stack: `GET /api/orderpick/backorders` (recht `voorraad`, zonder prijzen), `Picking::backorders`, scherm `/artikelen/backorders`. Pakbon met Besteld/Eerder/Nu/Volgt en "Nalevering bij bestelling" bestond al; het bestelvoorstel telt backorders mee via de reservering. Melding: TAK-0023.

## 1.65.2

Nieuwe stack: `POST /api/purchasing/documents/read` (recht `voorraad`, eigen AI-sleutel, deelt het dagplafond), `OrderDocumentReader`/`OrderDocumentMatcher`, vracht en document inlezen in het ontvangstformulier. Melding: TAK-0021, TAK-0020.

## 1.65.1

- Nieuwe stack, Melding: TAK-0013: invoerblok Webshop op het artikel voor `PUT /api/webshop/articles/{id}/terms` (`ArticleShopTerms.vue`); `GET /api/articles` geeft per regel `promo` {lowered, status} (`Webshop\ArticlePromos`).
- Nieuwe stack, Melding: TAK-0007 (ADR 0126): migratie 0167 `articles.transport_cost_cents`; artikelformulier, Excel-import/-export en `artikelen:import-oud`; `CostLayers::setFreight` zet het op de vracht per eenheid van de laatste levering.

## 1.65.0

Nieuwe stack: `NewArticleImport` met routes `GET /api/articles/import-new/template` en `POST /api/articles/import-new` (controleren, opslaan, `errors` = foutenoverzicht), kaart `NewArticleImportCard` op de importpagina. Melding: TAK-0019.

## 1.64.9

Nieuwe stack: tabel `web_order_backorder_log` (migratie 0522), `backorder` in `POST /api/orderpick/orders/{order}/pick`, `ShipmentStock::correct` (movement `correctie`, bron `bestelling:<nummer>`), `backorder_log` in het orderdetail. Melding: TAK-0023.

## 1.64.8

Nieuwe stack: `AiKoppelingView.vue` toont `GET /api/admin/ai-connector/tools` (Melding: TAK-0002). Migratie 0166 (`suppliers.vat_status|vat_checked_at|vat_name`) en `POST /api/suppliers/{id}/vat-check` met dezelfde VIES-controle als bij klanten (Melding: TAK-0024). Het optionele btw-veld in de webshopkassa blijft in de oude webshop (`hub/`) en volgt bij de omzetting daarvan.

## 1.64.7

Kopbalk, zijbalk en dashboard van de nieuwe stack volgen het ontwerp van de oude app (ADR 0125). Demobalk verwijderd.

## 1.64.6

Nieuwe stack: `AiKoppelingView.vue` toont `GET /api/admin/ai-connector/tools` (Melding: TAK-0002). Migratie 0166 (`suppliers.vat_status|vat_checked_at|vat_name`) en `POST /api/suppliers/{id}/vat-check` met dezelfde VIES-controle als bij klanten (Melding: TAK-0024). Het optionele btw-veld in de webshopkassa blijft in de oude webshop (`hub/`) en volgt bij de omzetting daarvan.

## 1.64.5

Nieuwe stack: dialoog Nieuw artikel in `ArtikelenView.vue` stuurt extra velden mee naar `POST /api/articles`; ongeldige bedragen worden bij het veld gemeld. Melding: TAK-0004.

## 1.64.4

Nieuwe stack: migratie 0165 (`article_suppliers.supplier_product_name|supplier_note`, tabel `article_supplier_packs`), `PUT /api/articles/{id}/suppliers` neemt `supplier_product_name`, `supplier_note` en `packs` aan. Melding: TAK-0030. Nog niet: bestelvoorstel dat de goedkoopste verpakkingscombinatie kiest en de inkooporder-PDF/mail in de taal van de leverancier.

## 1.64.3

Nieuwe stack: `POST /api/articles/bulk` (archiveren, terugzetten, categorie/eenheid/voorraadbeheer; subartikelen volgen hun groep) en `GET /api/stock/count-sheet` (Excel-tellijst). Melding: TAK-0009, TAK-0014, TAK-0029.

## 1.64.2

- Webshop: pagina `GET /contact/` (`contactPage` in storefront-pages.js, stijl `.contact-*` in storefront.css) en `POST /contact/` in storefront.js: andere site 403, limiet 5 per bezoeker per uur, lokveld `website` (nep-bevestiging), invultijd uit het verborgen veld `opened` (minder dan 2,5 s = 422), captcha-actie `contact` (ACTIONS in beveiliging/captcha.js), dan `contact.send`. Eigen stand: `webshop/contact.js` mailt naar `quoteProfile.email` met de bezoeker als antwoordadres, audit `webshop_contactbericht` (alleen het onderwerp). API-stand: `webshop/api-contact.js` stuurt het bericht met `form_ms` naar `POST /api/shop/contact` van de nieuwe stack (SpamGuard, Graph). De voetlink Contact en de sitemap wijzen naar `contact/`. Test: `shop-contact.test.js`. Melding: TAK-0032.

## 1.64.1

Nieuwe stack: `UiCard` is inklapbaar onder een scherm dat `COLLAPSIBLE_CARDS` levert (Melding: TAK-0031, TAK-0006); `CategoryQuickAdd` maakt de ontbrekende categorieniveaus aan en kiest het diepste (Melding: TAK-0016).

## 1.64.0

Melding: TAK-0030. Migratie 125: `item_suppliers.supplier_product_name|supplier_note`, tabel `item_supplier_packs` (per artikel en leverancier: naam, stuks, artikelnummer, prijs per verpakking) en op `purchase_order_lines` `supplier_product_name`, `supplier_note`, `pack_name`, `pack_qty` (qty blijft in stuks, prijs per stuk). `artikelen/pack-plan.js` (`planPacks`: goedkoopste combinatie die het aantal dekt) wordt gebruikt door `fromProposal` en `autoPropose` (`expandPacks`). `sanitizeOrder` laat een artikel meer dan eens toe met verschillende `packName`. `artikelen/purchase-order-text.js`: teksten en eenheden per taal (nl, en, de); `orderLanguage` geeft Engels bij taal Engels of bij Nederlands met een land buiten Nederland (taal Nederlands is de standaard, dus een buitenlandse leverancier die expliciet Nederlands wil krijgt ook Engels). PDF en mailtekst volgen de taal; een eigen mailtekst uit Mail-opmaak geldt alleen voor Nederlands. `setForItem` laat de nieuwe velden staan als de aanroeper ze niet meestuurt (prijslijst, bulk). Verpakkingen worden mee verwijderd en teruggezet met het artikel.

## 1.63.8

- Webshop (API-stand): `POST /winkelwagen/offerte` stuurt bij een fout door naar `?offerte=niet|limiet|fout` met een vaste melding op de winkelwagen (`QUOTE_ERRORS` in storefront-order-pages.js); `api-quote-requests.js` geeft 409 en 429 van de API door (daglimiet, ADR 0121). Test in `shop-api-mode.test.js`.
- Webshop (API-stand): verzendmethodes, tarieven, levertijden en de vrijgave voor zoekmachines komen uit Beheer van de nieuwe stack (veld `shipping` en `seo` in `GET /api/shop/catalogue`, ADR 0123); `shippingSetting`/`seoSetting` in api-storefront-data.js zetten ze om naar de oude vorm, zonder die velden geldt de eigen instelling. Test in `shop-api-mode.test.js`.

## 1.63.7

Melding: TAK-0031. `artikelen/collapsible.js` maakt nu elk blok van het artikelscherm inklapbaar (kaarten met een `h3` en de groepen velden bovenaan), met samenvatting in de kop waar zinvol. De keuze wordt niet meer onthouden en een blok zonder melding staat standaard dicht; een melding of, na een mislukt opslaan, een leeg verplicht veld klapt het blok open. Groter pijltje in `artikelen.css`.

## 1.63.6

Nieuwe stack: meldingen (ADR 0100, migraties 0390/0391, `/api/portal/requests`, `/api/service-requests`), installatiedossier per locatie (ADR 0101, `/api/locations`, `/api/portal/locations/{key}`), seizoensherinneringen (ADR 0102, migratie 0392, `/api/admin/season-reminders`, `/api/portal/season`, uurronde). Overname via `meldingen:import-oud --auto`. SPA: betaalknop, meldingen, installatiedossier en seizoensonderhoud in Mijn portaal; schermen Meldingen en Seizoensherinneringen.

## 1.63.5

- Servertaak 0002 bewaart bij een mislukte start de containerstanden en de laatste 60 logregels per dienst in `laatste-fout.log`; 0003 zet die (zonder wachtwoorden, tokens en sleutels) als `update/status/proef-fout.log` neer en zet de eerste foutregel in de statusmelding.
- `platform/proefomgeving.js`: `log` in `GET /api/admin/proefomgeving` (alleen bij `mislukt`, laatste 80 regels, gewone bestanden, zonder stuurtekens); uitklapblok in de proefkaart.
- Nieuwe stack: `web` bereikt PHP-FPM via de eigen alias `hub-php` op het interne netwerk `web`, niet via de dienstnaam `app`. `web` zit ook in het gedeelde netwerk van de tunnel, waar `app` naar een andere container wees; daardoor mislukte de eerste proefstart (`connect() failed (111)`). Test `ops/servertaken/tests/compose-namen.test.sh` bewaakt dit.

## 1.63.4

Nieuwe stack (ADR 0053): `invoice_payments` (migratie 0412) en `invoice_reminders` (0413). `Invoices\Payments`: Mollie-poort met Idempotency-Key, ondertekende betaallink `GET /api/public/invoices/{id}/pay/{sig}` (HMAC uit `APP_KEY`, verloopt), webhook `POST /api/public/invoices/{id}/payments` (uitkomst altijd uit Mollie, betaald onder rijslot, betaling na credit gemeld), portaal-API `/api/portal/invoices`. `Invoices\Reminders`: instelling `paymentReminders`, module `betalingsherinneringen`, uurronde in `routes/console.php`, mail met PDF via de queue, instellingen-API `/api/invoices/reminders/settings`. Overname `factuurbetalingen:import-oud --auto` als stap `factuurbetalingen` in de eerste-start-keten. SPA: kaart Betalingsherinneringen in Factuurinstellingen, online betalingen en herinneringen op de factuur.

## 1.63.3

- Webshop in API-stand: btw verleggen bij levering binnen de EU buiten Nederland voor een zakelijke klant met een goedgekeurd btw-nummer. De API beslist (VIES-controle, bewijs op de bestelling) en de factuur krijgt 0% met de vermelding (ADR 0092).
- Webshop in API-stand: het groothandelsvenster werkt met de groothandelsvlag en de klantkorting uit de API. "Opnieuw bestellen" haalt de regels uit het orderdetail.
- Webshop in API-stand: een zakelijk account aanvragen via `POST /api/shop/account/business-request`.

## 1.63.2

- Webshop in API-stand: het afrekenformulier stuurt een sleutel per poging mee (`Idempotency-Key`, ADR 0090); na een time-out of een tweede klik komt er geen tweede bestelling.
- Webshop in API-stand: de bestelhistorie haalt alleen de getoonde pagina op bij de API.

## 1.63.1

- Webshop in API-stand: retour aanvragen en intrekken op de bestelpagina werkt via de API (ADR 0091).
- Webshop in API-stand: de factuur-PDF staat bij de bestelling zodra de factuur definitief is; een concept is nooit zichtbaar.
- Webshop in API-stand: na een online betaalde gastbestelling kan de klant een account maken; alleen die bestelling wordt gekoppeld.

## 1.63.0

- Webshop in API-stand: een zakelijke klant kan vanaf het drempelbedrag een offerte aanvragen vanuit de winkelwagen; de API maakt een conceptofferte met de zakelijke prijzen en meldt het aan het bedrijf (ADR 0094).

## 1.62.9

- Webshop in API-stand: levermethoderegels en levertijd per artikel en per categorie komen uit de API; een niet-toegestane verzendmethode wordt geweigerd (ADR 0093).
- Webshop in API-stand: dropshipping met eigen pakbon; de klant uploadt de pakbon bij de bestelling en de orderpick gebruikt hem.
- Webshop: een herhaalde bestelling met dezelfde sleutel maar een andere inhoud wordt geweigerd in plaats van de eerdere bestelling terug te geven.

## 1.62.8

- Servertaak `025-proefomgeving-nieuwe-stack`: zet de nieuwe stack als `hub-proef` naast de oude app (eigen database met een kopie van productie, eigen subdomein achter Cloudflare Access, ADR 0095) en installeert de systemd-units voor verversen en bijwerken.
- `platform/proefomgeving.js` + `proefomgeving-routes.js`: `GET /api/admin/proefomgeving` en `POST /api/admin/proefomgeving/verversen` (alleen `canUpdate`, 6 per uur, audit `proefomgeving_verversen`); de app schrijft alleen `update/request/proef-verversen.json` en leest `update/status/proef.json`.
- Kaart in Beheer > Systeem > Updates (`beheer/updates.js`), alleen zichtbaar als de proefomgeving is ingericht.

## 1.62.7

- Nieuwe stack: `WorkOrderCosting`, `GET /api/workorders/{id}/costing` en `…/costing.xlsx` (rechten `werkorders` + `nacalculatie`, module Nacalculatie, `no-store`), kaart *Nacalculatie* op de werkorder. ADR 0084.
- Werkorderfactuur: uurtarief uit Offertes > Instellingen (`quoting.hourly_rate_cents`).
- Reviewpunten PR 707: offline wachtrij probeert een boeking met 429 later opnieuw (niet als geweigerd), offline kopie ook gewist als de sessie elders verliep.

## 1.62.6

- Nieuwe stack: domein `Portal` met `/api/portal` (recht `portaal`, module `portaal`, `no-store`), schermen `/app/portaal`, `/app/portaal/werkorders/:id` en `/app/portaal/offertes/:id`. ADR 0083.

## 1.62.5

Nieuwe stack (ADR 0085): `instellingen:import-oud --auto` als stap `instellingen` in de eerste-start-keten (na mail). `LegacySettingsMap` geeft elke oude sleutel een status (overgenomen, elders, geparkeerd, niet); `LegacySettingsMapTest` en `scripts/omzetting/instellingen.mjs` laten CI falen bij een ongemapte sleutel. Alle oude waarden staan in het archief `legacySettings` (geheimen opnieuw versleuteld), te lezen met `ParkedSettings`. `LegacyTeamImport` neemt eigen en aangepaste rollen en alle accounts met wachtwoord over (medewerkers en klantaccounts) met id, gebruikersnaam, oude scrypt-hash en bevestigde 2FA (Fortify-kolommen, nieuwe herstelcodes). `LegacyAwareHashManager` controleert de oude hash met dezelfde Node-crypto en `PasswordRehash` vervangt hem bij de eerste inlog (app en shop). Inloggen kan ook met de gebruikersnaam; `/login` in de SPA stuurt door naar `/inloggen`. Bestaande instellingen worden nooit overschreven. Migratie 0022: `users.username` en `users.preferences` (jsonb).

## 1.62.4

- SPA: offline wachtrij voor `POST …/hours` en `…/materials` in `localStorage` (zelfde `client_id`), offline kopie van werkorders en Vandaag, gewist bij uitloggen. ADR 0082.
- Reviewpunten PR 705: afspraaklink en -mail alleen bij open/gepland (409 `closed`), `share.url` alleen met recht `planning`, `AppointmentMail` `ShouldBeEncrypted`, `customer_visible` standaard uit, `thumb` verplicht, fotolimiet onder `lockForUpdate`, eigen limiet voor foto lezen (600/min).

## 1.62.3

- Laravel `WorkOrders`: migraties 0351 (afspraaklink-kolommen) en 0352 (`work_order_photos`, versleuteld), routes `share|unshare|appointment-mail|send`, `GET|POST /api/public/appointment[/respond]`, foto-routes, `GET /api/workorders/my-day`, `?unplanned=1` op de lijst.
- `werkorders:import-oud` neemt afspraaklinks en foto's over (`LEGACY_MASTER_KEY_FILE`); `--auto` wacht zonder sleutel.
- SPA: `/app/planning`, `/app/afspraak`, blokken Afspraak en Foto's, Vandaag (lazy); statuslijst werkorders gelijk aan de backend. ADR 0081.

## 1.62.2

Nieuwe stack: `POST /api/quotes/from-plan` (recht `offertes` + `plannen`, alleen een goedgekeurd plan dat de gebruiker mag zien) en MCP-tool `plan_omzetten` (offerte of werkorder, zelfde invoer en antwoord als de oude app). Regels via `Quotes\QuoteFromPlan`: de plannerkern (`quoteLinesFromPlan`, omzetting van `QuoteCore.fromPlan` in `frontend/src/planner/kern/quote-from-plan.js`) geeft aantallen en omschrijvingen, de bedragen komen in centen uit PHP (artikelprijs, uurtarief, voorrijkosten). `ToolRegistry::WAITING` vervalt: alle tools van de oude app zijn er. Geen migratie, geen nieuwe dependencies.

## 1.62.1

Nieuwe stack: luisteraar `WorkOrderOnAcceptance` op `QuoteAccepted` maakt één werkorder per geaccepteerde offerte (open, niet ingepland, eigenaar van de offerte), nooit een tweede; module `werkorder-automatisch` (ADR 0080).

## 1.62.0

Nieuwe stack: domein `Quotes` (ADR 0070, migratie 0320 `quotes`/`quote_lines`) met `/api/quotes` (lijst, CRUD, voorbeeld, status, kopiëren, archiveren, PDF, delen, mail via de queue, factuur en aanbetalingsfactuur, instellingen, klant- en artikelkeuze) en `/api/public/quote` (token alleen via kop `X-Offerte-Token`). Totalen via `InvoiceMath`. Aanbetalingsfactuur bij akkoord via luisteraar op `QuoteAccepted`. SPA-schermen `/app/offertes`, `/app/offertes/:id`, `/app/offertes/instellingen` en openbare pagina `/app/offerte`. Import oude offertes met `offertes:import-oud --auto` (eerste-start-keten, na facturen). MCP-tool `maak_concept_offerte` via `QuoteDrafts`. Geen nieuwe dependencies.

## 1.61.9

Nieuwe stack: de plannerpagina leidt `shop` af uit de modulevlaggen van `/api/me` (`webshop`; bestellen alleen met `webshop-bestellen`), zoals `/api/config` van de oude app. `/api/public/planner-catalog` geeft `ordering` mee, zodat de planner zonder account *Materiaal bestellen* toont. Het formulier gaat naar `/winkelwagen/planner/` van de webshop (draait op de nieuwe API).

## 1.61.8

Nieuwe stack (ADR 0078): `/api/plan/status|analyze|learned|learn` met de eigen sleutel `anthropicApiKey`, daglimiet `aiDailyLimit`, vaste uitkomst per afbeelding (`plan_recognitions`, migratie 0573) en leren van kleurvakjes. Aanroep van de Messages API via de Laravel-HTTP-client (geen nieuwe dependency), met fallback bij weigering. `api.anthropic.com` in de uitgang; 240 s nginx-timeout alleen voor `/api/plan/analyze`. Tekening indienen zonder account: `/api/public/drawing` en `/api/public/planner-catalog`, contactgegevens apart (`plan_drawing_contacts`, migratie 0574), mail aan het bedrijf, honingpot en plafonds, wissen na 60 dagen.

## 1.61.7

Nieuwe stack, MCP `boek_uren` en `boek_materiaal` (ADR 0080): datum (JJJJ-MM-DD) en tijden (UU:MM) worden gecontroleerd vóór de duplicaatquery (geen 500 meer bij een ongeldige datum); een afgeleide `client_id` per venster van 10 minuten maakt een gelijktijdige of herhaalde aanroep idempotent (niet bij `ookAlsHetDubbelLijkt`).

## 1.61.6

Nieuwe stack: domein `WorkOrders` (ADR 0080, migratie 0350: `work_orders` met `revision`, `work_order_hours`, `work_order_materials`). Materiaal via `Stock` (afboeken en reserveren), factuur uit een werkorder via `InvoiceBook` (`WorkOrderInvoicer`, concept vanzelf bij Gereed), urenstaat (`Timesheet`, xlsx). Offertekoppeling via poort `QuoteSource` (adapter volgt met de offertes). MCP-tools `maak_concept_werkorder`, `boek_uren`, `boek_materiaal`, status werkorder, recente werkorders en rapport urenstaat terug met hetzelfde contract. Overname `werkorders:import-oud --auto`. SPA-schermen Werkorders, Werkorder en Urenstaat. Geen nieuwe dependencies.

## 1.61.5

Nieuwe stack (ADR 0077): `/app/beregening/` als tweede pagina van de Vite-build. Schermcode van de oude planner ongewijzigd als ES-modules in `frontend/src/planner/ui`, brug `src/planner/page.ts` (helpers van de oude app, `fetch` naar de Laravel-API met CSRF, inloggen/terug). Eigen CSP voor de planner (`planner-headers.conf`: wasm, workers, blob), pdf.js en tesseract als vendorbestanden. `GET /api/catalog` (assortiment, prijzen, btw, voorraad). Uit review PR 695: plan verwijderen alleen eigenaar of beheer, lock en controle bij inlezen sproeierbibliotheek, plannenlijst meldt afkappen op 2000. Geen nieuwe dependencies.

## 1.61.4

Nieuwe stack, domein `Planner` (ADR 0076): plan-API met het contract van de oude app (`/api/plans`: lijst, openen, opslaan, verwijderen, goedkeuring vragen, goedkeuren, historie met kopieën, definitief wissen) en `/api/sprinkler-library` (controle met de rekenkern via `PlanKernel::sanitizeLibrary`). Migratie 0572 `plan_history`. SPA-schermen `/app/plannen` en `/app/beheer/sproeiers`; ExcelJS als vendorbestand onder `/app/vendor/` (alleen geladen bij gebruik). `planner:import-oud` met een lock tegen een tweede gelijktijdige run. Geen nieuwe dependencies.

## 1.61.3

- Webshop: met `SHOP_API_URL` en een shopsleutel (`SHOP_API_KEY_FILE`/`SHOP_API_KEY`) haalt de bestaande shop catalogus, prijzen, foto's, PDF's, bestellingen, betalingen en accounts uit de nieuwe webshop-API (ADR 0061). Zonder die variabelen verandert er niets.
- Nieuwe adapters in `src/webshop/` (`shop-api.js`, `api-storefront-data.js`, `api-web-orders.js`, `api-shop-accounts.js`, `api-media.js`); bestelroutes in `storefront.js` werken nu async.
- Pagina's *E-mail bevestigen* en *Wachtwoord herstellen* nemen ook de link uit de mail van de API aan.

## 1.61.2

Nieuwe stack: domein `Planner` (ADR 0075) met `plans` (migratie 0570, achtergrond apart van de tekening) en `sprinkler_library` (0571). De rekenkern van de planner staat ongewijzigd als ES-modules in `frontend/src/planner/kern` (typen in `plan-builder.d.ts`); de backend rekent ermee via `node resources/planner/plan-cli.mjs` (`PlanKernel`: 20 s, 2 tegelijk, 256 MB). MCP-tools `plan_maken` en `plan_details` terug met hetzelfde contract; `plan_omzetten` volgt met de offertes. Overname met `planner:import-oud --auto` (stap `planner` in de eerste-start-keten). App-image krijgt `nodejs` uit Alpine; geen nieuwe npm- of composer-dependencies.

## 1.61.1

Nieuwe stack: domein `Mcp` met `POST /api/mcp` (zelfde JSON-RPC-contract en toolnamen als de oude app, ADR 0065), tools `zoek_klant`, `maak_klant`, `klant_details`, `zoek_artikelen`, `prijs_voor_klant`, `status_opvragen`, `openstaande_debiteuren`, `maak_rapport_excel`; tools van golf 4 geven een leesbare melding. Excel-download via SPA-pagina `/app/ai-rapport/<token>` en `GET /api/mcp-download/{token}`. Overzicht `GET /api/admin/ai-connector/tools`. Overname van bestaande koppelingen met `ai-koppeling:import-oud --auto` (alleen hashes), migratie 0091 `oauth_grants.imported_at`. Geen nieuwe dependencies.

## 1.61.0

Nieuwe stack (ADR 0052): listener `CreditCompletedWebReturn` op `WebReturnCompleted` maakt via `WebReturnCreditor` één creditnota per retour (kolom `invoices.web_return_id`, migratie 0411, unieke index) met de goedgekeurde stuks per code en, voor niet-zakelijke klanten die alles terugsturen, de verzendregel; definitief zoals de webshopfacturen. Kern `InvoiceLifecycle::creditPart` (zelfde slot en grenzen als crediteren). Geen nieuwe dependencies.

## 1.60.9

Nieuwe stack, Visma eAccounting (ADR 0051): tabellen `visma_invoices`, `visma_customers` en `visma_log` (migratie 0420), OAuth met een eigen app-registratie per installatie (geheimen versleuteld in `vismaSecrets`, terugkeer via de SPA-pagina `/app/beheer/koppelingen/visma/terug`), versturen van facturen, creditfacturen en klanten met pauze en onderdelen, automatisch via event `InvoiceFinalized` en `visma:sync` (elke 10 minuten), logboek met teller voor herhaalde fouten, scherm Beheer > Koppelingen > Visma, overname uit de oude app met `visma:import-oud` (vanzelf bij de eerste start, na de facturen). Geen nieuwe dependencies.

## 1.60.8

- Nieuwe stack (`ops/`): service `uitgang` is de enige weg naar internet. `app`, `queue` en `scheduler` bereiken alleen Mollie, DPD, Microsoft Graph, PDOK en VIES, via TLS-doorgifte op SNI-naam met een vaste lijst (ADR 0059). Smoketest controleert de lijst en de uitgang.

## 1.60.7

Nieuwe stack, domein Facturen (ADR 0050): tabellen `invoices` en `invoice_lines` (migratie 0410), nummering zonder gaten per voorvoegsel en jaar (advisory lock), rekenkern `InvoiceMath` (centen, korting verdeeld over omzetcategorieën, btw per tarief, prijzen incl. btw voor webshopfacturen, btw verlegd alleen met een door VIES goedgekeurd buitenlands nummer), crediteren met grens per bedrag en aantal, voorraadboeking bij losse verkoop, PDF via de gedeelde schrijver (`App\Support\Pdf`) met kop en voet uit `DocumentFrames`, mail via de queue, Excel-export voor de boekhouding, instelling `invoicing`, bedrijfsgegevens in `quoteProfile`. Listener op `WebOrderPaid` maakt de factuur van een betaalde webshopbestelling. Import `facturen:import-oud --dry-run`, en vanzelf bij de eerste start (`--auto`, na de klanten). Schermen Facturen, Factuur en Factuurinstellingen in de SPA. Geen nieuwe dependencies.

## 1.60.6

Nieuwe stack: scherm `OvernameView` (Beheer > Systeem, alleen lezen) op `GET /api/admin/overname`; een mislukte stap krijgt staat `failed` (instelling `takeoverFailures`, alleen moment). De logmelding van een mislukte `--auto`-stap bevat bij een databasefout alleen de SQLSTATE, nooit de SQL met waarden. Geen migratie, geen nieuwe dependencies.

## 1.60.5

Nieuwe stack (ADR 0057-0059): retouren (`web_returns`, `web_return_lines`, migratie 0480; shop-API en beheer-API, terugboeken via de poort `ReturnStock`, event `WebReturnCompleted`), terugbetalen via Mollie (`web_order_refunds`, migratie 0481; queue-job, idempotent, afstemmen elke 15 minuten, event `WebOrderRefunded`), scheduler-rondes in `routes/console.php`: onbetaalde online bestellingen vervallen na 24 uur, verzendmail per zending (`mail_sent_at`, migratie 0521), geparkeerde DPD-labels opslaan of opruimen. Annuleren gedeeld in `OrderCancellation`. Geen nieuwe dependencies.

## 1.60.4

Nieuwe stack: `klanten:import-oud --auto` en `artikelen:import-oud --auto` (uit het oude schema in dezelfde database, één keer, nooit een fout die de start stopt; instellingen `customersImport` en `articlesImport`); volgorde in `ops/docker/app/entrypoint.sh`: mail, klanten, artikelen, voorraad, inkoop. `GET /api/admin/overname` (recht `beheer`) toont per stap `done`/`waiting`, moment en aantallen (`Status\Takeover`). Geen migratie, geen nieuwe dependencies.

## 1.60.3

- Nieuwe stack, webshop-API (ADR 0060): de catalogus geeft per artikel en artikelgroep de hash van de foto en de openbare PDF's; `GET /api/shop/articles/{id}/image` en `GET /api/shop/articles/{id}/documents/{document}` leveren de bytes met de shopsleutel, alleen voor artikelen in de catalogus.
- De catalogus geeft per verpakking de prijs voor een gast en voor een zakelijke klant (`price`, `business`).
- Verlopen en lang ongebruikte shopsessies worden elke nacht opgeruimd (scheduler, taak `webshop:sessies-opruimen`).
- Test dat een mislukte bevestigingsmail de bestelling laat staan.

## 1.60.2

Nieuwe stack (ADR 0036, 0037): `php artisan inkoop:import-oud` (inkooporders met regels, afgewezen voorstellen, prijslijstgeschiedenis, lijstprijzen) en `voorraad:import-oud` (standen, minimum, locatie, open lagen, mutaties, reserveringen), beide met `--dry-run`, idempotent en in hele centen. `--auto` staat in de eerste-start-stap (`ops/docker/app/entrypoint.sh`) en wacht tot de artikelen er zijn. Geen migratie, geen nieuwe dependencies.

## 1.60.1

Nieuwe stack (ADR 0048): `/api/shop/account/*` (inloggen, registreren, wachtwoord vergeten/herstellen, e-mail bevestigen, account, uitloggen, eigen bestellingen) met shopsessie `X-Shop-Session` (tabel `shop_sessions`, migratie 0474). Bestellen en bestelling openen met een sessie gebruiken de klant van de sessie. Gastlimieten (3 per adres per uur, 2 open onbetaald). Bevestigingsmail via de queue: op rekening meteen, online na betaling; gastlink met versleuteld token (`web_orders.guest_token_sealed`, migratie 0475). Geen nieuwe dependencies.

## 1.60.0

Nieuwe stack (ADR 0047): instellingen `mailGraphTenantId`, `mailGraphClientId`, `mailSender` en geheim `mailGraphSecret` (nieuw instellingstype `text`); de Graph-mailer gebruikt ze vóór de omgeving (`MailAccount`). `GET /api/admin/mail` en `POST /api/admin/mail/test` (recht `beheer`, alleen naar het eigen adres). Artisan `mail:import-oud` (neemt de Graph-gegevens en het versleutelde geheim over uit de oude database, met `--dry-run`) en `gebruikers:wachtwoordlink` (link "wachtwoord instellen" zonder mail). Cutover-checklist in `docs/omzetting/cutover.md`. Geen migratie, geen nieuwe dependencies.

## 1.59.9

Nieuwe stack: domein Purchasing (ADR 0035, migraties 0270-0272) met inkooporders, ontvangen (alles of niets, `seen`-controle tegen dubbel boeken), ontvangstbon, bestelvoorstel, automatische voorstellen per voorkeursleverancier en prijslijsten van leveranciers (Excel via `XlsxReader` of JSON, controleren en toepassen). Voorraad via de interface `StockGateway`, gekoppeld aan `Stock\StockLedger` (`LedgerStockGateway`). Prijslijst inlezen ook als blok op de pagina Import en export. Inkoopprijs volgt de voorkeursleverancier en de verkoopprijs de prijsfactor via `Articles\PurchasePrices`; een backup-leverancier verandert geen artikelprijzen. SPA-schermen Inkooporders, Inkooporder en Bestelvoorstel (lazy). Oude inkoopbestanden in `hub/` bevroren.

## 1.59.8

Nieuwe stack, domein Orderpick (ADR 0055, 0056): zendingen in `web_order_shipments` en `web_order_shipment_lines` (migratie 0520), API `/api/orderpick/orders` (lijst, detail, picken met controle op `shipment_count`, pakbon-PDF en DPD-label per zending; recht en module `orderpick`, zonder prijzen of adres), afboeken van voorraad en reservering via de poort `ShipmentStock`, event `OrderShipped` bij volledig geleverd. DPD Shipper Webservice (`/api/admin/dpd`, test en live, wachtwoord versleuteld, label één keer gemaakt en bewaard). SPA-schermen Orderpick, Orderpick-bestelling (scan en camera via `BarcodeDetector`) en DPD verzendlabels. Geen nieuwe dependencies.

## 1.59.7

Nieuwe stack (ADR 0047): instellingen `mailGraphTenantId`, `mailGraphClientId`, `mailSender` en geheim `mailGraphSecret` (nieuw instellingstype `text`); de Graph-mailer gebruikt ze vóór de omgeving (`MailAccount`). `GET /api/admin/mail` en `POST /api/admin/mail/test` (recht `beheer`, alleen naar het eigen adres). Artisan `mail:import-oud` (neemt de Graph-gegevens en het versleutelde geheim over uit de oude database, met `--dry-run`) en `gebruikers:wachtwoordlink` (link "wachtwoord instellen" zonder mail). Cutover-checklist in `docs/omzetting/cutover.md`. Geen migratie, geen nieuwe dependencies.

## 1.59.6

Nieuwe stack, domein Webshop (ADR 0046): `PaymentGateway` gebonden aan Mollie met het geheim `mollieApiKey` uit de instellingen; terugkeerpagina en webhook uit de nieuwe instelling `shopPublicUrl` in plaats van uit de aanvraag; starten van een betaling en annuleren vergrendelen de bestelling. Geen migratie, geen nieuwe dependencies.

## 1.59.5

Nieuwe stack: `StockOrderStock` (ADR 0032) reserveert in de transactie van de bestelling met een lock per organisatie en weigert bij te weinig vrije voorraad (409 `cart_not_orderable`).

## 1.59.4

Nieuwe stack: eigen PDF-schrijver (ADR 0031), `statement.pdf`, `form.pdf`, `report` en `report.xlsx` bij een telling, en het telbestand (xlsx) direct uploaden bij `POST /api/stock/count-import`.

## 1.59.3

Nieuwe stack, domein Webshop (ADR 0046): bestellingen plaatsen, tonen en online betalen via de webshop-API (`/api/shop/orders`, Mollie-webhook `/api/public/webshop/payments/{id}`), tabellen `web_orders`, `web_order_lines`, `web_order_payments` (migraties 0471-0473), koppelpunten `OrderStock`, `PaymentGateway` en event `WebOrderPaid`. Beheer-API `/api/webshop/orders` (lijst, detail, annuleren; recht `beheer`) en scherm Bestellingen in de SPA. Limiet per bezoeker van de shop (kop `X-Shop-Visitor`) met plafond per shopsleutel, foute sleutels begrensd per adres; annuleren wacht op een lopende betaling en een late betaling maakt een geannuleerde bestelling nooit betaald; webshopvoorwaarden zonder 500 bij gelijktijdig opslaan. Geen nieuwe dependencies.

## 1.59.2

Nieuwe stack: `Articles/Transfer` (export, sjabloon en import via `App\Support\Spreadsheet`), `Articles/Media` (afbeelding en PDF's, migratie 0163, ADR 0041), pagina `/app/artikelen/import-export`, tenant-testen per routegroep en het Artisan-commando `artikelen:import-oud` (ADR 0042).

## 1.59.1

Voorraad en voorraadtelling naar de nieuwe stack (ADR 0030): domeinen `Stock` (migraties 0230-0231: stand, mutaties, reserveringen, FIFO-lagen) en `StockCounts` (migratie 0300), telling-import `POST /api/stock/count-import`, schermen Voorraad, Mutaties, Gereserveerd en Telling, Toon-filter op voorraad bij Artikelen. Geen nieuwe dependencies.

## 1.59.0

Nieuwe stack, domein Webshop (ADR 0045): shopkoppeling met sleutel, catalogus en wagenprijzen voor de bestaande shop (`/api/shop/catalogue`, `/api/shop/prices`), prijsregels in `ShopPricer` (particulier, zakelijk met categoriekorting, groothandel, verpakkingen, acties), webshopvoorwaarden per artikel en categoriekortingen (migraties 0470, 0540, 0541), `App\Support\Money`. Geen nieuwe dependencies.

## 1.58.9

Klanten, restpunten uit ADR 0022 (ADR 0024): bulkacties (archiveren, terughalen), Excel-import met controle en eigen xlsx-lezer, domein Adres met PDOK-controle (`VerifiedAddress`), privacy-export en anonimiseren (`customers.anonymized_at`, `PersonDataSource`) en `klanten:import-oud` voor de overname uit de oude database. Geen nieuwe dependencies.

## 1.58.8

Melding: TAK-0028. Alleen weergave; geen migratie.
- `webshop/vat-display.js`: keuze in cookie `aquatech_shop_btw` (`incl`|`excl`, een jaar), zonder keuze volgt de weergave de klantgroep (zakelijk excl.). Route `GET /btw/:keuze/` zet de cookie en keert terug naar het pad van de Referer (nooit een ander domein).
- `storefront-pages.js`: `activeShop.exclVat`; `shownPrice`, `priceText`, `vatLabel`, `promoNote` (oude prijs en besparing excl.) en het prijsblok van de productpagina volgen de keuze; schakelaar in de kop (`vatSwitch`, gewone links, geen script). Prijzen voor de meting (GA4) en JSON-LD blijven ongewijzigd.
- Winkelwagenregels volgen de keuze; totalen en afrekenen blijven zoals ze waren. Verpakkingsprijzen (`packagingsForMany`) volgen de keuze. Catalogus krijgt `priceExcl` op subartikelen en `regularExcl`/`saveExcl` bij een aanbieding.
- Test: `test/btw-weergave.test.js`.

## 1.58.7

Melding: TAK-0014. Nieuw `artikelen/bulk-edit.js` (routes `GET /api/stock/supplier-links`, `POST /api/stock/bulk-edit/preview|apply`, recht `voorraad`, 60 verzoeken per 15 minuten) en frontend `artikelen/bulk-edit.js` met de knop in de bulkbalk, een leveranciersfilter en *Alles binnen filter*.
- Het voorbeeld en het doorvoeren gebruiken hetzelfde plan op de server (nooit uit de browser overgenomen); doorvoeren eist hetzelfde aantal als het voorbeeld toonde (409 bij een verschil). Hoogstens 5000 artikelen per keer; een artikel dat niet lukt blijft ongewijzigd en wordt gemeld.
- Inkoopprijs: nu = voorkeursleverancier via de prijslijstregel (`commitLine`), anders `addCostPrice`; met een ingangsdatum in de toekomst (alleen verhogen met %) komt de prijs klaar bij de voorkeursleverancier (`supplier_price_changes`) en gaat in via het uurlijkse onderhoud, waarna de verkoopprijs op factor meebeweegt. Artikelen zonder voorkeursleverancier worden dan overgeslagen met een opmerking.
- Verkoopprijs wijzigen zet de prijsbepaling op Vast; een factor wijzigen zet haar op Factor. Verkoopprijs en factor tegelijk kan niet. Aanbieding is een percentage met optionele datums (`item-promo`). Een artikelgroep en subartikelen volgen de bestaande regels (eenheid en categorie volgen de groep).
- Nieuw in `price-factor.js`: `factorsOf` (geldende factor per artikel) voor de afwijkende-factorwaarschuwing en het verhogen of verlagen van een geërfde factor. Test: `test/bulk-edit.test.js`.

## 1.58.6

Melding: TAK-0029. Nieuw `artikelen/stock-count-excel.js` (`GET /api/stock/import-count/fields`, `POST /api/stock/import-count`, recht voorraad, 30 per uur, body-limiet 1 MB): leest de kolommen Artikelcode, Geteld aantal, Inkoopprijs, Inkoopdatum en Opmerking telling op kopnaam uit het blad Voorraad (hoogstens 5000 regels); groepeert per artikelcode, controleert zonder te schrijven (onbekende code, geen getal, negatief, ongeldige datum = het hele artikel niet boeken) en boekt per artikel via `stock.applyCountLines` een mutatie van soort telling (bron `telling-excel`, opmerking "Telling via Excel <datum>"). Eén regel: stand wordt het getelde aantal (erbij = nieuwe laag, eraf = FIFO); meerdere regels: de lagen worden vervangen (`stockCosts.replaceLayers`, oude lagen blijven met rest 0 als historie), volgorde op inkoopdatum, anders bestandsvolgorde. Inkoopprijs van het artikel wordt die van de laatste regel; een lege prijs wist niets; prijs zonder aantal boekt geen mutatie. De voorraad-export is gesorteerd op categorie en omschrijving, heeft de gele invulkolommen, kopregel herhaald bij afdrukken (liggend A4) en een blad Filters; nieuw filter Alleen met voorraad. Het gedeelde importvenster kent `sheetName`, `reduceTable` en een samenvatting (`summary`).

## 1.58.5

- Melding: TAK-0013. Migratie: `stock_items.promo_kind|promo_value|promo_from|promo_until` (aanpassing met teken, bedrag excl. btw, datums Europe/Amsterdam inclusief).
- `artikelen/item-promo.js`: opschonen, stand (actief/gepland/verlopen), `applyTo` en `capBusiness` (vangnet: zakelijk nooit meer dan de particuliere actieprijs; een verhoging raakt zakelijk niet).
- Catalogus (`buildCatalog`) en `priceCart`: particulier volgt de aanpassing, zakelijke prijs en categoriekorting rekenen over de brutoprijs. Een verpakking met een eigen prijs doet niet mee; een verpakking zonder prijs volgt de stukprijs. Subartikelen hebben een eigen aanpassing (geen erfenis van de artikelgroep).
- Artikelformulier: blok *Tijdelijke prijsaanpassing* (ook bij een nieuw artikel); de artikellijst toont "Actie actief/gepland".

## 1.58.4

Melding: TAK-0019. Nieuwe import `artikelen/item-import-new.js` (`/api/stock/import-new[/fields]`, recht voorraad, 30 per uur): 12 kolommen (code, omschrijving, leveranciersnummer, leveranciercode, inkoopprijs, eenheid, hoofd- en tweede categorie, merk, voorraadstatus, prijsbepaling, waarde); niets nieuws aanmaken (eenheid, categorie, merk, leverancier en status moeten bestaan); nieuw artikel met `shopSync: false`; leverancier via `suppliers.setForItem`. De bestaande Excel-import (Import & export) blijft ongewijzigd. De gedeelde importdialoog kent `errorsName` (foutenoverzicht als Excel) en `lists` (tabblad Toegestane waarden).

## 1.58.3

Webshop (Melding: TAK-0026, TAK-0027): subartikelen krijgen `name` in de catalogus; `productPage` gebruikt `shownName` voor h1, kruimelpad en titel (verpakking erachter). Het voorraadlabel op productkaarten verhuist van de foto naar vóór het prijsblok (vaste hoogte), op de productpagina naar vóór de prijs.

## 1.58.2

Melding: TAK-0024. Migratie 123 (positie in `PG_MIGRATIONS`): `vat_status` en `vat_checked_at` op `users` en `suppliers`.
- `verkoop/vat-checks.js`: `lookup` (VIES vragen, niets schrijven; geeft naam, adres en het adres in delen) en `record` (uitslag bij klant of leverancier bewaren). `webshop/vies.js` geeft nu ook het adres.
- Routes: `GET /api/customers/vat-lookup` (nu met adres), `POST /api/customers/:id/vat-check`, `GET /api/suppliers/vat-lookup`, `POST /api/suppliers/:id/vat-check`, `POST /api/admin/web-orders/:id/vat-check`. Klant en leverancier bewaren de uitslag bij aanmaken en bij een gewijzigd btw-nummer; een VIES-storing houdt het opslaan niet tegen (status `onbereikbaar` = nog controleren).
- Webshop: `GET /btw/` (ingelogd, 10 per minuut per bezoeker) en een optioneel veld Btw-nummer bij afrekenen voor niet-zakelijke accounts; de uitslag staat in `data.vatCheck` van de bestelling. De btw wordt nooit verlegd door dit veld.
- Frontend: `shared/vat-check.js` (klantkaart, nieuwe klant, leveranciersformulier), `storefront-checkout.js`, orderdetail in Beheer.

## 1.58.1

Melding: TAK-0017. `item_categories` kent hoogstens drie niveaus (geen migratie: `parent_id` volgt het niveau erboven). Een artikel bewaart in `stock_items.category_id` de diepste categorie; subartikelen erven die van de artikelgroep. Beheer: een categorie verhuist alleen binnen zijn niveau, tellingen lopen omhoog door de boom. Artikelformulier en bulk indelen krijgen een optionele derde keuzelijst, het artikelfilter, de Excel-export (kolom Derde categorie) en de import kennen het derde niveau. Webshop en prijsfactor nemen de namen van alle drie de niveaus mee (de diepste in de menuboom wint; staat de derde categorie niet in het menu, dan blijft het artikel onder de tweede staan en wordt de menu-indeling niet aangeraakt); vrachtregels erven van tweede en hoofdcategorie.

## 1.58.0

TAK-0015, bouwt voort op de prijslijstimport (V-30). Migratie 122: `suppliers.default_discount_pct`, `discount_note`, `price_list_mapping`; `item_suppliers.gross_price`, `discount_pct`, `price_list_at`; tabellen `supplier_discount_rules` (uitzondering per categorie of artikel), `supplier_price_lists` (historie) en `supplier_price_changes` (klaargezette prijzen).
- `supplier-price-list.js`: brutoprijs of nettoprijs, korting artikel > categorie > leverancier, ingangsdatum (vandaag of eerder = meteen, later = klaargezet en uurlijks doorgevoerd via `app.locals.supplierPricesDueAll`), handmatig aangepast, onbekende regels met voorstel op omschrijving (`links`, `creates`), vervallen artikelen (`archive`), uitgevinkte regels (`exclude`) en kolomkeuze (`mapping`, `mode: 'columns'`).
- Routes `GET|PUT /api/suppliers/:id/discount-rules` en `GET /api/suppliers/:id/price-lists`.
- Frontend `artikelen/price-list.js` en het blok *Inkoopkorting en prijslijst* in het leveranciersformulier.

## 1.57.6

Melding: TAK-0025. Verpakkingspagina `product/<slug>/<verpakking>/` (`router.get(['/product/:slug', '/product/:slug/:pack'])`): dezelfde productpagina met de verpakking gekozen, eigen titel, omschrijving, canonical, breadcrumb en JSON-LD (prijs en voorraad van de verpakking). Onbekende of voor de bezoeker verborgen verpakking = 404. `?p=<verpakking>` blijft werken en krijgt de canonical van het eigen adres. De keuzelijst op de productpagina gaat naar het eigen adres (`data-href`, zonder script blijft Kies met `?p=` werken). Sitemap: verpakkingen voor iedereen (`data.publicPackagingsOf`, alleen met bestellen aan). Webadres: `Seo.packSegmentOf`.

## 1.57.5

- Migratie 121: `stock_items.supplier_delivers`; `purchase_orders.web_order_id`, `delivery_kind`, `delivery_to`, `tracking_code`, `tracking_at`, `tracking_mailed_at` (unieke index per klantorder en leverancier, herkomst `klantorder`).
- `artikelen/supplier-fulfilment.js` (concept per leverancier uit een klantorder, aangeroepen via de nieuwe haak `webOrders.onPlaced`, ook na een offerte-bestelling), `artikelen/delivery-address.js` (afleveradres klant, magazijn of anders).
- Routes `GET /api/purchase-orders/customer-orders`, `POST …/customer-orders/generate`, `POST /api/purchase-orders/:id/approve-send` (bestellen en mailen in één stap, kopie via bcc) en `POST …/:id/tracking` (mail naar de klant via `sendSupplierTracking`); `PUT /api/purchase-orders/:id` neemt `delivery` aan; `PUT /api/stock/items/:id/supplier-delivers`.
- De PDF toont het afleveradres en ons klantnummer bij de leverancier; zonder leveranciersnummer staat de interne artikelcode in de kolom. Bestellingen die niet naar ons magazijn gaan tellen niet mee als voorraad onderweg.

## 1.57.4

- Webshopbestellingen: `ship` accepteert `reasons` (`voorraad_klopte_niet` met `actualStock` = voorraadcorrectie vóór de zending in dezelfde transactie, of `onvoldoende_voorraad`); `data.backorderLog` en `backorderLog` in de bestelling; orderdetail met kolom Te leveren nu en redenkeuze.
- Pakbon per zending via `POST /api/admin/web-orders/:id/packing-slip` met `shipmentId`; tweede en volgende zending heet Nalevering en toont alleen de regels van de zending.
- Bestelvoorstel: `webOrders.backorderDemand` (alleen lezen) en `reorderProposal({ backorders })`; kolom Backorder in tabel en Excel, per regel bij de automatische voorstellen. Geen migratie.

## 1.57.3

- Webshopbestellingen: `ship` accepteert `reasons` (`voorraad_klopte_niet` met `actualStock` = voorraadcorrectie vóór de zending in dezelfde transactie, of `onvoldoende_voorraad`); `data.backorderLog` en `backorderLog` in de bestelling; orderdetail met kolom Te leveren nu en redenkeuze.
- Pakbon per zending via `POST /api/admin/web-orders/:id/packing-slip` met `shipmentId`; tweede en volgende zending heet Nalevering en toont alleen de regels van de zending.
- Bestelvoorstel: `webOrders.backorderDemand` (alleen lezen) en `reorderProposal({ backorders })`; kolom Backorder in tabel en Excel, per regel bij de automatische voorstellen. Geen migratie.

## 1.57.2

Document inlezen bij ontvangst (TAK-0021, migratie 120 `purchase_order_documents`): de lezer (`order-reader.js`) geeft nu ook `ean` per regel, `freightAmount` en documentsoort proforma, met de netto prijs na korting, en leest met `kind: 'freight'` een vrachtfactuur (vervoerder, nummer, datum, bedrag). `order-matching.js` koppelt zeker op leveranciersnummer, code, EAN en oud nummer/fabrikantcode (`stock.aliasMap`), een exacte omschrijving is voortaan alleen een voorstel (`sure` false). Nieuw `artikelen/order-documents.js`: PDF's bij een order (gecontroleerd met `inspectSlip`, versleuteld, `/api/purchase-orders/:id/documents`). `POST /api/purchase-orders/:id/read-invoice` vergelijkt een factuur met de bon (schrijft niets), `POST /api/purchase-orders/:id/apply-invoice` zet bevestigde prijzen door op de orderregel, de ontvangen lagen (`stock.reviseLayerCost`: verkocht houdt zijn kostprijs) en de inkoopprijs van het artikel (alleen bij de nieuwste ontvangst). Testdata met een document bij de ontvangstbon.

## 1.57.1

Ontvangstbon (TAK-0020, migratie 119): `purchase_orders.freight_amount` en `freight_note`; een ontvangst via `createReceived` (POST `/api/purchase-orders` met `receiveNow`) krijgt `origin` `ontvangst` en neemt `freight {amount, note}` aan, dat binnen dezelfde transactie via `freight.applyManual` over de ontvangen lagen wordt verdeeld (bron handmatig). `GET /api/purchase-orders` filtert op `origin`, `from` en `to`; de order geeft `freight` (bedrag in de kostprijs, bron, vrachtfacturen). Nieuw `POST /api/purchase-orders/:id/freight-invoices` (recht voorraad) boekt een vrachtfactuur op de ontvangen lagen van de order. Testdata met een ontvangstbon.

## 1.57.0

Vracht in de FIFO-kostprijs (TAK-0018, migratie 118): `stock_layers` krijgt `freight_unit_cost`, `freight_amount` en `freight_source` (geschat, handmatig, factuur); de kostprijs van een afboeking, de voorraadwaarde en de gemiddelden van de voorraadtelling rekenen met inkoopprijs plus vracht. Tabellen `freight_invoices` en `freight_invoice_layers`; vrachtregels op `stock_items` en `item_categories` (`freight_mode|pct|per_qty|unit`); instelling `freightSettings` (standaardpercentage, eenheden met laadmeters). Nieuw `artikelen/freight.js` (verdeling: percentage-regels eerst, de rest naar laadmeters, anders naar inkoopwaarde; totaal klopt op de cent) met routes `/api/stock/freight/*`, `/api/stock/items/:id/freight` en `/api/stock/categories/:id/freight`. Een latere factuur wijzigt alleen wat nog op voorraad is; wat al verkocht is behoudt zijn kostprijs. `stock_items.transport_cost` volgt de laatste levering. Verkoopprijzen worden niet automatisch aangepast. Testdata met een vrachtfactuur.

## 1.56.9

TAK-0010 deel 2. Migratie 117: `item_packagings.parent_id` en `parent_qty` (nullable, alleen toevoegen). `factor` blijft het aantal basiseenheden en wordt bij een verpakking van een verpakking afgeleid (factor van de onderliggende × aantal), dus afboeken (`stockQtyOf`/`stockLinesOf`) en de vorige appversie werken ongewijzigd. `sanitizePackagings` weigert een kring, een onbekende onderliggende verpakking en meer dan drie niveaus. `GET|PUT /api/stock/items/:id/packagings` geven daarnaast `onHand`, per verpakking `stock` (voorraad ÷ factor, naar beneden), `costPrice` (kostprijs × factor, alleen tonen) en `parentCode`, en `breakdown` (uitsplitsing, `breakdownOf`). Scherm: kolom Bestaat uit, Voorraad en Kostprijs in het blok Verpakkingen. Tests: `packagings.test.js`, `packaging-cart.test.js`.

## 1.56.8

TAK-0010 deel 1. Verpakkingscode tot 40 tekens (letters, cijfers en - . / +; `@` blijft verboden). Productkaarten in categorie- en zoeklijsten krijgen een keuzelijst Verpakking (`packagingsForMany` in storefront.js: één prijsberekening per pagina via `priceCart`, alleen actieve verpakkingen die voor de klantgroep zichtbaar zijn); `storefront-sub-items.js` past prijs, voorraadlabel en winkelwagencode direct aan. `webshop/pack-price.js` rekent prijs per stuk, percentage en voordeel; de regel staat ook op de productpagina na het kiezen. Geen migratie.

## 1.56.7

Voorraadweergave per artikel (Melding: TAK-0011, stap 1: per artikel; de artikelgroep volgt later).
- Migratie 116: `stock_items.stock_display` (standaard `auto`) en `stock_display_days`.
- `webshop/stock-display.js`: vaste statussen, controle (`sanitize`) en tekst (`displayOf`); `sanitizeItem` en `saveDetails` slaan ze op, de artikel-API geeft ze terug.
- Productpagina en productregel tonen de gekozen tekst; bij nalevering, niet leverbaar en samengesteld vervalt de standaard levertijdregel. Bij `auto` verandert niets.
- Artikelformulier: keuzelijst "Voorraadweergave in de webshop" met dagenveld bij nalevering.

## 1.56.6

- Artikelformulier (`artikelen/categories.js`, `index.html`): optie `+ Nieuwe hoofdcategorie…` en `+ Nieuwe tweede categorie…` (alleen met recht `beheer`) met een naamveld op dezelfde pagina; gebruikt `POST /api/stock/categories` (dubbele naam binnen dezelfde bovenliggende categorie geeft 409). Enter bewaart, Escape annuleert. Melding: TAK-0016.

## 1.56.5

Melding: TAK-0012. Migratie 115: kolommen op `suppliers` (code, website, postcode, plaats, land, ophaaladres, bestel-e-mail, taal, KvK, btw, bank, IBAN, BIC, crediteurnummer, valuta, betaaltermijn, vooruitbetaling, aanbetaling, minimaal bestelbedrag, productie- en transporttijd, Incoterm, franco-grens, klantnummer) en de tabel `supplier_contacts`. Het bestaande veld `address` blijft het veld straat; bestaande leveranciers krijgen een code, land Nederland, valuta EUR, het algemene e-mailadres als bestel-e-mailadres en hun contactpersoon als eerste regel. `sanitizeSupplier` controleert de velden; zonder die velden in de aanroep (MCP, import, testdata) gelden de standaarden. Inkooporder-mail gebruikt `orderEmail` vóór `email`. Frontend: formulier in blokken met een tabel voor contactpersonen.

## 1.56.4

- `GET /api/customers/vat-lookup?vatNumber=` (recht `klanten`, limiet `vies-klant`) geeft status en bedrijfsnaam uit `vies.check`; het klantformulier en de klantkaart (`wireVatLookup` in `klanten.js`) vullen een lege bedrijfsnaam of bieden *Voorgestelde bedrijfsnaam gebruiken* aan.
- Webshop `POST /account/zakelijk/`: bij een geldig btw-nummer met een afwijkende naam komt eerst een keuze (`viesChoice` `vies`|`keep`); er wordt niets stil overschreven. Limiet `vies-winkel` per bezoeker. Het adres komt niet mee: dat blijft de PDOK-controle.

## 1.56.3

Voorraadlijst, bulkselectie: `archivable` sluit artikelgroepen uit; na het archiveren van subartikelen archiveert `groupsToArchive` de groep alleen als er geen actief subartikel overblijft. Melding: TAK-0009.

## 1.56.2

Melding: TAK-0005 (deel 4).
- `CATALOG_SQL` (storefront-data.js) en `ROWS_SQL` (price-factor.js): een artikel met `category_id` krijgt als categorienamen [tweede, hoofd] uit `item_categories`, anders geldt de categorie van het webshopproduct of `shop_categories` zoals voorheen. `placeIn` zoekt de diepste plek in het menu; staat de tweede categorie niet in het menu, dan komt het artikel in Overig van de hoofdcategorie of als losse categorie.
- Het menu (`shop_content`, tree) wordt niet gewijzigd.
- Een uitgezette categorie blokkeert alleen een nieuwe keuze; artikelen die er al in staan blijven in de webshop onder die categorie (zoals bij Beheer > Categorieën is beschreven: uitzetten laat de artikelen staan). Wil je ze verplaatsen, deel ze opnieuw in.
- Let op: een artikel met eigen categorie volgt voor de prijsfactor per categorie nu die categorie; de verkoopprijs kan daardoor bij de eerstvolgende automatische herberekening veranderen.

## 1.56.1

Melding: TAK-0005 (deel 3).
- `POST /api/stock/categories/assign` (recht voorraad, alles of niets, hoogstens 500): artikelen in één tweede categorie zetten; een subartikel volgt zijn artikelgroep, een artikelgroep neemt zijn subartikelen mee.
- Artikellijst: categoriefilter (alle, zonder categorie, per hoofd- of tweede categorie), bulkbalk met twee keuzelijsten, export met twee categoriekolommen (autofilter nu t/m kolom W).
- Excel-import: kolommen Hoofdcategorie en Tweede categorie worden op naam herkend (beide of geen), verandering staat in het overzicht.
- Dashboardtaak `zonder-categorie` (`itemCategories.countWithout`), met link naar `artikelen/?zonderCategorie=1`.
- `fillForm` negeert een trager antwoord van een eerdere aanroep.

## 1.56.0

Melding: TAK-0005 (deel 2 van 5). `stock_items.category_id` (migratie 114) wordt gebruikt: `categoryId` in de artikel-API (aanmaken, wijzigen, lijst, detail); validatie in `stock.js` (`categoryProblem`: tweede categorie van de eigen omgeving, niet uitgezet). Verplicht in `POST` en `PUT /api/stock/items` (niet bij alleen archiveren en niet bij subartikelen); noodschakelaar `ITEM_CATEGORY_REQUIRED=0`, in de tests standaard uit. Subartikelen erven bij aanmaken (`setSubItems`), bij een wijziging van de artikelgroep en bij samenvoegen. Daarnaast uit de review van deel 1: de startinrichting controleert op een lege lijst binnen de transactie en slaat dubbele hoofdcategorieën over; een gelijktijdige dubbele naam geeft 409 in plaats van 500.

## 1.55.9

Melding: TAK-0005 (deel 1 van 5). Migratie 114: tabel `item_categories` (twee niveaus, `parent_id` leeg = hoofdcategorie) en kolom `stock_items.category_id` (nog leeg en niet verplicht). `artikelen/item-categories.js`: opslag en routes `/api/stock/categories` (lijst met aantal artikelen en teller zonder categorie, aanmaken, wijzigen/verplaatsen/uitzetten, verwijderen alleen als leeg, eenmalige startinrichting uit de bovenste twee niveaus van het webshopmenu). Tabblad Categorieën in Artikelen (Beheer). Testdata en tests bijgewerkt.

## 1.55.8

Nieuwe kolom `stock_items.transport_cost` (migratie 113, NUMERIC(14,4), leeg = 0). Veld `transportCost` in de artikel-API (opslaan, wissen, validatie), het artikelformulier, de Excel-import en -export; een nieuw subartikel neemt de waarde van de artikelgroep over. Het bedrag wordt alleen vastgelegd en heeft nog geen invloed op marge, prijsfactor of voorraadwaarde. Melding: TAK-0007.

## 1.55.7

Melding: TAK-0004 (opvolging op de review). `ArtikelenNew.create` laadt eerst de categorielijst voordat de categoriecontrole draait; alleen het aanmaken zelf staat in de try, zodat een fout daarna (afbeelding, PDF, openen) nooit tot een tweede aanmaak (409) leidt. Test: `nieuw-artikel-formulier.test.js`.

## 1.55.6

- Nieuwe koppeling met de DPD Shipper Webservice (REST): `webshop/dpd.js` (inloggen met bewaard token, storeOrders met A6-PDF, volgcode uit `parcelLabelNumber`, leesbare foutmeldingen) in de bestaande labelhaak; `createApp({ dpdFetch })` voor tests.
- Instellingen `dpd` (Delis ID, depot, afzender, testmodus) en geheim `dpdPassword` (`internal`, `liveOnly`, alleen hoofdtenant) via `GET|PUT /api/admin/dpd` en `POST /api/admin/dpd/test`; Beheer-sectie `dpd` in groep Koppelingen.
- Gewicht per zending naar verhouding van het bestelde gewicht (hoogstens 31,5 kg), product B2B bij klantgroep zakelijk, anders B2C. Geen migratie.

## 1.55.5

Melding: TAK-0004. Het formulier "Nieuw voorraadartikel" (`#new-form`) is vervangen door een nieuw-modus van het artikelscherm (`#edit-form`, klasse `is-new` op `#v-item`, adres `?nieuw=1`): één formulier voor nieuw en bewerken (`itemFields` in artikelen.js). Blokken die een bestaand artikel nodig hebben (leveranciers, verpakkingen doos/pallet, subartikelen, Past bij, mutaties) staan pas na opslaan open. De gekozen afbeelding en PDF's worden vastgehouden en direct na `POST /api/stock/items` geüpload (`ArtikelenNew.create`, `ArtikelenDocuments.uploadPending`). Geen backendwijziging.

## 1.55.4

- `frontend/artikelen/collapsible.js` (+ CSS): kop als knop (`aria-expanded`), samenvatting uit de tabelrijen/tekst, keuze per gebruiker in localStorage (`aquatech_artikel_blok:<gebruiker>:<blok>`). `ArtikelenCollapsible.attach(section, summarize)` is bruikbaar voor andere blokken.
- Melding: TAK-0006

## 1.55.3

- `frontend/shared/description-format.js` (UMD): `## kop` = h3, `**vet**` = strong, regel met `*`, `-` of `•` = lijstpunt, lege regel = alinea. Productpagina (`detailsSection`), meta-omschrijving, JSON-LD en productfeed gebruiken het (`toHtml`/`toPlain`). Oude teksten blijven werken.
- Artikelscherm: `artikelen/description-editor.js` met opmaakknoppen en voorbeeld onder het veld.
- Melding: TAK-0003

## 1.55.2

- Nieuwe Beheer-sectie `visma` (`beheer/visma.js`, groep Koppelingen, hoort bij de module Visma via `configuration.sections`) met status, verbinden/verbreken, bediening, toestemmingen, app-gegevens en de formulieren voor artikelen, betalingstermijn en automatisch doorsturen.
- Facturen > Visma toont nog de status, *Nu doorsturen* en het logboek, met een verwijzing naar Beheer.
- De terugkeer na het verbinden (`/api/visma/callback`) gaat naar `beheer/#visma`; meldingen en monitoringteksten verwijzen naar de nieuwe plek. Geen API- of databasewijzigingen.

## 1.55.1

Artikelscherm: het blok Afbeelding (`#d-image`) is van onderaan het scherm verplaatst naar de rechterkolom in het formulier, onder Prijzen en prijsbepaling. Functies en element-id's ongewijzigd. Melding: TAK-0006.

## 1.55.0

`shared/pager.js`: klikluisteraar (capture) op het document; een klik in de eerste cel van een rij met precies één selectievakje zet dat vakje om en stopt de klik (`selectBoxFor`), alleen in `table.grid` zonder `data-no-select-click` en niet na tekst selecteren. Links, knoppen en labels in de cel blijven werken. Test in `pager.test.js`.
`artikelen/bulk.js`: `applyToggle` zet groep en subartikelen samen aan/uit; selectie van ingeklapte subartikelen blijft bewaard; halfvol vinkje bij een deel.
Let op: subartikelen van een gekozen groep tellen mee voor de grens van 100 bij archiveren.

## 1.54.9

OAuth-toestemming van de AI-koppeling: vernieuwingstoken 30 → 180 dagen; de toestemming (`expires_at`) schuift bij elke vernieuwing 180 dagen op in plaats van een vaste 90 dagen vanaf het koppelen. Intrekken, wachtwoordwijziging (vingerafdruk) en rotatie met hergebruikdetectie blijven ongewijzigd.

## 1.54.8

`GET /api/admin/ai-connector/tools` (recht `beheer`) geeft `createMcpTools().catalog()`: naam, titel, korte omschrijving, soort (`TOOL_KINDS`: lezen, concept, schrijft), scopes en rechten. Tabel in Beheer onder de AI-koppeling. Een nieuwe tool moet in `TOOL_KINDS` (test bewaakt dat).

## 1.54.7

Melding: TAK-0001. Tool `status_opvragen` met soort `bestelling` zonder nummer geeft een overzicht (`status`, standaard `nieuw`; `maxResultaten` tot 50, oudste eerst) via `mcpLookups.webOrderList`. Zelfde recht als de status op nummer (`beheer`).

## 1.54.6

Artikelscherm: blok Subartikelen met opties (Optie, + Optie, Opties bijwerken); knop en dialoog Samenvoeging ongedaan maken uit de interface gehaald. Bewaking: `test/artikelgroep-weergave.test.js`.

## 1.54.5

- Fout hersteld: `renderItem` in `artikelen.js` zocht `#d-articleGroup-note`, terwijl `index.html` `d-parent-note` had (restant van de hernoeming naar artikelgroep). Daardoor stopte het tekenen van elk artikel vóór het blok Subartikelen. Id aangepast; `test/artikelen-element-ids.test.js` bewaakt alle `$('#id')`-zoekacties van Artikelen.
- `splitName` (samenvoegen) rekent een losse x of × tussen twee maten tot de maat (`formatMeasure`: "50 × 25 × 50 mm"); migratie 111 herstelt bestaande waarden (`sub_values`, `attributes`), de naam van subartikelen en losse "x x" in namen. Codes blijven ongewijzigd.
- Migratie 112: `stock_items.shop_categories` (JSON-lijst met namen uit het menu). Een gekoppeld webshopproduct met categorieën gaat voor (`storefront-data.js`, `price-factor.js`). `GET /api/stock/shop-categories?name=` geeft het menu en een voorstel (`artikelen/shop-category.js`); `POST|PUT /api/stock/items` nemen `shopCategory` aan en weigeren een naam die niet in het menu staat.
- Artikelgroep: veld *Subartikel toevoegen* (een waarde per kenmerk) boven de tabel; de lijst staat klein naar groot.
- Nieuw artikel: webshopcategorie verplicht zodra het geen concept is, voorgevuld uit de naam.

## 1.54.4

- Structurele hiaat H-10. Migratie 110: tabel `mail_outbox` (bericht versleuteld, status wacht/verstuurd/mislukt, pogingen, volgende poging). Nieuw `platform/mail-outbox.js`: `mailer.send(bericht, { retry: true })` bewaart een bericht bij een tijdelijke fout (ETIMEDOUT, ECONNECTION, ESOCKET, EDNS, Graph throttling of -fout, SMTP 4xx; geen TLS-fout) en probeert het na 5 min, 30 min, 2 u en 6 u opnieuw (elke 5 minuten een ronde vanuit `main`). Een blijvende fout (geen mailserver, ongeldig adres, 5xx) gaat zoals altijd als fout naar de aanroeper. Een vol dagmaximum wordt ook bewaard: het bericht wacht 6 uur en telt dan niet als poging (hoogstens 3 dagen). Na de laatste poging staat het bericht op `mislukt` en meldt Bewaking (sleutel `mail-outbox`, sluit na een week zonder nieuw mislukt bericht). Het bericht wordt na verzenden of mislukken gewist; de regel blijft 14 dagen.
- Alleen aanroepen die `retry: true` meegeven worden bewaard: bestelbevestiging, verzendmail, betaalherinnering en andere klantmails van de webshop, factuurherinneringen en seizoensherinneringen. Schermen waar iemand het resultaat wil zien (testmail, offerte of factuur versturen) geven nog steeds direct een fout.
- Test: `test/mail-outbox.test.js`.

## 1.54.3

- `tools/load-measure.js`: de schaal wordt vooraf tegen de vaste lijst `SCALES` gecontroleerd en alleen die vaste naam komt in het log; het pad van `--out` wordt niet meer gelogd. Lost de CodeQL-melding *Log injection* (invoer van de opdrachtregel in de console-uitvoer) op. Alleen een ontwikkelhulpmiddel, geen effect op de app.

## 1.54.2

- Structurele hiaat H-09. Nieuw `shared/money.js` (afronden op hele centen, `allocate` verdeelt zonder centenverlies, `vatOf`), ADR 0009 en `test/money.test.js` (eigenschapstest: afronding is spiegel en idempotent, kernen gelijk aan `Money.round`, factuurtotalen sluiten). De afronding in `quote-core.js` en `invoice-core.js` rondt half van nul af (1,005 wordt 1,01 in plaats van 1,00); de kernen houden een eigen kopie zodat ze afhankelijkheidsvrij blijven.

## 1.54.1

- Structurele hiaat H-19. Nieuw `src/config.js`: lijst van alle omgevingsvariabelen die de server leest (type, standaard, uitleg, geheim ja/nee) met `readConfig` (controle) en `describeConfig` (opstartlogregel zonder geheimen, paden of adressen). `server.js` controleert ze bij het opstarten: een ongeldige `PORT` stopt de start, andere foute waarden (bijvoorbeeld `PG_POOL_SIZE=99`, `PG_TENANT_RLS=nee`) komen als waarschuwing in het log in plaats van stil terug te vallen op de standaard.
- `test/config.test.js` laat falen als `src/` een variabele leest die niet in de lijst staat. De code leest de variabelen nog zelf uit `process.env`; dat omzetten is bewust niet gedaan (tests geven eigen `env` mee).

## 1.54.0

- Structurele hiaten H-06 en H-18. Nieuwe test `module-boundaries.test.js` (`tools/module-boundaries.js`, baseline `module-boundaries-baseline.json`): een nieuwe verbinding tussen twee mappen onder `src/` laat de test falen; de lijst wordt alleen korter.
- `npm run coverage` draait de testsuite met dekkingsrapport (alleen rapporteren, geen drempel). In CI aanzetten vraagt een wijziging van `ci.yml`, die de eigenaar zelf merget.
- Layoutcheck: de shopschermen van bezoeker en klant gaan op 1440 px ook door axe-core (WCAG 2.0 A en AA, alleen ernstige en kritieke schendingen; `axe-core` als devDependency van `tests/layout`). De bestaande contrastbevindingen staan in `tests/layout/baseline.json`.
- ESLint is bewust niet toegevoegd: de typecontrole en codestijltest dekken ongedefinieerde en ongebruikte namen al grotendeels, en een extra linter met baseline levert te weinig op voor een nieuwe dependency.

## 1.53.9

- Backorders, Te picken, orderpick-lijst en historie lopen via de databasepool (`fulfilment.planAsync`, `listHistoryAsync`).
- `/api/admin/users` (zoeken, groep, rol, limit/offset, total) en `/api/stock/movements` (offset, total) pagineren op de server; Beheer en Artikelen laden met Meer laden.

## 1.53.8

- Lastmeting (`tools/load-measure.js`) heeft `--schaal klein|middel|groot` (`tools/load-scale.js`): vult het testschema met extra voorraadartikelen, mutaties, bestellingen, auditregels, historie en gebruikers, zodat zware routes zichtbaar worden.
- Via `db.async` (pool): `GET /api/stock`, `/api/stock/articles`, `/api/stock/reorder`, `/api/stock/movements`, `/api/stock/shop-products`, `/api/stock/code-conversion`, `/api/admin/web-orders`, `/api/admin/audit` en `/api/admin/users`. Nieuwe `…Async`-varianten naast de synchrone functies (`stock.listAsync`, `articleChoicesAsync`, `reorderProposalAsync`, `movementsAsync`, `orders.listAsync`, `store.listAuditAsync`, `listUsersAsync`, `codeGroups.aliasesByItemAsync`, `codeConversion.proposalsAsync`); de SQL staat op één plek per functie.

## 1.53.7

- `wal-setup.sh`: elke `ALTER SYSTEM` in een eigen `psql -c` (meerdere in één aanroep vormen één transactie, wat PostgreSQL weigert); ook het terugdraaien wist de instellingen nu echt. De nagebootste docker in de test weigert dit nu net als PostgreSQL.

## 1.53.6

- WAL-archivering (H-04): `compose.wal.yml`, `deploy/apps01/wal/` (`wal-setup.sh`, `wal-backup.sh`, `pitr-restore.sh`, systemd-timers) en servertaak 024; dagelijkse versleutelde basisback-up, wekelijkse herstelproef in een wegwerpdatabase en `db-local.sh restore-pitr`.
- `platform/wal-archive.js` leest de statusbestanden; nieuwe bewakingscontrole `wal-archivering`.

## 1.53.5

Structureel hiaat H-01/H-08 (synchrone databaselaag), eerste stap. Nieuw: `tools/load-measure.js` meet per leesroute de antwoordtijd en de vertraging van de hoofdthread (testdata, Excel-uitvoer, `--pool 0|5` om met en zonder pool te vergelijken). `GET /api/kpis` (alle tegels tegelijk via `db.async`) en `GET /api/tasks` (`workorders.listToSchedule`, `invoices.unsentDeposits`, `webOrders.listUnprocessed` nu async) blokkeren de hoofdthread niet meer. Op de lege testdata daalde de vertraging van de hoofdthread (p99) van 24 naar 13 ms (kpis) en van 38 naar 10 ms (tasks). Meting voor en na: `doorlichting/lastmeting-voor-2026-11-30.xlsx` en `lastmeting-na-2026-11-30.xlsx`.

## 1.53.4

- Uitrolvenster (H-02): `policy.json` krijgt `windowEnabled|windowStart|windowEnd`; `update.sh` wacht met een automatische uitrol buiten het venster, `PUT /api/admin/system-update/window` + scherm in Beheer.
- Proefrun van migraties (H-03): `migration-dry-run.sh` laat het nieuwe image de migraties draaien op een wegwerpkopie van de nieuwste dump vóór de onderhoudsmodus; falen of te lang duren stopt de uitrol. Servertaak 023 installeert beide scripts.
- Migratiebeleid vastgelegd met een test (`migration-policy.test.js`) en `lock_timeout` van 300 s in migraties.

## 1.53.3

- Typecontrole uitgebreid naar `server.js`, `store.js` en twaalf andere bestanden (baseline van 100 naar 85 bestanden).
- Fix: het opruimen van achtergebleven tijdelijke schema's (`dropStaleScratch`) gebruikte een niet-bestaande variabele (`database`) en faalde elk uur.
- Typebeschrijvingen rechtgezet die niet klopten met de code (levertijden, pakbon per zending, voorraadmeldingen, offerte naar bestelling, bewaking).

## 1.53.2

Tweede stap van de stapsgewijze typecontrole: alle `*-routes.js`-bestanden en nog 16 andere bestanden doen nu mee met `// @ts-check` (de lijst `tools/typecheck-baseline.json` is korter: 100 bestanden over).
- `src/express-types.d.ts` (alleen typen) vult het Express-verzoek aan met wat `server.js` erop zet (`req.tenantId`, `req.user`, …), zodat de routebestanden die kennen.
- JSDoc-typen van middleware (`createRateLimiter` e.a.) en enkele resultaatvormen rechtgezet; geen gedragswijziging.

## 1.53.1

Ongeveer 45 nieuwspunten in `frontend/nieuws/releases.js` hadden de doelgroeptag achter de tekst (`... [voorraad]`) in plaats van als `for:`, waardoor de tag in de tekst stond en iedereen het punt zag. Eenmalig rechtgezet. De releaseguard (`audienceOnlyChange`) accepteert alleen die ene omzetting; `checkFragments` weigert voortaan een fragment met een tag achter de tekst.

Tags die geen recht zijn (`updates`, `webshop`, `offline`) zijn omgezet naar een bestaand recht (`beheer`, `beheer`, `werkorders`), want anders zag alleen een hoofdbeheerder die punten. `checkFragments` weigert voortaan een onbekend recht in een fragment.

## 1.53.0

Stapsgewijze typecontrole van de backend zonder herschrijving: `// @ts-check` + JSDoc, `typescript`/`@types/*` alleen als devDependency, geen bouwstap, de runtime verandert niet.
- `tsconfig.json` (`allowJs`, niet strikt; `checkJs` uit: een bestand doet mee met `// @ts-check` bovenaan). 125 bestanden worden al gecontroleerd, de rest staat in `tools/typecheck-baseline.json` (alleen korter maken).
- `tools/typecheck.js` (`npm run typecheck`) en `test/typecheck.test.js` (onderdeel van `npm test`, dus geen aanpassing van de CI-workflow): elk bestand buiten de lijst heeft de pragma, `tsc --noEmit` vindt geen fouten.
- Datamodel: `src/database/row-types.js` wordt uit het schema gegenereerd (`npm run row-types`, de test controleert dat het bestand klopt) met een `@typedef` per tabel; gebruik als `Partial<import("../database/row-types").StockItemsRow>`. Eerste gebruik: artikel-, factuur-, werkorder- en webbestelrijen.
- JSDoc-typen van enkele kernbestanden (stock, invoices, workorders, web-orders, table-rows) gecorrigeerd waar ze niet bij de code pasten.

## 1.52.9

- Migratie 109: `work_order_offers.responded_by_id` bewaart het account van de aanvrager; bevestigen (`approve`) zoekt de eigenaar eerst op dat id, daarna op naam en anders de oudste beheerder (audit 1.47.8, FU-34 deel 2).
- `restoreAll` (hersteltest Drive en noodherstel) logt een waarschuwing als de back-up een oudere schemaversie heeft en er gegevensmigraties zijn die voor de teruggezette rijen niet worden uitgevoerd (`dataMigrationsBetween`); het draaiboek in `deploy/apps01/README.md` zegt wat dan te doen (TE-07, eerste stap; volledig meemigreren blijft een open punt).

## 1.52.8

- `create` en `update` van artikelen controleren met `codeFitsGroups` dat de code begint met MERK.SOORT (of SOORT zonder merk) van de gekozen soort, gevolgd door niets, een punt of een streepje; anders 409 op `code` (audit 1.47.8, FU-21).
- `applyItemImport` zet nieuwe artikelen op `shopSync: false` (concept) tenzij de invoer anders zegt (FU-20).
- Migratie 108: `created_at` van `main_groups`, `sub_groups`, `item_aliases` en `item_documents` is `timestamptz` (DB-04); alle nog niet gevalideerde foreign keys en controles worden gevalideerd, een constraint waarop bestaande rijen niet voldoen blijft NOT VALID met een melding (DB-06).
- `update.sh` maakt de back-up vooraf met `docker compose run --rm` (database wordt meegestart) als de back-up in de draaiende app mislukt (TE-13, servertaak 022 installeert het script opnieuw).
- Nieuwe bewakingscontrole `proxy`: waarschuwing als `TRUSTED_PROXIES` ontbreekt op een server met updatescript (BV-15).

## 1.52.7

- `applyItemImport` en `applyPriceList` zijn asynchroon en geven na elke 25 regels de eventloop vrij; de artikelimport werkt de open werkorders één keer bij voor alle nieuwe codes (`create` met `resync: false`, daarna één `resyncOpen`) in plaats van na elk artikel (audit 1.47.8, TE-06).
- Instelling `backupKeepDays` (wijzigen en terugzetten) vraagt een hoofdbeheerder (403 `forbidden`); de bewakingscontrole `back-up` meldt een waarschuwing bij bewaartermijn 0 in plaats van de controle over te slaan (BV-07).
- Migratie 107: `stock_reservations` krijgt een eigen `id` als primaire sleutel (DB-05) en indexen met `tenant_id` vooraan op `invoices.quote_id`, `stock_items.main_group_id` en `item_together.other_id` (DB-07).

## 1.52.6

- FU-18: mutatie en inkoopprijs met `Idempotency-Key` en uitgezette knop; het bewerkformulier wordt alleen herladen als er geen niet-opgeslagen invoer is (verkoop- en inkoopprijs blijven actueel).
- FU-22: `item_aliases` en `item_documents` als onderliggende rijen van een artikel bij Terugzetten uit back-up; een test legt de lijst naast wat `stock.removeRow` wist.
- FU-23: `purgeStaleDrawings` slaat tekeningen over die na indienen zijn gewijzigd of waarvan de aanvrager een niet-concept offerte heeft.

## 1.52.5

- `POST /api/workorders/:id/send` neemt de knoptekst en het standaardonderwerp (alleen als er geen onderwerp wordt meegestuurd) uit `DocText` (`appointment.subject`, `appointment.button`) in de documenttaal van de gekoppelde klant (audit 1.47.8, FU-29). De voorinvulling in het verstuurvenster (`werkorders/appointment.js`), de openbare afspraakpagina en het klantportaal blijven nog Nederlands.

## 1.52.4

- Archiefvinkje (Plannen, Werkorders, Webshopbestellingen), Artikelen > Teksten en Te picken beperken "alles selecteren" tot `AquatechPager.shownIds` (audit 1.47.8, FU-31). Klanten blijft zoals het was: die tabel toont de hele serverpagina.

## 1.52.3

- Inloggen en de openbare klantlinks raadplegen de bestaande sessie niet meer in de vroege API-poorten, zodat de afscherming van een andere organisatie het opzoeken van het account of de offerte niet blokkeert (audit 1.47.8, FU-33).

## 1.52.2

- FU-34: `registerOutsourcingRoutes` krijgt `onWorkOrderCreated` (= `stock.onWorkOrderChange`) en roept die aan na aannemen en bevestigen. De eigenaar bij bevestigen wordt nog op weergavenaam gezocht (een vaste aanvrager-id vraagt een migratie; blijft open).

## 1.52.1

- FU-35: het scherm stuurt `countedAt` mee; de server begrenst dat tot het bevriezen en nu (`record` in stock-counts.js).

## 1.52.0

- FU-37: `returnableLines` biedt alleen regels met een `itemId` aan; `complete` filtert een lege `itemId` uit de voorraadquery.

## 1.51.9

- TE-10: `POST /api/quotes` met status akkoord roept `afterAccepted` aan; in `onAccepted` (server.js) vangt elke stap zijn eigen fout op.

## 1.51.8

- TE-09: `createReceived` weigert een gelijk documentnummer van dezelfde leverancier met 409 `duplicate_document` (`allowDuplicate: true` bevestigt); het scherm stuurt een `Idempotency-Key` per inboekpoging mee.

## 1.51.7

- FU-32: de portaalroute voor een afspraakreactie roept dezelfde `notifyResponse` aan als de openbare link (teruggegeven door `registerWorkOrderRoutes`).

## 1.51.6

- FU-24: `fromWorkOrder` telt alleen gekozen offerteregels als "al in de offerte"; een verbruikte niet-gekozen optie wordt meerwerk.

## 1.51.5

- Klantimport (audit 1.47.8, FU-28): de controle laadt ook gearchiveerde klanten en meldt een regel die een gearchiveerde klant raakt als fout.

## 1.51.4

- Aanvalsanalyse 1.50.4, AV-11 deel 2: servertaak `021-aparte-databaserol` (`deploy/apps01/runtime-role.sh` + `compose.runtime-role.yml`). Maakt `aquatech_runtime` (LOGIN, NOSUPERUSER, NOCREATEROLE, NOBYPASSRLS, lid van `aquatech_app`, CONNECT en CREATE op de database) met een nieuw wachtwoord in `secrets/database-url-runtime`, zet `compose.runtime-role.yml` in `COMPOSE_FILE` (de eigenaar alleen als `DATABASE_MIGRATE_URL_FILE`), start de app opnieuw en controleert dat hij healthy is en als `aquatech_runtime` verbindt; anders terug. Pas daarna verliest `aquatech` `CREATEROLE` (ook in `local-db.sh` bij het inrichten).
- Test: `test/runtime-role-script.test.js` (nagebootste docker).

## 1.51.3

- Aanvalsanalyse 1.50.4, AV-11: met `DATABASE_MIGRATE_URL(_FILE)` migreert de app bij de start als eigenaar van het schema op een eigen verbinding, die daarna sluit. Daarna draait alles met de rol uit `DATABASE_URL`. Die rol krijgt alleen SELECT/INSERT/UPDATE/DELETE en een policy `aquatech_runtime` (alles doorlaten voor systeemwerk); beperkte verzoeken blijven `SET ROLE aquatech_app` doen. Een SQL-injectie kan zo geen tabellen, policies of rollen meer wijzigen en `RESET ROLE` geeft nooit meer eigenaarsrechten (`openPgAsRuntime`, `grantRuntime` in pgdb.js).
- Zonder migratie-URL verandert er niets: `DATABASE_URL` blijft de eigenaar. `backup.js restore-into` en `noodherstel` verbinden altijd als eigenaar (`openDatabase(env, { owner: true })`), want ze legen de tabellen met TRUNCATE.
- Test: `test/runtime-role.test.js`.

## 1.51.2

- Audit 1.47.8 TE-14: `visma.pushInvoice` loopt nu in dezelfde wachtrij per omgeving als `run`/`sync` (intern `pushInvoiceNow`).

## 1.51.1

Beheer > Gebruikers (`beheer/beheer.js`, `beheer/index.html`) verbergt accounts met een rol van het soort klant, krijgt een zoekveld (naam of gebruikersnaam) en een rolfilter, en de rolkeuze bij toevoegen noemt alleen personeelsrollen. Sorteren en paginering komen van `shared/pager.js`. Alleen frontend; klantaccounts blijven beheerbaar via het rolfilter Klantaccounts; gasten volgen zoekveld en rolfilter.

## 1.51.0

- Aanvalsanalyse 1.50.4, AV-02: `shop-accounts.js` `register` start geen sessie meer en stuurt de bevestigingslink (`pendingVerification`, pagina `checkMailPage`); zonder mailserver of `shopPayment.publicUrl` werkt registreren als voorheen (meteen ingelogd; shop nog niet live, besluit Daniël 2026-11-30). `needsVerification` (klantrol in de hoofdtenant, e-mailadres, `email_verified_at` leeg, bevestigen mogelijk) weigert het inloggen in de winkel en via `/app/api/auth/login` (403 `email_unverified`) en stuurt binnen de limiet een nieuwe link (`refuseUnverified`, audit `inloggen_geweigerd` met reden `e-mail_onbevestigd`). Na het bevestigen verwijst de pagina naar Inloggen.
- Noodschakelaar `SHOP_EMAIL_VERIFICATION=0` (omgeving) herstelt het oude gedrag; de testhulp zet hem standaard uit, `test/shop-email-verification.test.js` zet hem aan.

## 1.50.9

- Aanvalsanalyse 1.50.4, AV-01: middleware in `server.js` na de wachtwoordpoort. Een eigen account met rol `beheerder` of `platform_admin` zonder `totp_enabled_at` krijgt op de API 403 `totp_setup_required` (behalve `me`, `health`, `config`, `auth/*`, `account/password|profile|totp*`); pagina's sturen relatief door naar `profiel/?tweestaps=verplicht`. Ook een AI-koppeling (`userForGrant`) van zo'n account werkt niet. `totp_enabled_at` staat in de sessiekolommen (`USER_COLUMNS`), dus geen extra query.
- Noodschakelaar `ADMIN_TOTP_REQUIRED=0` (omgeving). De testhulp zet hem standaard uit; `test/admin-totp-required.test.js` test de regel. De wegwerp-app van de hersteltest gebruikt de schakelaar (servertaak `020-hersteltest-tweestaps` installeert de bijgewerkte scripts).
- Test `klant-routes.test.js`: een klant komt via geen enkele route met een id bij een offerte, werkorder of plan van een ander (IDOR).

## 1.50.8

- Audit 1.47.8 TE-08: de laatste foutafhandelaar geeft 4xx-fouten met `expose` (body-parser, router) als `bad_request` terug zonder foutteller.
- Audit 1.47.8 TE-15 (vervolg): een terugbetaling die Mollie direct als `failed` of `canceled` teruggeeft wordt niet vastgelegd en zet `refundNeeded`.

## 1.50.7

Aanvalsanalyse 1.50.4, AV-04 en AV-10 (deel AV-03): `HOST_COMMAND` (platform/host-tasks.js) start voortaan `/usr/local/sbin/aquatech-servertaken` (nieuw: `deploy/apps01/pve/aquatech-servertaken.sh`) en installeert die eenmalig als hij ontbreekt. De starter haalt `servertaken.sh` op de nieuwste master-commit op, voert het alleen via ssh op apps01 uit (`sudo -n env SERVERTAKEN_REMOTE=1 … bash -s`) en nooit lokaal; een kwaadaardige commit op master geeft zo geen root meer op de hypervisor. Servertaak `019-geheimen-en-handtekening-afschermen`: `.env` (tunneltoken) 0600 root en `IMAGE_SIGNATURE=required` (vereist cosign, taak 011). Tests in `test/host-tasks.test.js`.

Vangnet voor de klantrol (AV-02): `test/klant-routes.test.js` roept elke /api-route aan als ingelogde klant en eist dat alleen een vaste lijst routes verder komt dan 401/403/404/405/409/429; een route die per ongeluk voor klanten openstaat laat de test falen.

## 1.50.6

- Audit 1.47.8 FU-26: betaalrijen van een bewust teruggezette factuur krijgen de stand `teruggezet`; een herhaalde webhook of controle laat de factuur open.
- Audit 1.47.8 TE-15: `reconcileOrder` volgt terugbetalingen die bij Mollie nog onderweg zijn (queued, pending, processing) en laat mislukte of geannuleerde vallen; `refundableOf` telt ze niet mee.

## 1.50.5

- BV-11: `POST /api/customers/:id/invite` en `invite: true` bij het aanmaken van een klant vragen het recht `beheer`; het kaartje Toegang meldt dat voor anderen. Voorkomt dat een medewerker een eigen adres bij een klant zonder inlog zet en zichzelf de wachtwoordlink stuurt.

## 1.50.4

- BV-05: `PUT /api/stock/items/:id` schrijft audit `voorraad_artikel_gewijzigd` met oud en nieuw per gewijzigd veld.
- BV-08: `purgeStaleDrawings` wist ook de concept-offerte van het gastaccount van een niet-behandelde openbare tekening.
- BV-16: `holdForPayment` verlengt de voorraadreservering hoogstens twee keer (`data.holdRenewals`); daarna geen nieuwe reservering meer voor een vrijgegeven bestelling.

## 1.50.3

- BV-04: `anonymizeIn` wist `web_order_slips` van de bestellingen van de persoon.
- BV-12: `quote-profile` geeft uurtarieven alleen aan rollen met offertes, werkorders, planning, facturen, beheer of nacalculatie.
- BV-13: JSON-limiet van de openbare tekening verhoogd naar 2560 kb zodat een tekening binnen de afbeeldingslimiet past.

## 1.50.2

- `invoices.depositDeducted` controleert of een eerdere niet-gecrediteerde factuur van de offerte al een aftrekregel (`deposit: true`) heeft; `createDraftFromWorkOrder` geeft dan geen aanbetalingen mee en waarschuwt (FU-25).

## 1.50.1

- `sw.js` bewaart bij een afgewezen wachtrij-item de status; `offline.js` toont `item.error` of `AquatechCommon.statusMessage(status)`. De test op `HTTP ${status}` loopt nu ook over `sw.js` (FU-42).

## 1.50.0

- `migrateInTransaction` logt `[migratie] mislukt` bij een fout, zodat `update.sh` (`migration_running`) niet meer op een gestrande migratie wacht (vervolg op TE-05).

## 1.49.9

- `data-no-pager` op de tabellen die al per portie van de server laden (`h-table`, `a-table`, `ai-requests`, `log-table`, `k-table`, `wo-table`, `ct-lines`), zodat de automatische paginering en sortering geen portie halveert (FU-11).

## 1.49.8

- `startJob` (related-routes.js) hervat met `staleBefore` = oorspronkelijk startmoment in plaats van `again`; `persistence.save` bewaart dat startmoment bij hervatten (TE-01). Het dagplafond blijft in het geheugen staan.

## 1.49.7

- `migratePg` zet `statement_timeout` voor de migratie op 0 (`SET LOCAL`) en geeft de brug `DATABASE_MIGRATION_TIMEOUT_MS` (standaard 30 minuten) en logt `[migratie] bezig`/`klaar`. `update.sh` wacht tot 30 minuten (`MIGRATION_WAIT_SECONDS`) zolang het log `bezig` meldt. Servertaak `018-update-wacht-op-migratie` vernieuwt update.sh (TE-05).

## 1.49.6

- `BATCH_OF` in `table-rows.js` krijgt `item_documents` (2), `web_order_slips` (10), `service_request_photos` (10) en `item_images` en `shop_images` (25); een test bewaakt dat tabellen met een bestandskolom erin staan (TE-02).

## 1.49.5

- `mirror` in `shopSource` is nu standaard uit (`=== true`) in `sanitizeShop`, `shop-sync.js`, `server.js` en Beheer. `mirrorShop` archiveert alleen artikelen die aan een webshopproduct hingen (`shop_product_id`) (FU-15).

## 1.49.4

- `invoiceBody` (Visma) geeft regels met `deposit: true` geen korting en rekent de kortingsfractie over het subtotaal van de gewone regels (FU-12).

## 1.49.3

- `stock.update` roept bij het terugzetten van een los artikel `resyncOpen` aan, zodat de reserveringen die het archiveren wiste terugkomen (FU-04).

## 1.49.2

- `DELETE /api/quotes/:id` weigert met 409 `has_follow_up` bij een werkorder of niet-gecrediteerde aanbetalingsfactuur (FU-09).
- `GET /api/workorders/:id/costing` telt de aanbetalingsfacturen van de offerte (excl. btw) mee bij `invoiced`, alleen als er ook een eindfactuur is; anders blijft de opbrengst de offerte (FU-06).

## 1.49.1

- `GET /api/workorders-deleted` en `POST /api/workorders/:id/restore` (recht `planning`, audit `werkorder_hersteld`); terugzetten weigert met 409 `has_work_order` als er intussen een andere werkorder aan dezelfde offerte hangt.

## 1.49.0

- update.sh draait pg-backup.sh vóór het wisselen (alleen met de eigen PostgreSQL) en stopt de update als dat mislukt; de melding bij "database nieuwer dan de code" verwijst naar `db-local.sh restore` (TE-04).
- restore-test.sh: dump ouder dan 36 uur = waarschuwing, ouder dan 7 dagen = mislukt (TE-03). Servertaak 017.

## 1.48.9

- Offerte op Akkoord zetten door een medewerker schrijft een `acceptance` met `via: 'medewerker'` en `responded_at`; het document toont "Vastgelegd door een medewerker" (nl/en).

## 1.48.8

- FU-07, FU-08, FU-10: `POST /api/quotes/:id/convert` geeft 409 `has_work_order` of `has_deposit`; `PUT /api/quotes/:id` geeft 409 `status_locked` bij terug van Akkoord met werkorder of aanbetaling; een al omgezette offerte krijgt geen werkorder (`POST /api/workorders`, automatisch) en geen aanbetalingsfactuur (409 `has_order`); bevestigingsvraag bij Akkoord in de editor.

## 1.48.7

- FU-14: `DELETE /api/workorders/:id` weigert (403 zonder recht planning) of vraagt `confirm` met het werkordernummer (409 `confirm_required`) als er uren, materiaal, een factuur of de status Gereed is.

## 1.48.6

- Beveiliging (BV-03): `PUT /api/account/profile` met een gewijzigd e-mailadres eist `currentPassword`, met inlogachtige begrenzing van mislukte pogingen.

## 1.48.5

- Audit BV-01: de planner schrijft id's en zonekleuren geëscaped naar de pagina en schoont ze bij het openen op; de server weigert plannen en ingediende tekeningen met id's of kleuren buiten `[A-Za-z0-9_-]` / `#rrggbb`.

## 1.48.4

- Audit FU-03: Artikelen > Bestaande omzetten start met niets aangevinkt, "Geldige voorstellen op deze pagina aanvinken" gebruikt alleen de zichtbare rijen en omzetten vraagt een bevestiging met het aantal.
- Audit FU-05: `credited_at` wordt pas gezet als de definitieve credits het factuurbedrag bereiken; online betalen rekent met het restbedrag (`invoices.outstanding`).

## 1.48.3

- FU-27: `createRateLimiter` kent de optie `refund`; geslaagde logins en de eerste stap van twee stappen tellen niet mee voor de grens per adres; commentaar bijgewerkt. Test `rate-limit-refund.test.js`.
- TE-17: het uurlijkse onderhoud vangt een fout per omgeving af en logt de omgeving.
- BV-18: `itemDocuments.add` bewaart een nieuwe PDF met `public = 0`; tests aangepast.

## 1.48.2

- FU-02: unieke id's (`mgr-table` voor Merken, `rs-list` voor Terugzetten); test `html-ids.test.js` faalt bij een dubbele id in een pagina.
- FU-19: zichtbare teksten, CSS-regel `tr.articleGroup` en `offsetParent` hersteld; test `subartikel-woorden.test.js`.
- FU-38: de herstelstap `reshown` in `addMissingShop` is verwijderd.
- FU-17: `QuoteCore.depositSplit` kiest per btw-groep een netto/bruto-paar dat na afronden exact sluit; test in `deposit-invoice.test.js`.

## 1.48.1

- Webshop: POST `/winkelwagen/samen` staat in `ORDER_POSTS` (FU-36).
- Meldingen: `customer_id` wordt meegelezen (FU-30).
- Facturen: `creditLineKey` rekent btw numeriek (TE-20).
- Inkoop: openstaand aantal telt nooit negatief (FU-40).

## 1.48.0

Audit 1.47.8 FU-01: `stock.currentCodesOf` (oude nummers uit `item_aliases`) wordt gebruikt door `syncWorkOrder`/`forWorkOrder`/`resyncOpen`, handmatig afboeken (`issue`), `saleInfo` (ook onder het oude nummer, met `code` = huidige code; geeft prijzen, nacalculatie, offertemarge en planner-assortiment) en `resolveQuoteLines` (Omzetten naar bestelling). `InvoiceCore.fromWorkOrder` vergelijkt offerteregels en verbruik op de huidige code (geen dubbele regel meer). Na het omzetten werkt `resyncOpen` de reserveringen van open werkorders bij. Tests: `code-conversion-references.test.js`.

## 1.47.9

Audit 1.47.8 DB-01: migratie 106 maakt alle niet-uitstelbare foreign keys (`item_text_drafts`, `stock_alerts`, `shop_search_misses`, `shop_funnel_days`) uitstelbaar, zodat `SET CONSTRAINTS ALL DEFERRED` bij het terugzetten werkt. Test: geen niet-uitstelbare foreign key in het schema en terugzetten met rijen in die tabellen.

## 1.47.8

De artikellijst (`data-no-pager`, eigen paginering) sorteert in `artikelen.js` (`STOCK_COLUMNS`, `sortItems`) vóór het pagineren, met `AquatechPager.sortOrder` (getallen op waarde, tekst in Nederlandse volgorde, leeg laatst) en de bewaarde keuze via `storedSort`/`storeSort` uit `shared/pager.js`. Artikelgroepen worden onderling gesorteerd en houden hun subartikelen eronder (ook onderling op dezelfde kolom); de standaardvolgorde blijft de bestaande. `storedSort` en `storeSort` zijn nieuw geëxporteerd.

## 1.47.7

Het vinkje *Naar de webshop* (`stock_items.shop_sync`) is in het scherm vervangen door het omgekeerde vinkje *Concept* (geen migratie, de API-veld `shopSync` blijft). Het nieuwe-artikelformulier staat standaard op Concept. Artikellijst: label Concept in de kolom Webshop, filter *Alleen concepten* (ook voor subartikelen) en de Excel-kolom toont `concept`. Bestaande artikelen houden hun zichtbaarheid.

## 1.47.6

- Ontbrekende webshopartikelen: een teruggezet of gekoppeld subartikel krijgt `shop_sync = 1` (de vorige versie zette het op 0, waardoor het uit de eigen webshop verdween). Een volgende run zet de eerder op 0 gezette gekoppelde subartikelen weer aan (Excel: "weer in de webshop gezet").
- De synchronisatie koppelt een subartikel dat aan een los WordPress-product hangt alleen en schrijft er nooit prijs of voorraad naar terug.

## 1.47.5

Sorteren zit in `shared/pager.js` naast de paginering: elke `table.grid` met één kopregel krijgt sorteerbare kolomkoppen (klik of Enter/spatie; oplopend, aflopend, uit; `aria-sort`). De rijen worden vóór het pagineren gesorteerd, dus over de hele tabel. Getallen (€, %, eenheden), datums (dd-mm-jjjj, jjjj-mm-dd, "27 nov. 2026") en tekst (Nederlandse volgorde, getallen in de tekst op waarde) worden per kolom herkend, lege cellen staan altijd onderaan en rijen met `sub-item`/`data-pager-join` blijven bij hun hoofdrij. De keuze staat per pagina en tabel in localStorage (`aquatech_sortering:…`), de kolom wordt op kopnaam herkend. Tabellen die zelf sorteren (`th[data-sort]`: plannen, werkorders, offertes, klantdossier), `data-no-sort` en `data-no-pager` (artikellijst, volgt apart) blijven ongemoeid. Geen nieuwe dependency; tests in `test/pager.test.js`.

## 1.47.4

Vierde deel van de leverancier-PDF per artikel: `POST /api/stock/items/:id/documents/specs` (`artikelen/item-pdf-specs.js`, recht `voorraad`, 20 per uur en 100 per dag per omgeving, audit `voorraad_pdf_specs`). `researchPdfFeatures` (related-research.js) geeft de PDF's als bijlage aan de AI (zonder zoeken op internet); `validatePdfFeatures` (related-compat.js) houdt alleen kenmerken met een aangeleverd bestand als bron, een bronzin en alle getallen uit die zin. Een kenmerk uit de PDF gaat voor een eerder opgezocht kenmerk met dezelfde naam, de overige eerder opgezochte kenmerken blijven bewaard; `drafts.applySpecs` voegt alleen nieuwe namen toe (eigen specificaties nooit overschreven). Verbruik als `kenmerken_pdf`. Het blok PDF's staat nu ook bij een artikelgroep. Geen migratie.

## 1.47.3

Derde deel van de leverancier-PDF per artikel: blok `#d-documents` in `frontend/artikelen/` (`documents.js`, `window.ArtikelenDocuments`) boven de API van `item-documents.js` (upload als `application/pdf` met `X-Bestandsnaam`, aan/uit voor de productpagina, weghalen; niet bij een artikelgroep, niet te wijzigen bij een gearchiveerd artikel). Geen migratie.

## 1.47.2

Tweede deel van de leverancier-PDF per artikel: `readDetails` (storefront-data.js) geeft per artikelcode `documents` mee (alleen `public = 1`; een subartikel toont ook de PDF's van zijn artikelgroep, via dezelfde 30 seconden cache als de specificaties), `detailsSection` toont het blok Downloads en `GET /artikel-pdf/:id/:naam` (storefront.js) levert de PDF als bijlage (`nosniff`, CSP `sandbox`, 5 minuten cache). `itemDocuments.file(…, { publicOnly: true })` weigert nu ook een PDF van een gearchiveerd artikel. Geen migratie.

## 1.47.1

Eerste deel van de leverancier-PDF per artikel (nog geen scherm): migratie 105 `item_documents` (versleuteld via `vault.sealBytes`, AAD `<omgeving>:artikel-pdf:<id>`), `artikelen/item-documents.js` met `POST|GET /api/stock/items/:id/documents` (PDF als body, kop `X-Bestandsnaam`), `GET|PATCH|DELETE /api/stock/documents/:id` (recht `voorraad`). De PDF wordt in de werkthread van `inspectSlip` gecontroleerd en opnieuw opgebouwd (geen annotaties, acties of metadata); hoogstens 10 MB, 40 pagina's en 5 PDF's per artikel, dezelfde inhoud twee keer wordt geweigerd, 60 uploads per uur per omgeving. `inspectSlip` en de werkthread nemen nu eigen grenzen mee (de pakbon blijft 2 MB en 10 pagina's). `public` bepaalt straks of de PDF op de productpagina te downloaden is. Testdata: een PDF bij de tuinslang.

## 1.47.0

Gedeelde paginering in `shared/pager.js` + `shared/pager.css`. Elke `table.grid` krijgt vanzelf een balk boven en onder (alleen bij meer dan 25 rijen); rijen buiten de pagina krijgen de klasse `pager-off`. Een rij met klasse `sub-item` of `data-pager-join` blijft op de pagina van de rij erboven; `data-no-pager` zet het uit voor een tabel. Een lijst die zelf in porties tekent gebruikt `AquatechPager.attach` (artikellijst en Past bij, die hun eigen kopie hebben vervangen). De keuze staat onder de bestaande sleutel `aquatech_artikelen_paginagrootte`. Verandert het aantal rijen (ander filter of zoekwoord) dan gaat een tabel terug naar pagina 1, anders blijft de pagina staan; bij afdrukken staan alle rijen. `pager.js` en `pager.css` staan op alle pagina's met lijsten; test: `test/pager.test.js`.

## 1.46.9

- `stock.addMissingShop`: een (gearchiveerd) subartikel met dezelfde code als een los webshopproduct wordt teruggezet (`archived = 0`, `archived_by_parent = 0`, artikelgroep mee terug) en gekoppeld (`shop_product_id`) met `shop_sync = 0`, zodat de synchronisatie er nooit naar de webshop schrijft. Een artikel dat al aan een ander bestaand webshopproduct hangt, wordt overgeslagen met een reden. `restoredItems` heeft een veld `kind`.

## 1.46.8

Oude nummers (`item_aliases`) staan in de zoekindex van de webshop (`storefront-data.js` levert `aliases` aan artikel en subartikel, `search.js` neemt ze mee in de zoektekst) en in `searchArticles` van de MCP-server (`zoek_artikelen`). De keuzelijsten en de voorraadlijst deden dat al; `stock.findCode` valt terug op een oud nummer. Eigen Code128 zonder EAN (`Barcode.forItem`) en de volgorde klein naar groot (`ArticleCode.compareCodes`) bestonden al. Geen migratie.

## 1.46.7

- `artikelen/code-conversion.js`: `GET /api/stock/code-conversion` (voorstel per artikel zonder soort: soort uit woorden in de naam, diameter en draadmaat uit naam en subartikelwaarden, controle op bezette en dubbele codes) en `POST /api/stock/code-conversion/apply` (hoogstens 1000 regels; wat klopt gaat in één transactie, de rest komt terug met de reden; de oude code wordt een oud nummer). Recht `voorraad`, audit `artikelcodes_omgezet`.
- `stock.findCode` valt terug op een oud nummer (soort `oud`), zodat verwijzingen naar een oude code het omgezette artikel blijven vinden.
- Frontend: tabblad `convert` in Artikelen met zijbalkregel `artikelen-omzetten`.

## 1.46.6

- Het blok `#rl-wp` is van het tabblad Past bij naar het tabblad Import verhuisd; `ArtikelenRelated.loadWp` laadt het bij het openen van dat tabblad.
- `stock-routes.js`: na de taak *Ontbrekende uit webshop toevoegen* roept `ctx.rematchWpOrders` (= `wpOrderHistory.rematch`) de koppeling van de orderregels opnieuw aan.

## 1.46.5

Tabblad Past bij (`artikelen/related.js`) knipt de lijst in pagina's met dezelfde keuzelijst (25/50/100/300/Alles), dezelfde klassen en dezelfde opslagsleutel (`aquatech_artikelen_paginagrootte`) als de artikellijst; zoeken of filteren springt terug naar pagina 1. Geen serverwijziging.

## 1.46.4

- `stock.addMissingShop`: een gearchiveerd los artikel (geen artikelgroep of subartikel) met dezelfde code als een webshopproduct (geen variatie) wordt teruggezet (`archived = 0`, `shop_product_id`, `shop_sync = 1`) en meldt zich als `restoredItems`; de overgeslagen-redenen noemen nu ook gearchiveerde en subartikel-eigenaars. De oorzaak van de 570 overgeslagen producten: 366 artikelen stonden gearchiveerd in de voorraad (de voorraadlijst toont die niet) en 201 zijn subartikelen van een artikelgroep zonder koppeling.

## 1.46.3

- `GET /api/stock/articles` geeft `aliases` mee en sorteert subartikelen met `ArticleCode.compareCodes`; de lijst in Artikelen sorteert subartikelen ook zo.
- Artikelen: `showTab` sluit alle formulieren in `#v-forms` bij het wisselen van tabblad.

## 1.46.2

- `stock.addMissingShop` geeft naast `skippedProducts` de lijst `skippedList` ({ productId, sku, code, name, reason, url }) terug en meldt hem als voortgangsstap `overgeslagen`; de taak bewaart hem als `skippedItems` (max. 3000). Reden bij een bestaande code noemt het artikel dat de code al heeft. Geen wijziging in welke producten worden toegevoegd.
- Frontend: samenvatting per reden in het venster en tabblad *Overgeslagen* in de Excel (`artikelen/shop-missing.js`).

## 1.46.1

- Artikel aanmaken en wijzigen: `subGroupId` zet merk en soort; een artikel met een soort houdt zijn code (409 bij wijzigen) en de soort wisselt niet meer.
- Een nieuwe of gewijzigde artikelcode die al een oud nummer van een ander artikel is, wordt geweigerd (409).
- `GET /api/stock` geeft per artikel de oude nummers (`aliases`) mee; de lijst zoekt erop.

## 1.46.0

Migratie 104: tabellen `main_groups` (merken) en `sub_groups` (soorten, met of zonder merk), `stock_items.main_group_id`/`sub_group_id` en `item_aliases` (oude nummers en EAN als zoeknaam, uniek per omgeving). Nieuw `frontend/shared/article-code.js` (UMD: `buildCode`, `parseCode`, `threadCode` voor BSP-duimen als cijfers (½" = 12, ¾" = 34, 1¼" = 114), `compareCodes` voor de volgorde klein naar groot) en `backend/src/artikelen/code-groups.js` met routes `GET /api/stock/code-groups`, `POST|PATCH|DELETE /api/stock/main-groups|sub-groups`, `GET /api/stock/code-proposal` (voorstel + uniciteitscontrole; een artikelgroep krijgt MERK.SOORT, daarna een volgnummer) en `GET|PUT /api/stock/items/:id/aliases`. Een merk of soort waar artikelen aan hangen houdt zijn code en wordt gearchiveerd i.p.v. verwijderd. Nieuw tabblad Merken & soorten in Artikelen (zijbalk, Beheer) en testdata.

## 1.45.6

Hernoeming zonder gedrag te wijzigen: `variant`/`parent`/`has_variants` wordt `subartikel`/`group_id`/`is_group` in code, database (migratie 103: kolommen, index en constraints van `stock_items` en `stock_merges`), API (`PUT /api/stock/items/:id/sub-items`), frontend en tests. Back-ups van vóór schema 103 blijven terug te zetten (`RENAMED_COLUMNS`). WooCommerce-termen, tenants `parent_id`, categorie-`parentSlug` en GA4 `item_variant` blijven.

## 1.45.5

- Bulkrun (`item-text-bulk.js`): standaardmodus `specs` (`mode: 'texts'` houdt het oude schrijven). `drafts.applySpecs` zet de gevalideerde kenmerken uit `item_specs` als `stock_items.specifications` (leeg = alles, anders alleen nieuwe namen; nooit overschrijven) en legt `specsAt` vast (`recordSpecs`); `bulkTodo({ mode: 'specs' })` toont wat nog niet gevuld is. Geen tekst, dus geen schrijver nodig.
- Zoekopdracht kenmerken (`FEATURES_SYSTEM`): voorkeursbron bosta.com (alleen via het zoekgereedschap, bron per kenmerk met bronzin), technische details met vaste Nederlandse namen. `PROMPT_VERSION` van Past bij blijft gelijk.
- Webshop (`storefront-data.js` `readDetails`): een omschrijving met `item_specs.textLog.action` nieuw of overschreven wordt niet getoond (ook niet in de feed en JSON-LD); een webshoptekst die ervoor stond komt weer tevoorschijn. Geen migratie.

## 1.45.4

- Artikelen: tabbladen vervangen door subpagina's in de zijbalk (groep `artikelen`, `navSection` voor tussenkoppen Voorraad/Inhoud/Beheer in `shared/sidebar.js|.css`); de tabbalk blijft zichtbaar voor gebruikers zonder zijbalk.
- Nieuwe onderdelen `import` (Uit catalogus, Importeren uit Excel, Ontbrekende uit webshop toevoegen, Alles uit webshop, Afbeeldingen en miniaturen, Artikelen groeperen) en `units` (Eenheden) in `artikelen/`; de formulieren en dialogen staan nu in `#v-forms` buiten de tabbladen zodat ze overal werken.
- Knop "Samenvoegen tot variabel artikel" heet nu "Artikelen groeperen (subartikelen)". De hernoeming binnen code en database volgt apart.
- Geen migratie.

## 1.45.3

- `POST /api/stock/import-shop-missing` start een taak (202) en `GET` geeft de voortgang (`artikelen/shop-missing-job.js`, stand in het geheugen per omgeving); de gewone aanroep duurde met 888 producten en 96 variabele producten langer dan een verzoek mag en gaf een foutmelding. `fetchProducts` en `addMissingShop` melden voortgang (`onProgress`), toevoegen gaat in porties van 50. Een interne fout geeft in de browser alleen een melding met de code; de details staan in het serverlog.
- Frontend: `artikelen/shop-missing.js` (tijdelijk, samen met de WooCommerce-koppeling weg).

## 1.45.2

- Nieuwe juridische pagina `cookieverklaring` (`webshop/cookie-notice.js`, `legal-pages.js`): noodzakelijke cookies (`aquatech_winkelwagen`, `aquatech_laatste_lijst`, sessie, gastbestelling, cookiekeuze), analytisch (GA4, Clarity, alleen met toestemming) en diensten van derden (reCAPTCHA, Mollie), afgeleid van wat de shop werkelijk laadt (`cookieServicesOf` in storefront.js). De privacyverklaring noemt Google en Microsoft nu ook alleen als ze aan staan en verwijst naar de cookieverklaring. De cookiebanner is ongewijzigd (noemt geen diensten, niets laadt vóór toestemming). Een eigen pagina met de naam `cookieverklaring` in Beheer gaat voor; de standaardtekst in Beheer toont alle diensten als voorbeeld. Geen migratie.

## 1.45.1

- `stock.addMissingShop` + `POST /api/stock/import-shop-missing` (recht `voorraad`, alleen lezen uit WordPress, nooit terugschrijven): `shopSync.sync` kreeg de optie `addMissing`: haalt de producten op, maakt alleen de ontbrekende artikelen aan en stopt dan (geen boekingen, prijzen overnemen, variaties aanmaken, archiveren of terugschrijven, ook niet met terugschrijven en spiegelen aan). Audit `voorraad_webshop_ontbrekende_toegevoegd`.
- `matcher` koppelt een artikel met code `WC-<id>` aan het webshopproduct met dat id (voorheen bleef zo'n artikel zonder koppeling na het verlies van de koppeling).
- Tijdelijk: knop en route vervallen samen met de WooCommerce-koppeling.

## 1.45.0

De knop *Bewerken in beheer* op de productpagina verschijnt alleen voor accounts met het recht `voorraad` (of een hoofdbeheerder), niet meer voor elke medewerkersrol. `viewer()` geeft daarvoor `canStock`; de test dekt een planner zonder voorraadrecht.

## 1.44.9

Artikelen (`frontend/artikelen`): het voorraadoverzicht is gepagineerd in de browser (`paginate`, `renderPager`). Keuze per pagina in localStorage `aquatech_artikelen_paginagrootte` (standaard 50, 0 = alles); een hoofdartikel blijft met zijn open varianten op één pagina; zoeken of filteren begint weer op pagina 1. Geen migratie en geen API-wijziging.

## 1.44.8

`productPage` toont voor `activeShop.staff` een knop naar `app/artikelen/?id=<artikel-id>` (bij een variant de gekozen variant). De catalogus bewaart daarvoor `itemId` per product en variant (alleen in het geheugen, geen extra query; bezoekers zien het id nooit). Test in `storefront.test.js`.

## 1.44.7

- Migratie 102: tabel `wp_orders` met de kopgegevens (nummer, status, besteldatum, klant, totaal, betaalmethode) van de WordPress-bestellingen; de ophaalcursor van `wp_order_import` gaat terug, zodat de eerstvolgende ronde de koppen van de al opgehaalde bestellingen aanvult (regels en klanten blijven ongemoeid). `wp-order-history.js` schrijft de kop van elke echte bestelling weg (alle statussen behalve concept en prullenbak) en werkt status en totaal bij.
- `GET /api/admin/web-orders?bron=alle|systeem|wordpress` (standaard `systeem`, dus bestaande aanroepen veranderen niet) voegt de WordPress-bestellingen op tijd samen met de eigen bestellingen (`listWithWordPress`, `UNION ALL`); statusfilter `wp-<status>` voor WordPress; WordPress heeft geen archief. `GET /api/admin/web-orders/wordpress/:id` geeft één bestelling met regels (alleen lezen).
- Frontend: bronkeuze (verschijnt zodra er WordPress-bestellingen zijn), label en alleen-lezen detail; de Excel-export blijft beperkt tot de eigen webshop.

## 1.44.6

- Schrijfprompt (`item-text-writer.js`): vindbaarheidsregels (soort product en merk in de eerste zin, geen trefwoordenstapeling, uniek per artikel, unieke seoDescription). Geen hidden tekst.
- Productpagina: de zichtbare specificaties staan ook als Schema.org `additionalProperty` (PropertyValue) in de Product-JSON-LD (`Seo.productJsonLd({ specifications })`), zodat zoekmachines en AI-assistenten de kenmerken kunnen lezen. De shop blijft noindex tot go-live.

## 1.44.5

- Nieuw gedeeld onderdeel `shared/archive-ui.js` (+ `.css`): archieffilter (`?archief=toon|alleen`), vinkjes en de acties Archiveren en Terughalen via `/api/admin/archive/archive|restore`, alleen met het recht beheer. Offertes en facturen gebruiken hun bestaande selectie en bulkbalk; het klantenoverzicht blijft buiten deze wijziging.

## 1.44.4

- Migratie 101: `wp_order_lines` (orderhistorie, uniek per WP-bestelling en regel) en `wp_order_import` (stand per omgeving).
- `webshop/wp-order-history.js`: serverjob die via `fetchOrders` (alleen GET, alle statussen, filter op afgerond en in behandeling) de regels wegschrijft en koppelt: variatie-id, product-id, oud product-id uit `stock_merges`, SKU, `shop_products`, unieke naam. Idempotent; handmatige koppelingen blijven staan.
- Routes `/api/stock/related/wp-orders` (stand, start, stop, link), recht `voorraad`; paneel in Artikelen > Past bij met lijst van producten zonder artikel.
- `refreshTogether` neemt de gekoppelde WP-regels mee (bestelnummers met voorvoegsel `wp:`); het uurlijkse onderhoud haalt eerst de WP-orders op en berekent daarna Vaak samen besteld.
- Klanten uit de oude orders: op uitdrukkelijk verzoek van de eigenaar worden de eigen klanten van de oude webshop (bestaande klantrelatie, voor offertes, werkorders en facturen) als klantrecord aangemaakt; het scherm zegt dat vooraf en er komt geen inlog of mail. Bestaande klanten blijven ongemoeid.

## 1.44.3

- `POST /api/customers/bulk` {action archiveren|terughalen|verwijderen, ids ≤ 100} (recht `klanten`; verwijderen alleen recht `beheer` + wachtwoord/tweestapscode via `createIdentityConfirm`, audit `klanten_gearchiveerd|teruggehaald|verwijderd`, 60 per kwartier). Een klant met actieve inlog wordt bij archiveren en verwijderen overgeslagen.
- `archive.removeSelected` (gerichte definitieve verwijdering per id, met dezelfde `ARCHIVABLE`- en koppelingscontrole als het archief); `selectionOf` kent state `alle`.
- Klantlijst en klantkaart geven `archivedAt`; frontend: vinkjes, actiebalk en archieffilter in `klanten/`.

## 1.44.2

Een lopende achtergrondtaak staat in de nieuwe interne instelling `backgroundJobs` (geen migratie; `artikelen/background-jobs.js`: `createJobPersistence`, `sanitizeBackgroundJobs`). `startJob` in item-text-bulk.js en related-routes.js bewaart hem bij de start en wist hem als de taak klaar of gestopt is. `app.locals.resumeBackgroundJobs` (server.js) hervat bewaarde taken een halve minuut na het opstarten (tijdens een systeemupdate later opnieuw proberen); een bewaarde taak zonder werk wordt opgeruimd. De velden `descriptionBulkDailyItems` en `relatedAiDailyItems` staan in het AI-formulier van Beheer. Test: `item-text-bulk.test.js`.

## 1.44.1

- `quotes.purge` en `workorders.purge` leggen het volgnummer vast in `number_floors`, zodat de nummergenerator er altijd boven blijft; de test voor werkorders is aangepast.

## 1.44.0

- Migratie 100: kolom `archived_at` (met gedeeltelijke index) op `plans`, `quotes`, `work_orders`, `invoices`, `web_orders` en `users`, en de tabel `number_floors` (hoogste uitgegeven volgnummer per soort en voorvoegsel).
- Definitief verwijderen legt eerst het volgnummer vast (`platform/number-floors.js`); de nummergeneratoren van offertes, werkorders, facturen en bestellingen nemen die ondergrens mee, dus een nummer komt nooit terug.
- `platform/archive.js` (archiveren, terughalen, bulkselectie met voorbeeld, definitief verwijderen), `archive-routes.js` (`/api/admin/archive`, recht beheer, limieten, audit `archief_*`) en `archive-filter.js` (`?archief=verberg|toon|alleen` voor lijsten; standaard verbergen). Offertes-, werkorder-, factuur-, bestelling-, plan- en klantlijsten, de taken-/planningsqueries en de KPI's tellen gearchiveerde stukken niet mee.
- Definitief verwijderen: alleen gearchiveerde stukken, een definitieve factuur jonger dan zeven jaar wordt overgeslagen, gekoppelde stukken (foreign key) worden geweigerd met reden; `plan_recognitions` en `item_specs` blijven staan. Beheerscherm `frontend/beheer/archief.js`.
- Archiveren mag alleen voor afgeronde stukken (werkorder Gereed/Geannuleerd, factuur niet definitief-onbetaald, bestelling niet Nieuw, klant zonder actieve inlog); de rest wordt overgeslagen met uitleg. Bulk archiveren eist soorten en het aantal uit het voorbeeld (409 bij afwijking). Definitief verwijderen vraagt ook het wachtwoord (en tweestapscode), maakt eerst een veiligheidsback-up en weigert stukken waar nog iets naar verwijst. Een gearchiveerde offerte of werkorder is niet meer via de openbare link bereikbaar.
- Per lijst een archieffilter en knoppen Archiveren/Terughalen volgen in een aparte PR.

## 1.43.0

Nieuw: `artikelen/item-text-bulk.js` (routes `bulk/todo`, `bulk/run`, `bulk/model`, `:itemId/restore`), `item-text-log.js` (kenmerken en logboek in `item_specs.specs`, geen migratie), `researchFeatures` + `validateFeatures` (kenmerken met bron), `buildFacts` neemt de specificaties en kenmerken van Past bij mee, nieuwe schrijfstijlregels en een oordeel over de bestaande omschrijving (`verdict`) in `item-text-writer.js`, instelling `descriptionAiModel` (standaard Sonnet; het schrijven gebruikte eerder `aiModel`), feature `kenmerken_opzoeken` in de AI-kosten, tabblad Teksten met bulkblok, markering en filter per artikel. Past bij bewaart kenmerken en logboek bij het opslaan van nieuwe specificaties en zoekt artikelen met alleen kenmerken nog op. Kostenrem: dagplafond `descriptionBulkDailyItems` (standaard 2000 artikelen) en 120 verzoeken per uur; gelijktijdige runs slaan een artikel in behandeling over en een tekst wordt alleen overschreven als de bestaande omschrijving nog gelijk is aan die waarop de AI oordeelde. Tests: `item-text-bulk.test.js`.
 Achtergrondtaken (`artikelen/background-jobs.js`, geen migratie): `POST|GET .../bulk/job` + `.../bulk/job/stop` voor de omschrijvingen en `POST|GET /api/stock/related-ai/job` + `.../job/stop` voor Past bij (koppelt aan het eind automatisch); de schermen volgen de taak elke 3 seconden. De stand staat in het geheugen (één container); na een herstart start je gewoon opnieuw en gaat de taak verder met wat nog aan de beurt is. Kostenrem: een taak starten kan 6 keer per uur per omgeving; Past bij heeft een dagplafond `relatedAiDailyItems` (standaard 1000 artikelen) en koppelt aan het eind alleen als er nieuwe uitkomsten zijn.

## 1.42.3

`shopPayment.footerMethods`: lijst met aangevinkte betaalmethoden voor de voet (niet ingesteld = alles behalve Bitcoin); vinkjes in Beheer > Webshop > Betalen, kaartjes via `footerPayments` in storefront-pages.js.

## 1.42.2

Startpagina (`storefront.css`): onder 860 px is de assortimentsstrip een horizontale swipe-rij met tegels van 132 px (scroll-snap); op brede schermen blijft de vulrij ongewijzigd.

## 1.42.1

`related-routes.js` gaf de uitkomst van het opzoeken (`gevonden`/`niet_gevonden`) door als status van het verzoek aan `aiUsage.record`; alles behalve `ok` telt als mislukt. Nu wordt alleen model en verbruik doorgegeven. `ai-usage.js` behandelt bestaande regels met die twee statussen als gelukt (telling en weergave), zonder migratie. Test: `related-items.test.js` controleert dat alleen de echt mislukte aanvraag meetelt.

## 1.42.0

Hardening na de CodeQL-scan: `parseCookies` gebruikt een object zonder prototype en `fillParagraphs` (mail-layout.js) vult alleen eigen sleutels in (nooit `constructor` e.d.).

## 1.41.9

Balk van de planner zonder account (`app-controle.js`, `app.css`): hoofdknop volle breedte, Bewaren en Inloggen als gelijke omlijnde knoppen met icoon, minimale knophoogte 40 px. Rondleiding in `js/walkthrough.js` (`PlannerTour`): zes kaarten in de bestaande `.help`-overlay, opent vanzelf bij het eerste bezoek (localStorage `aquatech_planner_rondleiding_gezien`), te heropenen via Hoe werkt het?. Geen servercode.

## 1.41.8

In `werkorders/werkorders.js` gaan de getallen in de invoervelden van werkstappen (geplande en werkelijke uren) en materialen (aantal) ook door `esc()`, als extra bescherming (CodeQL: client-side XSS). Geen zichtbare verandering.

## 1.41.7

Algemene limiet op schrijfacties via `/api` (1200 per 15 minuten per ingelogde gebruiker, anders per bezoeker; `/api/public` en lezen blijven buiten de telling; startwaarde overschrijfbaar met `API_WRITE_LIMIT`, voor tests). Routes met een eigen limiet houden die. Dekt de CodeQL-meldingen "missing rate limiting" op ingelogde routes. Test: `api-write-limit.test.js`.

## 1.41.6

Het foutlog (`createErrorReport`) geeft regel en detail als `%s`-argumenten aan `console.error` (geen formaattekst uit invoer) en `requestPath` haalt stuurtekens uit het pad (CodeQL: externally-controlled format string, log injection). De Mollie-webhookmeldingen blijven ongewijzigd: het betalings-id is al gecontroleerd op `^tr_[A-Za-z0-9]{4,40}$`.

## 1.41.5

Het runtime-image bevat geen npm en npx meer (verwijderd na `npm ci --omit=dev`): de Trivy-meldingen over de npm-eigen bibliotheken (sigstore, picomatch, pacote, brace-expansion, ip-address) gaan daarmee weg. De app en de hostscripts gebruiken alleen `node`.

## 1.41.4

`GET /planner/` stuurt bezoekers zonder inlog naar `app/beregening/?tekenen` (het aanmeldformulier blijft bereikbaar met `?account=1`). De planner neemt na het inloggen het lokale ontwerp zonder account over (`_adoptAnonymousDraft`, alleen in een leeg plan, daarna wordt de lokale kopie gewist). Knop *Ontwerp bewaren met account* in de balk van de planner zonder account. AI blijft uit voor anonieme bezoekers; de bestaande limieten op de openbare routes gelden.

## 1.41.3

- `relatedSections` (storefront-pages.js): de eerste vier producten van elk blok staan open, de rest in een `<details class="related-more">` met knop *Bekijk meer (n)*; zonder script en zonder nieuwe CSP-uitzondering. Test in `related-items.test.js`.

## 1.41.2

Startpagina (`storefront.css`, `storefront-pages.js`): assortimentstegels als flexrij die de band vult (max. 260 px per tegel, op smal scherm twee naast elkaar); plannerblok op dezelfde breedte als de andere blokken (1136 px); quote als kaart met de tekst uit Beheer als kop (laatste woord in accentkleur) en drie vaste kernpunten.

## 1.41.1

Startpagina (`storefront.css`, `storefront.js`): nieuw ontwerp "navy blokken" met afgeronde kaarten in de stijl van de categoriepagina's (hero als twee kolommen, assortiment in een navy kaart, plannerblok met drie stappen en knop met pijl, voordelen als zachtgroene kaarten, merken en zakelijk blok als kaart, tabbladen als knoppen). De plannerpromotie blijft op categoriepagina's compact zonder stappen. CSS voor de hele startpagina en nieuwe markup voor het plannerblok; de inhoud van de pagina is ongewijzigd.

## 1.41.0

- Migratie 99: `item_related` (koppelingen met bron en bewijs), `item_specs` (opgezochte specificaties per artikel) en `item_together` (berekende partners uit `web_sale_lines`).
- `artikelen/related-compat.js`: vaste regels voor passen (draad binnen/buiten gelijke maat, buis/slang gelijke maat, overlappende werkdruk, verschillende functie); de AI leest alleen specificaties met bronadres en letterlijke zin, de code controleert beide.
- `artikelen/related-research.js`: opzoeken met het zoekgereedschap van de AI-dienst (instelling `relatedAiModel`, feature `past_bij`); `related-items.js` en `related-routes.js`: opslag, berekening vaak samen besteld (verzonden bestellingen, zonder retouren en bulk), uurlijkse verversing en routes.
- Webshop: blokken op de productpagina uit een cache (warme pagina kost 0 queries), `POST /winkelwagen/samen`. Module-schakelaar `gerelateerde-artikelen`. Beheer: tabblad Gerelateerd bij Artikelen.

## 1.40.8

`returns.decide(…, lines)` en `POST /api/admin/web-returns/:id/decision` accepteren `lines: [{ code, qty }]` (goedgekeurd aantal per artikel; niet genoemd = helemaal goedgekeurd). Minder goedgekeurd dan gevraagd vraagt een toelichting: `data.requested` bewaart het gevraagde, `data.lines` bevat daarna alleen het goedgekeurde, dus creditnota, voorraadboeking, mails en rapportage rekenen er vanzelf mee. Niets goedgekeurd = afgewezen. Het afgewezen deel telt als gebruikt en kan niet opnieuw worden ingediend (`returnableLines`, `rejectedCodes`). Shape: `partial`, `requested`, `declined`; statuslabel *Deels goedgekeurd*. Geen migratie. Beheer toont een melding als de creditfactuur bij goedkeuren niet gemaakt kon worden. Test in `test/web-returns.test.js`.

## 1.40.7

- `POST /api/stock/merge`: staat Aquatech in de webshop mag schrijven (REST + "Aquatech is de bron", `shopSync.canPublish`), dan vervalt de blokkade van `refuseLinked`. De route draait `mergeIntoVariants` en de webshopstappen als één taak in de wachtrij van de omgeving (`shopSync.exclusive` + `publishMergedNow`, dus geen synchronisatie ertussen): (1) sku van de oude producten leeg zetten (anders is de variatie-sku dubbel), (2) hoofdartikel als variabel product + variaties aanmaken (`publishNow`), (3) oude producten op concept (`patchProducts` in woocommerce.js). Mislukt (1) of (2), dan worden de sku's teruggezet en draait de route de samenvoeging terug met `unmergeVariants` (antwoord 502/409 `shop_failed`); mislukt alleen (3), dan staat er een waarschuwing in het antwoord (`shop.warning`). Zonder schrijfrechten en met "webshop bepaalt de artikellijst" blijft de blokkade, met een duidelijkere melding.
- `GET /api/stock/merge-suggestions` geeft ook `shop` {publishes, blocked}. `mergeIntoVariants` geeft `shopProductIds` terug (ook producten die alleen via code of sku herkend worden).
- Frontend (`artikelen/merge.js`): knop *Alles samenvoegen* met overzichtsstap (vinkjes, code aanpasbaar, uitkomst per voorstel; een mislukt voorstel stopt de rest niet) en een uitleg over de webshop die bij de instelling past.
- `server.js`: drie regels in de context van de voorraadroutes (`shopCanPublish`, `shopExclusive`, `publishMergedLocked`).
- Tests: `variants.test.js` (sync-niveau en via de API, met nagebootste webshop).

## 1.40.6

Instelling `invoicing.webOrders.creditOnApproval` (standaard uit, geen migratie). Staat hij aan, dan roept `POST /api/admin/web-returns/:id/decision` bij goedkeuren `webOrderInvoices.creditReturn` aan (idempotent: Afronden maakt geen tweede creditnota; een mislukking staat als `creditError` bij de retour en blokkeert het goedkeuren niet). Voorraad komt nog bij Afronden terug. Test in `test/web-returns.test.js`.

## 1.40.5

Stagingbalk, noindex-modus voor staging en het Dockerfile-argument voor Vue-modules verwijderd; de stagingomgeving bestaat niet meer.

## 1.40.4

De stagingomgeving op apps01 is niet meer nodig en wordt verwijderd. Nieuw: servertaak `016-staging-verwijderen` (`deploy/apps01/remove-staging.sh`) ruimt de timer, units, de twee stagingcontainers, hun netwerk, de lokaal gebouwde images en `/opt/apps/aquatech-staging` op, zonder de testomgeving of de tunnel aan te raken. Weg uit de repo: `deploy/staging/`, `docs/STAGING.md` en hun test; de servertaken 012, 014 en 015 doen niets meer (de id's blijven). De stagingbalk/noindex-code en het Dockerfile-argument `VUE_MODULES` blijven bestaan.

## 1.40.3

`install-staging.sh` slaat een eerder mislukte commit alleen nog over bij `--timer`; een handmatige run (servertaak) probeert hem opnieuw. Taak 014 deed daardoor niets. Nieuwe servertaak 015 voert de herinrichting alsnog uit.

## 1.40.2

De stagingservice heette `aquatech`; Docker zet de servicenaam ook als netwerkalias in het gedeelde tunnelnetwerk, waardoor verkeer naar `http://aquatech:3300` (testomgeving) deels bij de stagingcontainer uitkwam. De services heten nu `aquatech-staging-app` en `aquatech-staging-db`; `install-staging.sh` ruimt containers onder de oude servicenaam op (`retire_old_service`) en een test bewaakt dat elke servicenaam met `aquatech-staging-` begint. Nieuwe servertaak 014 past dit op apps01 toe.

## 1.40.1

Servertaak 013 (schijf van apps01 vergroten) draait nu vóór 012 (stagingomgeving inrichten). Staging eist ruim 6 GB vrije ruimte en faalde daardoor op een bijna volle schijf, waarna taak 013 nooit werd uitgevoerd. Alleen de volgorde in `HOST_TASKS` en `HOST_TASK_IDS` is gewisseld; de id's veranderen niet.

## 1.40.0

Servertaak 013 (`013-schijf-apps01-vergroten`, `deploy/apps01/grow-disk.sh`): laat de VM na het vergroten van de virtuele schijf in Proxmox de nieuwe grootte inlezen en vergroot partitie (growpart), bij LVM ook de physical volume en logical volume, en het bestandssysteem (ext4, xfs, btrfs). Idempotent, zonder herstart. De bewakingscontrole *Vrije schijfruimte* leest de grootte bij elke ronde live uit (`statfs`), zonder cache; de nieuwe grootte zichtbaar maken in de app volgt als daar behoefte aan is.

## 1.39.9

- Staging: de app verbindt met `aquatech-staging-postgres` in plaats van `postgres` (die naam heeft in het tunnelnetwerk ook de database van de testomgeving). Na een mislukte build staat ook de bron in `repo/` weer op de draaiende commit.
- `install-staging.sh` en `docs/STAGING.md`: eerst Cloudflare Access instellen en dan pas de hostnaam publiceren; paragraaf "Vertrouwen en grenzen".

## 1.39.8

- De stagingomgeving is een tweede opstelling op apps01 naast de testomgeving (`deploy/staging/`): eigen compose-project, image (op de server gebouwd), database, geheimen en mappen; alleen de server en de bestaande tunnel zijn gedeeld. `install-staging.sh` richt in én werkt bij (volgt `develop`, terugval bij een mislukte commit, verzonnen testdata, timer elke 15 minuten); servertaak `012-staging-op-apps01-inrichten` (vervangt de eerdere stg01-taak) draait het op een vaste commit.
- Vervallen: de VM stg01, de Cloudflare-API-stappen, Mailpit, de systemd-units `aquatech-stg-update.*` en de workflow `staging.yml` (er gaat geen staging-image meer naar GHCR).

## 1.39.7

- Met `AQUATECH_STAGING=1` krijgt elk antwoord `X-Robots-Tag: noindex, nofollow, noarchive` en de kop `X-Aquatech-Staging`; `shared/common.js` toont dan een vaste balk "STAGING" (stijl in `brand.css`). Zonder de schakelaar verandert er niets.
- Dockerfile: bouwargument `VUE_MODULES` (standaard leeg; het productie-image blijft gelijk). Gevuld faalt het nog duidelijk, tot de eerste Vue-module de bouwstap toevoegt.

## 1.39.6

Servertaak `012-staging-stg01-inrichten`: maakt vanaf de Proxmox-host de aparte VM stg01 aan, regelt via de Cloudflare-API de tunnel `aquatech-staging`, DNS en Access (alleen één e-mailadres) voor `aquatech-staging.den-hollander.com` en richt Docker, eigen PostgreSQL, Mailpit en de update-timer in via `deploy/staging/`. Taken die op de Proxmox-host zelf draaien kennen nu een eigen lijst (`HOST_SIDE_TASK_IDS` in `servertaken.sh`, opdrachten `openstaand-lijst` en `taak-vastleggen` op apps01); zonder Cloudflare API-token blijft de taak openstaan. Het stagingscript rolt alleen `ghcr.io/danieldh00/aquatech-staging` uit, nooit het productie-image. Zie `docs/STAGING.md`.

## 1.39.5

- `data.deposit` {on, type pct|amount, pct, amount} op de offerte (`QuoteCore.sanitizeDeposit/depositOf/depositSplit`: het bedrag is incl. btw en wordt over de btw-tarieven verdeeld). Op het klantdocument staat één kader *Betaling* (`quote.deposit*` in `doc-text.js`, nl en en).
- Aanbetalingsfactuur (`verkoop/deposit-invoices.js`): een gewone factuur met `data.deposit` {quoteId, quoteNumber, amount}; per offerte één (migratie 98: unieke index op `(tenant_id, quote_id)` voor niet-gecrediteerde facturen met dat kenmerk). Bij akkoord (`onAccepted` in server.js, naast de automatische werkorder) definitief maken en versturen met de betaallink; routes `GET|POST /api/quotes/:id/deposit-invoice` (recht `facturen`). Instelling `depositInvoice` {enabled} (standaard aan), module `aanbetaling-automatisch`.
- Eindfactuur: `InvoiceCore.fromWorkOrder` krijgt `deposits` en trekt per btw-tarief een negatieve regel (`deposit: true`, buiten de korting; `InvoiceCore.totals` rekent de korting alleen over de gewone regels) af; een nog niet definitieve aanbetaling geeft een waarschuwing.
- Openstaande taak *Aanbetalingsfacturen versturen* (`invoices.unsentDeposits`).

## 1.39.4

V-04 beschikbaarheid: `plan-runner.js` kent twee rijen (`main`: 2 tegelijk, 20 wachtend voor de AI-koppeling; `lead`: 1 tegelijk, 5 wachtend voor openbare tekeningen), `runPlanTask(methode, args, rij)`. `planWithinLimits` (plan-builder.js) weigert vóór het rekenen een plan met te veel vlakken, hoekpunten, elementen of vreemde coördinaten (de tekening komt wel binnen, zonder concept-offerte). Tests: `plan-builder.test.js`.

## 1.39.3

Openbare planner als verkoopkanaal (V-04), deel 2: server.js sluit `plannerCatalogOf` aan bij `registerDrawingRoutes` (`ordering` alleen voor de hoofdtenant met `storefront` en `shopOrdering` aan) en `createLeadQuote`: bij `POST /api/public/drawing` maakt de server met `quoteLinesFromPlan` (zelfde werkthread als de AI-koppeling) een conceptofferte, eigenaar is het gastaccount van de indiener (`submitDrawing` geeft nu `ownerId` terug), zonder klantrecord, met de contactgegevens in `customer` en een interne notitie. Alleen met de module Offertes aan; een fout of een plan zonder regels laat het indienen zelf slagen. Auditregel `tekening_ingediend` bevat `quoteId`, de melding aan het bedrijf noemt het offertenummer. Tests: `public-planner-lead.test.js`.

## 1.39.2

Werkorder automatisch klaarzetten bij akkoord (V-01). Na een akkoord (medewerker via status, klant via het portaal of de openbare link) maakt `workorders.createForAcceptedQuote` één werkorder met status `open` (zonder planning of uitvoerder, eigenaar = eigenaar van de offerte); daarna reserveert `stock.onWorkOrderChange` het materiaal en schrijft het auditlog `werkorder_automatisch_aangemaakt`. Er komt nooit een tweede werkorder als er al een van de offerte is; een fout laat het akkoord staan. Nieuwe instelling `autoWorkOrder` {enabled} (standaard aan, per omgeving) als schakelaar `werkorder-automatisch` bij Beheer > Modules (onderdeel van Werkorders). Nieuwe taak *Werkorders in te plannen* in `GET /api/tasks` (recht `planning`, module Planning aan; `workorders.listToSchedule`). De handmatige knop *Werkorder maken* blijft. Tests: `auto-work-order.test.js`.

## 1.39.1

- Een prijslijst inlezen voor een gearchiveerde leverancier wordt geweigerd (409 `supplier_archived`).
- Per regel worden koppeling en inkoopprijs samen of niet verwerkt (één transactie, `nested`-opties op `setForItem` en `addCostPrice`); de bestaande koppelingen komen uit één query in `priceListContext`.

## 1.39.0

Prijslijst van de leverancier inlezen (V-30), gebouwd op het importvenster van V-05.
- `POST /api/stock/price-lists/:supplierId` (+ `GET …/fields`, recht `voorraad`, `artikelen/supplier-price-list.js`): artikelen worden herkend op het artikelnummer van de leverancier, anders EAN, anders eigen code (tegenstrijdig = fout). Statussen nieuw (koppeling erbij), wijzigt, ongewijzigd, onbekend (overgeslagen) en fout; hoogstens 2000 regels.
- Prijs, bestelhoeveelheid en levertijd komen op de koppeling. Alleen bij de voorkeursleverancier (of een artikel zonder leverancier) wordt het ook de inkoopprijs van het artikel (`stock.addCostPrice`, historie, `repriceItem` volgt de prijsfactor); een backup-leverancier verandert nooit de prijs van het artikel.
- `suppliers.priceListContext` (twee queries) voor de koppelingen; `readTable` kent nu `maxRows`; audit `leverancier_prijslijst_ingelezen`.

## 1.38.0

Import uit Excel (V-05) voor klanten en artikelen. Het bestand wordt in de browser gelezen (ExcelJS, `shared/excel-import.js`) en als kopregel + rijen naar de server gestuurd; de server controleert en schrijft niets bij de controle.
- `platform/excel-import.js`: gedeelde kern (kolomkoppen herkennen met synoniemen, Nederlandse getallen, grenzen: 1000 rijen, 40 kolommen).
- `POST /api/customers/import` (+ `GET …/fields`, recht `klanten`): herkennen op e-mail, anders naam; adres bij PDOK (`addressGuard`); zakelijk en bedrijfsgegevens alleen met recht `beheer`; audit `klanten_geimporteerd`; hoogstens 500 klanten, 30 verzoeken per uur.
- `POST /api/stock/import-excel` (+ `GET …/fields`, recht `voorraad`): herkennen op artikelcode, `stock.create`/`stock.update` (EAN, inkoopprijshistorie, prijsfactor), beginvoorraad alleen bij nieuwe artikelen; audit `voorraad_artikelen_geimporteerd`.
- Verwerken is alles of niets op de controle: met fouten alleen met `skipErrors`.
- `server.js`: één regel, JSON-limiet 256 kB voor `/api/customers/import`.

## 1.37.3

Marge in de offerte-editor (V-02). `QuoteCore.margin` rekent per regel en in totaal (na korting) over de regels met een bekende kostprijs: materiaal met artikelcode en inkoopprijs, arbeid in uren met de kostprijs per uur uit de bedrijfsgegevens. Regels zonder kostprijs tellen niet mee en worden gemeld. Nieuwe route `GET /api/quote-costs?codes=` (recht `nacalculatie`, hoogstens 300 codes, alleen de eigen voorraad) die de inkoopprijzen geeft; valt onder de module Nacalculatie (uit = 409). Nieuw profielveld `minMarginPct` (intern, 0 = geen waarschuwing, hoogstens 99) bij Offertes > Bedrijfsgegevens. De kaart en de regelmarges zitten alleen in de editor (`offertes-margin.js`), niet in document, PDF, mail of openbare link. Tests: `quote-margin.test.js`.

## 1.37.2

Openbare planner als verkoopkanaal (V-04), deel 1. Nieuwe route `GET /api/public/planner-catalog` (drawings.js; zelfde organisatie, instelling en limiet als tekening indienen) met assortiment en consumentenprijzen uit `registerShopRoutes().publicCatalogOf` (alleen naam, prijs excl. btw, btw-tarief en voorraad). De planner (`shopcatalog.js` `loadPublic`, `app.js` `_publicPriceCard`) toont in stap 6 het totaal incl. btw, de knop *Materiaal bestellen* (bestaand `/winkelwagen/planner`, alleen als bestellen bij de hoofdtenant aan staat) en *Offerte voor aanleg aanvragen* (indienformulier). Tot de route in server.js is aangesloten (`plannerCatalogOf` bij `registerDrawingRoutes`) geeft hij `enabled: false` en blijft de planner zoals hij was. De concept-offerte bij een ingediende tekening volgt apart.

## 1.37.1

Audit 1.33.0, thema Accounts en toegang, deel 3.
- **B-26**: de ruime JSON-limieten (>= 512 kB) staan achter `gatedJson`: wie geen sessie heeft (en als gasten uit staan) krijgt de standaardlimiet van 16 kB, zodat een anonieme bezoeker de server niet herhaald megabytes laat inlezen. Openbare routes (`/api/public/*`) houden hun eigen limiet.
- **B-21**: inloggen met de toegangscode telt mislukte pogingen per bezoeker (10), voor alle bezoekers samen (30) en kent daarboven een kleine gedeelde extra ruimte (20) voor bezoekers zonder eigen mislukte poging: een juiste code komt dan nog binnen, maar er zijn per kwartier hoogstens 50 gokken mogelijk, ook vanaf veel adressen.
- **T-14**: `platform/process-guard.js`: `unhandledRejection` wordt gelogd (console + applicatielogboek, bron `proces`) en geteld voor Bewaking; `uncaughtException` doet hetzelfde en stopt het proces gecontroleerd (logboek wegschrijven, server sluiten, exit 1).
- **B-18**: `POST /api/plan/learn` met een `recognitionId` telt alleen mee voor de gebruiker die de herkenning liet doen, en de som van alle tellingen is begrensd op 1.000.000 (het aantal pixels van de werkresolutie).
- Tests: `process-guard.test.js`, `hardening.test.js`, `plan.test.js`.

## 1.37.0

Audit 1.33.0, thema Accounts en toegang, deel 2.
- **B-20**: de routes voor wachtwoord, profiel en 2FA eisen `identify(req)`; een gebruiker van een uitgeschakelde organisatie krijgt 401 `not_logged_in`.
- **B-35**: `POST /api/account/totp/setup` vraagt het huidige wachtwoord (fout = 400 `wrong_password`, telt mee in de pogingenblokkade); profielscherm heeft een wachtwoordveld.
- **B-22**: `settings.view()` slaat velden met `internal` of `platform` over; `GET /api/admin/settings` toont ze niet meer (eigen schermen en API's blijven).
- **B-34**: `guardedWipe` geeft een vaste melding; de databasefout is een verborgen `cause` die `platformError` via `withCause` aan de debugmodus geeft.
- Tests: `two-factor.test.js`, `settings.test.js`, `tenants-delete.test.js`.

## 1.36.9

Audit 1.33.0, thema Accounts en toegang, deel 1.
- **B-08**: schrijfroutes van het klantportaal (`/api/portal/requests` aanmaken, foto's toevoegen/verwijderen, intrekken; afspraak bevestigen; factuur betalen/controleren) geven voor een gast 403 `account_required` (`requireAccount` in `service-requests.js` en `portal.js`). Lezen blijft werken.
- **T-11**: het uurlijkse onderhoud ruimt gasten op die 30 dagen niet zijn gezien en geen plan of andere verwijzing hebben (`store.purgeStaleGuests`, hoogstens 200 per ronde; een verwijzing elders laat de gast staan).
- Test: `test/guest-hardening.test.js`.

## 1.36.8

Auditthema 4 (1.33.0), T-05:
- Nieuw `platform/list-paging.js`: harde bovengrens (`LIST_LIMIT` 2000), `?limit` en `?offset`, antwoord met `total` en `truncated`.
- `GET /api/quotes` en `GET /api/workorders` lezen een pagina (`listPage`, telquery alleen als de pagina vol is of niet vooraan begint); de klantlijsten in het portaal hebben dezelfde bovengrens.
- `GET /api/invoices` meldt `total` en `truncated` bij de bestaande grens van 1000 (voorheen stil afgekapt).
- `AquatechCommon.truncationNotice` toont kort een melding in de lijsten van offertes, werkorders en facturen als de lijst is ingekort.
- Bewust niet gedaan: `location_key` en `name_key` als kolom met index voor de dossiers; de sleutel is een hash van een in JavaScript genormaliseerd adres of naam, wat een migratie (alleen SQL) niet kan vullen zonder het gedrag te veranderen. De dossierquery's lezen alleen id en adres/naam (geen data), dus de kosten blijven klein.
- Test: `test/list-paging.test.js`.

## 1.36.7

Auditthema 4 (1.33.0), eerste deel:
- **B-09**: de klantweergave van een offerte (portaal, openbare link) geeft `version` mee (SHA-256 over nummer en gegevens zonder interne notities, vóór de optiekeuze); het akkoord stuurt hem terug en `decide` weigert met 409 `changed` bij een verschil. Afwijzen heeft de controle niet nodig.
- **B-24**: klant en openbare link krijgen van het bedrijfsprofiel alleen de documentgegevens (`CUSTOMER_PROFILE_FIELDS`); opslag, tarieven en voorrijkosten blijven intern.
- **B-25**: `owner` (id en inlognaam van de medewerker) ontbreekt in alle klantweergaven van een offerte.
- **B-23**: klant- en installatiedossier tonen offertes (met totaal) alleen met het recht `offertes`.
- **B-32**: `PUT /api/workorders/:id` zonder recht `planning` laat datum, tijden, werkdagen en uitvoerder ongemoeid (`keepPlanning`).
- **T-12**: eigen bodygrens van 128 kB voor `/api/quote-templates` en `/api/quote-profile`.
- **T-13**: een mislukte mail zet een concept-offerte terug (`restoreDraft`) en trekt een alleen daarvoor gemaakte afspraaklink in.
- **B-12 (vervolg)**: test dat de openbare offerte- en afspraaklinks binnen de organisatie van de gevonden rij schrijven.
- Tests: `test/audit-quotes-workorders.test.js`; bestaande akkoordtests sturen `version` mee.

## 1.36.6

Auditthema 3 (AI en mail, audit 1.33.0):
- **B-04**: `createMailer` weigert `mode: 'connector'` buiten de hoofdtenant (`settings.isMainTenant`, `connector_not_allowed`; ook bij opslaan via `PUT /api/admin/mail`), dagplafond van 1000 berichten per organisatie (`DAILY_MAIL_LIMIT`, in het geheugen, mislukte poging telt niet mee) en een limiet van 5 testmails per 10 minuten per organisatie.
- **B-36 en T-22**: nieuwe instelling `appPublicUrl` (`platform/app-address.js`, env `APP_PUBLIC_URL` als startwaarde; terugval op `shopPayment.publicUrl`). `pinShareBase` neemt de herkomst van offerte- en afspraaklinks nooit meer uit de browser: zonder openbaar adres geeft delen 409 `public_url_missing` (alleen een localhost-adres blijft toegestaan voor ontwikkeling). Het OAuth-adres van de AI-koppeling en de Bewaking-link gebruiken dezelfde instelling.
- **B-14**: een batch heeft hoogstens 5 berichten (was 20), elk bericht telt voor de limiet per koppeling, `zoek_klant` en `zoek_artikelen` hebben een eigen limiet (120 per uur), de klantlimiet van `maak_klant` staat vóór de adresopvraging en er is een limiet per bezoeker vóór de tokencontrole.
- **B-15**: de instructies en elke toolomschrijving zeggen dat veldinhoud gegevens zijn en nooit opdrachten; `boek_uren` en `boek_materiaal` zijn als ingrijpend gemarkeerd (`destructiveHint`) zodat de AI-app om bevestiging vraagt.
- **T-21**: de dagelijkse AI-teller en het dagmaximum horen bij de omgeving die de AI-sleutel levert (`aiTenantOf`): een testomgeving zonder eigen sleutel verbruikt geen extra tegoed.

## 1.36.5

Audit 1.33.0, thema Back-up/herstel:
- B-01: een back-up wordt in één stroom gecomprimeerd en versleuteld (geen onversleutelde `.tmp-*.db` meer); het ontsleutelde tussenbestand van terugzetten wordt direct na het inlezen gewist; het uurlijkse onderhoud (en de start) wist resten ouder dan een uur (`backup.js` `sweepLeftovers`) en tijdelijke schema's `aqt_scratch_*` (`pgdb.js` `dropStaleScratch`, aanmaaktijd in de schemanaam).
- B-17: `platform/identity-confirm.js` (herbevestiging, gedeeld met terugzetten) voor back-up verwijderen, Drive verbreken/koppelen en de Drive-kopie uitzetten; de nieuwste back-up is niet handmatig te wissen; Bewaking-controle `backup-verwijderd` (24 uur, uit het auditlog); frontend `beheer/reauth.js`.
- B-27: Bewaking-controle `tenantafscherming` (fout bij multitenancy, anders waarschuwing).
- T-09: `platform/backup-open-cache.js` bewaart een geopende back-up vijf minuten (teller, verlooptijd, opruimen).

## 1.36.4

`beheer/indeling.js`: openklappen van een groep sluit de andere; alleen de laatst geopende groep wordt onthouden (oudere bewaarde keuzes met meerdere groepen tonen alleen de eerste).

## 1.36.3

- Schakelaars `visma` (heeft Facturen nodig; adressen `/api/visma/**` dicht, niet meer automatisch doorsturen), `dashboard-cijfers` (`/api/kpis`, instelling `dashboardKpis`), `dashboard-taken` (`/api/tasks`, blok en bel) en `webshop-voorraadmelding` (formulier op de productpagina en de mails).
- De winkel krijgt `featureOn(id)` mee van de server.
- Een bladwijzer naar een tabblad van Artikelen waarvan het onderdeel uit staat (zoals Telling) opent dat tabblad niet meer.

## 1.36.2

- Schakelaars `etiketten`, `voorraadtelling` en `inkoop-inlezen` (onderdelen van de module voorraad) en een eigen schakelaar voor `ontvangst`; de adressen van een uitgezet onderdeel geven 409 `module_off`.
- `data-feature="<id>"` op een element verbergt het als de module of het onderdeel uit staat (`applyFeatures` in dashboard/modules.js, aangeroepen door de zijbalk).

## 1.36.1

Onderdelen met een eigen schakelaar voor Verkoop, Planner en werk en Klantcontact (geen migratie).
- Register: `configuration.blocked` (patronen met `*` voor één deel van het pad): staat het onderdeel zelf uit, dan geeft de server op die adressen 409 `module_off`, ook bij lezen (staat alleen de module erboven uit, dan geldt haar bestaande regel: schrijven dicht, lezen blijft) (`blockedRoutes`, `matchesRoute`; middleware in server.js, hoofdletters en een slash aan het eind tellen mee). `configuration` geldt nu ook voor regels in `FEATURES`.
- Nieuwe schakelaars: `nacalculatie` (kaart, nodig: werkorders), `offertesjablonen`, `factuur-online-betalen` (`invoicePayments.enabled` via `switchedOn`: geen knop Nu betalen, geen betaallink in de mail; lopende betalingen en de webhook blijven werken), `plan-herkennen-ai` (`aiAvailable`, de planner valt terug op lokale herkenning), `afspraaklink` (maken en versturen dicht; een al verstuurde link blijft voor de klant werken en is nog in te trekken) en `installatiedossier`.
- Frontend: `AquatechModuleTools.featureOn(id)` (via het gedeelde `api/config`); de werkorder verbergt Nacalculatie en het blok Afspraak, de offerte de sjabloonkaart, het portaal de installaties per adres.
- Testsuite: een nieuw testschema is een kopie van één gemigreerd sjabloonschema in plaats van elke keer alle migraties (`database/test-template.js`); de suite loopt daardoor ruim binnen de tijdslimiet van CI. `test/test-template.test.js` bewaakt dat de kopie exact gelijk is aan een echt gemigreerd schema. De app zelf migreert zoals altijd.

## 1.36.0

Scherm Beheer > Modules (`frontend/beheer/modules.js`, eigen paneel `tab-modules`, stijl `.md-*` in beheer.css; geen migratie).
- Tekent de indeling uit `switchTree()` en leest en schrijft via `GET|PUT /api/admin/modules`; alleen gewijzigde schakelaars gaan mee. Zoekveld, filter Alles/Aan/Uit, teller, snelkeuze per categorie, Alles aan/uit per categorie, blok Altijd aan.
- Schakelaars zijn echte checkboxen met `role="switch"` (toetsenbord en schermlezer), tikdoel 40 px; op slot (webshop buiten de hoofdorganisatie, uitbesteden zonder multitenancy) met de reden erbij.
- Register: `section` (link Instellen naar de sectie van Beheer) en `switchTitle` (naam op de kaart).
- `AquatechNav.setDisabled(flags)` in `shared/sidebar.js`: de zijbalk volgt direct na het opslaan.
- Het oude formulier `s-modules` is weg.

## 1.35.1

Voorbereiding voor het nieuwe scherm Beheer > Modules (geen migratie).
- `frontend/dashboard/modules.js`: categorieën (`CATEGORIES`), de lijst Altijd aan (`ALWAYS_ON`) en schakelaars zonder eigen pagina (`FEATURES`). Een module krijgt `category` + `summary`; een onderdeel met een eigen schakelaar is een module met `partOf` + `ownSwitch` of een regel in `FEATURES`. `needs` = werkt alleen als die module aan staat. Nieuwe hulpfuncties `switchTree`, `switchIds`, `entryOf`, `titleOf`; `isOn` volgt nu ook `needs` en onderdelen van onderdelen.
- Een schakelaar met `setting` bedient een bestaande instelling (offerte-opvolging, betalingsherinneringen, tekening indienen, automatische bestelvoorstellen, de webshop met bestellen, gastbestellen, offerte aanvragen, planner, Google Analytics en Clarity, seizoensherinneringen, AI-koppeling): er blijft één waarheid.
- `platform/module-switches.js`: `flagsOf` (de vlaggen zoals ze gelden, ook in `GET /api/config`), `lockedOf` (uitbesteden zonder multitenancy, de webshop buiten de hoofdtenant) en `apply`. Routes `GET|PUT /api/admin/modules` (recht `beheer`, alles of niets, audit `modules_gewijzigd`; onbekende id 400, op slot 409 `module_locked`, onderdeel van een uitgezette module 409 `module_off`).
- Plannenoverzicht is een onderdeel van de Beregeningsplanner, Webshopbestellingen van de Webshop.

- Planner op een telefoon: de menuknop van de zijbalk is in de kopbalk even hoog als de andere knoppen (layoutcheck).

## 1.35.0

Layoutpunten L-04 t/m L-07 uit de layoutcheck: het winkelwagenpictogram staat als eigen bestand `assets/icon-winkelwagen.svg` (CSP `img-src 'self'` blokkeerde de data-URI), `.svg` is toegevoegd aan de shop-assets, knoppen erven het lettertype (`button { font-family: inherit }`), voorraadlabel op productkaarten minimaal 12 px, zoekknop 44 px breed en hoog op smalle schermen, en het inline `style` van het honeypotveld op Registreren en Planner is vervangen door de klasse `.trap`.

## 1.34.9

Planner (L-09): op schermen tot 760 px krijgen `.tbtn`, de ongedaan-maken/opnieuw-knoppen in de kopbalk en `.step`/`.step-nav .btn` een minimale hoogte van 40 px (voorheen alleen bij `pointer: coarse`); legendatitel van 10 naar 12 px.

## 1.34.8

Layoutcheck-bevindingen L-02, L-03, L-10, L-12 en L-13 (thema Beheer + app-shell mobiel):
- `beheer.css`: `.sc-block`, labels en keuzelijsten krimpen (min-width: 0), zodat de fieldsets op 375 px niet breder zijn dan het scherm; `.btn.small` (ook als `a`) is op smal scherm 40 px hoog.
- `dashboard.css`: organisatiewisselaar mag krimpen, gebruikersmenu en belknop niet; belknop 40x40 px.
- `brand.css`: scrollschaduw op `.tablewrap` onder 700 px; `sidebar.css`: nieuwsbadge 11 px.
- `profiel/ai-connections.js`: een klant vraagt de AI-koppelingen niet meer op (voorkomt een 403 in de console).

## 1.34.7

Audit 1.33.0, thema webshopbetalingen en facturen, deel 4 (bedrading in `server.js`). Geen migratie.

- **T-16**: de factuur- en de bevestigingsstap na een betaling hebben een sleutel (`factuur`, `bevestiging`); een mislukte stap wordt door `catchUpPaid` opnieuw geprobeerd. Een bevestigingsmail die niet verstuurd kon worden telt als mislukt (behalve zonder mailserver). Na de laatste poging: auditregel `webshop_betaalstap_mislukt`.
- **T-08, T-17**: `onLatePayment` schrijft `webshop_betaling_teruggestort`, mailt de klant (`sendLatePayment`) en werkt de melding `webshop-terugbetalen` in Bewaking bij (`webOrders.lateRefundsNeeded`; sluit vanzelf als er niets meer openstaat).
- **B-13**: `app.locals.webPaymentsRelease` loopt elke vijf minuten (niet tijdens onderhoud) en geeft de voorraad van onbetaalde online bestellingen vrij.
- **Betaling na creditering**: `invoicePayments.onPaidAfterCredit` → auditregel `factuur_betaald_na_creditering` en melding `factuurbetaling-na-creditering` in Bewaking.
- **T-03**: online factuurbetalen is hard beperkt tot de hoofdtenant (`mainTenantId` in `createInvoicePayments`): in een andere omgeving geen knop in het portaal, geen betaallink in de mail en geen betaling; de webhook en de betaallink zonder inlog kenden al alleen de hoofdtenant.
- **B-31, reviewpunt**: de uploadlimiet per bestelling voor de eigen pakbon telt per account (`pakbon-bestelling:<account>:<bestelling>`), zodat een ander account de limiet van de eigenaar niet kan opmaken.
- **Reviewpunt**: de bestelling onthoudt of de klant zijn bevestiging al heeft (`mail.customerSent`); mislukt alleen de melding aan het bedrijf, dan krijgt de klant bij de nieuwe poging geen tweede bevestiging.

## 1.34.6

Audit 1.33.0, thema webshopbetalingen en facturen, deel 3. Geen migratie.

- **T-19** (`web-orders.js` `attachToUser`, `storefront.js`): bij het koppelen van een gastbestelling aan een account gaan de retouren van die bestelling mee (één transactie). De intrekroute zoekt de retour via de toegang tot de bestelling (`orderAccessOf`); een retour zonder eigenaar van een al gekoppelde bestelling is daardoor ook in te trekken, een retour van een ander account niet.
- **B-31** (`order-slips.js` `inspectSlip`): hoogstens twee controles tegelijk; een derde krijgt meteen 429 met `Retry-After` in plaats van nog een werkthread. Daarnaast hoogstens tien uploads per bestelling per minuut. De plek komt ook vrij als de werkthread zonder bericht stopt.
- **B-39** (`POST /afrekenen`): de limiet op bestelpogingen en de captcha staan vóór het doorrekenen van de wagen. Het bijwerken van het totaal (`action=update`, ook op de achtergrond) heeft een eigen limiet van 300 per uur per bezoeker, zodat gewoon invullen de bestelpogingen niet opmaakt.
- **Reviewpunt #422**: het plafond van twee onbetaalde gastbestellingen per e-mailadres telt alleen bestellingen die nog voorraad vasthouden; na de vasthoudtijd van 30 minuten is het adres weer vrij (iemand kan het adres van een ander dus niet langer hinderen). De query houdt `lower(email)`: dat is precies de index `web_orders_email (tenant_id, lower(email))`.

## 1.34.5

Audit 1.33.0, thema webshopbetalingen en facturen, deel 2. Geen migratie.

- **T-02 Crediteren begrensd** (`verkoop/invoices.js`): bij definitief maken van een creditfactuur controleert `creditProblem` (met een rijslot op de oorspronkelijke factuur) dat de som van de definitieve credits niet boven het factuurbedrag komt en dat per artikelcode niet meer wordt gecrediteerd dan er gefactureerd is (409); daarmee komt ook de voorraad nooit vaker terug dan hij is afgeboekt. `credit()` maakt een nieuw concept met alleen de regels die nog niet definitief gecrediteerd zijn (`creditedSoFar`) en weigert als alles al gecrediteerd is.
- **B-19 Betaald/onbetaald** (`POST /api/invoices/:id/paid`): auditregels `factuur_betaald` en `factuur_onbetaald` (alleen bij een echte wijziging). Terugzetten op openstaand van een factuur met een geslaagde online betaling (portaal, betaallink of online betaalde webshopbestelling) geeft 409 `confirm_required`; met `confirm: true` gaat het door en staat dat in de auditregel. Facturen vraagt de bevestiging.
- **T-15 Visma-redirect** (`verkoop/visma.js`): de vaste standaard met het productiedomein en het oude pad buiten `/app` is weg. Zonder eigen redirect URI geldt het webadres uit Beheer > Webshop > Betalen + `app/api/visma/callback`; ontbreken beide, dan weigert verbinden met een duidelijke melding. Een ingevulde redirect URI moet met https beginnen en op `/app/api/visma/callback` eindigen, anders 400. Een eerder bewaarde waarde met het oude pad telt als leeg.
- **Betaling op een gecrediteerde factuur** (`verkoop/invoice-payments.js`): nieuwe haak `onPaidAfterCredit`, één keer per betaling; de aansluiting op audit en Bewaking volgt in de laatste PR van dit thema (server.js).
- Tests: crediteren (gedeeltelijk, te veel, alles), auditregels, bevestiging bij online betaald, de haak, en dat webhook en betaallink een factuur van een andere organisatie niet raken (B-12).

## 1.34.4

Audit B-03 (vervolg): de Dockerfile en `deploy/apps01/compose.yml` zetten het basisimage `node:22-alpine` en `cloudflared` op digest vast (cloudflared op versie 2026.9.3 in plaats van `latest`). `update.sh` controleert na het ophalen de cosign-handtekening van het image (identiteit: `release.yml` op `master` van deze repo) voordat de onderhoudsmodus aan gaat; een ongeldige of ontbrekende handtekening stopt de update en slaat die versie over. De controle werkt zodra cosign op de server staat (nieuwe servertaak `011-image-handtekening-controleren`, die ook `update.sh` vernieuwt); `IMAGE_SIGNATURE` in `.env` kent `auto` (standaard), `required` en `off`. Het ondertekenen zelf zit in `release.yml` (aparte PR).

## 1.34.3

Audit 1.33.0, thema webshopbetalingen (deel 1).
- **B-13** Online bestellingen krijgen `data.stockHoldUntil` (30 minuten, `PAY_HOLD_MINUTES`). `releaseUnpaidHolds` geeft daarna de voorraad vrij (`reservationReleasedAt`); `holdForPayment` reserveert opnieuw bij het starten van een betaling (onder het rijslot, geweigerd bij te weinig voorraad: `?betaalfout=2`) en `changePay` reserveert opnieuw bij betaald na vrijgave. Plafond op openstaande onbetaalde gastbestellingen: 2 per e-mailadres (`countOpenUnpaidGuest`), 3 per bezoeker (in het geheugen, `unpaidAmong`). De herinneringsmail belooft na het vrijgeven geen reservering meer.
- **T-08** Betaald op een geannuleerde bestelling: geen betaalhaken (bevestiging, factuur), `pay.paidAfterCancel`, automatisch terugbetalen (sleutel `annulering`) en de nieuwe haak `onLatePayment`. Vervallen annuleert de openstaande betaling bij Mollie waar dat kan (`mollie.cancelPayment`); een nieuwe betaling wordt alleen vastgelegd als de bestelling onder het rijslot nog nieuw is.
- **T-16** `onPaid(hook, { key })`: stappen met een sleutel worden bijgehouden in `pay.hooks` en door `catchUpPaid` opnieuw geprobeerd (na 10 minuten, hoogstens 5 keer, daarna `onHookFailed`). De sleutels worden in een volgende wijziging aan de factuur en de bevestigingsmail gehangen.
- **T-17** Een tweede geslaagde betaling komt in `pay.duplicates` en wordt op die betaling zelf terugbetaald.
- **T-18** Terugbetalen in drie stappen: aanvraag vastleggen (`status: 'aangevraagd'`, onder het rijslot), Mollie, afronden. Een weigering haalt de aanvraag weg; bij een onbekende uitkomst stemt `reconcileRefunds` af met `mollie.listRefunds` (onze sleutel gaat als metadata mee) en vervalt de aanvraag na 15 minuten zonder spoor.
- **T-20** De Mollie-webhook werkt ook als de webshop uit staat.
- De uurlijkse vervalronde (`expireUnpaid`) doet ook het vrijgeven, het afstemmen en het inhalen.

## 1.34.2

Audit B-33 (vervolg): `vault.fingerprint()` geeft een SHA-256 over een apart met HKDF afgeleide sleutel, ingekort tot 96 bit (zes groepen van vier tekens); niet terug te rekenen naar de hoofdsleutel. `GET /api/admin/backups` (alleen hoofdbeheerders) geeft `keyFingerprint` mee; Beheer toont hem in het blok Back-ups. Tests in `backup-restore-routes.test.js`.

## 1.34.1

- Artikelen: `ArtikelenMedia.setup` krijgt `api` mee (L-01, "api is not defined"); test `artikelen-media-setup.test.js`.
- `shared/brand.css`: `button { font-family: inherit }` (L-11); `beheer/beheer.css` en `artikelen/artikelen.css`: op smal scherm een hoger tikdoel voor `.btn.small` en `.linkbtn` (L-08).

## 1.34.0

Audit T-07, geen migratie:
- `migratePg` weigert een schemaversie die hoger is dan de code kent (`database nieuwer dan de code`); `AQUATECH_ALLOW_NEWER_SCHEMA=1` slaat dat bewust over.
- `update.sh` herkent die melding na een mislukte terugval en meldt "Database nieuwer dan versie X: herstel uit back-up nodig" in plaats van een algemene fout. Geldt vanaf de eerste versie die deze controle bevat (een oudere vorige versie kent hem nog niet).

## 1.33.9

- Audit B-16: bij wissen gaan ook IP-adres, doorgestuurd IP, browser en gebruikers-id uit het offerte-akkoordbewijs; de inzage heeft de tabbladen *Akkoorden offertes* en *Afspraaklogboek*; `POST /api/customers/:id/anonymize` vraagt `password` (en `totp` bij tweestapsverificatie, met een grens van 5 mislukte pogingen per 15 minuten per beheerder, audit `klant_wissen_wachtwoord_fout`); `GET /api/customers/:id/anonymize-preview` telt werkorders die alleen via `customer_id` gekoppeld zijn (`weakLinksOf`) en de klantkaart toont die waarschuwing.
- Audit T-10: `purchaseOrders.receive` dwingt zelf `seen` (409 `changed`) en `allowOver` (409 `over_received`) af, zodat de Artikelen-route en de orderpick-app dezelfde regel delen; de frontend stuurt per poging een `Idempotency-Key` en vraagt bevestiging bij een overschot.
- Audit B-38: netguard blokkeert ook 6to4 (2002::/16), Teredo (2001::/32), IPv4-compatibel (::/96), site-local (fec0::/10) en 192.88.99.0/24.

## 1.33.8

Audit 1.33.0, punten B-05, B-10 en B-12.
- B-05: `payable()` weigert een gecrediteerde factuur (`creditedAt`); het portaal toont `credited`, `start()` en de betaallink geven een nette melding, en een gecrediteerde factuur telt niet meer als te laat.
- B-12: verzoeken zonder inlog draaien nu binnen de RLS-afscherming: de webshop (hoofdmap) in de hoofdtenant, openbare offerte-, afspraak-, tekening- en betaallinks en de Mollie-factuurwebhook in de organisatie van de gevonden rij (`scopeToTenant`). Zoeken op token-hash en inloggen blijven bewust over organisaties heen. Niet gedaan: de scope van een ingelogd verzoek beperken tot de actieve omgeving (gebruikers, rollen en instellingen van de live-tenant worden ook vanuit een testomgeving gelezen).
- B-10: compose.yml geeft `TRUSTED_PROXIES` door; servertaak 008 zet het subnet van het compose-netwerk in `.env` en vernieuwt compose.yml, zodat proxykoppen alleen van de tunnel geloofd worden en niet van elk ander privé-adres (verbindingen via de gepubliceerde poort 3300 komen via de Docker-gateway en blijven vertrouwd).

## 1.33.7

Audit B-11 (scripts), geen migratie, geen servertaak nodig (het vaste commando haalt servertaken.sh altijd vers op):
- `servertaken.sh openstaand` toont vóór de bevestiging wie de commit maakte, wanneer, de titel en of GitHub de handtekening verifieert.
- `db-local.sh` en `setup-app-update.sh` zetten een branchnaam (standaard `master`) eenmalig om naar een commit en tonen die; alle bestanden van de run komen van die ene commit.
- Het releasetoken zit niet meer in de git-config (workflowwijziging, aparte PR).

## 1.33.6

Audit B-33 (deel 1), geen migratie, servertaak `010-back-up-integriteitscontrole`:
- `pg-backup.sh` schrijft naast elke `aquatech-*.dump.enc` een `.hmac` (HMAC-SHA256, sleutel afgeleid uit de hoofdsleutel); opruimen verwijdert hem mee.
- `restore-test.sh` en `db-local.sh restore` controleren hem vóór het ontsleutelen: een afwijking is `mislukt`/stopt het terugzetten; een oude dump zonder `.hmac` geeft een opmerking.
- Nog open uit B-33: een vingerafdruk van de hoofdsleutel in Beheer (raakt vault/server.js; apart).

## 1.33.5

Audit B-37, geen migratie:
- `docker-compose.yml`: `POSTGRES_PASSWORD` is verplicht (geen publiek bekend standaardwachtwoord meer); `.env.example` en README aangepast.
- `hub/Dockerfile`: `HEALTHCHECK` op `/api/health` in het image zelf. Bewust niet gedaan: `USER node` in het image; de app start als root om `/data` aan uid 1000 te geven (`dropPrivileges`) en dat ligt in de productie-compose vast met `cap_add`.
- Let op voor bestaande installaties met deze voorbeeld-compose: zij gebruikten het oude standaardwachtwoord. Zet `POSTGRES_PASSWORD=aquatech-lokaal` in `.env` om verder te gaan met het bestaande databasevolume; een nieuw wachtwoord past het volume niet aan. (De productie-installatie op apps01 gebruikt `compose.localdb.yml` en is niet geraakt.)

## 1.33.4

Audit B-28 en B-29 (Uitbesteden), geen migratie:
- Een open aanbod (aan iedereen) wordt bij "Aannemen" een aanvraag: `request` houdt het aanbod vast voor de aanvragende organisatie (`receiver_tenant_id` gevuld, `received_work_order_id` leeg = `pending`), de uitbesteder bevestigt (`POST /api/outsourcing/offers/:id/approve`, maakt dan pas de werkorder met klantgegevens) of wijst af (`…/reject`, het aanbod staat weer open voor anderen, de afgewezene komt in `declined`). De aanvrager kan zijn aanvraag zelf intrekken (`decline`). Een gericht aanbod blijft direct aan te nemen. Audit `opdracht_aangevraagd|bevestigd|aanvraag_afgewezen`.
- Het voorbeeld van een open aanbod toont de neutrale titel "Werkorder" (de titel kan klantgegevens bevatten).
- Aanbieden is begrensd op 20 per organisatie per uur (429 `rate_limited`, geteld uit `work_order_offers`) en een ontvanger krijgt per werkorder één aanbiedingsmail (`offeredBefore`), ook na intrekken en opnieuw aanbieden.

## 1.33.3

- Audit T-06: `update.sh` stopt de update vóór het vervangen van de container als `backup.js create` faalt (alleen exitcode 2 = oude versie kent `create` niet, of een eerste installatie zonder draaiende versie, gaat door met een waarschuwing); de huidige versie blijft draaien en run.json meldt `mislukt`. Servertaak `009-update-script-stopt-bij-mislukte-back-up` (zelfde handeling als 001) installeert het nieuwe script.

## 1.33.2

- Audit B-06: de controle op verplicht wachtwoord wijzigen, de no-store-kop en het 404-antwoord voor onbekende API-routes herkennen het API-pad nu hoofdletterongevoelig (`isApiPath`), dus `/API/…` omzeilt ze niet meer.
- Audit T-04: Permissions-Policy `camera=(self)` (eigen site) in plaats van `camera=()`; de rest blijft uit.
- Audit B-07: `accessCode` en `guestAccess` wijzigen (en resetten) mag alleen een hoofdbeheerder of wie al met de toegangscode is ingelogd; de back-uppoort laat de systeemgebruiker (toegangscode) niet meer toe. Test: `entry-hardening.test.js`.

## 1.33.1

Auditpunt T-01 (1.33.0): ondersteund, getest volledig herstel vanaf de Drive-kopie.
- `node src/backup.js noodherstel <back-up.db.enc>` (`restoreAll({ emergency: true })`, schakelaar `AQUATECH_EMERGENCY_RESTORE=1`): zet de hele app-back-up terug in een lege database, alles of niets; weigert zodra in welke tabel dan ook rijen staan (behalve de hoofdtenant).
- `pve/db-local.sh restore-app <bestand>` / `localdb/local-db.sh restore-app`: richt de eigen PostgreSQL in op een nieuwe server (`provision_local_db`, nu gedeeld met `migrate`), zet het terugzetten in een eenmalige app-container en start de app pas na een geslaagd herstel.
- Draaiboek in `deploy/apps01/README.md` (hoofdsleutel uit de wachtwoordkluis, back-up met de hand uit Drive). Tests in `backup-restore-all.test.js` en `deploy-localdb.test.js`; het terugzetten deelt `restoreAll` met de wekelijkse Drive-hersteltest.

## 1.33.0

Offline tellen voor de voorraadtelling: `shared/offline-core.js` cachet `api/orderpick/counts/open` en de blinde regels per locatie (`CACHEABLE`) en zet de ingave `POST api/orderpick/counts/:id/lines/:lineId/count` in de offline wachtrij (`QUEUEABLE`; de ingave heeft een eigen `clientId`). `orderpick/counting.js` haalt alle locaties van de lopende telling alvast op, toont een ingave zonder verbinding als geteld met de aantekening "wacht op verbinding" (bewaard op het toestel, per gebruiker en omgeving) en zet bij het versturen of weggooien de echte stand terug. Afsluiten, hertellen en beheer blijven online. Tests: `offline.test.js` uitgebreid; in een echte browser met de service worker (offline tellen, daarna online: server heeft de ingave, geen consolefouten).

## 1.32.9

Opschoning van `frontend/beregening/js/app.js` (2582 regels): het blok Controle en indienen (controlebalk, tekening indienen, goedkeuren en het leren van een herkenning, ruim 280 regels) staat nu in `beregening/js/app-controle.js`, dat de methoden op `App` zet (`Object.assign`). `app.js` geeft de gedeelde hulpmiddelen mee via `App.helpers`; `index.html` laadt `app-controle.js` na `app.js`. Geen gedrag veranderd: in een echte browser vergeleken met de vorige versie (zelfde methoden aanwezig, planner en tekenen-zonder-account laden zonder consolefouten).

## 1.32.8

Opschoning van `frontend/beheer/beheer.js`: de schermen Seizoensherinneringen, Betalingsherinneringen (`beheer/herinneringen.js`) en Etiketsjablonen (`beheer/etiketten.js`) staan nu in eigen bestanden (ruim 160 regels uit beheer.js). `index.html` laadt ze vóór `beheer.js`. Geen gedrag veranderd: in een echte browser vergeleken met de vorige versie (zelfde weergave, toevoegen van een etiketsjabloon werkt, geen consolefouten).

## 1.32.7

Opschoning van `frontend/facturen/facturen.js` (1514 regels): het Visma-scherm (verbinden, app-gegevens, bediening, overzicht en logboek, ruim 350 regels) staat nu in `facturen/visma.js` als fabriek `window.Facturen.createVisma(context)`; `facturen.js` geeft de gedeelde hulpfuncties en de stand mee en gebruikt `loadVisma`, `setupVisma` en `vismaReturn`. De pagina laadt `visma.js` vóór `facturen.js`. Geen gedrag veranderd: dezelfde weergave en dezelfde API-aanroepen (handmatig vergeleken met de vorige versie in een echte browser: Visma-tabblad zonder fouten).

## 1.32.6

Voorraadtelling, fase 5 (verpakkingsinvoer): `stockCounts.blindLines` geeft per regel de actieve verpakkingen (`packagings` met naam en factor, nooit prijzen; één query via `packagingsByItem`). Het tellen in de orderpick-app toont per verpakking een aantalveld naast *Losse stuks*; `Core.totalOf` rekent aantal × factor + los om naar één getal in de basiseenheid, dat zoals altijd als `qty` met `clientId` wordt opgeslagen (de server en het logboek veranderen niet). Offline tellen blijft een eigen vervolg (raakt `offline-core.js` en `sw.js`). Bereik per locatie bestond al bij het starten van een tussentijdse telling. Tests: `stock-counts.test.js`, `counting-core.test.js`.

## 1.32.5

Orderpick: een bestelling openen zet een eigen geschiedenisregel (`pushState`, `?id=`); `onPopState` toont bij terug de lijst en bij vooruit weer de bestelling. Het afronden van een pick vervangt de regel zoals voorheen (geen terugkeer naar een afgeronde bestelling). Tabbladen Ontvangen en Tellen blijven buiten deze wijziging. Test in `orderpick-modes.test.js`.

## 1.32.4

Doorlichtingspunt 13 (synchrone databasebrug afbouwen), vervolg: `workorders.listAsync` voert de lijstquery van `GET /api/workorders` uit via `db.async` (pool bij PostgreSQL), zodat een grote werkorderlijst de hoofdthread niet vasthoudt. `list` blijft voor de overige aanroepers (portaal, AI-koppeling); beide delen één querybouwer (`listQuery`) en één omzetting (`workOrdersFromRows`).

## 1.32.3

Offertes versturen (losse mail en bulk) reserveert per ontvangend e-mailadres vooraf een plek (atomair, dus ook bij parallelle verzoeken) en geeft die terug bij een mislukte verzending (`beveiliging/recipient-limit.js`, 5 per uur per organisatie, in het geheugen); daarboven 429 `recipient_limited` bij de losse mail en een overgeslagen regel bij bulk. Bovenop de bestaande limiet per gebruiker.

## 1.32.2

- Migratie 97: alle id's en verwijzingen naar id's (197 kolommen in 62 tabellen, o.a. tenant, gebruiker, plan, offerte, factuur, werkorder, bestelling en artikel) gaan van tekst naar het type uuid. Kleinere tabellen en indexen, en de database weigert nu een verwijzing naar iets wat geen id is. Waarden die al een uuid zijn blijven gelijk; een andere waarde (zou niet moeten voorkomen) krijgt in elke kolom dezelfde afgeleide uuid, zodat verwijzingen blijven kloppen. Bewust tekst gebleven: id's van buiten (WooCommerce, Mollie, Visma), `invoices.shop_order_id`, `client_id` van de offline wachtrij, `request_id`, `step_id` en `material_id`.
- Een id in een adres of verzoek dat geen uuid is, vindt nooit een rij: lezen en wijzigen geven niets terug (404), schrijven met zo'n waarde blijft een fout. De tenantafscherming (policies) vergelijkt als tekst.
- Deterministische regel-id's van de webshoprapportage zijn nu uuid's (afgeleid van dezelfde invoer).

## 1.32.1

- Migratie 96: een voorraadreservering hoort bij een werkorder óf een webshopbestelling. De tekstkolom `work_order_id` met `order:<id>` is gesplitst in `work_order_id` en `web_order_id`, elk met een echte verwijzing (de reservering verdwijnt mee met de order) en een controle dat precies één is gevuld. Reserveringen van orders die niet meer bestaan worden bij de migratie verwijderd. Een back-up van vóór deze migratie wordt bij het terugzetten automatisch gesplitst.

## 1.32.0

- Migratie 95: de kolom `data` van `web_orders`, `work_orders`, `invoices` en `quotes` is nu JSONB (gecontroleerde JSON, kleiner in de back-up). De pg-driver geeft de waarde als dezelfde JSON-tekst terug, dus de code verandert niet.
- NUL-tekens in invoer (ook de JSON-schrijfwijze `\u0000`) worden vóór het opslaan weggehaald, omdat JSONB die weigert; een bestelling met zo'n teken in de naam geeft dus geen databasefout meer.
- De controle dat `data` een object is, geldt in migratie 95 ook voor bestaande rijen (niet meer `NOT VALID`).
- De `contentHash` van een nieuw akkoordbewijs van een offerte wordt berekend over JSON met alfabetisch gesorteerde sleutels (`platform/stable-json.js`), omdat JSONB de sleutelvolgorde niet bewaart. Het bewijs is een referentie en wordt nergens opnieuw berekend; herberekenen kan alleen met dezelfde stabiele volgorde.

## 1.31.9

Migratie 94 (database-doorlichting 2026-11-20, stap 3 van de opzet): alle 142 kolommen `*_at` (aangemaakt, bijgewerkt, verlopen, enz.) zijn van `TEXT` naar `TIMESTAMPTZ` omgezet. Productiecijfers uit servertaak 006: de grootste tabel is 36 MB (`item_images`), de rest onder 4 MB, dus de omzetting duurt milliseconden. De pg-driver geeft ze terug als dezelfde ISO-tekst (`database/pg-types.js`), de verbinding staat op UTC (`SET TIME ZONE 'UTC'` in werkthread en pool), dus de rest van de code blijft gelijk. Een waarde die geen ISO-tijdstip is wordt NULL (bij NOT NULL: 1970-01-01). `monitor_incidents`: de meldmomenten gebruikten lege tekst voor 'nog niet'; nu NULL (code in `monitoring.js` en testdata aangepast, de cursor `before` wordt eerst gecontroleerd). `ai-usage.js` groepeert per periode met `to_char(... AT TIME ZONE 'UTC')` in plaats van `substr`. Datum- en tijdkolommen zonder `_at` (bijvoorbeeld `invoice_date`, `planned_date`, `start_time`) blijven tekst.

## 1.31.8

De Drive-test haalt de back-up op en vergelijkt hem zoals voorheen; daarna zet `platform/drive-restore-app-check.js` het bestand klaar in `update/request/drive-restore/` voor het hostscript `restore-test-drive.sh` (path-unit `aquatech-restore-test-drive.path`). Dat script start een wegwerpdatabase op een intern netwerk zonder uitgang, zet de hele back-up terug met een eenmalige container van het app-image (`node src/backup.js restore-into`, alleen met `AQUATECH_RESTORE_TEST=1`; `platform/backup-restore-all.js`, `importLines` kreeg de optie `deferForeignKeys`) en draait daarna dezelfde app-controle als de lokale hersteltest. Die controle is verplaatst naar `restore-app-check.sh`, dat beide scripts laden. De uitslag (`update/status/drive-restore-app.json`) komt als extra regels in de lijst van de Drive-test; een mislukte app maakt de run `mislukt`, een stil hostscript een waarschuwing. Servertaak `007-hersteltest-drive-app-controle` installeert alles. Tests: `restore-test-drive-script.test.js`, `drive-restore-app-check.test.js`, `backup-restore-all.test.js`, bijgewerkte `host-tasks.test.js`.

## 1.31.7

`shared/sidebar.js`: accordeon in de zijbalk (ook in de mobiele lade). Bij het laden staat de groep met de huidige pagina open; een eigen keuze op pagina's zonder groep wordt als één sleutel onthouden (`aquatech_nav_groups`, het oude object met meerdere groepen wordt tot één groep teruggebracht).

## 1.31.6

Servertaak `006-database-grootte-en-indexgebruik` (alleen lezen, `PGOPTIONS default_transaction_read_only`): toont de 25 grootste tabellen en de ongebruikte indexen van de productiedatabase en bewaart de uitvoer in `update/status/db-stats.txt`. Geeft de cijfers voor de beslissing over zware kolomomzettingen (database-doorlichting 2026-11-20).

## 1.31.5

Migratie 93 (database-doorlichting 2026-11-20, stap 2 van de opzet): 22 vlagkolommen (`stock_items.archived`, `shop_dirty`, `shop_sync`, `stock_managed`, `has_variants`, `users.disabled`, `platform_admin`, `tenants.disabled`, `news.pinned`, `visma_log.ok` en andere) krijgen een `CHECK (kolom IN (0, 1))`, `NOT VALID`: bestaande rijen worden niet gecontroleerd, nieuwe en gewijzigde wel. Bewust geen echte `boolean`-kolommen: de code schrijft en vergelijkt overal met 0 en 1, dus een omzetting levert risico en geen winst op.

## 1.31.4

Stap 1 van `opzet-timestamptz-uuid.md` (database-doorlichting 2026-11-20), geen migratie en geen gedragsverandering: `database/pg-types.js` registreert in de werkthread en de pool dezelfde parsers (BIGINT en NUMERIC als getal, `timestamptz`/`timestamp` als ISO-tekst met milliseconden en Z, `jsonb` als JSON-tekst, `boolean` als 1 of 0). Zo blijft de code gelijk als kolommen in de volgende stappen van type veranderen. Test: `test/pg-types.test.js`.

## 1.31.3

- Webshopsync: koppelingen, standen en prijzen worden per ronde in bulk (`UPDATE … FROM unnest`) en alleen bij een verschil weggeschreven; het bijwerkmoment van een ongewijzigd artikel wordt hooguit eens per dag vernieuwd.
- `shop_products` wordt bijgewerkt met één upsert (alleen veranderde rijen) en verdwenen producten worden gewist, in plaats van alles wissen en per product invoegen.
- Test: een ronde zonder verschillen kost bij 60 artikelen minder dan 25 queries.

## 1.31.2

Migratie 92 (database-doorlichting 2026-11-20): `NOT VALID` foreign keys (DEFERRABLE) op `invoices` (werkorder, offerte, klant, debiteur), `work_orders.quote_id`, `stock_items.parent_id`, `service_requests` (werkorder, klant), `oauth_grants.user_id` (ON DELETE CASCADE: koppelingen verdwijnen met het account) en `news.author_id`. Bestaande rijen worden niet gecontroleerd; nieuwe en gewijzigde rijen wel. Verwijzingen die leeg mogen zijn gaan bij verwijderen van het doel naar NULL. Bewust niet gedaan: `quotes.plan_id`, `work_orders.plan_id`, `stock_items.image_id`, `ai_usage.user_id` en `invoice_payments.invoice_id` (de API accepteert daar waarden zonder bestaande rij; eerst invoer valideren, zie de database-doorlichting).

## 1.31.1

Migratie 91 (database-doorlichting 2026-11-20): 46 kolommen van `DOUBLE PRECISION` naar `NUMERIC`: bedragen en betalingen `NUMERIC(14,2)` (facturen, offertes, bestellingen, betalingen, omzetregels, uitbestedingsvergoeding), prijzen en kostprijzen `NUMERIC(14,4)`, hoeveelheden en standen `NUMERIC(14,4)`, prijsfactor, groothandelskorting en inhoud per eenheid `NUMERIC(10,4)`. Bestaande waarden worden bij de omzetting afgerond op het aantal decimalen. De databaselaag las NUMERIC al als getal (`pgdb-worker.js`, `pg-pool.js`), dus de code is ongewijzigd; de volledige testsuite is groen.

## 1.31.0

Migratie 90 (database-doorlichting 2026-11-20): indexen op `work_orders(owner_id)`, `audit(user_id)`, `stock_cost_entries(item_id)`, `stock_count_entries(line_id)`, `support_grants`/`impersonations(tenant_id)`, functionele indexen op `lower(email)` van `web_orders` en `stock_alerts`; `stock_items_dirty` is nu een gedeeltelijke index (`WHERE shop_dirty = 1`); CHECK-constraints (NOT VALID, bestaande rijen blijven ongemoeid) op de status van `web_orders`, `web_returns` en `purchase_orders`.

## 1.30.9

`restore-test.sh` zet de wegwerpdatabase en de wegwerp-app op een intern Docker-netwerk zonder uitgang (`docker network create --internal`), start het image van de draaiende app (512 MB, alleen-lezen, tmpfs-datamap, hoofdsleutel alleen-lezen, `CAPTCHA_DISABLED=1`) en draait een controlescript in die container: status (geen eerste start), wegwerpwachtwoord op een actieve beheerder in de wegwerpdatabase, inloggen via de echte route, `api/me`, `api/plans`, `api/quotes`, `api/admin/users`. De uitkomsten komen als extra regels in de bestaande sanity-lijst; een mislukte regel maakt de test `mislukt`. Container en netwerk worden altijd opgeruimd. Servertaak `005-hersteltest-app-controle` installeert het script. Tests: nagebootste docker in `restore-test-script.test.js` (geslaagd, inloggen mislukt, app start niet, app niet gezond); het controlescript is daarnaast met de echte app tegen een teruggezette database geprobeerd.

## 1.30.8

`POST /api/admin/system-update/check`: limiet per gebruiker van 6 naar 60 per 10 minuten. De route zit achter inloggen en `canUpdate`; een lopende controle wordt hergebruikt (`requestCheck`), dus dubbel klikken geeft 202 zonder tweede aanvraag of auditregel. Starten, intrekken en automatisch aan/uit houden hun limieten.

## 1.30.7

`pg-backup.sh`, `restore-test.sh` en `local-db.sh restore` lazen de inhoudsopgave met `openssl … | pg_restore -l | grep` onder `pipefail`. `pg_restore -l` stopt na de inhoudsopgave, waarna openssl "error writing output file" gaf en de hele controle faalde zodra de dump groter was dan de pijpbuffer: elke back-up werd afgekeurd en niet bewaard. De controle ontsleutelt nu eerst het hele bestand en vangt de uitvoer van `pg_restore -l` daarna in een variabele op. Servertaak `004-pg-back-up-script-herstellen` installeert de scripts op apps01 en maakt een back-up. Regressietest in `restore-test-script.test.js` (grote dump, `pg_restore -l` stopt vroeg).

## 1.30.6

- `platform/drive-restore-source.js`: back-up van Drive als bron (`drive:<naam>` in het veld `backup` van de restore-routes), tijdelijke kopie in `.drive-restore-cache-*` (15 minuten, opruimen per minuut en bij de start), `DriveError` als leesbare fout in `backup-restore-routes.js`.
- Beheer: keuzelijst met groepen *Op de server* en *Op Google Drive*.

## 1.30.5

- `platform/drive-restore-test.js` (+ routes `/api/admin/restore-test-drive`, instelling `driveRestoreTest`, bewakingscontrole `hersteltest-drive`): Drive-back-up ophalen als stroom (`driveBackup.download`), `openBackup` in een tijdelijk schema, vergelijken met de actieve database, altijd opruimen; planning via de uurlijkse onderhoudsronde.
- Beheer: `hersteltest.js` is nu een fabriek voor beide schermen.
- `restore-test.sh`: minimaal 1 s wachttijd bij het wachten op een lopende back-up, duidelijker melding bij een afgebroken `pg-backup.sh`.
- Servertaak `003-hersteltest-script-bijwerken`: een app-update vernieuwt het hostscript `restore-test.sh` niet; deze taak installeert de nieuwste versie (hergebruikt taak 002).

## 1.30.4

- `createSlowLog({ taskThresholdMs })`: eigen drempel per taaknaam (server.js: Drive-back-up en back-up 90 s, webshopsynchronisatie 5 min, bestellingen ophalen en Visma 30 s, bewaking 25 s); overige taken blijven op `SLOW_REQUEST_MS`.
- Bewaking (`monitoring.js`, `noteSlow`): een controle of melding van 5 s of langer komt als `taak`-regel `Trage bewaking (controle|melding): <titel>` in het logboek (samenvoegbaar, met `controle` en `fase` in de details).
- `beheer/logboek.js`: Excel-export met Date-cellen, kolommen Bereik, Queries, Database (ms), Externe aanroepen, Extern (ms) en Overige details, autofilter en vaste kopregel.

## 1.30.3

`restore-test.sh`: ontbreekt `backups/postgres/aquatech-*.dump.enc`, dan draait `pg-backup.sh` eerst (dezelfde dagelijkse back-up) en wordt opnieuw gezocht. Lukt dat niet, dan noemt de melding de oorzaak (map ontbreekt, geen `pg-backup.sh`, of de laatste regels van de mislukte back-up). Test uitgebreid.

## 1.30.2

- Migratie 89: tabel `price_proposal_rejections` (ongebruikt sinds prijzen automatisch de factor volgen) verwijderd en index `web_returns_user` op `(tenant_id, user_id)` toegevoegd voor het opzoeken en anonimiseren van retouren per klant.

## 1.30.1

- `deploy/apps01/restore-test.sh` (+ systemd `aquatech-restore-test.{service,timer,path}`): ontsleutelt de nieuwste `pg_dump` als stroom, zet hem terug in een wegwerp-postgres (zelfde image, `--memory 768m`, `--network none`, geen vaste opslag, altijd opgeruimd) en controleert tabellen, schemaversie, rijtellingen (marge) en sanity-queries; schrijft `update/status/restore-test.json`.
- Servertaak `002-hersteltest-back-up-inrichten` installeert script en units (`SYSTEMD_DIR` overschrijfbaar voor tests).
- `platform/restore-test.js` + `restore-test-routes.js` (`/api/admin/restore-test`, `canUpdate`, audit `hersteltest_ingesteld|aangevraagd`), instelling en *Nu testen* via `update/request/`; bewakingscontrole `hersteltest` in `monitoring-checks.js`.
- Beheer > Systeem > Hersteltest (`beheer/hersteltest.js`): laatste uitslag, planning, historie en Excel-export. `system-update.js` exporteert zijn bestandshulpjes.
- Tests: `restore-test-script.test.js` (nep-docker), `restore-test-routes.test.js`, `host-tasks.test.js` aangepast voor meerdere taken.

## 1.30.0

- Offerte- en afspraaklinks: de herkomst komt uit `shopPayment.publicUrl` (`pinShareBase`), niet uit de browser van de medewerker; zonder ingevuld webadres blijft het gedrag gelijk.
- Losse mails (offerte, werkorder-afspraak, factuur) hebben een limiet van 30 per uur per gebruiker.

## 1.29.9

- `annotateBackups` (purchase-orders.js): backup-melding (`backup` met `preferredUnavailable`) op de regels van `proposals()`, twee queries voor alle voorstellen samen.
- Artikelen > Leveranciers per artikel: melding boven de tabel (`#d-sup-notice`) en de knop *Maak voorkeur*; bestelvoorstelblok toont de backup-melding.

## 1.29.8

- Webshop: kleine script `kaartaantal.js` zet − / + knoppen om het aantalveld van productkaarten; zonder script blijft het een gewoon invoerveld.

## 1.29.7

- Lijstroutes `GET /api/quotes`, `/api/invoices` en `/api/debtors` lezen via `db.async` (pool) met `listAsync`; de query-opbouw is gedeeld met de synchrone `list`, uitkomst ongewijzigd.

## 1.29.6

- `storefront-analytics.js`: `showConsentSettings` zet de schakelaar Analytisch vooraf aan bij een bezoeker zonder eerdere keuze (besluit Daniël 2026-11-20); een eerdere keuze blijft zoals die was. De banner (Accepteren en Weigeren even groot) en het laden na toestemming zijn ongewijzigd.

## 1.29.5

- Beheer: zoekwoorden voor Microsoft Clarity en de cookiebanner toegevoegd aan de sectie Webshop (`indeling.js`).

## 1.29.4

- Webshop: toestemmingsbalk herbouwd (`webshop/storefront-analytics.js`, `storefront.css`): titel, Accepteren/Weigeren (zelfde grootte) en *Instellingen* met een venster per categorie (Noodzakelijk altijd aan, Analytisch standaard uit). De balk verschijnt zodra Google Analytics of Clarity actief is; zonder beide staat er niets in de pagina.
- De keuze staat in `localStorage` (`aquatech_shop_consent`) als JSON met versie, keuze en datum; een oude of andere versie vraagt opnieuw. Intrekken wist de cookies van Google Analytics (`_ga*`) en Clarity (`_clck`, `_clsk`, e.a.).
- Nieuwe instelling `shopClarity` {enabled, projectId} (`liveOnly`, alleen hoofdtenant, standaard uit), formulier in Beheer > Webshop. Het script `https://www.clarity.ms/tag/<id>` wordt pas na toestemming ingevoegd, met `consentv2` (advertentie-opslag altijd geweigerd), `data-clarity-mask` op alle invoervelden en formulieren (ook nieuwe, via een `MutationObserver`) en op pagina's zonder canonicalPath (account, bestelling, afrekenen, retour, winkelwagen) op de hele pagina, en wordt niet geladen voor medewerkers. De CSP krijgt `clarity.ms`, `c.bing.com` en `worker-src blob:` alleen als Clarity actief is.
- Privacyverklaring: sectie *Cookies en meten* vervangt de tekst "geen tracking" en beschrijft de categorieën, bewaartermijn van de keuze, de cookies en de verwerkers.

## 1.29.3

Het nieuwspunt over de tabbladbalk van Uitbesteden (1.28.9) kreeg een doelgroep (`beheer`, `uitbesteden`), waardoor een klant het niet meer ziet en `test/news.test.js` weer slaagt. `checkFragments` in `tools/release-notes.js` weigert voortaan een nieuwspunt zonder doelgroep dat over Beheer → …, of Uitbesteden gaat (de planner niet: die is ook voor klanten), zodat dit bij de PR zelf opvalt.

De PR-bewaker (`tools/release-notes.js`, `audienceOnlyChange`) staat nu een wijziging van `frontend/nieuws/releases.js` toe als alleen een doelgroep (`for: [...]`) is toegevoegd aan een bestaand punt zonder doelgroep; bestaande doelgroepen wijzigen of weghalen (dat maakt een punt zichtbaar voor meer mensen), tekst, versies, datums en nieuwe of verwijderde punten blijven geweigerd. Zo kan een vergeten doelgroep via een gewone PR worden hersteld, zonder label.

## 1.29.2

`orderpick/receiving.js` en `counting.js` luisteren naar `hashchange`: een klik op de zijbalklink `orderpick/#ontvangst` (of `#tellen`) op dezelfde pagina laadt niet opnieuw en toonde daardoor Picken. Het scherm volgt nu de hash.

## 1.29.1

`td.actions` in de factuurtabel van het portaal erfde `display: flex` van `.card .actions` en viel daardoor uit de tabellay-out; nu `display: table-cell` met verticale uitlijning in het midden.
Het Contact-blok is uit het portaal verwijderd (de API geeft `contact` nog mee).

## 1.29.0

Nieuwe Playwright-layoutcheck in `tests/layout/` (workflow `layout.yml`, draait alleen bij wijzigingen in frontend of webshop-CSS): doorloopt alle app- en shoppagina's voor beheerder, installateur, planner, picker, klant en de shop (bezoeker, klant, medewerker) op 1440 en 375 px op testdata en meldt horizontale overflow, elementen buiten hun container, overlap, tabelcellen die uit hun rij vallen of scheef staan, afgekapte tekst en kaarten van ongelijke hoogte. Lokaal: `TEST_DATABASE_URL=… node tests/layout/layout-check.js`.

## 1.28.9

Gevonden door de nieuwe layoutcheck: `#tab-aikosten` velden `max-width: 100%`; `.tabs` op smal scherm `minmax(0, 1fr)` met afbreekbare tekst; `.product-name` `overflow-wrap: anywhere`. Zie `tests/layout/`.

## 1.28.8

`webshop/storefront.css` en `storefront-pages.js` (`productCard`): vaste fotohoogte (190 px, 130 px op een telefoon) op een zacht vlak, voorraadlabel als pil op de foto (het `stock`-element staat nu direct na de fotolink in de kaart, het script `varianten.js` vindt het nog via `data-variant-stock`), een vaste rij van 52 px voor de variantkeuze (kaarten zonder variant tonen daar `Artikelnr.`), raster `minmax(250px, 1fr)`, teal rand en schaduw bij hover. Het winkelwagenicoon op smalle kaarten (container query) is een witte masker-SVG.

## 1.28.7

`contentPage` toont de pagina `over-ons` met dezelfde kop (`aboutHero`), bedrijfsgegevens (`aboutFacts`) en afsluiting (`aboutCta`) als de standaardpagina; de eigen tekst staat in de verhaalkolom. Alleen HTML en CSS, geen migratie.

## 1.28.6

Standaardpagina Over ons (`aboutPage`) herontworpen: kop met intro, verhaal naast bedrijfsgegevens (telefoon, e-mail, adres en KvK uit de bedrijfsinstellingen), twee onderscheidende punten, waarden en een afsluitend blok met knoppen. De bestaande teksten zijn overgenomen; nieuw zijn de ondertitel in de kop, de zin in het afsluitende blok en de knoppen daarin; een eigen pagina uit Beheer gaat nog steeds voor. Alleen CSS en HTML, geen migratie.

## 1.28.5

Het frontendbestand `offertes/offertes.js` is zonder gedragswijziging opgesplitst in `offertes-share.js`, `offertes-customers.js`, `offertes-export.js`, `offertes-bulk.js` en `offertes-templates.js` (fabrieken op `window.Offertes`).

## 1.28.4

- Het script van de werkorderspagina is verdeeld over eigen bestanden (gedeelde hulpfuncties, afspraak met de klant, afdrukken en exporteren) zonder wijziging in gedrag.

## 1.28.3

Intern: de update van e-mail en telefoon van het gastaccount bij een ingediende tekening filtert nu ook op `tenant_id`; twee uitzonderingen uit `tenant-filter-baseline.json` zijn daarmee vervallen.

## 1.28.2

Het script van het artikelenscherm is opgesplitst in kleinere bestanden (Excel-export, nieuw artikel en overnames, mediabibliotheek), zonder wijziging in gedrag.

## 1.28.1

De controle *Webshopsynchronisatie* (`monitoring-checks.js`) gebruikte vaste drempels (waarschuwing na 3 uur, fout na 24 uur) en negeerde `shopSource.syncSchedule`. Bij het standaardrooster `night` leverde dat dagelijks een onterechte waarschuwing op. De drempels volgen nu het rooster: `night` 30 uur (waarschuwing) en 54 uur (fout), `hourly` en `tenmin` ongewijzigd 3 en 24 uur. Test uitgebreid.

## 1.28.0

- De gegevenslaag (store.js) is opgesplitst in kleinere bestanden (wachtwoorden, planoverzicht, voorkeuren, historie en plannen), zonder gedragswijziging.

## 1.27.9

- `mail-graph.js`: een onthouden token bevat de machtigingen van het moment van opvragen. Bij 401/403 op `sendMail` met een onthouden token wordt één keer een vers token opgehaald en opnieuw verstuurd (geen herhaling bij een vers token). `EGRAPH_DENIED` en `EGRAPH_MAILBOX` dragen het afzenderadres (geen geheim) mee.
- `mailer.js` (`mailFailure`): melding noemt de afzender, de wachttijd van een nieuwe machtiging en dat een alias niet werkt als afzender.

## 1.27.8

stock.js is opgesplitst in stock-helpers.js (saneren en hulpfuncties) en stock-routes.js (API-routes), zonder gedragswijziging.

## 1.27.7

- Intern: profiel, wachtwoord, instellingen, AI-kosten en kleurthema-routes uit server.js naar eigen bestanden (geen gedragswijziging).

## 1.27.6

Intern: de routes van Beheer > Back-ups > Google Drive (`/api/admin/backups/drive*`) staan nu in `platform/drive-backup-routes.js` in plaats van in `server.js`. Alle Drive-routes krijgen nu een ruime limiet per gebruiker (120 verzoeken per 15 minuten), zoals de codecontrole eist; verder geen gedragswijziging.

## 1.27.5

Intern: de routes van Beheer > Rollen (`/api/admin/roles`) staan nu in `platform/roles-routes.js` in plaats van in `server.js`. Geen gedragswijziging.

## 1.27.4

- Artikelen > Leveranciers per artikel: prioriteit met ▲/▼ in plaats van de voorkeursknop, kolom voorraadstatus (`stockStatus`), nieuwe regels komen onderaan.
- Bestelvoorstel en inkooporderregels tonen de backup-melding en het meerprijsverschil (`backup`).
- Testdata: elk zesde artikel heeft een niet-leverbare voorkeur met een backup.

## 1.27.3

- Migratie 88: `item_suppliers.rank` (prioriteit) en `stock_status` (`''` onbekend, `in_stock`, `out`); bestaande koppelingen behouden hun volgorde (voorkeur eerst).
- `suppliers.preferredByItem` kiest de voorkeur of de eerste leverbare backup; `reorderProposal` geeft `backup` {preferredSupplierName, extraPerUnit, extraAmount} en `allSuppliersUnavailable`.
- Inkooporderregels van een backupleverancier tonen `backup` (meerprijs); een ontvangst bij een backup wijzigt de inkoop- en verkoopprijs van het artikel niet (de FIFO-laag houdt de echte prijs).

## 1.27.2

- Voorraadtelling: `GET /api/stock-counts/:id/telstaat.pdf` (optioneel `?alleen=verschillen`) en `telformulier.pdf` (optioneel `?locatie=`), recht `voorraad`, met de documentopmaak van de organisatie; knoppen in Artikelen > Telling.

## 1.27.1

- `mail-graph-setup.js`: standaard inlog-client is nu Microsoft Graph Command Line Tools (`14d82eec-…`, device code flow) in plaats van de Azure CLI-client, die Microsoft met AADSTS65002 weigert voor Graph-tokens van app-registraties. Nog steeds te vervangen met `GRAPH_SETUP_CLIENT_ID`.
- `loginProblem`: AADSTS-codes uit de Microsoft-inlog (65002, 65001, 90094/90095, 700016, 50105, 53003, 50076) worden Nederlandse meldingen met verwijzing naar de handleiding; ook een mislukte start geeft nu de oorzaak.
- Test uitgebreid in `test/mail-graph-setup.test.js`.

## 1.27.0

Alleen frontend (`frontend/artikelen/index.html` en `artikelen.css`): het formulier `#edit-form` blijft één formulier met dezelfde veldnamen, maar is verdeeld in `fieldset.item-group`-groepen in een raster (`.item-groups`); `#move-form` is een compacte rij (`.move-card`). Verkoopprijs blijft alleen-lezen bij prijsbepaling factor. Geen API- of databasewijziging.
Daarnaast: een niet-gesloten `@media (max-width: 640px) {` in `artikelen.css` weggehaald, waardoor de stijl van de bulkbalk alleen op mobiel gold.

## 1.26.9

- Orderpick: modus Tellen (counting-core.js en counting.js) op de bestaande blinde telroutes; ingaven idempotent via clientId.

## 1.26.8

Tabblad Telling in `frontend/artikelen/counts.js` (lijst, starten, voortgang per locatie, regels met filter en paginering, hertellen boven de drempel, annuleren, afsluiten met wachtwoord, Excel met samenvatting, regels en ingaven) op de bestaande routes `/api/stock-counts`.

## 1.26.7

- Migratie 87: `stock_counts` (nummer `VT<jaar>-NN`, soort jaar of tussentijds, status tellen, afgesloten of geannuleerd; één lopende telling per organisatie, één afgesloten jaartelling per kalenderjaar), `stock_count_lines` (bevroren tellijst met verwachte aantallen, prijs per eenheid en bron: FIFO-gemiddelde, inkoopprijs of onbekend) en `stock_count_entries` (logboek van elke ingave, idempotent op `client_id`).
- `artikelen/stock-counts.js`: starten, blind tellen, hertellen boven een drempel (bedrag of percentage), afsluiten in één transactie met `stock.book` (soort telling, bron `telling:<nummer>`) en verslag. Het verschil wordt gerekend ten opzichte van de stand op het telmoment, dus een pick of ontvangst tijdens het tellen geeft geen vals verschil. Niet-getelde regels vragen een expliciete keuze (als 0 of ongewijzigd).
- Routes: beheer onder `/api/stock-counts` (recht `voorraad`, afsluiten met wachtwoord en limiet), tellen onder `/api/orderpick/counts` (recht `orderpick`, zonder verwachte aantallen of prijzen). Audit `voorraadtelling_*`. Routes staan in `configuration.routes` van de module voorraad.
- Een artikel met telregels wordt gearchiveerd in plaats van verwijderd; testdata bevat een afgesloten en een lopende telling.

## 1.26.6

- Prijsvoorstellen en de goedkeuringsstap (routes `apply`, `reject`, `reopen`, `price-proposals`, melding in het artikelscherm, taak op het dashboard) zijn verwijderd.
- `stock.repriceItem`/`applyAutoPrices`/`receiptCost`: een nieuwe inkoopprijs (formulier, inkoopprijs toevoegen, ontvangst, inkooporder) of factorwijziging zet de verkoopprijs direct goed; opslaan van de instelling en het uurlijkse onderhoud (`pricesRefreshAll`) rekenen alle artikelen opnieuw (ook oude open voorstellen).
- Auditlog `verkoopprijs_automatisch` met artikel, oud, nieuw en bron. Geen migratie; de tabel `price_proposal_rejections` blijft ongebruikt.
- Bulkwijziging: één UPDATE en één auditschrijfactie per blok van 200 (`store.auditMany`). Een handmatig gewijzigde verkoopprijs bij modus factor (met inkoopprijs) wordt genegeerd en het veld is dan alleen-lezen; het onderhoud slaat de onderhoudsmodus over.
- Webshopsync neemt de prijs van een artikel in de modus factor niet meer over; de audit logt alleen artikelen die de UPDATE echt raakte (RETURNING); een fout in de prijshistorie bij een ontvangst komt in het log.

## 1.26.5

- Wachtwoord vergeten: limiet van 5 aanvragen per uur per ontvangend adres, naast de limiet per bezoeker en de captcha; boven de limiet krijgt de bezoeker hetzelfde neutrale antwoord zonder mail.
- Opnieuw een bevestigingsmail aanvragen (`POST /account/bevestigen`): limiet van 5 per uur per account en bezoeker.

## 1.26.4

Alleen `webshop/storefront.css`: één kaartontwerp voor home en categorieën (de aparte `.browse`-kaartregels zijn samengevoegd). Foto met vaste verhouding die meegroeit, naam op twee regels, prijs en voorraad onder elkaar, aantal en knop onderaan op één lijn; container query op de kaart (`max-width: 200px`) maakt van de knop een icoon. Het artikelnummer en het aantal varianten staan niet meer op de kaart (zijn nog wel in de HTML voor het script).

## 1.26.3

`POST /api/quotes-bulk/send` ({ ids (max. 10), url }, recht `offertes`, 10 verzoeken per uur per gebruiker, mailserver vereist): per offerte dezelfde stappen als `POST /api/quotes/:id/send` (link maken, mail via `mailBody`, `markSent`, audit `offerte_verstuurd` met `via: 'bulk'`) met het standaardbericht in de documenttaal van de offerte, gericht aan `customer.email`. Bij een mailfout wordt een concept weer teruggezet (link ingetrokken). Beantwoorde, omgezette en afgesloten offertes, onbekende id's en offertes zonder geldig adres worden overgeslagen en met reden teruggemeld. Knop in de bulkbalk van de offertelijst met één bevestiging. Test: `test/quotes-bulk-send.test.js`. Bouwt voort op de bulkbalk uit de selectie-PR.

## 1.26.2

Factuurlijst (`frontend/facturen/`): selectiekolom, bulkbalk en knop *Exporteer naar Excel* (selectie, of alle zichtbare facturen zonder selectie). *Versturen per e-mail* loopt per definitieve factuur over de bestaande routes `GET /api/invoices/:id/mail` (voorstel) en `POST /api/invoices/:id/send`, met één bevestiging vooraf; facturen zonder e-mailadres en fouten worden per factuur gemeld en overgeslagen, zonder mailserver stopt de ronde. Geen nieuwe API of migratie.

## 1.26.1

Doorlichtingspunt 22. Instelling `invoicing.draftOnDone` (standaard aan, `InvoiceCore.sanitizeSettings`): bij de overgang van een werkorder naar `gereed` via `PUT /api/workorders/:id` maakt `draftOnDone` (verkoop/invoices.js, hergebruikt `createDraftFromWorkOrder`, de opbouw van `POST /api/invoices`) een conceptfactuur, alleen als de werkorder nog geen factuur heeft en er regels zijn; nooit definitief of verstuurd. Een tweede keer opslaan als Gereed maakt niets bij. Een fout houdt het opslaan van de werkorder niet tegen. Audit `factuur_concept_bij_gereed`. Test: `test/invoice-draft-on-done.test.js`.

## 1.26.0

- Nieuw: `verkoop/person-data.js` met `GET /api/customers/:id/privacy-export` (Excel) en `POST /api/customers/:id/anonymize` (bevestiging met de naam, geweigerd bij openstaande bestellingen of werkorders), recht `beheer`, audit `klant_inzage_export` en `klant_geanonimiseerd`.
- Anonimiseren: account (lege huls zonder inlog), offertes, werkorders, conceptfacturen, bestellingen, retouren, meldingen met foto's, plannen, debiteuren, voorraadmeldingen en IP-adressen. Bewaard blijven definitieve facturen met de offerte, werkorder, bestelling en debiteur waarop ze rusten.

## 1.25.9

SQLite is volledig verwijderd; PostgreSQL is de enige database.

- `database/db.js`: geen `node:sqlite`, geen SQLite-migraties (`MIGRATIONS`), geen `openSqlite`/`isPg`-takken. Zonder `DATABASE_URL`/`DATABASE_URL_FILE` start de app niet en meldt dat duidelijk. Nieuwe migraties alleen nog in `PG_MIGRATIONS`.
- Back-ups (`backup.js`, formaatversie 2): alle rijen als gzip-regels JSON uit één leestransactie, versleuteld zoals voorheen (zelfde bestandsnaam en bewaring). Een back-up in het oude SQLite-formaat (versie 1) wordt met een duidelijke melding geweigerd. Terugzetten uit back-up leest het bestand in een tijdelijk schema naast de database (`openScratch`/`dropScratch`) en ruimt dat altijd op. `db-copy.js` is `table-rows.js` geworden; `migrate-to-postgres.js` en `switch-to-supabase.sh` zijn verwijderd.
- De werkthread van pgdb vergeet na een ROLLBACK ook het onthouden schema (search_path wordt door de rollback teruggedraaid).
- `update.sh`: geen SQLite-databasekopie meer; altijd eerst een app-back-up.
- Docker/CI: `docker-compose.yml` heeft een PostgreSQL-container, de smoketests in `ci.yml` en `release.yml` starten er een; de job `test` in CI doet alleen `npm audit` (de tests draaien in `test-postgres`). Tests vereisen `TEST_DATABASE_URL`.
- De ruis `role "root" does not exist` in de PostgreSQL-log van CI kwam van de healthcheck `pg_isready` zonder gebruiker; die gebruikt nu `-U postgres`.
- Docs (README, DOCS, CLAUDE, AGENTS, deploy-README) bijgewerkt.

## 1.25.8

- `platform/mail-graph-setup.js`: automatische inrichting met de device code flow (inlog-client standaard de openbare Azure CLI-client, te vervangen met `GRAPH_SETUP_CLIENT_ID`; scopes Application.ReadWrite.All, AppRoleAssignment.ReadWrite.All, Organization.Read.All). Maakt (of hergebruikt) de app *AquaTech Hub mail*, de service principal, de app-roltoewijzing Mail.Send en een clientgeheim van 12 maanden. Het token van de beheerder wordt niet bewaard; het device-code blijft server-side; sessie gebonden aan omgeving en gebruiker; routes `/api/admin/mail/graph-setup` (start, poll, annuleren) met limieten en audit `mail_graph_ingericht`. Beperken tot één mailbox (Application Access Policy) kan niet via Graph en blijft een handmatige stap.
- `mailServer.graphSecretExpires` (JJJJ-MM-DD) en bewakingscontrole `mail-secret` (waarschuwing vanaf 30 dagen, fout bij verlopen, hint zonder datum).

## 1.25.7

- Nieuwe catalogus `platform/kpi-catalog.js` (vaste KPI's met module, recht, periode en berekening); instelling `dashboardKpis` {items [{key, enabled}], period} per omgeving; `GET /api/admin/kpi-catalog` voor het keuzescherm (`beheer/dashboard-kpis.js`, bewaart bij elke wijziging). `GET /api/kpis` toont alleen aan staande KPI's waarvan de module aan staat en waarvoor de gebruiker het recht heeft, in de gekozen volgorde. Nieuwe KPI's komen automatisch achteraan met hun standaardstand. Standaard aan: openstaand, vervallen, gefactureerd, open offertes; bezetting staat uit. Geen migratie.

## 1.25.6

Instelling `quoteTemplates` (per organisatie, `internal` + `notInView`, alleen via `GET|PUT /api/quote-templates` en `DELETE /api/quote-templates/:id`; kiezen met recht `offertes`, bewaren en verwijderen met `beheer`, audit `offertesjabloon_bewaard`/`_verwijderd`). `verkoop/quote-templates.js`: hoogstens 30 sjablonen met een unieke naam (hoofdletters tellen niet), per sjabloon inleiding, voorwaarden en hoogstens 60 regels (zonder interne notitie en klantkeuze). Een bestaande naam wordt vervangen. In de offerte-editor: kaart *Sjabloon* (Toepassen vervangt inleiding en voorwaarden, met vraag als er al andere tekst staat, en voegt de regels onderaan toe; geen migratie). Test: `test/quote-templates.test.js`.

## 1.25.5

`server.js` opgesplitst (doorlichtingspunt 12, eerste stap): alle routes onder `/api/platform` (tenants, testomgevingen, multitenancy, testdata, gebruikers per organisatie) staan nu in `platform/platform-routes.js` (`registerPlatformRoutes`). Geen wijziging in gedrag; `server.js` is ruim 220 regels korter.

## 1.25.4

Artikelenlijst (`frontend/artikelen/bulk.js`): selectiekolom met *alles selecteren* voor de zichtbare rijen en een balk met *Archiveren* (één bevestiging, per artikel de bestaande `PUT /api/stock/items/:id` met `archived`; een artikel op een open bestelling of werkorder blijft staan en wordt gemeld) en *Etiketten printen* (hoofdartikelen en gearchiveerde artikelen worden overgeslagen; `ItemLabels.print`, hoogstens 500 etiketten per keer). Geen nieuwe API of migratie; rechten (`voorraad`) en tenantfilter blijven die van de bestaande routes.

## 1.25.3

Beheer > Systeem > Updates: het blok Servertaken (kaart met uitleg en commando) is verborgen zonder open taken, afgeronde taken staan in een inklapbare lijst `Afgeronde servertaken`. Vinkje en titel gebruiken een eigen rijklasse (`.ht-check`) in plaats van `.field.chk`, dat buiten een `.form-grid` gecentreerd stond. Geen backendwijziging.

## 1.25.2

Offerte-opvolging (`verkoop/quote-follow-up.js`, migratie 86 `quotes.followup_count|followup_at`): instelling `quoteFollowUp` {enabled, afterDays 2-60, maxReminders 1-2} (`liveOnly`, per omgeving). Elk uur (`app.locals.quoteFollowUpAll`) krijgt een verzonden offerte zonder antwoord, gemaild naar een geldig adres (`sent_to`) met een actieve link en niet verlopen een herinnering in de documenttaal van de offerte (`mail.followUp*` in `doc-text.js`). De herinnering wordt eerst vastgelegd (voorwaardelijke update, nooit dubbel) en teruggedraaid als de mail mislukt; audit `offerte_opvolging`. Beheer: formulier *Offerte-opvolging*. Test: `test/quote-follow-up.test.js`.

## 1.25.1

Offertelijst (`frontend/offertes/`): selectiekolom met *alles selecteren* voor de zichtbare rijen, balk met bulkacties (*Afsluiten als afgewezen* voor concept en verzonden offertes die niet zijn omgezet, één bevestiging, per offerte `PUT /api/quotes/:id` met status; fouten per offerte worden gemeld en overgeslagen) en Excel-export van alleen de selectie. Geen nieuwe API of migratie; rechten en de vergrendeling bij een klantreactie blijven die van de bestaande route.

## 1.25.0

Doorlichtingspunt 34 (eerste stap): `frontend/beheer/beheer.js` (1729 regels) is verkleind door het e-mailformulier (`mail.js`, `window.BeheerMail`) en het verzendformulier (`verzending.js`, `window.BeheerVerzending`) in eigen bestanden te zetten, volgens het patroon van de andere Beheer-onderdelen. Geen gedragswijziging.

## 1.24.9

Doorlichtingspunt 35 (eerste stap): `mcp/mcp-tools.js` (1231 regels) is verkleind door de hulpfuncties en grenzen naar `mcp-tool-helpers.js`, de plantools (`plan_maken`, `plan_details`, `plan_omzetten`) naar `mcp-tools-plan.js` en `maak_rapport_excel` naar `mcp-tools-report.js` te verplaatsen. De volgorde van de tools en het gedrag zijn gelijk; de overige grote bestanden uit punt 35 volgen apart.

## 1.24.8

Navigatiebalk van de webshop verdeeld over de volle containerbreedte (Over ons links, Planner rechts, in lijn met de bovenste rij) en Planner gelijk aan Over ons qua lettergrootte en hoofdletters. Alleen `storefront.css`.

## 1.24.7

Globaal zoeken (`platform/global-search.js`, geen migratie): `GET /api/search?q=` (ingelogd, limiet 120 per minuut per gebruiker, `no-store`) zoekt per soort met hetzelfde recht als de module (`klanten`, `offertes` (eigen, of alle met `offertes.alle`), `werkorders`, `facturen`, `voorraad`), filtert altijd op de omgeving van de gebruiker, begrenst elke groep op 5 en geeft alleen titel, omschrijving en een `?id=`-link. Woorden (max. 5) zoeken zonder hoofdletters, `%`/`_` uit de invoer zijn onschadelijk, een exact gelijk nummer staat bovenaan. Frontend: zoekveld met resultatenpaneel in `shared/sidebar.js|.css` (pijltjestoetsen, Enter, Escape, Ctrl+K). Test: `test/global-search.test.js`.

## 1.24.6

Doorlichtingspunt 13 (synchrone databasebrug afbouwen), eerste stap: `store.listCustomerPageAsync` voert de totaal- en paginaquery van het klantenoverzicht tegelijk uit via `db.async` (pool bij PostgreSQL). `GET /api/customers`, `GET /api/quote-customers` en `GET /api/workorder-customers` gebruiken die; de hoofdthread staat tijdens de zoekopdracht (LIKE over zes kolommen) niet meer stil. De synchrone `listCustomerPage` blijft voor de AI-koppeling (MCP). Beide delen één querybouwer (`customerPageQueries`).

## 1.24.5

- Nieuw: `verkoop/payment-reminders.js` (instelling `paymentReminders`, `liveOnly`; store, uurlijkse runner `app.locals.paymentRemindersAll`). Stappen herinnering (7 dgn), aanmaning (21), laatste aanmaning (35, standaard uit); alleen de laatst passende stap, nooit dubbel (unieke rij per factuur+stap), niet bij betaald, gecrediteerd, klant uit, ouder dan `stopAfterDays` (90). Factuur-PDF als bijlage; Engelse facturen krijgen Engelse tekst (`DocText`).
- Migratie: tabel `invoice_reminders` en kolom `users.reminders_off` (SQLite en PostgreSQL). Mailtypes `factuur_herinnering`, `factuur_aanmaning`, `factuur_laatste_aanmaning` in Mail-opmaak. `GET /api/invoices/:id` geeft `reminders`, de lijst `reminder`; `PATCH /api/customers/:id` accepteert `remindersOff`. Testdata en tests (`payment-reminders.test.js`).

## 1.24.4

Nieuwe sectie *Draaiboek VPS-verhuizing* (`beheer/index.html` formulier `s-vps`, `beheer/vps-draaiboek.js`, sectie `vps` in
`beheer/indeling.js`, alleen zichtbaar voor wie Systeem > Updates mag zien): vaste tekst met zes fasen (tunnel, adres en
hoofdsleutel blijven gelijk; database via back-up; proefrun met `local-db.sh restore`; oude server 14 dagen als terugval;
mailconnector-IP, Drive, Visma en Mollie controleren; image alleen `amd64`). De vinkjes staan per browser in localStorage.
Geen migratie, geen backend. `deploy/apps01/README.md` verwijst ernaar.

## 1.24.3

Blok *Kengetallen* op het dashboard (`dashboard/kpis.js`, `GET /api/kpis`, `platform/kpis.js`, geen migratie): alleen met recht
`beheer`; elke tegel hoort bij een recht (`facturen`: openstaand bedrag incl. btw van definitieve facturen en credits, vervallen
facturen; `offertes`: verzonden offertes zonder antwoord; `planning`: werkorders met een geplande datum in de huidige week
(maandag-zondag, geannuleerde niet) en het aantal uitvoerders). Een aggregatiequery per tegel op `tenant_id`; de tegels linken
naar de module. Test: `test/kpis.test.js`.

## 1.24.2

Betaallink in de factuurmail (geen migratie). `invoicePayments.linkFor` maakt een ondertekende link `/app/api/public/invoice-pay/<factuur>/<handtekening>` (HMAC met `vault.derive('factuur-betaallink')`, niets opgeslagen); `invoice-pay-routes.js` controleert de handtekening, de verloopdatum (`linkExpired`) en de status, start een Mollie-betaling en stuurt door; bij terugkeer (`?teruggekeerd=1`) volgt een opvraging bij Mollie. Alleen als online betalen aan staat; veld `{betaallink}` en een regel onder `{betaling}` in de standaardmail (`mail.payOnline`, nl en en). Limiet per bezoeker.

## 1.24.1

- `platform/mail-graph.js`: Graph-verzender (client credentials, `Mail.Send` als toepassingsmachtiging, `sendMail` met `saveToSentItems`, bericht met bijlagen tot ongeveer 3,5 MB (base64), inline afbeeldingen via `contentId`); vaste hosts `login.microsoftonline.com` en `graph.microsoft.com`, tenant- en client-ID gevalideerd, token per (tenant, app, geheim) kort onthouden.
- `mailServer.mode` kent nu `graph` met `graphTenantId` en `graphClientId`; het clientgeheim is de versleutelde, `liveOnly` instelling `mailGraphSecret` (alleen via `/api/admin/mail`, veld `graphSecret`; `graphSecretSet` in het antwoord). Geen migratie.
- `mailFailure` kent EGRAPH_AUTH/DENIED/MAILBOX/THROTTLED/SIZE/ERROR met advies; de bewaking controleert het token (`verify`). Tests: `createApp({ graphFetch })`.

## 1.24.0

Het eindimage bevat alleen nog `backend/src` en `tools/release-info.js` (dat `update.sh` uit het image haalt); de tests en
overige tools (codestijl, bench, minify, release-notes) blijven buiten het image (`hub/Dockerfile`, `hub/.dockerignore`,
bewaakt door `test/dockerfile.test.js`). Verouderde verwijzingen naar Supabase als productiedatabase gecorrigeerd in
`release.yml`, `ci.yml`, `compose.yml`, `deploy/apps01/README.md` en `DOCS.md` (Supabase is terugvaloptie; app-updates gaan
via de updatetimer, Drive-back-ups zitten in de app).

## 1.23.9

Servertaken (`platform/host-tasks.js`, `host-tasks-routes.js`, `GET|PUT /api/admin/host-tasks`, alleen `canUpdate`): lijst `HOST_TASKS`, afvinken door de server via `update/status/host-tasks.json` of met de hand (instelling `hostTasks`). `servertaken.sh openstaand` voert open taken uit op een vaste commit (`TASKS_REF`) en legt ze vast; `setup-app-update.sh` accepteert `SETUP_REF`. Eerste taak: updaten vanuit de app opnieuw inrichten. Geen migratie.

## 1.23.8

- `mailFailure` onderscheidt time-out, geweigerd (ECONNREFUSED), DNS-fout en geen route; `createMailer` legt host en poort vast op de fout (`mailHost`, `mailPort`; nooit het wachtwoord).
- `netguard.publicAddress` geeft bij meerdere adressen het IPv4-adres voorrang, zodat een container zonder IPv6 niet vastloopt op een IPv6-adres.
- `deploy/apps01/pve/diagnose-mail.sh`: alleen-lezen test van poort 25/465/587 vanaf de Proxmox-host, apps01 en de app-container.

## 1.23.7

Beheer > Systeem: `beheer/collapse-list.js` (`BeheerCollapse.render`) klapt lange lijsten in tot de eerste vijf regels met een knop *Toon alle (n)* / *Toon minder*. Gebruikt voor de back-uplijst, de Drive-bestanden en het Drive-logboek. Alleen frontend, geen migratie.

## 1.23.6

- Nieuw: `verkoop/invoice-payments.js` (tabel `invoice_payments`, migratie 84): per poging één Mollie-betaling. Hergebruikt de Mollie-sleutel en het webadres van de webshop (`configOf`), dus alleen in de hoofdtenant. De uitkomst komt altijd uit een opvraging bij Mollie (metadata `invoiceId` en bedrag moeten kloppen); de overgang naar betaald gebeurt één keer (voorwaardelijke update) en roept `invoices.setPaid` en de auditregel `factuur_betaald_online` aan.
- Nieuw: portaalroutes `GET /api/portal/invoices/:id/pdf`, `POST …/pay` en `POST …/check` (recht `portaal`, alleen eigen facturen, geen concepten of creditfacturen), `api/portal` geeft `invoices`; openbare webhook `POST /api/public/invoice-payment/:id/webhook` (limiet per bezoeker). `invoices.list` kreeg de filters `customerId`, `kinds` en `statuses`. Testdata vult `invoice_payments`.

## 1.23.5

- Nieuw: belletje in `dashboard/account.js` (`setupBell`, op elke pagina met kopbalk) op basis van `GET /api/tasks`; ververst bij openen en elke 3 minuten. Het dashboardblok deelt hetzelfde verzoek via `getJson`. Alleen met recht `beheer` of `voorraad`.

## 1.23.4

- `tableColumns` gebruikt op PostgreSQL `pg_catalog` i.p.v. `information_schema` (±150 ms → ±1 ms per tabel); tenant verwijderen, leegmaken en terugzetten uit back-up wordt daardoor niet trager bij meer tabellen.
- Testrun gebruikt goedkope scrypt-kosten (`AQUATECH_TEST_SCRYPT_N`, via `node --import test/helpers/fast-scrypt.js`); `scryptParams` negeert die variabele in productie en bij niet-machten van twee onder 1024. Productie blijft 2^17.
- Test goods-receipt controleert veldnamen i.p.v. losse tekst ("1.5" kwam toevallig in een tijdstempel voor en maakte de test af en toe rood).

## 1.23.3

- Migratie 83: `app_logs.first_at`. Herhalingen van de bronnen taak, stilstand en traag werken ook na het wegschrijven de bestaande regel bij (`created_at` = laatste keer, `first_at` = eerste keer, `repeat_count`, langste duur) zolang er binnen een uur een nieuwe komt en de regel jonger is dan 24 uur. Fouten blijven los (eigen foutcode en verzoek-id).
- De stilstandmelding heeft een vaste tekst ("Hoofdthread stond stil"); de duur staat in het veld Duur.
- Excel-export: kolommen *Tijdstip (laatste)* en *Eerste keer*.

## 1.23.2

- Nieuw: `GET /api/tasks` (`platform/open-tasks.js`, ingelogd; taken volgen de rechten `beheer` en `voorraad`, per omgeving) en het dashboardblok `dashboard/tasks.js`. Nieuw: `webOrders.listUnprocessed` (status Nieuw; online alleen na betaling).

## 1.23.1

In de release-image wordt de frontend in een aparte bouwstap verkleind (`backend/tools/minify-frontend.js`, esbuild als
devDependency, alleen in de bouwstap). Alle eigen `.js` en `.css` worden verkleind (witruimte, commentaar, syntaxis; geen
hernoemen van globale namen); `vendor/` en `.min.`-bestanden blijven ongewijzigd. De broncode in de repo blijft leesbaar,
de bestandsnamen en `?v=<versie>`-adressen blijven gelijk (de inhoud verandert alleen mee met een nieuwe versie, dus
Cloudflare-cache en cache-busting werken zoals voorheen). De backend wordt niet verkleind (draait op de server, niet in de
browser).

## 1.23.0

- Knop *Nu controleren op updates* (`POST /api/admin/system-update/check`, 6 per 10 minuten, audit `update_controle`): de app zet `request.json` met `{"check":true}` klaar; `deploy/apps01/update.sh` haalt dan alleen `:latest` op en werkt `status.json`/`releases.json` bij, zonder te installeren. Het scherm toont `checking` tot de host een nieuwe `checkedAt` heeft. Het hostscript moet hiervoor opnieuw worden ingericht (`setup-app-update.sh`); met het oude script wordt de aanvraag wel gecontroleerd maar als onleesbaar gemeld.
- Testlog: een mislukte of afgeremde login (POST `/api/auth/login`, 400/401/403/429) telt niet meer als `[traag]`; onder `node --test` (of `SLOW_LOG_QUIET=1`) schrijft het trage-verzoekenlog niets naar de console, het logboek in het geheugen blijft.

## 1.22.9

Webshopkop rustiger: de knop *Product zoeken* (dubbel met de productgroepen) is weg, de navigatiebalk is licht met kleine hoofdletter-items en een dun pijltje, *Over ons* is groen, de zoekbalk is zachter (afgerond) en Account/Winkelwagen tonen alleen een icoon (met aria-label), op mobiel ook de beheerknop. Alleen `storefront-pages.js`, `storefront.css` en `storefront-menu.js`.

## 1.22.8

`shopSource.syncSchedule` (`night` standaard | `hourly` | `tenmin`, geen migratie). `runAll` slaat een omgeving over tot `fullSyncDue` (webshop/shop-sync.js) aan de beurt is: dagwisseling 04:00 Nederlandse tijd (na de back-up), na een mislukte poging hoogstens elk uur opnieuw. Gewijzigde artikelen gaan nog steeds meteen via `schedule()`. Aanleiding: het logboek van 2026-11-19 toonde elke 10 minuten een "trage taak" van ~165 s met ruim 5300 queries en 2 s stilstand van de hoofdthread.

## 1.22.7

- De webshoppagina's bevatten de `google-site-verification`-meta (Search Console), in de `<head>`.

## 1.22.6

Winkelwagenpagina (`cartPage`) in het nieuwe webshopontwerp: de sectie krijgt de klasse `cart-page` en de stijl hangt in `storefront.css` onder `.cart-page`, zodat bestellingen, retouren en groothandel (die `.cart` en `.cart-table` delen) ongewijzigd blijven. Gedrag ongewijzigd. Huisstijl blijft aangehouden via de bestaande `--at-*`-variabelen.

## 1.22.5

Orderpick: `showList` in `orderpick.js` verborg de ontvangstschermen (`#rc-*`) niet, waardoor na Ontvangen → Picken beide lijsten zichtbaar bleven. Nu verbergt het alle andere schermen. Nieuwe test `orderpick-modes.test.js` wisselt meerdere keren heen en weer.

## 1.22.4

Productpagina (`productPage`) in het nieuwe webshopontwerp: alleen CSS onder `.product-detail` en `.product-details` in `storefront.css`; markup en gedrag ongewijzigd. Huisstijl blijft aangehouden via de bestaande `--at-*`-variabelen.

## 1.22.3

- `beheer/index.html`: het stappenplan (inklapbaar, boven de velden) vervangt de handleiding onderaan; de Google-stappen zijn bijgewerkt (Google Drive API, Google Auth Platform, publicatiestatus In productie, Webtoepassing met het redirect-adres, de scope drive.file).
- Label "Aantal back-ups op Drive bewaren" korter gemaakt ("Aantal back-ups bewaren"), zodat beide velden op dezelfde hoogte staan.

## 1.22.2

Categoriepagina (`browsePage`) in het nieuwe webshopontwerp: alleen CSS onder `.browse` in `storefront.css`, markup en gedrag ongewijzigd. De kruimelbalk bovenaan wordt ook op de productpagina rustiger; de startpagina blijft ongewijzigd. Huisstijl blijft aangehouden via de bestaande `--at-*`-variabelen.

## 1.22.1

- `GET /api/stock/price-proposals` (recht `voorraad`) geeft de open prijsvoorstellen (`openProposals` in price-factor.js). Het artikelscherm toont een melding met Goedkeuren/Negeren (beheerders, via bestaande `apply`/`reject`) en de lijst een label. Geen migratie, prijslogica ongewijzigd.

## 1.22.0

Gedeelde oplossing in `shared/brand.css` (onder 700 px): in elke `.tablewrap`-tabel is de identificerende kolom sticky (de eerste, of de tweede als de eerste een selectievakje heeft), compact (max. 46vw/190 px, omschrijvingen wrappen) en met opake achtergrond en schaduw. `AquatechCommon.wrapWideTables` (`shared/common.js`) zet tabellen die buiten een `.tablewrap` te breed worden (planner, klantdossier, back-up terugzetten, enz.) in een scrollbare wikkel. Desktop ongewijzigd; geen migratie. De begrenzing van de vaste kolom (`max-width` op de cel) is gemeten in Chromium op 375 px met een lange artikelnaam. De selectors gebruiken `:has()`; in een browser zonder `:has` (Firefox vóór 121, Safari vóór 15.4) valt de regel weg en schuift de tabel zoals voorheen.

## 1.21.9

Levertijd tonen (fase 3 van de levermethode-spec): `delivery-times.js` (`etaPhrase`, `etaSentence`) en `delivery-rules.js` (`describeRules`); nieuw invulveld `{levertijd}` in de mailtypes *Orderbevestiging* (online betaald en op rekening; leeg bij afhalen of zonder levertijd), aanvulling in de melding aan het bedrijf; blok *Verwachte levertijd* op de bestelpagina (alleen bij status nieuw, zonder volgcode); beperking per artikel op de productpagina (`leadInfoOf` geeft ook de regels van artikel en hoofdartikel); `GET /api/stock/items/:id/delivery-preview` (recht `voorraad`, `webshop/delivery-preview.js`) en overzicht in het artikelformulier; levermethode en levertijd bij een bestelling in Beheer en kolom *Levertijd bij bestellen* in de Excel. Geen migratie.

## 1.21.8

- `artikelen/item-images.js` (server): `setThumb` accepteert naast WebP ook JPEG (zelfde grenzen: 480 px, 100 kB, controle op inhoud); `thumbFile` herkent het formaat aan de bytes en levert het juiste `Content-Type`.
- Browser (`makeThumb`): probeert WebP en valt terug op JPEG als de browser WebP niet kan coderen.

## 1.21.7

Centraal applicatielogboek, deel 2: `GET /api/admin/logs` (`platform/app-log-routes.js`: filters niveau/bron/periode, zoeken op tekst, request-id of foutcode, cursor-paginering; platformregels en een andere omgeving alleen met canPlatform), `appLog.list/sources`, Beheer-sectie Logboek (`beheer/logboek.js`, Excel-export tot 5000 regels) en de instellingen `logRetentionDays`/`logErrorRetentionDays` in het formulier Sessies en bewaartermijnen.

## 1.21.6

Centraal applicatielogboek, deel 1 (`platform/app-log.js`, migratie 82 `app_logs`): gebufferd schrijven (2 s of 50 regels), herhalingen samengevoegd, max. 600 regels per bron per minuut, harde grens van 100.000 regels per omgeving, redactie van geheimen, e-mailadressen en IBAN. Request-id per verzoek (kop `X-Request-Id`, ook in de 500-melding). Bronnen: 500-fouten (met foutcode), trage verzoeken, stilstand, trage en mislukte taken, bewakingsincidenten. Bewaartermijn via instellingen `logRetentionDays` (14) en `logErrorRetentionDays` (30), uurlijks opgeruimd in het onderhoud.

## 1.21.5

- `artikelen/item-images.js`: `storeImage` herkent AVIF/HEIC (ftyp-merk) en geeft `unsupported_format` (415) in plaats van de misleidende melding over 8000 pixels; het overnemen meldt zulke artikelen met `convert: true` en `itemId`.
- Nieuwe route `GET /api/stock/items/:id/shop-image` (recht `voorraad`, tenant-gebonden, importlimiet): bytes van de afbeelding van het gekoppelde webshopproduct van dat artikel, via `download` (netguard, geen adres uit het verzoek). Antwoord `application/octet-stream` met sandbox-CSP, `no-store`.
- Browser (`artikelen/item-images.js`): `convertFailed` haalt de bytes op, zet ze met `createImageBitmap` en canvas om naar JPEG (max 1200 px) plus WebP-miniatuur en bewaart ze per artikel; een browser die AVIF niet kan lezen krijgt een duidelijke melding per artikel.

## 1.21.4

- `webshop/assets/`: WebP-varianten van `hero-tuin`, `banner-druppelslang`, `banner-pomp` en `zakelijk-achtergrond` (met `-klein` voor smalle schermen), gemaakt met `tools/shop-webp.py`; de JPEG's blijven staan (terugval en bestaande verwijzingen in Beheer).
- `storefront-pages.js` `imageHtml`: een standaardafbeelding met WebP-variant wordt een `picture` met `srcset`/`sizes` en de JPEG als `img`; geüploade afbeeldingen (`media:`) en bestanden zonder WebP blijven een gewone `img`. De standaard hero krijgt `fetchpriority="high"` (bovenaan de pagina, al met afmetingen); de rest laadt lazy. CSS: `picture { display: contents; }` zodat de opmaak gelijk blijft.
- Gewicht van de afbeeldingen op de startpagina: ongeveer 443 kB JPEG naar ongeveer 126 kB (breed scherm) of 63 kB (smal scherm) WebP.

## 1.21.3

- Migratie 81 (`item_images.thumb`, ook in `PG_MIGRATIONS`): versleutelde WebP-miniatuur (hoogstens 480 px en 100 kB, AAD `<tenant>:artikel-afbeelding-klein:<id>`).
- `artikelen/item-images.js`: `setThumb` (controle op inhoud: alleen WebP binnen de grenzen), `thumbFile` (valt terug op de gewone afbeelding), `thumbsPending` en `thumbCandidates`; routes `PUT /api/stock/images/:id/thumb` en `GET /api/stock/images-thumbs` (recht `voorraad`, tenant-gebonden); een upload kan `thumb` meesturen (een ongeldige miniatuur laat de upload wel slagen).
- Shop: `artikelfoto/<id>/klein` (zelfde limiet en `immutable` cache als de foto); kaartjes (productlijst, assortimentstegels) gebruiken `productImageSrc(root, image, { small: true })`, de productpagina blijft de grote foto tonen.
- Browser (`artikelen/item-images.js`): maakt de miniatuur met een canvas (geen native npm-module); de knop *Afbeeldingen en miniaturen* neemt eerst de afbeeldingen uit de oude webshop over en maakt daarna de ontbrekende miniaturen in porties van 25.
- `deploy/apps01/README.md`: stappen voor de Cloudflare-cacheregel voor `/artikelfoto/` en `/media/` (dashboardinstelling).

## 1.21.2

- `webshop/warm-up.js`: twee seconden na het starten haalt de server één voor één de startpagina, de winkelwagen en een paar groepen, categorieën en producten op via 127.0.0.1 (User-Agent met "bot": geen koopfunneltelling, geen medewerkersweergave). Dat vult de catalogus en de omschrijvingen in het geheugen. Een fout of een uitgeschakelde shop stopt niets; uitzetten kan met `WARM_UP=0`. Er wordt niets bewaard behalve wat de pagina's al cachen (geen klantgegevens, geen gerenderde pagina's).

## 1.21.1

- Catalogus (`storefront-data.js`): stale-while-revalidate. Een verlopen catalogus (tot 2 minuten oud) wordt voor pagina's van het assortiment (alleen GET/HEAD, niet winkelwagen, afrekenen, bestellingen, account, groothandel) meteen getoond terwijl `warm` hem op de achtergrond ververst. Alle andere aanroepen van `catalogOf` en elke POST rekenen met een verse catalogus (prijzen, voorraad, klantprijzen); de cache blijft per omgeving en bevat niets klantspecifieks. Zonder `db.async` (SQLite) verandert er niets.
- Databasepool: verbindingen blijven 5 minuten open (`IDLE_MS`, was 10 s), zodat de eerste aanvraag na rust geen nieuwe verbinding hoeft op te bouwen.

## 1.21.0

- Nieuwe instelling `mailLayout` (per organisatie, `internal`, alleen via `GET|PUT /api/admin/mail-layout`, `POST …/preview` en `POST …/test`; geen migratie): logo (documentopmaak, eigen of geen), positie, kop (balk of wit met lijn), kop-, knop- en accentkleur (terugval: eigen → documentopmaak → thema → huisstijl), bedrijfsgegevens in de voet, eigen voettekst en per mailtype een afwijkend onderwerp en eigen tekst met invulvelden (`platform/mail-layout.js`).
- `renderMail` vervangt de vaste HTML van `mailBody` (die nu een dunne laag is): e-mailveilige tabellen met inline styles, knop met `bgcolor`, logo als ingebed data-adres dat `mailer.send` omzet in een `cid:`-bijlage (`inlineImages`, hoogstens twee afbeeldingen). Alle ±25 aanroepen geven `mailStyleOf(settings)` mee.
- `composeFor(settings, type, values)` stelt onderwerp en alinea's samen uit de eigen of standaardtekst (precies de teksten van vóór deze wijziging). Een alinea waarvan alle velden leeg zijn vervalt; onbekende velden of een ontbrekend verplicht veld (de link) worden bij opslaan geweigerd; de tekst over het herroepingsrecht blijft altijd automatisch onderaan de orderbevestiging.
- Mailtypes met instelbare tekst: orderbevestiging (betaald/op rekening), verzonden (met/zonder volgcode, ophalen, ook als deellevering), betalingsherinnering (open/mislukt), artikel weer op voorraad, retour (ontvangen/goedgekeurd/afgewezen/afgehandeld), account (uitnodiging/wachtwoord/bevestigen) en inkooporder. Interne meldingen, nieuws en door de medewerker nagekeken mails (offerte, afspraak, factuur) krijgen de opmaak maar houden hun tekst.
- `settings.tenantId` toegevoegd aan het instellingenobject (voor de thema-terugval).

## 1.20.2

- Betalingsherinnering (#262) geldt nu ook voor gastbestellingen: `webOrders.unpaidOnline` filtert niet meer op `user_id` en `reminderAllowed` eist alleen voor een account een bevestigd, gelijk adres. Limieten ongewijzigd: één per bestelling (`pay.reminderAt`), één per adres per 24 uur (ook over gasten en accounts heen), alleen zolang de reservering loopt, alleen met mailserver en webadres, naam opgeschoond. De mail bevat de persoonlijke gastlink (`?k=`).
- Inkooporder per e-mail naar de leverancier (migratie 80: `purchase_orders.mail_sent_at|mail_sent_to|mail_sent_by|mail_error`): `artikelen/purchase-order-mail.js` (`draft`, `send`), `artikelen/purchase-order-pdf.js` (PDF met de documentopmaak van de organisatie), routes `GET /api/purchase-orders/:id/pdf`, `GET …/mail-draft` en `POST …/send` (recht `voorraad`, 30 per 10 minuten per gebruiker, audit `inkooporder_naar_leverancier_gemaild`). Alleen orders met status besteld of deels ontvangen; één adres tot drie, geen stuurtekens in onderwerp of adres, een lopende verzending blokkeert een tweede klik (409 `busy`) en een al verstuurde order vraagt `resend: true` (409 `already_sent`; het scherm meldt dat hij al is verstuurd), een databasefout bij het vastleggen na een geslaagde verzending geeft geen fout, een mislukte poging komt als leesbare melding op de order en wordt bij een geslaagde poging gewist. Opmaak via de bestaande `mailBody`; instelbare mailopmaak volgt later.

## 1.20.1

- Gedeeld tabelpatroon (`beheer/beheer.css`): `.tablewrap` krijgt `max-width: 100%`, kaarten/panelen/rasterkinderen mogen krimpen (`min-width: 0`), en rasterkolommen met `minmax(Npx, 1fr)` (N ≥ 200) in alle CSS gebruiken `minmax(min(100%, Npx), 1fr)` zodat ze een telefoon niet verbreden. `test/mobile-tables.test.js` bewaakt dit.
- Producttekst-blok (`#tx-detail`) verhuisd naar het artikelscherm (`item-texts.js` `showItem`); `GET /api/stock/item-texts/:itemId` geeft nu ook `ai` (aan/sleutel/dagrest). Zelfde backend, feitencontrole, bevestiging bij waarschuwingen en goedkeuring. Varianten en gearchiveerde artikelen krijgen het blok niet. Het tabblad Teksten opent het artikel bij Beoordelen.

## 1.20.0

- Migratie 79: `work_orders.customer_id` (verwijzing naar users, index `(tenant_id, customer_id)`), gevuld uit `quotes.customer_id` en `service_requests.customer_id`. Werkorderdata (`customer.*`) blijft de momentopname voor werkbon en pdf.
- `workorders.create/createReceived/update` nemen `customerId`; `update` laat de koppeling staan bij `undefined`. API: `customerId` in `PUT /api/workorders/:id` (recht `klanten`, klant moet een actieve klant van de organisatie zijn), `GET /api/workorder-customers`, `POST /api/workorders/link-customers` (`workorders.autoLink`: alleen een eenduidige, exacte naam of bedrijfsnaam, alleen op de knop, nooit automatisch op de achtergrond zodat een bewuste ontkoppeling blijft). Werkorderantwoord heeft `customerId` en `customerAccount`.
- Klantkaart (`customers.overview`) toont ook werkorders met `customer_id`; verwijderen van een klant ontkoppelt zijn werkorders; MCP `maak_concept_werkorder` en `plan_omzetten` geven `customerId` door. Het klantportaal en de planning zijn ongewijzigd.

## 1.19.9

- Instelling `shopPayment` krijgt `quoteRequest` (standaard aan) en `quoteRequestMin` (1 tot 1.000.000 euro excl. btw, standaard 500, ongeldig = 500) in `sanitizePayment`; `quoteRequests.offered(tenantId, cart)` vervangt `qualifies(cart)` bij de knop en de route (`qualifies(cart, minimum)` blijft de zuivere controle). Geen migratie.

## 1.19.8

- Migratie 78 `shop_funnel_days` (omgeving, dag, stap, teller; geen persoonsgegevens; na 400 dagen gewist via het uurlijkse onderhoud). `webshop/funnel.js` (`createFunnel`: `count`, `flush`, `report`, `purgeOld`): tellers in het geheugen, elke minuut en bij elk overzicht in één transactie naar de database, dus een warme shoppagina kost nog steeds 0 queries. Stappen `product`, `cart_add`, `cart`, `checkout`, `order`, `paid` en daarnaast `checkout_login` en `signup`; medewerkers, voorbeelden (`?voorbeeld=1`) en robots (`looksLikeBot`) tellen niet mee. Dag in Nederlandse tijd.
- `GET /api/admin/shop-funnel?days=` (Beheer). Tabblad Funnel in `frontend/webshop-bestellingen/funnel.js`. `shop_funnel_days` staat met reden in `NO_TESTDATA` (alleen echte bezoekers).

## 1.19.7

- Dezelfde winkelwagen binnen tien minuten geeft geen tweede concept of mail (merkteken in de interne notitie) en elke aanvraag staat in het auditlog (`webshop_offerte_aangevraagd`).
- `webshop/quote-requests.js` (`qualifies`, `request`; drempel `QUOTE_REQUEST_MIN_EXCL` = 500 excl. btw, een constante, geen instelling): `POST /winkelwagen/offerte/` (alleen ingelogde zakelijke klant, 5 per uur per klant, prijzen en btw uit `priceCart`, nooit uit de browser) maakt via `quoteStore.create` een concept met `customer_id` = de klant, een interne notitie met de herkomst en de bedrijfsgegevens, en mailt `quoteProfile.email` (mislukt de mail, dan staat het concept er toch). Geen migratie.
- `POST /bestelling/:id/opnieuw/` (via `orderAccessOf`: eigenaar of gast met toegang; `addCartLines` telt op bij de wagen, onbekende codes in `?niet=`). Een afronding op groothandelsvoorwaarden gebeurt zoals altijd in de winkelwagen zelf.

## 1.19.6

- `plannerPromoMark`/`isIrrigationGroup` in storefront-pages.js (merkteken `<!--planner-promo:…-->` op de startpagina en boven de producten van een hoofdcategorie met "beregening" in naam of adres); `storefront.js` vervangt het door het blok als `shopPlanner` aan staat (zoals het kopje Planner) en haalt het anders weg. De knop leidt naar `planner/` (ingelogd direct door naar de planner). Stijl `.planner-promo` in storefront.css via de `--at-shop-*`-variabelen. Geen migratie; de meting `planner_to_cart` bestond al.

## 1.19.5

- Instelling `shopPayment.paymentReminder` (standaard aan). Uurlijkse taak `betalingsherinneringen` (`app.locals.webPaymentsRemind`, `webPayments.remindUnpaid`): bestellingen met status `nieuw`, online betaling open of mislukt, ouder dan een uur en met een lopende reservering; eerst een opvraging bij Mollie, betaald = geen mail. Eén mail per bestelling (`data.pay.reminderAt`, pas gezet na een gelukte verzending, dus een mislukte mail wordt volgende ronde herhaald); hoogstens 50 per ronde. Geen migratie.
- Misbruikbeperking: een herinnering gaat alleen bij een account-bestelling (nooit bij een gastbestelling) naar een bevestigd adres dat gelijk is aan dat van de bestelling, hoogstens één per e-mailadres per 24 uur (`orders.reminderAllowed`), en de naam in de aanhef wordt opgeschoond (geen links, regeleinden, max. 60 tekens). Zonder mailserver gaan er geen Mollie-opvragingen uit.

## 1.19.4

- Migratie 77 (`shop_search_misses`, SQLite en PostgreSQL): per omgeving en genormaliseerde term een teller; alleen de term, nooit wie zocht. Termen met een e-mailadres of een lang cijfer, kortere dan 2 of langere dan 40 tekens worden niet bewaard; hoogstens 500 termen per omgeving (de minst gezochte valt weg); na 90 dagen zonder nieuwe zoekopdracht gewist (uurlijkse taak). Alleen een zoekopdracht zonder enig resultaat telt (niet met het voorraadfilter, niet in het voorbeeld).
- `GET /zoeken/suggesties/?q=` (max. 6 producten, `no-store`, eigen limiet 120 per minuut) en het script `zoeksuggesties.js` (toetsenbord, ARIA-combobox, tekst via `textContent`); zonder script werkt zoeken zoals voorheen.
- `GET /api/admin/shop-search-misses` (beheerders) en het tabblad Zoektermen in `webshop-bestellingen/`.

## 1.19.3

- Nieuw `webshop/search.js` (zuivere functies): normaliseren zonder accenten en leestekens, relevantiescore (exacte code, beginnende code, begin van de naam, alle woorden in de naam, voorraad als tiebreak), en een ruimere tweede ronde met stam, verwante woorden (`SYNONYM_GROUPS`) en tikfouten (Damerau-Levenshtein, 1 fout vanaf 5 tekens, 2 vanaf 8). Varianten blijven één eenheid met het hoofdartikel. De zoekpagina meldt het bij ruimer zoeken.

## 1.19.2

- Voorraadmelding (migratie 76, `stock_alerts`, `webshop/stock-alerts.js`): formulier op de productpagina (alleen met bestellen aan en een mailserver), captcha-actie `stock_alert`, limiet per bezoeker en per adres (10 open), honeypot; elk uur mailt `stockAlertsRun` de meldingen waarvan het artikel weer te bestellen is en wist ze, na 180 dagen of bij een gearchiveerd artikel vervalt een melding.
- Product en variant geven `stockQty`; `stockText` toont "Nog N op voorraad" bij 1 tot en met 5.

## 1.19.1

Winkelwagen: `shippingHint`/`shippingBlock` (kosten, levertijd, drempelbalk met `<progress>`), betaalnotitie naar de echte betaalwijzen, cookie `aquatech_laatste_lijst` (`rememberList`/`lastListPath`, alleen categorie of groep, nooit een zoekterm, alleen als bestellen aan staat) voor Verder winkelen, aantalformulier dat zichzelf verstuurt (`winkelwagen.js`) en een kaartweergave op smalle schermen. Afrekenen: verzendmethode als keuzekaarten (radio, `chosenShipping` in afrekenen.js), kop *Bezorg- en factuuradres* zolang het afleveradres gelijk is, dropshipping alleen in het formulier van zakelijke klanten. `trustStrip` op productpagina, winkelwagen en afrekenen (alleen punten met gegevens). Zoeken zonder resultaat: `noResults`. `shipping.optionsFor` geeft `freeFrom` mee.

## 1.19.0

- Migratie 75: tabel `item_text_drafts` (één concept per artikel: omschrijving, zoekmachinetitel en -omschrijving, waarschuwingen, vingerafdruk van de live tekst bij het schrijven). Wordt gewist met het artikel (`removeRow`, samenvoegen).
- `artikelen/item-text-writer.js`: AI-schrijver met de sleutel en het model van de organisatie (`aiTenantOf`), gestructureerde uitvoer, opdracht die alleen de bronvelden toestaat; webadressen en tags worden uit het antwoord gehaald. Verbruik komt als functie `product_tekst` in Beheer > AI-kosten.
- `artikelen/item-text-check.js`: bronvelden uit het artikel (`buildFacts`) en feitencontrole (`checkText`): losse getallen, getal + eenheid (schrijfwijzen als 2,5/2.5, meter/m), codes (PN10, DN25) en beweringen (keuren, garantie, waterdicht, …) moeten in de bron staan, anders een waarschuwing; ook een melding als er weinig gegevens zijn.
- `artikelen/item-text-drafts.js`: opslag en routes onder `/api/stock/item-texts` (recht `voorraad`): lijst met filters, detail, `generate` (hoogstens 5 per verzoek, 3 tegelijk, deels mislukken kan, een fatale fout als geen tegoed stopt de portie, dagelijks maximum telt per artikel), aanpassen, afwijzen, goedkeuren. Goedkeuren bepaalt de waarschuwingen opnieuw, eist `acknowledgeWarnings` bij waarschuwingen en `overwrite` als de live tekst sinds het schrijven is gewijzigd. Varianten en gearchiveerde artikelen krijgen geen concept. De routes vallen onder `configuration.routes` van de module voorraad.
- Frontend: tabblad Teksten (`artikelen/item-texts.js`).

## 1.18.1

- Pagina's in `shop_content` bewaren hun inhoud als `blocks` (nieuw bestand `webshop/page-blocks.js`: `text`, `image`, `products` (codes of categorie), `faq`, `cta`; maximaal 40 blokken, 40 vragen per FAQ-blok, 12 artikelen). Een pagina met alleen `body` krijgt die tekst als één tekstblok (`blocksOf`, `normalizePage`).
- `contentPage` tekent de blokken (`renderPageBlocks`) en zet FAQPage-gegevens uit alle FAQ-blokken (voor `veelgestelde-vragen` zonder FAQ-blok nog steeds uit de koppen). Wat in de gegevens staat, staat ook zichtbaar op de pagina.
- `llms.txt` toont de omschrijving van een pagina. Sitemap en `llms.txt` bestaan nog steeds alleen als de shop is vrijgegeven; een concept komt er nooit in.
- Editor in `beheer/webshop-inhoud.js` met blokken toevoegen, verplaatsen en verwijderen. Geen migratie.

## 1.18.0

- Migratie 74: `stock_items.delivery_rules` (JSON), `lead_days_min`/`lead_days_max` en `item_suppliers.lead_days`.
- `webshop/delivery-rules.js`: regels `{ method, minQty, maxQty }` per artikel (variant erft van het hoofdartikel) en per categorie (instelling `deliveryRules`, Beheer > Webshop > Levermethodes, `/api/admin/delivery-rules`); rangorde artikel > hoofdartikel > diepste categorie. `blockedMethods` laat de zwaarste methode een gemengde wagen meenemen; ophalen valt buiten de regels.
- `webshop/delivery-times.js`: levertijd per methode (`leadDays` + `dayType` in `shopShipping`, standaard DPD 1-2 kalenderdagen, pallet 3-5 werkdagen, eigen transport 5-10 werkdagen, ophalen direct), eigen levertijd per artikel, afleiding uit de verwachte datum van een inkooporder of de leverancierstijd; onbekend = "Levertijd op aanvraag". Indicatief; `data.shipping.eta` is een momentopname op de bestelling.
- `shipping.js`: `qtyTiers` per land bij pallet en eigen transport (gaat voor de weegklassen), `quantityOf`, geblokkeerde methodes met reden in `optionsFor`.
- `priceCart` geeft `delivery` (geblokkeerde methodes, levertijd per regel); `shippingQuote` voegt per optie `lead`/`leadText` toe. Productpagina toont de levertijd (`leadInfoOf` in storefront-data.js).
- Tests: `test/delivery.test.js`.

## 1.17.3

- Migratie 73: `stock_items.seo_title`, `seo_description` (70 en 160 tekens, opgeschoond via `item-details.js`) en `brand`; de variant erft per veld van het hoofdartikel (`shownDetails`), de EAN is altijd die van het artikel zelf.
- Categorieknopen in de menuboom (`seoTitle`, `seoDescription`, `normalizeTree`, editor `webshop-menu.js`) en pagina's (`seoTitle`, `normalizePage`) krijgen eigen zoekmachineteksten; de pagina's gebruiken `Seo.pageTitleOf` en de eigen omschrijving, anders de automatische tekst.
- Product-JSON-LD krijgt `brand` en `gtin13`/`gtin8` (alleen bij een enkel artikel of variant, nooit bij een prijsbereik, en alleen een geldige EAN); de prijs blijft de consumentenprijs incl. btw.
- Nieuwe instelling `shopSeo` {indexing} (standaard uit, `liveOnly`, alleen hoofdtenant, Beheer > Webshop > Zoekmachines): zolang uit krijgt elke shoppagina `noindex` (meta en `X-Robots-Tag`), zonder canonical, OpenGraph of JSON-LD; `robots.txt` is `Disallow: /`; sitemap, llms.txt en productfeed geven 404. Open vraagt ook een ingevuld webadres (`Seo.indexingOn`).
- Let op: zolang `shopSeo.indexing` uit staat laat `seoHead` ook OpenGraph en Twitter-kaart weg (gedeelde links krijgen dan geen voorbeeld); dat geldt ook voor een omgeving die al een webadres had ingevuld.

## 1.17.2

- Nieuw `platform/slow-log.js` + `database/query-stats.js`: elk verzoek of elke achtergrondtaak vanaf `SLOW_REQUEST_MS` (standaard 1000) komt als `[traag]` in het log en in een geheugenlogboek (laatste 500 regels, `app.locals.slowLog`). Per regel: duur, methode, genormaliseerd pad (id's, tokens, e-mailadressen en querystring weg), status, omgeving, aantal databasequeries en -tijd (synchrone brug en `db.async`-pool, ook wachten op een pool-verbinding) en externe aanroepen (`fetch`). Geen koppen, lichamen of gebruikersgegevens.
- Stilstandsbewaking van de hoofdthread (`SLOW_STALL_MS`, standaard 1000): een regel `[stilstand]` met de verzoeken en taken die toen liepen.
- Achtergrondtaken (onderhoud, back-up, Drive, bewaking, webshopsynchronisatie, Visma, bestelvoorstellen, herinneringen) worden gemeten.
- Back-up in een eigen proces (`backup.js` `createBackupInChild`, lagere prioriteit): bij PostgreSQL kopieerde `copyDatabase` alle tabellen synchroon in de hoofdthread, waardoor alle verzoeken tot een halve minuut wachtten. Zelfde bestandsformaat en sleutel; tests en `createApp` zonder `backupInChild` blijven in-process.

## 1.17.1

Bestellen als gast (webshop):
- Loginmuur op `afrekenen/` krijgt de keuze *Bestellen zonder account* (`?gast=1`) als online betalen werkt en `shopPayment.guestCheckout` (standaard aan) niet is uitgezet. Een gast is altijd een particulier (geen zakelijke prijzen, btw-verlegging, groothandel of dropshipping), betaalt altijd online en bestelt met dezelfde voorraadcontrole als een account.
- Gastbestelling: `web_orders.user_id` leeg, `data.guest` met de SHA-256 van het toegangstoken en het versleutelde token (geen migratie). Toegang via cookie `aquatech_gastbestelling` of de link `bestelling/<id>/?k=<token>` uit de bevestigings- en verzendmail, die tegen het cookie wordt ingewisseld en doorstuurt naar het adres zonder token. Verloopt na 180 dagen (of 90 na de laatste wijziging).
- Bestelpagina, betalen, factuur-PDF en retour (aanvragen en intrekken) werken ook voor een gast; zonder toegang toont een gastbestelling een neutrale pagina zonder gegevens.
- Limieten: 3 gastbestellingen per e-mailadres en 10 per bezoeker per uur.
- Na de bestelling optioneel een account maken (`POST bestelling/<id>/account`): koppelt alleen die bestelling, nooit op e-mailadres aan een bestaand account.
- GA4: `checkout_guest` bij het gastformulier en `checkout_type` op `purchase`.
- Tests: `guest-orders.test.js` (SQLite en PostgreSQL).

## 1.17.0

- Nieuw `beveiliging/captcha.js` (`createCaptcha`): instelling `captcha` {enabled, siteKey, minScore, onUnreachable} en geheim `captchaSecret` (versleuteld, `liveOnly`, nooit naar de browser), controle van het token bij Google (`siteverify`, 4 s, de actie en de minimumscore moeten kloppen), `captchaFetch` in `createApp` voor tests.
- Formulieren: `POST /api/auth/login` (hoofdtenant), `POST /api/public/drawing` (per organisatie) en in de shop inloggen, registreren, planner, wachtwoord vergeten, zakelijk aanvragen en afrekenen (alleen bij plaatsen, niet bij *Totaal bijwerken*). Een weigering geeft 400 `captcha_failed` (of 503 `captcha_unavailable`) en komt als `captcha_geweigerd` in het auditlog (zonder token). De controle staat vóór de wachtwoordcontrole, zodat een geweigerde robot niet meetelt voor de blokkering van een account.
- Google onbereikbaar of een geheim dat Google weigert: standaard doorlaten (`onUnreachable: allow`, de limieten en de inlogblokkering blijven gelden) of blokkeren; altijd een waarschuwing in Bewaking (`captcha`) die bij herstel sluit. Noodschakelaar: omgeving `CAPTCHA_DISABLED=1`.
- De CSP wordt alleen uitgebreid (script-src, connect-src, frame-src van reCAPTCHA) op de inlogpagina, de openbare planner (`?tekenen`) en de shop als de captcha aan staat. Het script van Google laadt pas als een bezoeker een formulier gaat gebruiken (`shared/captcha.js`); het kenmerk van Google is verborgen en vervangen door de vermelding onder het formulier. Staat los van de toestemming voor Google Analytics.
- Beheer: formulier *Onzichtbare captcha* met controle van de geheime sleutel (`POST /api/admin/captcha/check`). Geen migratie.

## 1.16.9

- Nieuwe instelling `shopAnalytics` (aan/uit en GA4-meet-ID, alleen live en hoofdtenant) met formulier in Beheer > Webshop.
- Cookiemelding en Consent Mode v2 in `analytiek.js`: standaard alles geweigerd, Google pas geladen na Accepteren, alleen `analytics_storage`, link *Cookie-instellingen* in de voet.
- Koopfunnel-gebeurtenissen: view_item_list, select_item, view_search_results, search_no_results, view_item, add_to_cart, remove_from_cart, view_cart, planner_to_cart, begin_checkout, checkout_login_wall, add_shipping_info, add_payment_info, checkout_error en purchase (zonder persoonsgegevens; purchase één keer per bestelnummer).
- De Content-Security-Policy van de shop krijgt alleen met een actief meet-ID de Google-adressen in `script-src` en `connect-src`; geen inline scripts. Zonder meet-ID verandert er niets in de pagina's of de policy.
- Medewerkers meten mee als intern verkeer (`traffic_type`); een voorbeeld meet niet. Robots, webadres en indexering zijn niet aangeraakt.

## 1.16.8

- `shared/doc-layout.js|.css`: wikkel (`AquatechDocLayout.wrap`) met CSS-variabelen `--doc-primary`, `--doc-accent`, `--doc-font`, `--doc-logo-height` en klassen `doc-plain`, `doc-logo-right`, `doc-no-company`; `logoHtml` en `footerHtml` voor kop en voet. De afdruk-CSS van `quote-view.css` en `klantdossier.css` gebruikt de variabelen met de oude waarden als terugval.
- `GET /api/quote-profile` en `GET /api/public/quote` geven `documentLayout` mee (geen extra verzoek); `quote-view.js` (`options.layout`), `werkorders.js` en `klantdossier.js` gebruiken hem. De twee nieuwe bestanden staan in `PUBLIC_FILES` voor de openbare offertepagina.
- `werkorders/index.html` laadt nu `offertes/quote-view.css`, zodat de werkbon dezelfde afdrukstijl heeft als de offerte. Geen migratie.

## 1.16.7

- Nieuwe instelling `documentLayout` per organisatie (`verkoop/document-layout.js`, alleen via `GET|PUT /api/admin/document-layout`, niet in de algemene instellingenlijst): logo (PNG als data-adres, ≤ 300 kB en 2400 px, opgeschoond en gecontroleerd), logopositie en -hoogte, kopstijl (balk of wit met lijn), kop- en accentkleur (anders het thema; kopkleur moet contrast 4,5 met wit houden), lettertype (Helvetica of Times), bedrijfsgegevens in de kop, bedrijfsregel en eigen tekst in de voet, paginanummers. Geen migratie.
- `drawHeader` en `drawFooter` vervangen de dubbel aanwezige kop- en voetcode in `invoice-pdf.js` en `packing-slips.js`; de standaardopmaak levert dezelfde PDF's als voorheen (behalve de voet, die nu regels van 9,5 pt tussenruimte krijgt).
- `pdf.js`: lettertype `serif` (Times-Roman en Times-Bold met eigen breedtetabellen); `createPdf({ font })` geeft `pdf.wrap` en `pdf.textWidth` die in dat lettertype meten.
- `POST /api/admin/document-layout/preview` maakt een voorbeeld-PDF (factuur of pakbon) met de opmaak uit het formulier zonder iets op te slaan; Beheer tekent de eerste pagina met pdf.js (lokaal, pas geladen bij gebruik).
- Instellingen kennen de vlag `notInView`: een waarde die alleen zijn eigen scherm nodig heeft komt niet in `GET /api/admin/settings`.

## 1.16.6

- Nieuw `artikelen/goods-receipt.js`: `GET /api/orderpick/receipts`, `/receipts/lookup?code=`, `/receipts/:id` en `POST /receipts/:id/receive` (recht `orderpick`, geen prijzen). Boeken via `purchaseOrders.receive` (voorraad + FIFO-laag), daarna backorders vrijgeven via `markBackorderReady`. Per regel `seen` tegen dubbel boeken (409 `changed`), meer dan besteld alleen met `allowOver` (409 `over_received`).
- Frontend: tabblad Ontvangen op `orderpick/` (`receiving-core.js`, `receiving.js`), module `ontvangst` in het moduleregister, route in `configuration.routes` van de module voorraad.
- Tests: `goods-receipt.test.js`, `receiving-core.test.js`.

## 1.16.5

- MCP-tool `plan_omzetten` (scope `plannen.concept`, plus `offertes.concept` of `werkorders.concept`): `quoteLinesFromPlan` in `beregening/plan-builder.js` (werkthread) levert de offerteregels uit `QuoteCore.fromPlan`; de offerte is een concept en hangt alleen aan een goedgekeurd plan, de werkorder krijgt stappen uit de arbeidsregels en materiaal met een bestaande artikelcode. Vraagt terug zonder klant (`ookMetOpenPunten`). Audit `offerte_concept_via_ai`/`werkorder_concept_via_ai`.
- Tests voor `plan_omzetten`, `quoteLinesFromPlan` en de limiet van `plan_details`; DOCS.md noemt nu alle MCP-tools.

## 1.16.4

- MCP-tools `plan_maken` en `plan_details` met nieuwe scope `plannen.concept` (recht `plannen`). Nieuwe `beregening/plan-builder.js` laat de plannerkern in een sandbox draaien met assortiment, prijzen en eigen sproeiers van de omgeving; vlakken in meters in, plan als concept uit. Terugvragen bij ontbrekende druk en debiet, bijsturen via `planId`, alleen eigen plannen. Limiet 10 plannen per uur, audit `plan_via_ai`. `registerShopRoutes` geeft `catalogOf` terug.

## 1.16.3

- MCP-tool `maak_rapport_excel` met nieuwe scope `rapporten.excel`: soorten `urenstaat` (periode hooguit 400 dagen; met recht `planning` iedereen, anders alleen eigen regels; bladen Uren en Materiaal), `openstaande_facturen` (recht `facturen`) en `voorraadlijst` (recht `voorraad`). Eigen kleine xlsx-schrijver zonder bibliotheek (`mcp/xlsx-writer.js`, cellen die op een formule lijken worden tekst). Het bestand wacht 15 minuten in het geheugen (`mcp/mcp-downloads.js`, maximaal 10 per gebruiker en 50 MB totaal) en wordt opgehaald via `GET /app/api/mcp-download/<token>` voor dezelfde gebruiker en omgeving (anders 404, niet ingelogd 401). Limiet 20 rapporten per uur, audit `rapport_via_ai` en `rapport_gedownload`.

## 1.16.2

- MCP-tools `boek_uren` en `boek_materiaal` met nieuwe scope `werkregistratie.boeken` (recht `werkorders`): boeken via `workLogStore.addHours/addMaterial` op naam van de gebruiker zelf, werkorder op nummer (`mcpLookups.workOrderByNumber`, per omgeving). Afgeronde of geannuleerde werkorder alleen met recht `planning`; een gelijke boeking binnen 10 minuten geeft `terugvragen`; onbekend artikel of variant geeft `terugvragen`; datum niet verder dan morgen (zoals in de app). Limiet 60 boekingen per uur per gebruiker, audit met `via: 'ai-koppeling'`.

## 1.16.1

- MCP-tool `maak_concept_werkorder` met nieuwe scope `werkorders.concept` (recht `werkorders`): werkorder zonder offerte via `workorders.createReceived`, status `open`, klant en adres uit de klantkaart, stappen met uren en materiaal (reserveert voorraad via `onWorkOrderChange`). Onbekend artikel, variant of ontbrekende klant geeft status `terugvragen` zonder iets aan te maken (`ookMetOpenPunten` gaat bewust door; de open punten komen in de interne notitie). Limieten 20 per uur en 100 per dag per gebruiker, audit `werkorder_concept_via_ai`.
- Bestaande koppelingen moeten opnieuw worden gekoppeld om de nieuwe scope te krijgen.

## 1.16.0

Bewaking: tabel `monitor_incidents` (migratie 72), `platform/monitoring.js` (incidenten, meldingen, heartbeat), `monitoring-checks.js` (controles), `monitoring-routes.js` (`/api/admin/monitoring`) en het scherm `beheer/bewaking.js`. Instelling `monitoring` per omgeving (ontvangers, webhook, herinneringen, drempels, dempen); platformcontroles alleen voor wie ook mag updaten. `errorCounter` in `error-report.js` telt 500-antwoorden; `mailer.verify` en `mollie.checkKey` zijn nieuw. Testdata: twee voorbeeldincidenten.

## 1.15.7

`purchase_orders.origin` (`handmatig`|`voorstel`) en tabel `purchase_proposal_dismissals` (migratie in `MIGRATIONS` en `PG_MIGRATIONS`). `purchaseOrders.autoPropose` houdt per voorkeursleverancier één concept met origin `voorstel` bij (één transactie, idempotent, geen nummerverspilling); een aangepast voorstel wordt `handmatig` en telt als onderweg (`incomingByItem` met `excludeProposals`). Routes `/api/purchase-orders/proposals[/refresh|approve|dismiss|restore]`. Instelling `purchaseProposals` {enabled} (standaard aan, per omgeving, geen liveOnly), uurlijkse taak `app.locals.purchaseProposalsAll` in `runMaintenance` en kort na het opstarten; de voorstel-routes horen bij `configuration` van de module Artikelen. Tests: `purchase-proposals*.test.js`, `proposals-core.test.js`, `module-settings.test.js`.

## 1.15.6

`localrecog.js`: kleur met tint vanaf 194,5° (lichtblauw) is water in plaats van haag; `paintEnclosedWhite` scheidt het witte huis van het papier via de donkere omtrek (`INK_LUMA`) en eist dat minstens 30% van de omtrek aan gekleurde vlakken grenst. Meting met de plangenerator: 10 bekende plannen functie 86% → 91%; 12 onbekende plannen (seed 101+) functie 90% → 91% (de eerste reeks is dus gedeeltelijk afgesteld, de tweede is de eerlijke maat). Tests in `localrecog.test.js`.

## 1.15.5

`localrecog.js`: `paintEnclosedWhite` zet een compact, rondom door kleur omsloten wit vak (≥ 1,5% van het beeld, niet aan de rand) op verharding; in `classMap` wordt een warme beplantingskleur zonder textuur (`TEX_FLAT`) verharding. Gemeten met de plangenerator op 10 verzonnen plannen (`npm run recog-bench`): functionele nauwkeurigheid 76% → 86%, juist benoemd 40% → 50%, gazon-overlap gelijk (87%). Test in `localrecog.test.js`. Geen wijziging van de leerbak (`FEATURE_VERSION` blijft).

## 1.15.4

`hub/backend/tools/plan-generator.js` (`node tools/plan-generator.js <map> [aantal] [eerste-seed]`) tekent verzonnen tuinontwerpen (gazon, borders, bomen, terras, woning, vijver, labels, titelblok; afwisselend digitaal en scan) met de bekende waarheid in `naam.json`, voor `npm run recog-bench`. De meetlat (`recog-metrics.js`) kent een eigen `layer` per vlak en toont de functionele nauwkeurigheid (gazon = sproeiers, beplanting = druppel, verharding/water = geen beregening). Geen effect op de app zelf.

## 1.15.3

- Migratie 70 (`MIGRATIONS` en `PG_MIGRATIONS`): kolommen `corpus_image`, `corpus_width`, `corpus_height`, `corpus_final` op `plan_recognitions`. Geen nieuwe tabel; een bestaande regel van een goedgekeurd plan (`source = 'plan'`) krijgt de tekening en het eindplan.
- Instelling `planCorpus` (bool, standaard uit, per omgeving); `GET /api/config` geeft `planCorpus`. `POST /api/plan/corpus` (recht `plannen.goedkeuren`, alleen een goedgekeurd plan van de eigen omgeving, limiet 20 per uur): de afbeelding wordt op inhoud gecontroleerd (`inspectImage`, metadata eruit, max. 8 MB, 8000 px) en met `vault.sealBytes` (AAD `<tenant>:plan-corpus:<plan>`) bewaard, het eindplan wordt gesaneerd (`sanitizeFinalPlan`). Audit `plan_corpus_bewaard`. Wissen via `store.purgePlan` ruimt de regel mee op.
- De planner stuurt na het goedkeuren (naast de kleurtellingen) de analyse-afbeelding als PNG en het eindplan in pixels (`app.js` `_learnFromPlan`, `Concept.saveCorpus`).
- `tools/corpus-export.js`: ontsleutelt het corpus van een omgeving naar `naam.png` + `naam.json`, de invoer van `tools/recog-bench.js` (PR #226).

## 1.15.2

- `backend/src/beregening/recog-metrics.js`: zuivere meetfuncties (rasteroverlap per vlaksoort, nauwkeurigheid, gazonverhouding, schaalfout, elementafstand) om de lokale herkenning met een referentie (AI-uitkomst of goedgekeurd plan) te vergelijken.
- `backend/tools/recog-bench.js` (`npm run recog-bench [map] [--json]`): draait de lokale vlakherkenning over `naam.png` + `naam.json` in een map en toont per tekening de afwijking. Geen netwerk, geen AI. Eerste referentie: het voorbeeldplan in `test/fixtures`.
- Eerste stap van het plan om de planner zonder AI te laten werken; de volgende stappen verbeteren de herkenning steeds aan de hand van deze meetlat.

## 1.15.1

Oorzaak van de lege ruimte: de klasse `.cart` van de winkelwagenpagina (marge 24px, max-breedte) viel ook op de winkelwagenknop in de kop; nu `.shop-main .cart`. Mobiele webshopkop (`storefront.css`, ≤ 800 px): kleiner logo en iconen, knoppen met minder opvulling, winkelwagenteller over het icoon, kleinere mededelingenbalk, zodat de kop niet meer over twee rijen met een lege ruimte valt.

## 1.15.0

- Nieuw `platform/backup-restore-lines.js`: regelweergave (gelijk, gewijzigd, ontbreekt, nieuw sinds de back-up) en `applyLines` in één transactie; offerteregels op `id` (totalen via `QuoteCore.totals`), bestelregels op `code` (totalen via `totalsOf` inclusief verzendregel, reservering opnieuw gelegd, tekort aan voorraad of totalen die niet bij de regels passen = geweigerd, regel in de geschiedenis).
- Routes `POST /api/admin/backups/restore/lines/preview` en `.../lines/apply` (zelfde bewaking als het terugzetten van records: wachtwoord, 2FA, limiet, veiligheidsback-up, audit `backup_regels_teruggezet`); de bevestiging staat in één hulpfunctie.
- Beheer: knop *Regels afzonderlijk terugzetten* in het voorbeeld van een offerte of bestelling.

## 1.14.9

- Nieuw `platform/backup-restore.js`: back-up ontsleuteld alleen-lezen openen (tijdelijk bestand, daarna gewist), records zoeken met status ontbreekt/gewijzigd/gelijk, voorbeeld met verschillen per veld (ook per JSON-sleutel, bijv. `data.lines`), terugzetten in één transactie; ontbrekende records komen terug met hun onderliggende regels (uren, materiaal, foto's, orderpakbonnen, inkoopregels, verpakkingen, leveranciers).
- Veiligheid: alleen binnen de eigen organisatie, nooit `tenant_id`, wachtwoordhashes, 2FA, deellinks, voorraadstand of webshopsynchronisatie; definitieve facturen, bestellingen, inkooporders en geaccepteerde offertes worden niet overschreven; ontbrekende ouder of dubbel nummer = geblokkeerd.
- Routes `/api/admin/backups/restore/{kinds,records,preview,apply}` (hoofdbeheerders, limieten, wachtwoord, veiligheidsback-up, audit `backup_teruggezet`).
- Beheer: sectie *Terugzetten uit back-up*. Tests op SQLite en PostgreSQL (`test/backup-restore.test.js`).

## 1.14.8

- Nieuw `platform/drive-backup.js`: OAuth2 met Google (scope `drive.file`, offline), hervatbare upload als stroom, opruimen boven het bewaaraantal (op bestandsnaam), logboek en stand in de instelling `backupDriveState`; geheimen versleuteld (`backupDriveClientSecret`, `backupDriveRefreshToken`).
- Routes `GET|PUT /api/admin/backups/drive`, `POST .../connect|disconnect|sync|test`, `GET .../callback` (hoofdbeheerders, audit); `runBackup` en het uurlijkse onderhoud starten de kopie op de achtergrond, na een fout pas na 15 minuten opnieuw.
- Beheer: sectie *Back-ups naar Google Drive* met handleiding, de lijst lokale back-ups toont *op Drive*.
- Tests met een nagebootste Google (`test/helpers/google-fake.js`).

## 1.14.7

- Nieuw: `deploy/apps01/compose.localdb.yml` (PostgreSQL 17-container met volume `pgdata/`, healthcheck, geen gepubliceerde poort; de app
  krijgt `secrets/database-url-local`, de Supabase-URL blijft ongemoeid als terugvaloptie), `localdb/local-db.sh` (op de server: `migrate`,
  `rollback`, `backup`, `restore`, `status`) en `pve/db-local.sh` (vanaf de Proxmox-host: zoekt de gast, LXC via `pct exec` of VM via ssh,
  kopieert de bestanden en voert ze uit, via `systemd-run` zodat een verbroken verbinding de migratie niet afbreekt).
- Migratie Supabase → lokaal: app in onderhoudsmodus en gestopt, `pg_dump`/`pg_restore` van schema `aquatech` in één transactie, controle per
  tabel (aantal rijen + controlegetal over de inhoud) plus policies, indexen en RLS-tabellen, versleutelde laatste momentopname van Supabase, daarna
  omzetten via `COMPOSE_FILE` in `.env`. Bij elke fout gaat alles terug naar Supabase (er is dan niets naar Supabase geschreven).
- Dagelijkse versleutelde back-up (`pg-backup.sh`, `aquatech-pg-backup.timer`, 02:30): AES-256 met de hoofdsleutel, direct gecontroleerd,
  bewaartermijn 14 dagen (zondag 8 weken, nieuwste 3 altijd). Terugzetten met `db-local.sh restore`.
- Terugdraaien naar Supabase met de nieuwe gegevens (`rollback`) of alleen de instelling (`rollback --no-copy`).
- Documentatie in `deploy/apps01/README.md`, `hub/DOCS.md`, `CLAUDE.md` en `README.md`; test `deploy-localdb.test.js` bewaakt de scripts.

## 1.14.6

Productnaam AquaTech Hub: de map `beregeningsplanner/` is `hub/` geworden (Dockerfile-context, `docker-compose.yml`, CI, `release.yml`, `version.yml`, `claude-review.yml`, releasetool, tests, docs). Paginatitels, PWA-manifest en de Excel-maker in de stuklijst gebruiken de nieuwe naam; `package.json` heet `aquatech-hub-backend`. De schilcache van de service worker heet `aquatech-hub-shell-<versie>` en de oude `aquatech-shell-*` wordt opgeruimd. Bewust niet hernoemd: de IndexedDB-wachtrij en de datacache (onverzonden werk gaat niet verloren), de opslagsleutel `aquatech-beregeningsplanner-v1` van de planner, het GHCR-image `ghcr.io/danieldh00/aquatech`, de bedrijfsnaam AquaTech Service in documenten en de webshopnaam.

## 1.14.5

Orderpick deel 3: offline werken (geen migratie).

- Offline-regels (`shared/offline-core.js`): recht `orderpick` mag offline werken, de bestellijst en -regels worden bewaard, `POST …/pick` mag in de wachtrij; `orderpick/` wordt vooraf in de cache gezet.
- Scherm: opgeslagen-melding, wachtende bestellingen verborgen en genoemd, afhandeling bij verzenden of weggooien uit de wachtrij.
- Tests in `test/offline.test.js`.

## 1.14.4

Orderpick deel 2: het scherm (geen migratie).

- `frontend/orderpick/`: lijst, scannen (toetsenbordscanner of camera met `BarcodeDetector`), aantal met OK en +/−, *Niet aanwezig*, afmelden met pakbon en label, voortgang en *Net gepickt* op het toestel.
- Rekenkern `orderpick-core.js` met unittests (`test/orderpick-core.test.js`).
- Module Orderpick in de groep Magazijn van de zijbalk en het dashboard (recht `orderpick`).

## 1.14.3

- **Updaten vanuit de app** (Beheer > Systeem > Updates, `beheer/updates.js`): `platform/system-update.js` en `system-update-routes.js` (`GET|POST /api/admin/system-update`, `DELETE .../request`, `PUT .../auto`). Alleen een eigen account in de live hoofdtenant met recht `beheer` (bij multitenancy alleen een hoofdbeheerder), wachtwoord opnieuw invullen, 5 pogingen per kwartier, auditlog `update_aangevraagd|ingetrokken|automatisch|wachtwoord_fout|geslaagd|mislukt|geweigerd`. `/api/me` geeft `systemUpdate`.
- Koppeling met de host via twee mappen: `UPDATE_STATUS_DIR` (alleen-lezen: `status.json`, `run.json`, `releases.json`, `maintenance.json`) en `UPDATE_REQUEST_DIR` (`request.json`, `policy.json`). Geen Docker-socket of root in de container. `tools/release-info.js` geeft de releasenotes van een image als JSON.
- **Onderhoudsmodus**: zolang `maintenance.json` bestaat (hoogstens 30 minuten) 503 `maintenance` met `Retry-After` op schrijfverzoeken (in- en uitloggen en de Mollie-webhook blijven werken), kop `X-Aquatech-Maintenance` met een balk in elke pagina (`shared/common.js`, `.maintenance-bar`), achtergrondtaken slaan een ronde over, `/api/health` geeft `maintenance`.
- `deploy/apps01/update.sh`: pakt een aanvraag meteen op (`aquatech-update.path`), installeert alleen de versie van `:latest` (geen symlinks, max. 4 kB), onderhoudsmodus tijdens het wisselen, controle op healthy én de nieuwe versie op `/api/health`, rollback met status; automatisch bijwerken uit = alleen controleren. Nieuw: `setup-app-update.sh`, `systemd/aquatech-update.{path,service,timer}`, volumes in `compose.yml`.

## 1.14.2

Orderpick deel 1: rol en API (geen migratie).

- Recht `orderpick` en standaardrol `picker` (`frontend/shared/roles.js`); de beheerder heeft het recht ook. Testdata krijgt een pickeraccount.
- `webshop/orderpick.js`: `GET /api/orderpick/orders` en `/orders/:id` (regels op magazijnlocatie met `scanCodes` van artikel of verpakking), `POST …/pick` (via `webOrders.ship`, nieuw `expectedShipments` tegen dubbel afmelden), `POST …/shipments/:id/packing-slip` en `…/label`.
- Pakbon per zending: `packingSlips.pdfFor(…, { shipmentId })` met `orderForShipment` (besteld, eerder, nu en backorder van die zending).
- `webshop/shipping-labels.js`: haak voor het DPD-label (`createApp({ shippingLabelProviders })`); zonder koppeling een nette melding.
- Tests: `test/orderpick.test.js`.

## 1.14.1

- Webshop: `productCard` (storefront-pages.js) is voor elk artikel een `<article>` met foto- en naamlink, bij een hoofdartikel met varianten een keuzelijst (`data-variant-row`, gedeeld script `varianten.js`, ook op de startpagina) en een prijs-/voorraadregel met `orderForm` (`card-order`). De paginabrede `variant-row` en `listItem` zijn vervallen; `winkel.css` heeft kaartstijlen (op ≤ 520 px staan aantal en knop onder elkaar).
- Productpagina: verpakkingskeuze (`?p=`, met behoud van `?v=`) uit `data.packagingsOf` (nieuw, gecachet per productpagina, `item_packagings`); zichtbaarheid per klantgroep via `visibleFor`, prijs en beschikbaarheid uit `priceCart` (`CODE@VERPAKKING`). Keuzelijsten op de productpagina versturen zelf (`data-autosubmit`), de knop Kies is de terugval zonder script.
- Tests: `test/product-cards.test.js`.

## 1.14.0

Backorders en deelleveringen voor webshopbestellingen (geen migratie, alles in `web_orders.data`).

- `webshop/fulfilment.js`: berekende leverstatus per regel (besteld, geleverd, leverbaar, backorder, verwachte datum uit inkoop); de voorraad gaat eerst-besteld-eerst-geleverd over open bestellingen.
- `webOrders.ship` en `POST /api/admin/web-orders/:id/ship`: (deels) verzenden met aantallen per regel (ook bedoeld voor de orderpick-app), `POST .../allow-partial`, `GET .../backorders`.
- `stock.issueOrderPart`: afboeken van een deel en de reservering laten krimpen. Factuur en verzendmail volgen bij de laatste zending; annuleren kan niet meer na een deellevering.
- Te picken toont alleen wat nu kan (`waitingForStock` voor de rest); de pakbon heeft kolommen besteld, eerder geleverd, nu en backorder.
- Na een ontvangst op een inkooporder markeert `markBackorderReady` bestellingen die weer kunnen (`backorderReadyAt`).
- Tests: `test/backorders.test.js`.

## 1.13.3

- `webshop/shop-content.js`: de standaardkolom *Uitverkoop* is verwijderd uit `DEFAULT_SITE`; een opgeslagen kolom met die kop wordt bij het saneren overgeslagen (`RETIRED_COLUMN_TITLE`), zodat ook bestaande live inhoud geen uitverkoop-sectie meer toont. Geen migratie nodig.
- `frontend/beheer/webshop-inhoud.js`: de legenda van het kolommenblok noemt geen uitverkoop meer.
- De filter op de kop is hoofdlettergevoelig: een kolom die exact `Uitverkoop` heet wordt overgeslagen.
- Tests (`shop-home.test.js`): sanering van een opgeslagen uitverkoop-kolom en controle dat de startpagina er geen toont.

## 1.13.2

- `profiel/index.html` en `profiel.css`: gedeelde klassen uit `shared/layout.css` (`.form-grid`, `.field`, `.form-actions`) i.p.v. eigen marges; kaarten zijn flexkolommen met één tussenruimte, rijen even hoog (`align-items: stretch`), AI-koppeling over de volle breedte; het losse `.form-foot` en de `grid-row: span 2` van de persoonlijke gegevens zijn vervallen.

## 1.13.1

Geen migratie. `shopShipping` (shipping.js) kent nu `dpd`, `pallet` en `eigen` (elk `enabled`, `label`, `zones`), `pickup` (standaardnaam *Afhalen in Nunspeet*) en `defaultWeightGrams` op het hoogste niveau (valt terug op de oude plek bij `dpd`). `optionsFor` geeft de bezorgmethodes die aan staan en afhalen als laatste; `countriesOf` voegt de landen van alle methodes samen; `defaultMethod` kiest vooraf de gevraagde methode, anders de eerste bezorgmethode die kan, en afhalen alleen als er niets anders is. Afrekenen: keuzelijst met de toelichting en reden per methode (`storefront-order-pages.js`, `storefront-checkout.js` (het script `afrekenen.js`) leest de keuzelijst). Bezorgcontroles (adres via PDOK, land van het factuuradres, btw verleggen naar een EU-land) gelden nu voor elke methode behalve afhalen; de volgcode blijft alleen voor DPD. Beheer: een blok per bezorgmethode.

## 1.13.0

- Moduleregister (`dashboard/modules.js`): veld `configuration { sections, settings, routes }` en hulpfuncties `isOn`, `hiddenSections`, `lockedSettings`, `lockedRoutes`; `visible` gebruikt `isOn`.
- Beheer verbergt de secties van uitgezette modules en bouwt het menu opnieuw op na het opslaan van Modules aan/uit.
- Server: `moduleFlagsOf(tenantId)` (ook voor `/api/config` en de startpagina), `PUT /api/admin/settings` weigert instellingen van een uitgezette module (409 `module_off`, ook `reset`; een patch die de module tegelijk aanzet telt mee) en een middleware weigert schrijfacties op `configuration.routes` (etiketten, prijsfactor, sproeierbibliotheek, uitbesteden).
- Seizoensherinneringen worden niet verstuurd zolang het klantportaal uit staat.
- Tests: `test/module-settings.test.js`.

## 1.12.9

Migratie 69: tabel `web_order_slips` (`tenant_id`, `order_id`, `file_name`, `pages`, `size`, `data`; sleutel `(tenant_id, order_id)`, ook in `PG_MIGRATIONS`). Nieuw `webshop/order-slips.js`: `inspectSlip` (alleen een echte, niet beveiligde PDF van hoogstens 2 MB en 10 pagina's, paginagrootte begrensd; de PDF wordt met `pdf-lib` opnieuw opgebouwd uit de pagina's zodat annotaties, paginaacties en metadata van de klant eruit zijn; de controle draait in een werkthread met geheugen- en tijdslimiet, `order-slips-worker.js`), `createOrderSlips` (`save`/`read`/`readMany`, versleuteld met `vault.sealBytes`, AAD `<tenant>:pakbon:<bestelling>`) en `assemblePdf` (zet eigen pagina's en pakbonnen van klanten in de volgorde van de bestellingen, met een etiket met het bestelnummer op de eerste pagina van de klantpakbon). Nieuwe afhankelijkheid `pdf-lib` (pure JavaScript). Afrekenen: velden `dropshipping=ja` en `dropshipProofEmail` (`dropshippingOf` in web-orders.js; niet bij ophalen), bewaard in `data.dropshipping` {proofEmail, slip}. Klantroutes: `POST /bestelling/:id/pakbon` (PDF als inhoud, `application/pdf`, alleen de eigenaar, alleen zolang de bestelling nieuw is, 30 per uur per bezoeker, `Sec-Fetch-Site`-controle, audit `webshop_pakbon_geupload`) en `GET /bestelling/:id/pakbon.pdf`; script `pakbon.js`. `pickable` eist bij dropshipping de geüploade pakbon; `to-pick` geeft `waitingForSlip` en `dropshipping` per bestelling; `pdfFor` is async en voegt de pakbonnen samen. Verzendmail: `proofEmail` krijgt een eigen, vast bericht (alleen bestelnummer en volgcode, nooit tekst van de klant). Vervangen van de pakbon kan niet meer zodra de pakbon is afgedrukt of de bestelling niet meer nieuw is. De streams van de PDF worden begrensd uitgepakt (40 MB per stream, 80 MB totaal) tegen decompressiebommen. Het afleverbewijs zelf (DPD) volgt met de DPD-koppeling.

## 1.12.8

- `sanitizeBusinessProfile(input, { kvkRequired })`: de klantenmodule (`POST|PATCH /api/customers`) vraagt geen KvK-nummer meer; een ingevuld nummer moet nog steeds uit 8 cijfers bestaan. De webshopregistratie en Beheer > Gebruikers houden het KvK-nummer verplicht.
- Klantadres vrij te typen als het btw-nummer (uit het verzoek, anders van de klant) een geldig nummer van een ander land is en VIES het geldig noemt (`checkForeignVat`, max. 20 nieuwe vragen per minuut per gebruiker). Onbereikbaar, ongeldig of een Nederlandse postcode: de PDOK-controle blijft gelden.
- Klantenscherm zet het adresveld op vrij typen bij een buitenlands btw-nummer.

## 1.12.7

- `store.updateAccount`: het adres wordt getrimd en in kleine letters bewaard; een contact-e-mailadres dat al bij een ander actief account hoort geeft 409 (`field: email`, hoofdletters en spaties genegeerd); `disabled: false` wordt geweigerd als het adres van het account intussen bij een ander actief account staat.
- `store.createCustomer`: de controle op een dubbel adres staat nu ook binnen de transactie (vangnet).
- Bestaande controles blijven: Mijn profiel, registratie in de webshop (blijft de duidelijke melding geven, begrensd door de registratielimiet), nieuwe klant en klantkaart. Tests: `duplicate-email.test.js`.

## 1.12.6

- Migratie 68: tabel `price_proposal_rejections` (één afwijzing per artikel: inkoopprijs + voorgestelde prijs), in SQLite en PostgreSQL.
- `artikelen/price-factor.js`: het voorbeeld is nu de lijst met prijsvoorstellen (`rejected`, `changedCount` = open, `rejectedCount`); `POST /api/stock/price-factors/reject` en `/reopen` (recht `beheer`, audit `prijsvoorstel_afgewezen`/`prijsvoorstel_heropend`); afwijzen en goedkeuren controleren de voorgestelde prijs opnieuw (verouderd = overgeslagen); doorvoeren wist de afwijzing.
- `stock.update`: een gewijzigde inkoopprijs rekent de verkoopprijs niet meer meteen; alleen een wijziging van modus of eigen factor doet dat. Artikelen met een vaste prijs krijgen geen voorstel.
- Tabblad Prijsfactor: knoppen Goedkeuren en Afwijzen per regel en voor de selectie, Heropenen bij afgewezen voorstellen.

## 1.12.5

Nieuw `webshop/packing-slips.js`: `packingSlipsPdf` (eigen PDF-schrijver, één pakbon per bestelling, regels gesorteerd op `stock_items.location`, verpakkingsregels met omrekening naar basiseenheden, opmerking van de klant, Nederlands of Engels volgens `data.language` via `DocText` `packing.*`), `createPackingSlips` (`toPick`, `pdfFor`) en `registerPackingSlipRoutes`: `GET /api/admin/web-orders/to-pick`, `POST /api/admin/web-orders/:id/packing-slip`, `POST /api/admin/web-orders/packing-slips { ids }` (hoogstens 50, geannuleerde bestellingen overgeslagen). Het afdrukken wordt in één transactie vastgelegd (`markPackingSlipsPrinted`) en staat in `data.packingSlip` {printedAt, count}. `web-orders.js`: `listToPick` (status nieuw, online alleen betaald), `getMany` (één query) en `pickable`. Het afleveradres is `data.address` (nooit het factuuradres). Frontend: tabblad *Te picken* (`te-picken.js`) en knop *Pakbon* in `bestellingen.js`. Migratie 67: index `web_orders_status` (tenant_id, status, created_at); `to-pick` geeft `truncated` bij meer dan 200 klare bestellingen.

## 1.12.4

- MCP: de serverinstructies bevatten een terugvraagregel. `zoek_klant` en `zoek_artikelen` geven `keuzeNodig` + `vraag` bij meer dan één of geen treffer (een exacte artikelcode of één volledige treffer niet; een gedeeltelijke treffer wel).
- `maak_concept_offerte` maakt niets aan zolang er open punten zijn (klant ontbreekt, onbekende artikelcode, variant niet gekozen, geen prijs, afwijkende genoemde prijs) en geeft `status: 'terugvragen'` met `vragen`; met `ookMetOpenPunten: true` gaat hij toch door (de notities blijven zoals voorheen). Geen extra gegevens en geen nieuwe query: alleen de bestaande, per omgeving gefilterde zoekresultaten.
- Elicitation is niet gebruikt: de server is stateless (geen stroom naar de app), dus terugvragen loopt via het toolresultaat.

## 1.12.3

Webshop `storefront.css`: `.nav-bar` wikkelt niet meer (`flex-wrap: nowrap`, items `white-space: nowrap`), en onder 1180 px en 980 px worden padding, lettergrootte en de minimumbreedte van *Product zoeken* kleiner. Onder 800 px blijft het mobiele menu.

## 1.12.2

- Nieuw `verkoop/quote-orders.js`: `POST /api/quotes/:id/convert` (recht `offertes` én `beheer`) maakt in één transactie een `web_orders`-bestelling (`createFromQuote` in web-orders.js) en koppelt hem aan de offerte met `quotes.order_id`/`converted_at` (migratie 66, unieke index per organisatie); twee gelijktijdige verzoeken geven één bestelling (409 `already_converted`).
- Prijzen en voorwaarden komen uit de offerte, niet uit de webshop. Regels met een bekende artikelcode (ook `CODE@VERPAKKING`) reserveren voorraad, ook bij een tekort (het antwoord geeft `shortages`); vrije regels (arbeid, tekst) niet. De korting wordt een negatieve regel per btw-tarief, `order.totals` is exact het offertetotaal. Btw verlegd, klantgroep, `paymentDays` en `language` staan op de bestelling.
- Afleveradres: `data.delivery` van de offerte wordt `address` (aflevering) met `billingAddress` = het adres van de klant en `deliverySame` (zoals bij de webshop sinds #199). De interne notitie van de offerte en de notities per regel gaan nooit mee.
- Een omgezette offerte is vergrendeld (PUT geeft 409 `locked`); `quote.order` ({ id, number, convertedAt }) staat alleen in de medewerkersweergave, nooit in de klantweergave. De status in de database blijft `akkoord` (weergave *Omgezet*), dus werkorders en het portaal blijven werken.
- `fromWebOrder` neemt van een bestelling uit een offerte de betaaltermijn en documenttaal over en verwijst in de referentie naar de offerte. Webshopbestellingen zijn ongewijzigd.
- Bestellingen in Beheer tonen de offerte, `?id=` opent direct een bestelling.

## 1.12.1

- Migratie 65: `stock_items.price_mode` (`vast`|`factor`) en `price_factor` (eigen factor, leeg = erven), index `(tenant_id, price_mode)`; in `MIGRATIONS` en `PG_MIGRATIONS`.
- Instelling `priceFactors` (`internal`, `{ defaultFactor, rounding: { mode, direction }, categories, suppliers }`), alleen via `GET|PUT /api/stock/price-factors` (lezen recht `voorraad`, opslaan recht `beheer`; categorieën gecontroleerd tegen het webshopmenu, leveranciers tegen de eigen omgeving).
- `artikelen/price-factor.js`: `roundPrice` (rekent in hele centen), `resolveFactor` (artikel > voorkeursleverancier > diepste categorie met factor > standaard), `marginPct`, `createPriceFactorStore` (voorbeeld in één query per omgeving, geen N+1) en de routes.
- `POST /api/stock/price-factors/apply` (recht `beheer`): rekent opnieuw en voert alleen de artikelen door waarvan de nieuwe prijs nog gelijk is aan het voorbeeld; de rest wordt overgeslagen. `stock.setSalePrices` zet `shop_dirty` voor gekoppelde webshopproducten en start de sync. Audit `prijsfactor_gewijzigd` en `prijsfactor_doorgevoerd`.
- Opslaan van een artikel in de modus factor rekent de prijs meteen als modus, eigen factor of inkoopprijs veranderen; een andere naam of locatie laat de prijs staan. Een nieuwe inkoopprijs via een ontvangst wijzigt de verkoopprijs niet vanzelf: het artikel staat dan als afwijkend in het voorbeeld.
- Artikel-API: `priceMode`, `priceFactor` en `margin` (% van de verkoopprijs). Testdata: standaardfactor en vijf artikelen in de modus factor.

## 1.12.0

Afleveradres naast factuuradres, zonder migratie (JSON in `web_orders.data` en `quotes.data`).
- Webshop: `data.address` blijft het afleveradres, nieuw `data.billingAddress` (factuuradres, met `country`) en `data.deliverySame`. Formuliervelden `deliveryStreet|Postcode|City|AddressManual`, `billingCountry`; `deliveryForm=1` maakt een niet-aangevinkt vakje (`deliverySame`) herkenbaar, zonder dat veld geldt "gelijk" (oudere aanroepen). `deliverySameOf` in web-orders.js. Beide Nederlandse adressen lopen via PDOK (`resolveParts`), afwijkend adres kan met "zelf invullen" (`deliveryUnverified`).
- `fromWebOrder`: factuuradres op de factuur, afwijkend afleveradres in de opmerkingen. Bevestigingsmail, bestelpagina en Beheer > Webshopbestellingen (ook Excel) tonen beide adressen.
- Offerte: `data.delivery` {same, address} (`QuoteCore.sanitize`), editor, document (NL/EN, `quote.deliveryTo`), Excel, en PDOK-controle op het afleveradres (`deliveryToVerify`). Werkorders/bestellingen uit een offerte gebruiken het veld later (volgende stap).

## 1.11.9

Kortingen per productcategorie voor zakelijke klanten en twee restpunten van de verpakkingen. Geen migratie.

- **Instelling** `categoryDiscounts` { rules: [{ categorySlug, discountPct }] } (`webshop/category-discounts.js`, `internal`: alleen via de beheerroute), één regel per categorie van het webshopmenu, 0,01 tot 90%. `GET|PUT /api/admin/category-discounts` (recht `beheer`, audit `categoriekortingen_gewijzigd`); de server controleert elke categorie tegen het gepubliceerde menu. Scherm: Beheer > Webshop > Zakelijke kortingen (`beheer/kortingen.js`).
- **Rangorde**: de diepste categorie met een korting wint (`resolverFor`). Een artikel met een eigen zakelijke prijs en een verpakking met een eigen prijs houden die prijs; een verpakking zonder prijs (factor × stukprijs) krijgt de korting (bij een groothandelsklant de hoogste van klant- en categoriekorting, zonder staffel). Bij een groothandelsklant telt de hoogste van staffel-, klant- en categoriekorting (`wholesalePrice(…, categoryDiscount)`, bron `categorie`), nooit opgeteld. Particulieren krijgen nooit een categoriekorting.
- **Catalogus** (`buildCatalog`): `priceBusiness` is de prijs na korting, `priceBusinessList` die ervoor, `categoryDiscountPct` de korting en `discountByCode` de kortingen per artikelcode; de catalogus onthoudt de kortingen bij zijn cache. Varianten volgen de categorie van hun hoofdartikel.
- **Winkelwagen en bestelling** (`priceCart`): krijgt de kortingen per artikelcode uit de catalogus (alleen als de organisatie kortingen heeft); de regel meldt `listExcl`, `discountPct` en `discountSource: 'categorie'`. Bestelling, factuur en rapportage gebruiken de kortingsprijs. Offertes gebruiken geen zakelijke prijzen en blijven ongewijzigd.
- **Testdata**: de testomgeving krijgt twee categoriekortingen.
- **Verpakkingen, restpunten**: de rapportageregel van een artikel dat als verpakking is verkocht noemt het artikel zelf (`itemName` op de orderregel); extra test voor factuur en marge met pallet en stuks.
- Tests: `category-discounts.test.js`.

## 1.11.8

Versienummer, changelog en releasenotes worden niet meer per PR aangepast, zodat PR's elkaar daar niet meer in de weg zitten. Geen migratie.

- **Fragment per PR**: `changes/<naam>.md` met titel, punten voor Nieuws (met rechten) en een changelogtekst (zie `changes/README.md`).
- **Na de merge** (`release.yml`, job *Versie en notes*): `tools/release-notes.js` geeft elk fragment het volgende versienummer (patch + 1, na x.y.9 de volgende minor; `bump: minor` kan), werkt `package.json`, `CHANGELOG.md` en `releases.js` bij, verwijdert de fragmenten en commit naar master met `[skip ci]`. Daarna testen en bouwen van het image zoals voorheen. Gelijktijdige merges: de runs wachten op elkaar (`concurrency`) en een mislukte push wordt opnieuw geprobeerd op de nieuwste master.
- **Controle in PR's** (`version.yml`, check `version-must-increase`): faalt als een PR het versienummer, `CHANGELOG.md` of `releases.js` zelf wijzigt of als een fragment ontbreekt (uitzondering: label `geen-releasenotes`).
- Tests: `release-notes.test.js`.

## 1.11.7

Fix: Beheer > Webshop > Webshop-inhoud gaf *Kan de webshop-inhoud niet laden: Cannot read properties of undefined (reading 'items')*. Een opgeslagen versie van de startpagina zonder een van de blokken (banners, kolommen, voordelen of merken) werd ongewijzigd naar het scherm gestuurd, dat `site.<blok>.items` verwacht. `view()` in `webshop/shop-content.js` loopt concept en gepubliceerde versie nu door `normalizeSite` (ontbrekende blokken = de standaard, zoals de shop zelf al deed). Regressietest in `shop-content.test.js`. Geen migratie.

## 1.11.6

Inkoop als eigen kopje in de zijbalk. Geen migratie.

- **Zijbalk**: nieuwe groep *Inkoop* (`navGroup: 'inkoop'`) met Bestelvoorstel, Inkooporders, Leveranciers en Mutaties. Het zijn tabbladen van Artikelen: de modules wijzen met een #-adres (`artikelen/#orders`) naar het tabblad; `currentId` in `shared/sidebar.js` markeert het open tabblad (de module zonder #-adres is de terugval) en tekent opnieuw bij `hashchange` en `AquatechNav.refresh()` (aangeroepen door `showTab`).
- `partOf: 'voorraad'` in `modules.js`: de vier regels volgen de module Artikelen (uit = ook weg) en staan niet apart in Beheer > Modules. Voor rollen zonder zijbalk zijn het extra tegels.
- **Bestelvoorstel** is nu een tabblad op het scherm (per leverancier, met onderweg en bedrag) met knoppen *Concept-orders maken* (stond bij Inkooporders) en *Excel-export* (stond in het Voorraad-overzicht).
- Met de zijbalk zijn de tabbladen Mutaties, Bestelvoorstel, Leveranciers en Inkooporders in Artikelen verborgen (`data-purchasing`); zonder zijbalk blijven ze.
- Test: de href-controle in `server.test.js` staat een #-adres toe; nieuwe tests voor de groep en de markering.

## 1.11.5

Verpakkingseenheden per artikel, deel B: winkelwagen en bestelling (punt 1). Geen migratie.

- **Winkelwagen**: een verpakking staat in de wagen als `CODE@PAL` (cookie en formulieren ongewijzigd). `priceCart` zoekt de verpakking op (één query voor de hele wagen), rekent de eigen prijs (zakelijk: zakelijke prijs; leeg = factor × stukprijs), toont de regel als "Klinker – Pallet (144 st)" met eenheid *Pallet* en laat een verpakking die uit staat of voor deze klantcategorie verborgen is (`visibleFor`) als "niet meer te koop" zien. Groothandelsvoorwaarden gelden alleen voor de basiseenheid.
- **Beschikbaarheid** = hele verpakkingen (`floor(voorraad / factor)`); staan stuks en een pallet van hetzelfde artikel samen in de wagen, dan moet de voorraad voor alles samen genoeg zijn.
- **Bestelling**: de orderregel houdt aantal verpakkingen en prijs per verpakking (`stockPer` = factor, `baseCode`); reserveren, controleren en afboeken gaan in de basiseenheid, per artikel samengevoegd (`stockLinesOf`). Retour: terugboeken in de basiseenheid; margerapportage telt de basiseenheid; de rapportage voegt regels van hetzelfde artikel samen (één afboeking, kosten één keer); de factuurregel krijgt aantal en prijs per verpakking en de omzetgroep van het artikel. Nog niet: keuze van een verpakking op de productpagina (volgt met de kaartenaanpassing van punt 33).

## 1.11.4

Leveranciersdocument inlezen en direct inboeken (punt 17 van bundel F, deel 4). Migratie 64.

- **Inlezen** (`POST /api/purchase-orders/read`, `artikelen/order-read-route.js`, `order-reader.js`, recht `voorraad`): een PDF of foto (JPEG, PNG, WebP, max. 8 MB) van een offerte, orderbevestiging, pakbon of factuur gaat naar de AI van de omgeving (eigen sleutel, `aiEnabled`, dagmaximum `aiDailyLimit`, uurlimiet per bezoeker) en komt terug als leverancier, documentnummer, datum en regels. De route schrijft niets. Verbruik staat in Beheer > AI-kosten onder `inkoop_inlezen`.
- **Koppelen** (`order-matching.js`, zuivere functies): leverancier op naam; regels op artikelnummer van de leverancier, artikelcode, exacte omschrijving en daarna gelijkenis (alleen een voorstel).
- **Inboeken**: `POST /api/purchase-orders` met `receiveNow: true` maakt de order en boekt alles meteen in (alles of niets, via `receiveRows`). Veld `supplierReference` (migratie 64, referentie van de leverancier) en per regel `supplierSku`; met `rememberSkus: true` worden de artikelnummers bij de artikelen onthouden (`suppliers.rememberSku`).
- `translateApiError` uit `plan-analyzer.js` wordt hergebruikt voor de foutmeldingen van de AI-dienst.
- Scherm: knop Inlezen uit document in Inkooporders; gekoppelde regels staan op de order, de rest is te koppelen of weg te laten; knoppen Bewaren (concept) en Bewaren en inboeken.
- Tests: `order-reading.test.js` en `purchase-orders.test.js`.

## 1.11.3

Fix: het formulier *AI-koppeling (Claude en ChatGPT)* stond in Beheer onder *Artikelen: etiketten*. Het formulier stond niet in de lijst `SETTINGS_FORMS` van `beheer/indeling.js`, dus het werd bij elke sectie van Instellingen getoond. Het heeft nu een eigen sectie *AI-koppeling (MCP)* onder Koppelingen; bij Etiketten staan alleen nog de etiketsjablonen. Geen migratie.

## 1.11.2

Verpakkingseenheden per artikel (punt 1, deel A: opslag en artikelscherm; de winkel volgt in deel B). Migratie 63: tabel `item_packagings`.

- **Verpakkingen** (`artikelen/packagings.js`, recht `voorraad`): naast de basiseenheid kan een artikel in een doos of pallet worden verkocht. Een verpakking heeft een korte code (bijvoorbeeld `PAL`, uniek per artikel), een naam, het aantal basiseenheden (`factor`, heel getal vanaf 2), een eigen prijs en zakelijke prijs (excl. btw; leeg = aantal × de prijs van het artikel), een eigen EAN en een doelgroep (*iedereen*, *zakelijk*, *groothandel*; `visibleFor`). De voorraad blijft in de basiseenheid. Hoogstens tien per artikel.
- `GET|PUT /api/stock/items/:id/packagings` (de lijst wordt in zijn geheel vervangen, alles of niets). De EAN is uniek binnen de organisatie over artikelen én verpakkingen heen (409 met de artikelcode); een hoofdartikel heeft geen verpakkingen (ze verdwijnen zodra een artikel een hoofdartikel wordt of wordt verwijderd). Audit `artikel_verpakkingen_gewijzigd`.
- Artikel openen → blok *Verpakkingen*.
- Testdata: Straatzand heeft een pallet (zakelijk) en een duo-pak.

## 1.11.1

Etiketten met streepjescode (item 20). Migratie 62: kolom `stock_items.ean` met unieke index `(tenant_id, ean)` (alleen gevuld).

- **EAN per artikel**: veld *EAN* in het artikelformulier (nieuw en bewerken). De server maakt de invoer schoon (spaties en streepjes eruit, UPC-A met 12 cijfers wordt EAN-13), accepteert alleen 8 of 13 cijfers met een kloppend controlecijfer en weigert een EAN die al bij een ander artikel van de organisatie hoort (409, met de artikelcode). Niet op een hoofdartikel met varianten (die hebben elk een eigen EAN).
- **Streepjescodes** in `frontend/shared/barcode.js` (UMD, zonder afhankelijkheden): EAN-13, EAN-8 en Code 128 (set B, en set C voor reeksen cijfers). De uitkomsten zijn nagekeken met een scanner-decoder en staan als vaste waarden in de test.
- **Etiketten-PDF** (`artikelen/labels.js`): `POST /api/stock/labels` {template, items:[{id, qty}]} maakt een PDF met één etiket per pagina op precies het formaat van het sjabloon, zodat een labelprinter (Zebra) via het gewone afdrukvenster print (geen ZPL). Op het etiket: omschrijving, artikelcode, prijs (incl. of excl. btw) en de streepjescode: de EAN, zonder EAN de artikelcode als Code 128 (of per sjabloon *alleen EAN* / *altijd de artikelcode*). Strepen nooit smaller dan 0,19 mm; past de code niet, dan een duidelijke melding. Recht `voorraad`, hoogstens 500 etiketten en 200 artikelen per keer, 120 PDF's per uur per gebruiker, audit `etiketten_afgedrukt`.
- **Sjablonen** in Beheer → Instellingen → *Artikelen: etiketten* (instelling `labelTemplates`, per omgeving, hoogstens tien): naam, breedte en hoogte (15-150 mm), soort streepjescode, welke gegevens erop staan en het standaardsjabloon. Standaard: Zebra 57 × 32 mm en 102 × 51 mm. `GET /api/stock/label-templates` (recht `voorraad`).
- Artikel openen → blok *Etiketten*: sjabloon en aantal kiezen, met een voorbeeld van de streepjescode; de PDF opent in een nieuw tabblad.
- `createPdf` (verkoop/pdf.js) kent nu een eigen paginaformaat (`pageSize`).
- Testdata: het artikel Straatzand heeft een EAN.

## 1.11.0

Inkooporders (punt 17 van bundel F, deel 3). Migratie 61.

- **Inkooporders** (tabellen `purchase_orders` en `purchase_order_lines`, `artikelen/purchase-orders.js`, recht `voorraad`): een bestelling bij één leverancier met regels (momentopname van code, naam, eenheid, artikelnummer van de leverancier, aantal, inkoopprijs). Nummer `IO<jaar>-0001` per omgeving. Status concept, besteld, deels ontvangen, ontvangen, geannuleerd; alleen een concept is te wijzigen of weg te gooien, een bestelde order zonder ontvangst is te annuleren, een deels ontvangen order is af te sluiten (wat nog niet is geleverd vervalt). De prijs komt uit de koppeling van de leverancier, anders uit het artikel; een eigen prijs gaat voor.
- **Ontvangen** boekt per regel de voorraad bij via `stock.book` (soort ontvangst, bron `inkoop:<nummer>`) met de inkoopprijs van de regel, dus de FIFO-lagen volgen. Alles of niets: eerst wordt alles gecontroleerd, dan geboekt. Meer ontvangen dan besteld mag.
- **Onderweg** (`incomingByItem`): wat nog niet is ontvangen van orders in concept, besteld of deels ontvangen telt mee in het bestelvoorstel (`incoming` per regel), zodat niets dubbel wordt besteld. `POST /api/purchase-orders/from-proposal` maakt per voorkeursleverancier een concept-order uit het bestelvoorstel; een tweede klik maakt niets dubbel.
- Routes: `GET|POST /api/purchase-orders`, `GET|PUT|DELETE /api/purchase-orders/:id`, `POST .../place|receive|close|cancel`, `GET /api/purchase-orders/incoming`. Een leverancier of artikel op een order wordt bij verwijderen gearchiveerd.
- Scherm: tabblad Inkooporders in Artikelen (lijst met statusfilter, order maken en wijzigen, bestellen, ontvangst boeken, Excel voor de leverancier, Excel van de lijst met een overzicht per leverancier, order uit het bestelvoorstel).
- Testdata: drie orders (concept, besteld, deels ontvangen). Tests: `purchase-orders.test.js` en queries (vast aantal queries voor leveranciers en orders).

## 1.10.9

Bestelvoorstel per leverancier (punt 17 van bundel F, deel 2). Geen migratie.

- `stock.reorderProposal` gebruikt de voorkeursleverancier van het artikel: de te bestellen hoeveelheid wordt naar boven afgerond op de bestelhoeveelheid, de eigen inkoopprijs van de leverancier gaat voor die van het artikel, en elke regel krijgt leverancier en artikelnummer. Het antwoord heeft ook `suppliers` (aantal regels en bedrag per leverancier, zonder leverancier onderaan). Een gearchiveerde leverancier telt niet mee.
- Excel van het bestelvoorstel: kolommen Leverancier en Art.nr. leverancier, regels gegroepeerd per leverancier en een tabblad Per leverancier.
- Tests: `suppliers.test.js` (bestelvoorstel met bestelhoeveelheid, eigen prijs, archiveren) en `stock.test.js`.

## 1.10.8

Leveranciers (punt 17 van bundel F, deel 1). Migratie 59.

- **Leveranciers** (tabel `suppliers`, naam uniek per organisatie zonder hoofdletters, contactgegevens, archiveren) in Artikelen > Leveranciers (`/api/suppliers`, recht `voorraad`). Een leverancier die artikelen levert wordt bij verwijderen gearchiveerd, anders echt verwijderd.
- **Leveranciers per artikel** (tabel `item_suppliers`): artikelnummer van de leverancier, eigen inkoopprijs (leeg = die van het artikel), bestelhoeveelheid (bestellen in veelvouden) en één voorkeursleverancier (`GET|PUT /api/stock/items/:id/suppliers`). Een hoofdartikel heeft geen eigen leverancier; de koppelingen verdwijnen met het artikel.
- Testdata: twee leveranciers met koppelingen aan de testartikelen.
- Tests: `suppliers.test.js` (invoer, routes, archiveren, hoofdartikel, rechten, andere organisatie).
- Vervolg: bestelvoorstel per leverancier, inkooporders met PDF-inlezen en inboeken.

## 1.10.7

AI-koppeling: leesfuncties voor de medewerker (item 31). Geen migratie.

- Nieuwe tools: `klant_details` (klantgroep, groothandelskorting, betaaltermijn met bron, documenttaal, contact; openstaand bedrag alleen met recht `facturen`, recente offertes en werkorders alleen met dat recht), `prijs_voor_klant` (offerteprijs en webshopprijs voor de klant via `priceCart`: zakelijke prijs, staffel- en groothandelskorting, plus beschikbare voorraad), `status_opvragen` (offerte, werkorder, factuur of webshopbestelling op nummer; per soort het recht van de module) en `openstaande_debiteuren` (definitieve, onbetaalde facturen per klant, met bedrag over de vervaldatum; max. 60× per uur per gebruiker).
- Limieten: `klant_details`, `prijs_voor_klant` en `status_opvragen` samen 300 per uur per gebruiker (over al zijn koppelingen), `openstaande_debiteuren` 60 per uur.
- Nieuwe toestemmingen `status.lezen` en `facturen.lezen`; een tool kan nu meer toestemmingen tegelijk vragen (`prijs_voor_klant`: artikelen én klanten lezen). Bestaande koppelingen krijgen de nieuwe toestemmingen pas na opnieuw koppelen.
- Opvragingen in `mcp/mcp-lookups.js`: alleen de nodige kolommen, altijd met `tenant_id`, op de unieke index `(tenant_id, number)`. Openstaande debiteuren telt de database per debiteur op (`GROUP BY`, altijd alle facturen); alleen van de getoonde debiteuren komen de facturen mee. Het openstaande bedrag op de klantkaart telt de database ook volledig op. Werkorders bij een offertestatus alleen met recht `werkorders`. Per debiteur komen hoogstens tien facturen mee (`ROW_NUMBER`, `facturenGetoond`); totalen en aantallen gelden altijd voor alle debiteuren, ook met `alleenTeLaat`.
- Test: een medewerker die klant wordt terwijl het toestemmingsscherm openstaat, kan daarna niet meer toestaan (403).
- Handleiding in Beheer en Mijn profiel met voorbeeldvragen; DOCS.md noemt de nieuwe tools en de groene status *Markeer als gecontroleerd*.

## 1.10.6

Kortingsregel op offerte en factuur (punt 14 van bundel A). Geen migratie: de velden staan in de offerte- en factuurgegevens.

- **Korting op het geheel** kan nu een percentage of een vast bedrag (excl. btw) zijn, met een bijschrift (max. 120 tekens) dat op het document naast het kortingsbedrag staat (`discountType`, `discountPct`, `discountAmount`, `discountNote`). Een vast bedrag wordt nooit hoger dan het subtotaal en wordt naar rato over de btw-tarieven verdeeld, net als een percentage.
- Offerte-editor en factuurscherm: keuze *percentage* of *vast bedrag* met het bijbehorende veld en het bijschrift. Het bijschrift staat op de offerte (document, klantpagina, Excel), de factuur (scherm, pdf) en in de nacalculatie.
- De factuur uit een werkorder neemt de korting van de offerte over; een creditfactuur draait het bedrag mee (negatief). Visma krijgt de korting per regel als fractie van het subtotaal.
- Nacalculatie: een vast bedrag geldt in zijn geheel (begroot en werkelijk), een percentage schaalt met het werkelijke subtotaal.
- Tests: `discount-line.test.js` (kern, afkappen, opschonen, creditfactuur, overname, nacalculatie, Visma, API en klantpagina).

## 1.10.5

Concept-offerte: duidelijker controleren van regels waar de AI over twijfelt. Geen migratie.

- De knop bij een twijfelnotitie heet nu *✓ Markeer als gecontroleerd* en ziet eruit als een echte knop (groene rand). Na het klikken blijft de notitie staan met een groene status *✓ Gecontroleerd* en een knop *Ongedaan maken*; een melding bevestigt de actie. Voorheen verdween de notitie zonder spoor.
- Regel krijgt `noteChecked` (`QuoteCore.sanitizeLine`, alleen met een notitie). `forCustomer` laat `note` en `noteChecked` weg: de klant ziet geen van beide.
- Op een smal scherm staat de knop onder de notitie.

## 1.10.4

Interne notitie per offerte (punt 9 van bundel A). Geen migratie: de notitie staat in de offertegegevens (`data.internalNote`, maximaal 2000 tekens).

- **Offerte**: blok *Interne notitie* onder de voorwaarden. De notitie staat nooit op het document, de pdf/afdruk, de Excel, de mail of de openbare link en ontbreekt in alles wat de klant van de offerte ziet (`forCustomer` in quotes.js haalt hem weg, ook in het portaal).
- **Werkorder**: bij *Werkorder maken* wordt de notitie overgenomen in `data.internalNote` (blok *Interne notitie* in de werkorder, aanpasbaar, alleen voor medewerkers). De klant ziet hem niet in het portaal en hij gaat niet mee bij uitbesteden (`handoverOf` neemt alleen genoemde velden over).
- Een kopie van een offerte neemt de notitie mee; een factuur krijgt hem niet.
- Het akkoordbewijs (`acceptance.contentHash`) wordt berekend over de gegevens zonder interne notities (offerte en regels), zodat de interne notities er niet in doorwerken (`withoutInternalNotes` in quotes.js, gedeeld met `forCustomer`). De hash blijft een hash van de volledige offerte, ook van regelprijzen die de klant bij de opmaak *totaal per onderdeel* niet ziet.
- Tests: `internal-note.test.js` (kern, opslaan en lezen, portaal, openbare link, werkorder, klantportaal-werkorder).

## 1.10.3

AI-koppeling: handleiding en extra rechtentest (vervolg op punt 28). Geen migratie.

- **Handleiding** bij Beheer > Instellingen > AI-koppeling en in Mijn profiel: stap voor stap koppelen in Claude (Connectors) en ChatGPT (ontwikkelaarsmodus, connector met OAuth), met een voorbeeldzin. Knop *Kopiëren* bij het adres in Beheer; het adres komt van de server (het webadres uit Beheer als dat is ingevuld).
- **Alleen intern**: een klant (rol van het soort klant of gast) kan niet koppelen, ziet het blok in Mijn profiel niet (`/api/account/connections` geeft 403 `internal_only`) en een toestemming van een account dat klant wordt vervalt bij het eerste verzoek.
- Test: een rolwijziging beperkt een al gekoppelde app direct tot wat de gebruiker in de app mag (planner: alleen artikelen zoeken). Wordt het account klant, dan werkt geen enkele koppeling meer: een koppeling die dan wordt gebruikt, wordt direct ingetrokken, en oude koppelingen kan hij zelf intrekken. Na terugzetten naar installateur moet hij de ingetrokken koppelingen opnieuw maken.
- **Intrekken als klant**: een account dat klant is geworden kan een eigen oude koppeling nog intrekken (`DELETE /api/account/connections/:id`); de lijst blijft verborgen.
- Test: de controle op een vervalste CSRF-code in het toestemmingsscherm veranderde soms niets (als de code al met een x begon) en faalde daardoor af en toe; nu wijzigt hij altijd een teken.

## 1.10.2

Documenttaal per klant (punt 13 van bundel A): offertes, facturen en de mails daarover in het Nederlands of het Engels. Migratie 58 (`users.document_language`, standaard `nl`).

- **Klantkaart**: veld *Documenttaal* (Nederlands of English), ook bij `POST`/`PATCH /api/customers` (recht `klanten`, audit `documenttaal`). `GET /api/quote-customers` geeft `documentLanguage` mee.
- **Offerte**: `data.language` (`nl`|`en`, `QuoteCore.sanitize`), keuzelijst *Documenttaal* in de editor; een klantkeuze vult de taal van de klant in. Afdruk/PDF, klantweergave en de openbare offertepagina (statusbalk, akkoordformulier, datums en bedragen in de landnotatie) staan in die taal, evenals het conceptbericht bij het versturen en de bevestigingsmail na het akkoord. De mails aan het bedrijf zelf blijven Nederlands.
- **Factuur**: `data.language` komt van de offerte (en blijft bij een creditfactuur); de factuur-PDF (tabelkoppen, totalen, datums, bedragen, paginanummers, bestandsnaam) en het mailconcept staan in die taal. Bij een Engels document gebruikt de betaaltekst de Engelse standaardtekst en het mailconcept de Engelse standaardtekst (de ingestelde teksten in Facturen > Instellingen zijn Nederlands).
- Vertaalteksten staan in `shared/doc-text.js` (`DocText`, gedeeld door browser en server; test bewaakt dat beide talen dezelfde sleutels en invulvelden hebben).
- Bewust niet: webshopfacturen en facturen zonder offerte blijven Nederlands; het schermbeheer (editor, lijsten) blijft Nederlands.
- Tests: `document-language.test.js` (vertaaltabel, weergave, akkoord, klantkaart met rechten en organisaties, factuur-PDF en -mail).

## 1.10.1

AI-koppeling: een concept-offerte maken vanuit Claude of ChatGPT (punt 28). Migratie 57 (`oauth_grants`).

- **MCP-server** op `POST /app/mcp` (Model Context Protocol, Streamable HTTP zonder sessies, JSON-antwoorden; protocolversies 2024-11-05 t/m 2025-11-25). Tools: `zoek_klant`, `maak_klant` (particulier, adres via PDOK), `zoek_artikelen` (prijzen uit AquaTech) en `maak_concept_offerte`. De AI kan alleen een **concept** maken: versturen, accorderen of wijzigen kan niet. Twijfel bij een artikel of aantal, een onbekende code, een afwijkende genoemde prijs of een ontbrekende verkoopprijs geeft een **notitie per regel** (`line.note`, nooit naar de klant), die de medewerker in de offerte-editor ziet en met *Gecontroleerd* wegklikt.
- **OAuth 2.1 per gebruiker** (`mcp/oauth-server.js`, `mcp/oauth-grants.js`): metadata volgens RFC 8414 en RFC 9728, dynamische registratie (RFC 7591, ondertekende client-id zonder tabel), PKCE S256 verplicht, alleen redirects naar claude.ai, claude.com, chatgpt.com, chat.openai.com of loopback. Toestemmingsscherm met de gevraagde rechten (`klanten.lezen`, `klanten.aanmaken`, `artikelen.lezen`, `offertes.concept`), begrensd tot de rechten van de rol. Codes, toegangs- en vernieuwingstokens alleen als SHA-256; toegangstoken 1 uur, vernieuwingstoken 30 dagen met rotatie en hergebruikdetectie, toestemming hoogstens 90 dagen, gebonden aan het wachtwoord (wijzigen = ingetrokken). Intrekken via RFC 7009 en in Mijn profiel. Issuer, resource en de offertelink komen uit het webadres in Beheer > Webshop > Betalen zodra dat is ingevuld, anders uit de (gecontroleerde) Host-kop.
- **Per omgeving aan/uit**: instelling `aiConnector` (Beheer > Instellingen > AI-koppeling, standaard uit). Elk verzoek werkt als de gebruiker in de omgeving van de toestemming, met de rechten van zijn rol op dat moment en RLS op de eigen organisatie.
- **Mijn profiel**: blok *AI-koppeling* met het adres om toe te voegen en de gekoppelde apps (laatst gebruikt, intrekken).
- Limieten: registratie 30 per uur, token 120 per 15 minuten (per bezoeker), MCP 120 per minuut per toestemming, klanten aanmaken 30 per uur, concept-offertes 30 per uur en 150 per dag. Audit `ai_koppeling_*` en `offerte_concept_via_ai`.
- Tests: `mcp.test.js` (ontdekking, registratie, volledige stroom, PKCE/redirect/eenmalige code, gelijktijdig inwisselen, rotatie, CSRF op het toestemmingsscherm, rechten, tenant-isolatie, intrekken, Origin/versie/batch).

## 1.10.0

Betaaltermijn per klant (punt 11 van bundel A). Migratie 56 (`users.payment_days`, leeg = standaard).

- **Klantkaart**: veld *Betaaltermijn (dagen)* bij de gegevens (0 tot 365, leeg = de standaard uit Facturen > Instellingen, die als hulptekst staat). Ook bij `POST /api/customers` en `PATCH /api/customers/:id` (recht `klanten`; audit `betaaltermijn`). `GET /api/customers/:id` geeft `defaultPaymentDays` mee.
- **Offerte**: veld *Betaaltermijn (dagen)* naast datum en geldigheid; een klantkeuze vult de termijn van de klant in (of de standaard, via `GET /api/quote-customers`). De server vult de standaard in als het veld leeg is, zodat elke opgeslagen offerte een vaste termijn heeft. De termijn staat op de offerte (afdruk, klantweergave) en wordt bij het akkoord vastgelegd in het bewijs (`acceptance.paymentDays`, ook onderdeel van de inhoudshash); na het akkoord ligt hij vast.
- **Factuur**: een factuur uit een werkorder neemt de termijn van de offerte over (`data.paymentDays`) voor de vervaldatum en de tekst *binnen {dagen} dagen*; een gewijzigde factuurdatum rekent met dezelfde termijn door.
- Webshopfacturen en losse facturen houden de standaardtermijn.
- Tests: `payment-terms.test.js` (kern, klantkaart, klantkeuze en standaard, akkoord, factuur).

## 1.9.9

Offerte: nieuwe klant vanuit de offerte en btw verlegd naar een EU-klant (punt 12 van bundel A). Geen migratie.

- **Nieuwe klant** in de offerte-editor (knop onder het zoekveld, recht `klanten`): soort (Particulier/Zakelijk met KvK en btw), naam, e-mail, telefoon en adres via postcode en huisnummer. *Klant opslaan en kiezen* maakt de klant aan en koppelt hem meteen aan de offerte. Hergebruikt `POST /api/customers`; het adres staat als tekst, `AddressLookup.mirror` is nu gedeeld door de klantenpagina en de offerte.
- **Btw verlegd** (vinkje bij de klantgegevens): met een btw-nummer uit een ander EU-land gaat de hele offerte zonder btw (rijen, totaal, PDF/afdruk, Excel, klantweergave, lijst). De server controleert het nummer bij VIES en bewaart de uitkomst, het tijdstip, het consultatienummer en de naam als bewijs op de offerte; een nummer dat VIES ongeldig noemt wordt niet opgeslagen (409), een onbereikbaar VIES wordt als zodanig vastgelegd en dan blijft het gewone btw-tarief gelden: de btw wordt alleen verlegd (offerte, afdruk, Excel, factuur) zolang VIES het nummer geldig noemt. Bewijs uit de browser wordt altijd overschreven. Bij een volgende opslag met hetzelfde nummer wordt het bewaarde bewijs hergebruikt (geen nieuwe VIES-vraag per autosave; een onbereikbaar-uitkomst een minuut), een geaccordeerde of onbekende offerte vraagt niets aan VIES, en nieuwe VIES-vragen zijn beperkt tot 20 per minuut per gebruiker. Een adres met een Nederlandse postcode blijft altijd bij PDOK gecontroleerd.
- Het adres van de klant is vrij te typen (het ligt buiten PDOK) alleen als VIES het btw-nummer geldig noemt; bij een ongeldig, ontbrekend of onbereikbaar antwoord blijft de PDOK-controle gelden. Het btw-nummer van de gekozen klant wordt alvast ingevuld.
- Een factuur uit een werkorder met zo'n offerte krijgt 0% btw, het btw-nummer van de afnemer en de vermelding *BTW verlegd naar afnemer*.
- Beperking: een buitenlandse klant als klantrecord kan nog niet (KvK-nummer en PDOK-adres zijn verplicht); op de offerte zelf kan het wel.
- Tests: kern (totalen, opschonen), API met nagebootste VIES (geldig, ongeldig, NL, onbereikbaar, vals bewijs, adres), factuur uit offerte.

## 1.9.8

Offerte: klantkeuze bovenaan het klantblok met automatisch invullen (punt 4 van bundel A). Geen migratie.

- **Klantkeuze** in de offerte-editor: zoekveld *Klant uit de klantenlijst* (naam, bedrijf, e-mail, telefoon, adres) bovenaan het blok Klant. Een keuze koppelt de offerte aan het klantaccount én vult naam/bedrijf, T.a.v., adres, e-mail en telefoon in; *Ontkoppelen* haalt alleen de koppeling weg. Vervangt de keuzelijst *Klantaccount* onderaan.
- `GET /api/quote-customers?q=` zoekt nu op de server (hoogstens 20, alleen actieve klanten, met `companyName`, `email`, `phone`, `address`) in plaats van de hele klantenlijst mee te laden: werkt ook bij honderden klanten. `store.listCustomerPage` kreeg `activeOnly`. Toegang blijft recht `offertes`; de koppeling zelf wordt nog steeds tegen de lijst klanten van de organisatie gecontroleerd.
- Tests: zoeken, velden, begrenzing op 20 en uitgeschakelde klanten (`customers.test.js`, `quotes.test.js`).
- **Formulier Nieuwe klant en klantkaart opgeruimd**: het adres is nu gewone tekst (met een korte aanwijzing zolang er geen is) in plaats van een grijs invulveld; velden gegroepeerd (soort/naam/e-mail/telefoon, dan bedrijfsgegevens, dan postcode/huisnr./toev.), KvK en btw verdwijnen echt bij Particulier (`[hidden]` in `layout.css`), het postcodeblok loopt mee met het raster en de hulptekst is korter.

## 1.9.7

Klantenpagina (punt 5) en een opgeruimd formulier Gebruiker toevoegen (punt 25). Eerste PR van bundel A. Migratie 55: index op facturen per klant.

- **Module Klanten** (`frontend/klanten/`, recht `klanten`: standaard beheerder en installateur, daarmee ook aan eigen rollen te geven): lijst met zoeken (naam, bedrijf, e-mail, telefoon, adres, gebruikersnaam; meerdere woorden = en), filter (particulier, zakelijk, groothandel, open aanvraag), 50 per pagina en Excel-export. Een klant is een account met een rol van het soort klant (dezelfde accounts als webshop en portaal); `GET|POST /api/customers`, `GET|PATCH /api/customers/:id`, `POST /api/customers/:id/invite` in `verkoop/customers.js`.
- **Klant zonder inlog**: `store.createCustomer` maakt een account zonder wachtwoord (niemand kan erop inloggen); gebruikersnaam = het e-mailadres als dat past, anders `klant-<8 hex>`. Het adres (kolom `users.address`, migratie 54, in `MIGRATIONS` én `PG_MIGRATIONS`) wordt met `requireVerifiedAddress` tegen PDOK gecontroleerd, zoals bij offertes en facturen.
- **Uitnodigen**: de bestaande wachtwoordlink van de webshop, nu met zeven dagen geldigheid (`tokens.issue(…, { ttlMs })`, geen migratie) en een eigen mailtekst. Alleen voor klanten van de hoofdorganisatie met een ingestelde mailserver en webadres van de shop; anders een duidelijke melding (ook in de klantkaart) en de klant wordt wel aangemaakt.
- **Klantkaart**: gegevens, klantgroep/bedrijfsgegevens/groothandel (wijzigen van klantgroep en groothandel alleen door een beheerder, 403 voor anderen; open aanvraag goedkeuren/afwijzen), toegang, en de offertes, werkorders en facturen van de klant (alleen de soorten waar de aanvrager recht op heeft; elk hoogstens 100, nieuwste eerst), met directe links.
- **Beheer > Gebruikers**: kolom Klantgroep en de bijbehorende knoppen/prompts weg (verhuisd naar de klantkaart; knop *Klantkaart* bij klanten), formulier Gebruiker toevoegen in vier kolommen met de roluitleg ingeklapt.
- **Gedeelde indeling** `frontend/shared/layout.css` (`.form-grid`, `.card-grid`, `.card`): labels boven de velden, kaarten in een rij even hoog, knoppen onderaan; vastgelegd als UI-standaard in CLAUDE.md.
- Testdata: klanten hebben nu een adres en er is een klant zonder inlog.
- Prestaties: lijst = 2 queries (totaal + pagina, `tenant_id`-filter en bestaande indexen), klantkaart = 4 (klant + offertes + werkorders + facturen, `quotes_customer`/`invoices_wo`-indexen), nooit per klant een query; bewaakt in `queries.test.js`.
- Tests: `customers.test.js` (aanmaken, zoeken, paginering, rechten 403, andere organisatie 404, medewerker is geen klant, wijzigen, klantkaart, uitnodiging met en zonder mailserver), sidebar, queries; ook tegen PostgreSQL.

## 1.9.6

Opruiming na de CodeRabbit-inhaalreview van #149 t/m #158 (13 bevindingen: 2 major, 11 minor). Eén bevinding (kleurcontrole van knoptekst) is bewust niet overgenomen, zie onder.

- **Visma verbreken** (major): `disconnect` zet de omgeving eerst op *verbreken bezig* (geen nieuwe verzending, geen tokenvernieuwing), wacht op een lopende doorstuurronde en trekt dan pas het token in; de blokkade gaat er altijd af (ook bij een fout).
- **Visma pauze en onderdelen** (minor): `pushInvoice` controleert de actuele bediening opnieuw vlak vóór het aanmaken van de factuur (ook na `pushDebtor`); een pauze of uitgezet onderdeel is geen fout van de factuur (geen `visma_error`, geen logregel). `paused` in `PUT /api/visma/controls` verandert alleen bij een echte boolean.
- **Visma-logboek** (minor): `PUT /api/visma/app` schrijft een logregel met alleen de namen van de gewijzigde velden (nooit waarden of het secret), handmatig, met naam. **Migratie 53**: index `(tenant_id, last_at)` voor de bewaartermijn-opschoning (in `MIGRATIONS` en `PG_MIGRATIONS`).
- **Kleuren** (minor): een account dat alleen in een testomgeving woont, wijzigt het live-thema niet meer (403, `canEdit: false`); een livebeheerder kan het vanuit de testomgeving nog wel. De melding bij *Eigen thema verwijderen* noemt nu dat het eigen thema weg is, niet dat de standaardkleuren zijn teruggezet.
- **Frontend** (minor): wijzigingen van de Visma-bediening gaan één voor één naar de server (een ouder antwoord zet de vinkjes niet terug); nieuwe CSS in Beheer > Kleuren gebruikt `--at-*`-variabelen (`--at-ok`, `--at-warn`, `--at-preview-bg`, `--at-ink-strong` erbij in brand.css); de knop *Naar het beheer* in de shopkop heeft een donkerder groen (5,1:1 met wit) en wordt navy bij hover.
- **Mollie** (minor): bij een mislukte betaalstart komt ook de onderliggende oorzaak in het log (niet naar de klant).
- **README**: Visma staat onder Facturen → Visma, niet onder Beheer → Instellingen.
- **Niet overgenomen**: de opmerking over het minimale contrast van knoptekst (3:1 voor vette tekst) in de kleurcontrole. Het standaardgroen van de huisstijl haalt zelf maar 3,99:1; de grens verhogen zou de huisstijl afkeuren en bestaande thema's ongeldig maken. Dat is een keuze van Daniël.
- **CodeRabbit uitgeschakeld** (besluit Daniël): `.coderabbit.yaml`, de workflows voor aanvraag, inhaalreview en bevindingenissues en hun scripts en tests zijn verwijderd. Alleen de Claude-reviews zijn nog verplicht; vóór go-live volgt eenmalig een handmatige deep scan.
- Tests: pauze/onderdeel tijdens het aanmaken van de klant, niet-booleaanse `paused`, verbreken met vasthoudend intrekken, logregel bij app-wijziging, testaccount en thema; ook tegen PostgreSQL.

## 1.9.5

Visma-koppeling beheersbaar (Facturen → Visma). Deel 2 van 2 van punt 30; deel 1 (overzicht en logboek) was 1.9.4.

- **Pauzeren/hervatten** (`visma.paused`): niets gaat naar Visma, niet automatisch, niet met *Nu doorsturen* en niet met de knop op een factuur (409 `paused`).
- **Onderdelen aan/uit** (`visma.parts`: `invoices`, `credits`, `customers`, standaard aan): een uitgezet soort factuur blijft wachten (409 `part_off`, telt niet mee als wachtend); met *Klanten aanmaken* uit gaan alleen facturen van debiteuren die al aan een Visma-klant gekoppeld zijn nog mee; de rest wordt bij het doorsturen in bulk overgeslagen (geen herhaalde fouten, de batch blokkeert niet; de status telt ze apart als `held`) en geeft bij de factuurknop 409 `customers_off`. `PUT /api/visma/controls` (recht `facturen`), alleen echte booleans tellen; elke wijziging komt met naam in het logboek (soort *Bediening*) en het auditlog (`visma_bediening`), een ongewijzigde stand maakt geen regel.
- **Verbinding verbreken trekt het token in**: `POST /connect/revocation` bij Visma met het refresh token (best effort, `revoked` in het antwoord); lukt dat niet, dan wordt er toch lokaal verbroken en zegt het logboek en de melding dat je de toegang zelf bij Visma moet intrekken. Tokens en verbindingsgegevens worden altijd gewist.
- Geen migratie (instelling `visma` is een JSON-object). Geen extra queries op warme paden: de status telt wachtende facturen nog steeds in één query, nu met dezelfde filters als het doorsturen (`pendingFilter`).
- Tests: pauzeren (knop, factuurknop, vangnet), creditfacturen/facturen apart, klanten niet aanmaken, rechten 403, invoer, logboek, intrekken gelukt en mislukt; ook tegen PostgreSQL.

## 1.9.4

Visma-koppeling inzichtelijk: wat mag ze, wat doet ze, en een logboek (Facturen → Visma). Deel 1 van 2; de bediening (onderdelen aan/uit, pauzeren) volgt.

- **Overzicht in gewone taal**: kaart *Wat kan de koppeling?* met de toestemmingen die Visma gaf (uit het tokenantwoord, `visma.scopes`; terugval op de aangevraagde), per onderdeel (klanten, verkoop-/creditfacturen, artikelen en termijnen, administratienaam) de richting en wanneer het gebeurt, en wat de koppeling niet doet. Zuivere functie `describeConnection` in `verkoop/visma.js`, meegegeven in `GET /api/visma` (`overview`).
- **Logboek** (migratie 52, tabel `visma_log`, `verkoop/visma-log.js`): verbonden/verbroken/afgebroken aanmelding, klant aangemaakt of gekoppeld, factuur doorgestuurd of mislukt, artikelen opgehaald, mislukte vernieuwing van het token; met handmatig/automatisch en de naam van de gebruiker. `GET /api/visma/log?limit=&before=&errors=1` (recht `facturen`), keyset-paginering (nieuwste eerst, 100 per pagina), filter *Alleen fouten*.
- Een fout die zich herhaalt (zelfde onderdeel, verwijzing en melding) wordt één regel met een teller (bron, naam en tijdstip van de eerste keer blijven staan, `last_at` toont de laatste; sortering en cursor schuiven dus niet) in plaats van elke 10 minuten een nieuwe; een geslaagde leesactie binnen 30 minuten wordt niet opnieuw gelogd. Alleen korte meldingen, nooit tokens, secrets of volledige antwoorden (test bewaakt dat). Bewaartermijn = `auditRetentionDays` (onderhoud elk uur).
- Prestaties: één query per logpagina via index `(tenant_id, created_at, id)`; schrijven kost één opzoekquery op index `(tenant_id, kind, reference, created_at)` plus één insert/update, alleen bij een Visma-actie; niets op warme paden. Een fout bij het loggen stopt het doorsturen nooit.
- Tests: logopslag (samenvoegen, paginering, bewaartermijn, organisatiescheiding), API (verbinden, doorsturen, fouten, verbreken, rechten 403, andere organisatie leeg), overzicht, queriebudget; ook tegen PostgreSQL.

## 1.9.3

Kleuren en Visma-app verhuisd van Hoofdbeheer naar de organisatie zelf.

- Nieuwe sectie **Beheer > Kleuren** (groep *Organisatie & gebruikers*, `beheer/kleuren.js`): elke beheerder kiest de kleuren van de
  eigen organisatie, met contrastcontrole en voorbeeld. Het thema van de hoofdtenant blijft de standaard voor organisaties zonder
  eigen thema; een testomgeving volgt zijn live-tenant.
- API `GET|PUT /api/admin/theme` (recht `beheer`) vervangt `/api/platform/theme`. De organisatie komt uit de sessie (`homeOf(req.tenantId)`),
  een `tenantId` in de invoer wordt niet gebruikt, dus een beheerder raakt nooit een andere organisatie. Het thema van de hoofdtenant (de standaard voor alle organisaties) wijzigt bij meerdere organisaties alleen een hoofdbeheerder. Een hoofdbeheerder die het
  thema van een andere organisatie wil wijzigen, opent die organisatie via Hoofdbeheer > Openen. Audit `thema_gewijzigd` staat nu in de eigen organisatie.
- **Visma per organisatie**: de app-registratie (client ID, omgeving, secret, redirect URI) staat nu per omgeving in Facturen → Visma
  (`GET|PUT /api/visma/app`, recht `facturen`) in plaats van platformbreed in Hoofdbeheer. `vismaApp`/`vismaClientSecret` zijn `internal` + `liveOnly`;
  `createVisma` gebruikt `app(tenantId)` voor aanmelden, tokens, API-host en status. `/api/platform/visma` is weg. Bij een bestaande verbinding geeft `PUT /api/visma/app` 409 `disconnect_first` als client ID, omgeving of secret wijzigt (de tokens horen bij de oude app).
- Hoofdbeheer houdt alleen wat platformbreed is: tenants, hoofdbeheerders en Multitenancy. De knoppen *Kleuren* en *Visma* zijn weg.
- Geen databasewijziging (bestaande instellingen blijven in de tabel; in ontwikkeling, geen migratie van oude waarden), geen extra queries op warme paden.

## 1.9.2

Webshop: knop naar het beheer.

- In de kop van de shop staat voor een ingelogde medewerker of beheerder (een rol van het soort medewerker; een klant of onbekende rol niet) een groene knop *Beheer*
  naar `app/`; op de telefoon als pictogram in de kop en als regel *Naar het beheer* bovenaan het menu. Klanten en bezoekers zien
  hem niet: de server bepaalt het aan de hand van de rol (`viewer.isStaff` in shop-accounts.js), de pagina's krijgen dan
  `Cache-Control: private, no-store`.

## 1.9.1

Foutmeldingen nalopen, eindcontrole.

- Opslaan van instellingen in Offertes (mail), Facturen, Visma en Webshop: alleen een ongeldige instelling (`SettingsError`) geeft
  een 400 met de melding; een andere fout (bijvoorbeeld van de database) wordt een 500 met foutcode in plaats van een 400 met de
  interne tekst. `SettingsError` heeft een vaste `name`, omdat deze modules de klasse niet kunnen importeren (kringverwijzing met
  settings.js).

## 1.9.0

Foutmeldingen nalopen, deel 4: de webshop.

- Mollie (`MollieError` met `cause`): niet bereikbaar wordt *"Mollie is niet bereikbaar. Probeer het later opnieuw."* (bij een time-out
  *"Mollie antwoordt niet op tijd."*), zonder de technische tekst van fetch; een weigering zonder tekst noemt de status in plaats van
  `HTTP <status>`.
- Terugbetalen: een fout van Mollie staat in de melding, een andere fout (in de app) wordt *"interne fout, de oorzaak staat in het
  serverlog"* en gaat met aanroepketen naar het log. De route bewaart de oorzaak met `withCause` (debugmodus).
- Facturen en creditnota's bij webshopbestellingen en retouren: alleen een weigering van de factuuropslag (`InvoiceStepError`, zoals
  "De factuur heeft geen regels") komt letterlijk bij de bestelling of retour (`invoiceError`/`creditError`); een databasefout of
  programmeerfout niet meer (geen SQL-tekst in Beheer), wel volledig in het serverlog. De oorzaak hangt niet-opsombaar aan de
  uitkomst, zodat hij nooit mee gaat in de JSON van de retour.
- Betaling starten: een fout in de app komt met aanroepketen in het log.
- Tests: `test/webshop-errors.test.js`.

## 1.8.9

Foutmeldingen nalopen, deel 3: de frontend.

- `AquatechCommon.statusMessage(status)` in `shared/common.js`: een leesbare melding per HTTP-status (401 niet ingelogd,
  403 geen rechten, 404 niet gevonden, 409 intussen gewijzigd, 413 te groot, 429 te veel verzoeken, 502/503/504 even niet
  bereikbaar, overige 500+ fout op de server). Vervangt overal `HTTP <status>` als terugval wanneer de server geen `message` geeft.
- Een netwerkfout (`TypeError` van fetch) wordt in de gedeelde fetch-hulp *"Geen verbinding met de server. Controleer je
  internetverbinding en probeer het opnieuw."*, met de oorspronkelijke fout als `cause`. Afbreken (`AbortError`) blijft zoals hij was.
- Onbekende API-route: 404 met `message` *"Deze API-route bestaat niet."*.
- Tests: `statusMessage` en de netwerkmelding; een test bewaakt dat er geen `HTTP ${…}`-melding meer in de frontend staat.

## 1.8.8

Naloop van de review op 1.8.7 (de fixes kwamen net na de merge).

- `mailFailure`: de herkenning van TLS/certificaat op de tekst geldt alleen bij verbindingsfouten (ETIMEDOUT, ECONNECTION,
  ESOCKET, EDNS) en bij ETLS. Een weigering door de server (EAUTH, EENVELOPE, EMESSAGE) houdt zijn eigen melding, ook als
  "TLS" of "SSL" in het antwoord staat.
- Een fout zonder SMTP-code en zonder antwoord van de server is een fout in de app (bijv. bij het opbouwen van de mail) en heet
  nu *"Versturen mislukt door een interne fout; de oorzaak staat in het serverlog."* in plaats van een mailserverfout.
- `mailFailure` logt de oorzaak zelf (`[mail] Versturen mislukt: <code> <melding>`, nooit het wachtwoord), zodat elke aanroeper
  (offerte, afspraak, factuur, webshop- en retourmail) hem in het serverlog heeft. Een TLS-fout met een eigen code van Node
  (`SELF_SIGNED_CERT_IN_CHAIN`, `UNABLE_TO_VERIFY_LEAF_SIGNATURE` enz.) krijgt de TLS-melding. De vaste melding bij onleesbare
  mailinstellingen staat één keer in mailer.js (`MAIL_SETUP_FAILED`).
- Tests: mislukte retourmail geeft een leesbare melding bij de retour; extra gevallen voor `mailFailure`.

## 1.8.7

Foutmeldingen nalopen, deel 2: e-mail en verkoop.

- Nieuw `mailFailure(error)` in `platform/mailer.js`: zet een fout van de mailserver om in een melding met de oorzaak en wat te
  controleren (inloggegevens/app-wachtwoord, server en poort, TLS/certificaat, afzender of ontvanger geweigerd, bericht geweigerd),
  met het antwoord van de mailserver erachter (zonder regeleinden, hoogstens 200 tekens). Een onbekende fout geeft geen interne
  melding meer. Gebruikt bij het versturen van offertes, afspraken, facturen, de testmail en de webshopmails (bestelling,
  verzending, retour).
- De mailroutes bewaren de volledige fout met `withCause` (debugmodus: code, commando, antwoord). Een fout bij het lezen van de
  mailinstellingen in de webshopmails komt in het serverlog in plaats van als ruwe melding bij de bestelling.
- `VismaError` krijgt een optionele oorzaak: niet bereikbaar, mislukte aanmelding (`error`/`error_description` van Visma, nooit
  tokens) en een API-fout (methode, pad zonder query, status en het begin van het antwoord). Het foutantwoord van de Visma-routes
  bewaart de oorzaak.
- Webshopbestellingen ophalen (`POST /api/invoices/shop-orders/sync`) gebruikt `respondShopError`.
- De eigen `wrapAsync`-helpers in quotes.js, invoices.js en workorders.js zijn weg: `catchAsync` (1.8.5) dekt die routes al.
- Tests: `mailFailure` per soort fout en de testmail via de API, met en zonder debugmodus (`test/mail.test.js`).

## 1.8.6

Foutmeldingen nalopen, deel 1: artikelen en de webshopkoppeling.

- `webshop/woocommerce.js`: `SourceError` krijgt een optionele oorzaak (`cause`). Niet bereikbaar, time-out, DNS, te groot en
  geen JSON bewaren de onderliggende fout; een foutstatus van de webshop leest het begin van het antwoord (hoogstens 4 kB,
  `shopReply`) als oorzaak. Bij een weigering (4xx) staat de melding van WooCommerce (zonder HTML, hoogstens 200 tekens) in de
  melding, bijv. *"De webshop antwoordt met status 400: De SKU KRAAN bestaat al."*.
- Nieuw `respondShopError(res, error, next)`: een `SourceError` gaat terug met zijn eigen status en melding (oorzaak via
  `withCause` voor de debugmodus), elke andere fout naar de foutafhandeling (500 + foutcode). Gebruikt in
  `POST /api/stock/import-shop`, `POST /api/stock/items/:id/publish` en `POST /api/admin/shop/sync`. Voorheen kwam bij
  artikelen de interne foutmelding (bijv. een databasefout) als *"shop_error"* bij de gebruiker.
- `artikelen/item-images.js`: de fouten bij het ophalen van een afbeelding bewaren hun oorzaak.
- Nieuwe test `test/shop-errors.test.js`.

## 1.8.5

Debugmodus (Beheer > Instellingen > Foutopsporing) en foutcodes bij elke onverwachte fout. Eerste deel van het nalopen van de
foutmeldingen; de modules volgen in de volgende versies.

- Nieuw `platform/error-report.js`: `createErrorReport` (middleware `attach` + laatste `handler`), `catchAsync`, `withCause`,
  `describeError`, `redact`. Elke 500 krijgt een foutcode (`errorId`, 8 tekens) in het antwoord, de melding en het serverlog
  (`[fout <code>] METHODE pad gebruiker … omgeving …`).
- Nieuwe instelling `debugMode` (bool, per omgeving, standaard uit). Aan + gebruiker met recht `beheer`: elk foutantwoord (status
  400+) als JSON krijgt een blok `debug` (status, foutsoort, verzoek, foutcode, oorzaak met naam/melding/databasecode/detail/
  constraint/tabel, plek in de code en aanroepketen binnen `src/`) en de kop `X-Aquatech-Debug: 1`. Uit, of geen beheerder: nooit
  details. Wachtwoorden in URL's, Bearer-tokens, API-sleutels (Anthropic, Mollie, WooCommerce) en `password=`/`token=`-velden gaan
  er altijd uit.
- `catchAsync` op de app en de webshoprouter: een async route die een fout gooit gaat naar de foutafhandeling in plaats van te
  blijven hangen.
- `withCause(res, error)` bewaart de oorzaak bij een eigen foutantwoord (nu bij WAN-IP, adres opzoeken en afbeeldingen overnemen).
- Frontend: `shared/common.js` toont bij een antwoord met de debugkop het paneel `shared/debug-panel.js|.css` (pas dan geladen,
  tekst via textContent, knop Kopiëren). Formulier Foutopsporing in Beheer (groep Systeem).
- Kapotte JSON en te grote verzoeken hebben een duidelijkere melding.
- Snelheid: goede antwoorden kosten niets extra (alleen bij status 400+ wordt de instelling gelezen, uit het geheugen); het paneel
  laadt alleen bij een fout met details.
- Tests: `test/debug-mode.test.js`.

## 1.8.4

Reserveoptie voor CodeRabbit: een gemergde PR zonder voltooide CodeRabbit-review wordt alsnog gereviewd.

- `.github/workflows/coderabbit-catchup.yml` + `backend/tools/coderabbit-catchup.js`: elke 6 uur (en zodra CodeRabbit klaar is) wordt gekeken
  welke gemergde PR's na `coderabbit-baseline` geen CodeRabbit-review op hun laatste commit hebben. Die krijgen het label `coderabbit-pending`
  en samen één inhaal-PR van `coderabbit/catchup` naar de baseline (cumulatieve diff, nooit mergen; master is niet het doel, dus de
  versiecontrole draait er niet op en een subnummer is niet nodig). Het verzoek `@coderabbitai review` wordt na 6 uur herhaald; na 72 uur zonder
  review komt er één issue met de vraag de review handmatig te starten.
- Is de inhaalreview klaar, dan gaan de bevindingen de issueroute in (`coderabbit-findings.js`, nu ook voor een niet-gemergde PR via
  `allowUnmerged`), verdwijnen de labels, wordt de PR gesloten en schuift de baseline op. De baseline wordt bij de eerste run op de huidige master
  gezet: eerdere merges gelden als gereviewd.
- `.coderabbit.yaml`: `coderabbit-baseline` toegevoegd aan `base_branches`.
- Tests: `test/coderabbit-catchup.test.js`.

## 1.8.2

Claude-review als eerste, verplichte controle op elke PR; CodeRabbit adviserend, zijn onopgeloste bevindingen blijven als issue bestaan.

- `.github/workflows/claude-review.yml`: jobs `Claude code review` (claude-code-action) en `Claude security review` (claude-code-security-review) op
  elke PR naar master. Vereist repository-secret `ANTHROPIC_API_KEY` (zonder sleutel falen de jobs met een duidelijke melding); optionele
  repository-variabele `CLAUDE_REVIEW_MODEL`. Bevindingen komen als opmerkingen op de PR.
- `.github/workflows/coderabbit-findings.yml` + `backend/tools/coderabbit-findings.js`: na het mergen (en elk uur, en bij een review na het
  mergen) wordt elke onopgeloste CodeRabbit-reactiedraad een issue met label `coderabbit-bevinding`; opmerkingen buiten een draad (buiten de
  diff, nitpicks) komen samen in één issue per review. Een verborgen sleutel in het issue voorkomt dubbelen, ook als het issue is gesloten.
- Tests: `test/coderabbit-findings.test.js`. Geen wijziging in de app zelf.

## 1.8.0

Multitenancy-schakelaar (Hoofdbeheer > Multitenancy), standaard uit.

- Nieuwe platforminstelling `multitenancy` (settings.js, `platform: true`; startwaarde via `MULTITENANCY`). Uit = één organisatie: alles
  draait in de hoofdtenant. Datamodel, `tenant_id` en RLS blijven ongewijzigd, aanzetten werkt dus direct.
- Uit: de organisatiecode bij het inloggen wordt genegeerd (en op de inlogpagina verborgen), omgevingen buiten de hoofdtenant en zijn
  testomgevingen doen niet mee (`inScope` in server.js: `organizationActive`, `tenantActive`, `accessibleFor`, testaccount-login,
  seizoensherinneringen), tenant aanmaken en alles op een andere tenant geeft 409 `multitenancy_off`, `/api/outsourcing` is dicht en
  de module Uitbesteden staat uit in `/api/config`. Testomgevingen van de hoofdtenant werken zoals eerder.
- Hoofdbeheer: knop Multitenancy (`GET|PUT /api/platform/multitenancy`); het formulier voor nieuwe tenants is verborgen zolang het uit
  staat. Uitzetten terwijl er andere organisaties zijn vraagt `acknowledge: true`; hun gegevens blijven staan.
- Een tenant buiten de hoofdtenant verwijderen kan alleen als multitenancy aan staat (alles op zo'n tenant geeft 409 `multitenancy_off`).
- Tests: `test/multitenancy.test.js`; bestaande tests die meerdere organisaties gebruiken draaien met `MULTITENANCY=1`.

## 1.7.9

Testomgeving en tenant verwijderen of leegmaken werkt weer, met een duidelijke melding als het toch misgaat.

- Oorzaak: "Verwijderen" en "Leegmaken" van een testomgeving gebruikten een vaste lijst tabellen (`clearData`) die sinds de webshop,
  meldingen en artikelen niet meer volledig was (`roles`, `service_requests`, `service_request_photos`, `stock_merges`,
  `stock_units`, `web_orders`, `web_returns`). Een rij daarin blokkeerde het verwijderen van de omgeving door een foreign key en gaf
  alleen "Interne fout".
- Nu gaat het wissen van een testomgeving, leegmaken en verwijderen van een tenant allemaal door `wipeTenantData` (store.js): elke
  tabel met een `tenant_id` uit het schema, in één transactie met uitgestelde foreign keys, dus een nieuwe tabel gaat vanzelf mee. Bij
  leegmaken blijven instellingen, webshopkoppeling en rollen staan (`KEPT_ON_RESET`).
- Mislukt het toch, dan is er niets gewist en toont de melding de oorzaak (`guardedWipe`), bijvoorbeeld "Testomgeving verwijderen is
  mislukt; er is niets gewist. Oorzaak: …", en staat de fout in het serverlog.
- De omgeving waarin je nu werkt (of de tenant waaronder die hangt) kan niet worden verwijderd: 409 `current_tenant` met de uitleg om
  eerst te wisselen. De hoofdtenant blijft beschermd.
- Tests (`tenants-delete.test.js`, ook tegen PostgreSQL): rijen in de gemiste tabellen, leegmaken, huidige omgeving en een mislukte
  verwijdering. Snelheid: alleen bij beheeracties, geen invloed op gewone verzoeken.

## 1.7.8

Zijbalk overzichtelijker: genest, compacter en met vaste plekken voor wat nog komt.

- Indeling in `NAV_GROUPS` (dashboard/modules.js): Verkoop (Offertes, Bestellingen, Klantdossiers, Facturen), Magazijn, Inkoop,
  Artikelen, Planner & werk (planner, plannenoverzicht, planning, werkorders, meldingen, uitbesteden), Webshop, Rapportage en
  Beheer. Een module kiest zijn plek met `navGroup`; een groep met één module is een gewone link, een lege groep bestaat niet.
  Pagina's die nog moeten komen (klanten, inkoop, leveranciers, backorders, te picken) hoeven alleen één regel met de juiste
  `navGroup` en `status: 'actief'`. Nieuw: `navSections` (zuiver, `test/sidebar.test.js`) en `navTitle` (korte titel).
- Compactere rijen (32 px, kleinere iconen en tekst; 44 px op een telefoon), modules springen in langs een lijn onder de
  groepskop, de actieve pagina en de groep waarin je zit zijn duidelijk gemarkeerd. De groep met de huidige pagina staat open en is
  in te klappen; de keuze voor andere groepen wordt onthouden (localStorage `aquatech_nav_groups`).
- Voetregel: Naar de webshop, Hoofdbeheer en Mijn profiel. Aantallen (Nieuws) komen uit `BADGES` in sidebar.js en staan bij een
  ingeklapte groep op de groepskop.
- Beheer: het menu binnen Beheer heeft dezelfde stijl: compacte, inklapbare groepen (de groep met de gekozen sectie staat open, de
  rest wordt per browser onthouden, zoeken opent alle groepen met een treffer). Webshop-inhoud en Webshop en WooCommerce staan nu
  samen in een eigen groep *Webshop*; E-mail en AI-herkenning in *Koppelingen*. Sectie-id's en adressen (`beheer/#mail`) blijven gelijk.
- Snelheid: geen extra verzoeken of queries; de zijbalk tekent niet opnieuw als de stand uit de server gelijk is aan de cache.
## 1.7.7

Databasepool (tussenstap 1 uit *Functioneel beter* van de audit van 1.7.3): losse queries hoeven de server niet meer stil te
zetten.

- Nieuw `db.async` (`database/async-db.js`): `get/all/run(sql, ...params)` met dezelfde ?-SQL als `db.prepare`, als Promise.
  Met PostgreSQL via een pool (`database/pg-pool.js`, `pg.Pool` in de hoofdthread, `PG_POOL_SIZE`, standaard 5, 0 = uit);
  met SQLite (en zonder pool) de synchrone query in een Promise. Per verbinding houdt de pool `statement_timeout`,
  `search_path` en de tenantafscherming (`aquatech.tenants` + `SET ROLE`, `tenant-scope.js`) bij, in één rondgang als ze
  veranderen. Geen transacties via `db.async` (geweigerd): die blijven synchroon, anders kan een transactie in de pool
  vastlopen op de wachtende hoofdthread. Een verbroken verbinding wordt weggegooid en de query één keer opnieuw geprobeerd.
- De sessiecontrole van elk API-verzoek (`store.prefetchSession`, `auth.prefetch`) haalt de sessie vooraf via de pool op;
  de controle zelf blijft gelijk en valt bij een fout terug op de gewone query. Zelfde aantal queries per verzoek.
- Webshop: `storefrontData.warm` vult de catalogus via de pool (twee queries tegelijk, één opvraging per omgeving tegelijk)
  voordat een pagina met een koude cache getekend wordt; een wissen tijdens het ophalen laat geen oude catalogus achter.
- `test/queries.test.js` telt ook queries via `db.async`; nieuw `test/db-async.test.js` (tegelijk uitvoeren, timer loopt door,
  afscherming en schema per verzoek).

## 1.7.6

Nalopen van tweestapsverificatie en RLS uit 1.7.5 (review achteraf, PR #138).

- Inloggen: het codeveld heeft geen `inputmode="numeric"` meer, zodat een herstelcode (letters en streepje) ook op een telefoon
  in te typen is.
- Tweestapsverificatie: hooguit 10 mislukte codes per account voor alle bezoekers samen (`loginGuard.blocked` met `accountMax`);
  de grens per bezoeker en de accountgrens voor wachtwoorden blijven zoals ze waren.
  Na de wachttijd (`loginGuard.wait`) wordt de blokkering opnieuw gecontroleerd, zodat gelijktijdige pogingen de grens niet
  overschrijden.
- `test/tenant-rls.test.js`: de controle op een policy per tabel met `tenant_id` keek naar geen enkele tabel (vergeleek een
  tekst met kolomobjecten) en controleert nu echt elke tabel.

## 1.7.5

Vervolg op de audit van 1.7.3: de punten uit *Functioneel beter* die nog openstonden (8, 12, 5, 2 en de tussenstap van 1).

**Reservering per bestelling (8)**
- Instelling `shopPayment.accountHoldDays` (0-90, standaard 14; Beheer > Webshop > Betalen). Een nieuwe bestelling krijgt
  `data.reservedUntil`: online na `holdHours` uur, op rekening na `accountHoldDays` dagen (0 = tot verzenden of annuleren).
- `webOrders.releaseExpired` (elk uur, `app.locals.webOrdersRelease`): een bestelling op rekening waarvan de termijn voorbij is,
  geeft zijn reservering vrij (`data.reservationReleasedAt`, regel in het verloop); de bestelling blijft staan en verzenden boekt
  gewoon af. Online bestellingen vervallen zoals voorheen via `expireUnpaid`. Bestellingen in Beheer tonen de stand.

**Omschrijving en specificaties (12)**
- Migratie 50: `stock_items.description` (platte tekst, max. 5000), `stock_items.specifications` (JSON, max. 30) en
  `shop_products.description` (omschrijving uit de oude webshop, bij elke synchronisatie als platte tekst).
- `artikelen/item-details.js` (zuivere functies). De shop toont de eigen tekst, anders die van het webshopproduct (met de zichtbare
  kenmerken die niet voor variaties zijn als specificaties), anders die van het hoofdartikel.
- Productpagina: blok Omschrijving en Specificaties, meta-omschrijving en JSON-LD `description` uit de tekst; de productfeed
  gebruikt de omschrijving (tot 5000 tekens).
- Artikelen: velden Omschrijving en Specificaties (naam: waarde per regel) met de knop *Overnemen uit webshop*.

**Inloggen (5)**
- Oplopende vertraging per account en bezoeker (`loginGuard.wait`): na drie mislukte pogingen 1, 2, 4 en daarna 8 seconden voor
  elke volgende poging, ook in de webshop. Tests zetten hem uit met `createApp({ loginDelayMs: 0 })`.

**Tweestapsverificatie (5)**
- Migratie 51: `users.totp_secret` (versleuteld met de kluis, AAD `<tenant>:totp:<gebruiker>`), `totp_enabled_at`,
  `totp_last_step` (een code werkt maar één keer) en `totp_recovery` (alleen SHA-256 van tien herstelcodes).
- `beveiliging/totp.js`: TOTP volgens RFC 6238 (HMAC-SHA1, 30 s, 6 cijfers, één stap speling) zonder bibliotheek, getest
  tegen de testvectoren. `beveiliging/two-factor.js`: opslag en routes `GET /api/account/totp`, `POST …/setup`, `…/confirm`,
  `…/disable` (wachtwoord + code) en `DELETE /api/admin/users/:id/totp` (beheerder, telefoon kwijt).
- Inloggen: met 2FA aan geeft `/api/auth/login` zonder code 401 `totp_required` (pas na een goed wachtwoord) en bij een
  verkeerde code 401 `totp_wrong`; verkeerde codes tellen apart (`totp:<gebruiker>`) met dezelfde blokkering en vertraging.
  Het codeveld op de inlogpagina verschijnt pas als het account erom vraagt. Een account met 2FA logt niet via de winkel in.
- Mijn profiel: blok Tweestapsverificatie met QR-code (eigen encoder `shared/qr-code.js`, in de browser), sleutel om over te
  typen en de herstelcodes (één keer getoond). Beheer > Gebruikers: knop *2FA uitzetten*.

**Tenantafscherming in PostgreSQL (2)**
- Rol `aquatech_app` (zonder BYPASSRLS) met een policy `aquatech_tenant` op elke tabel met `tenant_id`:
  `tenant_id = ANY(string_to_array(current_setting('aquatech.tenants', true), ','))`; tabellen zonder `tenant_id` krijgen
  `USING (true)`, `work_order_offers` (tussen organisaties) blijft zonder beperking.
- Per verzoek een scope (`database/tenant-scope.js`, AsyncLocalStorage): `identify()` beperkt een gewone gebruiker tot de omgevingen
  van zijn organisatie (`store.familyIds`, 30 s cache). `pgdb.js` stuurt de scope mee; de werkthread zet `aquatech.tenants` en
  `SET ROLE aquatech_app` (zonder scope `RESET ROLE`). Hoofdbeheerder, achtergrondtaken en bewust organisatie-overstijgende code
  (audit, uitbesteden, supportweergave) via `asSystem`/`pinSystem`.
- Uit te zetten met `PG_TENANT_RLS=0`. Mag de databasegebruiker geen rol aanmaken, dan logt de server een waarschuwing en
  werkt hij zoals voorheen (alleen de filters in de code). SQLite: geen verandering.

**Snelheid webshop (1, tussenstap)**
- Omschrijvingen per productpagina en voor de feed in dezelfde geheugencache als de catalogus (30 s); een shop-pagina kost met een
  warme cache geen query (test in `queries.test.js`).

## 1.7.4

Alle bevindingen uit de veiligheids- en logica-audit van 1.7.3 opgelost of bewust vastgelegd (behalve W-02: op rekening voor
iedereen blijft zo zolang er getest wordt, besluit Daniël).

**Testomgeving (T-01)**
- `settings.js`: instellingen met `liveOnly` (`shopSource`, `shopConsumerKey`, `shopConsumerSecret`, `mollieApiKey`, `mailServer`,
  `mailPassword`, `seasonReminders`, `visma`, `vismaRefreshToken`) worden bij het aanmaken van een testomgeving niet overgenomen
  (`LIVE_ONLY_KEYS`). Ook de overige geheimen gaan niet meer mee; de AI-sleutel van live blijft in test bruikbaar via `aiTenantOf`.
- `invoicing` gaat wel mee, maar met `autoSend` en `shopOrders.enabled` uit (`valueForTest`).
- Hoofdbeheer: de toelichting bij *Testomgeving aanmaken* noemt dit.

**Inloggen (A-01, A-03, A-04, A-05)**
- Mislukte pogingen tellen per account én bezoeker (`loginGuard` in server.js): wie het wachtwoord van een ander raadt, blokkeert
  alleen zichzelf; een ruime grens per account (100) stopt raden vanaf veel adressen.
- Toegangscode minstens 12 tekens. Verplicht wachtwoord wijzigen geldt ook in de webshop.
- Via https heet de sessiecookie `__Host-aquatech_session` (`sessionCookieName` in auth.js); een cookie zonder voorvoegsel
  (bijvoorbeeld gezet door een ander subdomein) telt via https niet.

**Wachtwoord vergeten en e-mail bevestigen (A-02, W-08)**
- Migratie 48: tabel `account_tokens` (alleen SHA-256 van het token, verlooptijd, eenmalig) en `users.email_verified_at`.
- `platform/account-tokens.js`; shop: *Wachtwoord vergeten* (link 1 uur, één keer, sessies vervallen, neutraal antwoord, limiet per
  bezoeker en per account), bevestigingsmail bij registreren (7 dagen) en opnieuw sturen vanuit het account. Het token staat in
  `#t=` en gaat als kop naar de server. Een ander e-mailadres in het profiel maakt de bevestiging leeg.
- Afrekenen: de bevestiging gaat naar het e-mailadres van het account (veld alleen-lezen).

**Btw verleggen (W-01)**
- `webshop/vies.js`: controle bij VIES (EU) bij het plaatsen. Verleggen alleen met het btw-nummer dat een beheerder bij het
  zakelijke account heeft goedgekeurd én dat VIES niet ongeldig noemt; *onbereikbaar* verlegt wel, maar wordt vastgelegd.
  Uitkomst (met consultatienummer als het eigen btw-nummer in het bedrijfsprofiel staat) in `data.vat.vies`, zichtbaar in Beheer.

**Webshopbestellingen (W-03, W-04, W-09, W-11, W-12)**
- Een artikel op een open webshopbestelling kan niet worden verwijderd of gearchiveerd (409 `reserved_by_order`).
- Creditnota bij retour volgt de factuurregels (geen centverschil na een afrondingsregel).
- Bestelnummer via `MAX()` op de unieke index in plaats van alle bestellingen van het jaar.
- Adres niet gevonden bij PDOK (nieuwbouw) of PDOK onbereikbaar: de klant kan straat en woonplaats zelf invullen (vinkje);
  de bestelling krijgt `address.unverified` en Beheer toont *Adres niet gecontroleerd*.
- Bestellimiet: pogingen per bezoeker ruim (40/uur), geplaatste bestellingen per account 10/uur (geteld in de database).

**Retouren en terugbetalen (W-05)**
- Volledige retour door een consument (alle artikelen, ook over meerdere retouren): de verzendkosten gaan mee in de creditnota.
- `POST /api/admin/web-orders/:id/refund` (`{ returnId }` = bedrag van de definitieve creditnota; zonder = geannuleerde bestelling,
  het restbedrag) via de Mollie Refunds-API (`mollie.createRefund`, idempotentiesleutel per retour/annulering, nooit twee keer).
  Knoppen in Beheer bij de retour en de geannuleerde bestelling.
- De Mollie-webhook legt terugbetalingen (ook uit het Mollie-dashboard) en terugboekingen door de bank (`chargedBack`,
  `chargebackAt`) vast; Beheer toont ze.

**Planner naar winkelwagen (W-10)**
- Migratie 49: `stock_items.unit_content` (*Inhoud per eenheid* in Artikelen, bijv. 50 voor een rol van 50 m).
- De planner stuurt de eenheid mee (`u:<code>`); andere eenheid met inhoud → omrekenen en naar boven afronden, zonder inhoud →
  niet in de wagen en gemeld (`?eenheid=`).

**Tekening indienen en klantlinks (T-03, G-02)**
- `drawingRequests` staat standaard uit; per inzending hoogstens 2 MB (de browser verkleint de achtergrond), hoogstens 40 MB
  onbehandeld per organisatie; onbehandelde openbare inzendingen worden na 60 dagen gewist (AVG).
- Offerte- en afspraaklinks verlopen (`platform/public-links.js`): 180 dagen na delen of 90 dagen na de geldigheids-/afspraakdatum,
  wat het laatst is.

**Overig (T-02, W-07, G-01, A-06, W-06, T-04)**
- `tools/tenant-filter.js` + `test/tenant-filter.test.js`: elke nieuwe SQL-tekst op een tabel met `tenant_id` moet op de tenant
  filteren; bestaande uitzonderingen in `tools/tenant-filter-baseline.json` (alleen korter maken).
- Canonical, sitemap, feeds en links in mails gebruiken alleen het webadres uit Beheer (`shopPayment.publicUrl`), nooit de Host-kop.
- PostgreSQL: `statement_timeout` 30 s per verbinding (`PG_STATEMENT_TIMEOUT_MS`).
- Vastgelegd zonder codewijziging: limieten en idempotentie in het geheugen zijn goed zolang er één container is (A-06);
  WooCommerce-voorraadsync wordt uitgefaseerd met de eigen shop (W-06); klantweergave toont bewust ook live-klanten van de eigen
  organisatie, met alleen testgegevens (T-04, wens Daniël 1.3.6).

## 1.7.3

Terug naar de webshop vanuit de app, en het materiaal uit een plan in één klik in de winkelwagen.

- `GET /api/config` geeft `shop` mee (`{ ordering }`, anders `null`): alleen voor de hoofdtenant met `storefront` aan.
- Planner: knop *Webshop* in de kopbalk en *Naar de webshop* in het menu; in de zijbalk (beheerders) onderaan *Naar de webshop*.
- Stuklijst in de planner: knop *Alles in winkelwagen* (alleen als `shopOrdering` aan staat) die een gewoon formulier naar
  `POST /winkelwagen/planner` stuurt (velden `q:<code>`; kommagetallen naar boven afgerond). Prijzen (incl. of excl. btw voor
  zakelijke klanten), varianten, voorraad en groothandelsvoorwaarden komen uit de bestaande `priceCart`; een groothandelsklant
  krijgt aantallen volgens verpakkingseenheid en minimum. Het aantal uit het plan *vervangt* het aantal in de wagen (`setCartLines`),
  dus nogmaals klikken verdubbelt niets. Onbekende of niet te bestellen codes worden op de winkelwagenpagina gemeld (`?plan=&niet=`).
- Geen databasewijziging. Tests: `test/planner-cart.test.js`.

## 1.7.2

De webshop is beter vindbaar voor zoekmachines en AI-zoekers (ChatGPT, Perplexity, Google, Copilot).

- Nieuw `webshop/seo.js` (zuivere functies): Schema.org JSON-LD, `robots.txt`, sitemap, `llms.txt` en productfeed.
- Elke pagina krijgt een canonical-link, OpenGraph- en Twitter-regels. Pagina's die niet bedoeld zijn voor zoekresultaten
  (account, winkelwagen, afrekenen, zoeken, niet gevonden) krijgen `noindex, follow`. De pagina's waren al server-side opgebouwd.
- JSON-LD: startpagina `Store` (LocalBusiness: Nunspeet, KvK, contact) en `WebSite` met zoekfunctie; product `Product` met
  `Offer` (prijs incl. btw, voorraad, afbeelding; hoofdartikel `AggregateOffer`); categorie en product `BreadcrumbList`;
  de pagina met slug `veelgestelde-vragen` (Beheer > Webshop-inhoud) wordt `FAQPage`: elke kop (h2 tot en met h4) is een vraag,
  de tekst eronder het antwoord.
- `GET /robots.txt` (Googlebot, Bingbot, GPTBot, OAI-SearchBot, ChatGPT-User, PerplexityBot, ClaudeBot, Claude-SearchBot,
  Google-Extended e.a. expliciet toegestaan; app, API en klantpagina's uitgesloten; verwijst naar de sitemap),
  `GET /sitemap.xml` (met `lastmod` uit `stock_items.updated_at`), `GET /llms.txt` en `GET /productfeed.xml`
  (Google Merchant Center, RSS 2.0 met `g:`-velden; artikelen zonder afbeelding en varianten apart). Alleen als de shop aan staat;
  anders blijft `robots.txt` bij `Disallow: /`.
- Het webadres in de adressen komt uit Beheer > Betalen (*Webadres van de webshop*), anders uit het verzoek.
- Geen databasewijziging; één extra kolom (`updated_at`) in de bestaande cataloguskwery. Tests: `test/seo.test.js`.

## 1.7.1

De webshop is de startpagina; de app staat onder `/app/`.

- Alles van de app (dashboard, modules, API, inloggen, openbare offerte- en afspraaklinks, `sw.js`, `manifest.json`)
  staat onder `/app/`. In `server.js` haalt een middleware het voorvoegsel eraf (`req.inApp`), zodat de rest van
  de app ongewijzigd werkt; de hoofdmap is de webshop-router (voorheen `/winkel`).
- Oude adressen worden relatief doorgestuurd (`legacyAppRedirect`): `/beregening/…`, `/login`, `/openbaar/…`
  e.d. naar `app/…`, `/admin` naar `app/beheer/`, `/winkel/…` naar `/…` (301). `/api/…` buiten `/app` geeft 404,
  alleen `/api/health` blijft ook op de oude plek. De oude Mollie-webhook `/winkel/mollie/webhook/…` werkt nog.
- `/sw.js` buiten `/app` is een opruim-worker (schrijft zich uit en wist `aquatech-shell-*`), voor installaties
  met de oude scope `/`. De worker van de app heeft scope `/app/`.
- Webshop uit (standaard): `/` stuurt door naar `app/`; `?voorbeeld=1` blijft werken voor beheerders.
- `robots.txt` sluit `/app/`, `/api/` en klantpagina's van de shop uit.
- Inlog-, setup- en wachtwoordpagina rekenen de API-basis vanaf `/app/`; shop-knoppen naar planner, portaal en profiel
  wijzen naar `../app/…`. Beheer-teksten en voorbeeldlinks aangepast. Tests uitgebreid (`test/app-prefix.test.js`).
- `/planner` blijft de aanmeldpagina van de shop (geen alias naar de app); gebruik `/admin` of `/app/`.

## 1.7.0

De menuboom van de webshop is aanpasbaar in Beheer.

- **Tabblad Menu** in Beheer > Webshop-inhoud (`beheer/webshop-menu.js`): categorieën hernoemen, verplaatsen
  (omhoog, omlaag, een niveau in of uit), toevoegen, verbergen en verwijderen, met per categorie uitleg,
  afbeelding en de webshopcategorieën waarop producten worden ingedeeld (`match`). De vier koppen blijven
  vast (alleen hernoemen). Concept, voorbeeld (`?voorbeeld=1`), publiceren, weggooien en vorige versie
  terugzetten zoals bij de andere onderdelen; opslag als content-sleutel `menu` in `shop_content`
  (geen migratie), `normalizeTree` saneert de boom (max. 600 categorieën, 6 niveaus, unieke adressen).
- Hernoemen breekt de indeling niet: een bestaande categorie houdt haar webshopnaam als `match`.
- Webshopcategorieën die nog in geen enkele categorie staan, staan onder *Nog niet ingedeeld* met een knop
  om ze toe te voegen.
- Submenu's in de shop klappen naar rechts open en alleen naar links als er rechts geen ruimte meer is
  (`webshop/storefront-menu.js`, klassen `fly-left`/`drop-left`; vervangt `nav-flip`).
- Een voorbeeld (`?voorbeeld=1`) houdt de menu- en categorielinks in het concept.
- `createStorefrontData` krijgt de boom per organisatie (`treeOf`); categorieafbeeldingen in de standaardboom
  zijn nu `asset:`-verwijzingen.

## 1.6.9

Categoriepagina's en menu van de eigen webshop in de opzet van aquatechshop.nl.

- **Categorieboom** (`webshop/category-tree.js` + `category-tree.json`): de indeling van aquatechshop.nl
  (4 hoofdcategorieën, tot vijf niveaus diep) met intro en afbeelding per categorie; de afbeeldingen staan
  lokaal in `webshop/assets/cat-*.webp`. De webshop levert alleen platte categorienamen: een product komt
  in de diepste categorie waarvan de naam bij zijn categorieën past (`placeIn`); wat niet in de boom staat
  blijft een losse categorie, een product met alleen een hoofdcategorie komt in *Overig*. *Beregening oud*
  is een verborgen categorie (alleen via het adres bereikbaar).
- **Catalogus** (`buildCatalog(rows, soldByCode, tree)`): categorieën hebben nu `children`, `parentSlug`,
  `depth`, `intro`, `image`, `hidden` en een telling inclusief subcategorieën (`count`; `ownCount` = alleen
  rechtstreeks); lege takken vallen weg. Hoofdcategorieën krijgen `intro` en `image`.
- **Menu**: de koppen van de hoofdcategorieën zijn geen link meer, ze klappen open (CSS, ook met focus).
  Elk niveau krijgt een flyout (`nav-fly`; de rechterhelft van de balk klapt naar links); op een smal scherm
  klappen de niveaus in elkaar open (`details`). De tussenpagina met alle suboptions is uit het menu.
- **Categoriepagina** (`browsePage` in `storefront-pages.js`): kruimelbalk, zijbalk *Categorie* (uitgeklapt
  langs het pad) en *Prijs* (min/max), intro, blokken van de subcategorieën met afbeelding en aantal en,
  bij producten die rechtstreeks in de categorie zitten, resultaatregel, filter *Alleen op voorraad*,
  sorteren (naam, prijs) en paginering (24 per pagina). Dezelfde opzet voor de pagina van een hoofdcategorie
  (`groep/<slug>/`, bereikbaar vanaf de startpagina en het kruimelpad).
- Tests: `test/shop-categories.test.js`.

## 1.6.8

Startpagina van de eigen webshop (`/winkel/`) gelijk aan die van aquatechshop.nl.

- **Hero** zonder tekst (alleen de afbeelding), zoals het origineel; kop, tekst en knop blijven optioneel
  (de automatische knop komt alleen nog bij een kop).
- **Tabbladen** *Meest verkocht* en *Populaire producten* (alleen CSS, keuzerondjes, geen script).
  *Meest verkocht* = afboekingen van webshopverkopen (bron `webshop` en `bestelling:*`) van de laatste
  180 dagen per artikelcode (`storefront-data.js`, `buildCatalog(rows, soldByCode)`, `catalog.bestsellers`);
  zonder verkopen blijft alleen *Populaire producten*.
- **Twee bannerblokken** (druppelslang en beregeningspomp) en **drie kolommen** (Beregening, Speciale
  producten, Uitverkoop) met drie producten uit een productgroep of uit eigen artikelcodes; een lege
  kolom toont "Binnenkort meer producten". Het **citaat** "Duurzaamheid door kwaliteit!".
- **Aanvraagformulier voor een zakelijk account** in het zakelijke blok (bedrijfsnaam, e-mail, telefoon,
  bericht): `POST /winkel/zakelijk-aanvraag/` mailt het bedrijfsprofiel-adres (`sendBusinessRequest` in
  `web-orders-mail.js`), niets wordt in de database bewaard; limiet 5 per uur per bezoeker
  (`clientKey`), verborgen valstrikveld, `Sec-Fetch-Site`-controle. Het formulier verschijnt alleen als
  er een mailserver en een e-mailadres in het bedrijfsprofiel zijn (`businessRequestReady`), anders blijft
  de knop *Account aanmaken*.
- **Voet**: kolom *Klantenservice* (contact, retourbeleid, voorwaarden) in plaats van de lijst met productgroepen.
- **Eigen opslag**: de afbeeldingen van de banners staan in `webshop/assets/` (zonder EXIF/GPS, 1400 px);
  hero, pictogrammen, merklogo's en achtergrond stonden er al. De startpagina verwijst nergens naar
  aquatechshop.nl; productfoto's volgen de eigen afbeeldingen (*Afbeeldingen uit webshop* in Artikelen).
- **Beheer → Webshop-inhoud**: nieuwe blokken *Banners*, *Kolommen met producten*, *Citaat* en het
  vinkje voor het formulier (`banners`, `columns`, `quote`, `business.form` in `shop-content.js`).
- Tests: `shop-home.test.js`; `shop-content.test.js` aangepast aan de hero zonder tekst.

## 1.6.7

Voorraad: artikelen uit een webshop zonder voorraadbeheer stonden overal als "niet op voorraad".

- **Oorzaak**: aquatechshop.nl bewaart bij veel producten geen aantal (alleen de status "op voorraad").
  `fromRestV3` geeft dan `stockQty: null`, het artikel kwam met stand 0 in Aquatech en de shop, de
  winkelwagen en de groothandel rekenden `stand - gereserveerd > 0`.
- **Oplossing** (migratie 47, `stock_items.stock_managed`): een artikel zonder voorraadbeheer
  (`stock_managed = 0`) volgt de status van het gekoppelde webshopproduct (`shop_products.in_stock`) in
  `storefront-data.js` (`stockOf`) en `web-orders.js` (`priceCart`). Een import zonder aantal zet het zo; de
  migratie zet bestaande gekoppelde artikelen zonder stand, boekingen en gezien webshopaantal ook zo.
  Een ontvangst of telling (`stock.book`, delta > 0 of soort `telling`) of een aantal in de webshop
  (`shop-sync.js`) zet `stock_managed` aan; een verkoop (afboeking) niet. Aquatech blijft de bron voor
  de voorraad zodra die wordt bijgehouden.
- Test: `shopsync.test.js` (webshop zonder voorraadbeheer).

## 1.6.6

Snelheid (deel 2): databasequery's, zonder andere functionaliteit.

- **Gemeten**: queries per verzoek voor 55 routes en de achtergrondtaken op een met testdata gevulde
  omgeving (geen N+1, hoogstens 9 queries per verzoek, de shop 0 dankzij de bestaande caches), en alle
  993 verschillende SQL-opdrachten uit de testsuite langs het queryplan van SQLite. Wat overbleef aan
  tabelscans zit in zeldzame paden (gebruiker of omgeving verwijderen) of alleen in tests.
- **Winkelwagen en afrekenen** (`webshop/web-orders.js`, `priceCart`): het gereserveerde aantal wordt per
  artikel in de wagen via de index opgezocht, in plaats van eerst alle reserveringen van de omgeving op te
  tellen. Elke weergave van de winkelwagen en elke herberekening van het totaal doet dit.
- **Hoofdartikel openen** (`artikelen/stock.js`, `listRows` met `parentId`): de reserveringen en het
  aantal werkorders tellen alleen voor de varianten van dat artikel.
- **Webshopkoppeling** (`webshop/shop-sync.js`): bij het terugschrijven van alleen gewijzigde artikelen
  (na elke voorraadmutatie) en bij *In webshop zetten* geldt hetzelfde: gereserveerd per artikel via de index.
- **Inloggen** (migratie 46, `users_login_name`): gewone index op `users.username`. Een inlogpoging
  zonder treffer in de organisatie zoekt een testaccount op naam over alle omgevingen
  (`store.loginTenantOfTestAccount`); zonder index las PostgreSQL daarvoor elke gebruiker.
- **Tests**: de migratietest controleert dat de nieuwe index er is en dat gebruikersnamen uniek per
  organisatie blijven. Bestaande tests voor gereserveerd/beschikbaar, varianten en de winkelwagen
  dekken de herschreven query's; dezelfde uitkomst is ook gecontroleerd met een meting op 900 artikelen
  en 4.000 reserveringen per omgeving (SQLite en PostgreSQL).

## 1.6.5

Beveiligingsronde en snelheid (deel 1), zonder andere functionaliteit.

- **Beveiliging, metadata** (`uitvoering/photos.js`, `inspectImage`): naast JPEG gaan nu ook bij PNG
  (`tEXt`, `zTXt`, `iTXt`, `eXIf`, `tIME`) en WebP (`EXIF`, `XMP `, plus de vlaggen in `VP8X`) de
  metadata eruit. Geldt voor werkorderfoto's, meldingen, artikelafbeeldingen (ook overgenomen uit de
  oude webshop en daarna openbaar in de shop) en afbeeldingen van de shop. Beelddata blijft byte voor
  byte gelijk; een onvolledig PNG- of WebP-bestand (blok buiten het bestand, geen IEND) wordt geweigerd.
- **Beveiliging, limieten** (`beveiliging/auth.js`, `clientKey`): limieten per bezoeker tellen bij IPv6
  per /64-netwerk in plaats van per adres. Een IPv6-aansluiting heeft een heel /64-blok, dus per adres
  tellen liet elke limiet (inloggen, registreren, bestellen, openbare links, AI) omzeilen door steeds
  een ander adres te gebruiken. IPv4 blijft per adres, ook in IPv6-vorm (`::ffff:a.b.c.d`). `remoteIp` (auditlog) is ongewijzigd.
- **Snelheid** (`platform/image-cache.js`): artikelfoto's (`/winkel/artikelfoto/`, `/api/stock/images/`)
  en shopafbeeldingen (`/winkel/media/`) komen na de eerste keer uit het geheugen (LRU, 48 resp. 24 MB,
  10 minuten). Scheelt per foto een databaserondgang met de volledige afbeelding (bij Supabase over het
  netwerk, en de synchrone databaselaag houdt de server zolang vast) plus het ontsleutelen. Verwijderen
  of opruimen haalt de afbeelding ook uit het geheugen, net als het leegmaken, vullen met testdata of verwijderen
  van een omgeving (`forgetImages` in server.js).
- **Tests**: PNG/WebP met tekst, EXIF en XMP; `clientKey` en de inloglimiet met wisselende IPv6-adressen
  in één /64; cache (grenzen, verlopen, per omgeving) en een verwijderde artikelfoto komt niet meer uit
  het geheugen.

## 1.6.4

Afbeeldingen overnemen uit de webshop: duidelijker over hergebruik.

- **Onderzoek**: de import bewaart al elke foto één keer (SHA-256 van de inhoud, unieke index
  `item_images_hash`, en elk adres wordt per run één keer opgehaald). Een steekproef van de oude
  webshop (producten en variaties) gaf geen verschillende bestanden met dezelfde foto.
- **Server** (`artikelen/item-images.js`, `importFromShop`): het resultaat bevat nu `stored`, het aantal
  echt nieuw bewaarde afbeeldingen (`imported`/`reused` tellen artikelen).
- **Frontend** (`artikelen/artikelen.js`): de melding noemt gekoppelde artikelen en nieuw bewaarde afbeeldingen, zodat
  "882 overgenomen" niet meer als 882 kopieën leest.
- **Tests**: 30 artikelen over meerdere porties met drie adressen met identieke inhoud geven één afbeelding.

## 1.6.3

Vervolg op 1.6.2 (inkoopprijzen en FIFO).

- **Server** (`artikelen/stock-costs.js`, `issuedCost`): een retour met een herleidbare bron
  (eigen bron zoals `bestelling:<nr>`/`verbruik:<id>`, of een werkorder) waarvan de afboeking geen
  kostregels heeft, krijgt een onbekende inkoopprijs in plaats van de actuele prijs (nooit raden).
  Alleen een retour met een algemene bron zonder werkorder valt terug op de actuele inkoopprijs.
- **Review**: `.coderabbit.yaml` vermeldt dat de software in ontwikkeling is; gegevens van vóór een
  migratie hoeven geen speciale afhandeling.

## 1.6.2

Inkoopprijzen met historie, voorraadlagen (FIFO) en een margerapportage in de webshopmodule.

- **Server** (migratie 45 in `database/db.js` en `database/pgschema.js`): tabellen `stock_cost_prices`
  (prijshistorie: elke nieuwe inkoopprijs is een eigen regel met *geldig vanaf*; `stock_items.cost_price` = de
  actuele), `stock_layers` (elke ontvangst is een laag met zijn inkoopprijs en wat er nog over is),
  `stock_cost_entries` (per mutatie welke laag tegen welke prijs is gebruikt) en `web_sale_lines` (verkoopregels
  van de webshop). De bestaande voorraad wordt één beginlaag tegen de huidige inkoopprijs (leeg = onbekend).
  `artikelen/stock-costs.js`: elke mutatie (`stock.book`) gaat langs de lagen; afboeken gebruikt de oudste laag
  eerst (FIFO), een retour komt terug tegen de prijs van de oorspronkelijke afboeking (bron of werkorder), een
  tekort (negatieve stand) tegen de actuele prijs, en lagen die niet met de stand kloppen worden rechtgezet
  (beginstand). Een onbekende prijs wordt nooit geraden. Nieuwe routes `POST /api/stock/items/:id/cost-prices`
  (`{ price, validFrom, note }`, niet in de toekomst) en `PUT /api/stock/items/:id/layers/:layerId`
  (`{ unitCost }`, alleen een laag met onbekende prijs of de beginstand; wat al uit die laag is afgeboekt gaat
  mee). Een ontvangst kan `unitCost` meekrijgen; een andere prijs dan de actuele wordt de nieuwe inkoopprijs. Een
  andere inkoopprijs in het artikelformulier komt ook in de historie.
- **Rapportage** (`webshop/web-sales.js`, `GET /api/admin/webshop-report?from&to&interval&lines=1`, alleen
  beheerders): omzet artikelen excl. btw (zonder verzendkosten), inkoopwaarde uit de lagen, brutowinst en marge,
  per dag/week/maand, per artikel en per webshopcategorie, plus de voorraadwaarde nu (FIFO). Verzonden
  bestellingen en afgeronde retouren worden bij elke rapportage aangevuld (ook die van vóór deze versie, met
  onbekende inkoop); een retour zonder terugboeking (beschadigd) laat de inkoop staan. Omzet zonder bekende inkoop
  telt apart als *inkoop onbekend* en niet mee in de marge.
- **Frontend**: tabblad *Rapportage* in Webshopbestellingen (`webshop-bestellingen/rapportage.js|.css`):
  kerncijfers, gestapelde staafgrafiek inkoop + brutowinst, top 10 artikelen en categorieën op brutowinst,
  tabel met alle artikelen en Excel-export (overzicht, per periode, per artikel, per categorie, verkoopregels).
  Artikelen: blok *Inkoopprijs en voorraadlagen (FIFO)* (prijs toevoegen met datum, prijshistorie, lagen met
  *onbekend* en een veld om de prijs in te vullen) en een inkoopprijs bij een ontvangst.
- Testdata: de voorraad krijgt vanzelf prijshistorie, lagen en kostregels; `web_sale_lines` staat in
  `NO_TESTDATA` (een testomgeving heeft geen webshop). Tests: `stock-costs.test.js`.

## 1.6.1

Groothandelsvenster in de webshop: snelbestellijst, bestellen op artikelcode, staffelkorting en verpakkingseenheden.

- **Server** (migratie 44 in `database/db.js` en `database/pgschema.js`): `users.wholesale` en
  `users.wholesale_discount` (vaste korting in %, 0-50) en per artikel `stock_items.order_pack_size`,
  `order_min_qty` en `price_tiers` (JSON `[{ minQty, discountPct }]`, hoogstens 5). Een groothandelsklant is
  altijd een zakelijke klant: `PATCH /api/admin/users/:id` met `wholesale` weigert (400) een particuliere klant,
  en particulier maken wist de vlag en de korting. Artikelen: `packSize`, `orderMinQty` (wordt een veelvoud van
  de eenheid) en `priceTiers` in `POST/PUT /api/stock/items`. Rekenregels in `webshop/wholesale.js`
  (zuivere functies): de stukprijs is de zakelijke prijs min de **hoogste** van staffelkorting (voor dat aantal) en
  vaste klantkorting (niet opgeteld); `priceCart` krijgt `wholesale: { discountPct }` mee, meldt per regel
  `packProblem` en laat `place` een aantal dat niet past weigeren (409). De voorwaarden gelden alleen voor
  groothandelsklanten. Winkelwagenlimiet: 60 regels en 9999 stuks per regel (was 40 en 99; de cookie wordt op
  3600 tekens begrensd, `addCartLines`/`fitCart`).
- **Webshop** (`webshop/storefront-wholesale-pages.js`, `storefront-wholesale.js`): `/winkel/groothandel/`
  (alleen voor een ingelogde groothandelsklant, anders 404 of naar inloggen; kopje Groothandel in het menu) met
  de **snelbestellijst** (alle artikelen en varianten, zoeken/filteren in de browser, één knop *Alles in
  winkelwagen*), **bestellen op artikelcode** (plakken uit Excel: tab, `;`, `x` of spatie als scheiding, kopregel
  overgeslagen, dubbele codes opgeteld, onbekende codes gemeld) en **opnieuw bestellen** (laatste 5 bestellingen).
  Alle acties posten naar hetzelfde adres (veld `action`), aantallen worden naar boven afgerond en gemeld. De
  winkelwagen toont de toegepaste korting en de voorwaarde per regel.
- **Frontend**: `beheer/beheer.js` (Groothandel-vakje + vaste korting bij een zakelijke klant) en
  `artikelen/` (velden Verpakkingseenheid, Minimale afname en Staffelkorting, invoer `50:10, 100:15`).
- Testdata: testklant `klant5` is groothandelsklant (5% vaste korting), elk vijfde artikel heeft verpakkingseenheid 10
  en staffels.
- Tests: `wholesale.test.js` (rekenregels, plakken, rechten, andere organisatie, afronden, korting, afrekenen
  blokkeren, opnieuw bestellen).

## 1.6.0

Zakelijke klanten in de webshop: aanvragen, goedkeuren en prijzen excl. btw in de hele shop.

- **Server** (migratie 43 in `database/db.js` en `database/pgschema.js`): kolommen `users.company_name`,
  `kvk_number`, `vat_number` en `business_request` (`aangevraagd` = open aanvraag). `webshop/business-profile.js`
  controleert en normaliseert bedrijfsnaam (verplicht), KvK-nummer (8 cijfers) en btw-nummer (optioneel,
  formaat via `vat.js`; geen VIES of KvK-API). `store.businessProfile`/`saveBusinessProfile`; `createShopCustomer`
  neemt `business` aan. Goedkeuren/afwijzen = `PATCH /api/admin/users/:id` met `customerGroup` (sluit de
  aanvraag); bedrijfsgegevens met `companyName`/`kvkNumber`/`vatNumber` (400 met `field` bij een fout). De
  klantgroep `zakelijk` is de vlag waar een latere groothandelsfunctie op voortbouwt.
- **Webshop** (`webshop/`): registreren met het vakje *Zakelijke klant* + bedrijfsgegevens (aanvraag, tot
  goedkeuring particulier); `POST /winkel/account/zakelijk/` vraagt een zakelijk account aan vanaf *Mijn account*
  (alleen ingelogd, met de `Sec-Fetch-Site`-controle van de andere accountformulieren). Voor een zakelijke klant tonen alle
  pagina's (lijsten, zoeken, product, varianten, voettekst) de zakelijke prijs excl. btw met de regel
  *incl. btw €…* (`priceBusiness`/`priceBusinessIncl` in de catalogus uit `business_price`, anders de
  verkoopprijs); die pagina's krijgen `Cache-Control: private, no-store`. Afrekenen vult bedrijfsnaam en
  btw-nummer vooraf in. Winkelwagen, afrekenen en factuur rekenden al excl. btw (1.4.8) en blijven gelijk.
- **Frontend** (`beheer/beheer.js`): cel *Klantgroep* met keuze particulier/zakelijk, de knop
  *Bedrijfsgegevens* en bij een open aanvraag *Goedkeuren*/*Afwijzen*.
- Testdata: een zakelijke testklant en een klant met een openstaande aanvraag.
- Tests: `business-customers.test.js` (aanvragen, goedkeuren/afwijzen, prijzen per bezoeker, rechten, andere
  organisatie, vooraf invullen bij afrekenen).

## 1.5.9

Samenvoegen van artikelen terugdraaien.

- **Server** (`artikelen/stock.js`, migratie 42 in `database/db.js` en `database/pgschema.js`): tabel
  `stock_merges` met per samenvoeging een momentopname (de webshopkoppeling van elk artikel; verder
  verandert samenvoegen niets aan een artikel). `GET /api/stock/items/:id/unmerge` toont wat er gebeurt,
  `POST /api/stock/items/:id/unmerge` (recht `voorraad`) maakt van de varianten weer losse artikelen
  (id, code, omschrijving, prijzen, voorraad incl. latere boekingen en afbeelding blijven), zet de
  webshopkoppeling terug (niet als het product inmiddels aan een ander artikel hangt) en haalt het
  hoofdartikel weg. Een na het samenvoegen bijgemaakte variant gaat weg (met boekingen: gearchiveerd).
  Is het hoofdartikel aan een webshopproduct gekoppeld, dan weigert de server (409). Samengevoegd onder
  1.5.8 (zonder logboek): de varianten worden losgemaakt, webshopkoppelingen komen niet terug.
- **Frontend** (`artikelen/`): knop *Samenvoeging ongedaan maken* onder Varianten van een hoofdartikel,
  met een bevestiging die de artikelen noemt.
- Testdata: een samengevoegd hoofdartikel (Verloopstuk) met logboek.
- Tests: terugdraaien via de API (rechten, andere organisatie, geblokkeerd, voorraad na samenvoegen),
  zonder logboek en met een later bijgemaakte variant.

## 1.5.8

Losse artikelen samenvoegen tot één variabel artikel.

- **Server** (`artikelen/stock.js`, `artikelen/variant-suggestions.js`): `GET /api/stock/merge-suggestions`
  (recht `voorraad`, één query met alleen de nodige kolommen) groepeert losse artikelen waarvan de
  omschrijving alleen in een maat of kleur verschilt en die dezelfde eenheid, btw en omzetgroep hebben
  (dubbele maten vallen af). `POST /api/stock/merge { ids, code, name, attributeName, values }` maakt in
  één transactie een nieuw hoofdartikel en zet de gekozen artikelen eronder (`parent_id`,
  `variant_values`). Geen migratie: een variant is al een gewoon voorraadartikel.
- **Niets gaat verloren**: id, code, voorraad, prijzen, minimum, afbeelding, boekingen en reserveringen
  van elk artikel blijven; werkorders, offertes, facturen en bestellingen verwijzen nog naar dezelfde
  code. Het hoofdartikel neemt eenheid, btw, omzetgroep en prijs van het eerste artikel (op code) en
  de eerste afbeelding over. Artikelen met verschillende eenheid, btw of omzetgroep, gearchiveerde
  artikelen en artikelen die al hoofdartikel of variant zijn worden geweigerd (409); een id van een
  andere organisatie is 404. Audit: `voorraad_samengevoegd`.
- **Webshop**: een apart aan een webshopproduct gekoppeld artikel verliest die koppeling (een variant
  hoort bij een variatie); daarna zet *In webshop zetten* het hoofdartikel als één variabel product
  in de webshop. Het oude webshopproduct blijft staan tot je het daar weghaalt.
- **Frontend** (`artikelen/merge.js`): knop *Samenvoegen tot variabel artikel* bij Artikelen. Stap 1:
  voorstellen (één klik) of zelf artikelen aanvinken; stap 2: controle met code, omschrijving, kenmerk,
  waarde per artikel en een overzicht van wat er verandert; daarna opent het nieuwe hoofdartikel.
- Staat "Webshop bepaalt de artikellijst" aan (standaard bij een gekoppelde webshop), dan weigert het samenvoegen (409) artikelen die aan een webshopproduct hangen: de volgende synchronisatie zou de varianten archiveren en hun reserveringen wissen.
- Webshopsync (`shop-sync.js`, `matcher`): een variant koppelt alleen nog aan een variatie, niet meer opnieuw aan een los product met dezelfde sku.
- Tests: `test/merge-articles.test.js`.

## 1.5.7

Afbeeldingen bij artikelen: uploaden, overnemen uit de oude webshop en tonen in de eigen shop.

- **Opslag** (migratie 41, `db.js` + `pgschema.js`): tabel `item_images` (versleuteld via
  `vault.sealBytes`, AAD `<tenant>:artikel-afbeelding:<id>`, `content_hash` SHA-256 zodat artikelen
  met dezelfde foto één afbeelding delen, `source_url`) en kolom `stock_items.image_id`.
  Verweesde afbeeldingen worden opgeruimd (`prune`); index `stock_items (tenant_id, image_id)`.
- **Server** (`artikelen/item-images.js`): `PUT|DELETE /api/stock/items/:id/image` (recht
  `voorraad`, eigen `express.json` van 8 MB, type op inhoud gecontroleerd, EXIF weg),
  `GET /api/stock/images/:id` (voorbeeld in het beheer) en het overnemen uit de webshop:
  `GET /api/stock/images-import` (aantal nog te doen) en `POST /api/stock/images-import
  { after }` (porties van 25 artikelen, elk adres één keer opgehaald; alleen https en
  openbare adressen via `netguard.publicAddress` + `pinnedFetch`, geen omleidingen, 4 MB,
  time-out 10 s). Eenmalig en herhaalbaar: alleen artikelen zonder eigen afbeelding komen
  aan bod, mislukte adressen worden gemeld en bij de volgende keer opnieuw geprobeerd.
  `pinned-fetch.js`: `readBytesLimited`.
- **Shop**: `winkel/artikelfoto/<id>` (openbaar, onraadbaar id, immutable cache, eigen limiet van 1200 per minuut per bezoeker);
  `storefront-data.js` (`imageOf`) geeft de eigen afbeelding voorrang boven het adres van het
  webshopproduct, een variant zonder afbeelding gebruikt die van het hoofdartikel.
- **Frontend** (`artikelen/item-images.js`): verkleinen in de browser (max. 1200 px), uploadveld in
  het formulier Nieuw voorraadartikel, blok Afbeelding op het artikel en de knop *Afbeeldingen uit
  webshop* met voortgangsbalk. Layout: de knoppen onder aan de formulieren (`.row.actions`) staan
  los van de velden (de `<datalist>` tussen de rijen brak de afstandsregel).
- **Mediabibliotheek**: tabblad *Afbeeldingen* bij Artikelen (`GET /api/stock/images`, twee queries,
  geen inhoud): raster met alle afbeeldingen + de artikelen die ze gebruiken, zoeken, en de lijst
  met artikelen zonder afbeelding; klik opent het artikel.
- Testdata: het testartikel *Tuinslang* heeft een afbeelding. Tests: `test/item-images.test.js`.

## 1.5.6

Het adres is niet meer met de hand te wijzigen: alleen postcode, huisnummer en toevoeging zijn invulbaar.

- **Frontend**: `shared/address-lookup.js` zet het adresveld (`data-address-lookup`) op
  alleen-lezen. Een treffer vult het in; geen treffer, een ongeldige toevoeging of een
  storing maakt het veld leeg, toont een duidelijke melding (zonder "vul het zelf in") en
  blokkeert het versturen van het formulier (`hasProblem`, `submit` in de capture-fase).
  Een bestaand adres blijft gewoon zichtbaar. Afrekenen: straat en woonplaats zijn
  alleen-lezen voor land NL (bewerkbaar voor andere landen) en bestellen kan pas met een
  gevonden adres.
- **Server**: `createAddressGuard` + `requireVerifiedAddress` (`platform/address-lookup.js`):
  een gewijzigd adres moet precies kloppen met wat PDOK bij postcode + huisnummer
  (+ toevoeging) geeft, anders 400 `invalid_address` (bij een PDOK-storing 503
  `address_unavailable`). Een ongewijzigd ouder adres blijft opgeslagen kunnen worden.
  Toegepast op offerte (POST/PUT), werkorder (POST/PUT), factuur (POST/PUT), debiteur
  (PUT) en melding in het portaal (POST). Afrekenen: bij land NL en DPD worden straat,
  postcode en woonplaats uit PDOK gehaald (`resolveParts`); invoer uit de browser wordt
  vervangen of geweigerd.
- Tests: `test/helpers/pdok-fake.js` (gedeelde nagebootste PDOK); testadressen in de
  bestaande tests hebben nu een postcode.

## 1.5.5

Adres invullen via postcode en huisnummer (PDOK Locatieserver, BAG, gratis en zonder sleutel).

- **Afrekenen zonder knop**: een ander land of een btw-nummer werkt het totaal en de
  verzendopties op de achtergrond bij (`refreshTotals` in `storefront-checkout.js`, verzoek
  `action=update` met alleen land, methode en btw-nummer); de knop *Totaal bijwerken* is
  met script verborgen en blijft zonder script werken. Bestellen tijdens een berekening
  wacht tot het totaal klopt.

- **Server**: `platform/address-lookup.js` (`createAddressLookup`, `registerAddressRoute`)
  vraagt PDOK (vast adres, geen invoer van een tenant) en onthoudt uitkomsten 24 uur
  (max. 2000); time-out 4 s, storing → 502 `unavailable`, ongeldige invoer → 400.
  Route `GET /api/address-lookup` (login, 60 per minuut per gebruiker/IP) en in de
  shop `GET /winkel/adres/` (30 per minuut per IP). De browser praat dus alleen met
  de eigen server: de CSP van de app blijft ongewijzigd; die van de shop kreeg
  `connect-src 'self'`. Tests vervangen PDOK via `createApp({ addressFetch })`.
- **Frontend**: één gedeelde component `shared/address-lookup.js`
  (`AddressLookup.attach` voor losse velden, `enhance`/`enhanceAll` voor elk element
  met `data-address-lookup`): debounce 400 ms, postcodecontrole, melding in een
  `role="status"` / `aria-live="polite"`, veld blijft bewerkbaar. Toegevoegd aan
  offertes (klant en bedrijfsprofiel), werkorders, facturen (klant en debiteur) en
  het meldformulier van het portaal.
- **Webshop**: afrekenen heeft postcode boven straat, met (alleen met script)
  huisnummer en toevoeging; alleen voor land NL. `layout()` accepteert meerdere scripts.

## 1.5.4

Verbeteringen aan de eigen webshop en de plaats van de bestellingen.

- **Webshopbestellingen onder Verkoop**: nieuwe module `webshop-bestellingen`
  (recht `beheer`, zijbalkgroep Verkoop) met de tabbladen Bestellingen en
  Retouren; ze zijn uit Beheer gehaald. De scripts `beheer/bestellingen.js` en
  `beheer/retouren.js` worden hergebruikt.
- **Afrekenen**: `afrekenen.js` werkt bij een andere verzendmethode het
  overzicht, het totaal en het verwachte totaal (`expectedTotal`) direct bij
  uit gegevens die de server per beschikbare methode meegeeft (`summaries`).
  Een ander land of btw-nummer rekent de pagina opnieuw door; zonder script
  blijft de knop *Totaal bijwerken*. Verzendkosten krijgen "incl. btw" of
  "excl. btw" (zakelijk) in de omschrijving; de berekening (21% over de
  verzendkosten, bij verlegging 0%) is ongewijzigd.
- **Productkaarten**: label "N varianten" bij een hoofdartikel met varianten;
  prijs en voorraadregel staan in `.product-foot` onderaan de kaart. Op de
  productpagina staat het aantal varianten bij de naam van de keuzelijst.
- **Retouren, klant**: formulier met opgemaakte keuzelijst en aantalveld
  (leeg met placeholder 0), eerdere retouren als kaarten met statuslabel.
  Een **afgewezen** retour telt voortaan mee in `COUNTING` (web-returns.js):
  die artikelen kunnen niet opnieuw worden ingediend (409, ook via de API);
  alleen een ingetrokken retour geeft ze weer vrij.
- **Retouren, Beheer**: artikelnaam en artikelnummer onder elkaar, tekstvak en
  knoppen in de stijl van Beheer.
- **Mededelingenbalk**: nieuw veld `notice.color` (sleutel uit
  `NOTICE_COLORS`: paars, donkerblauw, groen, turquoise, oranje, rood, grijs;
  de CSP van de shop staat geen inline stijl toe, dus een vaste lijst met
  klassen `kleur-<sleutel>` en leesbare achtergronden). Een onbekende
  waarde valt terug op paars.

## 1.5.3

Online betalen in de eigen webshop via Mollie (stap 8 van de webshop-roadmap).

- **Betaalwijze bij het afrekenen**: online (iDEAL, kaart en wat in Mollie
  aan staat) en/of op rekening. Instelling `shopPayment` (`online`,
  `publicUrl`, `onAccount` iedereen | zakelijk | nooit, `holdHours`) en
  geheim `mollieApiKey` (versleuteld, alleen hoofdtenant, Beheer > Webshop >
  Betalen). Zonder online betalen blijft op rekening bestellen werken.
- **Mollie-client** `webshop/mollie.js` (API v2: betaling aanmaken en
  opvragen, `Idempotency-Key` per poging); tests gebruiken
  `createApp({ mollieFetch })` en `test/helpers/mollie-fake.js`.
- **Betaalstroom** `webshop/web-payments.js`: de bestelling krijgt
  `data.pay` (open, betaald, mislukt, verlopen). Betaalpagina via
  `bestelling/<id>/betalen/` (nieuwe betaling als de vorige mislukte),
  webhook `POST mollie/webhook/<bestelling>/` (alleen het id komt mee; de
  uitkomst, het bedrag en de bestelling uit de metadata controleren we bij
  Mollie zelf) en terugkeer `?betaald=1` die de stand opvraagt. De overgang
  naar betaald gebeurt één keer (`web-orders.changePay`, in een transactie).
- **Bevestigingsmail** van een online bestelling gaat pas na de betaling;
  de factuur van een online betaalde bestelling ontstaat al bij de betaling
  (definitief en betaald, en zo ingesteld per mail naar de klant). Een
  een afrondingsverschil tussen bestelling en factuur wordt in de prijs van een
  gewone artikelregel verwerkt (geen aparte regel), zodat het factuurbedrag en
  de btw gelijk zijn aan wat de klant betaalde. Annuleren van een bestelling met een
  definitieve factuur maakt meteen een creditnota (`onCancelled`).
- **Verzenden pas na betaling** (409 bij een onbetaalde online bestelling);
  een onbetaalde online bestelling houdt de voorraad vast en vervalt na `holdHours`
  (`app.locals.webPaymentsExpire`, elk uur); betaald na annuleren geeft
  `refundNeeded` en een waarschuwing in Beheer (terugboeken via Mollie).
- Beheer: formulier Betalen, betaalstatus in de bestellijst en het detail.

## 1.5.2

Juridische pagina's in de eigen webshop (stap 7 van de webshop-roadmap).

- **Standaardpagina's** `pagina/algemene-voorwaarden/`, `pagina/privacyverklaring/`
  en `pagina/herroepingsrecht/` (met modelformulier), teksten in
  `webshop/legal-pages.js` met de bedrijfsgegevens uit de contactblokken. Een
  eigen pagina met dezelfde naam uit Beheer gaat voor. Links staan altijd in de
  voet (`foot-legal`).
- **Akkoord bij afrekenen**: verplicht vinkje (`terms`) met links naar de
  drie pagina's; `web-orders.place` weigert zonder akkoord (400, veld `terms`)
  en bewaart `data.consent` `{ terms, at }`.
- Bevestigingsmail van de bestelling noemt het herroepingsrecht (consument,
  14 dagen) en waar de voorwaarden staan.
- Beheer > Webshop-inhoud > Pagina's: knoppen om de standaardtekst van de
  drie pagina's te openen en aan te passen (`defaults.legal`).
- Testhulp `postCheckout` stuurt standaard `terms: 'ja'` mee.
- Testdata: een afspraakreactie in het verleden zonder vaste dag viel om zodra
  het later op de dag was dan het geplande tijdstip (`Invalid time value`); die
  krijgt nu het tijdstip van het vullen.

## 1.5.1

Retouren in de eigen webshop (stap 6 van de webshop-roadmap).

- **Retour aanvragen** door de klant op de bestelpagina
  (`/winkel/bestelling/:id/`, blok *Retourneren*): artikelen en aantallen
  kiezen, een reden (niet meer nodig, verkeerd besteld, defect, anders) en
  een toelichting. Kan binnen 14 dagen na verzending (`RETURN_DAYS`), alleen
  voor de eigen bestelling en nooit meer dan er is verzonden min wat al in
  een lopende of afgeronde retour zit. Een aangevraagde retour kan de klant
  intrekken. Formulier-POST's `bestelling/:id/retour` en
  `…/retour/:retourId/intrekken` met `Sec-Fetch-Site`-controle en limiet per
  IP (20 per uur).
- **Beheer > Webshopretouren** (`beheer/retouren.js`, API
  `/api/admin/web-returns`): goedkeuren, afwijzen (met verplichte reden),
  *Retour ontvangen en afronden* en Excel-export. Bij afronden gaan de
  artikelen terug op voorraad (`stock.book`, soort `retour`, bron
  `retour:<nummer>`) tenzij je dat uitzet (beschadigd).
- **Creditnota** (`creditReturn` in `web-order-invoices.js`): bij afronden een
  creditfactuur bij de factuur van de bestelling met alleen de teruggestuurde
  regels (zonder verzendkosten), zo ingesteld meteen definitief en per mail
  verstuurd; boekt de voorraad niet nog eens. Zonder (definitieve) factuur of
  met facturen voor webshopbestellingen uit staat de reden bij de retour en
  kan *Creditnota maken* later opnieuw. Eén creditnota per retour.
- **Mails** (`web-returns-mail.js`): bevestiging aan de klant en melding aan het
  bedrijf bij een aanvraag, het besluit (goedgekeurd met retouradres uit het
  bedrijfsprofiel, of afgewezen met reden) en een bericht bij afronden.
- Tabel `web_returns` (migratie 40, ook in `PG_MIGRATIONS`) met index op
  bestelling en op status; bij verwijderen van een klant wordt `user_id` leeg.
  Nummer `<bestelnummer>-R1`. Zonder testdata (testomgevingen hebben geen
  webshop, zie `NO_TESTDATA`).
- Tests: `test/web-returns.test.js`; de gedeelde opzet van de webshoptests staat
  nu in `test/helpers/webshop-world.js`.
- Een mislukte mail over de afgeronde retour is opnieuw te versturen met
  de knop *Mail opnieuw versturen* (`POST /api/admin/web-returns/:id/completion-mail`).
- Een creditconcept dat bleef staan (ook zonder foutmelding) wordt bij de
  volgende poging alsnog definitief gemaakt, tenzij definitief maken uit staat.

## 1.5.0

Verzendmail en bestelhistorie in de eigen webshop (stap 5 van de
webshop-roadmap).

- **Verzendmail** (`web-orders-mail.js`, `sendShipment`): bij Verzonden krijgt
  de klant een mail dat de bestelling onderweg is, met de volgcode en de
  DPD-link als die er is, of dat de bestelling klaarstaat om op te halen.
  Komt de volgcode later (`POST /api/admin/web-orders/:id/tracking`), dan volgt
  één mail met die code; dezelfde code nog eens geeft geen nieuwe mail. De
  uitkomst staat in `data.shipMail` en in Beheer > Bestellingen. Nieuwe haak
  `webOrders.onTracking` naast `onShipped`.
- **Bestelhistorie** in het klantaccount: `/winkel/bestellingen/` (nieuwe
  knop *Mijn bestellingen* bij Mijn account) met alleen de eigen
  bestellingen (`listForUser`, zonder regels); het detail toont verloop,
  volgcode en factuur. De bevestigingspagina met "Bedankt" verschijnt alleen
  direct na het plaatsen (`?bedankt=1`).
- **Factuur als PDF** voor de klant: `/winkel/bestelling/:id/factuur.pdf`, alleen
  voor de eigen bestelling en alleen een definitieve factuur (geen concept);
  anders 404, zonder sessie het inlogscherm.
- Tests: `test/order-history.test.js`.

## 1.4.9

Facturen en Visma voor bestellingen van de eigen webshop (stap 4 van de
webshop-roadmap).

- **Factuur bij Verzonden** (`backend/src/verkoop/web-order-invoices.js`): zodra
  een bestelling op Verzonden gaat maakt Aquatech er een factuur van
  (`shop_order_id` = `web:<bestelling>`, uniek per omgeving, dus één factuur
  per bestelling; geen migratie nodig). Regels uit de bestelling (excl. btw,
  tarief van de bestelling, verzendkosten als eigen regel), klant als
  debiteur (gekoppeld aan het klantaccount), btw verlegd met vermelding en
  btw-nummer op de factuur. De factuur wordt meteen definitief en boekt
  geen voorraad af (dat gebeurde al bij Verzonden); e-mail (`autoSend`) en
  Visma (`autoSync`) volgen de bestaande haken van definitief maken.
- **Instelling** `invoicing.webOrders` {`enabled`, `finalize`} (standaard
  allebei aan), te zetten in Facturen > Instellingen.
- **Beheer > Bestellingen**: de factuur staat in het detail (link naar
  Facturen); mislukt het maken, dan staat de fout erbij en maakt de knop
  *Factuur maken* (`POST /api/admin/web-orders/:id/invoice`, idempotent) de
  factuur opnieuw. `GET .../web-orders/:id` en de statusroute geven `invoice`
  mee. Betaling blijft op rekening: de factuur wordt handmatig op betaald gezet.
- Haak `webOrders.onShipped(hook)` in `web-orders.js`; fouten in de haak
  laten de verzending ongemoeid.
- Tests: `test/web-order-invoices.test.js`.

## 1.4.8

Btw en prijzen voor particulieren en zakelijke klanten in de eigen webshop
(stap 3 van de webshop-roadmap).

- **Klantgroep** (`users.customer_group`, migratie 39, SQLite en PostgreSQL):
  leeg = particulier, `zakelijk`. Een beheerder zet hem per klantaccount in Beheer >
  Gebruikers (kolom *Klantgroep*, alleen bij klantrollen); `PATCH
  /api/admin/users/:id` met `customerGroup`. Een klant kiest zijn groep niet zelf.
- **Zakelijke prijs** (`stock_items.business_price`, excl. btw, optioneel) bij
  Artikelen; zonder zakelijke prijs geldt de gewone verkoopprijs. Het wordt
  niet naar WooCommerce teruggeschreven.
- **Winkelwagen, afrekenen en bestelling** tonen aan een zakelijke klant de
  prijzen excl. btw met het totaal excl. btw, de btw per tarief en het totaal incl.
  btw (`totalsOf` rekent dan vanuit de bedragen excl.). Bedrijfsnaam is verplicht;
  een optioneel btw-nummer wordt op formaat per EU-land gecontroleerd (`vat.js`).
- **Btw verlegd**: een zakelijke klant met een geldig btw-nummer van het land van
  aflevering, bij bezorging in een ander EU-land dan Nederland, krijgt de bestelling
  (ook de verzendkosten) zonder btw. Het nummer wordt alleen op formaat gecontroleerd,
  niet bij VIES; controleer het nummer zelf voor je de levering factureert. Ophalen
  is altijd een levering in Nederland (gewone btw).
- Bestelling: `customerGroup`, `vat` ({ number, shifted }), regels met `lineExcl`;
  Beheer > Bestellingen toont groep, btw-nummer en verlegging; de Excel-export heeft
  kolommen Klantgroep, Btw-nummer en Btw verlegd; de bevestigingsmail toont de
  totalen excl. btw of *btw verlegd*.
- Beperking: de productlijsten en productpagina's blijven de prijs incl. btw voor
  iedereen tonen (ze zijn voor alle bezoekers hetzelfde); de zakelijke prijs verschijnt
  in de winkelwagen.

## 1.4.7

Verzending in de eigen webshop (stap 2 van de webshop-roadmap): ophalen en
bezorging door DPD.

- **Instelling `shopShipping`** (`webshop/shipping.js`, alleen hoofdtenant, Beheer >
  Webshop en WooCommerce > Verzending): ophalen (gratis, naam en toelichting),
  DPD met tarieven per land en gewichtsklasse, gratis vanaf een bedrag per land en
  een standaardgewicht voor artikelen zonder gewicht. Zonder instelling gelden
  indicatieve startwaarden (DPD Nederland), zodat bestellen blijft werken.
- **Gewicht per artikel** (`stock_items.weight_grams`, migratie 38, SQLite en
  PostgreSQL), in te vullen bij Artikelen; varianten erven het gewicht van het
  hoofdartikel bij aanmaken.
- **Afrekenen**: de klant kiest ophalen (geen adres nodig) of DPD (land, kosten
  of *Gratis*, of de reden waarom het niet kan, zoals te zwaar). De server
  controleert de keuze opnieuw bij het plaatsen en rekent de verzendkosten (21%
  btw) mee in het btw-overzicht en het totaal. Postcode wordt per land gecontroleerd.
- **Bestelling**: `data.shipping` (methode, kosten, gewicht, volgcode), het land
  bij het adres; verzending staat op de bevestigingspagina en in de mail.
- **Track & trace**: bij *Verzonden* (of achteraf, `POST
  /api/admin/web-orders/:id/tracking`) legt de beheerder de DPD-volgcode vast;
  de klant ziet een link naar de volgpagina van DPD. Excel-export heeft kolommen
  Verzending, Verzendkosten en Volgcode.
- Beperking: de verzendkosten gelden voor één btw-tarief (21%); btw per
  klantsoort volgt in 1.4.8.

## 1.4.6

Winkelwagen en bestellen op rekening in de eigen webshop (stap 1 van de
webshop-roadmap).

- **Aan/uit**: instelling `shopOrdering` (Beheer > Webshop en WooCommerce, alleen
  hoofdtenant, standaard uit). Uit = de knop *In winkelwagen* blijft zoals hij was.
- **Winkelwagen** (`storefront-cart.js`): cookie met codes en aantallen, zonder
  script; pagina's `winkelwagen/`, `afrekenen/` en `bestelling/<id>/`. Prijs,
  btw en voorraad komen bij elke pagina en bij het plaatsen opnieuw uit de
  database (`web-orders.js`, `priceCart`), nooit uit de cookie.
- **Bestellen**: alleen ingelogd (inloggen/registreren sturen met `?volgende=afrekenen`
  terug naar het afrekenen). Tabel `web_orders` (migratie 37, SQLite en
  PostgreSQL), nummer `WEB-<jaar>-0001`. Een bestelling reserveert de voorraad
  in `stock_reservations` (`work_order_id` `order:<id>`), dus de beschikbare
  stand in de shop, Artikelen en WooCommerce klopt meteen.
- **Status**: nieuw, verzonden, afgerond, geannuleerd. *Verzonden* boekt de
  artikelen af (bron `bestelling:<nummer>`), *Annuleren* geeft de reservering vrij.
- **Mail** (`web-orders-mail.js`): bevestiging aan de klant en melding aan het
  bedrijfsadres uit het bedrijfsprofiel; een mislukte mail houdt de bestelling
  niet tegen en staat bij de bestelling.
- **Beheer > Webshopbestellingen**: lijst met filter en zoeken, detail, statusknoppen
  en export naar Excel (bestellingen en regels). API `/api/admin/web-orders`.
- Beperking: geen verzendkosten (komen in de volgende stap), alleen aflevering in
  Nederland, betalen alleen op rekening; er is nog geen factuur per bestelling.

## 1.4.5

Voorraadstand in de eigen webshop.

- **Stand**: de shop gebruikt de voorraad uit het systeem (`stock_items.on_hand`
  min de reserveringen voor open werkorders, dezelfde beschikbare stand die naar
  WooCommerce gaat); per variant en bij een hoofdartikel op voorraad als een
  variant dat is. Er gaan nooit aantallen naar de bezoeker, alleen
  *Op voorraad* of *Niet op voorraad*.
- **Filter**: `?voorraad=1` op categorie en zoeken toont alleen wat op voorraad
  is (keuze *Alles / Alleen op voorraad*); de omleiding van `categorie/<slug>`
  naar `categorie/<slug>/` behoudt de querystring.
- **Waarschijnlijke oorzaak 'alles niet op voorraad'** (live shop: 882 regels
  niet, 0 wel op voorraad; de database zelf niet ingezien): mogelijk geen fout in de
  shop, maar nog te controleren op `on_hand`, reserveringen en synchronisatiestatus. Artikelen die uit
  WooCommerce zijn overgenomen krijgen alleen een beginstand als het product
  daar voorraadbeheer heeft (`manage_stock` met aantal) en de koppeling
  voorraad synchroniseert; anders blijft `on_hand` 0 totdat er geteld of
  geboekt wordt bij Artikelen.

## 1.4.4

Beheer: dezelfde layout op elk tabblad.

- `frontend/beheer/beheer.css`: één vaste container. Het zijmenu (zoekveld +
  sectielijst) staat strak links; de inhoud rechts heeft op elke sectie
  dezelfde positie en breedte (max. 1180 px, formulieren niet meer smaller
  dan tabellen). `scrollbar-gutter: stable` voorkomt dat de inhoud
  opschuift als een sectie een scrollbalk krijgt.

## 1.4.3

Artikelen met varianten staan in de webshop als één regel met een keuzelijst.

- **Lijst** (`webshop/storefront-pages.js`, `variantRow`): in categorie en
  zoekresultaat één regel per hoofdartikel met foto, naam, artikelnummer en
  kenmerken, een keuzelijst (naam van het kenmerk, anders *Uitvoeringen*) met
  "N varianten", en rechts prijs incl. btw, voorraad, aantal en een
  winkelwagenknop (nog uitgeschakeld, bestellen volgt). Elders (startpagina,
  uitgelicht) toont de kaart "Vanaf" de laagste prijs.
- **Catalogus** (`storefront-data.js`): `buildCatalog` voegt varianten (`parent_id`)
  samen onder hun hoofdartikel (`products` bevat de hoofdartikelen, `variantProducts`
  de losse varianten); categorietellingen tellen één regel per hoofdartikel. Nog
  steeds één query. Hoofdartikel zonder zichtbare variant komt niet in de shop.
- **Keuze**: `product/<slug>/?v=<artikelnummer>` toont de gekozen variant (ook
  zonder script, met de knop *Kies*); een variant blijft op zijn eigen adres
  bereikbaar met een link naar alle uitvoeringen.
- **Script**: alleen op pagina's met een variantenregel, `assets/varianten.js`
  (eigen bestand, geen inline); de shop-CSP kreeg `script-src 'self'`.

## 1.4.2

De inhoud van de eigen webshop (`winkel/`) is zelf te bewerken in Beheer.

- **Beheer → Integraties → Webshop-inhoud** (`frontend/beheer/webshop-inhoud.js`,
  recht `beheer`): blokken van de startpagina (mededelingenbalk, hero,
  voordelen, merken, zakelijk blok), contactgegevens en tekst in de voet, vaste
  pagina's met een eenvoudige tekst-editor (kop, subkop, vet, cursief, lijsten,
  citaat, links, afbeeldingen) en een afbeeldingenbibliotheek.
- **Concept en publiceren**: wijzigingen zijn eerst een concept; bezoekers zien
  pas wat is gepubliceerd. Een beheerder bekijkt het concept met
  `?voorbeeld=1` op de shop. Concept weggooien en de vorige gepubliceerde
  versie terugzetten kan per onderdeel.
- **Opslag** (`backend/src/webshop/shop-content.js`, migratie 36 in `MIGRATIONS`
  en `PG_MIGRATIONS`): `shop_content` (concept, gepubliceerd, vorige versie, per
  tenant) en `shop_images` (versleuteld met `vault.sealBytes`, type op inhoud
  gecontroleerd, EXIF eruit, geen SVG). Zonder opgeslagen inhoud geldt de
  standaard, die gelijk is aan de shop van 1.4.1.
- **Saneren**: pagina-HTML gaat door een whitelist (alinea's, kopjes, lijsten,
  vet, cursief, citaat, https/mailto/tel-links, eigen afbeeldingen); scripts,
  stijlen en andere attributen verdwijnen. Alle blokvelden worden begrensd.
- **Shop**: nieuwe routes `pagina/<naam>/` en `media/<id>`; de pagina `over-ons`
  uit Beheer vervangt de standaardpagina Over ons. Pagina's met menu of voet
  komen in kop en voet. De webshop-inhoud geldt alleen voor de hoofdtenant
  (andere omgevingen: 404 op de API).
- **Audit**: `webshop_inhoud_*`, `webshop_pagina_verwijderd`,
  `webshop_afbeelding_*`.

## 1.4.1

Uitlijning van de webshop en een eigen pagina Over ons.

- **Uitlijning** (`storefront.css`): de titel van een productkaart heeft een
  vaste hoogte van drie regels (daarna afgekapt, volledige naam in het
  `title`-attribuut), zodat prijs en voorraad op elke kaart op dezelfde lijn
  staan. De regels in de kolommen op de startpagina hebben een vaste hoogte
  (foto 80 px, titel twee regels, prijs en voorraadstand) en liggen daardoor
  naast elkaar op één lijn.
- **Kopbalk**: de lichte streep tussen het menu en de foto (rand onder
  `.shop-head`) is weg. De telefoonlink heeft een `aria-label`, ook als de
  tekst op een smal scherm verborgen is.
- **Over ons** (`webshop/storefront-pages.js` `aboutPage`, route `over-ons/`):
  eigen pagina met de tekst en afbeeldingen van aquatechshop.nl/over-ons/ in
  plaats van een verwijzing naar aquatechservice.nl, in menu en voet.

## 1.4.0

Voorraadbeheer is overal hernoemd naar **Artikelen**; de werking, de opslag en
het recht `voorraad` blijven gelijk.

- **Module**: map `frontend/voorraad/` is `frontend/artikelen/` (`artikelen.js`,
  `artikelen.css`), adres `artikelen/`. De oude adressen `voorraad`, `voorraad/`
  en `voorraad/…` (met querystring) sturen relatief door naar `artikelen/…`.
- **Backend**: `backend/src/voorraad/` is `backend/src/artikelen/`. API
  (`/api/stock…`), tabellen, recht en module-sleutel `voorraad` (instelling
  `modules`) blijven ongewijzigd, zodat bestaande rollen en instellingen
  blijven werken.
- Teksten en verwijzingen aangepast in de rolomschrijving, werkorders,
  planner, Beheer → Webshop, facturen en de artikelkiezer.

## 1.3.9

Beheer en de zijbalk zijn overzichtelijker ingedeeld; niets verandert aan de
werking of de opslag.

- **Beheer**: de tabbladen en het lange tabblad *Instellingen* zijn vervangen
  door een zijmenu met zes groepen (Overzicht, Organisatie & gebruikers,
  Modules, Integraties, Toegang & beveiliging, Systeem). Elke sectie heeft een
  eigen pagina en adres (`beheer/#mail`, `#ai`, `#access`, `#modules`,
  `#outsourcing`, `#season`, `#security`, `#backup`; de overige behouden hun
  naam). `#settings` opent *Modules aan/uit*. Zoekveld *Zoek instelling* filtert
  op naam en trefwoorden. Op een smal scherm klapt het menu uit. Nieuw bestand
  `beheer/indeling.js` met de indeling.
- **Eigen webshop** (`storefront`, `shopPlanner`): staan nu bij *Webshop en
  WooCommerce* in plaats van onder *Toegang*, in een eigen formulier `#s-shop`.
- Verwijzingen in meldingen en docs (Beheer → Integraties → E-mail, → Webshop,
  → Modules → Uitbesteden) en links in Offertes en Uitbesteden aangepast.
- **Zijbalk**: modules staan in inklapbare groepen *Ontwerpen*, *Verkoop*
  (incl. Klantdossiers) en *Uitvoering*; Nieuws staat bovenaan, Artikelen
  (voorheen Voorraadbeheer, alleen de zichtbare naam; de rest volgt in 1.4.0)
  los eronder. De groep met de huidige pagina staat open, de rest onthoudt de
  gebruiker. Ingeklapte zijbalk toont alle iconen. `navGroup` in
  `dashboard/modules.js` kiest de groep.

## 1.3.8

De webshop (`winkel/`) heeft de opzet van aquatechshop.nl als basis, en een
verouderd stijlbestand in de browser kan de shop niet meer breken.

- **Cache**: elke link naar CSS, logo en afbeeldingen van de shop draagt
  `?v=<versie>` (`assetUrl` in `storefront-pages.js`). Met versie een jaar
  `immutable`, zonder versie 5 minuten (was 24 uur zonder versie, waardoor een
  oude CSS na een uitrol bleef hangen).
- **Header**: mededelingenbalk, klantenservicenummer, groene knop *Product
  zoeken* met uitklapmenu, *Over ons* en de hoofdgroepen. Alleen CSS, geen scripts.
- **Startpagina**: foto met kop, assortimentsbalk (horizontaal scrollbaar, met
  een productfoto per hoofdgroep), *Populaire producten*, drie kolommen met
  producten per hoofdgroep, voordelen, merken en een oproep voor een zakelijk
  account (knop naar registreren). Afbeeldingen staan in `webshop/assets/`.
  Uitgelichte producten worden aangevuld met producten zonder voorraad als er te
  weinig op voorraad zijn, zodat de startpagina nooit zonder plaatjes is.
- **Voet**: kvk, adres, contact, account en betaalmethoden. Productpagina heeft
  een uitgeschakelde knop *In winkelwagen*; echt bestellen volgt in een
  volgende stap.

## 1.3.7

Accounts in de webshop zijn de accounts van de planner: registreren of inloggen
in `winkel/` maakt of gebruikt een account met de rol klant, met dezelfde
sessie als de rest van de app. Geen aparte shop-accounts.

- **Webshop** (`webshop/shop-accounts.js`, `storefront-account-pages.js`):
  pagina's `inloggen/`, `registreren/`, `account/` en formulieren (POST, zonder
  scripts; CSP ongewijzigd). Inloggen met gebruikersnaam of e-mailadres, alleen
  in de tenant van de shop; registreren maakt een klant (gebruikersnaam
  afgeleid van het e-mailadres, `store.createShopCustomer`), logt meteen in en
  weigert een tweede account met hetzelfde e-mailadres. Beveiliging: limiet per
  IP (inloggen 20 per 15 min, registreren 5 per uur), blokkering per
  gebruikersnaam zoals het gewone inlogscherm, verborgen valstrikveld,
  `Sec-Fetch-Site`-controle, wachtwoordbeleid van de app, auditlog
  (`ingelogd`/`klant_geregistreerd` met `via: winkel`). Mijn account heeft knoppen
  *Naar de planner*, *Mijn portaal* en *Mijn profiel*.
- **Kopje Planner** in de navigatie van de shop (instelling `shopPlanner`,
  standaard aan, Beheer → Instellingen → Toegang, alleen hoofdtenant): zonder
  account een aanmeldformulier met alleen naam, e-mail en wachtwoord, daarna
  direct naar de planner; met account meteen naar de planner. Uit = kopje
  verborgen en `planner/` geeft 404.
- **Database**: migratie 35 (index `users (tenant_id, email)`), ook in
  `PG_MIGRATIONS`. `store.accountIdsByEmail`, `loginNameFor`.

## 1.3.6

Bekijken als klant (klantweergave): een beheerder ziet de app in een
testomgeving precies zoals een klant hem ziet, om te testen.

- **Server** (`beveiliging/impersonation.js`): `GET|POST
  /api/admin/view-as-customer` (recht `beheer`). Alleen in een testomgeving:
  in live geeft GET `{ available: false }` en weigert POST het starten met
  403 `test_only`. Alleen accounts met een klantrol (`keysOfKind
  'klant'`) van de eigen organisatie (de testomgeving zelf of de live-tenant
  erboven; anders 404), geen wachtwoord of toestemming van de klant nodig.
  Zelfde cookie-mechanisme als de impersonatie van de hoofdbeheerder, met
  `impersonations.mode = 'klant'` (migratie 34), hoogstens 2 uur. Bij elk
  verzoek opnieuw gecontroleerd: nog beheerder van die omgeving, omgeving nog
  test en actief, doel nog een actieve klant; anders direct beëindigd.
  `identify()` laat `resolve` nu voor elk account de cookie controleren.
  Tijdens de klantweergave alleen de rechten van de klant (geen beheer, geen
  omgevingswissel, geen nieuwe impersonatie). Auditlog
  `klantweergave_gestart`/`klantweergave_beeindigd` in de testomgeving; acties
  tijdens de weergave krijgen `impersonatie: <beheerder>`. Terug naar beheer
  houdt de beheerder in dezelfde testomgeving.
- **Frontend**: blok *Bekijken als klant* in Beheer → Gebruikers (in live alleen
  uitleg), balk bovenin elke pagina "Je bekijkt als …" met *Terug naar beheer*
  (`shared/env.js`, hint-cookie `…|klant`), knop in de kopbalk
  (`dashboard/account.js`).

## 1.3.5

Webshop (`winkel/`): een echt ontwerp in de stijl van aquatechshop.nl.

- **Ontwerp** (`webshop/storefront-pages.js`, `storefront.css`): kopbalk met het
  woordmerk Aquatechshop.nl, zoekveld, account en winkelwagen (nog zonder
  werking), menu van hoofdcategorieën met uitklappers (alleen CSS; op een smal
  scherm één menuknop), startpagina met hero, productgroepen met hun
  subcategorieën en uitgelichte producten met foto, voet met navigatie.
  Kleuren navy `#1b3768`, turquoise `#37bac8`, groen `#1a9f5b`.
- **Hoofdcategorieën** (`storefront-data.js`, `groupOf`): WooCommerce geeft
  alleen platte categorienamen; die worden op naam ingedeeld in Beregening,
  Elektra, Pomp & techniek en Leidingen & toebehoren (zoals het menu van
  aquatechshop.nl), de rest in Overig. Nieuwe pagina `groep/<slug>/`.
  `featured` kiest om en om per groep producten met foto die op voorraad zijn.
- **Zoeken** (`zoeken/?q=`): op naam, artikelnummer en categorie; CSP
  `form-action 'self'`.
- **HTML-tekens** (`webshop/html-entities.js`): `&amp;` e.d. in product- en
  categorienamen worden bij de import (`woocommerce.js`) en bij het tonen
  gelezen.
- **Logo's**: icoon als favicon (shop, planner, login-, setup-, wachtwoord- en
  openbare pagina's via `shared/common.js` of een eigen link) en als logo in de
  ingeklapte zijbalk (`shared/icons/logo-icon.png`); de uitgeklapte zijbalk
  houdt het AquaTech Service-logo.

## 1.3.4

Varianten: drie correcties na de review van 1.3.3.

- **Facturen** (`verkoop/invoices.js`): een losse factuur met de code van een
  hoofdartikel boekt niets af (een hoofdartikel heeft geen eigen voorraad);
  gewone artikelen en varianten wel.
- **Werkorders per hoofdartikel** (`voorraad/stock.js`): `listRows` telt in
  dezelfde query `family_orders` (unieke `work_order_id` over de actieve
  varianten); een werkorder met twee maten telt bij het hoofdartikel één keer.
- **WooCommerce** (`webshop/woocommerce.js`): mislukt bij `createVariations`
  een latere batch, dan blijven de resultaten van de eerdere batches bewaard en
  krijgt alleen die batch een fout per variatie.

## 1.3.3

Artikelen met varianten (maat, lengte, kleur), ook in de webshopkoppeling.

- **Datamodel** (migratie 33 in `MIGRATIONS` en `PG_MIGRATIONS`):
  `stock_items.parent_id`, `has_variants`, `attributes` (kenmerken van het
  hoofdartikel, JSON `[{ name, values }]`) en `variant_values` (waarden van een
  variant, JSON); index `(tenant_id, parent_id)`. `shop_products` krijgt
  `parent_id` en `attributes` voor WooCommerce-variaties.
- **Voorraad** (`voorraad/stock.js`): `setVariants` maakt van een artikel
  zonder voorraad/boekingen een hoofdartikel en maakt elke ontbrekende
  combinatie aan als variant (code `<hoofdcode>-<waarden>`, prijzen, eenheid,
  btw, omzetgroep en webshopinstelling van het hoofdartikel). Een variant is
  een gewoon voorraadartikel (eigen code, prijs, kostprijs, voorraad, minimum,
  bestellen tot); het hoofdartikel heeft geen eigen voorraad (mutaties 409),
  toont de totalen en staat niet in het bestelvoorstel, de verkoopinfo of de
  eigen webshop. Eenheid, btw en omzetgroep volgen het hoofdartikel;
  archiveren/terugzetten en verwijderen nemen de varianten mee.
- **Werkorders**: de code van een hoofdartikel reserveert niets;
  `GET /api/stock/workorders/:id` geeft die regels als `chooseVariant`.
- **API**: `PUT /api/stock/items/:id/variants` (recht `voorraad`),
  `GET /api/stock/articles` (werkorders, offertes of voorraad; zonder
  inkoopprijs) en `POST /api/stock/items/:id/publish` (artikel of hoofdartikel
  als nieuw product in WooCommerce, recht `voorraad`, gelimiteerd).
- **WooCommerce** (`webshop/woocommerce.js`, `shop-sync.js`): via de REST API
  komen de variaties van variabele producten mee; een variabel product wordt
  een hoofdartikel, variaties worden varianten (`shop_product_id` = id van de
  variatie). Prijs en voorraad per variatie via
  `/products/<id>/variations/batch`. Met *Aquatech is de bron* worden
  ontbrekende variaties van een gekoppeld hoofdartikel aangemaakt (eerst
  koppelen op sku of waarden, kenmerken van het product aangevuld, andere
  kenmerken blijven staan).
- **Voorraadbeheer**: hoofdartikel klapt uit in de lijst, blok *Varianten*
  op de artikelpagina (kenmerken + varianten), knop *In webshop zetten*;
  Excel-export met kolommen Hoofdartikel en Variant.
- **Werkorder en offerte**: knop *+ Uit voorraad* (`shared/article-picker.js`):
  eerst het artikel, dan per kenmerk de waarde; *Kies maat* bij een regel met
  de code van een hoofdartikel. De planner kiest de maat zelf; varianten met
  een catalogus-code tellen mee in het assortiment.
- Tests: `test/variants.test.js`; testdata krijgt een tuinslang met drie
  lengtes.

## 1.3.2

Artikeleenheden beheren en een ruimere indeling van de artikelpagina.

- **Eenheden** (`stock_units`, migratie 32 in `MIGRATIONS` en `PG_MIGRATIONS`):
  per omgeving een lijst eenheden (standaard st, m, m², rol, set, zak, kg, l,
  uur plus wat artikelen al gebruiken). API `GET|POST /api/stock/units` en
  `DELETE /api/stock/units/:id` (recht `voorraad`, dubbel = 409, in gebruik =
  409). Een artikel met een nieuwe eenheid (API, import) zet die vanzelf in de
  lijst.
- **Voorraadbeheer**: het veld *Eenheid* (nieuw artikel en artikelpagina) is
  een keuzelijst; knop *Eenheden* opent het beheer (toevoegen, verwijderen).
- **Opmaak**: meer ruimte tussen velden en knoppen (Boeken, Opslaan,
  Verwijderen) in de formulieren van Voorraadbeheer.
- Tests: `test/stock.test.js`; testdata krijgt een eigen eenheid.

## 1.3.1

Opzet van de eigen webshop (stap 1, alleen lezen), als module van dit systeem.

- **Openbare pagina's op `winkel/`** (`webshop/storefront.js`, router die ook
  op een eigen domein of in een eigen container te monteren is): startpagina
  met categorieën en producten, categoriepagina (`categorie/<slug>/`) en
  productpagina (`product/<slug>/`, zoals WooCommerce). Server-side HTML
  zonder scripts, eigen eenvoudig ontwerp in de AquaTech-huisstijl
  (`--at-*`-kleuren, Montserrat, logo), alle adressen relatief.
- **Gegevens** (`webshop/storefront-data.js`): niet-gearchiveerde
  voorraadartikelen met verkoopprijs en *Naar webshop* aan; categorie en
  afbeelding komen uit het gekoppelde webshopproduct (`shop_products`),
  prijs wordt incl. btw getoond, voorraad alleen als op voorraad/niet.
  Inkoopprijs, locatie, notities en aantallen komen er niet in. Eén query
  (LEFT JOIN), 30 s cache per omgeving.
- **Instelling** `storefront` (Beheer → Instellingen → Toegang, standaard
  uit): zolang uit geeft `winkel/` overal 404. De shop toont de artikelen van
  de hoofdtenant.
- **Beveiliging**: alleen GET/HEAD, limiet per IP (240/min), eigen CSP
  (geen scripts, afbeeldingen alleen https), namen ontsnapt, vaste lijst
  bestanden voor assets/lettertypen. Geen winkelwagen, betaling of accounts
  (volgen later).
- Tests: `test/storefront.test.js`.

## 1.3.0

Webshop leidend voor de voorraadlijst.

- **Alles overnemen**: bij een webshopkoppeling maakt elke volle synchronisatie
  (knop *Alles uit webshop* in Voorraadbeheer, Beheer → Webshop en elke 10
  minuten, ook zonder terugschrijven) van elk webshopproduct een voorraadartikel.
  Producten zonder sku of `aquatech_code` krijgen de code `WC-<product-id>`.
- **Opruimen**: artikelen die niet (meer) in de webshop staan worden
  *gearchiveerd*, niet verwijderd, zodat werkorders, offertes en facturen
  intact blijven; reserveringen vervallen. Staat een product later weer in de
  webshop, dan komt het artikel terug. Artikelen met een bestaande
  productkoppeling blijven gekoppeld, ook als de sku wijzigt.
- **Aquatech als toekomstige bron**: instelling *Webshop bepaalt de artikellijst* (Beheer → Webshop, standaard aan). Uit = geen automatisch aanmaken of archiveren meer; het WooCommerce product-ID blijft per artikel bewaard voor terugschrijven.
- **Voortgangsvenster** met balk bij het overnemen; de keuzelijst met
  producten is vervallen. Zonder webshopkoppeling verandert er niets.

## 1.1.1

- Inloggen met een testaccount (`<testomgeving>.<naam>`) werkt ook als de organisatiecode leeg of verkeerd is, bijvoorbeeld doordat de browser de code van de hoofdbeheerder onthoudt. De testomgeving wordt dan uit de gebruikersnaam gehaald (alleen testomgevingen).

## 1.0.1

- Planner: het eigenschappenpaneel rechts (en de lege strook die het opleverde) verdwijnt zolang er niets geselecteerd is en er geen aandachtspunten zijn; de tekening gebruikt de volle breedte. Het paneel is 260 px i.p.v. 280 px.

## 0.72.1

- Klantportaal: geen melding "Er staat nog niets voor u klaar" meer als er alleen een seizoensherinnering staat.
- Test voor de verzendronde: na drie tijdelijke fouten stopt de ronde. Tijdelijk geweigerde ontvangers worden niet vastgelegd en komen in een volgende ronde opnieuw aan de beurt.

## 0.72.0

Seizoensherinneringen voor klanten (voorjaar opstarten, najaar winterklaar).

- **Instelling** `seasonReminders` per omgeving (Beheer → Instellingen):
  aan/uit (standaard uit), adres van het klantportaal voor de knop in de mail
  en de herinneringen (sleutel, onderwerp, dag/maand, tekst; standaard
  voorjaar 15 maart en najaar 1 oktober).
- **Verzendronde** (`uitvoering/season-reminders.js`, elk uur vanuit het
  onderhoud, `app.locals.seasonRemindersAll`): tot 21 dagen na de datum een
  mail via de eigen mailserver aan actieve klantaccounts met e-mailadres en
  een werkorder in die omgeving (via offerte of melding). Tabel
  `season_reminders_sent` (migratie 31) houdt bij wie welke herinnering in
  welk jaar kreeg; hoogstens 100 mails per omgeving per ronde.
  Een testomgeving mailt alleen haar eigen testaccounts (nooit live-klanten),
  een uitgeschakelde organisatie niets.
- **Klantportaal**: blok *Seizoensonderhoud* (twee maanden na de datum) met
  *Afspraak aanvragen* (meldformulier als onderhoud, ook via
  `portaal/?herinnering=<sleutel>` uit de mail) en een vinkje om de mails
  uit te zetten (voorkeur `seasonReminders`).
- Testdata: klanten met een installatie kregen vorig najaar de herinnering.
## 0.71.0

Nacalculatie per werkorder.

- Blok **Nacalculatie** op de werkorder (`werkorders/costing-panel.js`, kern
  `werkorders/costing-core.js`, UMD): begroot uit de geaccordeerde offerte
  (zonder offerte: werkstappen en materiaallijst) tegenover de geboekte uren
  en het materiaalverbruik, met verschil per onderdeel en per artikel.
  Kosten = uren × kostprijs per uur + verbruik × inkoopprijs uit de voorraad;
  opbrengst = definitieve/betaalde facturen van de werkorder (credit negatief),
  anders de offerte netto of, zonder offerte, een schatting uit de
  werkorderbegroting. Marge in euro en procent; waarschuwingen bij
  ontbrekende kost-/inkoopprijzen of conceptfacturen. Excel-export
  (samenvatting + materiaal), geen CSV.
- API `GET /api/workorders/:id/costing` (`backend/src/uitvoering/costing.js`),
  nieuw recht **nacalculatie** (standaard alleen beheerder, `needs`
  werkorders). Vast aantal queries (`test/queries.test.js`), geen migratie.
- Bedrijfsgegevens: nieuw veld **Kostprijs per uur** (`quoteProfile.hourlyCost`,
  standaard 0 = niet ingevuld). `stock.saleInfo(..., { withCost: true })` geeft ook `costPrice` (alleen voor de nacalculatie); `hourlyCost` gaat niet naar klanten of de openbare offerte.

## 0.70.2

Installatiedossier per locatie: alles van één adres bij elkaar.

- **Klantdossiers**: tweede weergave *Per locatie* (`?weergave=locaties`,
  detail `?locatie=<sleutel>`) met per adres de installaties (oplevering,
  ontwerp, zones, foto's), plannen, offertes, meldingen en de materialen
  (geplaatst volgens de werkorder en verbruikt volgens de urenregistratie).
  Excel-export van de locaties; afdrukken als opleverrapport. Adressen in het
  klantdossier linken naar het installatiedossier.
- **Klantportaal**: blok *Mijn installaties per adres* met het dossier van de
  eigen werkorders en meldingen, zonder bedragen, verbruik, uren, interne
  notities en interne foto's (`#locatie=<sleutel>` opent het direct).
- Geen nieuwe tabel of migratie: de locatie is het adres, vergelijkbaar
  gemaakt met `locationKey` (photos.js: kleine letters, zonder leestekens,
  postcode en huisnummertoevoeging aaneen, SHA-256). Store en routes in `uitvoering/locations.js`:
  `GET /api/locations[/:key]` (recht `werkorders`) en
  `GET /api/portal/locations/:key` (recht `portaal`, zelfde klantregel als
  `OF_CUSTOMER` in workorders.js). Vast aantal queries (id's per omgeving,
  daarna `IN (...)`), getest in `queries.test.js`.

## 0.70.1

Opschoonronde planner (laatste deel): duidelijke namen en een commentaarblok
bij elke functie in `beregening/js/`, zonder gedragswijziging. Opgeschoond:
`planimport.js`, `autotrace.js`, `concept.js`, `simulation.js`, `geometry.js`,
`sprinklerlib.js`, `hydraulics.js`, `bom.js`, `catalog.js`, `editor.js`,
`localrecog.js` en `app.js`. Exportnamen, opgeslagen sleutels en
eigenschappen van het datamodel (zoals `pts`, `r`, `w`/`h` in uitvoer) zijn
ongewijzigd. `tools/codestyle-baseline.json` is nu leeg: alle eigen code
voldoet aan de codestijl.

## 0.70.0

Bestelvoorstel bij lage voorraad.

- **Voorraadbeheer**: nieuwe kolom `stock_items.reorder_qty` (migratie 30,
  SQLite en PostgreSQL), in het artikel als *Bestellen tot* (leeg = 2×
  minimum; lager dan het minimum telt als 2× minimum).
- `GET /api/stock/reorder` (recht `voorraad`, per omgeving): artikelen waarvan
  beschikbaar (stand − gereserveerd) onder het minimum ligt, met
  `target`, `orderQty` (aanvullen tot `target`, naar boven afgerond op hele
  eenheden), `amount` (op inkoopprijs) en het totaal. Eén query (`list`).
- Knop **Bestelvoorstel** maakt er een Excel van (tabblad *Bestelvoorstel*,
  met totaalregel); de gewone voorraadexport heeft de kolom *Bestellen tot*.
- Testdata vult *Bestellen tot* bij een deel van de artikelen.
## 0.69.1

Opschoonronde frontend deel 3: duidelijke namen en een commentaarblok bij elke
functie, zonder gedragswijziging. Opgeschoond: `sw.js`, `portaal/portaal.js`,
`werkorders/worklog.js`, `planning/planning.js`, `voorraad/voorraad.js`,
`hoofdbeheer/hoofdbeheer.js`, `beheer/beheer.js`, `facturen/facturen.js`,
`offertes/offertes.js` en `werkorders/werkorders.js`; ze staan niet meer in
`tools/codestyle-baseline.json`. De wijzigingen uit 0.69.0 (eigenaar in de
offline wachtrij) zijn in de opgeschoonde `sw.js` en `worklog.js` meegenomen.

- `body-parser` 1.20.9 (lockfile; `npm audit` meldde GHSA-27r3-jxmh-p828).

## 0.69.0

Beveiligingsronde naar aanleiding van een geautomatiseerde code-analyse (24
bevindingen opgelost; de PDF-decoder van pdf.js in `vendor/` blijft zoals hij is).

- **Offline wachtrij**: een bewaarde wijziging draagt `X-Aquatech-Owner`
  (`<gebruiker>@<omgeving>`); de server voert hem niet uit als er intussen
  iemand anders is ingelogd (409 `owner_mismatch`). Alleen de bekende
  werkorder-wijzigingen mogen nog in de wachtrij (`QUEUEABLE` in
  offline-core). Een laat antwoord van de vorige gebruiker komt niet meer in
  de offline cache. De terugval-wachtrij van de urenregistratie bewaart de
  eigenaar per regel; regels zonder eigenaar of van een ander account worden
  niet onder de huidige gebruiker geboekt.
- **Planner**: het lokale concept bewaart van wie het is en wordt alleen aan
  die gebruiker getoond (ook op het dashboard); uitloggen wist het. Plangegevens
  uit bestand, server of tekening worden opgeschoond (`sanitizePlan`: tekst
  blijft tekst, getallen binnen bereik, coördinaten binnen 5 km, elke zone één
  keer) en waarden in invoervelden ge-escaped. Rasterlijnen met een telling
  (geen eindeloze lus bij grote coördinaten), meetraster van automatisch
  plaatsen hoogstens 250.000 cellen, projectvelden altijd als tekst in Excel.
- **Plannen** vereisen het recht `plannen` (lijst, openen, opslaan,
  verwijderen, ter controle aanbieden, klantportaal).
- **Uitgeschakelde organisatie**: ook accounts in haar testomgevingen worden
  geweigerd, en de AI-route accepteert geen afgewezen sessie meer.
- **Inloggen**: een hoofdbeheerder telt mislukte pogingen in de hoofdtenant,
  welke organisatiecode er ook staat; de toegangscode heeft een totaalgrens
  (30 per kwartier); optioneel `TRUSTED_PROXIES` voor de doorgegeven IP-kop.
- **Sessieduur** (`sessionIdleDays`/`sessionMaxDays`) volgt de eigen
  organisatie van het account in plaats van de hoofdtenant.
- **Foto's**: een klant haalt een losse foto alleen op als de offerte niet
  verwijderd en geen concept is (zelfde regel als het dossier); miniaturen
  hoogstens 1024 px (werkorder en melding).
- **Mail**: zonder SSL/TLS is STARTTLS nu altijd verplicht (`requireTLS`).
- **Webshop**: verbinding naar precies het goedgekeurde IP-adres
  (`beveiliging/pinned-fetch.js`, hostnaam blijft voor certificaat en SNI);
  antwoorden worden met een grens na uitpakken gelezen.
- **Afspraak (.ics)**: tekst volgens RFC 5545 ontsnapt; werkordertitel op één regel.
- **PDF**: afbreken van lange woorden lineair in plaats van kwadratisch.
- **Back-up/overstap**: kopiëren in porties na de laatste sleutel (keyset)
  in plaats van OFFSET; een profiel opslaan zonder wijziging schrijft geen
  auditregel meer.

## 0.68.6

Opschoonronde frontend, deel 2 (geen functionele wijziging): duidelijke namen
en een commentaarblok bij elke functie in 11 bestanden (Meldingen,
Uitbesteden, Klantdossier, Plannen, Beheer > AI-kosten, foto's bij de
werkorder, en de kernbestanden `quote-core`, `quote-view`, `invoice-core`,
`workorder-core` en `shared/offline-core`).

- Interne afkortingen als `C`/`Hy`/`Q`/`W`/`M` heten nu `Catalog`,
  `Hydraulics`, `QuoteCore`, `WorkOrderCore` en `AiModels`; geëxporteerde
  namen en opgeslagen velden zijn ongewijzigd.

## 0.68.5

Opschoonronde frontend, deel 1 (geen functionele wijziging): duidelijke namen
en een commentaarblok bij elke functie in 23 bestanden (dashboard, profiel,
nieuws, openbare offerte- en afspraakpagina, Beheer > Rollen/Webshop/Sproeiers,
voorraadblok en urenkern van de werkorder, en in `shared/` common, env, roles,
theme, sidebar, offline en ai-models).

- `state.wo`/`state.opts`/`state.el`/`state.a` heten nu naar wat erin staat
  (`workOrder`, `options`, `box`/`container`, `appointment`).
- Lokale verwijzingen naar namespaces voluit (`QuoteView`, `WorkOrderCore`,
  `SprinklerLib`, `Catalog`).

## 0.68.4

Opschoonronde tests (geen functionele wijziging): duidelijke namen en een
commentaarblok bij elke functie in alle bestanden onder `backend/test/`.

- Gedeelde hulpcode in `test/helpers/`: `http-client.js` (`createClient`,
  `listen` voor een testserver, `createLogin` voor een ingelogde client per
  account) en `png.js`. De 31 losse kopieën van de testclient zijn weg.
- Offertetest gebruikt `signaturePng` uit `test-data.js` voor de handtekening.

## 0.68.3

Opschoonronde backend deel 3 (geen functionele wijziging): duidelijke namen
en een commentaarblok bij elke functie. Daarmee is alle code in
`backend/src/` opgeschoond.

- `uitvoering/` (photos, service-requests, worklog, workorders).
- `voorraad/stock.js` (`sumQty` voor reserveringstotalen).
- `platform/test-data.js` (PNG-opbouw gedeeld in `pngFile`).
- `server.js` (`allEnvironments`/`allEnvironmentIds` voor onderhoud en
  synchronisatie over alle omgevingen).

## 0.68.2

Opschoonronde backend deel 2 (geen functionele wijziging): duidelijke namen
en een commentaarblok bij elke functie.

- `beregening/` (plan-analyzer, recognitions, drawings, sprinklers).
- `verkoop/` (quotes, invoices, invoice-pdf, invoice-mail, pdf, visma).
- `webshop/` (woocommerce, shop, shop-sync, shop-orders).
- `uitvoering/portal.js` en `uitvoering/outsourcing.js` (`respondable` geeft
  nu `{ tenantId, offerRow }`).
- Codestijl-afbouwlijst van 118 naar 101 bestanden.

## 0.68.1

Opschoonronde backend deel 1 (geen functionele wijziging): duidelijke namen
en een commentaarblok (omschrijving, `@param`, `@returns`) bij elke functie.

- `beveiliging/` (auth, vault, netguard, rate-limit, idempotency,
  impersonation, session-secret), `database/` (db, pgdb, pgdb-worker,
  pgschema, db-copy), `backup.js`, `migrate-to-postgres.js`.
- `platform/` (store, settings, roles, mailer, wan-ip, news, ai-usage) en
  `verkoop/debtors.js`.
- Hernoemen alleen binnen de eigen scope, gecontroleerd op gelijke
  code-tokens; codestijl-afbouwlijst van 140 naar 118 bestanden.

## 0.68.0

Automatisch plaatsen stuurt op een groene neerslagkaart.

- **Kosten** (`WEIGHTS` in `planner.js`): elke cel buiten 85–130% van het gemiddelde
  telt mee (`off` 2 per % te weinig, `offHigh` 1,5 per % te veel), droge
  plekken 6 per %. Water op vlakken *Moet droog blijven* telt 6×, op *Mag nat
  worden* ¼× (`dry`/`wet` in `autoPlace`/`bestPlace`/`tune`, uit
  `App._surroundings`).
- **Zoeken**: koppen verschuiven bij het afstellen (binnenkop in 4
  richtingen, randkop langs de rand, `variantsOf(head, grid)`), sproeihoek opnieuw
  uit de echte rand, worp ook 1,2×. Nieuwe indeling vanaf de rand
  (`layoutPerimeter`: hoeken, gelijke afstanden langs de rand, raster
  binnenin). Per afstand zowel de grove als de gewone vorm. Beste zes
  indelingen ruw afgesteld, beste twee met verschuiven en aanvullen, winnaar
  6 rondes.
- Melding *Sproeiers plaatsen…* tijdens het rekenen.
- Groen deel van het gazon (gemiddeld over de testvormen, automatisch type):
  89% → 97%; terrastuin 80% → 94%, onregelmatig gazon 78% → 94%. Een gazon
  van 20 × 15 m krijgt 12 i.p.v. 9 rotators: met 9 spuiten de randkoppen ruim
  25 m² naast het gazon.
- `planner.js` volgt de codestijl (duidelijke namen, commentaarblok per
  functie) en staat niet meer in `tools/codestyle-baseline.json`; uitkomst
  van het plaatsen ongewijzigd.

## 0.67.2

Mappenstructuur van de backend per onderwerp (geen functionele wijziging).

- `backend/src/` ingedeeld in `database/`, `beveiliging/`, `platform/`,
  `beregening/`, `verkoop/`, `webshop/`, `uitvoering/`, `voorraad/` en
  `paginas/` (login/setup/wachtwoord). In de root alleen de opdrachten
  `server.js`, `backup.js` (blijft `node src/backup.js create` voor
  `update.sh`), `migrate-to-postgres.js` en het nieuwe `paths.js`
  (`FRONTEND_DIR`, `PAGES_DIR`).
- Bestandsnamen in kebab-case: `plan-analyzer.js`, `rate-limit.js`,
  `db-copy.js`, `session-secret.js` (was `options.js`), `wan-ip.js`,
  `test-data.js`, `ai-usage.js`, `invoice-pdf.js`, `invoice-mail.js`,
  `shop-sync.js`, `shop-orders.js`, `service-requests.js`.
- Verwijzingen in CLAUDE.md, README (nieuwe structuuroverzicht) en
  commentaar bijgewerkt; `queries.test.js` doorzoekt ook de submappen.
- Codestijlcontrole: een korte functie in een object op één regel telt als
  callback (geen commentaarblok nodig).

## 0.67.1

Codestijlregels vastgelegd en bewaakt (geen functionele wijziging).

- **Codestijl** (CLAUDE.md, *Codestijl*): duidelijke namen (geen namen van
  één letter, geen cryptische afkortingen) en een commentaarblok met
  omschrijving, `@param` en `@returns` bij elke functie.
- **Controle** `tools/codestyle.js` (acorn, devDependency) + `npm run
  codestyle` en `test/codestyle.test.js`. Bestanden die nog niet zijn
  opgeschoond staan in `tools/codestyle-baseline.json`; die lijst mag alleen
  korter worden.
- Losse screenshots en een export uit de root van de repo verwijderd.

## 0.67.0

Automatisch plaatsen: rustiger indeling en automatisch het beste sproeiertype.

- **Beste type per gazon** (`Planner.bestPlace`): plaatst elk bruikbaar type
  (assortiment, druk ≥ minimale kopdruk + 0,2 bar) en kiest per gazon de
  laagste kosten op één gezamenlijke beoordeling. Sproeiertype `auto` in de
  planner (stap 1 en 4, standaard voor nieuwe plannen), behuizing per type
  (`body-lawn-<type>`), melding met de keuze per gazon. `C.usableType` valt
  bij een onbekend type terug op het eerste bruikbare.
- **Geen kluitjes langs de rand**: per kopafstand een grovere vorm
  (`coarseShape`: randen korter dan 0,3 × afstand weg, naar buiten), daarna
  `prune` (overbodige koppen weg) en `fill` (kop bij de droogste plek, alleen
  als het beter wordt). Afstanden tot 1,2 × de maximale worp dwars op het
  gazon (twee rijen randkoppen), de beste zes indelingen worden afgesteld.
- **Kosten** (`W`): water buiten het gazon over de volle worp (was tot 3 m)
  en zwaarder (80), gele plekken < 70% van het gemiddelde (2,5 per %),
  droge plekken 3 per %. Meetraster iets verschoven (geen punten precies op
  een rechte rand).
- **Sneller** (ca. 5×): bijdrage per kop onthouden (`headCells`), sector
  zonder hoekfuncties, laagste kwart via quickselect, natte cellen buiten
  het gazon bijgehouden.
- **Neerslagkaart** (`simulation.js`): kleur en DU/droog per gazon t.o.v. het
  eigen gemiddelde (`areaMean`), zodat rotators naast turbines niet geel
  lijken.
- Voorbeeld terrastuin (getrapte rand): rotators 20 → 12 koppen (kleinste
  afstand 1,0 → 4,0 m, DU 71 → 81%), turbines 18 → 9 (DU 62 → 85%).

## 0.66.0

Sproeierbibliotheek (behuizing + nozzle) en grotere worp bij automatisch
plaatsen.

- **Automatisch plaatsen** (`js/planner.js`): kostenweging `W` (kop 2,5,
  gelijkmatigheid pas onder DU 0,85), rechthoekig verband (afstand langs en
  dwars apart, `spacingsAlong`, verhouding max. 2), worp tot de volle worp van
  de grootste kop die past (gat tussen twee koppen: de grootste eronder),
  binnenkoppen langs de rand korter (tot 0,55 × afstand), de beste drie
  indelingen eerst afstellen (2 rondes, ook 0,6 × worp) en dan kiezen.
  Voorbeelden: 30 × 12 m van 18 naar 12 koppen, 20 × 15 m van 12 naar 9,
  onregelmatig gazon van 22 naar 14.
- **Sproeierbibliotheek** (`js/sprinklerlib.js`, UMD): behuizingen (`mount`,
  pop-up, drukregeling) en nozzles (groep spray/rotator/rotor, sectoren,
  min. worp/inkorten, werkdruk, `matched`, prestatiepunten druk/worp/debiet)
  met `perfAt`, `radiusRange`, `flowLph`, `sanitize`, `merge`,
  `toSheets`/`fromSheets`. Standaard: Rain Bird 1804/1806/1812 PRS en SAM-P45,
  Hunter Pro-Spray PRS40 (10/15/30 cm), Rain Bird 5004 PC/PRS en 5012 PC,
  Hunter MP1000/2000/3000/3500/Corner (sleutels als voorheen), Rain Bird
  HE-VAN-08/10/12/15 en Rain Curtain 1,5–8,0 (afgerond uit de
  fabrikanttabellen).
- **Catalogus** (`js/catalog.js`): `setLibrary`, `bodies`, `nozzles`,
  `nozzlesFor`, `bodiesFor`, `bodyOf`, `nozzleOf`, `autoNozzle` (rotornozzle op
  neerslag), `headRange`, `fitHead` (= `fitRotator`), `headSetting`,
  `headPr`, `headMinBar`, `libraryArticles`; `rotatorModels` en het bereik per
  sproeiertype volgen uit de bibliotheek. Sproeier: `body` (behuizing) en
  `model` (nozzle, voor elk type). Met eigen assortiment alleen behuizingen
  en nozzles waarvan de code erin staat.
- **Simulatie/hydraulica/stuklijst**: neerslag per kop uit de nozzle
  (`headPr`), min. druk uit drukregeling van het huis, stuklijst met
  huis- en nozzlecode (anders generiek), Excel-kolom *Sproeikop / instelling*
  met behuizing. Werkorder: kolom *Behuizing* (`heads[].body`).
- **Planner** (`js/app.js`): behuizing gazon/beplanting voor automatisch
  plaatsen (`settings.bodies`), blok *Zelf een kop plaatsen* (behuizing +
  nozzle → volle worp), eigenschappenpaneel met behuizing, nozzle en bereik
  voor alle typen.
- **Per omgeving** (`backend/src/sprinklers.js`, tabel `sprinkler_library`,
  migratie 29): `GET /api/sprinkler-library` (ingelogd), `PUT` (Excel als
  JSON, recht `beheer`, server controleert opnieuw, alleen afwijkingen van de
  standaard), `DELETE` (terug naar standaard); audit
  `sproeierbibliotheek_ingelezen|_standaard`. `shopcatalog.js` laadt hem samen
  met `api/catalog`; eigen codes tellen mee in het assortiment
  (`libraryCodes` in shop.js). **Beheer → Sproeiers**: overzicht, Excel
  downloaden (sjabloon met uitleg) en inlezen.
- Testdata: eigen behuizing (pop-up 20 cm) en eigen MP3000-prijs; tuinen met
  Hunter Pro-Spray PRS40 en Rain Bird 5004.

## 0.65.0

Brincr vervangen (deel 3): koppeling met Visma eAccounting.

- **Visma** (`backend/src/visma.js`): OAuth2 (authorization code, scopes
  `ea:api offline_access ea:sales`) per omgeving. De app-registratie
  (instelling `vismaApp` + geheim `vismaClientSecret`, `platform: true`) staat
  in de hoofdtenant en vul je in via **Hoofdbeheer → Visma**
  (`GET|PUT /api/platform/visma`). Per omgeving: refresh token als geheim
  `vismaRefreshToken` (versleuteld), keuzes in instelling `visma`
  (`internal`: niet via Beheer > Instellingen); access token alleen in het
  geheugen, bij 401 vernieuwd. Vaste hosts (sandbox/productie), geen SSRF.
- **Doorsturen**: definitieve factuur → verkoopfactuur (`POST
  /customerinvoices`), debiteur → klant met het debiteurnummer (`POST
  /customers`; bestaat het nummer al voor een andere naam: 409
  `number_taken`). Elke regel op het Visma-artikel van zijn omzetcategorie
  (`visma.articles`); ontbreekt er een, dan `visma_error` op de factuur.
  Creditfactuur met `IsCreditInvoice` en `CreditedInvoiceId`.
- **Wanneer**: knop op de factuur (`POST /api/visma/invoices/:id`), *Nu
  doorsturen* (`POST /api/visma/sync`, max. 50 per keer, oudste eerst) of
  automatisch (`visma.autoSync`, standaard uit): 5 s na definitief
  (`invoices.onFinalized`) en elke 10 minuten (`app.locals.vismaAll`). Alleen
  facturen vanaf `visma.since` (automatisch aan zonder datum = vandaag).
- Migratie 28: `debtors.visma_customer_id`, `invoices.visma_invoice_id|
  visma_number|visma_synced_at|visma_error` + index `invoices_visma`.
- **Facturen**: tabblad *Visma* (verbinden/verbreken, status, artikel per
  omzetcategorie, betalingstermijn, automatisch + datum), knop *Naar Visma* en
  status/fout op de factuur, kolom *Boekhouding* in de lijst.
- Settings: `max` per geheim (refresh token tot 4000 tekens).

## 0.64.2

Planner: ingezoomd blijven tekening en vlakken scherp en op hun plek.

- `Concept.straighten` trok lokaal herkende vlakken zo hard recht dat bochten
  verdwenen en randen tot ca. 0,5 m naast de tekening kwamen (zichtbaar bij
  inzoomen). Nu: vereenvoudigen met hooguit 0,15 m tolerantie en
  `G.regularize(..., { maxShift })`: een schuine rand wordt alleen recht gezet
  als de uiteinden hooguit 0,15 m opschuiven, en de uitkomst mag nergens verder
  dan dat van de invoer liggen (`G.deviation`), anders blijft de invoer.
  De sproeierplaatsing (planner.js) gebruikt regularize ongewijzigd.
- Ondergrond: `Editor._bgSource` tekent alleen het zichtbare deel van het
  beeld (bronrechthoek, `imageSmoothingQuality: 'high'`) in plaats van het
  hele beeld vele malen groter dan het canvas. Safari op iOS verloor
  ingezoomd fijne lijnen en zette de tekening soms verschoven neer.
- Randen van vlakken 2 px in plaats van 1,25 px (geselecteerd 3 px), zodat ze
  op een drukke tekening zichtbaar blijven.

## 0.64.1

Kopbalk op de telefoon past weer op elke pagina.

- **Kopbalk smal scherm** (`dashboard/dashboard.css`, ≤ 600px): op een
  modulepagina met paginatitel (`.brand-name`) vallen het logo en de
  scheidingslijn weg (logo staat in de zijbalk en op het overzicht); de titel
  staat links en kort zo nodig in met een beletselteken. Organisatiekiezer en
  gebruikersmenu krimpen niet meer, zodat de avatar altijd zichtbaar is. Onder
  360px wordt het logo op het overzicht iets kleiner. Getest op 320, 375, 390
  en 430px voor alle modulepagina's, met organisatiekiezer.

## 0.64.0

Planner gebruikt alleen artikelen uit het eigen assortiment.

- **Eigen assortiment** (`backend/src/shop.js`): `GET /api/catalog` geeft
  `assortment` (plannercodes die de organisatie als voorraadartikel of
  gekoppeld webshopproduct heeft, niet-gearchiveerd) en `unknownCodes`
  (voorraadartikelen met een code die de planner niet kent). Leeg = de
  standaardcatalogus blijft de terugval.
- **Catalogus** (`js/catalog.js`): `setAssortment`, `available`, `pick`,
  `typeAvailable`, `usableType`, `rotatorModelsAvailable`. Buisdiameters
  zonder artikel vallen af (`C.pipes`), `autoRotatorModel`/`rotatorModelOf`
  kiezen een beschikbare kop (dichtstbijzijnde worp), `planner.js` plaatst
  rotators alleen op afstanden die een beschikbare kop haalt.
- **Stuklijst** (`js/bom.js`): alternatieven waar dat technisch kan
  (bijv. CON-FLEX ↔ CON-ECO, VAL-24V-FC ↔ VAL-24V, BOX-JUMBO ↔ BOX-STD,
  CTRL-WIFI ↔ CTRL-ECO, CAB-7 → CAB-13); wat dan nog ontbreekt staat in
  `rows.missing` en niet in de stuklijst, offerte (`fromPlan` geeft een
  waarschuwing) of totalen. Planner toont een blok *Niet in je assortiment*,
  Excel een aparte lijst.
- **Planner** (`js/app.js`): sproeiertypes zonder artikel zijn uitgeschakeld
  (stap 1, stap 4, eigenschappen), MP-koppen alleen uit het assortiment.
- `shopcatalog.js`: verkoopprijzen uit Voorraadbeheer werden zonder
  webshopkoppeling niet toegepast (alleen met `syncedAt`); nu wel.

## 0.63.0

Brincr vervangen (deel 2): webshopbestellingen als factuur, debiteuren en
facturen per e-mail met PDF.

- **Debiteuren** (`backend/src/debtors.js`, tabel `debtors`, migratie 27):
  nummer per omgeving vanaf `invoicing.debtorStart` (standaard 1000),
  herkend aan klantaccount, webshopklant, e-mailadres of naam
  (`match_key`). Definitief maken koppelt de factuur (`invoices.debtor_id`)
  en werkt de debiteur bij. API `GET /api/debtors`, `GET|PUT /api/debtors/:id`
  (recht `facturen`); tabblad Debiteuren in Facturen; debiteurnummer in de
  Visma-export.
- **Webshopbestellingen** (`backend/src/shoporders.js`, `fetchOrders` in
  woocommerce.js): bestellingen met de ingestelde status (standaard
  `completed` = Afgerond) sinds `invoicing.shopOrders.since` worden een
  factuur (`invoices.shop_order_id`, unieke index: nooit dubbel), met
  debiteur, btw-tarief per regel uit de belastingregels, verzendkosten en
  toeslagen (groep overig); optioneel meteen definitief, betaald als de
  webshop `date_paid` heeft, en verstuurd. Elke 10 minuten (na de
  prijs/voorraadsynchronisatie) en via `POST /api/invoices/shop-orders/sync`.
  Voorraad: met `pushStock` al afgeboekt door shopsync.js (`skipStock`),
  anders boekt de factuur af. Stand in `shop_sync.orders_*`.
- **PDF** (`backend/src/pdf.js`, `backend/src/invoicepdf.js`): eigen kleine
  PDF-schrijver (Helvetica/WinAnsi, PNG-logo met alfakanaal, meerdere
  pagina's), kleuren uit het thema. `GET /api/invoices/:id/pdf`; de knop PDF
  in Facturen gebruikt die (de afdrukversie in de browser is weg).
- **Versturen** (`backend/src/invoicemail.js`): `POST /api/invoices/:id/send`
  met PDF-bijlage (`mailer.send` kent nu `attachments`), voorstel via
  `GET /api/invoices/:id/mail`; `invoicing.autoSend` verstuurt bij
  definitief (ook uit de webshop). `sent_at`/`sent_to`/`send_error` op de
  factuur; een mislukte verzending laat de factuur definitief.
- Testomgeving leegmaken wist nu ook facturen en debiteuren; testdata met een
  webshopfactuur, debiteuren en een verstuurde factuur.

## 0.62.0

Planner: vlakken achteraf corrigeren en verschuiven tijdens het tekenen.

- **Vorm corrigeren** (`js/editor.js`, `js/app.js`): hoekpunten en middens
  van het geselecteerde vlak gaan in `hitTest` vóór sproeiers en elementen
  (sproeiers op de rand blokkeerden het slepen). Aangetikt hoekpunt
  (`activeVertex`) is oranje; verwijderen met Delete/Backspace, dubbelklik
  of de knop *Punt N verwijderen* in het paneel (minimaal 3 punten).
  *Opnieuw tekenen* (`redrawArea`, `toolOpts.redrawId`) vervangt de vorm
  van hetzelfde vlak (naam, type, zone en methode blijven,
  `replaceAreaPoints`); annuleren laat het vlak staan. Na een vormwijziging
  `areaShapeChanged` (sproeiers in beplanting opnieuw via `_applyMethods`).
- **Verschuiven tijdens tekenen**: het handje (werkbalk en nieuwe knop
  *✋ Schuiven* in de tekenbalk) schakelt tijdens het tekenen `panHold` in
  zonder het gereedschap of de lopende vorm te wissen (voorheen brak het
  handje de vorm af). Scrollwiel/touchpad verschuift nu (Shift = opzij),
  Ctrl/Cmd + scrollen of knijpen op het touchpad zoomt; pijltjestoetsen
  verschuiven. Spatie loslaten zet het gereedschap niet meer opnieuw (de
  vorm bleef toen ook niet bewaard). Touch: slepen en knijpen werkten al.
- **Leidingkleuren** (`js/hydraulics.js`): zonepalet zonder groen- en
  bruintinten (`ZONE_COLORS`); bewaarde plannen worden omgezet
  (`refreshZoneColors` in `calculate`). Leidingen en zonerand van
  druppelvlakken krijgen een witte rand eronder.

## 0.61.0

Brincr vervangen (deel 1): verkoopprijzen in Aquatech als bron voor de
webshop, facturen en de export naar de boekhouding.

- **Artikelen** (`backend/src/stock.js`, migratie 26): `stock_items` krijgt
  `sale_price` (excl. btw), `vat_rate`, `revenue_group` (producten, arbeid,
  overig), `shop_sync` en de webshopstand (`shop_product_id`, `shop_dirty`,
  `shop_price_seen`, `shop_stock_seen`, `shop_synced_at`, `shop_error`).
  Elke wijziging van prijs of stand zet `shop_dirty`. `saleInfo()` geeft de
  verkoopgegevens per code; `GET /api/catalog` gebruikt de verkoopprijs vóór
  de webshopprijs. Producten uit de webshop overnemen:
  `GET /api/stock/shop-products`, `POST /api/stock/import-shop`.
- **Webshop in twee richtingen** (`backend/src/shopsync.js`, WooCommerce REST
  v3): `shopSource.push` (+ `pushStock`) schrijft prijs (incl. btw als de
  webshop zo rekent, met het tarief van het artikel) en beschikbare voorraad
  (stand − gereserveerd) terug via `/products/batch`. Een daling van de
  webshopvoorraad sinds de vorige ronde wordt eerst afgeboekt (bron
  `webshop`); een prijs die alleen in de webshop wijzigde wordt overgenomen.
  Na een wijziging na 3 s (alleen de gewijzigde artikelen, met hun actuele
  stand via `include=`), elke 10 minuten alles, en met de knop in Beheer →
  Webshop. Zonder push blijft de webshop leidend voor de prijs.
- **Facturen** (`backend/src/invoices.js`, kern `frontend/facturen/invoice-core.js`,
  tabel `invoices`, migratie 26): concept → definitief (nummer
  `<voorvoegsel><jaar>-0001` per omgeving, vergrendeld) → betaald;
  creditfactuur als nieuw concept met negatieve regels. Uit een werkorder:
  de gekozen offerteregels plus geboekt materiaal dat niet in de offerte
  staat (meerwerk), of zonder offerte het geboekte materiaal en de uren
  × uurtarief. Een losse verkoop boekt bij definitief de voorraad af (bron
  `factuur:<id>`), de credit ervan boekt terug. Instelling `invoicing`
  (voorvoegsel, betaaltermijn, betaaltekst, voettekst, omzetcategorieën per
  groep × btw-tarief met grootboekrekening). Recht `facturen` (beheerder).
  API `/api/invoices[/:id]`, `.../finalize|paid|credit`, `/api/invoices/settings`,
  `/api/invoices/articles`, `/api/invoices/export[/mark]`.
- **Module Facturen** (`frontend/facturen/`): overzicht met filters,
  factuur bewerken (`?id=`), afdrukversie/PDF, export voor Visma eAccounting
  als Excel (omzetregels per categorie, facturen, totalen, debiteuren) en de
  instellingen. Knop *Factuur maken* in het menu van de werkorder.
- Testdata: verkoopprijzen en facturen (betaald, openstaand over de
  vervaldatum, concept, credit, losse verkoop).

## 0.60.0

Klantportaal: storing of onderhoud melden, met foto's; medewerkers maken er
een werkorder van.

- **Melden** (`frontend/portaal/`): blok *Storingen en onderhoud* met een
  formulier (soort storing/onderhoud/vraag, spoed, installatie uit de eigen
  werkorders, onderwerp, omschrijving, adres, telefoon, voorkeursmoment) en
  tot 6 foto's (verkleind in de browser via `WorkOrderPhotos.prepare`).
  Overzicht van de eigen meldingen met status, reactie en de werkorder; de
  klant kan foto's toevoegen/verwijderen of de melding intrekken zolang hij
  loopt. `portaal/#melden` opent het formulier, `#melding=<id>` een melding.
- **Opslag** (`backend/src/servicerequests.js`): tabellen `service_requests`
  en `service_request_photos` (migratie 25, SQLite en PostgreSQL), nummer
  `M-<jaar>-0001` per omgeving. Foto's op inhoud gecontroleerd en zonder
  EXIF (`photos.inspectImage`), versleuteld met `vault.sealBytes` (AAD
  `<tenant>:melding-foto:<id>:beeld|mini`). `customer_id`, `handled_by`,
  `work_order_id` zonder foreign key; bij het verwijderen van een account
  worden ze leeg.
- **API klant** (recht `portaal`): `GET|POST /api/portal/requests`,
  `GET /api/portal/requests/:id`, `POST|DELETE .../photos[/:pid]`,
  `GET .../photos/:pid`, `POST .../withdraw`. `/api/portal` geeft
  `requests` mee (zonder interne notitie). Limiet 10 meldingen en 60 foto's
  per uur per klant.
- **Module Meldingen** (`frontend/meldingen/`, recht `werkorders`): overzicht
  (lopend of alles), detail via `?id=`, reactie aan de klant (ook per mail),
  interne notitie, status. API `GET /api/service-requests[/:id]`,
  `PUT /api/service-requests/:id`, `GET .../photos/:pid`.
- **Werkorder maken**: `POST /api/service-requests/:id/workorder`
  (`workorders.createReceived`, nu met `assigneeId`): klantgegevens,
  omschrijving als instructie, ontwerp/zones/koppen van de gekozen
  installatie en de foto's van de klant (als foto's *voor*) gaan mee. De
  klant ziet die werkorder in zijn portaal (afspraak bevestigen, voortgang,
  foto's): werkorder-, portaal- en fotoquery's tellen naast
  `quotes.customer_id` ook `service_requests.customer_id` mee.
- **E-mail** (als er een mailserver is): nieuwe melding naar het e-mailadres
  van het bedrijfsprofiel, een nieuwe reactie naar de klant.
- **Testdata**: vier meldingen (nieuw met foto's, in behandeling, afgehandeld
  en één omgezet in een ingeplande werkorder).

## 0.59.0

Voorraadbeheer: nieuwe module `frontend/voorraad/`, gekoppeld aan de
stuklijst en werkorders via de artikelcode.

- **Opslag** (`backend/src/stock.js`, migratie 24 in SQLite en PostgreSQL):
  `stock_items` (per omgeving, code uniek per tenant, stand `on_hand`,
  locatie, minimum, inkoopprijs, archief), `stock_movements` (logboek:
  ontvangst, afboeking, retour, correctie, telling; wijziging + stand erna,
  werkorder, bron, gebruiker) en `stock_reservations` (per werkorder en
  artikel). Indexen met `tenant_id` vooraan.
- **Reserveren**: `onWorkOrderChange` na aanmaken, opslaan en verwijderen van
  een werkorder (`ctx.onChange` in workorders.js): open werkorders (Nieuw,
  Gepland, In uitvoering) reserveren benodigd − afgeboekt per voorraadcode;
  gereed/geannuleerd/verwijderd geeft vrij. Nieuwe voorraadartikelen
  reserveren meteen op open werkorders (`resyncOpen`).
- **Afboeken**: bij Gereed wordt de reservering afgeboekt (bron `gereed`),
  tenzij er materiaalverbruik is geboekt. `syncUsage` boekt verbruik
  idempotent per verbruiksregel (bron `verbruik:<id>`, alleen het verschil,
  0 = terugboeken) voor de koppeling met de materiaalregistratie op de
  werkorder. Handmatig per regel of alles via `POST
  /api/stock/workorders/:id/issue`.
- **API**: `/api/stock` (overzicht in één query), `/api/stock/items[/:id]`,
  `/api/stock/items/:id/movements`, `/api/stock/import` (uit de catalogus),
  `/api/stock/movements` (periode, voor de export), `/api/stock/reservations`,
  `/api/stock/resync` (recht `voorraad`) en `/api/stock/workorders/:id`
  (recht `werkorders`). Eigen `express.json({ limit: '256kb' })`.
- **Rechten**: nieuw recht `voorraad` (beheerder en installateur).
- **Frontend**: module Voorraadbeheer (overzicht, gereserveerd, mutaties,
  artikel via `?id=`, Excel-export van voorraad en mutaties) en blok
  Voorraad op de werkorder (`werkorders/stock-panel.js`).
- **Testdata**: voorraadartikelen, mutaties en reserveringen bij de
  testwerkorders. Tests in `test/stock.test.js` (flow, verbruik, rechten,
  andere tenant → 404) en `test/queries.test.js`.

## 0.58.0

Installeerbare app (PWA) die op locatie ook zonder verbinding werkt, voor
installateurs: startscherm, werkorders en foto's.

- **App**: `frontend/manifest.json` (relatief, standalone, iconen in
  `shared/icons/`), ingevoegd door `shared/common.js` op elke pagina, die ook
  de service worker `sw.js?v=<versie>` registreert. Manifest, `sw.js`,
  `shared/offline-core.js` en iconen staan in `PUBLIC_FILES` (geen gegevens).
- **Service worker** (`frontend/sw.js`): pagina's eerst van de server, bij geen
  verbinding uit `aquatech-shell-<versie>` (vooraf: dashboard en werkorders met
  scripts/CSS); onveranderlijke bestanden (`?v=`, immutable) eerst uit de
  cache. Gegevens alleen voor de lijst in `offline-core.js` (api/me, my-day,
  werkorders, foto-lijsten en miniaturen, medewerkers, bedrijfsprofiel) en
  alleen voor een eigen account met recht `werkorders`, niet tijdens
  impersonatie. Cache `aquatech-data` wordt gewist bij uitloggen, een andere
  gebruiker/omgeving, een 401 en na 14 dagen per item.
- **Generieke wachtrij** (IndexedDB): een verzoek met `X-Aquatech-Offline: 1`
  gaat bij geen verbinding of een onbereikbare server (502/503/504/52x) in de
  wachtrij en geeft 202 `{ queued: true }`. Optioneel `-Key` (samenvoegen),
  `-Label`, `-Patch: merge` (bewaarde GET bijwerken, zodat de pagina offline de
  eigen wijziging terugziet) en `X-Aquatech-Base`. Versturen bij openen van een
  pagina, `online`, Background Sync en elke 30 s; per item een
  `Idempotency-Key`. Bruikbaar voor elke module (uren, materiaal).
- **Conflicten**: `X-Aquatech-If-Base` op `PUT /api/workorders/:id` geeft 409
  `conflict` als de werkorder intussen is gewijzigd. De service worker voegt
  dan per veld en per werkstap/materiaalregel samen (`merge3`); alleen als
  beide kanten hetzelfde veld wijzigden kiest de gebruiker (toch opslaan of
  weggooien) in het offline-paneel (`shared/offline.js|.css`).
- **Server**: `backend/src/idempotency.js` (Idempotency-Key per gebruiker +
  omgeving + methode + pad, 24 u in het geheugen, begrensd; 409 `in_progress`).
- **Werkorders/foto's/startscherm**: autosave en foto-upload/-wijziging via de
  wachtrij; foto's die nog wachten staan in de galerij; het startscherm zet de
  klussen van vandaag en de volgende alvast op het toestel. Uitloggen
  waarschuwt bij niet-verstuurde wijzigingen en wist alles.
- **Urenregistratie** (0.57.0) gebruikt nu dezelfde wachtrij: nieuwe uren- en
  materiaalregels gaan offline via de service worker (`api/workorders/:id/worklog`
  ook in de offline cache en vooraf geladen); de localStorage-wachtrij blijft
  de terugval zonder service worker en wordt bij uitloggen gewist.
- Tests: `test/offline.test.js`.

## 0.57.0

Urenregistratie en materiaalverbruik op de werkorder.

- **Opslag** (`backend/src/worklog.js`, migratie 23 in `MIGRATIONS` én
  `PG_MIGRATIONS`): tabellen `work_order_hours` (datum, begin/eind/pauze of
  direct minuten, soort werk|reistijd|meerwerk, werkstap, opmerking) en
  `work_order_materials` (datum, code, omschrijving, eenheid, aantal;
  negatief = retour; `material_id` = geplande regel, leeg = extra;
  `stock_movement_id` voor voorraadbeheer). `user_id` zonder FK, naam in
  `user_name`; `client_id` (UUID uit de browser, uniek per tenant) maakt
  boeken idempotent voor offline synchroniseren. Indexen met `tenant_id`
  vooraan.
- **Rekenkern** `frontend/werkorders/worklog-core.js` (UMD, ook op de
  server): `cleanHours`, `cleanMaterial`, `minutesBetween`, `totals`
  (geboekt tegenover gepland, per soort/medewerker/artikel).
- **API**: `GET /api/workorders/:id/worklog`, `POST|PUT|DELETE
  /api/workorders/:id/hours[/:eid]` en `.../materials[/:eid]` (recht
  `werkorders`; eigen regels, met recht `planning` ook voor collega's en na
  status Gereed/Geannuleerd, anders 409 `locked`), `GET /api/worklog?from&to[&user]`
  (urenstaat, zonder `planning` alleen eigen uren, max. 400 dagen). Body-limiet
  32 kB. Werkorderoverzicht geeft `logged` (één UNION-query).
- **Voorraad**: `workLogStore.hook(fn)`; `fn(tenantId, { id, work_order_id,
  code, qty, deleted }, user)` wordt in dezelfde transactie aangeroepen na
  boeken/wijzigen/verwijderen; de teruggegeven id komt in `stock_movement_id`.
  `usedByCode(tenantId, woId)`.
- **Frontend**: kaart *Uren en materiaalverbruik* in de werkorder
  (`worklog.js|.css`, tabbladen, mobiel als kaartjes), wachtrij in
  localStorage bij geen netwerk (verstuurt bij `online`/openen), Excel:
  bladen Uren, Materiaalverbruik en Gepland vs verbruikt bij de werkorder,
  knop **Urenstaat** in het overzicht (per regel, per medewerker en dag,
  materiaal).
- Testdata: uren en verbruik bij de werkorders in uitvoering en gereed.
  Gebruiker verwijderen zet `user_id`/`created_by` op NULL; leegmaken en
  definitief wissen nemen de regels mee.

## 0.56.0

Plan herkennen: vaste AI-uitkomst per tekening, betere herkenning zonder AI
en een lokale herkenning die leert van AI-herkenningen en goedgekeurde plannen.

- **Zonder AI** (`localrecog.js`): textuur per pixel (`normalizedColors`
  geeft `tex`, gemiddelde helderheidsafwijking zonder inkt). Gevlekt
  lichtgroen (getekende planten, boomkroon) telt als beplanting
  (`TEX_PLANTS`). Gazon: losse snippers (< 10% van het grootste stuk) weg,
  daarna sluiten met straal 2,5% van het beeld over beplanting/papier
  (watermerk, tekst), en alleen gaten die droog moeten blijven (bestrating,
  water) worden een sleutelgat; een border of boom in het gras hoort bij het
  gazon. `dropIslands`: groepjes vlakken ver van de tuin met < 10% van de
  oppervlakte (logo, legenda) vallen weg. Op het voorbeeldplan van
  Daniël: 1 gazon i.p.v. 5, 9–12 koppen i.p.v. 55, DU 43% → 71–74%
  (vaste test met `test/fixtures/tuinontwerp-voorbeeld.png`, kleine
  PNG-lezer `test/png.js`).
- **Plaatsen** (`planner.js`): randjes korter dan 0,6 m in de
  plaatsingsvorm worden weggewerkt (`collapseShortEdges`), zodat een trapje
  geen drie hoekkoppen krijgt.
- **Vaste AI-uitkomst**: tabel `plan_recognitions` (migratie 22, SQLite en
  PostgreSQL, `recognitions.js`). `/api/plan/analyze` bewaart elke
  herkenning onder SHA-256 van de afbeelding + model + versie van de
  opdracht (`PROMPT_VERSION` in planAnalyzer.js) per omgeving en geeft
  dezelfde tekening daarna uit de opslag (`recognition.cached`, geen
  kosten, telt niet voor de daglimiet). `fresh: true` herkent opnieuw;
  knop **Opnieuw herkennen met AI** in stap 1.
- **Leren**: na een AI-herkenning of het goedkeuren van een plan telt de
  planner per kleur/textuur-vakje (8×8×8 kleuren × 3 texturen) welk type
  vlak er lag (`LocalRecognizer.learn`/`samplesFromPixels`) en stuurt alleen
  die tellingen naar `POST /api/plan/learn` (bij de herkenning, één keer;
  of bij een goedgekeurd plan met recht `plannen.goedkeuren`). `GET
  /api/plan/learned` telt de laatste 300 voorbeelden van de omgeving op
  (goedgekeurd plan telt dubbel, cache 60 s); de lokale herkenning
  gebruikt een vakje vóór de vaste regels als het minstens 40 gewicht en
  60% eenduidigheid heeft. Geen afbeelding in de database; plan wissen
  (AVG) wist ook de tellingen van dat plan; omgeving leegmaken wist alles.
- Testdata: drie herkende plannen met kleurtellingen.

## 0.55.0

Legenda in de tekening van de beregeningsplanner.

- **Legenda over het canvas** (rechtsboven, in elke stap): vlaktypes met
  totaal oppervlak, beregeningswijze in beplanting (druppelslang,
  druppelaars), sproeiers, zones met hun type en de systeemelementen. Alleen
  wat in het plan staat; zonder vlakken alle vlaktypes als sleutel.
  Inklapbaar, stand per browser onthouden (`localStorage`
  `aquatech-legenda-open`, op een smal scherm standaard dicht). Schuift
  onder de tekenbalk als die zichtbaar is.
- Symbolen getekend met dezelfde canvascode als de tekening
  (`Editor.legend()` + `_legendSwatch`), dus altijd gelijk aan het plan.
- **Export**: *Plan als PNG* en de afbeelding in de Excel-export hebben de
  legenda als vak rechts naast de tekening; *Afdrukken* neemt de legenda mee
  als die open staat.

## 0.54.0

Inzicht in de kosten van AI, modelkeuze en een eigen sleutel per organisatie.

- **Beheer → AI-kosten**: elk AI-verzoek (nu: plan herkennen) staat in de
  nieuwe tabel `ai_usage` met gebruiker, omgeving, functie, model,
  resultaat, tokens in/uit/cache, duur en kosten in dollar en euro
  (migratie 21, SQLite en PostgreSQL). Totalen per dag of maand, per
  gebruiker, functie en model, losse verzoeken met details en een
  Excel-export (`aiusage.js`, API `/api/admin/ai-usage[/requests]`).
  Ook mislukte verzoeken die tokens kostten (weigering, te lang,
  onleesbaar) tellen mee. Geen afbeelding of antwoord in het logboek;
  bewaartermijn = die van het auditlog.
- Een hoofdbeheerder ziet ook **alle organisaties** samen
  (`?scope=all`, uitsplitsing per organisatie) of één andere omgeving
  (`?tenant=`); een gewone beheerder krijgt daarop 403.
- **Modelkeuze** per organisatie in Beheer → Instellingen (instelling
  `aiModel`: Opus 5.5, Sonnet 5.5, Haiku 5.5 of Fable 5.1, met prijs en
  uitleg); prijzen gedeeld in `frontend/shared/ai-models.js`. Server-side
  fallback alleen bij modellen die het ondersteunen. **Sleutel testen**
  controleert het gekozen model.
- **Eigen API-sleutel per organisatie**: de sleutel uit de Docker-omgeving
  geldt alleen voor de hoofdorganisatie (en diens testomgevingen), nooit
  voor een andere organisatie; die moet een eigen sleutel invullen. Een
  testomgeving zonder eigen sleutel gebruikt sleutel en model van haar
  live-omgeving.
- Instelling `aiEurCentsPerUsd` (koers, standaard 86) en nieuw instellings-
  type `enum`.
- Testdata: AI-verzoeken van de testgebruikers (ook een weigering, een
  ander model en een klant).

## 0.53.0

Betere automatische sproeierplaatsing en instelbare meerstraalsrotators.

- **Automatisch plaatsen** opnieuw opgezet (`planner.js`): de vorm wordt eerst
  vereenvoudigd (Douglas-Peucker) en rechtgetrokken op de hoofdrichting
  (`Geo.simplifyClosed`, `Geo.dominantAngle`, `Geo.regularize`). Daarna
  worden varianten doorgerekend (vierkant/driehoek, twee richtingen,
  afstanden die het vlak in gelijke stukken delen) met koppen op hoeken,
  randen (zonder gaten) en binnenin, kop-tot-kop. Een snelle eigen beoordeling
  (vaste meetpunten per vlak) kiest de beste; daarna kort een greedy stap per
  kop de worp in als dat minder overspray geeft. Op gekartelde vlakken uit de
  lokale herkenning: 4–8 koppen in plaats van 27–39, DU van 65–77% naar
  86–93%, veel minder water buiten het gazon.
- **Lokaal herkende vlakken worden rechtgetrokken** (`Concept.straighten`),
  zodat ze niet meer uit tientallen kleine knikken bestaan.
- **Meerstraalsrotator per kop instelbaar**: `Catalog.rotatorModels` (MP1000,
  MP2000, MP3000, MP3500, MP Corner met worp- en sectorbereik),
  `fitRotator`, `rotatorModelOf`, `rotatorSetting`. Sproeier krijgt optioneel
  `model`; zonder model kiest de planner de kop bij worp en sproeihoek.
  Eigenschappenpaneel: kop kiezen, worp en sproeihoek binnen het bereik.
- **Grepen in de tekening** voor worp en begin/einde van de sproeihoek van
  de geselecteerde sproeier (alle cirkelsproeiers; rotators binnen het
  bereik van hun kop).
- Stuklijst: sproeikop volgt de gekozen kop (nieuw artikel `ROT-MPCORNER`);
  Excel-blad *Sproeiers* toont de instelling per kop.
- **Koppen automatisch optimaal afstellen** (`Planner.tune`): per kop worp,
  sproeihoek, richting en daarmee de MP-kop kiezen op de neerslagsimulatie
  (incrementeel, snel). Gebeurt altijd: bij automatisch plaatsen, handmatig
  plaatsen en na verslepen (sproeihoek volgt de nieuwe plek); knop *Alle
  koppen opnieuw afstellen*. Met de grepen of het paneel ingestelde waarden
  blijven staan tot je opnieuw afstelt.
- **Werkorder: afstelling per kop** (`heads` in de werkorder, `zonesFromPlan`):
  nr, zone, kop, sector, sproeihoek, worp, linkerrand en plek. Op het scherm,
  op de werkbon (afdrukken) en als Excel-blad *Afstelling koppen*. *Zones en
  afstelling opnieuw uit het plan* ververst ze.
- Testdata: rotators met vaste MP-kop, één ingeregeld met de stelschroef.

## 0.52.0

Klanten tekenen zelf, een installateur controleert.

- **Direct een tekening maken** (inlogpagina): een klant zonder account
  opent de beregeningsplanner, tekent de tuin (ook met een foto of PDF als
  ondergrond en de lokale herkenning) en dient de tekening in met naam,
  e-mail, telefoon, adres en een vraag (*"Kan dit gecontroleerd worden?"*).
  Tot het indienen blijft de tekening alleen in de browser. De knop staat
  er alleen als de organisatie (organisatiecode) dat toestaat; instelling
  in **Beheer → Instellingen → Toegang** (standaard aan).
- **Controle van plannen**: een plan heeft nu een status *Concept*, *Ter
  controle* of *Goedgekeurd*. Een plan van een klant is nooit meteen
  definitief: de klant biedt het **ter controle** aan (of dient het in
  zonder account) en een installateur **keurt het goed**. Een installateur
  keurt een eigen plan in één keer goed. Wijzigt een klant een goedgekeurd
  plan, dan gaat het opnieuw ter controle.
- **Offerte alleen uit een goedgekeurd plan** (ook op de server
  afgedwongen); een losse offerte zonder plan blijft mogelijk.
- **Plannenoverzicht**: kolom en filter *Status* (direct naar
  `plannen/?review=ter_controle`), teller *ter controle*, de vraag en
  contactgegevens van wie zonder account indiende, knoppen *Controleren in
  de planner* en *Goedkeuren*; Excel-export met status en vraag.
- Nieuw recht **Plannen goedkeuren** (standaard beheerder en installateur).
- Het bedrijf krijgt een e-mail bij elke nieuwe aanvraag (als de mailserver
  en het e-mailadres in het bedrijfsprofiel zijn ingesteld). De indiener
  krijgt bewust geen mail: anders kon iedereen via het formulier mail naar
  willekeurige adressen laten sturen.
- Bestaande plannen van beheerders en installateurs gelden als goedgekeurd.
- Testdata: een tekening die zonder account is ingediend, een plan van een
  klant ter controle en een nog niet goedgekeurd plan van een installateur.
- Database: migratie 20 (controlestatus op `plans`, index op
  `tenant_id, review_status, updated_at`), voor SQLite en PostgreSQL.
## 0.51.0

Nieuws: berichten van de organisatie en wat is nieuw in de app.

- **Pagina Nieuws** (`nieuws/`, voor iedereen; tegel op het dashboard en in
  de zijbalk, en in het gebruikersmenu): links de berichten van de
  organisatie, rechts *Wat is nieuw in de app*, een versielogboek in gewone
  taal (zonder technische details) per versie. Wat na het vorige bezoek kwam
  heeft het label **Nieuw**.
- **Melding**: een bolletje met het aantal bij Nieuws (zijbalk, tegel,
  gebruikersmenu), een stip op het rondje rechtsboven en een balk op het
  overzicht zolang er iets nieuws is. Na het openen van de pagina is alles
  gezien (bewaard bij het account, dus op elk toestel). Een nieuw account
  krijgt geen lange lijst, alleen de laatste versie.
- **Berichten plaatsen** (nieuw recht *Nieuwsberichten plaatsen*, standaard
  de beheerder; aan te zetten voor andere rollen in Beheer → Rollen): titel,
  tekst (alinea's, aanklikbare links), voor *alle medewerkers* of *iedereen,
  ook klanten*, bovenaan vastzetten, bewerken en verwijderen. Optioneel ook
  per e-mail naar de collega's (los per ontvanger, via de eigen mailserver);
  klanten krijgen nooit een e-mail. Plaatsen, wijzigen en verwijderen staan
  in het auditlog (zonder de tekst).
- **Versielogboek** in `frontend/nieuws/releases.js`, per punt te beperken
  tot rechten (een klant ziet alleen wat voor hem geldt). Een test eist dat
  de versie uit `package.json` erin staat: bij elke versie-bump een regel
  toevoegen. Gevuld met de versies 0.36.0 tot en met 0.51.0.
- API `GET /api/news`, `POST /api/news`, `PUT|DELETE /api/news/:id` (recht
  `nieuws`), `POST /api/news/seen`; `api/me` geeft `news` (aantal nieuwe
  items, uit een cache van 30 s per omgeving, dus geen extra query per
  pagina). Voorkeuren `newsSeenAt` en `seenRelease` op het account.
- Database: tabel `news` (migratie 19, SQLite en PostgreSQL, index op
  tenant + datum). Testdata: drie berichten van de testbeheerder, één ook
  voor klanten en vastgezet.

## 0.50.0

- **E-mailinstellingen in Beheer → Instellingen** (verplaatst uit Offertes →
  Bedrijfsgegevens). Nieuw: soort **Exchange Online-connector (op IP)**,
  zonder gebruikersnaam en wachtwoord, via poort 25 met verplichte STARTTLS.
  De SMTP-server wordt voorgesteld uit het domein van de afzender.
- Het scherm toont het **WAN-IP van de server** (het openbare uitgaande
  adres, niet dat van Cloudflare) om vrij te geven in de connector, met
  knoppen Kopiëren en Opnieuw bepalen, plus een korte handleiding voor
  Office 365. Vast in te stellen met `WAN_IP` in de Docker-omgeving.
- API: `/api/admin/mail[/test]` en `/api/admin/wan-ip` (alleen beheerders);
  het wachtwoord gaat nooit terug naar de browser.

## 0.49.0

- **Rollen aanpassen** (**Beheer → Rollen**): per rol de rechten aan- en
  uitzetten in één tabel, naam en omschrijving wijzigen en eigen rollen
  toevoegen (medewerker of klant, eventueel met de rechten van een bestaande
  rol als start). Wijzigingen gelden direct en staan in het auditlog. De
  beheerder houdt vaste rechten; een eigen rol kan pas weg als niemand hem
  meer heeft. Rollen gelden voor de hele organisatie, ook in test.
- **Nieuwe rol Planner**: plant werkorders in de agenda, stuurt de
  afspraaklink naar de klant en ziet werkorders en klantdossiers, zonder
  offertes, plannen of beheer. Een planner is zelf geen uitvoerder en ziet
  op het startscherm standaard de hele ploeg.
- **Nieuwe rechten** Planning en Uitvoerder: de planning en het inplannen
  of versturen van een afspraak vragen nu het recht Planning; wie als
  uitvoerder kan worden ingepland, bepaalt het recht Uitvoerder (standaard
  beheerder en installateur, zoals voorheen).
- Testdata: een testplanner (`<code>.planner`) die in de planning start.
- Database: migratie 18 (tabel `roles`, rol van een gebruiker is een vrije
  sleutel), voor SQLite en PostgreSQL.

## 0.48.0

Opdrachten uitbesteden aan andere organisaties op het platform.

- **Uitbesteden**: te veel werk? Een beheerder biedt een werkorder (status
  Nieuw of Gepland) aan bij één andere organisatie of bij iedereen die
  opdrachten ontvangt, met een bericht en eventueel een vergoeding. Vanuit de
  werkorder via menu ⋯ → *Uitbesteden aan andere organisatie*, en terug te
  zien in de nieuwe module **Uitbesteden**.
- **Aannemen of afwijzen**: de ontvangende organisatie ziet het aanbod in
  Uitbesteden → *Aangeboden aan ons* en neemt het aan of wijst het af (met
  toelichting). Wie aanneemt krijgt een eigen werkorder (eigen nummer) met de
  klantgegevens, werkstappen, zones en materialen. Bij een open aanbod krijgt
  de eerste die aanneemt de opdracht.
- **Alleen met opt-in**: versturen en ontvangen staan standaard uit en zet de
  beheerder van de organisatie aan in Beheer → Instellingen → Uitbesteden,
  met een werkgebied dat andere organisaties zien. Recht `uitbesteden`
  (beheerder). Een testomgeving werkt alleen met andere testomgevingen.
- **Alleen delen wat nodig is**: vóór het aannemen ziet een andere organisatie
  geen klantnaam, adres, contactgegevens of instructies, alleen omschrijving,
  plaats (postcodecijfers en woonplaats), planning, werkstappen met uren en
  materialen. Offerte, prijzen, foto's en de eigen ploeg gaan nooit mee. De
  uitbesteder ziet daarna alleen de voortgang (status, planning, afgevinkte
  stappen, opleverdatum), bij de werkorder en in Uitbesteden.
- Berichten per e-mail (als er een mailserver is ingesteld) bij een nieuw
  aanbod, aannemen en afwijzen; alles in het auditlog.
- Tabel `work_order_offers` (migratie 17, SQLite en PostgreSQL); testdata
  biedt een geplande werkorder aan andere testomgevingen aan.

## 0.47.0

- **Snellere database (Supabase)**: elk verzoek kost minder rondgangen naar
  de database en haalt alleen op wat het toont. Sessie, gebruiker en tenant
  in één query (was 4 per verzoek); de laatste-activiteit wordt alleen nog
  geschreven als die ouder is dan 5 minuten; scripts en stylesheets van een
  pagina controleren de sessie één keer per 30 seconden.
- **Plannen opslaan** leest het plan (met de achtergrondafbeelding van
  megabytes) niet meer terug uit de database; het plannenoverzicht haalt
  alleen de vlakken en aantallen op. Verwijderen leest het plan zonder
  achtergrond.
- **Eén query in plaats van twee of meer**: offerte en werkorder openen,
  klantportaal (was één query per werkorder), klantdossier (foto's per
  installatie), supporttoestemmingen in Hoofdbeheer, klantaccounts bij een
  offerte, het startscherm (foto's alleen van de klussen van die dag).
- **Geen overbodige kolommen**: gebruikersbeheer zonder wachtwoord-hashes,
  werkorderlijsten zonder versleutelde klantlink, controles bij bewerken
  zonder offerte-inhoud en handtekening.
- **Nieuwe indexen** (migratie 16, SQLite en PostgreSQL): historie en plannen
  per gebruiker, werkorders per uitvoerder en datum, verlopen sessies,
  impersonaties per gebruiker.
- **Nergens meer `SELECT *`**: elke query noemt de kolommen die hij nodig
  heeft, zodat een nieuwe (grote) kolom nooit ongemerkt meekomt.
- `test/queries.test.js` bewaakt het aantal queries, de hoeveelheid data en
  dat er geen `SELECT *` in de backend staat.

## 0.46.1

Beveiligingscontrole.

- **Limieten per bezoeker**: achter de Cloudflare-tunnel kwam elk verzoek van
  hetzelfde adres (de tunnel), dus golden de inloglimiet (10 per kwartier) en
  de limiet op openbare offerte- en afspraaklinks voor alle bezoekers samen:
  één persoon kon zo het inloggen voor iedereen blokkeren. De app gebruikt nu
  het echte bezoekers-IP (`CF-Connecting-IP`), maar alleen als het verzoek van
  een proxy in het eigen netwerk komt. Ook het auditlog toont nu dat adres.
- **Geen toegang tot het eigen netwerk**: de mailserver en de webshop die een
  organisatie invult, moeten een openbaar adres hebben. De naam wordt eerst
  opgezocht; interne adressen (LAN, Docker, Tailscale, localhost) worden
  geweigerd. De mail gaat naar het gecontroleerde adres, het certificaat
  blijft op naam gecontroleerd.
- **Verzoeken van andere subdomeinen** die iets wijzigen worden geweigerd
  (`Sec-Fetch-Site`); SameSite-cookies houden andere sites al buiten, maar
  niet de andere apps onder hetzelfde domein.

## 0.46.0

- **Geen tussenstappen meer**: een offerte die u vanuit het portaal, een
  klantdossier, een werkorder of de planner opent, verschijnt meteen (zonder
  eerst het overzicht), net als werkorders. De terugknop brengt u terug naar
  waar u vandaan kwam (bijv. **← Mijn portaal**, **← Klantdossiers**,
  **← Werkorders**), via de echte terugstap van de browser.
- **Startpagina zonder omweg**: met een startpagina in Mijn profiel gaat de
  app daar direct heen; het dashboard wordt niet eerst opgebouwd (de server
  zet de startpagina in de pagina, `shared/common.js` volgt hem meteen).
- **Sneller laden**: kopbalk, zijbalk en module delen één verzoek voor
  `api/me` en `api/config` (was twee tot vier per pagina); werkorders,
  offertes, profiel, portaal en klantdossier halen hun gegevens tegelijk op
  in plaats van na elkaar. Scripts en stylesheets met versienummer blijven
  in de browsercache (`immutable`), dus geen controle meer bij elke klik. De
  Excel-bibliotheek (bijna 1 MB) laadt pas bij de eerste export.
- Terug op de planning, het dashboard, het portaal of een dossier via de
  knop Terug: de gegevens worden opnieuw opgehaald, zodat een gewijzigde
  status meteen klopt.
- Planner: **Nieuw project** vraagt alleen nog om bevestiging als er
  werkelijk iets verloren kan gaan.

## 0.45.0

- **Rechtstreeks naar de werkorder**: een klik op een afspraak in de planning
  (of op het startscherm, in een klantdossier of vanuit een offerte) opent
  meteen de werkorder, zonder eerst het werkorderoverzicht te tonen. De
  terugknop gaat terug naar waar u vandaan kwam (bijv. **← Planning**).
- **Korte omschrijving op de afspraak**: elke afspraak in de planning toont
  wat er gedaan moet worden: de eerste regel van de instructies, anders de
  omvang (zones, sproeiers, m² gazon) en de uitvoeringsstappen uit de offerte
  (`Core.summary`, veld `summary` in de werkorder-API). Ook op het startscherm
  van de installateur als er geen instructies zijn.

## 0.44.0

- **Kleuren kiezen**: een hoofdbeheerder kiest onder **Hoofdbeheer → Kleuren**
  de hoofd-, actie- en accentkleur van de app, met een live voorbeeld. Het
  standaardthema geldt voor alle organisaties (ook inloggen en de openbare
  offerte- en afspraakpagina); een organisatie kan een eigen thema krijgen,
  dat haar testomgevingen volgen. Zonder keuze blijft de huisstijl van
  AquaTech Service, met een knop om die terug te zetten.
- **Leesbaar**: kleuren die te licht zijn voor witte tekst worden geweigerd
  (hoofdkleur minimaal 4,5:1, actiekleur 3:1); de donkere en lichte tinten
  worden afgeleid en blijven leesbaar.
- Vensters in Beheer/Hoofdbeheer en de hulp in de planner vallen niet meer
  half achter de zijbalk.
## 0.43.0

- **Mijn profiel** (nieuwe pagina `profiel/`, voor elke rol met een eigen
  account): naam, e-mailadres en telefoonnummer wijzigen, persoonlijke
  voorkeuren en het wachtwoord wijzigen op één plek. Bereikbaar via het
  gebruikersmenu rechtsboven en onderaan de zijbalk.
- **Gebruikersmenu in de kopbalk**: de losse knoppen *Wachtwoord* en
  *Uitloggen* zijn vervangen door een rondje met initialen (met de naam op
  een breed scherm) dat een menu opent met *Mijn profiel* en *Uitloggen*.
  Zo past de kopbalk ook op de telefoon.
- **Voorkeuren**: *Startpagina* (de app opent na het starten of inloggen in
  een gekozen module) en *kopie van verstuurde offertes en afspraken* (bcc
  naar het eigen e-mailadres).
- **Versienummer** staat niet meer in de kopbalk; beheerders zien het op
  Mijn profiel.
- Database: kolommen `email`, `phone` en `preferences` (JSON) op `users`
  (migratie 15, SQLite en PostgreSQL). API `GET`/`PUT /api/account/profile`;
  het logboek legt vast welke velden zijn gewijzigd, nooit de waarden.
  Beheerders zien e-mail en telefoon in het gebruikersoverzicht (API).
- Testdata: testaccounts hebben een e-mailadres, telefoonnummer en
  voorkeuren.

## 0.42.0

- **Startscherm voor installateurs**: het overzicht begint met *Vandaag*:
  de klussen die vandaag op je naam staan (ook elke werkdag van een
  meerdaagse klus, met "dag 2 van 3"), op starttijd. Per klus de tijd,
  status, klant, adres met **Route**, **Bellen**, de werkplekafspraken en
  instructies, de voortgang van de werkstappen en directe knoppen naar de
  werkorder en de foto's. Bladeren per dag, **Hele ploeg** toont de klussen
  van iedereen (standaard voor beheerders), en staat er niets gepland dan
  zie je de eerstvolgende klus. Gemaakt voor de telefoon.
- API `GET /api/my-day?date=JJJJ-MM-DD[&all=1]` (recht werkorders).

## 0.41.0

- **Zijbalk netjes uitgelijnd**: de lijn onder het logo in de zijbalk ligt nu
  precies op de onderkant van de kopbalk, op elke pagina (de hoogte van de
  kopbalk wordt gemeten, ook in de planner waar die hoger is).
- **Mijn portaal** heeft een eigen icoon (persoon) in plaats van het huisje,
  zodat het niet meer op een dubbel *Overzicht* lijkt.
- **Geen "Binnenkort" meer in de zijbalk**: de zijbalk toont alleen modules
  die er zijn en aan staan. Aan- en uitzetten gaat bij Beheer > Instellingen >
  *Modules* (geldt voor zijbalk en dashboard); geplande modules staan daar
  als "binnenkort" en zijn aan te zetten zodra ze klaar zijn.

## 0.40.0

- **Planning als agenda** met drie weergaven, te wisselen bovenaan:
  - **Dag**: de tijd verticaal en de installateurs naast elkaar als kolommen
    (Outlook-achtig), met een rode lijn op het huidige tijdstip. Op een
    telefoon scroll je horizontaal langs de installateurs.
  - **Werkweek**: de tijd verticaal en de dagen als kolommen; de kleur van
    een blok is de uitvoerder.
  - **Maand**: maandrooster met de klussen per dag (op een telefoon als
    gekleurde stippen); een dag aantikken opent de dagweergave.
- **Plannen op tijdstip**: sleep een werkorder naar een tijd (per kwartier)
  in de dag- of werkweekweergave. Heeft de werkorder nog geen eindtijd, dan
  volgt het blok meteen uit de **geplande uren uit de offerte** (de
  werkstappen); meer dan een werkdag van 8 uur wordt verdeeld over gelijke
  werkdagen (12 uur vanaf 08:00 = 2 dagen 08:00–14:00). Een blok dat al een
  eindtijd heeft houdt zijn lengte. Hetzelfde gebeurt in de werkorder als je
  een starttijd invult zonder eindtijd. De geplande uren staan op elk blok.
- Filter op uitvoerder (of *Mijn klussen*), weekend aan/uit, naar een datum
  springen, en Excel-export van wat in beeld is. De gekozen weergave wordt
  onthouden; op een telefoon begint de planning in de dagweergave.

## 0.39.0

- **Supabase is de standaard in productie**: de productie-compose gebruikt
  `DATABASE_URL_FILE`; de release-pipeline test elke versie ook tegen
  PostgreSQL voordat er een image komt. SQLite blijft de terugval zonder
  databaseverbinding (lokaal, tests, noodgeval) en het formaat van de
  versleutelde back-ups.
- **Back-up op commando**: `node src/backup.js create` maakt een versleutelde
  back-up, ook van PostgreSQL en terwijl de app draait. `update.sh` doet dat
  vóór elke update (bij Supabase in plaats van de oude kopie van
  `aquatech.db`) en zet bij een mislukte update alleen de image terug.

## 0.38.0

- **Foto's bij werkorders**: in de werkorder de kaart *Foto's van de
  installatie*. Op de telefoon opent **Foto maken** direct de camera,
  **Foto's kiezen** neemt er meerdere tegelijk uit de galerij (op de
  computer ook slepen). Per foto de fase (voor, tijdens, oplevering), een
  bijschrift en of de klant hem mag zien; vergroten met vorige/volgende (ook
  vegen). De browser verkleint foto's naar max. 2048 px (JPEG), waarmee ook
  EXIF en GPS-locatie wegvallen; de server haalt bij JPEG alsnog EXIF/XMP
  weg, accepteert alleen JPEG, PNG en WebP (op inhoud gecontroleerd) en
  max. 100 foto's per werkorder.
- **Veilige opslag**: foto en miniatuur staan versleuteld (AES-256-GCM, eigen
  van de hoofdsleutel afgeleide sleutel, tenant + foto-id als AAD) in de
  database (nieuwe tabel `work_order_photos`, migratie 14). Ze gaan dus mee
  in de versleutelde back-ups en in Supabase, en verdwijnen met het
  definitief wissen van de werkorder, de testomgeving of de tenant.
- **Klantdossiers** (nieuwe module, beheerder en installateur): per klant
  alle installaties met opleverdatum, wie heeft afgetekend en uitgevoerd,
  opmerkingen, ontwerp, zone-indeling, geplaatste materialen, foto's per
  fase en de offertes. Af te drukken als **opleverrapport** (PDF via het
  printvenster), met of zonder interne foto's. Overzicht van alle klanten
  met Excel-export. Een klant hoort bij een dossier via zijn klantaccount of,
  zonder account, via de naam op de werkorder.
- Voor het klantportaal: `GET /api/portal/photos/:id` geeft een klant alleen
  de zichtbaar gezette foto's van zijn eigen werkorders.
- Testdata: foto's bij de opgeleverde werkorder en de werkorder in
  uitvoering.

## 0.37.0

- **Klantportaal** (module *Mijn portaal*, voor klanten): één overzicht met
  wat er voor de klant klaarstaat (offertes om te beantwoorden, afspraken om
  te bevestigen), de werkzaamheden uit zijn offertes met datum, monteur en
  voortgang, zijn offertes en plannen, en de contactgegevens van het bedrijf.
- **Opleverdossier** per werkorder in het portaal: afgevinkte werkzaamheden,
  zones, gebruikte materialen (zonder prijzen), opmerkingen bij de
  oplevering en de foto's voor de klant; af te drukken of op te slaan als
  PDF. Interne gegevens (uren, werkinstructies, locatienotities, ploeg)
  blijven bij de medewerkers.
- Nieuw recht `portaal` voor de rol klant; API `/api/portal`.
- Testdata: een vierde testklant (`klant4`) met een ingeplande werkorder,
  zodat het portaal een afspraak toont.

## 0.36.0

- **Planning** (nieuwe module, tegel op het dashboard en in de zijbalk, voor beheerders en
  installateurs): weekagenda van alle werkorders, met een rij per uitvoerder
  en een kolom per dag (weekend optioneel). Inplannen of verplaatsen door een
  werkorder naar een dag en uitvoerder te slepen; op een telefoon tik je eerst
  op de werkorder en dan op de dag. Ernaast staan de werkorders die nog
  ingepland moeten worden en de klanten die om een ander moment vragen (met
  hun toelichting). Kerncijfers per week en export van de weekplanning naar
  Excel.
- **Werkorders** hebben naast datum en starttijd nu een eindtijd en een
  aantal **werkdagen** (een klus van meer dagen staat op elke werkdag,
  weekenden overgeslagen).
- **Afspraak bevestigen via een link**: vanuit de werkorder stuur je de klant
  de afspraak per e-mail (eigen mailserver), via het eigen mailprogramma of
  als gekopieerde link. Op de openbare pagina (zonder account, ook op de
  telefoon) ziet de klant datum, tijden, werkdagen en adres, zet hij de
  afspraak in zijn agenda (.ics) en **bevestigt** hij met zijn naam, of
  **vraagt hij een ander moment** met een toelichting. Tijdstip, naam en
  IP-adres worden vastgelegd en het bedrijf krijgt een e-mail. Verschuift de
  planning daarna, dan staat de afspraak weer op *wacht op klant* tot de
  klant het nieuwe moment bevestigt. Stand van de afspraak zichtbaar in de
  werkorder, het overzicht en de planning.
- Testdata: de werkorders hebben een afspraaklink en een reactie van de
  klant (bevestigd of ander moment gevraagd).

## 0.35.0

- **Zijbalk voor beheerders**: beheerders en hoofdbeheerders krijgen op elke
  pagina een vaste zijbalk met alle modules (Overzicht, Beregeningsplanner,
  Plannenoverzicht, Offertes, Werkorders, onder *Beheer* Beheer en
  Hoofdbeheer, en de geplande modules onder *Binnenkort*) in plaats van het
  tegeldashboard. De actieve module is gemarkeerd. Welke modules erin staan
  volgt uit de rechten en uit de modules die bij Beheer > Instellingen zijn
  uitgezet, net als bij de tegels; een nieuwe module in
  `dashboard/modules.js` verschijnt er vanzelf in.
- De zijbalk is in te klappen tot een smalle iconenbalk (per browser
  onthouden); de planner begint ingeklapt, zodat de tekening de ruimte houdt.
  Op een smal scherm (telefoon, kleine tablet) is de zijbalk een lade die
  opent met de menuknop links in de kopbalk; het projectmenu van de planner
  blijft rechts.
- Installateurs en klanten houden voorlopig het tegeldashboard.

## 0.34.0

- **Supabase (PostgreSQL) als database**: met `DATABASE_URL` (of
  `DATABASE_URL_FILE` als Docker-secret) gebruikt de app PostgreSQL, bijv.
  Supabase, in plaats van het SQLite-bestand. Zonder die instelling blijft
  alles zoals het was. Het schema in PostgreSQL is gelijk aan dat in SQLite
  (zelfde tabellen, kolommen, controles, foreign keys en indexen), in een
  eigen schema `aquatech` met row level security, zodat de REST-API van
  Supabase er niet bij kan. Verbinding altijd via TLS met controle van het
  certificaat (de root-CA van Supabase zit in de app).
- **Overstap één op één**: `node src/migrate-to-postgres.js` kopieert alle
  gegevens (tenants, gebruikers, sessies, plannen, historie, offertes,
  werkorders, instellingen, webshop, auditlog) ongewijzigd en controleert
  daarna per tabel het aantal rijen en een SHA-256 over alle waarden.
  Versleutelde geheimen blijven met dezelfde hoofdsleutel leesbaar en
  ingelogde gebruikers blijven ingelogd. Stappen in DOCS.md > *Database:
  Supabase (PostgreSQL)*.
- **Back-ups** werken ook met PostgreSQL: de versleutelde back-up is dan een
  kopie van alle rijen als SQLite-bestand (zelfde formaat, zelfde
  terugzetopdracht).
- De hele testsuite draait in CI ook tegen PostgreSQL.

## 0.33.0

- **Tenants verwijderen**: in **Hoofdbeheer** heeft elke live-tenant (behalve
  de hoofdtenant) een knop **Verwijderen**. Ter bevestiging typ je de
  tenantcode over. De tenant gaat definitief weg met al zijn testomgevingen,
  gebruikers, sessies, plannen, historie, offertes, werkorders, instellingen,
  webshopgegevens en auditlog; in de auditlog van de hoofdtenant blijft een
  regel *Tenant verwijderd* staan. Alleen voor hoofdbeheerders.
- **Back-ups verwijderen**: knop **Verwijderen** per back-up in **Beheer →
  Instellingen** (alleen hoofdbeheerders).
- **Geaccordeerde offertes** verwijderen of definitief wissen kan alleen na
  het overtypen van het offertenummer (ook in de API: `{ confirm: nummer }`).
  Verwijderen van een offerte komt nu ook in de auditlog.

## 0.32.0

- **Testdata vult alle features**: naast accounts, plannen en offertes nu ook
  klantlinks (verstuurd en bekeken), opties, digitaal akkoord met naam en
  handtekening, een afwijzing met reden, werkorders (gepland, in uitvoering,
  gereed) en een nepwebshop met prijzen. Klantlinks, reacties en werkorders
  lopen via dezelfde opslaglogica als in de app. Een test controleert dat
  elke tabel met gegevens per tenant testdata krijgt, zodat een nieuwe
  feature de testdata meeneemt.
- **Klantlink zichtbaar bij de offerte**: onder *Digitale offerte* staat het
  adres dat de klant krijgt, met **Kopiëren** en **Openen** (openen telt niet
  als bekeken door de klant). Een verstuurde offerte zonder link zegt dat
  ook; het verzendvenster toont de link die in de e-mail komt.

## 0.31.0

- **Eigen wachtwoord wijzigen**: knop *Wachtwoord* rechtsboven (naast
  Uitloggen) opent de pagina `wachtwoord`. Met het huidige wachtwoord ter
  controle; daarna is de gebruiker op zijn andere toestellen uitgelogd. Na
  10 foute pogingen 15 minuten geblokkeerd; vastgelegd in de auditlog.
- **Wachtwoord wijzigen na eerste aanmelding**: beheerders (Beheer →
  Gebruikers) en hoofdbeheerders (Hoofdbeheer → Gebruikers, nieuwe tenant)
  kunnen per gebruiker afdwingen dat die bij de volgende aanmelding eerst
  zelf een wachtwoord kiest. Standaard aan bij een nieuw account en bij een
  nieuw wachtwoord van een beheerder; aan/uit via de kolom *Nieuw ww.
  verplicht*. Zolang het aan staat toont elke pagina alleen het
  wachtwoordscherm en weigert de API de rest (`password_change_required`).
  Database-migratie 12 (`users.must_change_password`).

## 0.30.0

- **Gebruikers verwijderen**: knop *Verwijderen* (met bevestiging) in Beheer →
  Gebruikers en Hoofdbeheer → Gebruikers, API `DELETE /api/admin/users/:id`
  en `DELETE /api/platform/tenants/:id/users/:uid`. Plannen, offertes en
  werkorders gaan naar de systeemgebruiker *Verwijderde gebruiker*; sessies,
  supporttoestemmingen en impersonaties van het account verdwijnen. Niet
  mogelijk voor het eigen account, de laatste actieve beheerder van een tenant
  en de laatste actieve hoofdbeheerder. Auditregel `gebruiker_verwijderd`.

## 0.29.2

- **Hoofdbeheerder kon niet inloggen** als er nog een organisatiecode in het
  inlogveld stond (de browser onthoudt de code van de vorige inlog) of als
  de naam van de hoofdtenant werd ingevuld. Hoofdbeheerders horen bij de
  hoofdtenant en loggen nu in met elke organisatiecode; gewone gebruikers
  blijven gebonden aan de code van hun eigen organisatie.

## 0.29.1

- **Home Assistant-verpakking verwijderd**: `config.yaml`, `apparmor.txt`,
  `icon.png`, `logo.png` en `repository.yaml` zijn weg. De app draait alleen
  nog als Docker-container (Cloudflare-tunnel, automatische uitrol via CI/CD).
- Versiecheck (`scripts/check_version.py`, workflow `version.yml`) kijkt alleen
  nog naar `backend/package.json`.

## 0.29.0

- **Webshopkoppeling** (prototype, WooCommerce): in **Beheer → Webshop**
  koppelt een beheerder de webshop van de organisatie. De stuklijst in de
  planner, de Excel-export en nieuwe offertes gebruiken dan de naam, prijs
  (omgerekend naar excl. btw), het artikelnummer en de link uit de webshop;
  artikelen zonder koppeling houden de indicatieve prijs.
  - Ophalen via de openbare Store API (geen sleutels) of de REST API v3 met
    alleen-lezen sleutels; de sleutels staan versleuteld in de instellingen.
  - Koppelen op SKU gelijk aan de artikelcode, het productveld
    `aquatech_code` of een handmatige lijst `ARTIKELCODE=SKU`. Het tabblad
    toont welke artikelen nog niet gekoppeld zijn.
  - Per organisatie en per omgeving (een testomgeving heeft een eigen
    koppeling); producten in de nieuwe tabel `shop_products` (migratie 11).
  - In een offerte komt de materiaalopslag niet op regels met een
    webshopprijs (die is al een verkoopprijs); overige regels houden de opslag.
  - Alleen openbare https-adressen; mislukt het ophalen, dan blijven de
    vorige producten staan en ziet de beheerder de foutmelding.

## 0.28.0

- **Werkorders** (nieuwe module, tegel op het dashboard, voor beheerders en
  installateurs; een klant ziet ze niet): van een offerte met status
  **Akkoord** maak je een werkorder, in de offerte met de knop **Werkorder
  maken** of in de module via **Nieuwe werkorder uit offerte**.
- De werkorder bevat het uitvoeringsplan: werkstappen per fase
  (voorbereiding, uitvoering, oplevering) in een logische volgorde, met de
  uren uit de offerte en een kolom voor de werkelijke uren; de zone-indeling
  uit het plan (onderdelen, debiet, leidinglengte en druk per zone); en de
  materiaallijst zonder prijzen om af te vinken bij het verzamelen.
- Inplannen met datum en starttijd, toewijzen aan een uitvoerder, ploeg,
  werkinstructies, bijzonderheden van de locatie en een opleverblok. De
  status volgt vanzelf (datum = gepland, eerste afgevinkte stap = in
  uitvoering) en is ook met de hand te zetten.
- Werkbon als PDF (afdrukversie met afvinkvakjes en aftekenregels) en Excel
  (werkorder, zones en materialen op aparte tabbladen); het overzicht is ook
  naar Excel te exporteren. Nummering `WO-<jaar>-0001` per omgeving.
- Opties uit de offerte die de klant niet heeft gekozen, komen niet in de
  werkorder (materialen en werkstappen).

## 0.27.0

- **Hoofdbeheerders aanmaken**: in Hoofdbeheer opent de knop
  *Hoofdbeheerders* de gebruikers van de hoofdtenant. Daar kun je een nieuwe
  gebruiker meteen hoofdbeheerder maken, of een bestaand account
  hoofdbeheerder maken of dat weer intrekken. Hoofdbeheerders horen altijd
  bij de hoofdtenant en hebben de rol beheerder.
- Alleen een hoofdbeheerder kan een hoofdbeheerder wijzigen, uitschakelen,
  een nieuw wachtwoord geven of uitloggen; een gewone beheerder van de
  hoofdtenant niet meer. De laatste actieve hoofdbeheerder kan niet worden
  ingetrokken of uitgeschakeld.
- **Nieuwe tenant: duidelijke velden voor de eerste beheerder**. Volledige
  naam, gebruikersnaam en wachtwoord staan apart met uitleg eronder; de
  gebruikersnaam vult zich vanuit de naam ("Piet Groen" → `piet.groen`) en
  wordt vanzelf in kleine letters gezet. Een fout geeft een melding die zegt
  wat er mis is, in plaats van de browsermelding "Gebruik de gevraagde
  notatie". Onder het formulier staat waarmee de beheerder inlogt
  (organisatiecode + gebruikersnaam).
- Zelfde uitleg bij het toevoegen van gebruikers in Hoofdbeheer en Beheer.

## 0.26.0

- **Digitale offerte**: per offerte een persoonlijke link (*Digitale offerte*
  in de editor). De klant opent die zonder account, bekijkt de offerte, kiest
  eventuele opties en geeft akkoord met zijn naam, een handtekening (muis,
  vinger of pen) en een vinkje voor de voorwaarden, of wijst af met een reden.
  - Vastgelegd: naam, tijdstip, IP-adres, browser, handtekening, gekozen
    opties, totaalbedrag en een kenmerk (SHA-256) van de geaccordeerde inhoud.
    Daarna ligt de offerte vast; wijzigen kan alleen via een kopie.
  - Je ziet of en hoe vaak de klant de offerte heeft geopend; de link is in
    te trekken. Alleen een hash van het token staat doorzoekbaar in de
    database, het token zelf versleuteld.
  - **Opties**: zet een regel op *Optie* of *Optie (aan)*; de klant vinkt die
    zelf aan of uit en het totaal rekent mee (ook in PDF en Excel).
- **E-mail** via de eigen SMTP-server (Bedrijfsgegevens → E-mail, wachtwoord
  versleuteld): offerte versturen met een knop naar de digitale offerte,
  bevestiging naar de klant na een akkoord en een bericht naar het bedrijf.
  Zonder mailserver opent *Versturen* het bericht in je eigen mailprogramma.
- Klantaccounts geven in *Mijn offertes* op dezelfde manier akkoord (naam,
  handtekening, voorwaarden).

## 0.25.0

- **Gebruikersnamen uniek per organisatie**: de tenant wordt niet meer uit de
  gebruikersnaam afgeleid. Dezelfde naam (bijvoorbeeld een voornaam) kan in
  meerdere organisaties bestaan; elke gebruiker heeft zijn eigen id.
- **Organisatiecode bij het inloggen**: de inlogpagina vraagt de code van de
  organisatie en onthoudt die in de browser; `login?org=<code>` vult hem in.
  Leeg = de hoofdorganisatie (hoofdbeheerders). De code van een testomgeving
  werkt ook. Beheer → Gebruikers toont de code en een inloglink; de Excel met
  testaccounts heeft een kolom Organisatiecode.
- Blokkade na tien mislukte pogingen geldt per organisatie en gebruikersnaam.
- Migratie 8 verwijdert de platformbrede index op gebruikersnaam; bestaande
  accounts blijven ongewijzigd (ze waren al uniek per tenant).

## 0.24.0

- **Inloggen als een gebruiker (impersonatie)** voor de hoofdbeheerder:
  vanuit Hoofdbeheer → Gebruikers werk je tijdelijk met de rol en rechten
  van een gebruiker. In een testomgeving zonder goedkeuring; in live alleen
  met toestemming die de gebruiker zelf geeft op het dashboard (*Support op
  afstand*, voor 1 uur tot 3 dagen, altijd in te trekken).
- Tijdens een impersonatie staat onderin elke pagina een rode balk met
  **Terug naar eigen account** (één klik); hoogstens 8 uur, en uitloggen
  stopt hem ook.
- Auditlog: start, einde (met reden: gestopt, verlopen, toestemming
  ingetrokken) en elke actie tijdens een impersonatie met de naam van de
  hoofdbeheerder. De gebruiker ziet zelf wie er heeft meegekeken.

## 0.23.0

- **Testomgeving vullen met testdata** (Hoofdbeheer): één knop maakt
  testaccounts voor elke rol (beheerder, twee installateurs, drie klanten)
  met één gedeeld wachtwoord, zeven nepklanten met een volledig getekende
  tuin (gebieden, sproeiers, systeemelementen en zones) en vijf offertes in
  alle statussen. De inloggegevens zijn als Excel te downloaden. Alleen in
  testomgevingen; wat er stond wordt eerst gewist.
- Testaccounts horen bij de testomgeving zelf: inloggen brengt je direct
  daar, een testbeheerder beheert alleen de testaccounts en Leegmaken of
  Verwijderen ruimt ze op. In Hoofdbeheer heeft elke testomgeving een knop
  **Testaccounts**.
- Offertes in een testomgeving kun je aan klantaccounts van live én van de
  testomgeving koppelen.

## 0.22.0

- **Rollen**: hoofdbeheerder, beheerder, installateur en klant. Elke rol
  ziet op het dashboard alleen wat erbij hoort en de API controleert de
  rechten zelf (één bron: `frontend/shared/roles.js`).
  - Hoofdbeheerder: alles, in elke tenant.
  - Beheerder: alles binnen de eigen organisatie.
  - Installateur: plannen en offertes van de hele organisatie, zonder
    gebruikers, instellingen of historie.
  - Klant: alleen de eigen plannen en de offertes die voor hem klaarstaan.
- Bestaande gebruikers worden installateur, gasten worden klant (migratie
  van de database; de oude rolnaam *gebruiker* wordt nog geaccepteerd).
- **Mijn offertes** voor klanten: een offerte koppel je bij *Klantaccount*
  aan een klant; vanaf de status Verzonden ziet de klant de offerte als
  document en kan hij akkoord geven of afwijzen (in het auditlog).
- Plannenoverzicht en offertes: installateurs zien alle plannen en offertes
  van de organisatie; de knop Offerte maken alleen voor wie offertes opstelt.

## 0.21.0

- **Offertes** (nieuwe module): een offerte opbouwen uit een
  beregeningsplan. De stuklijst wordt als materiaalregels overgenomen (met
  instelbare opslag) en de arbeid wordt uit het plan geschat (sproeiers,
  sleuven en leidingen, ventielen, besturing, druppelirrigatie,
  wateraansluiting, inregelen) tegen het uurtarief. Prijzen, aantallen,
  btw-tarief per regel, korting, klantgegevens en teksten zijn aan te passen
  en worden automatisch bewaard. Export als PDF (afdrukversie in huisstijl)
  en als Excel met formules; het overzicht van alle offertes ook naar Excel.
- Vast offertenummer per jaar en tenant, status (concept, verzonden,
  akkoord, afgewezen) en herkenbaar verlopen offertes.
- Bedrijfsgegevens, uurtarief, opslag, voorrijkosten en standaardteksten voor
  offertes per tenant (beheerders, in de module Offertes).
- Knop **Offerte maken** in de planner (stap Stuklijst & export) en in het
  plannenoverzicht.

## 0.20.0

- **Multitenant.** De app kan meerdere klanten (tenants) bedienen, elk met
  eigen gebruikers, plannen, historie en instellingen die de andere tenants
  niet zien. Inloggen blijft op dezelfde URL met gebruikersnaam en
  wachtwoord: de tenant volgt uit het account (gebruikersnamen zijn daarom
  uniek over het hele platform).
- **Hoofdbeheer** (nieuwe module, alleen voor hoofdbeheerders): alle tenants
  met gebruikers, plannen en laatste activiteit; tenants aanmaken (met
  meteen de eerste beheerder), hernoemen, uit- en inschakelen, gebruikers van
  een tenant beheren, een tenant openen om erin te werken, en het overzicht
  exporteren naar Excel. De bestaande beheerders van Aquatech zijn
  hoofdbeheerder geworden; de hoofdtenant kan niet worden uitgeschakeld en de
  laatste hoofdbeheerder blijft actief.
- **Testomgevingen naast live.** Per tenant een of meer testomgevingen met
  eigen plannen, historie en instellingen (bij het aanmaken gekopieerd, en
  desgewenst de huidige plannen). Wisselen gaat via de keuzelijst rechtsboven
  zonder opnieuw in te loggen of een andere URL. In een testomgeving staat
  een oranje streep en label in de kopbalk, en heeft de planner een eigen
  lokaal concept. Testomgevingen zijn leeg te maken of te verwijderen; live
  blijft ongemoeid. Beheerders van een tenant kunnen in de eigen
  testomgevingen werken, gewone gebruikers alleen in live.
- Limieten voor automatisch herkennen (per dag en per IP) gelden nu per
  tenant en per omgeving.
- Sessies horen bij de eigen tenant van het account; het auditlog en de
  bewaartermijnen werken per tenant en per testomgeving. Versleutelde
  geheimen worden bij een nieuwe testomgeving opnieuw versleuteld
  overgenomen.
- Back-ups (de hele database, alle tenants) zijn alleen voor
  hoofdbeheerders, of met de toegangscode van de hoofdtenant. Plan
  definitief wissen werkt in de actieve omgeving.
## 0.19.1

- Home Assistant-add-on: stoppen en herstarten gebeurt weer netjes. Sinds
  de app als gewone gebruiker draait, mocht het init-proces het stopsignaal
  niet doorgeven (AppArmor-profiel miste `capability kill`).

## 0.19.0

- **Versleutelde back-ups**: elke dag een kopie van de database in
  `/data/backups` (of `BACKUP_DIR`), versleuteld met een van de hoofdsleutel
  afgeleide sleutel. Standaard 14 dagen bewaard (Beheer → Instellingen →
  Back-ups, 0 = uit). Daar kun je ook direct een back-up maken en een
  back-up downloaden om elders te bewaren. Terugzetten:
  `node src/backup.js decrypt <back-up> <aquatech.db>`.
- **Plan definitief wissen** (AVG-verzoek, alleen beheerders, in het
  Plannenoverzicht): verwijdert het plan en haalt klant, adres, kopieën en
  IP-adressen uit de historie. Komt in het auditlog.

## 0.17.0

- **Na een update altijd de nieuwe opmaak.** Op de iPhone kon de browser (of
  de Cloudflare-tunnel) na een update nog een oude stylesheet gebruiken bij de
  nieuwe pagina, waardoor de kopbalk rommelig werd (losse "Menu"/✕-knop en
  afgesneden knoppen rechtsboven). De server zet nu de appversie achter elke
  stylesheet en elk script (`css/app.css?v=0.17.0`), zodat elke update ook
  nieuwe CSS en JS afdwingt.

## 0.16.0

Beveiliging van de opslag (getoetst aan OWASP ASVS niveau 2 en de AVG).

- **Geheimen versleuteld**: de API-sleutel en de toegangscode staan
  versleuteld in de database (AES-256-GCM). De hoofdsleutel staat in
  `/data/master-key` of, beter, los van de data in `AQUATECH_MASTER_KEY_FILE`
  (Docker-secret). Bestaande waarden worden bij de start vanzelf versleuteld.
  **Bewaar een kopie van de hoofdsleutel**: zonder die sleutel zijn de
  opgeslagen geheimen onbruikbaar.
- **Sessies op de server**: uitloggen, een nieuw wachtwoord, uitschakelen of
  *Uitloggen* bij een gebruiker (Beheer → Gebruikers) beëindigt een sessie
  meteen, ook op andere toestellen. Een sessie verloopt na 14 dagen zonder
  gebruik en uiterlijk na 30 dagen (instelbaar). De cookie bevat alleen een
  willekeurig token; de database alleen de hash daarvan. **Iedereen moet na
  deze update één keer opnieuw inloggen.**
- **Wachtwoorden**: minimaal 12 tekens, niet de gebruikersnaam en geen
  voorspelbare woorden (zoals *wachtwoord2024*). Sterkere hash (scrypt
  volgens OWASP); bestaande wachtwoorden blijven werken en krijgen bij de
  volgende inlog de sterkere hash. Na 10 mislukte pogingen is een account
  een kwartier geblokkeerd.
- **Installatiecode**: het eerste beheerdersaccount aanmaken kan alleen met
  de eenmalige code uit het serverlog (`docker compose logs aquatech`) of
  met de toegangscode, zodat niemand anders het beheer kan overnemen.
- **Auditlog** (Beheer → Auditlog): inloggen (ook mislukt), uitloggen,
  gebruikers- en instellingswijzigingen. Nooit wachtwoorden of sleutels.
- **Bewaartermijnen (AVG)**: IP-adressen in historie en auditlog worden na
  90 dagen gewist, auditregels na 365 dagen verwijderd (instelbaar onder
  Beheer → Instellingen).
- **Database**: alleen leesbaar voor de app (rechten 0600), verwijderde
  gegevens worden overschreven (`secure_delete`), integriteitscontrole bij de
  start. De server draait in de container als gewone gebruiker (niet root).
- **Beveiligingsheaders**: Content-Security-Policy, geen inbedden in frames,
  HSTS via https en geen caching van API-antwoorden.

## 0.15.0

- **Eerste beheerder in de browser.** Zolang er geen beheerdersaccount is,
  toont de app bij het openen het scherm *Welkom bij Aquatech* om het eerste
  beheerdersaccount (naam, gebruikersnaam, wachtwoord) aan te maken. Je bent
  daarna meteen ingelogd en het scherm verschijnt niet meer. De
  automatisch aangemaakte toegangscode in het log is vervallen.
- **Inloggen is standaard verplicht**: iedereen logt in met een eigen
  account. Gasten zonder inloggen kun je weer toestaan onder **Beheer →
  Instellingen**. De toegangscode blijft optioneel bestaan.
- De laatste actieve beheerder kan niet meer worden uitgeschakeld of
  gebruiker gemaakt (anders zou iedereen een nieuwe eerste beheerder kunnen
  aanmaken).
- **Los van Home Assistant**: geen ingress en geen HA-paneel meer (dat gaf
  automatisch beheerdersrechten), geen app-opties (`access_code`,
  `anthropic_api_key`, `ai_daily_limit`) meer; alles staat in de app onder
  Beheer → Instellingen of als omgevingsvariabele in Docker. De versie staat
  nu in `package.json`. De Home Assistant-verpakking blijft tijdelijk alleen
  bestaan zodat de huidige installatie deze update nog krijgt.

## 0.14.0

- **Nieuw: Plannenoverzicht** (tegel op het dashboard en *Alle plannen →*
  bij Mijn plannen): alle plannen in één tabel met projectnaam, klant, adres,
  gazon- en totale oppervlakte, vlakken, sproeiers, zones en datums.
  Sorteren door op een kolomkop te klikken, zoeken, totalen bovenaan en
  export naar Excel. Klik op een plan voor de details of open het in de
  planner.
  - Gebruikers zien alleen hun eigen plannen.
  - Beheerders zien de plannen van iedereen, met de gebruiker, het aantal
    aanvragen, een filter per gebruiker, eventueel ook verwijderde plannen,
    en per plan de tijdlijn uit de historie.

## 0.13.0

- **Mobiele navigatie verbeterd**: geen horizontaal scrollen meer op de
  telefoon.
  - Beregeningsplanner: Voorbeeld, Nieuw, Mijn plannen, Openen, Opslaan,
    Help en Naar het overzicht staan in een **hamburgermenu** (☰) dat als
    lade van rechts uitschuift; ongedaan maken/opnieuw blijven direct
    bereikbaar in de kopbalk. Ook op tablets (tot 1100 px) wordt het menu
    gebruikt, zodat de kopbalk niet meer over meerdere regels loopt.
  - Gereedschapsbalk op de telefoon: alleen iconen, en raster en lagen in
    een uitklapmenu **Lagen ▾**.
  - Dashboard en Beheer: compacte kopbalk (naam ingekort) en de tabbladen
    van Beheer in twee rijen.

## 0.12.0

- **Nieuw: instellingenscherm** onder **Beheer → Instellingen** (alleen
  beheerders), los van de Home Assistant-configuratie:
  - API-sleutel van Anthropic invullen, testen (zonder kosten) en
    verwijderen; de sleutel gaat nooit terug naar de browser, je ziet alleen
    de laatste 4 tekens;
  - AI-herkenning aan/uit, maximum per dag en per uur per IP-adres;
  - toegangscode wijzigen of verwijderen (andere toestellen worden
    uitgelogd, jij niet);
  - modules op het dashboard aan- of uitzetten.
  Alles staat in de database en werkt meteen, zonder herstart. De HA-opties
  `access_code`, `anthropic_api_key` en `ai_daily_limit` blijven werken als
  startwaarden zolang er in het scherm niets is opgeslagen.
- **Klaar voor een losse Docker-server** zonder Home Assistant:
  `docker compose up -d --build` (zie *Losse server (Docker)* in de
  documentatie). Bij de eerste start zonder toegangscode en zonder
  beheerdersaccount maakt de app zelf een toegangscode aan en zet die in het
  log. De container stopt netjes bij `docker stop` en heeft een healthcheck.

## 0.11.0

- **Nieuw: historie van aanvragen en gebruikers met rollen.** De app heeft
  nu een database (`/data/aquatech.db`, in de HA-back-ups).
  - **Mijn plannen**: elk plan wordt automatisch ook op de server bewaard.
    Gebruikers zien alleen hun eigen plannen (in de planner en op het
    dashboard).
  - **Beheer** (nieuwe module, alleen voor beheerders): historie van alle
    aanvragen met zoeken, filteren, details en Excel-export; overzicht van
    alle plannen; gebruikers aanmaken, rol wijzigen, wachtwoord resetten en
    uitschakelen.
  - Rollen: het HA-paneel en inloggen met de toegangscode zijn beheerder;
    accounts krijgen de rol beheerder of gebruiker. Zonder toegangscode
    krijgt elke browser een eigen anonieme gast.
  - Inlogpagina ook op `.../login`, met gebruikersnaam en wachtwoord (of
    alleen de toegangscode, zoals voorheen). Bestaande inlogs blijven geldig.
- Opgelost: automatisch herkennen vanuit de planner (`beregening/`) riep de
  API op het verkeerde pad aan; de API is nu ook onder elke module
  bereikbaar.
## 0.10.0

- **Huisstijl van AquaTech Service** (aquatechservice.nl) in het dashboard,
  de beregeningsplanner en de inlogpagina: het AquaTech Service-logo in de
  bovenbalk (op de telefoon alleen het schild), navy balken en kopteksten,
  groene knoppen en het lettertype Montserrat (lokaal meegeleverd, werkt ook
  zonder internet en onder Home Assistant).
- Nieuw icoon en logo in Home Assistant met het schild van het logo.

## 0.9.0

- **Nieuw: Aquatech-dashboard als startpagina.** De app is nu de basis van
  een groter pakket: de startpagina toont tegels per module. De
  beregeningsplanner is de eerste module; *Planning* en *Voorraadbeheer*
  staan er al als "binnenkort".
- De planner staat nu op `beregening/` (bijv.
  `https://aquatech.den-hollander.com/beregening/`) en heeft linksboven een
  knop **Overzicht** terug naar het dashboard. Het opgeslagen plan blijft
  gewoon staan; het dashboard toont het onder *Verder werken*.
- Het HA-zijpaneel heet nu **Aquatech** (was *Beregening*); de app heet
  in de add-on-winkel ook *Aquatech*. De slug blijft gelijk, dus de
  Cloudflare-tunnel en instellingen werken ongewijzigd.

## 0.8.0

- **Intekenen op telefoon en tablet**:
  - tik om een hoekpunt, element of sproeier te plaatsen (bij loslaten);
    met één vinger slepen verschuift het plan, knijpen met twee vingers
    zoomt — een pinch zet nooit per ongeluk een punt neer;
  - tekenbalk boven het plan met **Punt terug**, **Vorm sluiten** en
    **Stoppen/Annuleren** (vervangt Backspace, Enter en Esc);
  - ruimere raakzones voor hoekpunten, randmiddens, sproeiers en het
    eerste punt (vangzone zichtbaar), grotere grepen en de maat naast in
    plaats van onder de vinger;
  - geen 'ghost click' meer op het paneel dat na een tik verschijnt.
- **Mobiele lay-out**: plan bovenaan, stappenpaneel eronder dat inklapt
  tijdens tekenen (knop **▾ Paneel**), compacte, scrollbare top- en
  gereedschapsbalk en grotere knoppen bij touchbediening.
- Eigenschappen zijn op tablet en telefoon nu bereikbaar als zwevende kaart
  zodra iets geselecteerd is (voorheen verborgen onder 1100 px breed).

## 0.7.0

- **Lokale herkenning werkt nu ook op foto's en scans van getekende plannen**
  (potlood, stift), niet alleen op digitale plannen:
  - ongelijke belichting, grijs of getint papier en een kleurzweem worden
    gecorrigeerd (papierkleur over het hele vel geschat); het papier zelf
    wordt niet meer als één groot "droog te houden" vlak gezien;
  - bleke potloodkleuren en arcering worden uitgemiddeld; zwarte lijnen en
    tekst tellen daarbij niet mee en worden geen grijze "verharding" meer;
  - geel (terras, vlonder) wordt verharding, blauwgroen wordt heesters;
  - een gazon midden in de verharding valt niet meer binnen het
    verhardingsvlak (grote gaten blijven open);
  - titelblok, legenda en de rand van de foto (tafel) worden genegeerd.
- **Schaal**: staat er geen maat met maatlijn op het plan, dan vraagt de
  planner hoe breed de tuin is, in plaats van aan te nemen dat het hele vel
  30 m breed is (leeg laten = tuin 10 m). Bij een PDF met "schaal 1:N" wordt
  de schaal exact uit het paginaformaat berekend.
- Maten lezen is betrouwbaarder: een maatlijn die de tekst raakt wordt goed
  gemeten, "10,00 m" met lage OCR-betrouwbaarheid telt mee, en een gemiste
  komma ("100 m") of "1:100" gelezen als "1100" geeft geen verkeerde schaal
  meer.
- Samen met het lezen van labels uit 0.6.0: de getekende omtrek van een vlak
  (lijn zonder vulling) wordt nog steeds genegeerd, ook met de nieuwe
  sleutelgatsnede.

## 0.6.0

- **Labels lezen, ook handgeschreven.** Woorden als *gras*, *gazon*, *terras*,
  *border*, *beplanting*, *haag*, *vijver*, *grind*, *woning*, *plantenbak*
  (Nederlands, Duits en Engels; kleine schrijf- en leesfouten mogen) bepalen
  het soort vlak waarin ze staan:
  - in een gekleurd plan gaat het label vóór de kleur (een groen vlak met
    "border" wordt beplanting);
  - in een lijntekening of handschets wordt het vlak dat door de getekende
    lijnen rond het label wordt omsloten automatisch uitgetrokken.
- Tekstherkenning met Nederlandse taaldata, in meerdere rondes (normaal en
  zwart-wit, recht en gedraaid) voor betere resultaten bij handschrift.
- Bij een schaal uit één maat toont de planner welke maat gebruikt is en de
  resulterende planbreedte, zodat een verkeerde lezing direct opvalt.

## 0.5.0

- **Plan herkennen zonder AI.** "Plan laden en concept maken" werkt nu ook
  zonder API-sleutel, volledig in de browser en gratis:
  - vlakken worden op kleur herkend (groen = gazon, donkergroen = haag,
    bruin/roze = beplanting, grijs/beige = bebouwing en verharding,
    blauw = water), gaten door tekst en lijnen worden gedicht;
  - de schaal wordt gelezen uit maten met een maatlijn ("12,00 m", "450 cm",
    "8500" mm), ook verticale maten, via lokale tekstherkenning.
- Met een API-sleutel kies je in stap 1 tussen **Lokaal** en **AI**. Lukt de
  AI niet (bijv. geen tegoed), dan wordt automatisch lokaal herkend.

## 0.4.2

- Is het API-tegoed bij Anthropic op, dan meldt "Plan laden en concept maken"
  dat nu duidelijk (in plaats van "Herkennen mislukt (502)").

## 0.4.1

- **Duidelijkere foutmelding bij "Herkennen mislukt".** De melding van de
  AI-dienst wordt nu volledig getoond en in de log gezet.
- Weigert de AI-dienst het verzoek met de fallback-optie, dan probeert de app
  het automatisch één keer zonder.

## 0.4.0

- **Beregeningsmethode kiezen aan het begin (stap 1)** voor borders, hagen en
  plantenbakken: **druppelslang**, **druppelaars** (losse druppelaar per plant
  of pot via microbuis), **sproeiers** (pop-up 30 cm boven de beplanting) of
  **geen beregening**. Ook het sproeiertype voor het gazon kies je hier.
- **Per vlak afwijken** in het eigenschappenpaneel ("Beregening"), met
  hoeveelheden en gift (mm/u) per vlak.
- **Nieuw vlaktype Plantenbak** (standaard druppelaars); ook herkend bij
  "Plan laden en concept maken".
- Elke methode krijgt eigen zones (andere neerslag), het beregeningsschema
  rekent de looptijd per methode en de stuklijst bevat de juiste onderdelen
  (druppelaars, microbuis, aanvoerbuis, ponstang, 30 cm-sproeierhuizen).

## 0.3.0

- **Plan laden en concept maken.** Laad een tuinontwerp, plattegrond, schets
  of luchtfoto (JPG, PNG of **PDF**) en de planner leest zelf de schaal (via
  een maatlijn of schaalstok) en de vlakken: gazon, borders, hagen, woning,
  terras en bestrating. Daarna worden automatisch de wateraansluiting,
  besturing en ventielkast geplaatst, sproeiers verdeeld, zones ingedeeld en
  leidingen berekend. Alles is daarna gewoon aan te passen.
  Vereist een API-sleutel van Anthropic in de app-configuratie
  (`anthropic_api_key`); met `ai_daily_limit` (standaard 30) begrens je het
  aantal analyses per dag.
- **Toverstaf** (stap 2): klik midden in een vlak op het plan en de rand wordt
  op kleur automatisch uitgetrokken. Werkt ook zonder API-sleutel en offline.
- **Slimmere sproeierkeuze:** de worpwijdte wordt gekozen door meerdere
  varianten door te rekenen met de neerslagsimulatie (minder koppen, weinig
  water buiten het gazon, gelijkmatige verdeling).

## 0.2.2

- **Alle termen in correct Nederlands.** Onder meer *turbinesproeier* (was
  turbineregner), *meerstraalsrotator*, *sproeihoek* (was boog),
  *sproeibereik*, *neerslagkaart*, *gelijkmatigheid*, *beregeningscomputer*
  en *knelkoppeling*; uitvoeringsniveaus heten nu **Basis / Standaard /
  Premium**.
- Eenheden in Nederlandse notatie: m³/u, l/u en mm/u, en een decimale komma
  in maten, labels en de Excel-export.

## 0.2.1

- **Toegangscode is optioneel.** Zonder `access_code` is de planner via
  https://aquatech.den-hollander.com zonder inloggen te gebruiken. Vul je een
  code in, dan is inloggen buiten Home Assistant om weer verplicht.

## 0.2.0

- **Bereikbaar via https://aquatech.den-hollander.com** (Cloudflare-tunnel).
  De app luistert daarvoor ook op poort 3300.
- **Inloggen met een toegangscode** buiten Home Assistant om. Stel de code in
  onder **Configuratie** (`access_code`). Via het HA-zijpaneel is geen code
  nodig. Het toestel onthoudt de inlog een jaar; wijzig je de code, dan moeten
  alle toestellen opnieuw inloggen.

## 0.1.0

- **Eerste versie als Home Assistant-add-on.** De planner is te openen via het
  **Beregening**-paneel in het HA-zijmenu (ingress).
- Stappen: ondergrond & schaal, gebieden tekenen, systeemelementen,
  sproeiers (automatisch of handmatig, met neerslagsimulatie), zones &
  leidingen (drukverlies) en stuklijst met export naar Excel.
- Projecten worden in de browser bewaard; met **Opslaan/Openen** werk je met
  een projectbestand.
