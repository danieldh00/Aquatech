// HTML van Mijn account > Offertes in de eigen webshop (TAK-0044): overzicht, één offerte met "Akkoord, bestellen" en de melding na een actie.
// Server-side opgebouwd, zonder scripts; adressen zijn relatief aan de pagina.

// @ts-check

const { layout, escapeHtml, formatPrice } = require('./storefront-pages');

/** Meldingen na een actie, vast per code (nooit tekst uit het adres). */
const NOTICES = {
  akkoord: ['form-info', 'Bedankt, je akkoord is vastgelegd. We maken je bestelling klaar tegen de prijzen van de offerte; je krijgt een bevestiging per e-mail.'],
  changed: ['form-error', 'De offerte is gewijzigd terwijl je hem bekeek. Controleer hem opnieuw en geef daarna je akkoord.'],
  expired: ['form-error', 'Deze offerte is niet meer geldig. Neem contact met ons op voor een nieuwe offerte.'],
  answered: ['form-error', 'Deze offerte is al beantwoord.'],
  invalid: ['form-error', 'Vink aan dat je akkoord gaat en controleer het afleveradres en de notitie.'],
  fout: ['form-error', 'Dat is niet gelukt. Probeer het later opnieuw.'],
};

/** De status zoals de klant hem leest, per code van de API. */
const STATUS_LABELS = { aangevraagd: 'Aangevraagd', ontvangen: 'Ontvangen', geaccepteerd: 'Geaccepteerd', verlopen: 'Verlopen', afgewezen: 'Afgewezen' };

/**
 * De melding bovenaan een pagina.
 * @param {string} code Code uit NOTICES.
 * @returns {string} HTML, of leeg bij een onbekende code.
 */
function noticeHtml(code) {
  const notice = NOTICES[code];
  return notice ? `<div class="${notice[0]}" role="${notice[0] === 'form-error' ? 'alert' : 'status'}"><p>${notice[1]}</p></div>` : '';
}

/**
 * Een datum uit de API (jjjj-mm-dd) als dd-mm-jjjj.
 * @param {string} value De datum.
 * @returns {string} De datum voor op de pagina.
 */
function dateOf(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value || ''));
  return match ? `${match[3]}-${match[2]}-${match[1]}` : '';
}

/**
 * Het overzicht van de offertes.
 * @param {{ quotes?: object[], error?: string }} result De uitkomst van de API.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {string} [notice] Code van een melding.
 * @returns {string} De HTML-pagina.
 */
