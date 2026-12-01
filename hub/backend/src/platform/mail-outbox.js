// @ts-check
// Uitgaande mail met herhaalpogingen (structurele hiaat H-10). Een bericht dat door een tijdelijke storing niet wegkomt
// (mailserver of Microsoft Graph onbereikbaar, time-out, tijdelijke weigering) gaat niet verloren: het wordt versleuteld
// in `mail_outbox` bewaard en na 5 minuten, 30 minuten, 2 uur en 6 uur opnieuw geprobeerd. Lukt het dan nog niet, dan
// staat het bericht op `mislukt` en meldt Bewaking dat (sleutel `mail-outbox`). Een vol dagmaximum wordt ook bewaard
// (het bericht wacht 6 uur en telt dan niet als poging, hoogstens 3 dagen). Een blijvende fout (geen mailserver,
// ongeldig adres) wordt niet bewaard maar gaat zoals altijd als fout naar de aanroeper.
//
// Alleen een aanroep die dat vraagt (`mailer.send(bericht, { retry: true })`) wordt bewaard. Dat is bedoeld voor mail
// die zonder dat iemand ernaar kijkt wordt verstuurd (bestelbevestigingen, herinneringen); een scherm waar iemand het
// resultaat wil zien (testmail, offerte versturen) blijft direct een fout geven.
//   createMailOutbox({ db, vault, mailerFor, settingsFor, monitor, now })
//   → { wrap(mailer, tenantId), runDue(), isTransient(error) }

const crypto = require('node:crypto');
const { asSystem } = require('../database/tenant-scope');
const { mailFailure } = require('./mailer');

/** Wachttijd in minuten vóór poging 1, 2, 3 en 4 na de eerste mislukte poging. */
const RETRY_MINUTES = [5, 30, 120, 360];
/** Bewaartermijn in dagen van een afgehandeld bericht (alleen de regel, het bericht zelf is dan al gewist). */
const KEEP_DAYS = 14;
/** Grootste bericht (in tekens van het versleutelde JSON) dat bewaard wordt. */
const MAX_PAYLOAD = 4 * 1024 * 1024;
/** Zolang een regel in behandeling is (geclaimd), pakt geen andere ronde hem op; na deze tijd wordt hij alsnog opnieuw geprobeerd (bijv. na een herstart midden in een poging). */
const CLAIM_MINUTES = 15;
/** Hoogstens zoveel wachtende berichten per omgeving; daarboven gaat de fout gewoon naar de aanroeper (geen onbegrensde groei bij een vol dagmaximum of een lange storing). */
const MAX_WAITING = 1000;
/** Hoeveel berichten per ronde. */
const BATCH = 50;
/** Is het dagmaximum bereikt, dan wacht het bericht zoveel uur zonder dat een poging meetelt, hoogstens zoveel dagen na het aanmaken. */
const LIMIT_WAIT_HOURS = 6;
const LIMIT_MAX_DAYS = 3;
/** Foutcodes van een tijdelijke storing (verbinding, time-out, Graph overbelast of onwel). */
const TRANSIENT_CODES = ['ETIMEDOUT', 'ECONNECTION', 'ESOCKET', 'EDNS', 'ECONNRESET', 'EGRAPH_THROTTLED', 'EGRAPH_ERROR'];

/**
 * Is dit een tijdelijke storing die over een tijdje vanzelf kan overgaan?
 * @param {*} error De fout van mailer.send().
 * @returns {boolean} true bij een verbindingsprobleem, time-out, throttling of een tijdelijke (4xx) weigering.
 */
function isTransient(error) {
  const code = String(error && error.code || '');
  const text = String(error && error.message || '');
  // Een certificaat- of TLS-fout is een instelling die niet vanzelf verbetert.
  if (/CERT|SIGNED|UNABLE_TO_VERIFY|TLS|SSL/i.test(code) || /certificate|self.signed|TLS|SSL/i.test(text)) return false;
  if (TRANSIENT_CODES.includes(code)) return true;
  const responseCode = Number(error && error.responseCode);
  return responseCode >= 400 && responseCode < 500;
}

/**
 * Maakt de uitgaande-mailwachtrij.
 * @param {{ db: any, vault: any, mailerFor: Function, settingsFor: Function, monitor?: any, now?: function(): Date }} options db: database; vault: kluis; mailerFor: de echte mailerfabriek (zonder wachtrij); settingsFor(tenantId): instellingen van een omgeving; monitor: Bewaking (report); now: klok (tests).
 * @returns {{ wrap: Function, runDue: Function, isTransient: Function }} De functies van de wachtrij.
 */
