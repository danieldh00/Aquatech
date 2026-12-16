// Nagebootste webshop-API van de nieuwe stack (ADR 0045-0048, 0060) voor de tests van de shop op de API (ADR 0061):
// catalogus (met levermethoden en levertijd, ADR 0093), prijzen, bestellingen (met dropshipping en pakbon), betalen en shopaccounts, alles in het geheugen. Geeft een fetch-functie voor
// createApp({ shopApiFetch }) en legt elke aanroep vast (methode, pad, koppen, body), zodat tests de koppen kunnen controleren.
const crypto = require('crypto');

/** De shopsleutel van de tests. */
const SHOP_KEY = `shp_${'a'.repeat(40)}`;
/** Het adres van de nagebootste API. */
const SHOP_API_URL = 'http://shop-api.test/api/';
/** Een artikel-id en de hash van zijn foto. */
const ARTICLE_ID = '11111111-1111-4111-8111-111111111111';
const IMAGE_HASH = 'abcdef0123456789abcdef0123456789';
/** Id van een geüploade afbeelding van de webshop-inhoud in de nagebootste API. */
const CONTENT_IMAGE_ID = '33333333-3333-4333-8333-333333333333';
/** Een PDF bij het artikel. */
const DOCUMENT_ID = '22222222-2222-4222-8222-222222222222';

/**
 * Een bedrag incl. 21% btw in centen.
 * @param {number} exclCents Bedrag excl. btw in centen.
 * @returns {number} Bedrag incl. btw in centen.
 */
const withVat = (exclCents) => Math.round(exclCents * 1.21);

/**
 * Maakt de nagebootste API.
 * @param {{ online?: boolean }} [options] online = online betalen werkt in de API.
 * @returns {{ fetchImpl: Function, calls: object[], orders: Map<string, object>, accounts: Map<string, object>, verifications: object[], resets: object[], state: object, slips: Map<string, object> }} De API (state: online, priceCents, customerGroup, deliveryRules, leadDays, supplierLeadDays, expectedOn en testschakelaars).
 */
