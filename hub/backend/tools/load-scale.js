// @ts-check
// Vult een testomgeving met veel extra rijen voor de lastmeting (H-08): per tabel wordt een bestaande rij van de omgeving
// als sjabloon gekopieerd met een nieuw id, een uniek nummer/code/gebruikersnaam en een oplopend tijdstip terug in de tijd.
// Alles gebeurt met één `INSERT … SELECT … generate_series` per tabel in het testschema, nooit in productie.

/** Aantal extra rijen per tabel voor elke schaal. */
const SCALES = {
  klein: { stock_items: 0, stock_movements: 0, web_orders: 0, audit: 0, history: 0, users: 0 },
  middel: { stock_items: 1000, stock_movements: 10000, web_orders: 4000, audit: 6000, history: 2000, users: 1000 },
  groot: { stock_items: 5000, stock_movements: 50000, web_orders: 20000, audit: 30000, history: 10000, users: 5000 },
};

/** Kolommen die per kopie een eigen waarde krijgen (de rest wordt van de sjabloonrij overgenomen). */
const UNIQUE_EXPRESSIONS = {
  stock_items: { code: "t.code || '-' || g.n", ean: 'NULL' },
  web_orders: { number: "t.number || '-' || g.n" },
  users: { username: "t.username || '-' || g.n", email: "g.n || '.' || COALESCE(t.email, 'x@example.test')" },
};

/** Kolommen met een tijdstip: elke kopie ligt g.n minuten eerder dan de sjabloonrij. */
const TIMESTAMP_COLUMNS = new Set(['created_at', 'updated_at']);

/**
 * Bouwt de INSERT … SELECT voor één tabel op basis van de kolommen in het schema.
 * @param {string} table Tabelnaam (uit SCALES, dus een vaste lijst).
 * @param {{ column_name: string, data_type: string }[]} columns Kolommen van de tabel.
 * @returns {string} De SQL met twee parameters: tenant-id en aantal rijen.
 */
function buildInsert(table, columns) {
  const overrides = UNIQUE_EXPRESSIONS[table] || {};
  const names = columns.map((column) => column.column_name);
  const values = columns.map((column) => {
    const name = column.column_name;
    if (name === 'id') return 'gen_random_uuid()';
    if (Object.prototype.hasOwnProperty.call(overrides, name)) return overrides[name];
    if (TIMESTAMP_COLUMNS.has(name) && column.data_type.startsWith('timestamp')) return `t.${name} - (g.n || ' minutes')::interval`;
    return `t.${name}`;
  });
  return `INSERT INTO ${table} (${names.join(', ')})
    SELECT ${values.join(', ')}
    FROM (SELECT * FROM ${table} WHERE tenant_id = ?::uuid ORDER BY id LIMIT 1) t
    CROSS JOIN generate_series(1, ?::int) AS g(n)`;
}

/**
 * Voegt extra rijen toe aan een testomgeving.
 * @param {any} db De database (synchrone interface).
 * @param {string} tenantId De testomgeving.
 * @param {string} scale `klein`, `middel` of `groot`.
 * @returns {Record<string, number>} Aantal toegevoegde rijen per tabel (0 als er geen sjabloonrij was).
 */
function inflate(db, tenantId, scale) {
  const plan = SCALES[scale];
  if (!plan) throw new Error(`Onbekende schaal "${scale}" (kies klein, middel of groot).`);
  const added = {};
  for (const [table, count] of Object.entries(plan)) {
    added[table] = 0;
    if (!count) continue;
    const columns = db.prepare('SELECT column_name, data_type FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? ORDER BY ordinal_position').all(table);
    const template = db.prepare(`SELECT 1 AS found FROM ${table} WHERE tenant_id = ?::uuid LIMIT 1`).get(tenantId);
    if (!template) continue;
    db.prepare(buildInsert(table, columns)).run(tenantId, count);
    added[table] = count;
  }
  return added;
}

module.exports = { inflate, buildInsert, SCALES };
