// HTML van Mijn account > Projectlijsten in de eigen webshop (TAK-0044): overzicht, één lijst en de melding na een actie.
// Server-side opgebouwd, zonder scripts; adressen zijn relatief aan de pagina.

// @ts-check

const { layout, escapeHtml, formatPrice } = require('./storefront-pages');

/** Relatief pad van /account/projectlijsten/ naar de shop-startpagina. */
const ROOT = '../../';
/** Meldingen na een actie, vast per code (nooit tekst uit het adres). */
const NOTICES = {
  opgeslagen: ['form-info', 'Je projectlijst is opgeslagen.'],
  verwijderd: ['form-info', 'De projectlijst is verwijderd.'],
  limiet: ['form-error', 'Je hebt het maximum aantal projectlijsten bereikt. Verwijder eerst een lijst.'],
  ongeldig: ['form-error', 'Geef de lijst een naam (maximaal 120 tekens).'],
  leeg: ['form-error', 'Je winkelwagen is leeg.'],
  fout: ['form-error', 'Dat is niet gelukt. Probeer het later opnieuw.'],
  toegevoegd: ['form-info', 'De artikelen staan in je winkelwagen. Controleer de aantallen en prijzen.'],
};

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
 * Het overzicht van de projectlijsten.
 * @param {{ lists?: object[], error?: string }} result De uitkomst van de API.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {string} [notice] Code van een melding.
 * @returns {string} De HTML-pagina.
 */
function projectListsPage(result, groups = [], notice = '') {
  let content;
  if (result.error === 'business_only') content = '<p>Projectlijsten zijn er voor zakelijke klanten.</p>';
  else if (result.error) content = '<p class="form-error" role="alert">De lijsten konden niet worden opgehaald. Probeer het later opnieuw.</p>';
  else if (!result.lists || !result.lists.length) content = '<p>Je hebt nog geen projectlijsten. Zet artikelen in je winkelwagen en kies <em>Opslaan als projectlijst</em>.</p>';
  else {
    const rows = result.lists.map((list) => `<tr><td data-label="Naam"><a href="${escapeHtml(String(list.id))}/">${escapeHtml(list.name)}</a>${list.note ? `<br><small class="muted">${escapeHtml(list.note)}</small>` : ''}</td>
<td class="num" data-label="Regels">${escapeHtml(String(list.line_count))}</td><td class="num" data-label="Waarde excl. btw">${escapeHtml(formatPrice((list.value_excl_cents || 0) / 100))}</td></tr>`).join('');
    content = `<div class="tablewrap"><table><thead><tr><th>Naam</th><th class="num">Regels</th><th class="num">Waarde excl. btw</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }
  const body = `<section class="account-card"><h1>Projectlijsten</h1>${noticeHtml(notice)}${content}
<p><a class="button secondary" href="../">Terug naar Mijn account</a></p></section>`;
  return layout({ root: ROOT, title: 'Projectlijsten – Aquatechshop.nl', description: 'Je projectlijsten bij Aquatechshop.nl.', body, groups });
}

/**
 * Eén projectlijst met de prijzen van nu en de knoppen om hem in de winkelwagen te zetten of te verwijderen.
 * @param {object} list De lijst uit de API.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {string} [notice] Code van een melding.
 * @returns {string} De HTML-pagina.
 */
function projectListPage(list, groups = [], notice = '') {
  const rows = list.lines.map((line) => `<tr${line.available ? '' : ' class="problem"'}>
<td data-label="Artikel"><strong>${escapeHtml(line.name)}</strong><br><small>Artikelnr.: ${escapeHtml(line.code)}</small>${line.available ? '' : '<br><small class="stock out">Niet meer leverbaar</small>'}</td>
<td class="num" data-label="Aantal">${escapeHtml(String(line.qty))}</td>
<td class="num" data-label="Prijs excl. btw">${line.available ? escapeHtml(formatPrice(line.unit_excl_cents / 100)) : ''}</td>
<td class="num" data-label="Totaal excl. btw">${line.available ? escapeHtml(formatPrice(line.line_excl_cents / 100)) : ''}</td></tr>`).join('');
  const body = `<section class="account-card"><h1>${escapeHtml(list.name)}</h1>${noticeHtml(notice)}
${list.note ? `<p>${escapeHtml(list.note)}</p>` : ''}
<div class="tablewrap"><table><thead><tr><th>Artikel</th><th class="num">Aantal</th><th class="num">Prijs excl. btw</th><th class="num">Totaal excl. btw</th></tr></thead>
<tbody>${rows}</tbody><tfoot><tr><th colspan="3">Totaal excl. btw</th><td class="num">${escapeHtml(formatPrice((list.total_excl_cents || 0) / 100))}</td></tr></tfoot></table></div>
<p class="note">De prijzen zijn de prijzen van nu; ze worden niet bewaard met de lijst.</p>
<div class="cart-actions">
<form class="inline" method="post" action="winkelwagen/"><input type="hidden" name="mode" value="add"><button class="button" type="submit">Toevoegen aan winkelwagen</button></form>
<form class="inline" method="post" action="winkelwagen/"><input type="hidden" name="mode" value="replace"><button class="button secondary" type="submit">Winkelwagen vervangen</button></form>
<form class="inline" method="post" action="verwijderen/"><button class="button secondary" type="submit">Lijst verwijderen</button></form>
</div>
<p><a href="../">Alle projectlijsten</a></p></section>`;
  return layout({ root: '../../../', title: `${list.name} – Aquatechshop.nl`, description: 'Je projectlijst bij Aquatechshop.nl.', body, groups });
}

/**
 * Het formulier onder de winkelwagen om hem als projectlijst op te slaan.
 * @returns {string} HTML van het formulier.
 */
function saveFormHtml() {
  return `<form class="inline" method="post" action="projectlijst/"><label>Projectlijst <input type="text" name="name" maxlength="120" required placeholder="Naam van het project"></label>
<button class="button secondary" type="submit">Opslaan als projectlijst</button></form>`;
}

module.exports = { projectListsPage, projectListPage, saveFormHtml, noticeHtml, NOTICES };
