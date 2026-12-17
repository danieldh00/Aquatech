// The checkout form fits a phone (Melding: TAK-0180): the house number / addition row of the address lookup must be able
// to shrink. A plain `1fr` column never gets narrower than the input inside it, which made the whole form 460-530 px wide
// at a 375 px viewport. Measured in Chromium; this test guards the rule in the stylesheet that fixed it.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const CSS = fs.readFileSync(path.join(__dirname, '..', 'src', 'webshop', 'storefront.css'), 'utf8');

test('afrekenen: de rij huisnummer/toevoeging kan smaller worden dan de invoervelden (geen horizontaal scrollen op een telefoon)', () => {
  const rule = /\.address-lookup\s*\{([^}]*)\}/.exec(CSS);
  assert.ok(rule, 'the .address-lookup rule exists');
  const columns = /grid-template-columns:\s*([^;]+);/.exec(rule[1]);
  assert.ok(columns, 'the row is a grid');
  for (const column of columns[1].trim().split(/\s+(?![^(]*\))/)) {
    assert.match(column, /^minmax\(0,\s*\d*fr\)$/, `column "${column}" must be able to shrink to 0`);
  }
  assert.match(CSS, /\.address-lookup input\s*\{[^}]*min-width:\s*0/, 'the inputs may shrink too');
});
