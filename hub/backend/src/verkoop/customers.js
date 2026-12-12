// Klanten: een lichte klantenlijst (geen CRM) voor beheerders en installateurs. Een klant is een account met een
// rol van het soort klant (dezelfde accounts als in de webshop en het klantportaal), maar mag ook zonder inlog
// bestaan: dan is het gewoon een adresboekregel voor offertes, werkorders en facturen. Lijst met zoeken en
// pagina's, nieuwe klant (adres via PDOK, op verzoek een uitnodiging per mail), en een klantkaart met de
// offertes, werkorders en facturen van die klant.
const { archiveModeOf } = require('../platform/archive-filter');
const { requireVerifiedAddress } = require('../platform/address-lookup');
const { sanitizeBusinessProfile } = require('../webshop/business-profile');
const { createRateLimiter } = require('../beveiliging/rate-limit');
const { clientKey } = require('../beveiliging/auth');
const { normalizeVatNumber, validVatNumber } = require('../webshop/vat');

/** Hoeveel regels een klantkaart per soort (offertes, werkorders, facturen) toont. */
const OVERVIEW_LIMIT = 100;
/** Hoeveel klanten een pagina van de lijst toont. */
const PAGE_SIZE = 50;
const EMAIL = /^[^\s@<>()",;:]+@[^\s@<>()",;:]+\.[^\s@<>()",;:]+$/;
const PHONE = /^\+?[0-9 ()./-]{6,25}$/;

/**
 * Controleert en normaliseert de contactgegevens uit een verzoek. Alleen velden die zijn meegegeven komen terug.
 * @param {{ email?: *, phone?: *, address?: * }} input De ingevulde velden.
 * @returns {{ contact?: object, error?: string, field?: string }} De gesaneerde velden of een foutmelding met het veld.
 */
function sanitizeContact(input = {}) {
  const contact = {};
  if (input.email !== undefined) {
    const email = String(input.email ?? '').trim().toLowerCase();
    if (email && (email.length > 200 || !EMAIL.test(email))) return { error: 'Vul een geldig e-mailadres in.', field: 'email' };
    contact.email = email;
  }
  if (input.phone !== undefined) {
    const phone = String(input.phone ?? '').replace(/\s+/g, ' ').trim();
    if (phone && !PHONE.test(phone)) return { error: 'Vul een geldig telefoonnummer in (cijfers, spaties, +, - en haakjes).', field: 'phone' };
    contact.phone = phone;
  }
  if (input.address !== undefined) contact.address = String(input.address ?? '').replace(/\r/g, '').trim().slice(0, 400);
  return { contact };
}

/**
 * Maakt de opslag voor de klantkaart: wat er bij een klant hoort aan offertes, werkorders en facturen.
 * @param {object} db De database.
 * @returns {{ overview: Function }} De functies.
 */
function createCustomerStore(db) {
  /**
   * Bereidt een SQL-opdracht voor.
   * @param {string} sql De opdracht.
   * @returns {object} Het voorbereide statement.
   */
  const prepare = (sql) => db.prepare(sql);

  /**
   * De offertes, werkorders en facturen van een klant in een omgeving, elk hoogstens OVERVIEW_LIMIT regels (nieuwste eerst).
   * @param {string} tenantId De omgeving waarin de documenten staan.
   * @param {string} customerId Id van de klant.
   * @param {{ quotes: boolean, workOrders: boolean, invoices: boolean }} wanted Welke soorten de aanvrager mag zien.
   * @returns {{ quotes: object[]|null, workOrders: object[]|null, invoices: object[]|null }} De regels; null voor een soort die niet gevraagd is.
   */
  function overview(tenantId, customerId, wanted) {
    const quotes = wanted.quotes
      ? prepare(`SELECT id, number, status, title, total_incl, created_at FROM quotes
          WHERE tenant_id = ? AND customer_id = ? AND deleted_at IS NULL ORDER BY created_at DESC, id LIMIT ${OVERVIEW_LIMIT}`)
        .all(tenantId, customerId).map((row) => ({ id: row.id, number: row.number, status: row.status, title: row.title, total: Number(row.total_incl) || 0, createdAt: row.created_at }))
      : null;
    const workOrders = wanted.workOrders
      ? prepare(`SELECT w.id, w.number, w.status, w.title, w.planned_date FROM work_orders w
          WHERE w.tenant_id = ? AND w.deleted_at IS NULL AND (
            w.customer_id = ?
            OR w.quote_id IN (SELECT q.id FROM quotes q WHERE q.tenant_id = w.tenant_id AND q.customer_id = ? AND q.deleted_at IS NULL)
            OR EXISTS (SELECT 1 FROM service_requests sr WHERE sr.tenant_id = w.tenant_id AND sr.work_order_id = w.id AND sr.customer_id = ?))
          ORDER BY w.updated_at DESC, w.id LIMIT ${OVERVIEW_LIMIT}`)
        .all(tenantId, customerId, customerId, customerId).map((row) => ({ id: row.id, number: row.number, status: row.status, title: row.title, plannedDate: row.planned_date || null }))
      : null;
    const invoices = wanted.invoices
      ? prepare(`SELECT id, number, status, kind, total, invoice_date, due_date FROM invoices
          WHERE tenant_id = ? AND customer_id = ? ORDER BY invoice_date DESC, id LIMIT ${OVERVIEW_LIMIT}`)
        .all(tenantId, customerId).map((row) => ({ id: row.id, number: row.number || '', status: row.status, kind: row.kind, total: Number(row.total) || 0, invoiceDate: row.invoice_date, dueDate: row.due_date }))
      : null;
    return { quotes, workOrders, invoices };
  }

  return { overview };
}

/**
 * Registreert de routes van de klantenlijst.
 * @param {object} app De Express-app.
 * @param {object} ctx { store, customers (createCustomerStore), requireRight, requireJson, audit, addressGuard, checkVat(req, vatNumber) (async, VIES), vatChecks (verkoop/vat-checks.js: opzoeken en de uitslag bewaren), tenantsOf(req) (de omgevingen met klanten), defaultPaymentDays(req) (standaard betaaltermijn in dagen), inviteReady(), invite(user) (async, stuurt de uitnodigingsmail) en can(user, recht) }.
 * @returns {void}
 */
function registerCustomerRoutes(app, ctx) {
  const { store, customers, requireRight, requireJson, audit, addressGuard, tenantsOf } = ctx;
  const requireCustomers = requireRight('klanten');
  // Importeren uit Excel (V-05); vóór de routes met :id registreren, zodat /import niet als id geldt.
  require('./customer-import').registerCustomerImportRoutes(app, ctx);
  /**
   * Antwoordt 404 voor een onbekende klant.
   * @param {object} res Het antwoord.
   * @returns {object} Het verstuurde antwoord.
   */
  const unknown = (res) => res.status(404).json({ error: 'not_found', message: 'Klant niet gevonden.' });
  /**
   * Antwoordt 400 met de melding en het veld.
   * @param {object} res Het antwoord.
   * @param {{ error: string, field?: string }} out De fout.
   * @returns {object} Het verstuurde antwoord.
   */
  const invalid = (res, out) => res.status(400).json({ error: 'invalid_customer', message: out.error, field: out.field || null });

  /**
   * Of de aanvrager de klantgroep en groothandelsinstellingen mag wijzigen (prijzen!): alleen beheerders.
   * @param {object} req Het verzoek.
   * @returns {boolean} true als het mag.
   */
  const mayPrice = (req) => ctx.can(req.user, 'beheer');

  const invitesPerUser = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 30, keyFn: (req) => `uitnodiging:${req.user?.id || clientKey(req)}` });
  const invitesPerVisitor = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 60, keyFn: (req) => `uitnodiging-ip:${clientKey(req)}` });

  /**
   * Begrenst het versturen van uitnodigingsmails per medewerker en per bezoeker, zodat het bedrijfsadres niet als mailmotor te gebruiken is.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next De volgende stap.
   * @returns {void}
   */
  const limitInvites = (req, res, next) => invitesPerUser(req, res, () => invitesPerVisitor(req, res, next));

  /**
   * Zoals limitInvites, maar bij het aanmaken van een klant alleen als er ook een uitnodiging wordt gevraagd.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next De volgende stap.
   * @returns {void}
   */
  const limitInvitesIfAsked = (req, res, next) => (req.body?.invite ? limitInvites(req, res, next) : next());

  /**
   * Stuurt de uitnodigingsmail aan een klant en vertaalt de uitkomst naar een korte melding.
   * @param {object} user De klant.
   * @returns {Promise<{ sent: boolean, problem: string }>} Of de mail is verstuurd, en zo niet waarom.
   */
  async function sendInvite(user) {
    if (!user.email) return { sent: false, problem: 'Vul eerst een e-mailadres in.' };
    if (user.hasLogin) return { sent: false, problem: 'Deze klant kan al inloggen; een nieuw wachtwoord kiest de klant zelf via Wachtwoord vergeten.' };
    const ready = ctx.inviteReady(user);
    if (ready) return { sent: false, problem: ready };
    try {
      return await ctx.invite(user) ? { sent: true, problem: '' } : { sent: false, problem: 'De uitnodiging kon niet worden verstuurd (te veel pogingen dit uur of een ongeldig adres).' };
    } catch (error) {
      console.warn(`Uitnodiging niet verstuurd: ${error.message}`);
      return { sent: false, problem: 'De mailserver gaf een fout; probeer het later opnieuw.' };
    }
  }

  /**
   * Controleert het btw-nummer van een klant bij VIES en bewaart de uitslag; een storing bij VIES of een fout houdt het opslaan van de klant nooit tegen.
   * @param {string} tenantId De omgeving van de klant.
   * @param {string} userId Id van de klant.
   * @param {string} vatNumber Het btw-nummer van de klant.
   * @returns {Promise<void>}
   */
  async function recordVat(tenantId, userId, vatNumber) {
    if (!ctx.vatChecks) return;
    try {
      await ctx.vatChecks.record('users', tenantId, userId, vatNumber);
    } catch (error) {
      console.warn(`Btw-controle bewaren mislukt: ${error.message}`);
    }
  }

  const viesPerUser = createRateLimiter({ windowMs: 60 * 1000, max: 20, keyFn: (req) => `vies-klant:${req.user.tenant_id}|${req.user.id}` });

  /**
   * Het btw-nummer waarmee het verzoek een klant buiten Nederland aanduidt: dat uit het verzoek, anders (bij wijzigen) dat van de klant.
   * @param {object} req Het verzoek.
   * @returns {string} Het genormaliseerde nummer, of '' als het geen geldig nummer van een ander land is.
   */
  function foreignVatOf(req) {
    const body = req.body || {};
    const stored = req.params.id ? (store.getCustomer(tenantsOf(req), req.params.id) || {}).vatNumber : '';
    const number = normalizeVatNumber(body.vatNumber !== undefined ? body.vatNumber : stored);
    return validVatNumber(number) && !number.startsWith('NL') ? number : '';
  }

  /**
   * Middleware: controleert bij een vrij getypt adres het btw-nummer van de klant bij VIES (max. 20 nieuwe vragen per minuut per gebruiker).
   * Zet req.foreignVatChecked alleen als VIES het nummer van een ander EU-land geldig noemt; onbereikbaar of ongeldig laat de PDOK-controle gelden.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next De volgende stap.
   * @returns {void}
   */
  function checkForeignVat(req, res, next) {
    const address = req.body && req.body.address;
    const number = typeof address === 'string' && address.trim() && ctx.checkVat ? foreignVatOf(req) : '';
    if (!number) return next();
    viesPerUser(req, res, async () => {
      try {
        req.foreignVatChecked = (await ctx.checkVat(req, number)).status === 'geldig';
        next();
      } catch (error) {
        next(error);
      }
    });
  }

  /**
   * Het adres dat bij PDOK moet kloppen: bij een klant met een door VIES geldig bevonden btw-nummer uit een ander EU-land is het adres vrij te typen, tenzij het een Nederlandse postcode bevat.
   * @param {object} req Het verzoek (met req.foreignVatChecked).
   * @returns {string|undefined} Het adres om te controleren.
   */
  function addressToVerify(req) {
    const address = req.body && req.body.address;
    if (req.foreignVatChecked && !/\b\d{4}\s?[A-Za-z]{2}\b/.test(String(address || ''))) return undefined;
    return address;
  }

  app.get('/api/customers', requireCustomers, async (req, res) => {
    const limit = Math.min(200, Math.max(1, Number.parseInt(req.query.limit, 10) || PAGE_SIZE));
    const offset = Math.max(0, Number.parseInt(req.query.offset, 10) || 0);
    res.json({ ...(await store.listCustomerPageAsync(tenantsOf(req), { search: String(req.query.q || '').slice(0, 100), group: String(req.query.group || ''), archive: archiveModeOf(req.query.archief), limit, offset })), limit, offset });
  });

  const bulkLimiter = createRateLimiter({ windowMs: 15 * 60 * 1000, max: 60, keyFn: (req) => `klanten-bulk:${req.user ? req.user.id : ''}` });
  const BULK_ACTIONS = ['archiveren', 'terughalen', 'verwijderen'];
  const BULK_MAX = 100;
  const LOGIN_REASON = 'Heeft een actieve inlog: schakel het account eerst uit in Beheer > Gebruikers.';

  /**
   * Bulkactie op een selectie klanten uit het overzicht: archiveren, terughalen uit het archief of definitief verwijderen. Verwijderen kan alleen voor klanten
   * zonder inlog (of uitgeschakeld) en zonder offertes, werkorders, facturen, bestellingen, plannen of meldingen (bewaarplicht); de rest blijft staan met een reden
   * per klant en archiveren is dan het alternatief. Verwijderen vraagt een beheerder en het wachtwoord opnieuw.
   */
  app.post('/api/customers/bulk', requireJson, requireCustomers, bulkLimiter, async (req, res) => {
    const body = req.body || {};
    const action = BULK_ACTIONS.find((candidate) => candidate === body.action);
    const ids = Array.isArray(body.ids) ? [...new Set(body.ids.map(String))] : [];
    if (!action || !ids.length || ids.length > BULK_MAX) return res.status(400).json({ error: 'invalid_request', message: `Kies een actie en één tot ${BULK_MAX} klanten.` });
    if (action === 'verwijderen') {
      if (!mayPrice(req)) return res.status(403).json({ error: 'forbidden', message: 'Alleen een beheerder verwijdert klanten.' });
      if (!(await ctx.confirmIdentity(req, res))) return undefined;
    }
    const blocked = [];
    const byTenant = new Map();
    for (const id of ids) {
      const customer = store.getCustomer(tenantsOf(req), id);
      if (!customer) { blocked.push({ id, name: '', reason: 'Klant niet gevonden.' }); continue; }
      if (action !== 'terughalen' && customer.hasLogin && !customer.disabled) { blocked.push({ id, name: customer.displayName, reason: LOGIN_REASON }); continue; }
      if (!byTenant.has(customer.tenantId)) byTenant.set(customer.tenantId, []);
      byTenant.get(customer.tenantId).push(customer);
    }
    let done = 0;
    for (const [tenantId, list] of byTenant) {
      const tenantIds = list.map((customer) => customer.id);
      if (action === 'archiveren') done += ctx.archive.archive(tenantId, 'klanten', tenantIds).changed;
      else if (action === 'terughalen') done += ctx.archive.restore(tenantId, 'klanten', tenantIds);
      else {
        const out = ctx.archive.removeSelected(tenantId, 'klanten', tenantIds);
        done += out.deleted;
        const names = new Map(list.map((customer) => [String(customer.id), customer.displayName]));
        for (const item of out.blocked) blocked.push({ id: item.id, name: names.get(String(item.id)) || '', reason: item.reason, canArchive: true });
      }
    }
    audit(req, { archiveren: 'klanten_gearchiveerd', terughalen: 'klanten_teruggehaald', verwijderen: 'klanten_verwijderd' }[action], { aantal: done, geblokkeerd: blocked.length });
    res.json({ action, done, blocked });
  });

  app.post('/api/customers', requireJson, requireCustomers, limitInvitesIfAsked, checkForeignVat, requireVerifiedAddress(addressGuard, addressToVerify), async (req, res) => {
    const body = req.body || {};
    const contact = sanitizeContact({ email: body.email, phone: body.phone, address: body.address });
    if (contact.error) return invalid(res, contact);
    let business = null;
    // Zakelijke prijzen (excl. btw) worden niet door een installateur toegekend, net als bij het wijzigen.
    if (body.customerGroup === 'zakelijk' && !mayPrice(req)) return res.status(403).json({ error: 'forbidden', message: 'Alleen een beheerder maakt een zakelijke klant.' });
    if (body.customerGroup === 'zakelijk') {
      const checked = sanitizeBusinessProfile(body, { kvkRequired: false });
      if (checked.error) return invalid(res, checked);
      business = checked.profile;
    } else if (body.customerGroup !== undefined && body.customerGroup !== '') {
      return invalid(res, { error: 'Onbekende klantgroep.', field: 'customerGroup' });
    }
    if (body.invite && !mayPrice(req)) return res.status(403).json({ error: 'forbidden', message: 'Alleen een beheerder stuurt een uitnodiging.' });
    const tenantId = req.tenantId;
    const out = store.createCustomer(tenantId, { displayName: body.displayName, ...contact.contact, business, paymentDays: body.paymentDays, documentLanguage: body.documentLanguage });
    if (out.error) return invalid(res, { error: out.error, field: out.field || 'displayName' });
    audit(req, 'klant_aangemaakt', { userId: out.user.id, zakelijk: Boolean(business), uitgenodigd: Boolean(body.invite), betaaltermijn: out.user.paymentDays, documenttaal: out.user.documentLanguage }, undefined, tenantId);
    if (business && business.vatNumber) await recordVat(tenantId, out.user.id, business.vatNumber);
    const created = store.getCustomer([tenantId], out.user.id);
    const invite = body.invite ? await sendInvite(created) : null;
    if (invite && invite.sent) audit(req, 'klant_uitgenodigd', { userId: created.id }, undefined, tenantId);
    res.status(201).json({ customer: created, invite });
  });

  /**
   * Zoekt een btw-nummer op bij VIES voor het klantformulier: geeft de uitkomst en de bedrijfsnaam die VIES kent, zodat het formulier een leeg veld kan vullen.
   * Schrijft niets; alleen met recht klanten, max. 20 nieuwe vragen per minuut per gebruiker.
   */
  app.get('/api/customers/vat-lookup', requireCustomers, (req, res, next) => {
    const number = normalizeVatNumber(String(req.query.vatNumber || ''));
    if (!validVatNumber(number)) return invalid(res, { error: 'Dit is geen geldig btw-nummer.', field: 'vatNumber' });
    if (!ctx.vatChecks) return res.status(404).json({ error: 'not_found', message: 'Niet beschikbaar.' });
    return viesPerUser(req, res, async () => {
      try {
        const found = await ctx.vatChecks.lookup(req.tenantId, number);
        res.set('Cache-Control', 'no-store').json(found);
      } catch (error) {
        next(error);
      }
    });
  });

  app.get('/api/customers/:id', requireCustomers, (req, res) => {
    const customer = store.getCustomer(tenantsOf(req), req.params.id);
    if (!customer) return unknown(res);
    const documents = customers.overview(req.tenantId, customer.id, {
      quotes: ctx.can(req.user, 'offertes'), workOrders: ctx.can(req.user, 'werkorders'), invoices: ctx.can(req.user, 'facturen'),
    });
    res.json({
      customer, ...documents, defaultPaymentDays: ctx.defaultPaymentDays(req), dossierKey: `a-${customer.id}`, mayPrice: mayPrice(req), mayDossier: ctx.can(req.user, 'werkorders'),
      inviteProblem: !mayPrice(req) ? 'Alleen een beheerder stuurt een uitnodiging.' : customer.email ? (customer.hasLogin ? 'Deze klant kan al inloggen.' : ctx.inviteReady(customer)) : 'Vul eerst een e-mailadres in.',
    });
  });

  app.patch('/api/customers/:id', requireJson, requireCustomers, checkForeignVat, requireVerifiedAddress(addressGuard, addressToVerify,
    (req) => () => (store.getCustomer(tenantsOf(req), req.params.id) || {}).address), async (req, res) => {
    const body = req.body || {};
    const customer = store.getCustomer(tenantsOf(req), req.params.id);
    if (!customer) return unknown(res);
    const input = {};
    if (body.displayName !== undefined) {
      const name = String(body.displayName ?? '').replace(/\s+/g, ' ').trim();
      if (!name) return invalid(res, { error: 'Vul de naam van de klant in.', field: 'displayName' });
      if (name.length > 80) return invalid(res, { error: 'Naam is te lang.', field: 'displayName' });
      input.displayName = name;
    }
    const contact = sanitizeContact({ email: body.email, phone: body.phone, address: body.address });
    if (contact.error) return invalid(res, contact);
    // Een adres van een klant met inlog is ook de weg naar het wachtwoord: alleen een beheerder wijzigt dat.
    if (customer.hasLogin && contact.contact.email !== undefined && contact.contact.email !== customer.email && !mayPrice(req)) {
      return res.status(403).json({ error: 'forbidden', message: 'Alleen een beheerder wijzigt het e-mailadres van een klant die kan inloggen.' });
    }
    if (contact.contact.email && store.accountIdsByEmail(customer.tenantId, contact.contact.email).some((otherId) => otherId !== customer.id)) {
      return invalid(res, { error: 'Er is al een account met dit e-mailadres.', field: 'email' });
    }
    if (Object.keys(contact.contact).length) input.contact = contact.contact;
    if (['companyName', 'kvkNumber', 'vatNumber'].some((field) => body[field] !== undefined)) {
      const checked = sanitizeBusinessProfile({ companyName: customer.companyName, kvkNumber: customer.kvkNumber, vatNumber: customer.vatNumber, ...body }, { kvkRequired: false });
      if (checked.error) return invalid(res, checked);
      input.business = checked.profile;
    }
    if (body.paymentDays !== undefined) input.paymentDays = body.paymentDays;
    if (body.documentLanguage !== undefined) input.documentLanguage = body.documentLanguage;
    if (body.remindersOff !== undefined) input.remindersOff = body.remindersOff === true;
    // Prijsgevoelige instellingen (zakelijke prijzen excl. btw, groothandel) zijn voor beheerders.
    const pricing = ['customerGroup', 'wholesale', 'wholesaleDiscount'].filter((field) => body[field] !== undefined);
    if (pricing.length && !mayPrice(req)) return res.status(403).json({ error: 'forbidden', message: 'Alleen een beheerder wijzigt de klantgroep en de groothandelsinstellingen.' });
    for (const field of pricing) input[field] = body[field];
    if (!Object.keys(input).length) return res.json({ customer });
    const out = await store.updateAccount(customer.tenantId, customer.id, input);
    if (out.error) return res.status(out.status || 400).json({ error: 'invalid_customer', message: out.error });
    audit(req, 'klant_gewijzigd', { userId: customer.id, fields: Object.keys(input).map((field) => (field === 'contact' ? Object.keys(input.contact).join(',') : field)),
      ...(input.customerGroup !== undefined ? { klantgroep: input.customerGroup || 'particulier' } : {}),
      ...(input.wholesale !== undefined ? { groothandel: Boolean(input.wholesale) } : {}),
      ...(input.paymentDays !== undefined ? { betaaltermijn: input.paymentDays } : {}),
      ...(input.documentLanguage !== undefined ? { documenttaal: input.documentLanguage } : {}),
      ...(input.remindersOff !== undefined ? { betalingsherinneringen_uit: input.remindersOff } : {}),
      ...(input.wholesaleDiscount !== undefined ? { groothandelskorting: input.wholesaleDiscount } : {}) }, undefined, customer.tenantId);
    if (input.business && input.business.vatNumber !== customer.vatNumber) await recordVat(customer.tenantId, customer.id, input.business.vatNumber);
    res.json({ customer: store.getCustomer([customer.tenantId], customer.id) });
  });

  /**
   * Controleert het opgeslagen btw-nummer van een klant opnieuw bij VIES en bewaart de uitslag (geldig, ongeldig of onbereikbaar + datum).
   * Alleen met recht klanten, max. 20 vragen per minuut per gebruiker.
   */
  app.post('/api/customers/:id/vat-check', requireCustomers, (req, res, next) => {
    const customer = store.getCustomer(tenantsOf(req), req.params.id);
    if (!customer) return unknown(res);
    if (!ctx.vatChecks || !customer.vatNumber) return invalid(res, { error: 'Deze klant heeft geen btw-nummer om te controleren.', field: 'vatNumber' });
    return viesPerUser(req, res, async () => {
      try {
        await recordVat(customer.tenantId, customer.id, customer.vatNumber);
        res.set('Cache-Control', 'no-store').json({ customer: store.getCustomer([customer.tenantId], customer.id) });
      } catch (error) {
        next(error);
      }
    });
  });

  app.post('/api/customers/:id/invite', requireJson, requireCustomers, limitInvites, async (req, res) => {
    const customer = store.getCustomer(tenantsOf(req), req.params.id);
    if (!customer) return unknown(res);
    if (!mayPrice(req)) return res.status(403).json({ error: 'forbidden', message: 'Alleen een beheerder stuurt een uitnodiging.' });
    if (customer.disabled) return res.status(409).json({ error: 'disabled', message: 'Dit account is uitgeschakeld.' });
    const invite = await sendInvite(customer);
    if (!invite.sent) return res.status(409).json({ error: 'invite_failed', message: invite.problem });
    audit(req, 'klant_uitgenodigd', { userId: customer.id }, undefined, customer.tenantId);
    res.json({ ok: true });
  });
}

module.exports = { registerCustomerRoutes, createCustomerStore, sanitizeContact };
