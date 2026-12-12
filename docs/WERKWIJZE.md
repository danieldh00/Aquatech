# Werkwijze (projectonafhankelijk)

Algemene afspraken voor samenwerken met Claude in een project met een coördinator en threads. Bevat geen productkennis: die staat per project in een eigen contextbestand.

**Onderhoud:** wie de werkwijze verandert, werkt dit bestand bij in dezelfde PR. De kopie in de projectbestanden (`werkwijze/WERKWIJZE.md`) blijft gelijk aan deze versie.

## Zo start je een nieuw project
1. **Claude Code op een repo:** kopieer dit bestand naar `docs/WERKWIJZE.md` in de nieuwe repo en maak `CLAUDE.md` van `CLAUDE-sjabloon.md` (Claude Code leest die automatisch en verwijst naar dit bestand).
2. **Claude-project (claude.ai) of andere omgeving:** plak de inhoud van dit bestand in de projectinstructies, gevolgd door de projectcontext uit stap 3.
3. **Vul per project in** (dit bestand bevat dat bewust niet):
   - repo (naam, hoofdbranch, waar de applicatie staat) en CI/reviewregels;
   - omgeving: hosting, database, deploy, servertoegang en wie wat op de server mag draaien;
   - huisstijl (kleuren, logo) en taal/tijdzone van de gebruiker;
   - product, doelgroep en wat nooit gebouwd wordt;
   - bedrijfsregels die code moet kennen (prijzen, rechten, processen);
   - persoonlijke voorkeuren van de gebruiker (zie *Standaardvoorkeuren*).
4. Houd projectkennis buiten dit bestand, zodat het ongewijzigd hergebruikt kan worden. Verbeteringen aan de werkwijze zelf gaan wel hier in.

**Onderhoud:** wie de werkwijze verandert, werkt dit bestand bij in dezelfde PR; de kopie in de projectbestanden blijft gelijk.

## Communicatie
- Kort en zakelijk, in de taal van de gebruiker; tijden in zijn tijdzone.
- Benoem items bij naam, niet alleen bij nummer.
- UX: zo min mogelijk handelingen voor de gebruiker; automatiseer op de achtergrond.
- Een antwoord begint met de uitkomst of de vraag; geen verslag van het werk eromheen.

