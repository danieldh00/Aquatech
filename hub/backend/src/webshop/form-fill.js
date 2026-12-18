// Invultijd van de formulieren van de shop (spamcontrole): het formulier krijgt een verborgen veld met het moment waarop de pagina
// is gemaakt, en bij het versturen rekent de shop uit hoeveel milliseconden er tussen zaten. De webshop-API weigert een formulier
// zonder invultijd of dat te snel is verstuurd (SpamGuard).

// @ts-check

const MAX_AGE_MS = 24 * 60 * 60 * 1000;

/**
 * Het verborgen veld met het moment waarop het formulier is gemaakt.
 * @returns {string} HTML van het veld.
 */
function formStamp() {
  return `<input type="hidden" name="opened" value="${Date.now()}">`;
}

/**
 * Het aantal milliseconden tussen het maken en het versturen van het formulier.
 * @param {?object} body De ingevulde velden (req.body).
 * @returns {number} De invultijd; 0 als het veld ontbreekt, onleesbaar is, in de toekomst ligt of ouder is dan een dag.
 */
function fillMsOf(body) {
  const raw = body && typeof body === 'object' ? String(/** @type {Record<string, unknown>} */ (body).opened ?? '') : '';
  const opened = /^\d{1,15}$/.test(raw) ? Number(raw) : 0;
  const elapsed = Date.now() - opened;
  return opened > 0 && elapsed >= 0 && elapsed <= MAX_AGE_MS ? elapsed : 0;
}

module.exports = { formStamp, fillMsOf };
