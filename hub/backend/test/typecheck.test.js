// Bewaakt de stapsgewijze typecontrole (CLAUDE.md, "Typecontrole"): bestanden buiten
// tools/typecheck-baseline.json hebben `// @ts-check`, `tsc` vindt geen fouten en het
// gegenereerde datamodel (src/database/row-types.js) past bij het schema.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const typecheck = require('../tools/typecheck');
const { buildRowTypes, OUTPUT_FILE } = require('../tools/generate-row-types');
const { openDb } = require('../src/database/db');

const baseline = typecheck.readBaseline();
const allFiles = typecheck.listSourceFiles();

test('elk bestand buiten de uitzonderingslijst heeft // @ts-check', () => {
  const skipped = new Set(baseline);
  const missing = allFiles.filter((file) => !skipped.has(file) && !typecheck.hasPragma(file));
  assert.deepStrictEqual(missing, [], `Voeg // @ts-check toe (zie CLAUDE.md, "Typecontrole"):\n${missing.join('\n')}`);
});

test('de uitzonderingslijst bevat alleen bestaande bestanden zonder // @ts-check', () => {
  const existing = new Set(allFiles);
  assert.deepStrictEqual(baseline.filter((file) => !existing.has(file)), [], 'Verwijder bestaande-niet-meer bestanden uit tools/typecheck-baseline.json');
  assert.deepStrictEqual(baseline.filter((file) => typecheck.hasPragma(file)), [], 'Deze bestanden worden al gecontroleerd: haal ze uit tools/typecheck-baseline.json');
});

test('tsc vindt geen typefouten', { timeout: 120000 }, () => {
  const errors = typecheck.runTsc();
  assert.deepStrictEqual(errors, [], `Typefouten (npm run typecheck):\n${errors.join('\n')}`);
});

test('row-types.js past bij het schema', () => {
  const db = openDb();
  assert.strictEqual(fs.readFileSync(OUTPUT_FILE, 'utf8'), buildRowTypes(db), 'Draai npm run row-types en neem het bestand mee');
});
