// Rekenkern van de offertes: regels opschonen, totalen met korting en btw, en
// het opbouwen van offerteregels (materiaal + arbeid) uit een beregeningsplan.
// Gedeeld door de offertemodule in de browser en de server (die rekent de
// totalen voor het overzicht zelf na). Geen afhankelijkheden: de planner-
// bibliotheken (Catalog, Hydraulics, BOM) komen als argument binnen.
(function (root) {
  const SECTIONS = { materiaal: 'Materialen', arbeid: 'Arbeid', overig: 'Overig' };
  const VAT_RATES = [21, 9, 0];
  const STATUSES = { concept: 'Concept', verzonden: 'Verzonden', akkoord: 'Akkoord', afgewezen: 'Afgewezen' };
  const MAX_LINES = 400;
  const MAX_DISCOUNT_AMOUNT = 10000000;

  // Arbeidsnormen in uren; de uitkomst is een startpunt en per offerte aan te passen.
  const LABOR = {
    sprinkler: 0.4, // sproeier plaatsen, aansluiten en afstellen
    trenchPerM: 0.1, // sleuf graven, PE-buis leggen en aanvullen, per meter
    valveBox: 1.5, // ventielkast plaatsen
    valve: 0.5, // magneetventiel monteren en aansluiten
    controller: 1.5, // beregeningscomputer ophangen en programmeren
    cablePerM: 0.02, // stuurkabel leggen, per meter
    dripPerM: 0.04, // druppelslang leggen en vastzetten, per meter
    dripper: 0.05, // druppelaar met microbuis plaatsen
    connection: 2, // wateraansluiting, hoofdafsluiter, filter, terugstroombeveiliging
    outlet: 1, // waterpunt in grondkastje
    commissioning: 1, // inregelen, testen en oplevering met uitleg
    commissioningPerZone: 0.25,
  };

  /**
   * Rondt af op twee decimalen (centen), half van nul af; zelfde regel als shared/money.js (de test bewaakt dat).
   * @param {*} value Getal of tekst met een getal.
   * @returns {number} Het afgeronde getal (0 als het geen getal is).
   */
  const round2 = (value) => {
    const amount = Number(value);
    if (!Number.isFinite(amount)) return 0;
    const cents = Math.round(Number((Math.abs(amount) * 100).toPrecision(12)));
    return cents === 0 ? 0 : (amount < 0 ? -cents : cents) / 100;
  };
  /**
   * Rondt uren naar boven af op een kwartier.
   * @param {number} hours Aantal uren.
   * @returns {number} Uren in stappen van 0,25.
   */
  const roundUpToQuarter = (hours) => Math.ceil(hours * 4 - 1e-9) / 4;
  /**
   * Maakt van een waarde tekst van hoogstens max tekens.
   * @param {*} value De waarde (null/undefined = leeg).
   * @param {number} max Maximaal aantal tekens.
   * @returns {string} De ingekorte tekst.
   */
  const limitText = (value, max) => String(value == null ? '' : value).slice(0, max);
  /**
   * Getal begrensd tussen min en max.
   * @param {*} value De invoer.
   * @param {number} min Ondergrens.
   * @param {number} max Bovengrens.
   * @param {number} [fallback] Waarde als de invoer geen getal is.
   * @returns {number} Het begrensde getal.
   */
  const clampNumber = (value, min, max, fallback = 0) => {
    const number = Number(value);
    return Number.isFinite(number) ? Math.min(max, Math.max(min, number)) : fallback;
  };
  /**
   * Geeft aan of een waarde een datum JJJJ-MM-DD is.
   * @param {*} value De waarde.
   * @returns {boolean} true bij een datum.
   */
  const isDate = (value) => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);

  /**
   * Datum van vandaag (of van een gegeven datum) als JJJJ-MM-DD in lokale tijd.
   * @param {Date} [date] De datum.
   * @returns {string} De datum als JJJJ-MM-DD.
   */
  function today(date = new Date()) {
    /**
     * Getal met een voorloopnul tot twee cijfers.
     * @param {number} number Het getal.
     * @returns {string} Bijv. "07".
     */
    const padTwo = (number) => String(number).padStart(2, '0');
    return `${date.getFullYear()}-${padTwo(date.getMonth() + 1)}-${padTwo(date.getDate())}`;
  }
  /**
   * Telt dagen op bij een datum.
   * @param {string} iso Datum als JJJJ-MM-DD.
   * @param {number} days Aantal dagen.
   * @returns {string} De nieuwe datum als JJJJ-MM-DD.
   */
  function addDays(iso, days) {
    const date = new Date(`${iso}T12:00:00`);
    date.setDate(date.getDate() + days);
    return today(date);
  }

  /**
   * Maakt van willekeurige invoer een geldige offerteregel.
   * @param {object} line De regel.
   * @returns {object} { id, section, code, description, qty, unit, price, vat, optional, selected, note, noteChecked }.
   */
  function sanitizeLine(line) {
    line = line && typeof line === 'object' ? line : {};
    return {
      id: limitText(line.id, 40) || Math.random().toString(36).slice(2, 10),
      section: SECTIONS[line.section] ? line.section : 'overig',
      code: limitText(line.code, 40).trim(),
      description: limitText(line.description, 500),
      qty: round2(clampNumber(line.qty, -1e6, 1e6)),
      unit: limitText(line.unit, 12).trim(),
      price: round2(clampNumber(line.price, -1e7, 1e7)),
      vat: VAT_RATES.includes(Number(line.vat)) ? Number(line.vat) : 21,
      // Optie: de klant kiest zelf of die meedoet; telt alleen mee als gekozen.
      optional: Boolean(line.optional),
      selected: Boolean(line.optional && line.selected),
      // Interne notitie bij de regel (bijv. een twijfelachtige koppeling aan een artikel door de AI-koppeling); de klant ziet hem nooit.
      note: limitText(line.note, 300).trim(),
      // Een medewerker heeft de notitie bekeken en de regel goedgekeurd (alleen zinvol met een notitie; ook nooit naar de klant).
      noteChecked: Boolean(line.noteChecked && limitText(line.note, 300).trim()),
    };
  }

  /**
   * Maakt van willekeurige invoer een geldige offerte (lengtes, getallen, tarieven).
   * @param {object} data De offertegegevens.
   * @returns {object} De opgeschoonde offerte.
   */
  function sanitize(data) {
    const fields = data && typeof data === 'object' && !Array.isArray(data) ? data : {};
    const customer = fields.customer && typeof fields.customer === 'object' ? fields.customer : {};
    const delivery = fields.delivery && typeof fields.delivery === 'object' ? fields.delivery : {};
    const deliveryAddress = limitText(delivery.address, 400);
    const summary = fields.planSummary && typeof fields.planSummary === 'object' ? fields.planSummary : null;
    const date = isDate(fields.date) ? fields.date : today();
    return {
      title: limitText(fields.title, 200),
      date,
      validUntil: isDate(fields.validUntil) ? fields.validUntil : addDays(date, 30),
      reference: limitText(fields.reference, 120),
      customer: {
        name: limitText(customer.name, 200),
        contact: limitText(customer.contact, 200),
        address: limitText(customer.address, 400),
        email: limitText(customer.email, 200),
        phone: limitText(customer.phone, 40),
      },
      // Afleveradres: standaard gelijk aan het adres van de klant (same); een afwijkend adres zonder tekst telt als gelijk.
      delivery: delivery.same === false && deliveryAddress.trim() ? { same: false, address: deliveryAddress } : { same: true, address: '' },
      intro: limitText(fields.intro, 4000),
      terms: limitText(fields.terms, 6000),
      // Interne notitie: alleen voor medewerkers, nooit op het document, in de mail of voor de klant.
      internalNote: limitText(fields.internalNote, 2000),
      // Korting op het geheel: een percentage óf een vast bedrag (excl. btw), met een bijschrift op het document.
      discountType: fields.discountType === 'amount' ? 'amount' : 'pct',
      discountPct: fields.discountType === 'amount' ? 0 : round2(clampNumber(fields.discountPct, 0, 100)),
      discountAmount: fields.discountType === 'amount' ? round2(clampNumber(fields.discountAmount, 0, MAX_DISCOUNT_AMOUNT)) : 0,
      discountNote: limitText(fields.discountNote, 120),
      paymentDays: sanitizePaymentDays(fields.paymentDays),
      // Aanbetaling bij akkoord (incl. btw): percentage of vast bedrag; bij akkoord volgt een aanbetalingsfactuur.
      deposit: sanitizeDeposit(fields.deposit),
      // Taal van het document ('nl' of 'en'), uit de documenttaal van de klant.
      language: fields.language === 'en' ? 'en' : 'nl',
      vatShift: sanitizeVatShift(fields.vatShift),
      // Op de offerte: alle regels met prijzen, of per onderdeel alleen een totaalbedrag.
      layout: fields.layout === 'totaal' ? 'totaal' : 'specificatie',
      planId: limitText(fields.planId, 64),
      planTitle: limitText(fields.planTitle, 200),
      planSummary: summary ? {
        lawnM2: round2(clampNumber(summary.lawnM2, 0, 1e7)),
        totalM2: round2(clampNumber(summary.totalM2, 0, 1e7)),
        sprinklers: Math.round(clampNumber(summary.sprinklers, 0, 1e5)),
        zones: Math.round(clampNumber(summary.zones, 0, 1e4)),
        level: limitText(summary.level, 40),
      } : null,
      lines: (Array.isArray(fields.lines) ? fields.lines : []).slice(0, MAX_LINES).map(sanitizeLine),
    };
  }

  /**
   * Schoont de betaaltermijn op: een heel aantal dagen van 0 tot 365, of null (nog niet bepaald; de server vult de standaard in).
   * @param {*} raw De ingevulde waarde.
   * @returns {number|null} De termijn in dagen, of null.
   */
  function sanitizePaymentDays(raw) {
    if (raw === null || raw === undefined || raw === '') return null;
    const days = Number(raw);
    return Number.isFinite(days) ? Math.min(365, Math.max(0, Math.round(days))) : null;
  }

  /**
   * Schoont de aanbetaling op: aan/uit, percentage (1-90) óf een vast bedrag incl. btw. Staat hij uit, dan blijft er alleen `on: false` over.
   * @param {*} raw De ruwe invoer.
   * @returns {{ on: boolean, type: string, pct: number, amount: number }} De opgeschoonde aanbetaling.
   */
  function sanitizeDeposit(raw) {
    const fields = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
    const type = fields.type === 'amount' ? 'amount' : 'pct';
    return {
      on: fields.on === true,
      type,
      pct: type === 'pct' && fields.pct !== '' && Number.isFinite(Number(fields.pct)) ? round2(clampNumber(fields.pct, 1, 90)) : 30,
      amount: type === 'amount' ? round2(clampNumber(fields.amount, 0, MAX_DISCOUNT_AMOUNT)) : 0,
    };
  }

  /**
   * Aanbetaling in euro's (incl. btw) bij een totaalbedrag. Een vast bedrag is nooit hoger dan het totaal; zonder bedrag of totaal geldt er geen aanbetaling.
   * @param {object} quote De offertegegevens (met `deposit`).
   * @param {number} total Het totaal incl. btw van de offerte.
   * @returns {{ on: boolean, type: string, pct: number|null, amount: number, rest: number }} Of er een aanbetaling is, het bedrag incl. btw en het restant.
   */
  function depositOf(quote, total) {
    const deposit = sanitizeDeposit(quote && quote.deposit);
    const whole = round2(Number(total) || 0);
    const amount = deposit.type === 'pct' ? round2((whole * deposit.pct) / 100) : Math.min(deposit.amount, whole);
    const on = deposit.on && whole > 0 && amount > 0;
    return { on, type: deposit.type, pct: deposit.type === 'pct' ? deposit.pct : null, amount: on ? amount : 0, rest: on ? round2(whole - amount) : whole };
  }

  /**
   * Verdeelt de aanbetaling (incl. btw) over de btw-tarieven van de offerte naar rato van hun deel in het totaal, zodat de aanbetalingsfactuur per tarief klopt.
   * De laatste groep krijgt het restant, dus de bedragen incl. btw tellen precies op tot de aanbetaling.
   * @param {object} quote De offertegegevens.
   * @returns {{ amount: number, rest: number, groups: { rate: number, net: number, gross: number }[] }|null} De verdeling, of null zonder aanbetaling.
   */
  function depositSplit(quote) {
    const all = totals(quote);
    const deposit = depositOf(quote, all.total);
    if (!deposit.on) return null;
    const shares = all.vat.filter((entry) => entry.base + entry.amount > 0);
    const wanted = shares.map((entry) => round2((deposit.amount * (entry.base + entry.amount)) / all.total));
    const offsets = [0, 0.01, -0.01, 0.02, -0.02];
    let best = null;
    /**
     * Probeert per btw-groep een bruto verdeling waarvan elk deel precies een nettobedrag heeft (netto + afgeronde btw = bruto); het laatste deel is het restant.
     * @param {number} index Positie van de btw-groep.
     * @param {number} left Wat van de aanbetaling nog verdeeld moet worden.
     * @param {object[]} chosen Tot nu toe gekozen delen.
     * @returns {boolean} true zodra een volledig sluitende verdeling is gevonden.
     */
    const search = (index, left, chosen) => {
      const entry = shares[index];
      const last = index === shares.length - 1;
      for (const offset of last ? [0] : offsets) {
        const gross = last ? left : round2(wanted[index] + offset);
        if (gross < 0 || gross > left) continue;
        const net = round2(gross / (1 + entry.rate / 100));
        const exact = [0, -0.01, 0.01, -0.02, 0.02].map((step) => round2(net + step)).find((candidate) => round2(candidate + round2((candidate * entry.rate) / 100)) === gross);
        const part = { rate: entry.rate, net: exact === undefined ? net : exact, gross };
        const parts = [...chosen, part];
        if (exact !== undefined && (last || search(index + 1, round2(left - gross), parts))) {
          if (last) best = parts;
          return true;
        }
      }
      return false;
    };
    if (!shares.length || !search(0, deposit.amount, [])) {
      let left = deposit.amount;
      best = shares.map((entry, index) => {
        const gross = index === shares.length - 1 ? left : wanted[index];
        left = round2(left - gross);
        return { rate: entry.rate, net: round2(gross / (1 + entry.rate / 100)), gross };
      });
    }
    return { amount: deposit.amount, rest: deposit.rest, groups: best };
  }

  /** Uitkomsten van de btw-controle bij VIES die op een offerte kunnen staan. */
  const VAT_CHECK_STATUSES = ['geldig', 'ongeldig', 'onbereikbaar'];

  /**
   * Schoont de instelling "btw verlegd" op: aan/uit, het btw-nummer van de afnemer en (alleen als het aan staat) het bewijs van de controle bij VIES.
   * De server vult het bewijs zelf in bij het opslaan; wat de browser meestuurt wordt daar overschreven.
   * @param {*} raw De ruwe invoer.
   * @returns {{ on: boolean, number: string, status: string, checkedAt: string, requestId: string, name: string }} De opgeschoonde instelling.
   */
  function sanitizeVatShift(raw) {
    const shift = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
    const number = limitText(shift.number, 40).toUpperCase().replace(/[\s.\-]/g, '');
    const on = shift.on === true && Boolean(number);
    const status = on && VAT_CHECK_STATUSES.includes(shift.status) ? shift.status : '';
    return {
      on, number, status,
      checkedAt: status ? limitText(shift.checkedAt, 40) : '',
      requestId: status ? limitText(shift.requestId, 60) : '',
      name: status ? limitText(shift.name, 120) : '',
    };
  }

  /**
   * Of de btw op deze offerte (of factuur) is verlegd naar de afnemer: aangevinkt, met een btw-nummer dat VIES geldig noemt. Zonder die bevestiging (nog niet gecontroleerd, onbereikbaar) blijft het gewone tarief gelden.
   * @param {object} quote Offertegegevens (vatShift).
   * @returns {boolean} true als de btw is verlegd.
   */
  const vatShifted = (quote) => Boolean(quote && quote.vatShift && quote.vatShift.on === true && quote.vatShift.number && quote.vatShift.status === 'geldig');

  /**
   * Bedrag van een regel: aantal × prijs.
   * @param {object} line De regel.
   * @returns {number} Het bedrag in euro's.
   */
  const lineTotal = (line) => round2((Number(line.qty) || 0) * (Number(line.price) || 0));
  /**
   * Telt de regel mee in de totalen? Een niet gekozen optie niet.
   * @param {object} line De regel.
   * @returns {boolean} true als hij meetelt.
   */
  const included = (line) => !line.optional || Boolean(line.selected);

  /**
   * Kiest de opties: alleen de regels met een id uit `ids` staan aan.
   * @param {object} data De offertegegevens.
   * @param {string[]} ids Id's van de gekozen opties.
   * @returns {object} Een kopie met de keuze verwerkt.
   */
  function chooseOptions(data, ids) {
    const chosen = new Set((Array.isArray(ids) ? ids : []).map(String));
    return { ...data, lines: data.lines.map((line) => (line.optional ? { ...line, selected: chosen.has(line.id) } : line)) };
  }

  /**
   * Korting op het geheel: het bedrag in euro's (excl. btw) en welk deel van het subtotaal dat is.
   * Een vast bedrag wordt nooit hoger dan het subtotaal (en volgt het teken ervan).
   * @param {object} source Gegevens met discountType, discountPct en discountAmount.
   * @param {number} subtotal Het subtotaal in euro's.
   * @returns {{ type: string, discount: number, fraction: number }} Het type, het kortingsbedrag en de fractie van het subtotaal.
   */
  function discountOf(source, subtotal) {
    if (source && source.discountType === 'amount') {
      const amount = Math.min(Math.max(Number(source.discountAmount) || 0, 0), Math.abs(subtotal));
      const discount = round2(subtotal < 0 ? -amount : amount);
      return { type: 'amount', discount, fraction: subtotal ? discount / subtotal : 0 };
    }
    const fraction = clampNumber(source && source.discountPct, 0, 100) / 100;
    return { type: 'pct', discount: round2(subtotal * fraction), fraction };
  }

  /**
   * Totalen: per sectie, subtotaal, korting (naar rato over de btw-tarieven),
   * btw per tarief en het eindbedrag. Alle bedragen in euro's, afgerond op centen.
   * @param {object} quote Offertegegevens (lines, discountType, discountPct, discountAmount, vatShift).
   * @returns {object} { bySection, subtotal, discountType, discountPct, discountAmount, discountNote, discount, net, vat, vatTotal, shifted, total }.
   */
  function totals(quote) {
    const lines = (quote && quote.lines) || [];
    const bySection = {};
    // Btw verlegd naar de afnemer: alles zonder btw.
    const shifted = vatShifted(quote);
    let subtotal = 0;
    for (const line of lines) {
      if (!included(line)) continue;
      const amount = lineTotal(line);
      bySection[line.section] = round2((bySection[line.section] || 0) + amount);
      subtotal += amount;
    }
    subtotal = round2(subtotal);
    const { type, discount, fraction } = discountOf(quote, subtotal);
    const bases = new Map();
    for (const line of lines) {
      if (!included(line)) continue;
      const rate = shifted ? 0 : Number(line.vat) || 0;
      bases.set(rate, (bases.get(rate) || 0) + lineTotal(line) * (1 - fraction));
    }
    const net = round2(subtotal - discount);
    const vat = [...bases.entries()].sort((left, right) => right[0] - left[0])
      .map(([rate, base]) => ({ rate, base: round2(base), amount: round2((base * rate) / 100) }));
    const vatTotal = round2(vat.reduce((sum, entry) => sum + entry.amount, 0));
    return {
      bySection, subtotal, discountType: type, discountPct: round2(fraction * 100), discountAmount: type === 'amount' ? Math.abs(discount) : 0,
      discountNote: String((quote && quote.discountNote) || ''), discount, net, vat, vatTotal, shifted, total: round2(net + vatTotal),
    };
  }

  /**
   * Marge van een offerte (alleen intern): per regel de marge en in totaal opbrengst, kosten en marge over de regels met een
   * bekende kostprijs (materiaal met artikelcode en inkoopprijs, arbeid in uren met een kostprijs per uur). Opbrengst is netto,
   * dus na korting. Regels zonder bekende kostprijs tellen niet mee en staan in `unknown`.
   * @param {object} quote Offertegegevens (zoals bij totals).
   * @param {Object<string, number|null>} costs Inkoopprijs per artikelcode in hoofdletters (null = onbekend).
   * @param {number} hourlyCost Kostprijs per uur (0 = onbekend).
   * @returns {{ lines: Object<string, { cost: number, margin: number, pct: number|null }>, unknown: string[], revenue: number, cost: number, margin: number, pct: number|null }} De marge per regel-id en in totaal.
   */
  function margin(quote, costs, hourlyCost) {
    const all = totals(quote);
    const factor = all.subtotal ? all.net / all.subtotal : 1;
    const lines = {};
    const unknown = [];
    let revenue = 0;
    let cost = 0;
    for (const line of (quote && quote.lines) || []) {
      if (!included(line)) continue;
      const total = lineTotal(line);
      const qty = Number(line.qty) || 0;
      const purchase = line.code ? (costs || {})[String(line.code).toUpperCase()] : null;
      let lineCost = null;
      if (purchase != null && Number.isFinite(Number(purchase))) lineCost = qty * Number(purchase);
      else if (line.section === 'arbeid' && /^(uur|uren|u)$/i.test(String(line.unit || '').trim()) && Number(hourlyCost) > 0) lineCost = qty * Number(hourlyCost);
      if (lineCost === null) {
        if (total > 0) unknown.push(line.description || line.code || 'Regel');
        continue;
      }
      const net = total * factor;
      lines[line.id] = { cost: round2(lineCost), margin: round2(net - lineCost), pct: net > 0 ? round2(((net - lineCost) / net) * 100) : null };
      revenue += net;
      cost += lineCost;
    }
    return { lines, unknown, revenue: round2(revenue), cost: round2(cost), margin: round2(revenue - cost), pct: revenue > 0 ? round2(((revenue - cost) / revenue) * 100) : null };
  }

  /**
   * Omschrijving van de kortingsregel: het woord, het percentage (alleen bij een percentage) en het bijschrift.
   * @param {object} totals De uitkomst van totals().
   * @param {string} word Het woord voor korting in de taal van het document.
   * @param {string} percentText Het percentage zoals het getoond wordt (bijv. "5").
   * @returns {string} Bijvoorbeeld "Korting 5% – seizoensactie" of "Korting – klant sinds 2015".
   */
  function discountCaption(totals, word, percentText) {
    const percent = totals.discountType === 'amount' ? '' : ` ${percentText}%`;
    return `${word}${percent}${totals.discountNote ? ` – ${totals.discountNote}` : ''}`;
  }

  const PLAN_DEFAULTS = {
    pressure: 3.5, flow: 2.0, level: 'expert', targetMm: 20, sessions: 3, sprinklerType: 'rotator', radius: null,
    methods: { bed: 'dripline', hedge: 'dripline', planter: 'drippers' }, bedSprinklerType: 'spray',
  };

  /**
   * Oppervlakte van een veelhoek (schoenveterformule).
   * @param {Array<{x: number, y: number}>} points De hoekpunten.
   * @returns {number} De oppervlakte (0 bij minder dan 3 punten).
   */
  function polygonArea(points) {
    if (!Array.isArray(points) || points.length < 3) return 0;
    let twiceArea = 0;
    for (let i = 0; i < points.length; i++) {
      const current = points[i], next = points[(i + 1) % points.length];
      twiceArea += current.x * next.y - next.x * current.y;
    }
    return Math.abs(twiceArea) / 2;
  }

  /**
   * Offerteregels uit een plan (de data zoals de planner die bewaart).
   * @param {object} plan Plangegevens.
   * @param {object} lib { Catalog, Hydraulics, BOM } uit de beregeningsplanner.
   * @param {object} [profile] Bedrijfsprofiel (uurtarief, opslag materiaal, btw, voorrijkosten).
   * @returns {{lines: object[], summary: object, warnings: string[]}} De regels, een samenvatting van het plan en waarschuwingen.
   */
  function fromPlan(plan, lib, profile = {}) {
    const { Catalog, Hydraulics, BOM } = lib;
    const planState = JSON.parse(JSON.stringify(plan || {}));
    planState.settings = { ...PLAN_DEFAULTS, ...(planState.settings || {}) };
    planState.settings.methods = { ...PLAN_DEFAULTS.methods, ...(planState.settings.methods || {}) };
    for (const key of ['areas', 'elements', 'sprinklers', 'zones']) if (!Array.isArray(planState[key])) planState[key] = [];
    planState.calc = null;
    const warnings = [];
    // Net als de stap "Stuklijst" in de planner: zonder zones eerst automatisch indelen.
    if (!planState.zones.length && Hydraulics.hasIrrigation(planState)) Hydraulics.autoZones(planState);
    let rows = [];
    if (planState.zones.length) {
      Hydraulics.calculate(planState);
      rows = BOM.build(planState);
      for (const warning of planState.calc.warnings || []) warnings.push(warning);
      // Eigen assortiment: onderdelen zonder artikel staan niet in de offerte.
      if (rows.missing && rows.missing.length) {
        warnings.push(`Niet in het eigen assortiment en dus niet in de offerte: ${rows.missing.map((item) => `${item.name} (${item.qty} ${item.unit})`).join(', ')}.`);
      }
    } else {
      warnings.push('Het plan heeft nog geen sproeiers of druppelvlakken: er zijn geen materialen overgenomen.');
    }

    const vat = VAT_RATES.includes(Number(profile.vatRate)) ? Number(profile.vatRate) : 21;
    const markup = clampNumber(profile.markupPct, -100, 1000) / 100;
    const rate = round2(clampNumber(profile.hourlyRate, 0, 10000, 55));
    let counter = 0;
    /**
     * Volgend id voor een regel uit het plan.
     * @returns {string} Bijv. "p3".
     */
    const nextId = () => `p${++counter}`;
    const lines = rows.map((row) => ({
      id: nextId(), section: 'materiaal', code: row.code, description: row.name, qty: row.qty, unit: row.unit,
      // Webshopprijzen zijn al verkoopprijzen: daar geen opslag op.
      price: round2(row.price * (1 + (row.shop ? 0 : markup))), vat,
    }));

    /**
     * Totaal aantal van de stuklijstregels waarvan de code past.
     * @param {RegExp} pattern Patroon voor de artikelcode.
     * @returns {number} Het aantal.
     */
    const quantityOf = (pattern) => rows.filter((row) => pattern.test(row.code)).reduce((sum, row) => sum + row.qty, 0);
    const pipeM = planState.calc ? planState.calc.pipes.reduce((sum, pipe) => sum + pipe.len, 0) : 0;
    const sprinklers = planState.sprinklers.length;
    const valves = quantityOf(/^VAL-24V/);
    const boxes = quantityOf(/^BOX-/);
    const cableM = quantityOf(/^CAB-(7|13)$/);
    const dripM = quantityOf(/^DRIP-16$/);
    const drippers = quantityOf(/^DRIPPER-/);
    const outlets = quantityOf(/^OUTLET$/);
    /**
     * Getal in Nederlandse notatie.
     * @param {number} value Het getal.
     * @param {number} [decimals] Maximaal aantal decimalen.
     * @returns {string} Bijv. "12".
     */
    const formatNumber = (value, decimals = 0) => Number(value).toLocaleString('nl-NL', { maximumFractionDigits: decimals });
    /**
     * Voegt een arbeidsregel toe (alleen bij meer dan 0 uur, afgerond op een kwartier).
     * @param {string} description Omschrijving.
     * @param {number} hours Aantal uren.
     */
    const labor = (description, hours) => {
      if (hours > 0) lines.push({ id: nextId(), section: 'arbeid', code: '', description, qty: roundUpToQuarter(hours), unit: 'uur', price: rate, vat });
    };
    labor(`Sproeiers plaatsen, aansluiten en afstellen (${sprinklers} st)`, sprinklers * LABOR.sprinkler);
    labor(`Sleuven graven, leidingen leggen en aanvullen (${formatNumber(pipeM)} m)`, pipeM * LABOR.trenchPerM);
    labor(`Ventielkast plaatsen en ventielen aansluiten (${valves} ${valves === 1 ? 'ventiel' : 'ventielen'})`, boxes * LABOR.valveBox + valves * LABOR.valve);
    if (valves) labor(`Beregeningscomputer plaatsen, stuurkabel aanleggen en programmeren (${formatNumber(cableM)} m kabel)`, LABOR.controller + cableM * LABOR.cablePerM);
    labor(`Druppelslang leggen en vastzetten (${formatNumber(dripM)} m)`, dripM * LABOR.dripPerM);
    labor(`Druppelaars met microbuis plaatsen (${drippers} st)`, drippers * LABOR.dripper);
    if (valves) labor('Wateraansluiting met hoofdafsluiter, filter en terugstroombeveiliging', LABOR.connection);
    labor(`Waterpunten plaatsen (${outlets} st)`, outlets * LABOR.outlet);
    if (valves) labor('Inregelen, testen en oplevering met uitleg', LABOR.commissioning + valves * LABOR.commissioningPerZone);

    const callOut = round2(clampNumber(profile.callOutFee, 0, 100000));
    if (callOut > 0) lines.push({ id: nextId(), section: 'overig', code: '', description: 'Voorrijkosten', qty: 1, unit: 'post', price: callOut, vat });

    /**
     * Oppervlakte van alle vlakken van een soort.
     * @param {string} type Soort vlak, bijv. "lawn".
     * @returns {number} De oppervlakte in m².
     */
    const areaOfType = (type) => planState.areas.filter((area) => area.type === type).reduce((sum, area) => sum + polygonArea(area.pts), 0);
    const level = Catalog.levels && Catalog.levels[planState.settings.level];
    const summary = {
      lawnM2: round2(areaOfType('lawn')),
      totalM2: round2(planState.areas.reduce((sum, area) => sum + polygonArea(area.pts), 0)),
      sprinklers,
      zones: planState.calc ? planState.calc.zones.filter((zone) => !zone.empty).length : 0,
      level: level ? level.label : '',
    };
    return { lines, summary, warnings };
  }

  const api = { SECTIONS, VAT_RATES, vatShifted, discountOf, discountCaption, sanitizePaymentDays, sanitizeDeposit, depositOf, depositSplit, STATUSES, LABOR, MAX_LINES, sanitize, sanitizeLine, totals, margin, lineTotal, included, chooseOptions, fromPlan, today, addDays, round2 };
  root.QuoteCore = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
