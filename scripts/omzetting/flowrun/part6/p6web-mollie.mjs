// Part 6 webshop: a fake Mollie API for the sandbox. Plain HTTP on :9911 (old app patches fetch to it) and a TLS
// interceptor behind a CONNECT proxy on :9912 for api.mollie.com (new app: HTTPS_PROXY + SSL_CERT_FILE).
// Control: POST :9911/__set/<id>/<status> sets a payment state; GET :9911/__state lists payments and refunds.
// Sandbox only. State lives in memory.
import http from 'http';
import https from 'https';
import net from 'net';
import fs from 'fs';

const DIR = '/tmp/p6web';
const payments = new Map();
const byKey = new Map();
const refundKeys = new Map();
const log = [];
let counter = 0;

/**
 * Answers one Mollie API call.
 * @param {string} method HTTP method.
 * @param {string} url Path with query.
 * @param {object} headers Request headers.
 * @param {object|null} body JSON body.
 * @returns {{ status: number, json: object }} Answer.
 */
function api(method, url, headers, body) {
  log.push({ method, url, body });
  if (!String(headers.authorization || '').startsWith('Bearer test_')) return { status: 401, json: { title: 'Unauthorized Request', detail: 'Missing or invalid API key' } };
  const apiPath = url.replace(/^\/v2/, '');
  if (method === 'POST' && apiPath === '/payments') {
    const key = headers['idempotency-key'];
    if (key && byKey.has(key)) return { status: 201, json: payments.get(byKey.get(key)) };
    counter += 1;
    const id = `tr_p6w${String(counter).padStart(4, '0')}`;
    const payment = { id, status: 'open', mode: 'test', amount: body.amount, metadata: body.metadata, method: null, paidAt: null, redirectUrl: body.redirectUrl, webhookUrl: body.webhookUrl, _links: { checkout: { href: `https://www.mollie.com/checkout/select-method/${id}` } } };
    payments.set(id, payment);
    if (key) byKey.set(key, id);
    return { status: 201, json: payment };
  }
  let match = apiPath.match(/^\/payments\/(tr_\w+)\/refunds(\?.*)?$/);
  if (match && method === 'POST') {
    const payment = payments.get(match[1]);
    if (!payment) return { status: 404, json: { title: 'Not Found', detail: 'No payment exists with token' } };
    const key = headers['idempotency-key'];
    if (key && refundKeys.has(key)) return { status: 201, json: refundKeys.get(key) };
    const refunded = payment.amountRefunded ? Number(payment.amountRefunded.value) : 0;
    if (payment.status !== 'paid' || refunded + Number(body.amount.value) > Number(payment.amount.value) + 0.001) return { status: 422, json: { title: 'Unprocessable Entity', detail: 'The amount is higher than the remaining amount' } };
    counter += 1;
    const refund = { id: `re_p6w${String(counter).padStart(4, '0')}`, status: 'pending', amount: body.amount, description: body.description, metadata: body.metadata || null };
    payment.refunds = [...(payment.refunds || []), refund];
    payment.amountRefunded = { currency: 'EUR', value: (refunded + Number(body.amount.value)).toFixed(2) };
    if (key) refundKeys.set(key, refund);
    return { status: 201, json: refund };
  }
  if (match && method === 'GET') {
    const payment = payments.get(match[1]);
    return payment ? { status: 200, json: { count: (payment.refunds || []).length, _embedded: { refunds: payment.refunds || [] } } } : { status: 404, json: { title: 'Not Found' } };
  }
  match = apiPath.match(/^\/payments\/(tr_\w+)$/);
  if (match && method === 'GET') return payments.has(match[1]) ? { status: 200, json: payments.get(match[1]) } : { status: 404, json: { title: 'Not Found', detail: 'No payment exists with token' } };
  if (match && method === 'DELETE') {
    const payment = payments.get(match[1]);
    if (!payment) return { status: 404, json: { title: 'Not Found' } };
    if (payment.status !== 'open') return { status: 422, json: { title: 'Unprocessable Entity', detail: 'The payment cannot be canceled' } };
    payment.status = 'canceled';
    return { status: 200, json: payment };
  }
  return { status: 404, json: { title: 'Not Found', detail: 'Unknown path' } };
}

/**
 * Request handler shared by the HTTP and TLS listeners.
 * @param {http.IncomingMessage} req Request.
 * @param {http.ServerResponse} res Response.
 */
function handle(req, res) {
  const chunks = [];
  req.on('data', (chunk) => chunks.push(chunk));
  req.on('end', () => {
    const text = Buffer.concat(chunks).toString();
    let out;
    const control = req.url.match(/^\/__set\/(tr_\w+)\/(\w+)$/);
    if (req.url === '/__state') out = { status: 200, json: { payments: [...payments.values()], log } };
    else if (control) {
      const payment = payments.get(control[1]);
      if (!payment) out = { status: 404, json: {} };
      else { payment.status = control[2]; if (control[2] === 'paid') Object.assign(payment, { method: 'ideal', paidAt: new Date().toISOString() }); out = { status: 200, json: payment }; }
    } else out = api(req.method, req.url, req.headers, text ? JSON.parse(text) : null);
    res.writeHead(out.status, { 'content-type': 'application/json' });
    res.end(JSON.stringify(out.json));
  });
}

http.createServer(handle).listen(9911, '127.0.0.1');
const tlsServer = https.createServer({ key: fs.readFileSync(`${DIR}/mollie.key`), cert: fs.readFileSync(`${DIR}/mollie.crt`) }, handle).listen(9913, '127.0.0.1');
// CONNECT proxy: api.mollie.com goes to the TLS interceptor, everything else is refused (no external network).
http.createServer((req, res) => { res.writeHead(405); res.end(); }).on('connect', (req, socket) => {
  if (!req.url.startsWith('api.mollie.com:')) { socket.end('HTTP/1.1 403 Forbidden\r\n\r\n'); return; }
  const upstream = net.connect(9913, '127.0.0.1', () => { socket.write('HTTP/1.1 200 Connection Established\r\n\r\n'); upstream.pipe(socket); socket.pipe(upstream); });
  upstream.on('error', () => socket.destroy()); socket.on('error', () => upstream.destroy());
}).listen(9912, '127.0.0.1');
console.log('p6web fake mollie up');
