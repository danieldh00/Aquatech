# Offertes: API-contract (nieuwe stack, ADR 0070)

Alle bedragen in centen (int), percentages in basispunten (int, 1000 = 10%), aantallen als decimale tekst met hoogstens twee decimalen (`"1.25"`). De SPA rekent nooit zelf: totalen komen van `POST /api/quotes/preview` (of `POST /api/public/quote/preview`).

Rechten: alles onder `/api/quotes` vraagt `offertes` en module `offertes` (schrijven geweigerd met 409 `module_off` als de module uit staat). Zonder `offertes.alle` ziet een medewerker alleen eigen offertes (eigenaar). Factuur maken vraagt daarnaast `facturen`. Instellingen opslaan vraagt `beheer`.

## Vormen

`QuoteSummary`
```
id, number, status ('concept'|'verzonden'|'akkoord'|'afgewezen'), status_label, title, customer_id|null, customer_name,
quote_date (Y-m-d), valid_until (Y-m-d), expired (bool), excl_cents, total_cents, owner {id, name}|null,
sent_at|null, viewed_at|null, responded_at|null, archived_at|null, invoiced (bool), created_at, updated_at
```

`Quote` = `QuoteSummary` +
```
reference|null, customer {name, contact, address, email, phone, vat_number} (elk string|null),
delivery_same (bool), delivery_address|null, intro|null, terms|null, internal_note|null,
discount_type ('pct'|'amount'), discount_bp, discount_cents, discount_note|null,
payment_days|null, language ('nl'|'en'), vat_reverse_charge (bool), layout ('specificatie'|'totaal'),
deposit {on (bool), type ('pct'|'amount'), bp, cents}, deposit_amount_cents (int, incl. btw; 0 = geen),
plan_id|null, plan_title|null,
subtotal_cents, discount_total_cents, vat_cents, vat [{rate, excl_cents, vat_cents}],
sections [{section, label, amount_cents}],
lines [QuoteLine],
share {active (bool), url|null, shared_at|null, viewed_at|null, last_viewed_at|null, view_count},
sent_to|null, send_error|null,
acceptance {answer ('akkoord'|'afgewezen'), name, at, via ('link'|'medewerker'|'account'|'import'), signature (data-URL)|null, reason|null, total_cents, options [key]}|null,
locked (bool: akkoord vastgelegd, niet meer te wijzigen),
invoices [{id, number|null, status, kind, total_cents, deposit (bool)}],
can_invoice (bool), can_deposit_invoice (bool)
```

`QuoteLine`
```
id, key (vaste sleutel binnen de offerte, voor opties), section ('materiaal'|'arbeid'|'overig'), section_label,
article_id|null, code|null, description, quantity, unit|null, unit_price_cents, amount_cents, vat_rate (21|9|0),
optional (bool), selected (bool), note|null (intern), note_checked (bool)
```

`QuoteDraft` (invoer POST/PUT/preview): alle velden optioneel behalve `lines` (aanwezig, mag leeg).
```
customer_id|null, title, quote_date, valid_until, reference, customer {...zoals boven},
delivery_same, delivery_address, intro, terms, internal_note,
discount_type, discount_bp, discount_cents, discount_note, payment_days, language, vat_reverse_charge, layout,
deposit {on, type, bp, cents},
lines [{key?, article_id?, code?, description, quantity, unit?, unit_price_cents, vat_rate, section, optional?, selected?, note?, note_checked?}]
```
Btw verlegd kan alleen met een gekoppelde klant waarvan VIES het (niet-NL) btw-nummer geldig noemde (422 op `vat_reverse_charge`).

## Routes (ingelogd)

