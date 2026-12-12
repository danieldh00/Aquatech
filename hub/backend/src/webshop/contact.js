// Contactformulier van de webshop (ADR 0124): de onderwerpen, het opschonen van de invoer en het versturen van het bericht
// als mail aan het bedrijfsadres (quoteProfile.email), met de bezoeker als antwoordadres. Niets wordt bewaard. Draait de shop op
// de webshop-API, dan verstuurt de API het bericht (api-contact.js); deze module is dan alleen de opschoning.

// @ts-check

const { validEmail } = require('../platform/mailer');
const { mailStyleOf } = require('../platform/mail-layout');

/** De onderwerpen in de keuzelijst; de sleutel gaat mee in het formulier (gelijk aan ContactSubjects in de nieuwe stack). */
const SUBJECTS = [
  ['bestelling', 'Vraag over een bestelling'],
  ['product', 'Vraag over een product'],
  ['advies', 'Advies voor een project'],
  ['retour', 'Retour of klacht'],
  ['anders', 'Iets anders'],
];

/** Sneller dan dit (milliseconden tussen openen en versturen) vult geen mens het formulier in. */
const MIN_FILL_MS = 2500;

/**
 * Maakt van een invoerveld een tekst zonder stuurtekens (regeleinden blijven alleen als dat mag).
 * @param {*} value De invoer.
 * @param {number} max Maximale lengte.
 * @param {boolean} multiLine Of regeleinden mogen blijven.
 * @returns {string} De opgeschoonde tekst.
 */
function cleanText(value, max, multiLine) {
  const text = String(value == null ? '' : value).replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/g, ' ');
  return (multiLine ? text.replace(/\r\n?/g, '\n') : text.replace(/\s+/g, ' ')).trim().slice(0, max);
}

/**
 * Controleert en schoont het ingevulde formulier op.
 * @param {Record<string, *>} body Het formulier.
 * @returns {{ value?: { name: string, email: string, phone: string, orderNumber: string, subject: string, message: string }, error?: string, values: Record<string, string> }} De schone waarden, of een leesbare fout; `values` = wat terug in het formulier mag.
 */
function cleanContact(body) {
  const values = {
    name: cleanText(body.name, 120, false),
    email: cleanText(body.email, 254, false).toLowerCase(),
    phone: cleanText(body.phone, 40, false),
    orderNumber: cleanText(body.orderNumber, 40, false),
    subject: SUBJECTS.some(([key]) => key === body.subject) ? String(body.subject) : '',
    message: cleanText(body.message, 4000, true),
  };
  if (!values.name) return { error: 'Vul je naam in.', values };
  if (!validEmail(values.email)) return { error: 'Vul een geldig e-mailadres in.', values };
  if (!values.subject) return { error: 'Kies een onderwerp.', values };
  if (values.message.length < 10) return { error: 'Schrijf je vraag in minstens 10 tekens.', values };
  return { value: values, values };
}

/**
 * De naam van een onderwerp voor in de mail.
 * @param {string} key De sleutel.
 * @returns {string} De naam.
 */
function subjectLabel(key) {
  const found = SUBJECTS.find(([candidate]) => candidate === key);
  return found ? found[1] : 'Iets anders';
}

/**
 * Maakt het versturen van contactberichten met de mailserver van de oude app.
 * @param {{ settingsFor: Function, mailerFor: Function, mailBody: Function }} deps De instellingen per omgeving, de mailserver en de opmaak van de mail.
 * @returns {{ send: Function }} send(tenantId, bericht, req) → { sent: true } of { error, status }.
 */
function createContact({ settingsFor, mailerFor, mailBody }) {
  return {
    /**
     * Mailt het bericht aan het bedrijfsadres.
     * @param {string} tenantId Id van de omgeving.
     * @param {{ name: string, email: string, phone: string, orderNumber: string, subject: string, message: string }} contact Het opgeschoonde bericht.
     * @returns {Promise<{ sent?: boolean, error?: string, status?: number }>} De uitkomst.
     */
    async send(tenantId, contact) {
      const settings = settingsFor(tenantId);
      const mailer = mailerFor(settings);
      const profile = settings.get('quoteProfile') || {};
      if (!mailer.configured() || !validEmail(profile.email)) return { error: 'Je bericht kan nu niet worden verstuurd. Bel of mail ons rechtstreeks.', status: 503 };
      const details = [['Naam', contact.name], ['E-mail', contact.email], ['Telefoon', contact.phone], ['Bestelnummer', contact.orderNumber], ['Onderwerp', subjectLabel(contact.subject)]]
        .filter(([, value]) => value).map(([label, value]) => `${label}: ${value}`).join('\n');
      const mail = mailBody(profile, ['Nieuw bericht via het contactformulier van de webshop.', details, contact.message, 'Beantwoord deze mail om de afzender te antwoorden.'], undefined, mailStyleOf(settings));
      await mailer.send({ to: profile.email, subject: `Contactformulier webshop: ${subjectLabel(contact.subject)}`, text: mail.text, html: mail.html, replyTo: contact.email }, { retry: true });
      return { sent: true };
    },
  };
}

module.exports = { SUBJECTS, MIN_FILL_MS, cleanContact, subjectLabel, createContact };
