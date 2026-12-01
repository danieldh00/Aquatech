// Omgevingsvariabelen (H-19): alles wat src/ uit de omgeving leest staat in src/config.js en foute waarden worden gemeld.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');
const { VARIABLES, readConfig, describeConfig } = require('../src/config');

/**
 * Geeft alle `.js`-bestanden onder een map terug.
 * @param {string} directory Map om te doorlopen.
 * @returns {string[]} Volledige paden.
 */
function listFiles(directory) {
  return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(directory, entry.name);
    if (entry.isDirectory()) return listFiles(full);
    return entry.name.endsWith('.js') ? [full] : [];
  });
}

test('elke omgevingsvariabele die src/ leest staat in config.js', () => {
  const known = new Set(VARIABLES.map((variable) => variable.name));
  // Alleen ontwikkelen/testen of platformvariabelen die niet voor de app zelf zijn.
  const outside = new Set(['NODE_TEST_CONTEXT', 'TEST_DATABASE_URL', 'TEST_DB_TEMPLATE', 'PATH', 'HOME']);
  const missing = new Set();
  for (const file of listFiles(path.join(__dirname, '..', 'src'))) {
    if (file.endsWith(`${path.sep}config.js`)) continue;
    const source = fs.readFileSync(file, 'utf8');
    // Direct gelezen (`env.NAAM`) en, in settings.js, de startwaarden die via `env: 'NAAM'` lopen.
    const pattern = file.endsWith(`${path.sep}settings.js`) ? /\benv: '([A-Z][A-Z0-9_]{3,})'/g : /\b(?:process\.)?env(?:\.|\[')([A-Z][A-Z0-9_]{3,})\b/g;
    for (const match of source.matchAll(pattern)) {
      if (!known.has(match[1]) && !outside.has(match[1])) missing.add(match[1]);
    }
  }
  assert.deepStrictEqual([...missing], [], 'Voeg de variabele toe aan VARIABLES in src/config.js (met uitleg) en aan .env.example als hij bedoeld is voor de beheerder.');
});

test('foute waarden worden gemeld in plaats van stil genegeerd', () => {
  const result = readConfig({ PORT: 'abc', PG_POOL_SIZE: '99', PG_TENANT_RLS: ' 0', MULTITENANCY: 'ja', AI_DAILY_LIMIT: 'abc', WARM_UP: '0', DATABASE_URL: '' });
  assert.deepStrictEqual(result.problems.map((problem) => [problem.name, problem.fatal]).sort(), [['AI_DAILY_LIMIT', false], ['MULTITENANCY', false], ['PG_POOL_SIZE', false], ['PG_TENANT_RLS', false], ['PORT', true]]);
  assert.deepStrictEqual(result.set.sort(), ['AI_DAILY_LIMIT', 'MULTITENANCY', 'PG_POOL_SIZE', 'PG_TENANT_RLS', 'PORT', 'WARM_UP']);
});

test('een geldige omgeving geeft geen problemen', () => {
  assert.deepStrictEqual(readConfig({ PORT: '3300', PG_POOL_SIZE: '0', ADMIN_TOTP_REQUIRED: '1' }).problems, []);
  assert.deepStrictEqual(readConfig({}).problems, []);
});

test('de logregel toont nooit geheimen, paden of adressen', () => {
  const line = describeConfig({ PORT: '3300', DATABASE_URL: 'postgres://u:geheim@db/x', DATA_DIR: '/data', AQUATECH_MASTER_KEY: 'abc', WARM_UP: '0' });
  assert.ok(line.includes('PORT=3300') && line.includes('WARM_UP=0'));
  assert.ok(!line.includes('geheim') && !line.includes('/data') && !line.includes('abc'));
  assert.strictEqual(describeConfig({}), 'Configuratie: alleen standaardwaarden');
});
