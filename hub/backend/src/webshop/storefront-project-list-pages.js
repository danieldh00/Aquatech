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

/** Meldingen op het offerteformulier, vast per code. */
const QUOTE_FORM_ERRORS = {
  ongeldig: 'Controleer de ingevulde gegevens. De gewenste leverdatum mag niet in het verleden liggen.',
  lijst: 'Die projectlijst bestaat niet (meer). Kies een andere lijst of kies Geen.',
  niet: 'Een offerte aanvragen kan niet bij deze winkelwagen. Controleer of alles te bestellen is en of het bedrag hoog genoeg is.',
  limiet: 'Je hebt vandaag al veel offertes aangevraagd. Probeer het morgen opnieuw of neem contact met ons op.',
  fout: 'Je offerteaanvraag is niet gelukt. Probeer het later opnieuw of neem contact met ons op.',
};

/**
 * Het formulier om een offerte aan te vragen met projectgegevens (TAK-0044): projectnaam, gewenste leverdatum, adres, contactpersoon,
 * opmerking, OFA-aanvraagnummer en eventueel de projectlijst waar de aanvraag bij hoort.
 * @param {{ lists?: object[], values?: Record<string, string>, error?: string }} input De projectlijsten van de klant, de ingevulde waarden (bij een fout) en de foutcode.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @returns {string} De HTML-pagina.
 */
function quoteFormPage({ lists = [], values = {}, error = '' } = {}, groups = []) {
  /**
   * Een eerder ingevulde waarde, klaar voor in een attribuut.
   * @param {string} name Naam van het veld.
   * @returns {string} Geëscapete waarde, leeg als er niets was ingevuld.
   */
  const value = (name) => escapeHtml(values[name] || '');
  const options = lists.map((list) => `<option value="${escapeHtml(String(list.id))}"${values.project_list_id === list.id ? ' selected' : ''}>${escapeHtml(list.name)}</option>`).join('');
  const errorHtml = QUOTE_FORM_ERRORS[error] ? `<div class="form-error" role="alert"><p>${QUOTE_FORM_ERRORS[error]}</p></div>` : '';
  const body = `<section class="account-card"><h1>Offerte aanvragen</h1>${errorHtml}
<p>Vertel ons kort waarvoor je de offerte nodig hebt. We controleren de prijzen en sturen je de offerte. Je winkelwagen blijft bewaard.</p>
<form method="post" action="./" class="form-grid">
<label>Projectnaam <input type="text" name="name" maxlength="120" value="${value('name')}"></label>
<label>Gewenste leverdatum <input type="date" name="wish_date" value="${value('wish_date')}"></label>
<label class="full">Leveradres project <input type="text" name="address" maxlength="300" value="${value('address')}" placeholder="Straat, huisnummer, postcode en plaats"></label>
<label>Contactpersoon <input type="text" name="contact_name" maxlength="120" value="${value('contact_name')}"></label>
<label>Telefoon contactpersoon <input type="tel" name="contact_phone" maxlength="40" value="${value('contact_phone')}"></label>
<label>OFA-aanvraagnummer <input type="text" name="ofa_number" maxlength="120" value="${value('ofa_number')}"></label>
${lists.length ? `<label>Projectlijst <select name="project_list_id"><option value="">Geen</option>${options}</select></label>` : ''}
<label class="full">Opmerking <textarea name="remark" rows="4" maxlength="600">${value('remark')}</textarea></label>
<p class="form-actions full"><button class="button" type="submit">Offerte aanvragen</button> <a class="button secondary" href="../">Terug naar de winkelwagen</a></p>
</form></section>`;
  return layout({ root: '../../', title: 'Offerte aanvragen – Aquatechshop.nl', description: 'Vraag een offerte aan bij Aquatechshop.nl.', body, groups });
}

module.exports = { projectListsPage, projectListPage, saveFormHtml, quoteFormPage, noticeHtml, NOTICES, QUOTE_FORM_ERRORS };
