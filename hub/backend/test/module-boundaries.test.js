// Modulegrenzen (H-06): geen nieuwe verbinding tussen mappen onder src/ zonder bewuste keuze.
// Zie tools/module-boundaries.js; de bestaande verbindingen staan in tools/module-boundaries-baseline.json.
const test = require('node:test');
const assert = require('node:assert');
const { scanEdges, readBaseline } = require('../tools/module-boundaries');

test('er komt geen nieuwe afhankelijkheid tussen backendmappen bij', () => {
  const baseline = new Set(readBaseline());
  const current = scanEdges();
  assert.deepStrictEqual(current.filter((edge) => !baseline.has(edge)), [],
    'Nieuwe verbinding tussen twee mappen. Is dit bewust? Geef de reden in de PR en werk de lijst bij met node tools/module-boundaries.js --update. Liever de gedeelde code verplaatsen of via ctx doorgeven.');
  assert.deepStrictEqual([...baseline].filter((edge) => !current.includes(edge)), [],
    'Deze verbinding bestaat niet meer: werk de baseline bij (node tools/module-boundaries.js --update).');
});

test('de controle herkent een verbinding naar een andere map', () => {
  const path = require('path');
  const { edgesOf } = require('../tools/module-boundaries');
  const file = path.join(__dirname, '..', 'src', 'verkoop', 'proef.js');
  assert.deepStrictEqual(edgesOf(file, "const a = require('../webshop/x');\nconst b = require('./y');\nconst c = require('../paths');"), ['verkoop->webshop']);
});
