// Contactformulier als de shop op de webshop-API draait (ADR 0124): de API controleert met SpamGuard (limieten per bezoeker en
// per e-mailadres, lokveld, invultijd) en mailt het bedrijf via Microsoft Graph. De shop stuurt de invultijd mee.

// @ts-check

/**
 * Maakt het versturen van contactberichten via de API.
 * @param {{ api: { request: Function } }} deps De verbinding met de API (shop-api.js).
 * @returns {{ send: Function }} send(tenantId, bericht, req, formMs) → { sent: true } of { error, status }.
 */
function createApiContact({ api }) {
  return {
    /**
     * Stuurt het bericht naar de API.
     * @param {string} tenantId Id van de omgeving (niet gebruikt: de shopsleutel bepaalt de organisatie).
     * @param {{ name: string, email: string, phone: string, orderNumber: string, subject: string, message: string }} contact Het opgeschoonde bericht.
     * @param {object} req Het verzoek (voor de bezoeker).
     * @param {number} formMs Milliseconden tussen het openen en versturen van het formulier.
     * @returns {Promise<{ sent?: boolean, error?: string, status?: number }>} De uitkomst.
     */
    async send(tenantId, contact, req, formMs) {
      const body = { name: contact.name, email: contact.email, phone: contact.phone || null, order_number: contact.orderNumber || null, subject: contact.subject, message: contact.message, website: '', form_ms: Math.max(0, Math.floor(formMs)) };
      const { status, data } = await api.request('POST', 'shop/contact', { req, body });
      if (status === 202) return { sent: true };
      const message = data && typeof data.message === 'string' ? data.message : 'Je bericht kon niet worden verstuurd. Probeer het later opnieuw of bel ons.';
      return { error: message, status: [422, 429, 503].includes(status) ? status : 502 };
    },
  };
}

module.exports = { createApiContact };
