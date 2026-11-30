// FU-18: het artikelscherm boekt een mutatie of inkoopprijs niet dubbel en houdt niet-opgeslagen invoer vast.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '..', '..', 'frontend', 'artikelen', 'artikelen.js'), 'utf8');

test('mutatie en inkoopprijs sturen een Idempotency-Key mee en zetten de knop uit tijdens het verzoek', () => {
  for (const route of ['/movements`', '/cost-prices`']) {
    const call = source.slice(source.indexOf(route) - 120, source.indexOf(route) + 160);
    assert.match(call, /Idempotency-Key/, `${route} heeft een sleutel`);
  }
  assert.strictEqual((source.match(/submitButton\.disabled = true/g) || []).length, 2);
  assert.strictEqual((source.match(/submitButton\.disabled = false/g) || []).length, 2);
});

test('renderItem vult het bewerkformulier niet opnieuw als er niet-opgeslagen invoer staat', () => {
  assert.match(source, /keepEdits = formElement\.dataset\.itemId === item\.id && formElement\.dataset\.dirty === '1'/);
  assert.match(source, /if \(!keepEdits\) fillEditForm\(formElement, item\)/);
});
