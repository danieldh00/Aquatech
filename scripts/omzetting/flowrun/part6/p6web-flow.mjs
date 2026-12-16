// Part 6 webshop: shared guest-order helpers (place via shop pages, start payment, webhook, stock/order readers).
import { shopClient, OLD, NEWSHOP, NEWAPI, field, inputs, wait, db, mollieState } from './p6web-lib.mjs';
export const SIDES = {
  old: { base: OLD, hook: (orderId) => `${OLD}/mollie/webhook/${orderId}/` },
  new: { base: NEWSHOP, hook: (orderId) => `${NEWAPI}/api/public/webshop/payments/${orderId}` },
};
export const dbs = { old: await db('old'), new: await db('new') };

/** Stock on hand and reserved quantity of one article code. */
export async function stockOf(side, code) {
  if (side === 'old') {
    const row = (await dbs.old.all('select on_hand, (select coalesce(sum(qty),0) from aquatech.stock_reservations r where r.item_id=i.id) as reserved from aquatech.stock_items i where code=$1', [code]))[0];
    return { onHand: Number(row.on_hand), reserved: Number(row.reserved) };
  }
  const row = (await dbs.new.all('select l.on_hand, (select coalesce(sum(r.quantity),0) from hub.stock_reservations r where r.article_id=a.id) as reserved from hub.articles a join hub.stock_levels l on l.article_id=a.id where a.code=$1', [code]))[0];
  return { onHand: Number(row.on_hand), reserved: Number(row.reserved) };
}
/** The order row of a side. */
export async function orderOf(side, id) {
  if (side === 'old') {
    const row = (await dbs.old.all("select number, status, data from aquatech.web_orders where id=$1", [id]))[0];
    return row ? { number: row.number, status: row.status, pay: row.data.pay?.status, payment: row.data.payment, ids: row.data.pay?.ids, stockHoldUntil: row.data.stockHoldUntil, reservationReleasedAt: row.data.reservationReleasedAt, refunded: row.data.refundedTotal, invoice: null } : null;
  }
  const row = (await dbs.new.all('select number, status, payment_method, stock_hold_until, reserved_until from hub.web_orders where id=$1', [id]))[0];
  const pay = (await dbs.new.all('select status, provider_id from hub.web_order_payments where web_order_id=$1 order by created_at', [id]));
  return row ? { number: row.number, status: row.status, payment: row.payment_method, pay: pay.at(-1)?.status, ids: pay.map((p) => p.provider_id), stockHoldUntil: row.stock_hold_until } : null;
}

/** Places a guest order for `code` x qty through the shop pages and returns what the shop answered. */
export async function placeGuest(side, { code, qty, email, shipping = 'dpd', payment = 'online' }) {
  const shop = shopClient(SIDES[side].base);
  await shop.submit('/winkelwagen/', { action: 'add', code, qty: String(qty) });
  const checkout = await shop.page('/afrekenen/?gast=1');
  await wait(3500);
  const formHtml = checkout.html.match(/<form[^>]*method="post"[\s\S]*?<\/form>/g).find((x) => /shippingMethod/.test(x));
  const pre = inputs(formHtml);
  const fields = { ...pre, expectedTotal: field(checkout.html, 'expectedTotal'), orderKey: field(checkout.html, 'orderKey'), guest: 'ja', name: 'P6web Gast', email, phone: '0612345678', country: 'NL', shippingMethod: shipping, postcode: '8072GP', street: 'Oenenburgweg 218', city: 'Nunspeet', addressManual: 'ja', deliveryForm: '1', deliverySame: 'ja', note: 'p6web', paymentMethod: payment, terms: 'ja', website: '', opened: field(checkout.html, 'opened') };
  const placed = await shop.submit('/afrekenen/', fields);
  const orderId = placed.location?.match(/bestelling\/([0-9a-f-]{36})/)?.[1];
  return { shop, placed, orderId, checkout };
}

/** Starts the payment from the order page and returns the redirect. */
export async function startPayment(shop, orderId) {
  const response = await shop.page(`/bestelling/${orderId}/betalen/`);
  return { status: response.status, location: response.location };
}
export async function hook(side, orderId, providerId) {
  const response = await fetch(SIDES[side].hook(orderId), { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: `id=${providerId}` });
  return response.status;
}
