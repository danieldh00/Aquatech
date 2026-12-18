// Shared settings of the flow run: addresses of both apps, database, and the seed written by seed-old.mjs.
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

export const HERE = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
export const WORK = process.env.FLOWRUN_WORK || '/tmp/flowrun';
export const OLD_BASE = process.env.FLOWRUN_OLD || 'http://localhost:3300/app';
export const NEW_BASE = process.env.FLOWRUN_NEW || 'http://127.0.0.1:8000';
export const SPA_ORIGIN = process.env.FLOWRUN_SPA || 'http://localhost:5173';
export const DATABASE_URL = process.env.FLOWRUN_DATABASE_URL || 'postgres://postgres:pw@localhost:5432/parity';
export const OLD_SCHEMA = 'aquatech';
export const NEW_SCHEMA = process.env.FLOWRUN_NEW_SCHEMA || 'hub';
// The work folder holds sessions, TOTP secrets and keys: private to this user (0700), and refuse one owned by someone else.
fs.mkdirSync(WORK, { recursive: true, mode: 0o700 });
if (typeof process.getuid === 'function' && fs.statSync(WORK).uid !== process.getuid()) throw new Error(`FLOWRUN_WORK ${WORK} belongs to another user`);
fs.chmodSync(WORK, 0o700);

/**
 * The seed written by seed-old.mjs: test environment id (envId), shared test password, accounts.
 * @returns {{ envId: string, password: string }} The seed.
 */
export function seed() {
  return JSON.parse(fs.readFileSync(path.join(WORK, 'seed.json'), 'utf8'));
}
