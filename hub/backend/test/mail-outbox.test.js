// Uitgaande mail met herhaalpogingen (platform/mail-outbox.js): een tijdelijke storing bewaart het bericht versleuteld,
// de wachtrij probeert na 5 min, 30 min, 2 uur en 6 uur opnieuw, een blijvende fout gaat direct als fout terug naar de
// aanroeper, en na de laatste poging meldt Bewaking dat het bericht mislukt is.
const test = require('node:test');
const assert = require('node:assert');
const crypto = require('node:crypto');
const { openDb } = require('../src/database/db');
const { createVault } = require('../src/beveiliging/vault');
const { createMailOutbox, isTransient, MAX_WAITING } = require('../src/platform/mail-outbox');

const TENANT = '00000000-0000-4000-8000-00000000b001';
const OTHER = '00000000-0000-4000-8000-00000000b002';
const MINUTE = 60 * 1000;

/**
 * Bouwt een wachtrij met een eigen database, een nepklok en een nepmailer waarvan de uitkomst per poging in te stellen is.
 * @returns {object} db, clock, outbox, mailer (de nepmailer met sent en failWith), reports (aanroepen van monitor.report) en wrapped (de mailer met wachtrij).
 */
function setup() {
  const db = openDb();
  for (const [id, slug] of [[TENANT, 'hoofd'], [OTHER, 'ander']]) {
    db.prepare("INSERT INTO tenants (id, slug, name, created_at) VALUES (?, ?, ?, '2026-01-01')").run(id, slug, slug);
  }
  const clock = { time: Date.parse('2026-12-01T10:00:00Z'), advance(ms) { this.time += ms; } };
  const mailer = {
    sent: [], failWith: /** @type {any} */ (null),
    /**
     * Altijd ingesteld.
     * @returns {boolean} true.
     */
    configured: () => true,
    /**
     * Nepmailer: gooit failWith als die is gezet, anders bewaart hij het bericht.
     * @param {object} message Het bericht.
     * @returns {Promise<object>} Een bevestiging.
     */
    async send(message) {
      if (mailer.failWith) throw mailer.failWith;
      mailer.sent.push(message);
      return { accepted: true };
    },
  };
  const reports = [];
  const outbox = createMailOutbox({
    db, vault: createVault(crypto.randomBytes(32)), mailerFor: () => mailer, settingsFor: (id) => ({ tenantId: id }),
    monitor: { async report(tenantId, key, event) { reports.push({ tenantId, key, ok: event.ok }); } }, now: () => new Date(clock.time),
  });
  return { db, clock, outbox, mailer, reports, wrapped: outbox.wrap(mailer, TENANT) };
}

/**
 * Een tijdelijke verbindingsfout zoals nodemailer die geeft.
 * @returns {Error} De fout.
 */
const timeout = () => Object.assign(new Error('Connection timeout'), { code: 'ETIMEDOUT' });
const message = { to: 'klant@example.nl', subject: 'Bevestiging', text: 'Bedankt voor je bestelling', attachments: [{ filename: 'factuur.pdf', content: Buffer.from('%PDF-1.4 test'), contentType: 'application/pdf' }] };

test('welke fouten tijdelijk zijn', () => {
  assert.strictEqual(isTransient(timeout()), true);
  assert.strictEqual(isTransient(Object.assign(new Error('x'), { code: 'EGRAPH_THROTTLED' })), true);
  assert.strictEqual(isTransient(Object.assign(new Error('x'), { responseCode: 451 })), true);
  assert.strictEqual(isTransient(Object.assign(new Error('x'), { responseCode: 550 })), false);
  assert.strictEqual(isTransient(Object.assign(new Error('x'), { code: 'EAUTH' })), false);
  assert.strictEqual(isTransient(Object.assign(new Error('x'), { code: 'not_configured' })), false);
  assert.strictEqual(isTransient(Object.assign(new Error('certificate has expired'), { code: 'ESOCKET' })), false);
});

