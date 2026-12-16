// Helpers of flow F11 (integrations): paced calls with a retry on 429, key-case normalisation, one-line shapes.
import { record } from './record.mjs';

/**
 * Calls the new API; waits and retries once on 429 (60 requests per minute per user, shared with other runs).
 * @param {{ call: Function }} client Client of lib/client.mjs.
 * @param {string} method HTTP method.
 * @param {string} path Path.
 * @param {unknown} [body] JSON body.
 * @returns {Promise<object>} Response.
 */
export async function nc(client, method, path, body) {
  let response = await client.call(method, path, body);
  if (response.status === 429) { await new Promise((resolve) => setTimeout(resolve, 61000)); response = await client.call(method, path, body); }
  return response;
}

/**
 * camelCase keys to snake_case, recursively (the new API speaks snake_case, the old one camelCase).
 * @param {any} value Any JSON value.
 * @returns {any} Same value with snake_case keys.
 */
export function snake(value) {
  if (Array.isArray(value)) return value.map(snake);
  if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([key, inner]) => [key.replace(/[A-Z]/g, (letter) => `_${letter.toLowerCase()}`), snake(inner)]));
  return value;
}

/**
 * Short text of a response for evidence lines.
 * @param {object} response Client response.
 * @returns {string} Status plus the first 160 characters of the body.
 */
export function brief(response) {
  const text = response.json ? JSON.stringify(response.json) : response.buf.toString().replace(/\s+/g, ' ');
  return `${response.status} ${text.slice(0, 160)}`;
}

/**
 * Collects rows to record after the checks: result is "same" when every check holds.
 * @param {string} row Inventory id.
 * @param {string} what What is compared.
 * @returns {{ ok: Function, note: Function, done: Function }} Collector.
 */
export function collector(row, what) {
  const good = []; const bad = []; const notes = [];
  return {
    ok(label, cond, detail = '') { (cond ? good : bad).push(`${label}${detail ? ` [${detail}]` : ''}`); },
    note(text) { notes.push(text); },
    done(forced) {
      const result = forced || (bad.length ? 'different' : 'same');
      record(`F11:${row}`, what, result, `${good.length} equal: ${good.join('; ')}${bad.length ? ` | DIFF: ${bad.join('; ')}` : ''}${notes.length ? ` | ${notes.join('; ')}` : ''}`);
      return result;
    },
  };
}
