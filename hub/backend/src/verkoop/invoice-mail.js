// Facturen versturen per e-mail met de factuur als PDF-bijlage
// (invoice-pdf.js), via de mailserver van de organisatie (mailer.js). Met de
// knop Versturen (eigen adres, onderwerp en tekst) of automatisch zodra een
// factuur definitief wordt (instelling invoicing.autoSend; ook voor facturen
// uit webshopbestellingen). Een mislukte verzending blijft zichtbaar op de
// factuur (send_error); de factuur zelf blijft gewoon definitief.
// @ts-check
const { mailStyleOf } = require('../platform/mail-layout');
const path = require('path');
const { FRONTEND_DIR } = require('../paths');
const { validEmail, mailFailure } = require('../platform/mailer');
const { invoicePdf, invoiceFileName, eur, day } = require('./invoice-pdf');

const Core = require(path.join(FRONTEND_DIR, 'facturen', 'invoice-core.js'));
const DocText = require(path.join(FRONTEND_DIR, 'shared', 'doc-text.js'));

/**
 * Maakt de verzender voor facturen per e-mail.
 * @param {object} ctx invoices, settingsFor(tenantId), mailerFor(settings), colorsOf(tenantId), mailBody(profile, paragraphs) en payLinkOf(tenantId, invoice) (persoonlijke betaallink, leeg als online betalen niet kan).
 * @returns {{ send: Function, autoSend: Function, draft: Function, pdfOf: Function, values: Function }} De verzendfuncties.
 */
