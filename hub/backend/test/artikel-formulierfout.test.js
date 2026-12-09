// De foutmelding van het artikelformulier staat onderaan het formulier; het blok Afbeelding in hetzelfde formulier heeft een eigen .err.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');

const DIR = path.join(__dirname, '..', '..', 'frontend', 'artikelen');

test('formulierfouten van #edit-form komen niet in het foutvak van het blok Afbeelding', () => {
  const source = fs.readFileSync(path.join(DIR, 'artikelen.js'), 'utf8');
  assert.ok(!/\$\('\.err', editForm\)/.test(source), 'gebruik :scope > .err voor de fout van het artikelformulier');
  assert.ok(source.includes("$(':scope > .err', editForm)"));
});
