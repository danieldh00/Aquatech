// @ts-check
// Voorraadweergave per artikel in de webshop (TAK-0011): de vaste statussen, de controle van de invoer en de tekst die de klant ziet.

/** De vaste statussen met hun naam in het beheer; `auto` volgt de voorraad zoals altijd. */
const STATUSES = {
  auto: 'Automatisch (volgt de voorraad)',
  voorraad: 'Op voorraad',
  aantal: 'Op voorraad met aantal',
  nalevering: 'In nalevering',
  niet_leverbaar: 'Niet leverbaar',
  samengesteld: 'Wordt samengesteld',
};

/** Hoogste aantal dagen dat bij "In nalevering" kan staan. */
const MAX_DAYS = 365;

/**
 * Controleert de voorraadweergave van een artikel.
 * @param {*} status De gekozen status (een sleutel uit STATUSES); leeg = automatisch.
 * @param {*} days De levertijd in hele dagen (alleen bij "In nalevering"; anders genegeerd).
 * @returns {{ status?: string, days?: ?number, error?: string, field?: string }} De opgeschoonde waarden, of een fout.
 */
function sanitize(status, days) {
  const key = status === undefined || status === null || status === '' ? 'auto' : String(status);
  if (!Object.prototype.hasOwnProperty.call(STATUSES, key)) return { error: 'Kies een voorraadweergave uit de lijst.', field: 'stockDisplay' };
  if (key !== 'nalevering') return { status: key, days: null };
  if (days === undefined || days === null || days === '') return { status: key, days: null };
  const count = Number(days);
  if (!Number.isInteger(count) || count < 0 || count > MAX_DAYS) return { error: `De levertijd bij nalevering is een heel aantal dagen van 0 tot en met ${MAX_DAYS}.`, field: 'stockDisplayDays' };
  return { status: key, days: count };
}

/**
 * De tekst en de stip (groen of rood) die de webshop toont voor een gekozen status.
 * @param {*} status De status van het artikel.
 * @param {?number} days De levertijd in dagen bij nalevering.
 * @param {?number} quantity Het aantal te bestellen stuks (null = onbekend).
 * @returns {?{ text: string, available: boolean, ownLead: boolean }} Null bij automatisch (dan geldt de standaardregel van de winkel); ownLead = de tekst bevat de levertijd, dus de standaard levertijdregel vervalt.
 */
function displayOf(status, days, quantity = null) {
  switch (status) {
    case 'voorraad': return { text: 'Op voorraad', available: true, ownLead: false };
    case 'aantal': return { text: quantity !== null && quantity >= 1 ? `${quantity} op voorraad` : 'Op voorraad', available: true, ownLead: false };
    case 'nalevering': return { text: days === null || days === undefined ? 'In nalevering' : `In nalevering, levertijd ca. ${days} ${days === 1 ? 'dag' : 'dagen'}`, available: true, ownLead: true };
    case 'niet_leverbaar': return { text: 'Niet leverbaar', available: false, ownLead: true };
    case 'samengesteld': return { text: 'Wordt samengesteld', available: true, ownLead: true };
    default: return null;
  }
}

module.exports = { STATUSES, MAX_DAYS, sanitize, displayOf };
