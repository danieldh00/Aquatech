// Nagebootste webshop-API van de nieuwe stack (ADR 0045-0048, 0060) voor de tests van de shop op de API (ADR 0061):
// catalogus, prijzen, bestellingen, betalen en shopaccounts, alles in het geheugen. Geeft een fetch-functie voor
// createApp({ shopApiFetch }) en legt elke aanroep vast (methode, pad, koppen, body), zodat tests de koppen kunnen controleren.
const crypto = require('crypto');

/** De shopsleutel van de tests. */
const SHOP_KEY = `shp_${'a'.repeat(40)}`;
/** Het adres van de nagebootste API. */
const SHOP_API_URL = 'http://shop-api.test/api/';
/** Een artikel-id en de hash van zijn foto. */
const ARTICLE_ID = '11111111-1111-4111-8111-111111111111';
const IMAGE_HASH = 'abcdef0123456789abcdef0123456789';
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
 * @returns {{ fetchImpl: Function, calls: object[], orders: Map<string, object>, accounts: Map<string, object>, verifications: object[], resets: object[], state: { online: boolean, priceCents: number } }} De API.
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
  const state = { online, priceCents: 1000, pendingWithSession: false, timeoutAfterPlace: false };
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
    packagings: [], documents: [{ id: DOCUMENT_ID, name: 'Handleiding.pdf', size_bytes: 9 }],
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
   * Prijst regels zoals POST shop/prices.
   * @param {{ code: string, qty: number }[]} lines De regels.
   * @returns {object} Het antwoord.
   */
  const priceLines = (lines) => {
    const priced = [];
    const missing = [];
    for (const line of lines) {
      if (String(line.code).toUpperCase() !== 'SPR.1') { missing.push(line.code); continue; }
      const qty = Number(line.qty);
      priced.push({ article_id: ARTICLE_ID, code: 'SPR.1', name: 'Sproeier Pro', unit: 'st', qty, available: 50, vat_rate: 21, unit_excl_cents: state.priceCents, unit_incl_cents: withVat(state.priceCents),
        line_excl_cents: state.priceCents * qty, line_incl_cents: withVat(state.priceCents) * qty, enough: qty <= 50, weight_grams: 400 });
    }
    const excl = priced.reduce((sum, line) => sum + line.line_excl_cents, 0);
    const incl = priced.reduce((sum, line) => sum + line.line_incl_cents, 0);
    return { lines: priced, missing, ok: priced.length > 0 && priced.every((line) => line.enough), totals: { incl_cents: incl, prices_excl: false, by_rate: [{ rate: 21, excl_cents: excl, vat_cents: incl - excl, incl_cents: incl }] } };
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
  const accountData = (account) => ({ id: account.id, name: account.name, email: account.email, email_verified: true, staff: false, customer: { id: account.customerId, group: '', company_name: '' } });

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
    const body = init.body ? JSON.parse(String(init.body)) : null;
    const parsed = new URL(url);
    const path = parsed.pathname.replace(/^\/api\//, '');
    calls.push({ method, path, query: parsed.search, headers, body });
    if (headers.get('authorization') !== `Bearer ${SHOP_KEY}`) return json(401, { code: 'shop_key_invalid' });

    if (method === 'GET' && path === 'shop/catalogue') return json(200, { categories: [], groups: [], articles: [article()], payments: { online: state.online } });
    if (method === 'POST' && path === 'shop/prices') return json(200, priceLines(body.lines || []));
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
      orderCounter += 1;
      const priced = priceLines(body.lines || []);
      const shippingVat = Math.round(body.shipping_excl_cents * 0.21);
      const guestToken = body.customer_id ? null : `gst_${'b'.repeat(39)}${orderCounter}`;
      const order = {
        id: crypto.randomUUID(), number: `W2026-${String(orderCounter).padStart(4, '0')}`, customer_id: body.customer_id, customer_group: '', status: 'nieuw',
        payment_method: body.payment_method, pay_status: body.payment_method === 'online' ? 'open' : null, name: body.name, email: body.email, phone: body.phone,
        shipping_method: body.shipping_method, address: body.address, billing_address: body.billing_address, shipping_excl_cents: body.shipping_excl_cents, shipping_vat_cents: shippingVat,
        total_incl_cents: priced.totals.incl_cents + body.shipping_excl_cents + shippingVat, paid_at: null, created_at: new Date().toISOString(), guest: !body.customer_id, note: body.note,
        lines: priced.lines.map((line) => ({ ...line, id: crypto.randomUUID() })), guestToken, shipped: false, returns: [], invoice: null,
      };
      orders.set(order.id, order);
      if (key) byKey.set(key, order);
      if (state.timeoutAfterPlace) { state.timeoutAfterPlace = false; throw new Error('time-out na plaatsen'); }
      return json(201, { order, ...(guestToken ? { guest_token: guestToken } : {}) });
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
    const listMatch = /^shop\/customers\/([0-9a-f-]{36})\/orders$/.exec(path);
    if (method === 'GET' && listMatch) {
      const all = [...orders.values()].filter((order) => order.customer_id === listMatch[1]).reverse();
      const page = Number(parsed.searchParams.get('page') || 1);
      const perPage = Number(parsed.searchParams.get('per_page') || 20);
      return json(200, { data: all.slice((page - 1) * perPage, page * perPage), meta: { page, per_page: perPage, total: all.length, has_more: page * perPage < all.length } });
    }
    return json(404, { code: 'not_found' });
  }

  return { fetchImpl, calls, orders, accounts, verifications, resets, state };
}

module.exports = { createShopApiFake, SHOP_KEY, SHOP_API_URL, ARTICLE_ID, IMAGE_HASH, DOCUMENT_ID };
