// OAuth 2.1 connection + MCP calls on both apps (parity run part 3): register a client, consent as a seeded user,
// exchange the code with PKCE and call the MCP endpoint with the bearer token. Sandbox only.
import crypto from 'crypto';
import { oldAs, newAs } from './login.mjs';
import { OLD_BASE, NEW_BASE } from './env.mjs';

const REDIRECT = 'http://localhost:9999/callback';
const SCOPE_ALL = null; // null = ask every scope the server offers (from the registration answer).

/**
 * PKCE pair (verifier + S256 challenge).
 * @returns {{ verifier: string, challenge: string }} The pair.
 */
function pkce() {
  const verifier = crypto.randomBytes(32).toString('base64url');
  return { verifier, challenge: crypto.createHash('sha256').update(verifier).digest('base64url') };
}

/**
 * Plain fetch without cookies, for the token and MCP endpoints.
 * @param {string} url Address.
 * @param {object} options fetch options.
 * @returns {Promise<{ status: number, json: any, text: string, headers: Headers }>} Answer.
 */
async function raw(url, options) {
  const response = await fetch(url, { redirect: 'manual', ...options });
  const text = await response.text();
  let json = null;
  try { json = JSON.parse(text); } catch { /* not JSON */ }
  return { status: response.status, json, text, headers: response.headers };
}

/**
 * Connects to the old app's MCP server as a seeded user.
 * @param {string} role Role suffix of the account.
 * @returns {Promise<{ token: string, steps: object }>} Access token and the status of each step.
 */
export async function oldToken(role) {
  const root = OLD_BASE;
  const steps = {};
  steps.metadata = (await raw(`${OLD_BASE.replace(/\/app$/, '')}/.well-known/oauth-authorization-server`, {})).status;
  const registered = await raw(`${root}/oauth/register`, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ client_name: 'flowrun', redirect_uris: [REDIRECT] }) });
  steps.register = registered.status;
  const clientId = registered.json.client_id;
  const scope = SCOPE_ALL || registered.json.scope;
  const { verifier, challenge } = pkce();
  const session = await oldAs(role);
  const query = new URLSearchParams({ response_type: 'code', client_id: clientId, redirect_uri: REDIRECT, scope, state: 'x', code_challenge: challenge, code_challenge_method: 'S256' });
  const page = await session.call('GET', `/oauth/authorize?${query}`, undefined, { accept: 'text/html' });
  const html = page.buf.toString();
  steps.authorize = page.status;
  const request = html.match(/name="request" value="([^"]+)"/)?.[1];
  const csrf = html.match(/name="csrf" value="([^"]+)"/)?.[1];
  if (!request) return { token: null, steps: { ...steps, error: html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 300) } };
  const decided = await fetch(`${root}/oauth/authorize`, {
    method: 'POST', redirect: 'manual',
    headers: { 'content-type': 'application/x-www-form-urlencoded', 'sec-fetch-site': 'same-origin', cookie: [...session.jar].map(([key, value]) => `${key}=${value}`).join('; ') },
    body: new URLSearchParams({ request, csrf: csrf.replace(/&amp;/g, '&'), decision: 'allow' }),
  });
  steps.consent = decided.status;
  const code = new URL(decided.headers.get('location') || 'http://x/').searchParams.get('code');
  const token = await raw(`${root}/oauth/token`, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ grant_type: 'authorization_code', code, code_verifier: verifier, client_id: clientId, redirect_uri: REDIRECT }) });
  steps.token = token.status;
  return { token: token.json?.access_token, refresh: token.json?.refresh_token, clientId, scope: token.json?.scope, steps, root };
}

/**
 * Connects to the new app's MCP server as a seeded user (consent goes through the SPA API).
 * @param {string} role Role suffix of the account.
 * @returns {Promise<{ token: string, steps: object }>} Access token and the status of each step.
 */
export async function newToken(role) {
  const steps = {};
  steps.metadata = (await raw(`${NEW_BASE}/api/oauth/authorization-server`, {})).status;
  const registered = await raw(`${NEW_BASE}/api/oauth/register`, { method: 'POST', headers: { 'content-type': 'application/json', accept: 'application/json' }, body: JSON.stringify({ client_name: 'flowrun', redirect_uris: [REDIRECT] }) });
  steps.register = registered.status;
  const clientId = registered.json?.client_id;
  const scope = SCOPE_ALL || registered.json?.scope;
  const { verifier, challenge } = pkce();
  const query = new URLSearchParams({ response_type: 'code', client_id: clientId, redirect_uri: REDIRECT, scope, state: 'x', code_challenge: challenge, code_challenge_method: 'S256' });
  const session = await newAs(role);
  const started = await session.call('GET', `/api/oauth/authorize?${query}`);
  steps.authorize = started.status;
  const location = started.headers.get('location') || '';
  const pendingId = new URL(location, NEW_BASE).searchParams.get('aanvraag');
  if (!pendingId) return { token: null, steps: { ...steps, error: location || started.buf.toString().slice(0, 300) } };
  steps.consentScreen = (await session.call('GET', `/api/ai-connector/requests/${pendingId}`)).status;
  const decided = await session.call('POST', `/api/ai-connector/requests/${pendingId}`, { decision: 'allow' });
  steps.consent = decided.status;
  const code = decided.json?.redirect ? new URL(decided.json.redirect).searchParams.get('code') : null;
  if (!code) return { token: null, steps: { ...steps, error: decided.buf.toString().slice(0, 300) } };
  const token = await raw(`${NEW_BASE}/api/oauth/token`, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded', accept: 'application/json' }, body: new URLSearchParams({ grant_type: 'authorization_code', code, code_verifier: verifier, client_id: clientId, redirect_uri: REDIRECT }) });
  steps.token = token.status;
  return { token: token.json?.access_token, refresh: token.json?.refresh_token, clientId, scope: token.json?.scope, steps, session };
}

let rpcId = 0;
/**
 * One JSON-RPC call on an MCP endpoint.
 * @param {string} url MCP address.
 * @param {string} token Bearer token.
 * @param {string} method JSON-RPC method.
 * @param {object} params Parameters.
 * @returns {Promise<{ status: number, json: any, text: string }>} Answer.
 */
export async function rpc(url, token, method, params = {}) {
  rpcId += 1;
  return raw(url, {
    method: 'POST',
    headers: { 'content-type': 'application/json', accept: 'application/json, text/event-stream', authorization: `Bearer ${token}`, 'mcp-protocol-version': '2025-06-18' },
    body: JSON.stringify({ jsonrpc: '2.0', id: rpcId, method, params }),
  });
}

export const OLD_MCP = `${OLD_BASE}/mcp`;
export const NEW_MCP = `${NEW_BASE}/api/mcp`;
