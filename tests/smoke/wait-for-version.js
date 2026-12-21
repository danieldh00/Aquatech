/**
 * Waits until the live environment runs the expected version (the server rolls out a new image within ~15 minutes)
 * and is not in maintenance mode. Exits with an error code when that does not happen within the waiting time.
 * Usage: SMOKE_BASE_URL=https://… EXPECTED_VERSION=1.17.3 HEALTH_API_TOKEN=… node wait-for-version.js
 */
const { liveIsAtLeast } = require('./version-compare');
const baseUrl = (process.env.SMOKE_BASE_URL || 'https://aquatech.den-hollander.com').replace(/\/+$/, '');
const expectedVersion = process.env.EXPECTED_VERSION || '';
const timeoutMinutes = Number(process.env.WAIT_TIMEOUT_MINUTES || 30);
const intervalSeconds = 20;
// Bearer token of the health API (Beheer > Systeem > Bewaking, Melding: TAK-0314); the public /api/health is gone.
const healthToken = process.env.HEALTH_API_TOKEN || '';

/**
 * Pauses for a number of milliseconds.
 * @param {number} milliseconds Length of the pause.
 * @returns {Promise<void>} Resolves after the pause.
 */
const sleep = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));

/**
 * Asks the health API (/health) and returns the outcome (never throws). In maintenance mode Laravel answers 503: that
 * counts as not ready yet.
 * @returns {Promise<{version: string, maintenance: boolean, error: string}>} Version, maintenance state and any error.
 */
async function readHealth() {
  try {
    const response = await fetch(`${baseUrl}/health`, { headers: { 'Cache-Control': 'no-cache', Authorization: `Bearer ${healthToken}` }, signal: AbortSignal.timeout(15000) });
    if (response.status === 503) return { version: '', maintenance: true, error: '' };
    if (!response.ok) return { version: '', maintenance: false, error: `HTTP ${response.status}` };
    const body = await response.json();
    return { version: String(body.version || ''), maintenance: false, error: '' };
  } catch (error) {
    return { version: '', maintenance: false, error: String(error.message || error) };
  }
}

/**
 * Waits in a loop until the expected version (or a newer one) runs.
 * @returns {Promise<void>} Resolves once the version matches.
 */
async function main() {
  if (!healthToken) {
    console.log('HEALTH_API_TOKEN ontbreekt: wachten op de versie overgeslagen (zet het secret, zie tests/smoke/README.md).');
    return;
  }
  const deadline = Date.now() + timeoutMinutes * 60 * 1000;
  let last = { version: '', maintenance: false, error: 'nog niet gevraagd' };
  while (Date.now() < deadline) {
    last = await readHealth();
    const versionOk = liveIsAtLeast(last.version, expectedVersion);
    if (!last.error && versionOk && !last.maintenance) {
      console.log(`Live draait versie ${last.version}.`);
      return;
    }
    console.log(`Wachten: live=${last.version || '?'} (verwacht ${expectedVersion || 'elke'}), onderhoud=${last.maintenance}${last.error ? `, fout=${last.error}` : ''}`);
    await sleep(intervalSeconds * 1000);
  }
  console.error(`Na ${timeoutMinutes} minuten draait live nog niet de verwachte versie ${expectedVersion} (laatst: ${last.version || '?'}${last.error ? `, ${last.error}` : ''}). Is de uitrol mislukt of teruggedraaid?`);
  process.exit(1);
}

main();
