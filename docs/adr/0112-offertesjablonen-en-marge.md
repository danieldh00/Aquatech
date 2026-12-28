# ADR 0112: Offertesjablonen en marge in de offerte-editor

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0070, ADR 0084, ADR 0085

## Besluit
- **Sjablonen** staan in de instelling `quoteTemplates` (`{templates: [...]}`), geen eigen tabel: het zijn weinig, kleine gegevens die per organisatie horen. Grenzen zoals in de oude app: 30 sjablonen, 60 regels, naam 80 tekens. Een sjabloon heeft een naam, intro, voorwaarden en standaardregels (in centen en honderdsten). Dezelfde naam (zonder hoofdletters) of hetzelfde id vervangt het sjabloon; een sjabloon zonder tekst en zonder regels is ongeldig.
- **Rechten:** kiezen met recht `offertes`; bewaren en verwijderen met recht `beheer`. Uit staat de schakelaar `offertesjablonen` (409 `module_off` bij schrijven, lezen blijft).
- **Toepassen** in de editor voegt de regels toe en vult alleen *lege* teksten in; getypte teksten blijven staan (niets gaat verloren, dus geen bevestigingsvraag). *Deze offerte bewaren als sjabloon* neemt de teksten en de ingevulde regels over.
- **Import:** `LegacySettingsImport` zet de oude waarde (euro's, `qty`/`price`/`vat`) om naar centen en honderdsten; een sjabloon zonder inhoud valt af. Status in de map: `overgenomen`.
- **Marge:** `QuoteMargin` rekent in PHP in centen (de frontend toont alleen). Opbrengst per regel = het regelbedrag na korting naar verhouding (`Money::mulDiv`); kostprijs van materiaal uit de artikellijst (`ArticleDirectory::byCodes`), van arbeid in uren tegen `hourly_cost_cents`. Regels zonder bekende kostprijs tellen niet mee en staan onder "zonder kostprijs"; niet gekozen optionele regels tellen niet. Waarschuwing onder `min_margin_bp`.
- **Route** `POST /api/quotes/margin` (body als de preview) met rechten `offertes` + `nacalculatie` en module `nacalculatie`, limiet 120/min, `no-store`. De marge zit nooit in een offerte, PDF, mail of de openbare link (test bewaakt dat). Het scherm vraagt haar alleen met recht en module.

## Niet in deze stap
Sjablonen per klantgroep, delen tussen organisaties, de marge in de lijst met offertes.

## Addendum 2026-12-28 (Melding: TAK-0541)
The margin is part of the answer of `POST /api/quotes/preview`, under the same right and module; without them the field is absent. The separate route `/api/quotes/margin` is removed: every keystroke cost two calculations of the same lines.
