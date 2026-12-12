// @ts-check
// Tijdelijke prijsaanpassing per artikel (TAK-0013): een verlaging (actie) of verhoging in procenten of een vast bedrag (excl. btw)
// op de particuliere prijs, met een optionele start- en einddatum (Europe/Amsterdam, beide dagen inclusief). De brutoprijs
// (stock_items.sale_price) verandert nooit; buiten de periode geldt vanzelf weer de brutoprijs. Een zakelijke klant rekent altijd
// over de brutoprijs en betaalt nooit meer dan de particuliere actieprijs (`capBusiness`).

/** Hoogste percentage voor een verhoging; een verlaging blijft onder 100%. */
const MAX_RAISE_PCT = 500;
/** Hoogste vaste bedrag (euro, excl. btw). */
const MAX_AMOUNT = 100000;

/**
 * Rondt af op vier decimalen (zoals de prijzen in de database).
 * @param {number} value Het bedrag.
 * @returns {number} Het afgeronde bedrag.
 */
const round4 = (value) => Math.round((value + Number.EPSILON) * 10000) / 10000;

/**
 * De datum van vandaag in Europe/Amsterdam als YYYY-MM-DD.
 * @param {Date} [now] Het moment (standaard nu).
 * @returns {string} De datum.
 */
function todayOf(now = new Date()) {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/**
 * Controleert een datum YYYY-MM-DD (bestaande kalenderdag).
 * @param {*} value De invoer.
 * @returns {boolean} true als het een geldige datum is.
 */
function isDate(value) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

/**
 * Saneert de invoer van het formulier. Leeg (geen waarde) of null haalt de aanpassing weg.
 * @param {*} input { direction: 'omlaag'|'omhoog', kind: 'pct'|'amount', value, from, until } of null.
 * @returns {{ promo?: ?{ kind: string, value: number, from: ?string, until: ?string }, error?: string, field?: string }} De aanpassing (null = geen) of een melding.
 */
function sanitizePromo(input) {
  if (input === null || input === undefined || input === '' || typeof input !== 'object') return { promo: null };
  const rawValue = input.value;
  if (rawValue === '' || rawValue === null || rawValue === undefined) return { promo: null };
  if (input.direction !== 'omlaag' && input.direction !== 'omhoog') return { error: 'Kies verlagen of verhogen.', field: 'promoDirection' };
  if (input.kind !== 'pct' && input.kind !== 'amount') return { error: 'Kies een percentage of een vast bedrag.', field: 'promoKind' };
  const amount = Number(rawValue);
  const lowering = input.direction === 'omlaag';
  const limit = input.kind === 'pct' ? (lowering ? 99.99 : MAX_RAISE_PCT) : MAX_AMOUNT;
  if (!Number.isFinite(amount) || amount <= 0 || amount > limit) {
    return { error: input.kind === 'pct' ? `Het percentage is groter dan 0 en hoogstens ${limit}.` : `Het bedrag is groter dan 0 en hoogstens ${MAX_AMOUNT}.`, field: 'promoValue' };
  }
  const from = input.from ? String(input.from) : null;
  const until = input.until ? String(input.until) : null;
  if (from && !isDate(from)) return { error: 'Ongeldige startdatum.', field: 'promoFrom' };
  if (until && !isDate(until)) return { error: 'Ongeldige einddatum.', field: 'promoUntil' };
  if (from && until && until < from) return { error: 'De einddatum ligt voor de startdatum.', field: 'promoUntil' };
  return { promo: { kind: input.kind, value: Math.round(amount * 100) / 100 * (lowering ? -1 : 1), from, until } };
}

/**
 * Leest de aanpassing uit een artikelrij.
 * @param {{ promo_kind?: ?string, promo_value?: ?number, promo_from?: ?string, promo_until?: ?string }} row Rij met de promo-kolommen.
 * @returns {?{ kind: string, value: number, from: ?string, until: ?string }} De aanpassing, of null.
 */
function fromRow(row) {
  if (!row || (row.promo_kind !== 'pct' && row.promo_kind !== 'amount') || row.promo_value == null) return null;
  return { kind: row.promo_kind, value: Number(row.promo_value), from: row.promo_from || null, until: row.promo_until || null };
}

/**
 * De stand van een aanpassing op een dag.
 * @param {?{ from: ?string, until: ?string }} promo De aanpassing.
 * @param {string} [today] De dag (YYYY-MM-DD, standaard vandaag).
 * @returns {?('actief'|'gepland'|'verlopen')} De stand, of null zonder aanpassing.
 */
function statusOf(promo, today = todayOf()) {
  if (!promo) return null;
  if (promo.from && today < promo.from) return 'gepland';
  if (promo.until && today > promo.until) return 'verlopen';
  return 'actief';
}

/**
 * De particuliere prijs (excl. btw) met de aanpassing, als die vandaag geldt; anders de brutoprijs.
 * @param {number} priceExcl De brutoprijs excl. btw.
 * @param {?{ kind: string, value: number, from: ?string, until: ?string }} promo De aanpassing.
 * @param {string} [today] De dag (YYYY-MM-DD, standaard vandaag).
 * @returns {{ priceExcl: number, active: boolean, lowered: boolean, percent: number }} De prijs, of er een aanpassing geldt, of die verlaagt en het kortingspercentage (hele procenten, alleen bij een verlaging).
 */
function applyTo(priceExcl, promo, today = todayOf()) {
  if (!promo || statusOf(promo, today) !== 'actief' || !(priceExcl > 0)) return { priceExcl, active: false, lowered: false, percent: 0 };
  const adjusted = promo.kind === 'pct' ? priceExcl * (1 + promo.value / 100) : priceExcl + promo.value;
  const next = Math.max(0.01, round4(adjusted));
  const lowered = next < priceExcl;
  return { priceExcl: next, active: true, lowered, percent: lowered ? Math.round((1 - next / priceExcl) * 100) : 0 };
}

/**
 * Het vangnet voor een zakelijke klant: nooit meer dan de particuliere actieprijs. Een verhoging telt niet mee
 * (de zakelijke prijs rekent over de brutoprijs).
 * @param {number} businessExcl De zakelijke prijs excl. btw, berekend over de brutoprijs.
 * @param {{ priceExcl: number, lowered: boolean }} applied De uitkomst van `applyTo` voor het particuliere artikel.
 * @returns {number} De zakelijke prijs, hoogstens de actieprijs.
 */
function capBusiness(businessExcl, applied) {
  return applied.lowered ? Math.min(businessExcl, applied.priceExcl) : businessExcl;
}

module.exports = { sanitizePromo, fromRow, statusOf, applyTo, capBusiness, todayOf, isDate };
