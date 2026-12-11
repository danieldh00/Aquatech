// @ts-check
// Het afleveradres van een leveranciersbestelling die uit een klantorder komt (TAK-0022): drie soorten (het adres van de klant uit de order,
// ons eigen magazijn of een ander adres, bijvoorbeeld een doorstuurpartij). Het adres staat als tekst bij de order (purchase_orders.delivery_to),
// zodat de PDF en de mail precies dat tonen, ook als het adres in de klantorder later wijzigt.

/** De soorten afleveradres. */
const KINDS = ['klant', 'magazijn', 'anders'];

/**
 * Maakt een tekstveld schoon: één regel, afgekapt.
 * @param {*} value De waarde.
 * @param {number} max Hoogste aantal tekens.
 * @returns {string} De schone tekst.
 */
const clean = (value, max) => String(value === undefined || value === null ? '' : value).replace(/[\r\n\t]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, max);

/**
 * Controleert en schoont een afleveradres.
 * @param {*} raw De invoer: { kind, name, street, postcode, city, country }.
 * @returns {{ value?: { kind: string, name: string, street: string, postcode: string, city: string, country: string }, error?: string, field?: string }} Het schone adres, of een fout.
 */
function sanitizeDelivery(raw) {
  const source = raw && typeof raw === 'object' ? raw : {};
  const kind = clean(source.kind, 10);
  if (!KINDS.includes(kind)) return { error: 'Kies het afleveradres: klant, eigen magazijn of een ander adres.', field: 'delivery' };
  const value = {
    kind, name: clean(source.name, 120), street: clean(source.street, 120), postcode: clean(source.postcode, 12).toUpperCase(),
    city: clean(source.city, 80), country: clean(source.country, 10).toUpperCase() || 'NL',
  };
  if (!/^[A-Z]{2}$/.test(value.country)) return { error: 'Het land is een code van twee letters (bijvoorbeeld NL of IT).', field: 'delivery' };
  // Ons eigen magazijn is altijd het adres uit het bedrijfsprofiel; de andere soorten hebben straat en plaats nodig.
  if (kind !== 'magazijn' && (!value.street || !value.city)) return { error: 'Vul straat en plaats van het afleveradres in.', field: 'delivery' };
  return { value };
}

/**
 * Het afleveradres als regels tekst voor de PDF en de mail.
 * @param {{ name?: string, street?: string, postcode?: string, city?: string, country?: string }|null} delivery Het adres.
 * @returns {string[]} De regels (naam, straat, postcode en plaats, land als het niet NL is).
 */
function deliveryLines(delivery) {
  if (!delivery) return [];
  return [delivery.name, delivery.street, [delivery.postcode, delivery.city].filter(Boolean).join(' '), delivery.country && delivery.country !== 'NL' ? delivery.country : ''].filter(Boolean);
}

/**
 * Leest het opgeslagen adres (JSON-tekst) terug.
 * @param {string} text De tekst uit purchase_orders.delivery_to.
 * @returns {{ kind: string, name: string, street: string, postcode: string, city: string, country: string }|null} Het adres, of null als er geen is.
 */
function parseDelivery(text) {
  if (!text) return null;
  try {
    const checked = sanitizeDelivery(JSON.parse(text));
    return checked.value || null;
  } catch (error) {
    return null;
  }
}

/**
 * Het afleveradres "ons eigen magazijn" uit het bedrijfsprofiel (quoteProfile.address: regels of komma's, laatste regel postcode en plaats).
 * @param {{ companyName?: string, address?: string }} profile Het bedrijfsprofiel.
 * @returns {{ kind: string, name: string, street: string, postcode: string, city: string, country: string }} Het adres (leeg waar het profiel het niet geeft).
 */
function warehouseDelivery(profile) {
  const parts = String((profile && profile.address) || '').split(/\r?\n|,/).map((part) => part.trim()).filter(Boolean);
  const place = /^(\d{4}\s?[A-Za-z]{2})\s+(.+)$/.exec(parts[parts.length - 1] || '');
  return {
    kind: 'magazijn', name: clean(profile && profile.companyName, 120), street: clean(parts[0], 120),
    postcode: place ? clean(place[1], 12).toUpperCase() : '', city: place ? clean(place[2], 80) : clean(parts.length > 1 ? parts[parts.length - 1] : '', 80), country: 'NL',
  };
}

module.exports = { KINDS, sanitizeDelivery, deliveryLines, parseDelivery, warehouseDelivery };