test('zonder retry blijft een tijdelijke fout een fout (schermen met direct resultaat)', async () => {
  const { wrapped, mailer, db } = setup();
  mailer.failWith = timeout();
  await assert.rejects(() => wrapped.send(message), { code: 'ETIMEDOUT' });
  assert.strictEqual(Number(db.prepare('SELECT COUNT(*) AS n FROM mail_outbox').get().n), 0);
});

test('met retry wordt een tijdelijk mislukt bericht bewaard, versleuteld, en later verstuurd', async () => {
  const { wrapped, mailer, db, clock, outbox } = setup();
  mailer.failWith = timeout();
  const result = await wrapped.send(message, { retry: true });
  assert.strictEqual(result.queued, true);
  const row = db.prepare('SELECT status, attempts, payload FROM mail_outbox').get();
  assert.strictEqual(row.status, 'wacht');
  assert.ok(!row.payload.includes('klant@example.nl') && !row.payload.includes('Bedankt'), 'het bericht staat versleuteld in de database');
  assert.deepStrictEqual(await outbox.runDue(), { sent: 0, waiting: 0, failed: 0 }, 'te vroeg: nog niets te doen');
  clock.advance(6 * MINUTE);
  mailer.failWith = null;
  assert.deepStrictEqual(await outbox.runDue(), { sent: 1, waiting: 0, failed: 0 });
  assert.strictEqual(mailer.sent.length, 1);
  assert.strictEqual(mailer.sent[0].to, 'klant@example.nl');
  assert.strictEqual(mailer.sent[0].attachments[0].content.toString(), '%PDF-1.4 test', 'bijlage komt ongeschonden terug');
  const done = db.prepare('SELECT status, payload FROM mail_outbox').get();
  assert.deepStrictEqual([done.status, done.payload], ['verstuurd', ''], 'het bericht is na verzenden gewist');
});

test('een vol dagmaximum bij de eerste verzending wordt bewaard en wacht 6 uur', async () => {
  const { wrapped, mailer, db, clock, outbox } = setup();
  mailer.failWith = Object.assign(new Error('Het dagmaximum is bereikt'), { code: 'daily_limit' });
  assert.strictEqual((await wrapped.send(message, { retry: true })).queued, true);
  clock.advance(10 * MINUTE);
  assert.deepStrictEqual(await outbox.runDue(), { sent: 0, waiting: 0, failed: 0 }, 'na 10 minuten nog niet aan de beurt');
  mailer.failWith = null;
  clock.advance(6 * 3600000);
  assert.deepStrictEqual(await outbox.runDue(), { sent: 1, waiting: 0, failed: 0 });
  assert.strictEqual(db.prepare('SELECT status FROM mail_outbox').get().status, 'verstuurd');
});

test('een blijvende fout wordt niet bewaard maar gaat naar de aanroeper', async () => {
  const { wrapped, mailer, db } = setup();
  mailer.failWith = Object.assign(new Error('geen mailserver'), { code: 'not_configured' });
  await assert.rejects(() => wrapped.send(message, { retry: true }), { code: 'not_configured' });
  assert.strictEqual(Number(db.prepare('SELECT COUNT(*) AS n FROM mail_outbox').get().n), 0);
});

