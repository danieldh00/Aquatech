// Route om een leveranciersdocument (PDF of foto) met AI in te lezen en aan artikelen te koppelen.
// Schrijft niets: de gebruiker controleert het resultaat in het inkoopscherm en bewaart zelf.

// @ts-check
const { AnalyzeError } = require('../beregening/plan-analyzer');
const { matchSupplier, matchLines, normalize } = require('./order-matching');

const MAX_BYTES = 8 * 1024 * 1024;
const FILE_PATTERN = /^data:(application\/pdf|image\/jpeg|image\/png|image\/webp);base64,([A-Za-z0-9+/=]+)$/;

/**
 * Controleert op de inhoud (de eerste bytes) of het bestand echt is wat de kop zegt.
 * @param {string} mediaType Het type uit de data-URL.
 * @param {string} base64 De inhoud.
 * @returns {boolean} true als de bytes bij het type passen.
 */
function contentMatches(mediaType, base64) {
  const head = Buffer.from(base64.slice(0, 32), 'base64');
  if (mediaType === 'application/pdf') return head.subarray(0, 5).toString('latin1') === '%PDF-';
  if (mediaType === 'image/png') return head.subarray(0, 4).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47]));
  if (mediaType === 'image/jpeg') return head[0] === 0xff && head[1] === 0xd8;
  return head.subarray(0, 4).toString('latin1') === 'RIFF' && head.subarray(8, 12).toString('latin1') === 'WEBP';
}

/**
 * Hangt `POST /api/purchase-orders/read` en `POST /api/purchase-orders/:id/read-invoice` aan de app.
 * @param {object} app De Express-app.
 * @param {object} ctx De opslag en hulpfuncties: stock, suppliers, purchaseOrders, requireRight, requireJson, audit, settingsFor, aiTenantOf, currentOrderReader, dailyFor, limiter, aiUsage, tenantIdOf.
 * @returns {void}
 */
