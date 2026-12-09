// Routes voor Beheer > Koppelingen > DPD (/api/admin/dpd): instelling lezen en opslaan, en de verbinding testen. De koppeling zelf staat
// in dpd.js. Alleen voor de hoofdtenant (de eigen webshop), met het recht `beheer` via de controle op /api/admin. Het wachtwoord gaat nooit terug.
// @ts-check
const { sanitizeDpd, DpdError } = require('./dpd');
const { SettingsError } = require('../platform/settings');
const { createRateLimiter } = require('../beveiliging/rate-limit');

/**
 * Registreert de DPD-routes.
 * @param {import('express').Express} app De app.
 * @param {object} ctx dpd (uit createDpd), settings (van de hoofdtenant), audit (req, actie, detail, gebruiker, tenant), requireJson (middleware) en mainTenantId.
 * @returns {void}
 */
function registerDpdRoutes(app, { dpd, settings, audit, requireJson, mainTenantId }) {
  const testLimiter = createRateLimiter({ windowMs: 15 * 60 * 1000, max: 10, keyFn: (req) => `dpd-test:${req.user ? req.user.id : ''}` });
  /**
   * Weigert andere omgevingen dan de hoofdtenant: alleen die heeft een eigen webshop.
   * @param {import('express').Request} req Het verzoek.
   * @param {import('express').Response} res Het antwoord.
   * @param {import('express').NextFunction} next De volgende afhandeling.
   * @returns {void}
   */
  function mainOnly(req, res, next) {
    if (req.tenantId === mainTenantId) next();
    else res.status(404).json({ error: 'not_found' });
  }
  /** Andere organisaties lezen alleen dat de koppeling er niet is (het scherm toont dan een melding); schrijven en testen blijft 404. */
  app.get('/api/admin/dpd', (req, res, next) => {
    if (req.tenantId === mainTenantId) next();
    else res.json({ available: false });
  });
  app.use('/api/admin/dpd', mainOnly);

  app.get('/api/admin/dpd', (req, res) => {
    res.json(dpd.view(mainTenantId));
  });

  app.put('/api/admin/dpd', requireJson, (req, res) => {
    const body = req.body && typeof req.body === 'object' ? req.body : {};
    const current = sanitizeDpd(settings.get('dpd'));
    const next = sanitizeDpd({ ...current, ...body, sender: { ...current.sender, ...(body.sender && typeof body.sender === 'object' ? body.sender : {}) } });
    if (body.depot !== undefined && String(body.depot).trim() && !next.depot) return res.status(400).json({ error: 'invalid_setting', field: 'depot', message: 'Het depotnummer bestaat uit 4 cijfers, bijvoorbeeld 0522.' });
    const patch = { dpd: next };
    if (typeof body.password === 'string' && body.password.trim()) patch.dpdPassword = body.password.trim();
    if (body.clearPassword === true) patch.dpdPassword = '';
    try {
      settings.update(patch, req.user.id);
    } catch (error) {
      if (!(error instanceof SettingsError)) throw error;
      return res.status(400).json({ error: 'invalid_setting', field: error.field, message: error.message });
    }
    dpd.forgetToken();
    audit(req, 'instellingen_gewijzigd', { fields: Object.keys(patch).map((key) => (key === 'dpdPassword' ? 'dpdPassword' : 'dpd')) }, undefined, mainTenantId);
    return res.json(dpd.view(mainTenantId));
  });

  app.post('/api/admin/dpd/test', requireJson, testLimiter, async (req, res, next) => {
    try {
      const result = await dpd.check(mainTenantId);
      audit(req, 'dpd_verbinding_getest', { ok: true, test: result.test }, undefined, mainTenantId);
      res.json(result);
    } catch (error) {
      if (!(error instanceof DpdError)) return next(error);
      audit(req, 'dpd_verbinding_getest', { ok: false }, undefined, mainTenantId);
      return res.status(error.status >= 400 && error.status < 500 ? 400 : 502).json({ error: 'dpd_failed', message: error.message });
    }
    return undefined;
  });
}

module.exports = { registerDpdRoutes };
