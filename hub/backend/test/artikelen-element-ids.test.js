// Elk element dat de scripts van Artikelen met $('#id') opzoeken staat ook in index.html: een hernoemd id liet het artikelscherm
// bij het openen van een artikel stuklopen (en dus de subartikelen verdwijnen).
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');

const DIR = path.join(__dirname, '..', '..', 'frontend', 'artikelen');

test('alle $(\'#id\')-zoekacties in frontend/artikelen vinden een element in index.html of in het script zelf', () => {
  const html = fs.readFileSync(path.join(DIR, 'index.html'), 'utf8');
  const scripts = fs.readdirSync(DIR).filter((file) => file.endsWith('.js')).map((file) => [file, fs.readFileSync(path.join(DIR, file), 'utf8')]);
  const known = new Set([...html.matchAll(/id="([^"]+)"/g)].map((match) => match[1]));
  for (const [, source] of scripts) for (const match of source.matchAll(/id="([A-Za-z0-9_-]+)"/g)) known.add(match[1]);
  const missing = [];
  for (const [file, source] of scripts) {
    for (const match of source.matchAll(/\$\('#([A-Za-z0-9_-]+)'/g)) if (!known.has(match[1])) missing.push(`${file}: #${match[1]}`);
  }
  assert.deepStrictEqual(missing, []);
});
