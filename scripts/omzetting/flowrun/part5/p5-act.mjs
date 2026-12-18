// Click helpers for part 5.
import { summary } from './p5-lib.mjs';
/**
 * Runs an action in the page and returns what the API saw.
 * @param {{page: object, events: object}} session Session.
 * @param {Function} action Async action using the page.
 * @returns {Promise<{writes: object[], bad: object[], errors: string[], text: string, threw: string}>} Outcome.
 */
export async function act(session, action) {
  const { page, events } = session;
  events.reset();
  await page.waitForTimeout(1500);
  let threw = '';
  try { await action(page); } catch (error) { threw = String(error.message).split('\n')[0].slice(0, 120); }
  await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
  await page.waitForTimeout(500);
  // A 429 is the shared throttle, not the app: wait and report so the caller can retry.
  const throttled = events.api.some((call) => call.s === 429);
  return {
    writes: events.api.filter((call) => call.m !== 'GET'),
    reads: events.api.filter((call) => call.m === 'GET'),
    bad: events.api.filter((call) => call.s >= 400 && call.s !== 429),
    throttled,
    errors: [...events.errors, ...events.console],
    threw,
    text: summary(events),
  };
}

/** Like act, but waits and runs again (up to 4 times) after a 429 from the shared throttle. */
export async function actRetry(session, action) {
  let outcome = await act(session, action);
  for (let attempt = 0; outcome.throttled && attempt < 4; attempt++) {
    await new Promise((resolve) => setTimeout(resolve, 40000));
    await session.page.reload({ waitUntil: 'networkidle' }).catch(() => {});
    outcome = await act(session, action);
  }
  return outcome;
}

/**
 * Verdict from an outcome: same when there is at least `minWrites` successful write and nothing failed.
 * @param {object} outcome From act().
 * @param {number} minWrites Needed successful writes.
 * @returns {[string, string]} Verdict and evidence.
 */
export function judge(outcome, minWrites = 1) {
  const okWrites = outcome.writes.filter((call) => call.s < 400);
  if (outcome.threw) return ['different', `click failed: ${outcome.threw}; ${outcome.text}`];
  if (outcome.bad.length) return ['different', `API error: ${outcome.bad.map((call) => `${call.m} ${call.p.split('?')[0]} ${call.s}`).join(', ')}; ${outcome.errors.join('|')}`];
  if (outcome.errors.length) return ['different', `page error: ${outcome.errors.join('|')}`];
  if (okWrites.length < minWrites) return ['different', `no write call after click (${outcome.text})`];
  return ['same', `click ok: ${okWrites.map((call) => `${call.m} ${call.p.split('?')[0]} ${call.s}`).join(', ')}`];
}

/** Clicks the first visible button with exactly this text. */
export async function clickButton(page, name, index = 0) {
  const button = page.getByRole('button', { name, exact: true }).nth(index);
  await button.waitFor({ state: 'visible', timeout: 5000 });
  await button.click({ timeout: 5000 });
}
