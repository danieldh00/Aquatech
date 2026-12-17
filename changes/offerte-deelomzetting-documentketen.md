---
titel: Offerte in delen omzetten, aanbetaling verrekenen en documentketen
---

## Nieuws
- [beheer] Een geaccepteerde offerte zet je nu ook in delen om naar een verkooporder: vink per regel aan wat je wilt bestellen en vul het aantal in. De rest blijft open voor een volgende keer, arbeid gaat naar de werkorder en een regel wordt nooit twee keer omgezet. Een offerte met korting zet je in één keer om.
- [beheer, facturen] De aanbetaling van een offerte wordt precies één keer verrekend: op de eerste factuur van een verkooporder of op de eindfactuur, wat het eerst komt. Nooit dubbel, nooit onder nul.
- [beheer] De orderbevestiging gaat als PDF mee in de mail, samen met de aanbetalingsfactuur. Op de orderbevestiging en de factuur staat "Uw offerte" met het offertenummer.
- [offertes, werkorders, facturen, voorraad] Offerte, verkooporder, werkorder, factuur en zending tonen bovenaan de keten met links naar elkaar.
- [voorraad] Subartikelen slepen werkt nu ook met twee regels en naar de eerste of laatste plek: een lijn laat zien waar de regel komt. Zo ook in "Onder hoofdproduct zetten".
- [voorraad] Zoeken in de artikellijst toont een gevonden subartikel onder zijn opengeklapte hoofdproduct, nooit als losse regel.
- [voorraad] Artikelen samenvoegen heeft nu "Zelf samenstellen": zoek losse artikelen en voeg ze samen tot een artikelgroep.
- [voorraad] In de artikellijst filter je op "Laten leveren door leverancier" (alle, aan, uit). Samen met Bulk bewerken zet je de optie in één keer uit.

## Changelog
- Deelomzetting offerte (Melding: TAK-0144): `POST /api/quotes/{id}/order` neemt `lines` [{line_id, quantity_hundredths}] en `mail`; `GET` geeft `orders` en `open` (per regel besteld en open). `web_order_lines.quote_line_id` + `quote_hundredths` (migratie 0639), de unieke index één order per offerte is vervangen door een gewone index. Arbeid gaat via `WorkOrderOnAcceptance::create(..., labourOnly: true)` naar de werkorder; alleen een werkorder met materiaal blokkeert omzetten.
- Aanbetaling (Melding: TAK-0144): `Invoices\QuoteDeposits` rekent per btw-tarief het nog open bedrag uit (aanbetalingsfacturen min alle `is_deposit`-regels op facturen van offerte en orders, advisory lock per offerte); `WebOrderInvoicer` en `QuoteInvoicer` trekken het af, nooit meer dan de factuur zelf bevat. Eindfactuur van de offerte naast verkooporders: alleen arbeid.
- Orderbevestiging (Melding: TAK-0144): `OrderConfirmationPdf`, bijlagen in `OrderConfirmationMail` (PDF + aanbetalingsfacturen) voor orders die niet uit de webshop komen; "Uw offerte" op orderbevestiging en factuur-PDF.
- Documentketen (Melding: TAK-0144): `GET /api/document-chain?kind=&id=` (`Quotes\DocumentChain`), per document alleen met het recht van dat scherm; `DocumentChain.vue` op offerte, bestelling, werkorder, factuur en verkoopzending.
- Slepen (Melding: TAK-0143): `useDragOrder` met invoegplekken (bovenste/onderste helft van een regel, de kop = eerste plek) en een invoeglijn (`markOf`); `ArticleToGroupDialog` en `ArticleSubItems`.
- Zoeken (Melding: TAK-0143): `grouped=1` op `/api/articles` geeft bij een zoekterm de artikelgroep van een gevonden subartikel; de artikellijst klapt die open. Kiezers zoeken zonder en krijgen nog steeds subartikelen.
- Samenvoegen (Melding: TAK-0143): kaart "Zelf samenstellen" met `ArticlePicker` op `ArtikelenSamenvoegenView`.
- Artikellijst (Melding: TAK-0145): filter `supplier_delivers=aan|uit` op `/api/articles` en `/api/articles/ids`; bij `aan` staan subartikelen zelf in de lijst.