function registerOrderReadRoute(app, ctx) {
  const { stock, suppliers, purchaseOrders, requireRight, audit, settingsFor, aiTenantOf, currentOrderReader, dailyFor, limiter, aiUsage } = ctx;

  /**
   * Leest het meegestuurde bestand met de AI van de omgeving (controle van bestand, instellingen en dagmaximum) en roept `handle` met de uitkomst aan.
   * @param {object} req Het verzoek (body.file = data-URL).
   * @param {object} res Het antwoord.
   * @param {Function} next Voor onverwachte fouten.
   * @param {{ kind: string, handle: Function }} options kind = 'document' of 'freight'; handle(tenantId, result) geeft het JSON-antwoord.
   * @returns {Promise<void>}
   */
  async function readUpload(req, res, next, { kind, handle }) {
    const tenantId = req.tenantId || req.user.tenant_id;
    const match = FILE_PATTERN.exec(String((req.body && req.body.file) || ''));
    if (!match) return res.status(400).json({ error: 'invalid_file', message: 'Kies een PDF of een foto (JPEG, PNG of WebP).' });
    if (!contentMatches(match[1], match[2])) return res.status(400).json({ error: 'invalid_file', message: 'De inhoud van het bestand past niet bij het type. Kies een echte PDF of foto.' });
    if (Math.floor(match[2].length * 3 / 4) > MAX_BYTES) return res.status(400).json({ error: 'file_too_large', message: 'Het bestand is groter dan 8 MB.' });
    const settings = settingsFor(tenantId);
    if (!settings.get('aiEnabled')) {
      return res.status(409).json({ error: 'disabled', message: 'AI staat uit (Beheer → Integraties → AI-herkenning). Een order maak je dan met de hand.' });
    }
    const reader = currentOrderReader(tenantId);
    if (!reader.available) {
      return res.status(409).json({ error: 'not_configured', message: 'Inlezen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer → Integraties → AI-herkenning.' });
    }
    const daily = dailyFor(tenantId);
    if (daily.count >= settingsFor(aiTenantOf(tenantId)).get('aiDailyLimit')) {
      return res.status(429).json({ error: 'daily_limit', message: 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.' });
    }
    daily.count += 1;
    const started = Date.now();
    /**
     * Legt het verbruik vast in het kostenoverzicht, ook bij een mislukking.
     * @param {{ model?: string, usage?: object, status?: string, detail?: object }} result Model, verbruik, status en details.
     * @returns {void}
     */
    const logUsage = ({ model, usage, status = 'ok', detail = {} }) => {
      try {
        const aiSettings = settingsFor(aiTenantOf(tenantId));
        aiUsage.record({ tenantId, userId: req.user ? req.user.id : null, feature: 'inkoop_inlezen', model: model || reader.model || aiSettings.get('aiModel'),
          status, usage: usage || {}, durationMs: Date.now() - started, eurCentsPerUsd: aiSettings.get('aiEurCentsPerUsd'), detail });
      } catch (error) {
        console.warn(`AI-verbruik niet vastgelegd: ${error.message}`);
      }
    };
    try {
      const result = await reader.read({ mediaType: match[1], data: match[2], kind });
      logUsage({ model: result.model, usage: result.usage, detail: kind === 'freight' ? { type: 'vrachtfactuur' } : { lines: result.lines.length, type: result.documentType } });
      return res.json(handle(tenantId, result));
    } catch (error) {
      if (error instanceof AnalyzeError) {
        if (error.code !== 'not_configured') logUsage({ model: error.model, usage: error.usage, status: error.code });
        return res.status(error.status).json({ error: error.code, message: error.message });
      }
      logUsage({ status: 'error' });
      return next(error);
    }
  }

  /**
   * Koppelt de gelezen regels aan artikelen (leveranciersnummer, code, EAN en oud nummer zijn zeker, de rest een voorstel).
   * @param {string} tenantId Id van de omgeving.
   * @param {object} result Het gelezen document.
   * @param {?string} supplierId Gekozen leverancier, anders volgt hij uit de naam op het document.
   * @returns {{ supplier: object|null, lines: object[] }} De leverancier en de regels met hun koppeling.
   */
  function matchDocument(tenantId, result, supplierId) {
    const supplierList = suppliers.list(tenantId);
    const supplier = supplierId ? supplierList.find((entry) => entry.id === String(supplierId)) || null : matchSupplier(result.supplierName, supplierList);
    const items = stock.list(tenantId).filter((item) => !item.isGroup && !item.archived);
    const skuToItem = new Map();
    if (supplier) for (const link of suppliers.skusOf(tenantId, supplier.id)) skuToItem.set(normalize(link.supplierSku), link.itemId);
    const matches = matchLines(result.lines, items, skuToItem, stock.aliasMap(tenantId));
    return { supplier, lines: result.lines.map((line, index) => ({ ...line, match: matches[index] })) };
  }

  app.post('/api/purchase-orders/read', requireRight('voorraad'), limiter, (req, res, next) => {
    if (req.body && req.body.kind === 'freight') {
      return readUpload(req, res, next, { kind: 'freight', handle: (tenantId, result) => {
        audit(req, 'vrachtfactuur_ingelezen', {});
        return { carrier: result.carrier, invoiceNumber: result.invoiceNumber, invoiceDate: result.invoiceDate, amount: result.amount, notes: result.notes };
      } });
    }
    return readUpload(req, res, next, { kind: 'document', handle: (tenantId, result) => {
      const { supplier, lines } = matchDocument(tenantId, result, req.body.supplierId);
      audit(req, 'inkooporder_ingelezen', { lines: result.lines.length });
      return {
        supplier: supplier ? { id: supplier.id, name: supplier.name } : null, supplierName: result.supplierName,
        documentNumber: result.documentNumber, documentDate: result.documentDate, documentType: result.documentType, freightAmount: result.freightAmount, notes: result.notes,
        lines,
      };
    } });
  });

  // Factuur (of ander document) bij een bestaande ontvangstbon: alleen vergelijken met wat is geboekt, er wordt niets gewijzigd.
  app.post('/api/purchase-orders/:id/read-invoice', requireRight('voorraad'), limiter, (req, res, next) => {
    const tenantId = req.tenantId || req.user.tenant_id;
    const order = purchaseOrders.get(tenantId, req.params.id);
    if (!order) return res.status(404).json({ error: 'not_found', message: 'Inkooporder niet gevonden.' });
    return readUpload(req, res, next, { kind: 'document', handle: (tenant, result) => {
      const { lines } = matchDocument(tenant, result, order.supplierId);
      audit(req, 'inkooporder_factuur_ingelezen', { order: order.number, lines: result.lines.length });
      return { ...purchaseOrders.compareInvoice(order, { ...result, lines }) };
    } });
  });
}

module.exports = { registerOrderReadRoute };
