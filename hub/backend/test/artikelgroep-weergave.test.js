// Bewaakt de weergave van een artikelgroep: opties met waarden, geen terugval op de oude samenvoegmethode.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');

const DIR = path.join(__dirname, '..', '..', 'frontend', 'artikelen');
const FORBIDDEN = ['drie kenmerken', 'één kenmerk', 'elk kenmerk', 'Samenvoeging ongedaan maken', 'v-unmerge', 'variabel artikel', 'hoofdartikel'];

test('het artikelscherm toont geen oude samenvoegknop of verboden woorden', () => {
  const found = [];
  for (const file of ['index.html', 'artikelen.js']) {
    const source = fs.readFileSync(path.join(DIR, file), 'utf8');
    for (const text of FORBIDDEN) if (source.includes(text)) found.push(`${file}: ${text}`);
  }
  assert.deepStrictEqual(found, []);
});

test('de artikelgroep noemt zijn kenmerken opties', () => {
  const html = fs.readFileSync(path.join(DIR, 'index.html'), 'utf8');
  assert.ok(html.includes('+ Optie</button>'));
  assert.ok(html.includes('Opties bijwerken</button>'));
});
