// Documenten bij een ontvangstbon of inkooporder (tabel purchase_order_documents, migratie 120): de ingelezen orderbevestiging, proforma of factuur.
//
// - Bij het uploaden controleert en herbouwt de server de PDF (inspectSlip: echte PDF, zonder annotaties, acties en metadata, in een werkthread).
//   Hoogstens 8 MB, 40 pagina's en 10 documenten per order.
// - Bewaard wordt de schone PDF, versleuteld met vault.sealBytes (AAD = omgeving + document), dus ook in back-ups.
// - Dezelfde inhoud twee keer bij dezelfde order wordt één keer bewaard.
// @ts-check
const crypto = require('crypto');
const express = require('express');
const { inspectSlip } = require('../webshop/order-slips');

const MAX_DOCUMENT_BYTES = 8 * 1024 * 1024;
const MAX_DOCUMENT_PAGES = 40;
const MAX_PER_ORDER = 10;
const ID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const KINDS = ['orderbevestiging', 'proforma', 'factuur', 'vrachtfactuur', 'offerte', 'pakbon', 'overig'];

/**
 * Een leesbare bestandsnaam voor een PDF (zonder pad, ingekort, altijd op .pdf).
 * @param {string} name De opgegeven naam.
 * @returns {string} De naam.
 */
