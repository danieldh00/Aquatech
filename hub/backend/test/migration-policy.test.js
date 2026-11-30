// Migratiebeleid (structurele hiaten H-03): elke migratie moet door de vorige app-versie te lezen zijn (eerst toevoegen,
// later pas verwijderen: expand/contract). Een nieuwe migratie na de vaste grens hieronder mag dus niets verwijderen of
// hernoemen, tenzij ze dat expres meldt met `-- contract: <waarom>` (de oude versie gebruikt het dan niet meer).

const test = require('node:test');
const assert = require('node:assert');
const { PG_MIGRATIONS } = require('../src/database/pgschema');

// Aantal migraties op het moment dat dit beleid inging; alleen de latere worden gecontroleerd.
const POLICY_STARTS_AFTER = 96;
const DESTRUCTIVE = /\b(DROP\s+(TABLE|COLUMN|SCHEMA)|RENAME\s+(TO|COLUMN)|ALTER\s+COLUMN\s+\S+\s+(SET\s+NOT\s+NULL|TYPE))\b/i;

test('migratiebeleid: nieuwe migraties verwijderen of hernoemen niets zonder expliciete -- contract: melding', () => {
  const offenders = [];
  PG_MIGRATIONS.slice(POLICY_STARTS_AFTER).forEach((sql, index) => {
    if (DESTRUCTIVE.test(sql) && !/--\s*contract:\s*\S/.test(sql)) offenders.push(POLICY_STARTS_AFTER + index);
  });
  assert.deepStrictEqual(offenders, [], `Migratie(s) op positie ${offenders.join(', ')} verwijderen/hernoemen iets of maken een kolom strenger zonder "-- contract: <reden>" (zie CLAUDE.md, Migratiebeleid).`);
});

test('migratiebeleid: het beleidsgrens-getal klopt met de lijst (een korter geworden lijst is een fout)', () => {
  assert.ok(PG_MIGRATIONS.length >= POLICY_STARTS_AFTER);
});