function createShopApiFake({ online = true } = {}) {
  const calls = [];
  const orders = new Map();
  /** Bestellingen per Idempotency-Key (ADR 0090). */
  const byKey = new Map();
  const accounts = new Map();
  const sessions = new Map();
  const verifications = [];
  const resets = [];
  const state = { online, priceCents: 1000, pendingWithSession: false, timeoutAfterPlace: false, vies: 'geldig', customerGroup: '', packagings: [], deliveryRules: [], leadDays: null, supplierLeadDays: null, expectedOn: null };
  /** Geüploade pakbonnen per bestelling (ADR 0093). */
  const slips = new Map();
  /** Offerteaanvragen vanuit de winkelwagen (ADR 0094). */
  const quoteRequests = [];
  let orderCounter = 0;

  /**
   * Het artikel in de catalogus.
   * @returns {object} Het artikel zoals CatalogueFeed het geeft.
   */
  const article = () => ({
    id: ARTICLE_ID, code: 'SPR.1', name: 'Sproeier Pro', unit: 'st', group_id: null, sub_values: {}, vat_rate: 21, category_id: null, aliases: [],
    stock: { managed: true, available: 50 }, image: IMAGE_HASH, description: 'Een sproeier.', specifications: [], ean: '',
    price: { excl_cents: state.priceCents, incl_cents: withVat(state.priceCents), regular_incl_cents: null },
    business: { excl_cents: state.priceCents, incl_cents: withVat(state.priceCents), list_excl_cents: state.priceCents, category_discount_bp: 0 },
    wholesale: { pack_size: 5, minimum: 5, tiers: [{ min_qty: 20, discount_bp: 1500 }] },
    packagings: state.packagings, documents: [{ id: DOCUMENT_ID, name: 'Handleiding.pdf', size_bytes: 9 }],
    delivery: { rules: state.deliveryRules, lead_days: state.leadDays, supplier_lead_days: state.supplierLeadDays, expected_on: state.expectedOn },
  });

  /**
   * Een JSON-antwoord.
   * @param {number} status De status.
   * @param {object} body De body.
   * @param {object} [headers] Extra koppen.
   * @returns {Response} Het antwoord.
   */
  const json = (status, body, headers = {}) => new Response(JSON.stringify(body), { status, headers: { 'content-type': 'application/json', ...headers } });

  /**
   * Het opgeslagen account bij een klant-id, of null.
   * @param {?string} customerId Het klant-id.
   * @returns {?object} Het account.
   */
  const accountOfCustomer = (customerId) => [...accounts.values()].find((account) => account.customerId === customerId) || null;

  /**
   * Prijst regels zoals POST shop/prices: een zakelijke klant krijgt prijzen excl. btw, een groothandelsklant zijn vaste korting.
   * @param {{ code: string, qty: number }[]} lines De regels.
   * @param {?string} [customerId] De klant.
   * @returns {object} Het antwoord.
   */
  const priceLines = (lines, customerId = null) => {
    const buyer = accountOfCustomer(customerId);
    const business = Boolean(buyer && buyer.group === 'zakelijk');
    const discountBp = business && buyer.wholesale ? Number(buyer.wholesaleDiscountBp) || 0 : 0;
    const unitExcl = Math.round(state.priceCents * (1 - discountBp / 10000));
    const priced = [];
    const missing = [];
    for (const line of lines) {
      if (String(line.code).toUpperCase() !== 'SPR.1') { missing.push(line.code); continue; }
      const qty = Number(line.qty);
      priced.push({ article_id: ARTICLE_ID, code: 'SPR.1', name: 'Sproeier Pro', unit: 'st', qty, available: 50, vat_rate: 21, unit_excl_cents: unitExcl, unit_incl_cents: withVat(unitExcl),
        line_excl_cents: unitExcl * qty, line_incl_cents: withVat(unitExcl) * qty, enough: qty <= 50, weight_grams: 400, delivery_rules: state.deliveryRules,
        ...(discountBp ? { list_excl_cents: state.priceCents, discount_bp: discountBp, discount_source: 'klant', wholesale: { pack_size: 5, minimum: 5, problem: qty % 5 ? 'Alleen per 5' : null } } : {}) });
    }
    const excl = priced.reduce((sum, line) => sum + line.line_excl_cents, 0);
    const incl = priced.reduce((sum, line) => sum + line.line_incl_cents, 0);
    const ok = priced.length > 0 && priced.every((line) => line.enough && !(line.wholesale && line.wholesale.problem));
    // Offerte aanvragen (ADR 0094): zakelijk, alles bestelbaar en vanaf 500 euro excl. btw.
    const quoteRequest = business && ok && !missing.length && excl >= 50000;
    return { lines: priced, missing, ok, quote_request: quoteRequest, wholesale: discountBp > 0, totals: { incl_cents: incl, excl_cents: excl, prices_excl: business || state.customerGroup === 'zakelijk', by_rate: [{ rate: 21, excl_cents: excl, vat_cents: incl - excl, incl_cents: incl }] } };
  };

  /**
   * Het account bij een sessiekop, of null.
   * @param {Headers} headers De koppen.
   * @returns {?object} Het account.
   */
  const accountOf = (headers) => {
    const email = sessions.get(headers.get('x-shop-session') || '');
    return email ? accounts.get(email) : null;
  };

  /**
   * Een account zoals AccountData het geeft.
   * @param {object} account Het opgeslagen account.
   * @returns {object} Het account.
   */
  const accountData = (account) => ({
    id: account.id, name: account.name, email: account.email, email_verified: true, staff: false,
    customer: {
      id: account.customerId, group: account.group || state.customerGroup || 'particulier', company_name: account.companyName || '', business_requested: Boolean(account.businessRequested),
      wholesale: Boolean(account.wholesale), wholesale_discount_bp: Number(account.wholesaleDiscountBp) || 0, vat_number: account.group === 'zakelijk' ? account.vatNumber || null : null,
    },
  });

  /**
   * Een nieuwe sessie voor een account.
   * @param {object} account Het account.
   * @returns {string} De sessie.
   */
  const newSession = (account) => {
    const session = `sps_${crypto.randomBytes(24).toString('hex')}`;
    sessions.set(session, account.email);
    return session;
  };

  /**
   * Wat er van een bestelling terug kan: alles van een verzonden bestelling min wat al in een retour zit (behalve ingetrokken).
   * @param {object} order De bestelling.
   * @returns {object} Zoals Returns::eligibility.
   */
  const eligibilityOf = (order) => {
    if (!order.shipped) return { shipped: false, open: false, until: null, lines: [] };
    const used = new Map();
    for (const record of order.returns) if (record.status !== 'ingetrokken') for (const line of record.lines) used.set(line.line_id, (used.get(line.line_id) || 0) + line.requested_qty);
    const lines = order.lines.map((line) => ({ line_id: line.id, code: line.code, name: line.name, unit: line.unit, returnable: line.qty - (used.get(line.id) || 0) })).filter((line) => line.returnable > 0);
    return { shipped: true, open: true, until: new Date(Date.now() + 14 * 86400000).toISOString(), lines };
  };

  /**
   * Handelt één aanroep af.
   * @param {string} url Het adres.
   * @param {{ method?: string, headers?: object, body?: string }} [init] Methode, koppen en body.
   * @returns {Promise<Response>} Het antwoord.
   */
  async function fetchImpl(url, init = {}) {
    const method = init.method || 'GET';
    const headers = new Headers(init.headers || {});
    // Een pakbon gaat als PDF mee (PUT …/packing-slip), de rest als JSON.
    const binary = Buffer.isBuffer(init.body) || init.body instanceof Uint8Array;
    const body = init.body && !binary ? JSON.parse(String(init.body)) : null;
    const parsed = new URL(url);
    const path = parsed.pathname.replace(/^\/api\//, '');
    calls.push({ method, path, query: parsed.search, headers, body, bytes: binary ? Buffer.from(init.body) : null });
    if (headers.get('authorization') !== `Bearer ${SHOP_KEY}`) return json(401, { code: 'shop_key_invalid' });

    if (method === 'GET' && path === 'shop/catalogue') return json(200, { categories: [], groups: [], articles: [article()], payments: { online: state.online }, ...(state.shipping ? { shipping: state.shipping } : {}), ...(state.seo ? { seo: state.seo } : {}) });
    // Medewerker ingelogd in de app: de cookie 'app-sessie=medewerker' (de shop stuurt de cookies van de app mee).
    if (method === 'GET' && path === 'shop/staff') return json(200, { staff: /(?:^|; )app-sessie=medewerker(?:;|$)/.test(headers.get('cookie') || '') });
    if (method === 'POST' && path === 'shop/prices') return json(200, priceLines(body.lines || [], body.customer_id));
    if (method === 'GET' && path === 'shop/content') return json(200, state.content || { site: null, menu: null, pages: [] });
    if (method === 'GET' && path === `shop/content/images/${CONTENT_IMAGE_ID}`) return new Response(Buffer.from('webp-bytes'), { status: 200, headers: { 'content-type': 'image/webp' } });
    if (method === 'GET' && path === `shop/articles/${ARTICLE_ID}/image`) return new Response(Buffer.from('png-bytes'), { status: 200, headers: { 'content-type': 'image/png', etag: `"${IMAGE_HASH}"` } });
    if (method === 'GET' && path === `shop/articles/${ARTICLE_ID}/documents/${DOCUMENT_ID}`) return new Response(Buffer.from('%PDF-1.4 x'), { status: 200, headers: { 'content-type': 'application/pdf', 'content-disposition': 'attachment; filename="Handleiding.pdf"' } });

    if (method === 'POST' && path === 'shop/account/register') {
      if (accounts.has(body.email)) return json(409, { code: 'email_taken', message: 'Er is al een account met dit e-mailadres.' });
      const account = { id: crypto.randomUUID(), customerId: crypto.randomUUID(), name: body.name, email: body.email, password: body.password };
      accounts.set(body.email, account);
      return json(201, { pending_verification: Boolean(state.pendingWithSession), session: newSession(account), account: accountData(account) });
    }
    if (method === 'POST' && path === 'shop/account/login') {
      const account = accounts.get(body.email);
      if (!account || account.password !== body.password) return json(401, { code: 'login_failed', message: 'E-mailadres of wachtwoord klopt niet.' });
      return json(200, { session: newSession(account), account: accountData(account) });
    }
    if (method === 'GET' && path === 'shop/account') {
      const account = accountOf(headers);
      return account ? json(200, { account: accountData(account) }) : json(401, { code: 'session_invalid' });
    }
    if (method === 'POST' && path === 'shop/account/business-request') {
      const account = accountOf(headers);
      if (!account) return json(401, { code: 'shop_session_required' });
      if (account.group === 'zakelijk') return json(409, { code: 'business_not_possible', message: 'Dit account is al zakelijk.' });
      if (!/^\d{8}$/.test(String(body.kvk_number || ''))) return json(422, { message: 'Een zakelijk account heeft een KvK-nummer van 8 cijfers nodig.', errors: { kvk_number: ['Een zakelijk account heeft een KvK-nummer van 8 cijfers nodig.'] } });
      Object.assign(account, { companyName: body.company_name, kvkNumber: body.kvk_number, vatNumber: body.vat_number, businessRequested: true });
      return json(200, { account: accountData(account) });
    }
    if (method === 'POST' && path === 'shop/account/quote-requests') {
      const account = accountOf(headers);
      if (!account) return json(401, { code: 'shop_session_required' });
      if (state.quoteRequestDown) return json(state.quoteRequestDown, { code: 'quote_request_daily_limit', message: 'Je hebt vandaag al veel offertes aangevraagd.' });
      const priced = priceLines(body.lines || [], account.customerId);
      if (!priced.quote_request) return json(409, { code: 'quote_request_not_possible', message: 'Een offerte aanvragen kan niet bij deze winkelwagen.' });
      const key = JSON.stringify(body.lines);
      const earlier = quoteRequests.find((quote) => quote.key === key && quote.accountId === account.id);
      if (earlier) return json(200, { quote: earlier.quote, duplicate: true });
      const quote = { id: crypto.randomUUID(), number: `OF2026-${String(quoteRequests.length + 1).padStart(4, '0')}` };
      quoteRequests.push({ key, accountId: account.id, quote, lines: body.lines });
      return json(201, { quote, duplicate: false });
    }
    if (method === 'POST' && path === 'shop/account/logout') { sessions.delete(headers.get('x-shop-session') || ''); return json(200, {}); }
    if (method === 'POST' && path === 'shop/account/email/verify') {
      verifications.push(body);
      return body.sig === 'goed' ? json(200, { verified: true }) : json(422, { code: 'verify_invalid', message: 'Deze link is ongeldig of verlopen.' });
    }
    if (method === 'POST' && path === 'shop/account/password/reset') {
      resets.push(body);
      return body.token === 'goed' ? json(200, {}) : json(422, { code: 'reset_invalid', message: 'Deze link is ongeldig of verlopen.' });
    }
    if (method === 'POST' && path === 'shop/account/password/forgot') return json(200, {});

    if (method === 'POST' && path === 'shop/orders') {
      const key = headers.get('idempotency-key') || '';
      const earlier = key && byKey.get(key);
      if (earlier) return json(200, { order: earlier, replayed: true, ...(earlier.guestToken ? { guest_token: earlier.guestToken } : {}) });
      const buyer = accountOfCustomer(body.customer_id);
      // Btw verleggen (ADR 0092): alleen een zakelijke klant met een btw-nummer, en VIES mag het niet ongeldig noemen.
      const shifted = Boolean(body.vat_shift);
      if (shifted && !(buyer && buyer.group === 'zakelijk' && buyer.vatNumber)) return json(422, { code: 'vat_shift_not_allowed', message: 'Niet verlegd.' });
      if (shifted && state.vies === 'ongeldig') return json(409, { code: 'vat_invalid', message: 'Ongeldig.' });
      orderCounter += 1;
      const priced = priceLines(body.lines || [], body.customer_id);
      if (shifted) for (const line of priced.lines) Object.assign(line, { vat_rate: 0, unit_incl_cents: line.unit_excl_cents, line_incl_cents: line.line_excl_cents });
      const shippingVat = shifted ? 0 : Math.round(body.shipping_excl_cents * 0.21);
      const linesIncl = shifted ? priced.lines.reduce((sum, line) => sum + line.line_excl_cents, 0) : priced.totals.incl_cents;
      const guestToken = body.customer_id ? null : `gst_${'b'.repeat(39)}${orderCounter}`;
      if (body.dropshipping && !body.customer_id) return json(422, { code: 'dropshipping_needs_account', message: 'Dropshipping vraagt een account.' });
      if (body.dropshipping && body.shipping_method === 'ophalen') return json(422, { code: 'dropshipping_no_pickup', message: 'Dropshipping kan niet bij ophalen.' });
      const order = {
        id: crypto.randomUUID(), number: `W2026-${String(orderCounter).padStart(4, '0')}`, customer_id: body.customer_id, customer_group: buyer && buyer.group === 'zakelijk' ? 'zakelijk' : 'particulier', status: 'nieuw',
        payment_method: body.payment_method, pay_status: body.payment_method === 'online' ? 'open' : null, name: body.name, email: body.email, phone: body.phone,
        shipping_method: body.shipping_method, address: body.address, billing_address: body.billing_address, shipping_excl_cents: body.shipping_excl_cents, shipping_vat_cents: shippingVat,
        total_incl_cents: linesIncl + body.shipping_excl_cents + shippingVat, vat_shifted: shifted, vat_number: shifted ? buyer.vatNumber : null, paid_at: null, created_at: new Date().toISOString(), guest: !body.customer_id, note: body.note, eta: body.eta || null,
        lines: priced.lines.map((line) => ({ ...line, id: crypto.randomUUID() })), guestToken, shipped: false, returns: [], invoice: null,
        dropshipping: body.dropshipping ? { proof_email: body.dropship_proof_email, slip: null } : null,
      };
      orders.set(order.id, order);
      if (key) byKey.set(key, order);
      if (state.timeoutAfterPlace) { state.timeoutAfterPlace = false; throw new Error('time-out na plaatsen'); }
      return json(201, { order, ...(guestToken ? { guest_token: guestToken } : {}) });
    }
    const changeMatch = /^shop\/account\/orders\/([0-9a-f-]{36})\/changes$/.exec(path);
    if (method === 'POST' && changeMatch) {
      const account = accountOf(headers);
      const order = orders.get(changeMatch[1]);
      if (!account) return json(401, { code: 'shop_session_required' });
      if (!order || order.customer_id !== account.customerId) return json(404, { code: 'order_not_found' });
      if (!order.edit || !order.edit.allowed) return json(403, { code: 'customer_edit_locked' });
      for (const change of body.changes || []) {
        const line = order.lines.find((candidate) => candidate.id === change.line_id);
        if (change.op === 'qty' && line) line.qty = change.qty;
        if (change.op === 'remove' && line) order.lines.splice(order.lines.indexOf(line), 1);
        if (change.op === 'add') order.lines.push({ ...priceLines([{ code: change.code, qty: change.qty }], account.customerId).lines[0], id: crypto.randomUUID() });
      }
      return json(200, { order });
    }
    const orderMatch = /^shop\/orders\/([0-9a-f-]{36})(\/.*)?$/.exec(path);
    if (orderMatch) {
      const order = orders.get(orderMatch[1]);
      const rest = orderMatch[2] || '';
      const customerId = parsed.searchParams.get('customer_id') || (body && body.customer_id) || null;
      const byGuest = Boolean(order && order.guestToken && headers.get('x-guest-token') === order.guestToken);
      const allowed = order && ((customerId && order.customer_id === customerId) || byGuest);
      if (!allowed) return json(404, { code: 'order_not_found' });
      if (method === 'GET' && rest === '') return json(200, { order });
      if (method === 'POST' && rest === '/payment') return json(200, { checkout_url: `https://pay.example/${order.id}` });
      if (method === 'POST' && rest === '/payment/sync') return json(200, { pay_status: order.pay_status });
      if (rest === '/returns' && method === 'GET') return json(200, { eligibility: eligibilityOf(order), reasons: ['niet_nodig', 'verkeerd', 'defect', 'anders'], returns: order.returns });
      if (rest === '/returns' && method === 'POST') {
        if (!order.shipped) return json(409, { code: 'not_shipped', message: 'Niet verzonden.' });
        const returnable = new Map(eligibilityOf(order).lines.map((line) => [line.line_id, line.returnable]));
        if ((body.lines || []).some((line) => !(line.qty <= (returnable.get(line.line_id) || 0)))) return json(409, { code: 'too_many', message: 'Van dit artikel kan minder terug dan gevraagd.' });
        const record = {
          id: crypto.randomUUID(), order_id: order.id, number: `${order.number}-R${order.returns.length + 1}`, status: 'aangevraagd', reason: body.reason, note: body.note, decision_note: null,
          created_at: new Date().toISOString(), decided_at: null,
          lines: body.lines.map((line) => ({ line_id: line.line_id, code: 'SPR.1', name: 'Sproeier Pro', unit: 'st', requested_qty: line.qty, qty: line.qty })),
        };
        order.returns.push(record);
        return json(201, { return: record });
      }
      const withdrawMatch = /^\/returns\/([0-9a-f-]{36})\/withdraw$/.exec(rest);
      if (withdrawMatch && method === 'POST') {
        const record = order.returns.find((item) => item.id === withdrawMatch[1]);
        if (!record) return json(404, { code: 'return_not_found' });
        if (record.status !== 'aangevraagd') return json(409, { code: 'wrong_status' });
        record.status = 'ingetrokken';
        return json(200, { return: record });
      }
      if (method === 'GET' && rest === '/invoice') return order.invoice ? json(200, { invoice: order.invoice }) : json(404, { code: 'invoice_not_found' });
      if (method === 'GET' && rest === '/invoice.pdf') {
        if (!order.invoice) return json(404, { code: 'invoice_not_found' });
        return new Response(Buffer.from('%PDF-1.4 factuur'), { status: 200, headers: { 'content-type': 'application/pdf', 'content-disposition': `attachment; filename="factuur-${order.invoice.number}.pdf"` } });
      }
      if (method === 'POST' && rest === '/account') {
        if (!byGuest || order.customer_id) return json(404, { code: 'order_not_found' });
        if (!order.paid_at) return json(409, { code: 'order_not_paid', message: 'Nog niet betaald.' });
        const email = String(order.email).toLowerCase();
        if (accounts.has(email)) return json(409, { code: 'email_taken', message: 'Er is al een account met dit e-mailadres.' });
        const account = { id: crypto.randomUUID(), customerId: crypto.randomUUID(), name: order.name, email, password: body.password };
        accounts.set(email, account);
        order.customer_id = account.customerId;
        order.guestToken = null;
        order.guest = false;
        const pending = Boolean(state.pendingWithSession);
        return json(201, { pending_verification: pending, session: pending ? null : newSession(account), account: accountData(account) });
      }
    }
    const slipMatch = /^shop\/orders\/([0-9a-f-]{36})\/packing-slip$/.exec(path);
    if (slipMatch) {
      const order = orders.get(slipMatch[1]);
      if (!order || !order.customer_id || order.customer_id !== parsed.searchParams.get('customer_id')) return json(404, { code: 'not_found' });
      if (!order.dropshipping) return json(409, { code: 'not_dropshipping' });
      if (method === 'PUT') {
        if (headers.get('content-type') !== 'application/pdf' || !binary) return json(422, { code: 'slip_invalid' });
        const pages = Number(parsed.searchParams.get('pages'));
        slips.set(order.id, { bytes: Buffer.from(init.body), pages });
        order.dropshipping.slip = { name: `Pakbon ${order.number}.pdf`, pages, uploaded_at: new Date().toISOString(), printed_at: null };
        return json(200, { slip: order.dropshipping.slip });
      }
      const slip = slips.get(order.id);
      if (method === 'GET') {
        return slip ? new Response(slip.bytes, { status: 200, headers: { 'content-type': 'application/pdf', 'content-disposition': `attachment; filename="Pakbon ${order.number}.pdf"` } }) : json(404, { code: 'slip_not_found' });
      }
    }
    const backorderMatch = /^shop\/customers\/([0-9a-f-]{36})\/backorders$/.exec(path);
    if (method === 'GET' && backorderMatch) return json(200, { data: state.backorders || [] });
    const listMatch = /^shop\/customers\/([0-9a-f-]{36})\/orders$/.exec(path);
    if (method === 'GET' && listMatch) {
      const all = [...orders.values()].filter((order) => order.customer_id === listMatch[1]).reverse();
      const page = Number(parsed.searchParams.get('page') || 1);
      const perPage = Number(parsed.searchParams.get('per_page') || 20);
      return json(200, { data: all.slice((page - 1) * perPage, page * perPage), meta: { page, per_page: perPage, total: all.length, has_more: page * perPage < all.length } });
    }
    return json(404, { code: 'not_found' });
  }

  return { fetchImpl, calls, orders, accounts, verifications, resets, state, slips, quoteRequests };
}

module.exports = { createShopApiFake, SHOP_KEY, SHOP_API_URL, ARTICLE_ID, IMAGE_HASH, DOCUMENT_ID, CONTENT_IMAGE_ID };
