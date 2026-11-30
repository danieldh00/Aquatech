// Genereert src/database/row-types.js: één @typedef per databasetabel (kolomnamen en JavaScript-typen
// zoals de app ze ziet), uit een gemigreerd schema. Het datamodel voor de typecontrole; `npm run row-types`
// schrijft het bestand, test/typecheck.test.js controleert dat het bij het schema past.
// Gebruik: TEST_DATABASE_URL=postgres://… node tools/generate-row-types.js
const fs = require('fs');
const path = require('path');

const OUTPUT_FILE = path.join(__dirname, '..', 'src', 'database', 'row-types.js');

/** Het JavaScript-type dat de app van een PostgreSQL-kolomtype ziet (zie database/pg-types.js). */
const JS_TYPES = {
  uuid: 'string', text: 'string', 'character varying': 'string', date: 'string', jsonb: 'string', json: 'string',
  'timestamp with time zone': 'string', 'timestamp without time zone': 'string',
  bigint: 'number', integer: 'number', smallint: 'number', numeric: 'number', 'double precision': 'number', real: 'number', boolean: 'number',
  bytea: 'Buffer',
};

/**
 * Zet een tabelnaam om naar een typenaam: stock_items → StockItemsRow.
 * @param {string} table De tabelnaam.
 * @returns {string} De naam van het type.
 */
function typeNameOf(table) {
  return `${table.split('_').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join('')}Row`;
}

/**
 * Bouwt de inhoud van row-types.js uit het schema van een geopende database.
 * @param {object} db Een gemigreerde database (openDb()).
 * @returns {string} De bestandsinhoud.
 */
function buildRowTypes(db) {
  const rows = db.prepare(`SELECT table_name, column_name, data_type, is_nullable FROM information_schema.columns
    WHERE table_schema = current_schema() AND table_name <> 'schema_version' ORDER BY table_name, ordinal_position`).all();
  const tables = new Map();
  for (const row of rows) {
    if (!tables.has(row.table_name)) tables.set(row.table_name, []);
    tables.get(row.table_name).push(row);
  }
  const lines = [
    '// GEGENEREERD door tools/generate-row-types.js (npm run row-types): niet met de hand wijzigen.',
    '// Het datamodel voor de typecontrole: per tabel een rij zoals de app die uit de database leest',
    '// (BIGINT/NUMERIC = number, tijdstippen en jsonb = tekst, boolean = 1 of 0; zie database/pg-types.js).',
    '// Gebruik: `/** @type {import("../database/row-types").StockItemsRow} */` of `@param {import(…).InvoicesRow} row`.',
    '// @ts-check',
    '',
  ];
  for (const [table, columns] of tables) {
    lines.push('/**', ` * Een rij uit de tabel ${table}.`);
    lines.push(' * @typedef {{');
    for (const column of columns) {
      const base = JS_TYPES[column.data_type] || 'any';
      lines.push(` *   ${column.column_name}: ${column.is_nullable === 'YES' ? `${base}|null` : base},`);
    }
    lines.push(` * }} ${typeNameOf(table)}`, ' */', '');
  }
  lines.push('module.exports = {};', '');
  return lines.join('\n');
}

module.exports = { buildRowTypes, OUTPUT_FILE };

if (require.main === module) {
  const { openDb } = require('../src/database/db');
  const db = openDb();
  fs.writeFileSync(OUTPUT_FILE, buildRowTypes(db));
  console.log(`Geschreven: ${path.relative(process.cwd(), OUTPUT_FILE)}`);
  process.exit(0);
}
