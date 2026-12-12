// Test van artikelen/collapsible.js: alle blokken van het artikelscherm krijgen het inklapgedrag, standaard dicht en zonder bewaarde keuze.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const folder = path.join(__dirname, '..', '..', 'frontend', 'artikelen');
const script = fs.readFileSync(path.join(folder, 'collapsible.js'), 'utf8');
const page = fs.readFileSync(path.join(folder, 'index.html'), 'utf8');

test('de blokken worden gevonden op structuur, niet uit een vaste lijst van drie', () => {
  assert.match(script, /section\.card-form/);
  assert.match(script, /fieldset\.item-group/);
});

test('een blok staat standaard dicht en de keuze wordt niet bewaard', () => {
  assert.doesNotMatch(script, /localStorage/);
  assert.match(script, /needsAttention/);
});

test('elke kaart in het artikelscherm heeft een kop om op te klikken', () => {
  const view = page.slice(page.indexOf('<div id="v-item"'));
  const sections = view.match(/<section class="card-form"[^>]*id="[^"]+"[^>]*>\s*(<div class="tx-detail-head">)?<h3/g) || [];
  assert.ok(sections.length >= 10, `gevonden: ${sections.length}`);
});
