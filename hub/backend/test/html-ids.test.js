// Elke pagina van de frontend heeft unieke id's: bij een dubbele id schrijft getElementById altijd in het eerste element (audit FU-02).
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');
const { FRONTEND_DIR } = require('../src/paths');

/**
 * Zoekt alle index.html-bestanden onder de frontend (zonder vendor).
 * @param {string} dir De map om te doorzoeken.
 * @returns {string[]} De paden van de gevonden bestanden.
 */
function pagesIn(dir) {
  const found = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    if (entry.name === 'vendor' || entry.name === 'node_modules') continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) found.push(...pagesIn(full));
    else if (entry.name.endsWith('.html')) found.push(full);
  }
  return found;
}

test('geen enkele pagina heeft een dubbele id', () => {
  const problems = [];
  for (const file of pagesIn(FRONTEND_DIR)) {
    const html = fs.readFileSync(file, 'utf8').replace(/<!--[\s\S]*?-->/g, '').replace(/<script[\s\S]*?<\/script>/g, '');
    const seen = new Set();
    const doubles = new Set();
    for (const match of html.matchAll(/<[a-z][^>]*?\sid="([^"$]+)"/g)) {
      if (seen.has(match[1])) doubles.add(match[1]);
      seen.add(match[1]);
    }
    if (doubles.size) problems.push(`${path.relative(FRONTEND_DIR, file)}: ${[...doubles].join(', ')}`);
  }
  assert.deepStrictEqual(problems, []);
});
