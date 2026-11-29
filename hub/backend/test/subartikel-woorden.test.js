// De hernoeming naar artikelgroep/subartikel mag geen zichtbare tekst, CSS-regel of DOM-eigenschap hebben geraakt (audit FU-19).
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');
const { FRONTEND_DIR } = require('../src/paths');

/**
 * Leest een bestand uit de frontend.
 * @param {string} relative Pad onder de frontend.
 * @returns {string} De inhoud.
 */
const read = (relative) => fs.readFileSync(path.join(FRONTEND_DIR, relative), 'utf8');

test('zichtbare tekst zegt subartikel, nooit subItem', () => {
  const texts = [read('artikelen/artikelen.js'), read('shared/article-picker.js'), fs.readFileSync(path.join(__dirname, '../src/mcp/mcp-tools.js'), 'utf8')].join('\n');
  assert.doesNotMatch(texts, /subItemen|subItem\$\{|maat\/subItem|'subItem'|\(subItem\)['`]|artikel, subItem/);
});

test('de CSS-regel en de controle op een verborgen formulier gebruiken de bestaande namen', () => {
  assert.match(read('artikelen/artikelen.css'), /tr\.articleGroup/);
  assert.doesNotMatch(read('artikelen/artikelen.css'), /tr\.parent/);
  assert.doesNotMatch(read('artikelen/artikelen.js'), /offsetGroup/);
});