function shopQuotesPage(result, groups = [], notice = '') {
  let content;
  if (result.error === 'business_only') content = '<p>Offertes zijn er voor zakelijke klanten.</p>';
  else if (result.error) content = '<p class="form-error" role="alert">De offertes konden niet worden opgehaald. Probeer het later opnieuw.</p>';
  else if (!result.quotes || !result.quotes.length) content = '<p>Je hebt nog geen offertes. Zet artikelen in je winkelwagen en kies <em>Offerte aanvragen</em>.</p>';
  else {
    const rows = result.quotes.map((quote) => {
      const label = escapeHtml(String(quote.number));
      const name = quote.status === 'aangevraagd' ? label : `<a href="${escapeHtml(String(quote.id))}/">${label}</a>`;
      return `<tr><td data-label="Offerte">${name}${quote.title ? `<br><small class="muted">${escapeHtml(quote.title)}</small>` : ''}</td>
<td data-label="Status">${escapeHtml(STATUS_LABELS[quote.status] || '')}</td>
<td data-label="Geldig t/m">${escapeHtml(dateOf(quote.valid_until))}</td>
<td class="num" data-label="Bedrag excl. btw">${escapeHtml(formatPrice((quote.excl_cents || 0) / 100))}</td></tr>`;
    }).join('');
    content = `<div class="tablewrap"><table><thead><tr><th>Offerte</th><th>Status</th><th>Geldig t/m</th><th class="num">Bedrag excl. btw</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }
  const body = `<section class="account-card"><h1>Offertes</h1>${noticeHtml(notice)}${content}
<p><a class="button secondary" href="../">Terug naar Mijn account</a></p></section>`;
  return layout({ root: '../../', title: 'Offertes – Aquatechshop.nl', description: 'Je offertes bij Aquatechshop.nl.', body, groups });
}

/**
 * Eén offerte met de regels en, zolang hij open staat, het formulier "Akkoord, bestellen" met een eventueel ander afleveradres
 * en een projectnaam of notitie voor de bestelling.
 * @param {object} quote De offerte uit de API (publieke weergave met `shop_status`).
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {string} [notice] Code van een melding.
 * @returns {string} De HTML-pagina.
 */
function shopQuotePage(quote, groups = [], notice = '') {
  const rows = (quote.lines || []).map((line) => `<tr><td data-label="Artikel"><strong>${escapeHtml(line.description)}</strong>${line.code ? `<br><small>Artikelnr.: ${escapeHtml(line.code)}</small>` : ''}</td>
<td class="num" data-label="Aantal">${escapeHtml(String(line.quantity))} ${escapeHtml(line.unit || '')}</td>
<td class="num" data-label="Prijs excl. btw">${line.unit_price_cents === null || line.unit_price_cents === undefined ? '' : escapeHtml(formatPrice(line.unit_price_cents / 100))}</td>
<td class="num" data-label="Totaal excl. btw">${line.amount_cents === null || line.amount_cents === undefined ? '' : escapeHtml(formatPrice(line.amount_cents / 100))}</td></tr>`).join('');
  const status = STATUS_LABELS[quote.shop_status] || '';
  const form = quote.can_respond ? `<form method="post" action="akkoord/" class="form-grid">
<input type="hidden" name="version" value="${escapeHtml(String(quote.version || ''))}">
<h2 class="full">Akkoord, bestellen</h2>
<label class="full">Ander afleveradres (leeg laten voor het adres van de offerte) <textarea name="delivery_address" rows="3" maxlength="400" placeholder="Straat en huisnummer&#10;Postcode en plaats"></textarea></label>
<label class="full">Projectnaam of notitie voor deze bestelling <input type="text" name="project_note" maxlength="300"></label>
<label class="full"><input type="checkbox" name="terms" value="ja" required> Ik ga akkoord met deze offerte en de voorwaarden.</label>
<p class="form-actions full"><button class="button" type="submit">Akkoord, bestellen</button></p>
</form>` : '';
  const delivery = quote.delivery_address ? `<p><strong>Afleveradres:</strong> ${escapeHtml(quote.delivery_address)}</p>` : '';
  const body = `<section class="account-card"><h1>Offerte ${escapeHtml(String(quote.number))}</h1>${noticeHtml(notice)}
<p><strong>Status:</strong> ${escapeHtml(status)}${quote.valid_until ? ` · geldig t/m ${escapeHtml(dateOf(quote.valid_until))}` : ''}${quote.reference ? ` · referentie ${escapeHtml(quote.reference)}` : ''}</p>
${quote.title ? `<p>${escapeHtml(quote.title)}</p>` : ''}${delivery}
<p><a class="button secondary" href="offerte.pdf">Download als PDF</a></p>
<div class="tablewrap"><table><thead><tr><th>Artikel</th><th class="num">Aantal</th><th class="num">Prijs excl. btw</th><th class="num">Totaal excl. btw</th></tr></thead>
<tbody>${rows}</tbody><tfoot><tr><th colspan="3">Totaal excl. btw</th><td class="num">${escapeHtml(formatPrice((quote.excl_cents || 0) / 100))}</td></tr>
<tr><th colspan="3">Btw</th><td class="num">${escapeHtml(formatPrice((quote.vat_cents || 0) / 100))}</td></tr>
<tr><th colspan="3">Totaal incl. btw</th><td class="num">${escapeHtml(formatPrice((quote.total_cents || 0) / 100))}</td></tr></tfoot></table></div>
${quote.intro ? `<p class="note">${escapeHtml(quote.intro)}</p>` : ''}
${form}
<p><a href="../">Alle offertes</a></p></section>`;
  return layout({ root: '../../../', title: `Offerte ${quote.number} – Aquatechshop.nl`, description: 'Je offerte bij Aquatechshop.nl.', body, groups });
}

module.exports = { shopQuotesPage, shopQuotePage, noticeHtml, NOTICES, STATUS_LABELS, dateOf };
