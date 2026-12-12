// @ts-check
// Prijsweergave in de webshop: incl. of excl. btw (TAK-0028). Alleen de weergave; btw, prijzen en te betalen bedragen veranderen nooit.
// De keuze staat in een cookie van de bezoeker. Zonder keuze zien zakelijke klanten excl. btw en alle anderen incl. btw.
const { parseCookies } = require('../beveiliging/auth');

/** Naam van de cookie met de keuze van de bezoeker. */
const VAT_COOKIE = 'aquatech_shop_btw';
/** Hoe lang (s) de keuze bewaard blijft: een jaar. */
const VAT_MAX_AGE = 365 * 24 * 60 * 60;
/** De toegestane keuzes. */
const CHOICES = ['incl', 'excl'];

/**
 * Leest de keuze van de bezoeker uit de cookie.
 * @param {{ headers: { cookie?: string } }} req Het verzoek.
 * @returns {'incl'|'excl'|''} De keuze, leeg als de bezoeker nog niet koos.
 */
function choiceOf(req) {
  const value = parseCookies(req.headers.cookie)[VAT_COOKIE];
  return value === 'incl' || value === 'excl' ? value : '';
}

/**
 * Of de bezoeker prijzen excl. btw ziet: de eigen keuze gaat voor, anders excl. voor een zakelijke klant en incl. voor de rest.
 * @param {{ headers: { cookie?: string } }} req Het verzoek.
 * @param {boolean} business Of de bezoeker een zakelijke klant is.
 * @returns {boolean} true bij prijzen excl. btw.
 */
function showsExcl(req, business) {
  const choice = choiceOf(req);
  return choice ? choice === 'excl' : business;
}

/**
 * Zet de keuze in de cookie.
 * @param {{ headers: Record<string, any> }} req Het verzoek (voor https achter de proxy).
 * @param {{ setHeader: Function, getHeader: Function }} res Het antwoord.
 * @param {string} choice 'incl' of 'excl'.
 * @returns {void}
 */
function rememberChoice(req, res, choice) {
  if (!CHOICES.includes(choice)) return;
  const attrs = [`${VAT_COOKIE}=${choice}`, 'Path=/', `Max-Age=${VAT_MAX_AGE}`, 'SameSite=Lax'];
  if (req.headers['x-forwarded-proto'] === 'https') attrs.push('Secure');
  const previous = res.getHeader('Set-Cookie');
  res.setHeader('Set-Cookie', [...(Array.isArray(previous) ? previous : previous ? [previous] : []), attrs.join('; ')]);
}

/**
 * Het adres waar de bezoeker na het wisselen terugkeert: pad en zoekopdracht van de pagina waar hij vandaan kwam, nooit een ander domein.
 * @param {string|undefined} referer De Referer-kop.
 * @returns {string} Een pad dat met één slash begint ("/" zonder bruikbare herkomst).
 */
function returnPathOf(referer) {
  try {
    const url = new URL(String(referer || ''));
    const path = `${url.pathname}${url.search}`;
    return path.startsWith('/') && !path.startsWith('//') && !path.startsWith('/btw/') ? path : '/';
  } catch { return '/'; }
}

module.exports = { VAT_COOKIE, choiceOf, showsExcl, rememberChoice, returnPathOf };