## Coördinator en threads
- Eén thread per taak. De coördinator praat met de gebruiker, threads voeren uit.
- Een opdracht aan een thread is een gestructureerde brief: **Doel, Wat, Waar** (bestanden/paden), **Regels**, **Klaar als**, **Werkwijze**. Gericht en klein; geen brede verkenning.
- Een thread stopt na de merge. Vervolgvragen gaan naar de nog open thread, geen nieuwe.
- **Harde regel: merge-conflicten voorkomen.**
  - Maximaal 3 codethreads tegelijk, elk in een eigen deel van de code, en nooit twee tegelijk in hetzelfde bestand.
  - Een thread die een migratie of een gedeeld kernbestand raakt, werkt alleen (geen andere codethreads ernaast).
  - Nieuwe codevragen wachten in de wachtrij tot er ruimte is; uitzoekvragen zonder code mogen parallel.
  - Rebase vlak voor de merge; migraties zijn positioneel (zie *Code en PR's*).
  - Grote bestanden splits je pas als er niets anders loopt.
- Updates bundelen: niet bij elke stap een bericht, wel bij een resultaat, blokkade of vraag.
- Groot item: eerst een korte opzet (spec), dan pas bouwen.
- Bundel kleine taken in één thread.

## Meldingen van gebruikers
Meldingen (bugs en wensen, code TAK-xxxx) komen niet van de beheerder maar van collega's die functioneel en soms vaag formuleren. Voor het bouwen gelden deze regels:
- **Eerst vertalen, dan bouwen:** zet elke melding om in een technische opdracht en loop de beslisladder af. Een wens is een probleem, geen ontwerp: los het op in de bestaande structuur, niet letterlijk zoals gevraagd.
- **Bestaat het al?** Dan komt dat als reactie op de melding terug (waar en hoe het werkt) en wordt de melding afgewezen met die reden. Er wordt niets gebouwd.
- **Afwijzen of doorzetten:** strijdig met de projectregels (prijsregels, beveiliging, SaaS-hold, Vue, eigen boekhouding/CRM/HR, afhalen promoten) = afwijzen met reden, of voorleggen aan de beheerder. Raakt het een migratie, een kernbestand of een nieuwe module, dan eerst een korte opzet.
- **Klein en gericht:** geen ombouw of refactor naar aanleiding van een melding. Eén melding, of een bundel gerelateerde meldingen, per PR.
- **Bug altijd met test:** eerst een test die de bug laat zien, dan de fix.
- **Visueel:** een nieuw scherm of ander uiterlijk krijgt eerst mockup-opties bij de melding; bouwen na akkoord.
- **Openbare repo:** in PR's, commits en code alleen `Melding: TAK-xxxx`, nooit namen, klantgegevens of screenshots.
- **Hooks:** de harde verboden (geen nieuwe dependency, nooit `releases.js`) blijven door de guard-hooks afgedwongen.

## Niet wachten
- Wat op de gebruiker wacht, parkeren en doorgaan met de rest.
- Is een stap terug te draaien, doe hem en meld het. Alleen onomkeerbare stappen (productie, bulkverwijdering, bericht naar buiten) wachten op een go.

## Modelkeuze en verbruik
- Standaard Sonnet; een lichter model (Haiku) voor eenvoudig zoekwerk, tekst en kleine fixes.
- Zoeken, aanroepen vinden en tests draaien via kleine verkenners, zodat de hoofdsessie klein blijft; de hoofdsessie schrijft de code en beslist.
- Lokaal eerst alleen de geraakte tests; pas daarna pushen. Een falende run herhaal je alleen voor wat faalde.
- Werk in een draft-PR en zet hem pas op ready als het klaar is.

## Code en PR's
- Nooit rechtstreeks op de hoofdbranch; branch vers vanaf de hoofdbranch.
- Kleine PR's, één onderwerp. Releasenotes-fragment per wijziging in de applicatiecode; versienummers en changelog nooit met de hand.
- **Harde regel (Daniël 2026-11-19): code wordt nooit gemerged zonder geslaagde Claude-code-review én security-review.** Geen admin-merge, geen bypass van de ruleset, ook niet bij haast of een kleine wijziging. Een PR zonder groene review op de huidige head wacht (review opnieuw draaien, nooit omzeilen). Alleen wat de workflow zelf bewust overslaat (docs/tests-only; securityreview alleen bij beveiligingsrelevante code) valt buiten de regel.
- **Docs-only en conflictoplossing zonder zware CI** (Daniël 2026-12-12): de verplichte checks blijven bestaan en slagen, maar de zware jobs slaan over als er niets te testen is. `.github/scripts/eigen-wijzigingen.sh` bepaalt dat per push: alleen `.md` = overslaan; bij een volgende push telt alleen wat nieuw is sinds de vorige geteste kop, mits die vorige kop geen mislukte of lopende checks had. Dus: een push met alleen `.md` slaat over; komt er via een samenvoeging van master code binnen, dan draait alles (die samenvoeging is nergens getest). Nooit met `paths-ignore` op workflowniveau (verplichte checks blijven dan hangen). De Claude-reviews blijven altijd verplicht; bij zo'n push beoordelen ze alleen de conflictoplossing en houden het kort.
- **Geen gedeelde handmatige lijsten in docs**: een index of overzicht dat elke PR bijwerkt geeft mergeconflicten. Gebruik een bestand per item en laat de lijst genereren (`scripts/adr-index.sh`; migratieblokken staan vast in `docs/omzetting/migratienummers.md`, gebruikte nummers = de map `migrations/`).
- Auto-merge pas als CI en de verplichte reviews groen zijn **en** de reviewopmerkingen op de huidige head gelezen en verwerkt zijn (een groene review kan nog open bevindingen hebben). Faalt een review op limieten, draai hem opnieuw.
- Databasemigraties zijn positioneel: neem bij het mergen het eerstvolgende vrije nummer op de hoofdbranch en rebase vlak voor de merge. Er lopen vaak meerdere threads tegelijk.
- Tests voor randgevallen; dezelfde database als productie in de tests.
- UI controleren op 1440 en 375 px via DOM/CSS-meting; geen screenshots tenzij gevraagd.
- Eén diepe beveiligingsscan vóór go-live.
- Draai `/structuurcheck` bij elke grote mijlpaal (bijv. een release met migraties, een nieuwe module of vóór go-live), en kaart structurele verbeteringen (typecontrole, architectuur, tests, beheer) zelf aan als het project groeit.
- Geen modelnamen of -ID's in commits, PR's, code of docs. Nooit secrets, wachtwoorden of persoonsgegevens in repo, chat of geheugen (zeker niet in een publieke repo).
- **Verboden afdwingen met hooks, niet alleen als tekst**: mechanisch controleerbare "niet doen"-regels staan in `.claude/hooks/rules.mjs` en worden door één Node-script (`guard.mjs`, `PreToolUse` in `.claude/settings.json`) geblokkeerd; alleen nieuwe regels in een wijziging tellen. Een nieuw verbod dat zich laat vangen met een patroon: één regel in `rules.mjs` + een test in `guard.test.mjs` (`node --test .claude/hooks/`). Wat oordeel vraagt (merge-voorwaarden, parallelle threads, bedrijfsregels) blijft tekst, CI of branch-protectie. Override alleen door de mens: `AQUATECH_HOOKS_OFF=1`.
- Een nieuwe externe koppeling: instelling in de app, status en logboek zichtbaar, nooit tokens in de uitvoer.

## Beslisladder vóór nieuwe code (tegen overbouwen)
Loop vóór het schrijven van nieuwe code deze trap af en stop bij de eerste trede die het oplost:
1. **Moet het bestaan?** Vraagt de opdracht er echt om? Zo niet: niet bouwen en dat melden.
2. **Bestaat het al in de codebase?** Zoek eerst en hergebruik of breid uit; geen tweede kopie.
3. **Kan de standaardbibliotheek het?** Geen eigen hulpfunctie voor wat al ingebouwd is.
4. **Kan het platform of de browser het native?** (database, HTML/CSS, Web API's) Geen script voor wat CSS of de database kan.
5. **Kan een al geïnstalleerde dependency het?** Gebruik wat er staat.
6. **Pas dan een minimale nieuwe wijziging**, zo klein en eenvoudig mogelijk. Geen nieuwe dependency zonder duidelijke reden, die in de PR-beschrijving staat.

Eenvoud is geen code golf: namen, commentaar en leesbaarheid blijven volgens de codestijl. Geen speculatieve opties, abstracties of instellingen "voor later".

## Standaardvoorkeuren (pas aan per gebruiker)
- Taal en tijdzone: Nederlands, Europe/Amsterdam.
- Exports als Excel (.xlsx), geen CSV, tenzij daar expliciet om gevraagd wordt.
- Term "KPI's" in plaats van "kengetallen" of "cijfers".

## Servertaken en scripts
- Geef de gebruiker nooit losse servercommando's in de chat. Heeft een wijziging iets op de server nodig, voeg dan een servertaak toe die als afvinklijst in de app verschijnt (alleen zichtbaar als er iets openstaat).
- Eén vast commando draait alles, als root op de hypervisor-host (bijv. Proxmox). Gastmachines hebben root-login uit, dus scripts gaan via ssh als gewone gebruiker + sudo.
- Ruwe bestanden van GitHub altijd op een vaste commit-SHA, nooit op een branch.
- Thuisverbinding bij een consumentenprovider: uitgaande poort 25 is waarschijnlijk geblokkeerd; mail via een API (bijv. Microsoft Graph) of poort 587.
- Back-ups instelbaar en zichtbaar in de app, met optioneel een externe kopie.

## Projectbestanden en overzichten
- Doorlichtingen, takenlijsten en rapporten als Excel in de projectbestanden, met een statuskolom die threads bijwerken.
- Een bijgehouden wachtlijst/overzicht wordt bij elke wijziging in de wachtrij bijgewerkt door de coördinator.
- Houd het projectgeheugen compact: durable afspraken en lopend werk, geen lijsten met afgeronde PR's.

## Graphify (code-graph voor threads, besluit Daniël 2026-12-11)
Uitzondering op "geen tools van derden": Graphify (`graphifyy`, vaste versie in `.claude/hooks/graphify-start.sh`) bouwt een kennisgraaf van de code. Het draait alleen als hulpmiddel in de sessie (SessionStart-hook, ~25 s, geen model, geen sleutel; de installatie haalt uv en graphifyy van PyPI, op vaste versie, zonder hashcontrole; de hook slaat CI (`GITHUB_ACTIONS`) over); het zit niet in het image of de app.
- `graphify def NAAM`, `graphify callers NAAM`, `graphify importers BESTAND`, `graphify outline BESTAND`, `graphify query "vraag"` geven file:line zonder brede greps. Een `graph-miss` of leeg antwoord: val terug op `rg`.
- `graphify-out/` staat in `.gitignore` en wordt nooit gecommit (9,7 MB per versie, bouwt in ~12 s opnieuw). Na grote wijzigingen: `graphify update .`.
- Sturing: `.claude/hooks/graphify-guard.sh` (PreToolUse Bash|Grep en Read|Glob) geeft een hint met graph-treffers; alleen een hint, blokkeert nooit, naast `guard.mjs`. Docs: `graphify section "<kopje>"`. Meting 2026-12-11: ≈95% minder contextuitvoer (`graphify/meting-2026-12-11.xlsx`).
