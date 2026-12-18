// Small PostgreSQL helper for the flow run: both apps share one database (old schema aquatech, new schema hub).
import { createRequire } from 'module';
import path from 'path';
import { DATABASE_URL, HERE } from './env.mjs';

const require = createRequire(import.meta.url);
const pg = require(path.join(HERE, '../../../hub/backend/node_modules/pg'));
const client = new pg.Client({ connectionString: DATABASE_URL });
await client.connect();

/**
 * First column of the first row, or null (also on an error: a missing table means "no test record").
 * @param {string} sql Query.
 * @param {Array<unknown>} params Parameters ($1, $2 ...).
 * @returns {Promise<string|null>} The value.
 */
export async function one(sql, params = []) {
  try { const result = await client.query({ text: sql, values: params, rowMode: 'array' }); return result.rows[0]?.[0] ?? null; } catch { return null; }
}

/**
 * All rows as objects.
 * @param {string} sql Query.
 * @param {Array<unknown>} params Parameters.
 * @returns {Promise<Array<object>>} The rows.
 */
export async function all(sql, params = []) {
  return (await client.query(sql, params)).rows;
}

/** Closes the connection so the script can end. */
/**
 * Runs a statement without a result (sandbox setup of a test record).
 * @param {string} sql Statement.
 * @param {Array<unknown>} params Parameters.
 * @returns {Promise<number>} Rows changed.
 */
export async function exec(sql, params = []) {
  return (await client.query(sql, params)).rowCount;
}

export async function close() {
  await client.end();
}
