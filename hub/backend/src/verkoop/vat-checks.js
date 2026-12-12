// @ts-check
// Controle van btw-nummers bij VIES voor klanten en leveranciers (TAK-0024): opzoeken zonder iets te schrijven (het scherm toont eerst wat VIES kent)
// en de uitslag (geldig, ongeldig of onbereikbaar + datum) bij de relatie bewaren. De VIES-aanroep zelf staat in webshop/vies.js.

const Vat = require('../webshop/vat');

/** Tabellen waarvan de uitslag bewaard wordt (vaste lijst: de naam komt in de SQL). */
const TABLES = ['users', 'suppliers'];

/**
 * Splitst het adres dat VIES teruggeeft in straat, postcode en plaats. VIES geeft regels als "KERKSTRAAT 1\n1234 AB PLAATS"; past de laatste regel niet op
 * "postcode plaats", dan blijft alles leeg (het scherm toont het adres dan alleen als informatie).
 * @param {string} address Het adres zoals VIES het geeft (regels gescheiden door een nieuwe regel).
 * @returns {{ street: string, postalCode: string, city: string }} De delen, leeg als het niet te lezen is.
 */
function parseViesAddress(address) {
  const lines = String(address || '').split('\n').map((line) => line.trim()).filter(Boolean);
  const empty = { street: '', postalCode: '', city: '' };
  if (lines.length < 2) return empty;
  const last = /^([A-Z]{1,2}[- ])?(\d{3,5}(?:\s?[A-Z]{2})?)\s+(.+)$/.exec(lines[lines.length - 1]);
  if (!last) return empty;
  return { street: lines.slice(0, -1).join(', '), postalCode: `${last[1] ? last[1].trim().replace(/-$/, '') + '-' : ''}${last[2]}`, city: last[3] };
}

/**
 * Maakt de btw-controle voor relaties.
 * @param {{ db: any, vies: { check: Function }, requesterOf: (tenantId: string) => string }} deps De database, de VIES-controle en het eigen btw-nummer van een omgeving (voor het consultatienummer; leeg mag).
 * @returns {{ lookup: Function, record: Function }} De functies.
 */
function createVatChecks({ db, vies, requesterOf }) {
  /**
   * Vraagt VIES naar een btw-nummer en schrijft niets.
   * @param {string} tenantId De omgeving.
   * @param {string} rawNumber Het btw-nummer zoals ingetypt.
   * @returns {Promise<{ error?: string, vatNumber?: string, status?: string, name?: string, address?: string, parsed?: object, checkedAt?: string }>} De uitslag, of een foutmelding als het geen btw-nummer is.
   */
  async function lookup(tenantId, rawNumber) {
    const vatNumber = Vat.normalizeVatNumber(rawNumber);
    if (!Vat.validVatNumber(vatNumber)) return { error: 'Dit is geen geldig btw-nummer.' };
    const requester = Vat.normalizeVatNumber(requesterOf(tenantId));
    const result = await vies.check(vatNumber, Vat.validVatNumber(requester) ? requester : '');
    const known = result.status === 'geldig';
    const name = known && result.name !== '---' ? result.name : '';
    const address = known ? result.address || '' : '';
    return { vatNumber, status: result.status, name, address, parsed: parseViesAddress(address), checkedAt: result.checkedAt };
  }

  /**
   * Controleert het btw-nummer van een relatie en bewaart de uitslag. Een leeg of onleesbaar nummer wist de uitslag.
   * @param {'users'|'suppliers'} table De tabel van de relatie.
   * @param {string} tenantId De omgeving van de relatie.
   * @param {string} id Id van de relatie.
   * @param {string} rawNumber Het btw-nummer zoals bewaard.
   * @returns {Promise<{ status: string, checkedAt: string|null }>} De bewaarde uitslag.
   */
  async function record(table, tenantId, id, rawNumber) {
    if (!TABLES.includes(table)) throw new Error('Onbekende tabel voor een btw-controle.');
    const found = await lookup(tenantId, rawNumber);
    const status = found.error ? '' : String(found.status);
    const checkedAt = found.error ? null : String(found.checkedAt);
    // Alleen schrijven als het bewaarde nummer nog dat van de controle is (een trager antwoord mag een nieuwer nummer niet overschrijven).
    const numberColumn = table === 'users' ? 'vat_number' : 'vat_no';
    const current = db.prepare(`SELECT ${numberColumn} AS number FROM ${table} WHERE tenant_id = ? AND id = ?`).get(tenantId, String(id));
    if (!current || Vat.normalizeVatNumber(current.number) !== Vat.normalizeVatNumber(rawNumber)) return { status: '', checkedAt: null };
    db.prepare(`UPDATE ${table} SET vat_status = ?, vat_checked_at = ? WHERE tenant_id = ? AND id = ?`).run(status, checkedAt, tenantId, String(id));
    return { status, checkedAt };
  }

  return { lookup, record };
}

module.exports = { createVatChecks, parseViesAddress };