function createInvoiceSender({ invoices, settingsFor, mailerFor, colorsOf = () => ({}), mailBody, payLinkOf = () => '' }) {
  /**
   * De gecontroleerde factuurinstellingen van een organisatie.
   * @param {object} settings De instellingen van de tenant.
   * @returns {object} Instelling invoicing, opgeschoond.
   */
  const invoicingOf = (settings) => Core.sanitizeSettings(settings.get('invoicing'));

  /**
   * De factuur als PDF met het profiel, de instellingen en de kleuren van de organisatie.
   * @param {string} tenantId Id van de tenant.
   * @param {object} invoice De factuur (met data).
   * @returns {Buffer} De PDF.
   */
  function pdfOf(tenantId, invoice) {
    const settings = settingsFor(tenantId);
    return invoicePdf(invoice, { profile: settings.get('quoteProfile'), settings: invoicingOf(settings), colors: colorsOf(tenantId), layout: settings.get('documentLayout') });
  }

  /**
   * Waarden voor {veld} in onderwerp en tekst.
   * @param {string} tenantId Id van de tenant.
   * @param {object} invoice De factuur (met data).
   * @param {object} profile Het bedrijfsprofiel.
   * @param {object} invoicing De factuurinstellingen.
   * @returns {object} Veldnaam → tekst (klant, nummer, datum, bedrag, betaling, ...).
   */
  function valuesOf(tenantId, invoice, profile, invoicing) {
    const details = invoice.data;
    const lang = DocText.clean(details.language);
    /**
     * Een vaste tekst in de taal van het document.
     * @param {string} key Sleutel uit DocText.
     * @returns {string} De tekst.
     */
    const translate = (key) => DocText.text(lang, key);
    const credit = invoice.kind === 'credit';
    const totals = Core.totals(details, invoicing);
    const payLink = credit ? '' : payLinkOf(tenantId, invoice);
    const payment = credit ? translate('mail.creditSettled')
      : invoice.status === 'betaald' ? translate('mail.alreadyPaid')
        : Core.paymentText(invoicing, { number: invoice.number, iban: profile.iban, dueDate: day(details.dueDate, lang), days: details.paymentDays, language: lang });
    return {
      betaallink: payLink,
      klant: details.customer.contact || details.customer.name || translate('mail.customer'),
      nummer: invoice.number || `(${DocText.text(lang, 'invoice.draft')})`,
      datum: day(details.date, lang),
      vervaldatum: day(details.dueDate, lang),
      bedrag: eur(totals.total, lang),
      bedrijf: profile.companyName || '',
      iban: profile.iban || '',
      soort: translate(credit ? 'invoice.credit' : 'invoice.title'),
      soort_klein: translate(credit ? 'invoice.credit' : 'invoice.title').toLowerCase(),
      // De betaallink staat standaard onder {betaling}; een eigen tekst kan {betaallink} zelf plaatsen.
      betaling: payLink ? `${payment}\n\n${DocText.text(lang, 'mail.payOnline', { link: payLink })}` : payment,
    };
  }

  /**
   * De invulwaarden van een factuur voor een mail (ook voor de betalingsherinneringen).
   * @param {string} tenantId Id van de tenant.
   * @param {object} invoice De factuur (met data).
   * @returns {object} Veldnaam → tekst.
   */
  function values(tenantId, invoice) {
    const settings = settingsFor(tenantId);
    return valuesOf(tenantId, invoice, settings.get('quoteProfile'), invoicingOf(settings));
  }

  /**
   * Standaard ontvanger, onderwerp en tekst voor het verzendformulier.
   * @param {string} tenantId Id van de tenant.
   * @param {object} invoice De factuur (met data).
   * @returns {{ to: string, subject: string, message: string }} Het concept.
   */
  function draft(tenantId, invoice) {
    const settings = settingsFor(tenantId);
    const invoicing = invoicingOf(settings);
    const values = valuesOf(tenantId, invoice, settings.get('quoteProfile'), invoicing);
    // De ingestelde onderwerpregel en tekst zijn Nederlands; een Engels document krijgt de Engelse standaardtekst.
    const english = DocText.clean(invoice.data.language) === 'en';
    return {
      to: invoice.data.customer.email || '',
      subject: Core.fillText(english ? DocText.text('en', 'mail.invoiceSubject') : invoicing.mailSubject, values),
      message: Core.fillText(english ? DocText.text('en', 'mail.invoiceBody') : invoicing.mailText, values),
    };
  }

  /**
   * Verstuurt een definitieve factuur met de PDF als bijlage. Zonder opties
   * gaat de standaardtekst naar het adres van de klant. Een mislukte
   * verzending komt op de factuur (send_error).
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @param {{ to?: string[], subject?: string, message?: string, bcc?: string }} [options] Eigen ontvangers, onderwerp, tekst en bcc.
   * @returns {Promise<object>} De bijgewerkte factuur. Gooit een fout met code not_found, not_final, not_configured, invalid_to of send_failed.
   */
  async function send(tenantId, id, options = {}) {
    const invoice = invoices.get(tenantId, id);
    if (!invoice) throw Object.assign(new Error('Factuur niet gevonden.'), { code: 'not_found' });
    if (invoice.status === 'concept') throw Object.assign(new Error('Maak de factuur eerst definitief.'), { code: 'not_final' });
    const settings = settingsFor(tenantId);
    const mailer = mailerFor(settings);
    if (!mailer.configured()) throw Object.assign(new Error('Er is geen mailserver ingesteld (Beheer → Integraties → E-mail).'), { code: 'not_configured' });
    const defaults = draft(tenantId, invoice);
    const to = (options.to && options.to.length ? options.to : [defaults.to]).filter(validEmail);
    if (!to.length) throw Object.assign(new Error('Geen geldig e-mailadres van de klant.'), { code: 'invalid_to' });
    const profile = settings.get('quoteProfile');
    const message = String(options.message || defaults.message).slice(0, 5000);
    try {
      await mailer.send({
        to, replyTo: profile.email, bcc: options.bcc,
        subject: String(options.subject || defaults.subject).slice(0, 300),
        ...mailBody(profile, message.split(/\n{2,}/), undefined, mailStyleOf(settings)),
        attachments: [{ filename: invoiceFileName(invoice), content: pdfOf(tenantId, invoice), contentType: 'application/pdf' }],
      });
    } catch (error) {
      const message = mailFailure(error);
      invoices.markSent(tenantId, invoice.id, '', message);
      throw Object.assign(new Error(message, { cause: error }), { code: 'send_failed' });
    }
    invoices.markSent(tenantId, invoice.id, to.join(', '));
    return invoices.get(tenantId, invoice.id);
  }

  /**
   * Verstuurt een factuur automatisch na definitief als dat aan staat en er
   * een mailserver en een adres zijn. Gooit nooit.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @returns {Promise<{ sent: boolean, error?: string }>} Of hij verstuurd is, en anders de foutcode.
   */
  async function autoSend(tenantId, id) {
    const settings = settingsFor(tenantId);
    if (!invoicingOf(settings).autoSend) return { sent: false };
    if (!mailerFor(settings).configured()) {
      invoices.markSent(tenantId, id, '', 'Niet automatisch verstuurd: er is geen mailserver ingesteld.');
      return { sent: false, error: 'not_configured' };
    }
    try {
      await send(tenantId, id);
      return { sent: true };
    } catch (error) {
      if (error.code === 'invalid_to') invoices.markSent(tenantId, id, '', 'Niet automatisch verstuurd: de klant heeft geen geldig e-mailadres.');
      return { sent: false, error: error.code || 'send_failed' };
    }
  }

  return { send, autoSend, draft, pdfOf, values };
}

module.exports = { createInvoiceSender };
