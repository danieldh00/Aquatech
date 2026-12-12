# ADR 0053: Factuur online betalen en betalingsherinneringen

Datum: 2026-12-12 · Status: aangenomen

## Context
De oude app liet een klant een factuur online betalen via Mollie (`verkoop/invoice-payments.js`: betaallink in de factuurmail en een knop in het klantportaal) en stuurde betalingsherinneringen en aanmaningen (`paymentReminders`, teksten in `mailLayout`). Facturen staan in ADR 0050; Mollie voor de webshop in ADR 0046/0058. Productie is nog niet in gebruik.

## Besluit
- **Betalingen** in tabel `invoice_payments` (migratie 0412): één rij per Mollie-betaling, bedrag in centen, status `open|betaald|mislukt|teruggezet`, uniek op tenant + Mollie-id. Domein `Invoices\Payments` met een eigen poort `InvoicePaymentGateway` (Mollie, sleutel `mollieApiKey`, `Idempotency-Key` per poging). Het webadres komt uit `appPublicUrl`, anders `shopPublicUrl`; zonder webadres, sleutel of module `factuur-online-betalen` is er geen link en geen knop.
- **Betaallink** zonder inlog: `GET /api/public/invoices/{id}/pay/{handtekening}`. De handtekening is een HMAC over tenant + factuur met een sleutel afgeleid van `APP_KEY`; er wordt niets opgeslagen. Verlopen (410) 180 dagen na definitief of 90 dagen na de vervaldatum. De pagina zet `no-store`, `no-referrer` en `noindex`. Een open poging met hetzelfde bedrag wordt hergebruikt; na een gedeeltelijke credit wordt de oude poging geannuleerd en betaalt de klant het restant.
- **Webhook** `POST /api/public/invoices/{id}/payments` krijgt alleen het id; de uitkomst komt altijd uit een opvraging bij Mollie (factuur-id in metadata en bedrag moeten kloppen). Overgang naar betaald onder rijslot, één keer: `setPaid` via `online` + audit `factuur_betaald_online`. Betaald na een volledige credit of meer dan het restant: factuur blijft open, audit `factuur_betaald_na_creditering` (handmatig terugbetalen). Een Mollie-fout geeft 503, zodat Mollie het opnieuw probeert.
- **Handmatig terugzetten** van een online betaalde factuur zet de betaling op `teruggezet`; een latere webhook maakt hem niet opnieuw betaald.
- **Portaal-API** `GET /api/portal/invoices`, `POST /api/portal/invoices/{id}/pay|check` (recht en module `portaal`, alleen facturen van de eigen klant, anders 404). De knop *Betaal* staat in Mijn portaal (`/app/portaal`, terugkeer `?betaald=<id>`).
- **Herinneringen** in tabel `invoice_reminders` (migratie 0413): per factuur hoogstens één rij per stap (`herinnering`, `aanmaning`, `laatste_aanmaning`), status `verstuurd|overgeslagen|mislukt`. Instelling `paymentReminders` (dagen na de vervaldatum, minstens 7 dagen tussen stappen, stoppen na standaard 90 dagen, onderwerp en tekst per stap in nl en en). Module `betalingsherinneringen` (standaard uit, net als in de oude app). Elk uur `PaymentReminders::run` in `routes/console.php`: alleen met mailaccount en IBAN, hoogstens 50 mails per ronde, nooit binnen 3 dagen na de vorige mail, klanten met "geen herinneringen" overgeslagen. Een stap wordt eerst geclaimd (`insertOrIgnore`) en dan via de queue gemaild met de factuur-PDF; een fout in de queue zet hem op `mislukt`. Overgeslagen eerdere stappen worden als `overgeslagen` vastgelegd.
- **Overname**: stap `factuurbetalingen` (`factuurbetalingen:import-oud --auto`) na Visma in de eerste-start-keten neemt betalingen, herinneringen en de instellingen (`paymentReminders`, teksten uit `mailLayout`) over.

## Gevolgen
- Betaallinks uit mails van de oude app werken niet in de nieuwe stack (andere sleutel). Geen probleem: productie is nog niet in gebruik.
- Online betalen deelt de Mollie-sleutel met de webshop; een eigen sleutel per factuurstroom is niet nodig.
