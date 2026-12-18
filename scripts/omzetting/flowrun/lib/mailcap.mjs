// Mail capture for the flow run: old app mails come from the fake SMTP folder, new app mails from the Laravel log.
import fs from 'fs';
import path from 'path';
import { execFileSync } from 'child_process';
import { WORK, HERE } from './env.mjs';

const ROOT = path.resolve(HERE, '../../..');
export const NEW_LOG = path.join(ROOT, 'backend/storage/logs/laravel.log');
const PARSER = path.join(HERE, 'lib/mailparse.py');
const OLD_DIR = path.join(WORK, 'oldmail');

/** Marks the current end of both mail sources. @returns {{ old: number, fresh: number }} Offsets. */
export function mark() {
  return { old: fs.existsSync(OLD_DIR) ? fs.readdirSync(OLD_DIR).filter((file) => file.endsWith('.eml')).length : 0, fresh: fs.existsSync(NEW_LOG) ? fs.statSync(NEW_LOG).size : 0 };
}
/**
 * Mails captured since a mark.
 * @param {{ old: number, fresh: number }} since Mark.
 * @returns {{ old: object[], fresh: object[] }} Parsed mails per app.
 */
export function since(since) {
  const run = (...args) => JSON.parse(execFileSync('python3', ['-I', PARSER, ...args], { maxBuffer: 1 << 28 }).toString());
  return { old: run('eml', OLD_DIR, String(since.old)), fresh: run('log', NEW_LOG, String(since.fresh)) };
}
// Company block of the mail frame (footer): the new app adds it in GraphTransport (MailFrame), so the log mailer of the sandbox never shows it.
const FRAME_TOKENS = new Set(['aquatech', 'service', '0341', '000000', 'info@aquatechservice.test', 'aquatechservice.nl', 'oenenburgweg', '8072', 'nunspeet']);
const tokens = (text) => new Set((text.toLowerCase().replace(/[–—]/g, ' ').match(/[a-zà-ÿ0-9][a-zà-ÿ0-9.,:@\-/]*/g) || []).map((token) => token.replace(/[.,:]+$/, '')).filter((token) => token.length > 2 && !FRAME_TOKENS.has(token) && !token.includes('://') && token.length < 24));
/**
 * Token recall of the old text in the new text.
 * @param {string} oldText Old mail text.
 * @param {string} newText New mail text.
 * @returns {{ recall: number, missing: string[] }} Share of old tokens found in the new text, and up to 15 missing ones.
 */
export function recall(oldText, newText) {
  const oldTokens = tokens(oldText);
  const fresh = tokens(newText);
  const missing = [...oldTokens].filter((token) => !fresh.has(token));
  return { recall: oldTokens.size ? 1 - missing.length / oldTokens.size : 1, missing: missing.slice(0, 15) };
}
/**
 * Compares one old and one new mail: subject, recipients, attachments, text recall.
 * @param {object} oldMail Old mail.
 * @param {object} newMail New mail.
 * @returns {object} Comparison.
 */
export function compareMails(oldMail, newMail) {
  const body = recall(oldMail.text, newMail.text);
  // Inline logo images (old: afbeelding1.png) are layout, not content: compare only real attachments by content type.
  const real = (mail) => mail.attachments.filter((attachment) => !attachment.type.startsWith('image/')).map((attachment) => attachment.type).sort();
  return {
    subjectOld: oldMail.subject, subjectNew: newMail.subject, toOld: oldMail.to, toNew: newMail.to,
    recall: Number(body.recall.toFixed(2)), missing: body.missing,
    attachmentsOld: oldMail.attachments.map((a) => `${a.name || a.type}:${a.size}`), attachmentsNew: newMail.attachments.map((a) => `${a.name || a.type}:${a.size}`),
    // Old attachments must come back in the new mail; an extra one (the new app attaches the quote pdf to every quote mail) is not a loss.
    attachmentTypesEqual: real(oldMail).every((type) => real(newMail).includes(type)), inlineImagesOld: oldMail.attachments.filter((a) => a.type.startsWith('image/')).length, inlineImagesNew: newMail.attachments.filter((a) => a.type.startsWith('image/')).length,
  };
}