function cleanName(name) {
  const base = String(name || '').replace(/^.*[\\/]/, '').replace(/[\u0000-\u001f<>"]/g, '').replace(/\.pdf$/i, '').trim().slice(0, 80);
  return `${base || 'Document'}.pdf`;
}

/**
 * Maakt de opslag voor documenten bij inkooporders.
 * @param {object} db De database.
 * @param {{ vault: object }} options vault = de kluis (sealBytes/openBytes).
 * @returns {{ add: Function, seed: Function, list: Function, file: Function }} De functies.
 */
function createOrderDocumentStore(db, { vault }) {
  /**
   * De AAD waaronder een PDF wordt versleuteld.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van het document.
   * @returns {string} De context.
   */
  const aadOf = (tenantId, id) => `${tenantId}:order-pdf:${id}`;

  /**
   * Controleert en bewaart een PDF bij een order.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} orderId Id van de order.
   * @param {Buffer} raw De ontvangen bytes.
   * @param {{ name?: string, kind?: string, by?: string }} [options] Bestandsnaam, soort document en wie het bewaart.
   * @returns {Promise<{ document?: object, error?: string, message?: string, status?: number }>} Het bewaarde document (zonder inhoud), of een fout.
   */
  async function add(tenantId, orderId, raw, { name = '', kind = 'overig', by = '' } = {}) {
    const order = ID_PATTERN.test(String(orderId)) ? db.prepare('SELECT id FROM purchase_orders WHERE tenant_id = ? AND id = ?').get(tenantId, String(orderId)) : null;
    if (!order) return { error: 'not_found', message: 'Inkooporder niet gevonden.', status: 404 };
    const contentHash = crypto.createHash('sha256').update(raw).digest('hex');
    /**
     * Of er nog plek is voor deze PDF bij de order en hij er nog niet staat.
     * @returns {?{ error: string, message: string, status: number }} Een fout, of null als de PDF erbij mag.
     */
    const refusal = () => {
      const count = Number(db.prepare('SELECT COUNT(*) AS n FROM purchase_order_documents WHERE tenant_id = ? AND order_id = ?').get(tenantId, order.id).n);
      if (count >= MAX_PER_ORDER) return { error: 'too_many', message: `Een order heeft hoogstens ${MAX_PER_ORDER} documenten.`, status: 409 };
      if (db.prepare('SELECT id FROM purchase_order_documents WHERE tenant_id = ? AND order_id = ? AND content_hash = ?').get(tenantId, order.id, contentHash)) return { error: 'duplicate', message: 'Dit document staat al bij deze order.', status: 409 };
      return null;
    };
    const early = refusal();
    if (early) return early;
    const checked = await inspectSlip(raw, { maxBytes: MAX_DOCUMENT_BYTES, maxPages: MAX_DOCUMENT_PAGES, label: 'De PDF' });
    if (checked.busy) return { error: 'busy', message: checked.error, status: 429 };
    if (checked.error) return { error: 'invalid_pdf', message: checked.error, status: 400 };
    // Vanaf hier tot de INSERT zit geen await meer: controle en opslag zijn één stap.
    const late = refusal();
    if (late) return late;
    const id = crypto.randomUUID();
    const timestamp = new Date().toISOString();
    const documentKind = KINDS.includes(kind) ? kind : 'overig';
    db.prepare('INSERT INTO purchase_order_documents (id, tenant_id, order_id, name, kind, pages, size, content_hash, data, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
      .run(id, tenantId, order.id, cleanName(name), documentKind, checked.pages, checked.bytes.length, contentHash, vault.sealBytes(checked.bytes, aadOf(tenantId, id)), String(by).slice(0, 120), timestamp);
    return { document: { id, name: cleanName(name), kind: documentKind, pages: checked.pages, size: checked.bytes.length, createdAt: timestamp } };
  }

  /**
   * De documenten van een order (zonder inhoud), oudste eerst.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} orderId Id van de order.
   * @returns {{ id: string, name: string, kind: string, pages: number, size: number, createdBy: string, createdAt: string }[]} De documenten.
   */
  function list(tenantId, orderId) {
    if (!ID_PATTERN.test(String(orderId))) return [];
    return db.prepare('SELECT id, name, kind, pages, size, created_by, created_at FROM purchase_order_documents WHERE tenant_id = ? AND order_id = ? ORDER BY created_at, id').all(tenantId, String(orderId))
      .map((row) => ({ id: row.id, name: row.name, kind: row.kind, pages: Number(row.pages), size: Number(row.size), createdBy: row.created_by, createdAt: row.created_at }));
  }

  /**
   * De inhoud van een document.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} orderId Id van de order.
   * @param {string} documentId Id van het document.
   * @returns {?{ name: string, body: Buffer }} De PDF, of null als hij niet bestaat of niet te lezen is.
   */
  function file(tenantId, orderId, documentId) {
    if (!ID_PATTERN.test(String(documentId)) || !ID_PATTERN.test(String(orderId))) return null;
    const row = db.prepare('SELECT name, data FROM purchase_order_documents WHERE tenant_id = ? AND order_id = ? AND id = ?').get(tenantId, String(orderId), String(documentId));
    if (!row) return null;
    try { return { name: row.name, body: vault.openBytes(row.data, aadOf(tenantId, String(documentId))) }; } catch (error) { return null; }
  }

  /**
   * Bewaart een PDF zonder controle (alleen voor testdata, waar de server de PDF zelf maakt).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} orderId Id van de order.
   * @param {Buffer} bytes De PDF.
   * @param {{ name: string, kind: string, pages: number }} details Bestandsnaam, soort en aantal pagina's.
   * @returns {string} Id van het document.
   */
  function seed(tenantId, orderId, bytes, { name, kind, pages }) {
    const id = crypto.randomUUID();
    db.prepare('INSERT INTO purchase_order_documents (id, tenant_id, order_id, name, kind, pages, size, content_hash, data, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
      .run(id, tenantId, orderId, cleanName(name), KINDS.includes(kind) ? kind : 'overig', pages, bytes.length, crypto.createHash('sha256').update(bytes).digest('hex'), vault.sealBytes(bytes, aadOf(tenantId, id)), 'Testdata', new Date().toISOString());
    return id;
  }

  return { add, seed, list, file };
}

/**
 * Registreert de routes voor documenten bij inkooporders (recht `voorraad`, per omgeving).
 * @param {object} app De Express-app.
 * @param {{ documents: object, requireRight: Function, audit: Function, uploadLimiter?: Function }} ctx documents = createOrderDocumentStore, uploadLimiter = begrenzing van het uploaden.
 * @returns {void}
 */
function registerOrderDocumentRoutes(app, { documents, requireRight, audit, uploadLimiter = (req, res, next) => next() }) {
  const requireStock = requireRight('voorraad');
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het verzoek.
   * @returns {string} Id van de omgeving.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;
  /**
   * Leest de PDF uit het verzoek (type application/pdf, hoogstens 8 MB); bij een fout een JSON-melding.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next Volgende stap als de PDF is gelezen.
   * @returns {void}
   */
  const readPdfBody = (req, res, next) => {
    express.raw({ type: 'application/pdf', limit: MAX_DOCUMENT_BYTES })(req, res, (failure) => {
      if (failure) return res.status(failure.status === 413 ? 413 : 400).json({ error: 'invalid_pdf', message: failure.status === 413 ? 'De PDF is te groot (hoogstens 8 MB).' : 'De PDF kon niet worden gelezen.' });
      next();
    });
  };

  // De bestandsnaam staat URL-gecodeerd in de kop X-Bestandsnaam en de soort in X-Documentsoort; de PDF zelf is de body.
  app.post('/api/purchase-orders/:id/documents', requireStock, uploadLimiter, readPdfBody, async (req, res) => {
    if (!Buffer.isBuffer(req.body) || !req.body.length) return res.status(415).json({ error: 'invalid_pdf', message: 'Stuur een PDF-bestand (application/pdf).' });
    let name = '';
    try { name = decodeURIComponent(String(req.get('X-Bestandsnaam') || '')); } catch (error) { name = ''; }
    const out = await documents.add(tenantOf(req), req.params.id, Buffer.from(req.body), { name, kind: String(req.get('X-Documentsoort') || ''), by: String(req.user.display_name || req.user.displayName || '') });
    if (out.error) {
      if (out.status === 429) res.setHeader('Retry-After', '10');
      return res.status(out.status || 400).json({ error: out.error, message: out.message });
    }
    audit(req, 'inkooporder_document_toegevoegd', { orderId: req.params.id, documentId: out.document.id });
    res.status(201).json(out.document);
  });

  app.get('/api/purchase-orders/:id/documents', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ documents: documents.list(tenantOf(req), req.params.id) });
  });

  app.get('/api/purchase-orders/:id/documents/:documentId', requireStock, (req, res) => {
    const found = documents.file(tenantOf(req), req.params.id, req.params.documentId);
    if (!found) return res.status(404).end();
    res.setHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    res.setHeader('Cache-Control', 'private, no-store');
    res.setHeader('Content-Disposition', `attachment; filename="${found.name.replace(/[^\w.\- ]/g, '_')}"`);
    res.type('application/pdf').send(found.body);
  });
}

module.exports = { createOrderDocumentStore, registerOrderDocumentRoutes, MAX_DOCUMENT_BYTES };
