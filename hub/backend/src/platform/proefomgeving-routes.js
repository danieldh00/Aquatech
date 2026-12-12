// Routes voor de proefomgeving van de nieuwe stack (Beheer > Systeem > Updates): stand opvragen en verversen met een
// verse kopie van productie. Zelfde toegang als de systeemupdate (`canUpdate`); het verversen zelf doet de server
// (platform/proefomgeving.js, ops/servertaken/0003-proef-verversen.sh).
// @ts-check
const { createRateLimiter } = require('../beveiliging/rate-limit');

/**
 * Registreert de routes onder /api/admin/proefomgeving (de map /api/admin eist al het recht beheer).
 * @param {import('express').Express} app De app.
 * @param {object} ctx proefomgeving (createProefomgeving), audit (req, actie, detail, gebruiker, tenant), mainTenantId en canUpdate (req → boolean).
 * @returns {void}
 */
function registerProefomgevingRoutes(app, { proefomgeving, audit, mainTenantId, canUpdate }) {
  const refreshLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 6, keyFn: (req) => `proefomgeving:${req.user ? req.user.id : ''}` });

  app.use('/api/admin/proefomgeving', (req, res, next) => {
    if (!canUpdate(req)) return res.status(403).json({ error: 'forbidden', message: 'Alleen de beheerder van de hoofdorganisatie beheert de proefomgeving.' });
    res.setHeader('Cache-Control', 'no-store');
    next();
  });

  app.get('/api/admin/proefomgeving', (req, res) => res.json(proefomgeving.view()));

  app.post('/api/admin/proefomgeving/verversen', refreshLimiter, (req, res) => {
    const out = proefomgeving.requestRefresh({ userId: req.user.id });
    if (out.error) return res.status(out.status || 409).json({ error: out.error, message: out.message });
    audit(req, 'proefomgeving_verversen', {}, undefined, mainTenantId);
    res.status(202).json(proefomgeving.view());
  });
}

module.exports = { registerProefomgevingRoutes };