| Methode | Pad | Antwoord |
|---|---|---|
| GET | `/api/quotes?search=&status=&archived=0\|1&page=` | `{data: QuoteSummary[], total, page, per_page}` (50 per pagina) |
| POST | `/api/quotes` | `Quote` (201) |
| POST | `/api/quotes/preview` | `{subtotal_cents, discount_total_cents, excl_cents, vat_cents, total_cents, vat, sections, deposit_amount_cents, lines: [amount_cents]}` |
| GET | `/api/quotes/settings` | `QuoteSettings` |
| PUT | `/api/quotes/settings` | `QuoteSettings` (recht `beheer`) |
| GET | `/api/quotes/customers?q=` | `{data: [{id, name, company_name, contact, email, phone, address, payment_days, language, vat_number, vat_valid}]}` (max 20) |
| GET | `/api/quotes/articles?q=` | `{data: [{id, code, name, unit, unit_price_cents, vat_rate}]}` (max 20) |
| GET | `/api/quotes/{id}` | `Quote` |
| PUT | `/api/quotes/{id}` | `Quote` (409 `locked` na akkoord) |
| DELETE | `/api/quotes/{id}?confirm=<nummer>` | 204 (akkoord vraagt `confirm` = offertenummer, anders 409 `confirm_required`; met factuur 409 `has_invoice`) |
| POST | `/api/quotes/{id}/status` `{status, reason?}` | `Quote` |
| POST | `/api/quotes/{id}/copy` | `Quote` (201, nieuw concept) |
| POST | `/api/quotes/{id}/archive` `{archived: bool}` | `Quote` |
| GET | `/api/quotes/{id}/pdf` | PDF |
| POST | `/api/quotes/{id}/share` | `Quote` (link gemaakt; concept wordt verzonden) |
| DELETE | `/api/quotes/{id}/share` | `Quote` |
| GET | `/api/quotes/{id}/mail` | `{to, subject, text}` |
| POST | `/api/quotes/{id}/send` `{to, subject?, text?}` | `Quote` (maakt zo nodig de link; mail in de wachtrij met pdf) |
| POST | `/api/quotes/{id}/invoice` | `{invoice_id}` (201; alleen akkoord, recht `facturen`) |
| POST | `/api/quotes/{id}/deposit-invoice` | `{invoice_id}` (201) |
| GET | `/api/quotes/templates` | `{templates: [{id, name, intro, terms, lines: [{code, description, quantity, unit, unit_price_cents, vat_rate, section, optional}]}]}` (recht `offertes`) |
| PUT | `/api/quotes/templates` `{template: {id?, name, intro?, terms?, lines}}` | `{template, templates}`; recht `beheer`, module `offertesjablonen`; zelfde id of naam vervangt; 422 bij leeg sjabloon of meer dan 30 sjablonen of 60 regels |
| DELETE | `/api/quotes/templates/{id}` | `{templates}`; recht `beheer`, 404 bij onbekend id |
| POST | `/api/quotes/margin` (body als preview) | `{lines: [{counted, margin: {cost_cents, margin_cents, margin_bp, low}\|null}], unknown, revenue_cents, cost_cents, margin_cents, margin_bp, min_margin_bp, low, known_lines}`; rechten `offertes` + `nacalculatie`, module `nacalculatie`, `no-store`, nooit onderdeel van een offerte |

`QuoteSettings`: `number_prefix, valid_days, hourly_rate_cents, hourly_cost_cents, min_margin_bp, markup_bp, vat_rate, call_out_cents, intro, terms, mail_subject, mail_text, deposit_invoice (bool)`.

Statusovergangen (`/status`): concept ↔ verzonden (zolang niet beantwoord), concept/verzonden → akkoord (legt een akkoord van de medewerker vast, offerte ligt daarna vast), concept/verzonden → afgewezen, afgewezen → concept. Andere = 409 `status_refused`.

## Openbaar (zonder inlog)

Token alleen in de kop `X-Offerte-Token` (de pagina leest hem uit `#t=` in de adresbalk). Onbekend of verlopen = 404.

| Methode | Pad | Antwoord |
|---|---|---|
| GET | `/api/public/quote` | `PublicQuote` (telt een bezoek) |
| POST | `/api/public/quote/preview` `{options: [key]}` | zoals `/api/quotes/preview` |
| POST | `/api/public/quote/respond` `{answer, name, terms, signature, options, reason, version}` | `PublicQuote`; 409 `changed` (inhoud gewijzigd), `answered`, `expired`; 422 bij ontbrekende naam/handtekening/voorwaarden |
| GET | `/api/public/quote/pdf` | PDF |

`PublicQuote`: `number, title, status, status_label, quote_date, valid_until, expired, language, company {name, address, email, phone, website, kvk, vat_number, iban}, customer {...}, delivery_address|null, intro, terms, layout, lines (zonder note/note_checked; bij layout 'totaal' zonder prijzen behalve opties: unit_price_cents en amount_cents dan null), sections, discount_type, discount_bp, discount_note, subtotal_cents, discount_total_cents, excl_cents, vat_cents, total_cents, vat, vat_reverse_charge, deposit_amount_cents, payment_days, version, can_respond (bool), acceptance {answer, name, at, reason, total_cents}|null`.
