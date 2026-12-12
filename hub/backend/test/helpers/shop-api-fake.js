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
  /** Bestellingen per Idempotency-Key (ADR 0080). */
  const byKey = new Map();
  const accounts = new Map();
  const sessions = new Map();
  const verifications = [];
  const resets = [];
  const state = { online, priceCents: 1000, pendingWithSession: false, timeoutAfterPlace: false, vies: 'geldig' };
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
        line_excl_cents: unitExcl * qty, line_incl_cents: withVat(unitExcl) * qty, enough: qty <= 50, weight_grams: 400,
        ...(discountBp ? { list_excl_cents: state.priceCents, discount_bp: discountBp, discount_source: 'klant', wholesale: { pack_size: 5, minimum: 5, problem: qty % 5 ? 'Alleen per 5' : null } } : {}) });
    }
    const excl = priced.reduce((sum, line) => sum + line.line_excl_cents, 0);
    const incl = priced.reduce((sum, line) => sum + line.line_incl_cents, 0);
    return { lines: priced, missing, ok: priced.length > 0 && priced.every((line) => line.enough && !(line.wholesale && line.wholesale.problem)), wholesale: discountBp > 0, totals: { incl_cents: incl, excl_cents: excl, prices_excl: business, by_rate: [{ rate: 21, excl_cents: excl, vat_cents: incl - excl, incl_cents: incl }] } };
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
      id: account.customerId, group: account.group || 'particulier', company_name: account.companyName || '', business_requested: Boolean(account.businessRequested),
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
    if (method === 'POST' && path === 'shop/prices') return json(200, priceLines(body.lines || [], body.customer_id));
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
      // Btw verleggen (ADR 0082): alleen een zakelijke klant met een btw-nummer, en VIES mag het niet ongeldig noemen.
      const shifted = Boolean(body.vat_shift);
      if (shifted && !(buyer && buyer.group === 'zakelijk' && buyer.vatNumber)) return json(422, { code: 'vat_shift_not_allowed', message: 'Niet verlegd.' });
      if (shifted && state.vies === 'ongeldig') return json(409, { code: 'vat_invalid', message: 'Ongeldig.' });
      orderCounter += 1;
      const priced = priceLines(body.lines || [], body.customer_id);
      if (shifted) for (const line of priced.lines) Object.assign(line, { vat_rate: 0, unit_incl_cents: line.unit_excl_cents, line_incl_cents: line.line_excl_cents });
      const shippingVat = shifted ? 0 : Math.round(body.shipping_excl_cents * 0.21);
      const linesIncl = shifted ? priced.lines.reduce((sum, line) => sum + line.line_excl_cents, 0) : priced.totals.incl_cents;
      const guestToken = body.customer_id ? null : `gst_${'b'.repeat(39)}${orderCounter}`;
      const order = {
        id: crypto.randomUUID(), number: `W2026-${String(orderCounter).padStart(4, '0')}`, customer_id: body.customer_id, customer_group: buyer && buyer.group === 'zakelijk' ? 'zakelijk' : 'particulier', status: 'nieuw',
        payment_method: body.payment_method, pay_status: body.payment_method === 'online' ? 'open' : null, name: body.name, email: body.email, phone: body.phone,
        shipping_method: body.shipping_method, address: body.address, billing_address: body.billing_address, shipping_excl_cents: body.shipping_excl_cents, shipping_vat_cents: shippingVat,
        total_incl_cents: linesIncl + body.shipping_excl_cents + shippingVat, vat_shifted: shifted, vat_number: shifted ? buyer.vatNumber : null, paid_at: null, created_at: new Date().toISOString(), guest: !body.customer_id, note: body.note,
        lines: priced.lines.map((line) => ({ ...line })), guestToken,
      };
      orders.set(order.id, order);
      if (key) byKey.set(key, order);
      if (state.timeoutAfterPlace) { state.timeoutAfterPlace = false; throw new Error('time-out na plaatsen'); }
      return json(201, { order, ...(guestToken ? { guest_token: guestToken } : {}) });
    }
    const orderMatch = /^shop\/orders\/([0-9a-f-]{36})(\/payment(\/sync)?)?$/.exec(path);
    if (orderMatch) {
      const order = orders.get(orderMatch[1]);
      const customerId = parsed.searchParams.get('customer_id') || (body && body.customer_id) || null;
      const allowed = order && ((customerId && order.customer_id === customerId) || (order.guestToken && headers.get('x-guest-token') === order.guestToken));
      if (!allowed) return json(404, { code: 'not_found' });
      if (method === 'GET' && !orderMatch[2]) return json(200, { order });
      if (method === 'POST' && orderMatch[2] === '/payment') return json(200, { checkout_url: `https://pay.example/${order.id}` });
      if (method === 'POST' && orderMatch[3]) return json(200, { order });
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