function createMailOutbox({ db, vault, mailerFor, settingsFor, monitor = null, now = () => new Date() }) {
  /**
   * De AAD-context van een bericht.
   * @param {string} tenantId De omgeving.
   * @param {string} id Het id van het bericht.
   * @returns {string} De context.
   */
  const contextOf = (tenantId, id) => `${tenantId}:mail-outbox:${id}`;

  /**
   * Maakt het bericht geschikt voor JSON (bijlagen als base64).
   * @param {object} message Het bericht van mailer.send().
   * @returns {string} Het JSON.
   */
  const serialize = (message) => JSON.stringify({
    ...message,
    attachments: (message.attachments || []).map((attachment) => ({
      filename: attachment.filename, contentType: attachment.contentType, content: Buffer.from(attachment.content || '').toString('base64'),
    })),
  });

  /**
   * Zet een bewaard bericht terug in de vorm voor mailer.send().
   * @param {string} json Het JSON van serialize().
   * @returns {object} Het bericht.
   */
  const deserialize = (json) => {
    const message = JSON.parse(json);
    message.attachments = (message.attachments || []).map((attachment) => ({ ...attachment, content: Buffer.from(attachment.content, 'base64') }));
    return message;
  };

  /**
   * Bewaart een bericht voor een nieuwe poging.
   * @param {string} tenantId De omgeving.
   * @param {object} message Het bericht.
   * @param {string} reason De melding van de eerste fout (zonder geheimen).
   * @param {number} waitMinutes Wachttijd tot de eerste nieuwe poging.
   * @returns {string|null} Het id van de regel, of null als het bericht te groot is of er al te veel berichten wachten.
   */
  function enqueue(tenantId, message, reason, waitMinutes) {
    const json = serialize(message);
    if (json.length > MAX_PAYLOAD) return null;
    if (Number(db.prepare("SELECT COUNT(*) AS n FROM mail_outbox WHERE tenant_id = ? AND status = 'wacht'").get(tenantId).n) >= MAX_WAITING) return null;
    const id = crypto.randomUUID();
    const moment = now();
    db.prepare('INSERT INTO mail_outbox (id, tenant_id, status, attempts, next_attempt_at, last_error, payload, created_at) VALUES (?, ?, ?, 0, ?, ?, ?, ?)')
      .run(id, tenantId, 'wacht', new Date(moment.getTime() + waitMinutes * 60000).toISOString(), reason.slice(0, 300), vault.seal(json, contextOf(tenantId, id)), moment.toISOString());
    return id;
  }

  /**
   * Geeft een mailer terug die bij `{ retry: true }` een tijdelijk mislukt bericht bewaart in plaats van een fout te geven.
   * @param {{ send: Function }} mailer De echte mailer van de omgeving.
   * @param {string} tenantId De omgeving.
   * @returns {object} De mailer met dezelfde functies; send geeft bij bewaren `{ queued: true, id }`.
   */
  function wrap(mailer, tenantId) {
    return {
      ...mailer,
      /**
       * Verstuurt het bericht; bij `retry` en een tijdelijke storing wordt het bewaard voor een nieuwe poging.
       * @param {object} message Het bericht (zie mailer.send).
       * @param {{ system?: boolean, retry?: boolean }} [options] De verzendopties; retry: bewaren bij een tijdelijke storing.
       * @returns {Promise<object>} Het resultaat van de mailer, of `{ queued: true, id }` als het bericht is bewaard.
       */
      async send(message, options = {}) {
        const { retry = false, ...rest } = /** @type {any} */ (options);
        try {
          return await mailer.send(message, rest);
        } catch (error) {
          const limit = Boolean(error && error.code === 'daily_limit');
          if (!retry || !(limit || isTransient(error))) throw error;
          let id = null;
          try {
            id = enqueue(tenantId, message, mailFailure(error), limit ? LIMIT_WAIT_HOURS * 60 : RETRY_MINUTES[0]);
          } catch (queueError) {
            console.error('[mail] Bericht kon niet in de wachtrij worden gezet:', String(queueError && queueError.message || queueError).slice(0, 200));
          }
          if (!id) throw error;
          return { queued: true, id };
        }
      },
    };
  }

  /**
   * Doet een nieuwe poging voor één regel.
   * @param {{ id: string, tenant_id: string, attempts: number, payload: string, created_at: string }} row De regel.
   * @returns {Promise<'verstuurd'|'wacht'|'mislukt'>} De nieuwe stand.
   */
  async function attempt(row) {
    const moment = now();
    let failure = '';
    let transient = false;
    let sent = false;
    let limitReached = false;
    // Alleen een fout van het versturen zelf telt als mislukte poging; een databasefout bij het vastleggen daarna niet.
    try {
      const message = deserialize(vault.open(row.payload, contextOf(row.tenant_id, row.id)));
      await mailerFor(settingsFor(row.tenant_id)).send(message);
      sent = true;
    } catch (error) {
      failure = mailFailure(error).slice(0, 300);
      transient = isTransient(error);
      limitReached = Boolean(error && error.code === 'daily_limit');
    }
    if (sent) {
      // De mail is weg: een databasefout hier mag de ronde niet stoppen en het bericht niet opnieuw laten versturen. Twee keer proberen, anders loggen.
      for (let tries = 1; tries <= 2; tries += 1) {
        try {
          db.prepare("UPDATE mail_outbox SET status = 'verstuurd', payload = '', last_error = '', attempts = ?, finished_at = ? WHERE tenant_id = ? AND id = ?").run(Number(row.attempts) + 1, moment.toISOString(), row.tenant_id, row.id);
          break;
        } catch (error) {
          if (tries === 2) console.error('[mail] Bericht is verstuurd maar niet als verstuurd vastgelegd (kan na 15 minuten dubbel gaan):', String(error && error.message || error).slice(0, 200));
        }
      }
      return 'verstuurd';
    }
    if (limitReached && moment.getTime() - new Date(row.created_at).getTime() < LIMIT_MAX_DAYS * 86400000) {
      db.prepare('UPDATE mail_outbox SET next_attempt_at = ?, last_error = ? WHERE tenant_id = ? AND id = ?')
        .run(new Date(moment.getTime() + LIMIT_WAIT_HOURS * 3600000).toISOString(), failure, row.tenant_id, row.id);
      return 'wacht';
    }
    const attempts = Number(row.attempts) + 1;
    if (transient && attempts <= RETRY_MINUTES.length - 1) {
      db.prepare('UPDATE mail_outbox SET attempts = ?, next_attempt_at = ?, last_error = ? WHERE tenant_id = ? AND id = ?')
        .run(attempts, new Date(moment.getTime() + RETRY_MINUTES[attempts] * 60000).toISOString(), failure, row.tenant_id, row.id);
      return 'wacht';
    }
    db.prepare("UPDATE mail_outbox SET status = 'mislukt', payload = '', attempts = ?, last_error = ?, finished_at = ? WHERE tenant_id = ? AND id = ?").run(attempts, failure, moment.toISOString(), row.tenant_id, row.id);
    return 'mislukt';
  }

  /**
   * Verwerkt alle berichten waarvan de wachttijd voorbij is, ruimt oude regels op en meldt aan Bewaking of er berichten
   * definitief zijn mislukt (de melding sluit zodra er een week geen mislukt bericht meer is).
   * @returns {Promise<{ sent: number, waiting: number, failed: number }>} Aantallen van deze ronde.
   */
  function runDue() {
    return asSystem(async () => {
      const moment = now();
      const due = db.prepare("SELECT id, tenant_id, attempts, payload, created_at FROM mail_outbox WHERE status = 'wacht' AND next_attempt_at <= ? ORDER BY next_attempt_at LIMIT ?")
        .all(moment.toISOString(), BATCH);
      const out = { sent: 0, waiting: 0, failed: 0 };
      for (const row of due) {
        // Eerst claimen: een overlappende ronde (een trage mailserver) pakt dezelfde regel niet nog eens op, dus nooit dubbel versturen.
        const claimed = db.prepare("UPDATE mail_outbox SET next_attempt_at = ? WHERE tenant_id = ? AND id = ? AND status = 'wacht' AND next_attempt_at <= ?")
          .run(new Date(moment.getTime() + CLAIM_MINUTES * 60000).toISOString(), row.tenant_id, row.id, moment.toISOString()).changes;
        if (!claimed) continue;
        const state = await attempt(row);
        if (state === 'verstuurd') out.sent += 1;
        else if (state === 'wacht') out.waiting += 1;
        else out.failed += 1;
      }
      db.prepare("DELETE FROM mail_outbox WHERE status <> 'wacht' AND finished_at < ?").run(new Date(moment.getTime() - KEEP_DAYS * 86400000).toISOString());
      if (monitor) await report(moment);
      return out;
    });
  }

  /**
   * Meldt per omgeving met een recent mislukt bericht een incident en sluit de meldingen waar dat niet meer zo is.
   * @param {Date} moment Het moment van deze ronde.
   * @returns {Promise<void>}
   */
  async function report(moment) {
    const since = new Date(moment.getTime() - 7 * 86400000).toISOString();
    const failed = new Map(db.prepare("SELECT tenant_id, COUNT(*) AS n FROM mail_outbox WHERE status = 'mislukt' AND finished_at >= ? GROUP BY tenant_id").all(since)
      .map((row) => [row.tenant_id, Number(row.n)]));
    const known = db.prepare('SELECT DISTINCT tenant_id FROM mail_outbox').all().map((row) => row.tenant_id);
    for (const tenantId of known) {
      const count = failed.get(tenantId) || 0;
      await monitor.report(tenantId, 'mail-outbox', count
        ? { ok: false, severity: 'waarschuwing', title: 'Uitgaande mail mislukt', message: `${count} bericht${count === 1 ? '' : 'en'} kon na meerdere pogingen niet worden verstuurd (afgelopen 7 dagen). Controleer de mailinstellingen onder Beheer > Instellingen > E-mail.` }
        : { ok: true, title: 'Uitgaande mail mislukt' });
    }
  }

  return { wrap, runDue, isTransient };
}

module.exports = { createMailOutbox, isTransient, RETRY_MINUTES, MAX_WAITING };
