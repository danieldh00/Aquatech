// Part 5 helpers: one browser context per role with the API session cookies, and a recorder for responses and errors.
import { createRequire } from 'module';
import { newAs } from '../lib/login.mjs';
import { SPA_ORIGIN } from '../lib/env.mjs';

const require = createRequire(import.meta.url);
export const { chromium } = require('playwright');

/**
 * Opens a page logged in as a seeded role.
 * @param {import('playwright').Browser} browser Browser.
 * @param {string} role Role suffix.
 * @returns {Promise<{page: import('playwright').Page, events: object}>} Page plus recorder.
 */
export async function pageAs(browser, role) {
  const api = await newAs(role);
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, acceptDownloads: true });
  await context.addCookies([...api.jar].map(([name, value]) => ({ name, value, domain: 'localhost', path: '/' })));
  const page = await context.newPage();
  const events = { api: [], errors: [], console: [], reset() { this.api = []; this.errors = []; this.console = []; } };
  page.on('response', (response) => {
    const url = new URL(response.url());
    if (!url.pathname.startsWith('/api/')) return;
    events.api.push({ m: response.request().method(), p: url.pathname + url.search, s: response.status() });
  });
  page.on('pageerror', (error) => events.errors.push(String(error.message).slice(0, 160)));
  page.on('console', (message) => { if (message.type() === 'error' && !/Failed to load resource/.test(message.text())) events.console.push(message.text().slice(0, 160)); });
  return { page, events, context };
}

/**
 * Opens a route and waits for the network to settle.
 * @param {import('playwright').Page} page Page.
 * @param {string} route Path inside the SPA.
 */
export async function open(page, route) {
  await page.goto(`${SPA_ORIGIN}/app${route}`, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {});
  await page.waitForTimeout(400);
}

/**
 * Summary of write calls and failures in a recorder.
 * @param {object} events Recorder.
 * @returns {string} Short text.
 */
export function summary(events) {
  const writes = events.api.filter((call) => call.m !== 'GET').map((call) => `${call.m} ${call.p.split('?')[0]} ${call.s}`);
  const bad = events.api.filter((call) => call.s >= 400).map((call) => `${call.m} ${call.p.split('?')[0]} ${call.s}`);
  return `writes[${[...new Set(writes)].join('; ')}] bad[${[...new Set(bad)].join('; ')}] pageerr[${events.errors.join('|')}]`;
}
