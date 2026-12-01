# ADR 0009: Geldrekenen op hele centen met één afrondingsregel

**Status:** geldig · **Besluit van:** structurele hiaten H-09, 2026-12-01

## Besluit
Bedragen worden afgerond op hele centen, een half cent gaat van nul af (`shared/money.js`, `Money.round`). Verdelen van een bedrag gaat met `Money.allocate` (grootste-restmethode, geen verloren centen), btw over een grondslag met `Money.vatOf`.

## Reden
`Math.round(x * 100) / 100` rondde 1,005 af op 1,00 en -2,5 cent naar boven (creditfactuur was niet het spiegelbeeld van de factuur). Dat gaf centenverschillen tussen offerte, factuur, Visma en Mollie.

## Gevolg
- De offerte- en factuurkern houden een eigen, gelijke kopie van de afronding (ze blijven zonder afhankelijkheden, ook in de vm-sandbox van de planner). `test/money.test.js` bewaakt dat die kopieën gelijk blijven en dat totalen sluiten.
- Nieuwe code rondt via deze regel en gebruikt `allocate` bij het verdelen. Bestaande plekken met een eigen `Math.round(… * 100) / 100` gaan bij het aanraken mee over.
- Een half cent op een bestaand document kan één cent afwijken van een eerder bewaard totaal; definitieve facturen bewaren hun totaal en worden niet herberekend.
- Bekend en bewust niet aangepast: `InvoiceCore.totals` rekent de btw over de ongeronde grondslag na korting, waardoor de btw hoogstens een cent kan afwijken van btw over de getoonde (afgeronde) grondslag. Dit omzetten verandert bedragen op bestaande documenten en vraagt een eigen besluit.
