# ADR 0118: Meetcorpus van de planherkenning

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018; de oude schakelaar `planCorpus` blijft zoals hij was), 2026-12-12 · **Vult aan:** ADR 0078 (plan herkennen), ADR 0085 (instellingen overnemen)

## Besluit
- **Schakelaar `planCorpus`** (Beheer > Instellingen > AI, standaard uit, zelfde sleutel als in de oude app). Aan: een goedgekeurd plan bewaart zijn tekening en het eindplan, zodat de herkenning ermee gemeten en verbeterd kan worden. Uit: niets wordt bewaard.
- **Route `POST /api/plan/corpus`** (zelfde adres, velden en foutcodes als de oude app, zodat de schermcode van de planner ongewijzigd blijft): recht `plannen.goedkeuren`, module `beregening`, 20 per uur per gebruiker. Volgorde van de antwoorden: 409 `disabled` (staat uit), 403, 404 (geen goedgekeurd plan van deze organisatie), 400 `invalid_image` / `invalid_plan`. De planner vraagt `GET /api/plan/status` (nieuw veld `corpus`) om te weten of hij de tekening moet meesturen.
- **Opslag** op de rij van bron `plan` in `plan_recognitions` (migratie 0575, alleen kolommen erbij: `corpus_image`, `corpus_width`, `corpus_height`, `corpus_final`; één rij per plan, een nieuwe goedkeuring vervangt het corpus). De tekening is een JPEG, PNG of WebP die op inhoud wordt gecontroleerd en zonder metadata wordt bewaard (hoogstens 8 MB en 8000 px, zoals oud), versleuteld met de app-sleutel. Het eindplan (vlakken en elementen in pixels) wordt opgeschoond: bekende soorten, coördinaten hooguit één beeldbreedte buiten de tekening, hoogstens 100 vlakken, 400 punten en 20 elementen. Audit `plan_corpus.saved` met alleen het plan-id.
- **Overname uit de oude app**: `planner:import-oud` neemt de bewaarde tekeningen mee voor de plannen die hier staan (ontsleutelen met de oude hoofdsleutel, context `<tenant>:plan-corpus:<plan>`, daarna opnieuw versleutelen). Zonder oude sleutel wachten ze (`corpus_waiting`) en blijft de stap open tot de volgende start; een onleesbare tekening telt als `corpus_unreadable` en houdt de stap niet open. De oude waarde van `planCorpus` gaat mee via `instellingen:import-oud` (alleen als hier nog niets staat).

## Niet in deze stap
- De export van het corpus naar de meetgereedschappen (`tools/corpus-export.js`, `recog-bench.js` van de oude app): het corpus staat in de database, het gereedschap volgt als het nodig is.
- De oude kleurtellingen en AI-uitkomsten in `plan_recognitions` (bron `ai` en `plan`) komen niet mee: de nieuwe app leert opnieuw en herkent een tekening zo nodig opnieuw.
- Een scherm met het aantal bewaarde tekeningen.

## Gevolg
- Een organisatie die het corpus aanzet slaat tekeningen van klanten op: dat hoort in de privacyverklaring en het verwerkingsregister. De beheerder kan het uitzetten; bewaarde tekeningen verdwijnen met het plan (wissen volgens AVG).