test('na vier mislukte herhalingen staat het bericht op mislukt en meldt Bewaking dat; later herstel sluit de melding', async () => {
  const { wrapped, mailer, db, clock, outbox, reports } = setup();
  mailer.failWith = timeout();
  await wrapped.send(message, { retry: true });
  const waits = [5, 30, 120, 360];
  const states = [];
  for (const minutes of waits) {
    clock.advance(minutes * MINUTE + 1000);
    const out = await outbox.runDue();
    states.push(out.waiting ? 'wacht' : out.failed ? 'mislukt' : 'niets');
  }
  assert.deepStrictEqual(states, ['wacht', 'wacht', 'wacht', 'mislukt']);
  const row = db.prepare('SELECT status, attempts, payload, last_error FROM mail_outbox').get();
  assert.deepStrictEqual([row.status, Number(row.attempts), row.payload], ['mislukt', 4, '']);
  assert.ok(row.last_error.startsWith('Versturen mislukt'));
  assert.strictEqual(reports.at(-1).ok, false);
  assert.strictEqual(reports.at(-1).tenantId, TENANT);
  clock.advance(8 * 86400000);
  await outbox.runDue();
  assert.strictEqual(reports.at(-1).ok, true, 'na een week zonder nieuw mislukt bericht sluit de melding');
  clock.advance(8 * 86400000);
  await outbox.runDue();
  assert.strictEqual(Number(db.prepare('SELECT COUNT(*) AS n FROM mail_outbox').get().n), 0, 'afgehandelde regels worden na twee weken gewist');
});

test('een bericht van een andere omgeving blijft bij die omgeving', async () => {
  const { outbox, mailer, db, clock } = setup();
  mailer.failWith = timeout();
  await outbox.wrap(mailer, OTHER).send(message, { retry: true });
  assert.strictEqual(db.prepare('SELECT tenant_id FROM mail_outbox').get().tenant_id, OTHER);
  mailer.failWith = null;
  clock.advance(6 * MINUTE);
  await outbox.runDue();
  assert.strictEqual(mailer.sent.length, 1);
});

test('twee rondes tegelijk versturen een bericht maar één keer', async () => {
  const { wrapped, mailer, clock, outbox } = setup();
  mailer.failWith = timeout();
  await wrapped.send(message, { retry: true });
  mailer.failWith = null;
  clock.advance(6 * MINUTE);
  const results = await Promise.all([outbox.runDue(), outbox.runDue()]);
  assert.strictEqual(mailer.sent.length, 1);
  assert.strictEqual(results[0].sent + results[1].sent, 1);
});

test('een vol dagmaximum is geen mislukte poging: het bericht wacht en gaat later alsnog', async () => {
  const { wrapped, mailer, db, clock, outbox } = setup();
  mailer.failWith = timeout();
  await wrapped.send(message, { retry: true });
  mailer.failWith = Object.assign(new Error('Het dagmaximum is bereikt'), { code: 'daily_limit' });
  clock.advance(6 * MINUTE);
  assert.deepStrictEqual(await outbox.runDue(), { sent: 0, waiting: 1, failed: 0 });
  assert.deepStrictEqual([db.prepare('SELECT status, attempts FROM mail_outbox').get().status, Number(db.prepare('SELECT attempts FROM mail_outbox').get().attempts)], ['wacht', 0]);
  mailer.failWith = null;
  clock.advance(7 * 3600000);
  assert.deepStrictEqual(await outbox.runDue(), { sent: 1, waiting: 0, failed: 0 });
  mailer.failWith = timeout();
  await wrapped.send(message, { retry: true });
  mailer.failWith = Object.assign(new Error('Het dagmaximum is bereikt'), { code: 'daily_limit' });
  clock.advance(4 * 86400000);
  assert.deepStrictEqual(await outbox.runDue(), { sent: 0, waiting: 0, failed: 1 }, 'na drie dagen geven we het op');
});

test('er wachten hoogstens MAX_WAITING berichten per omgeving; daarboven gaat de fout naar de aanroeper', async () => {
  const { wrapped, mailer, db, outbox } = setup();
  mailer.failWith = timeout();
  db.prepare('INSERT INTO mail_outbox (id, tenant_id, status, next_attempt_at, created_at) SELECT gen_random_uuid(), ?, \'wacht\', now(), now() FROM generate_series(1, ?)').run(TENANT, MAX_WAITING);
  await assert.rejects(() => wrapped.send(message, { retry: true }), { code: 'ETIMEDOUT' });
  assert.strictEqual((await outbox.wrap(mailer, OTHER).send(message, { retry: true })).queued, true, 'een andere omgeving heeft eigen ruimte');
});
