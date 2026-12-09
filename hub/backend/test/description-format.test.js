// Opmaak van de webshoptekst van een artikel (frontend/shared/description-format.js): koppen, vet, lijsten en oude teksten.
const test = require('node:test');
const assert = require('node:assert');
const path = require('path');
const { FRONTEND_DIR } = require('../src/paths');

const DescriptionFormat = require(path.join(FRONTEND_DIR, 'shared', 'description-format.js'));

test('kop, vet en lijst worden opgemaakt', () => {
  const html = DescriptionFormat.toHtml('Een **sterke** pomp.\n\n## Kenmerken\n* Stil\n- Zuinig\n• Robuust');
  assert.strictEqual(html, '<p>Een <strong>sterke</strong> pomp.</p>\n<h3>Kenmerken</h3>\n<ul><li>Stil</li><li>Zuinig</li><li>Robuust</li></ul>');
});

test('een lijst direct onder een kopregel zonder lege regel werkt ook', () => {
  assert.strictEqual(DescriptionFormat.toHtml('## Technisch\n* 230 V\n* 13 A'), '<h3>Technisch</h3>\n<ul><li>230 V</li><li>13 A</li></ul>');
});

test('oude teksten blijven zoals ze waren en HTML wordt onschadelijk gemaakt', () => {
  assert.strictEqual(DescriptionFormat.toHtml('Regel een\nRegel twee\n\nNieuwe alinea <b>'), '<p>Regel een<br>Regel twee</p>\n<p>Nieuwe alinea &lt;b&gt;</p>');
  assert.strictEqual(DescriptionFormat.toHtml(''), '');
  assert.strictEqual(DescriptionFormat.toHtml('**niet af'), '<p>**niet af</p>');
});

test('toPlain haalt alleen de opmaaktekens weg', () => {
  assert.strictEqual(DescriptionFormat.toPlain('## Kop\nEen **sterke** pomp'), 'Kop\nEen sterke pomp');
  assert.strictEqual(DescriptionFormat.toPlain('## Kop\n* Stil\n- Zuinig'), 'Kop\n\u2022 Stil\n\u2022 Zuinig');
});
