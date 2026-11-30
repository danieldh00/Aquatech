// Aparte databaserol voor de draaiende app (aanvalsanalyse 1.50.4, AV-11): met DATABASE_MIGRATE_URL migreert de app bij
// de start als eigenaar en draait daarna met een rol die alleen gegevens mag lezen en schrijven. Zo kan een SQL-injectie
// geen tabellen weggooien, de RLS niet uitzetten en geen rollen maken. Alleen met TEST_DATABASE_URL (als superuser).
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const crypto = require('crypto');
const { openDatabase } = require('../src/database/db');
const { PgDatabase, bridgeFor } = require('../src/database/pgdb');
const { createStore } = require('../src/platform/store');
const { withScope, limitTo, asSystem } = require('../src/database/tenant-scope');

const URL_ = process.env.TEST_DATABASE_URL;
const needPg = { skip: !URL_ && 'zet TEST_DATABASE_URL voor tests tegen PostgreSQL' };
const cleanups = [];
after(() => { for (const cleanup of cleanups.reverse()) cleanup(); });

/**
 * Maakt een inlogrol voor de draaiende app zoals servertaak 021 dat op de server doet (lid van aquatech_app, mag
 * verbinden en schema's maken) en geeft de verbindings-URL ervan.
 * @returns {{ role: string, url: string }} De rolnaam en de URL met die rol.
 */
function createRuntimeRole() {
  const role = `aqt_rt_${crypto.randomBytes(5).toString('hex')}`;
  const password = crypto.randomBytes(12).toString('hex');
  const admin = new PgDatabase(bridgeFor(URL_), 'public');
  const database = admin.prepare('SELECT current_database() AS name').get().name;
  admin.exec(`DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'aquatech_app') THEN CREATE ROLE aquatech_app NOLOGIN NOBYPASSRLS; END IF;
  END $$`);
  admin.exec(`CREATE ROLE ${role} LOGIN NOSUPERUSER NOCREATEROLE NOCREATEDB NOBYPASSRLS NOINHERIT PASSWORD '${password}'`);
  admin.exec(`GRANT aquatech_app TO ${role}`);
  admin.exec(`GRANT CONNECT, CREATE ON DATABASE "${database}" TO ${role}`);
  const parsed = new URL(URL_);
  parsed.username = role;
  parsed.password = password;
  return { role, url: parsed.toString(), admin, database };
}

/**
 * Opent een app-database met een eigen runtimerol en een vers schema, en ruimt alles na de test op.
 * @returns {{ db: object, role: string, schema: string, url: string }} De database (als runtimerol), de rol, het schema en de URL.
 */
function openWithRuntimeRole() {
  const { role, url, admin, database } = createRuntimeRole();
  const schema = `aqt_test_rt_${crypto.randomBytes(6).toString('hex')}`;
  const db = openDatabase({ DATABASE_URL: url, DATABASE_MIGRATE_URL: URL_, DATABASE_SCHEMA: schema });
  cleanups.push(() => {
    admin.exec(`DROP SCHEMA IF EXISTS "${schema}" CASCADE`);
    admin.exec(`REVOKE ALL ON DATABASE "${database}" FROM ${role}`);
    admin.exec(`DROP OWNED BY ${role}`);
    admin.exec(`DROP ROLE IF EXISTS ${role}`);
  });
  return { db, role, schema, url };
}

/**
 * Verwacht dat een opdracht van de database geweigerd wordt omdat de rol er geen recht op heeft.
 * @param {Function} action De opdracht.
 * @param {string} label Wat er geprobeerd wordt (voor de foutmelding).
 * @returns {void}
 */
function assertRefused(action, label) {
  assert.throws(action, (error) => /permission denied|must be owner|must be superuser|must have|insufficient privilege/i.test(error.message), `${label} moet geweigerd worden`);
}

test('runtimerol: de app werkt, maar mag geen tabellen, RLS of rollen wijzigen', needPg, () => {
  const { db, role } = openWithRuntimeRole();
  assert.strictEqual(db.prepare('SELECT current_user AS name').get().name, role, 'de app draait als runtimerol, niet als eigenaar');
  assert.strictEqual(db.tenantRls, true, 'de afscherming per organisatie blijft actief');
  const store = createStore(db);
  const tenantId = store.ensureTenant().id;
  assert.ok(tenantId, 'lezen en schrijven werkt');

  assertRefused(() => db.exec('DROP TABLE settings'), 'DROP TABLE');
  assertRefused(() => db.exec('ALTER TABLE settings DISABLE ROW LEVEL SECURITY'), 'RLS uitzetten');
  assertRefused(() => db.exec('ALTER TABLE settings ADD COLUMN gekaapt TEXT'), 'kolom toevoegen');
  assertRefused(() => db.exec('DROP POLICY aquatech_tenant ON settings'), 'policy verwijderen');
  assertRefused(() => db.exec("CREATE ROLE aqt_gekaapt LOGIN PASSWORD 'x'"), 'rol maken');
  assertRefused(() => db.exec('TRUNCATE settings'), 'TRUNCATE');
});

test('runtimerol: een verzoek ziet alleen de eigen organisatie, ook na RESET ROLE nooit als eigenaar', needPg, () => {
  const { db, role } = openWithRuntimeRole();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  const other = store.createTenant({ slug: `rt${crypto.randomBytes(3).toString('hex')}`, name: 'Ander BV' }).tenant.id;
  const insert = db.prepare("INSERT INTO settings (tenant_id, key, value, updated_at) VALUES (?, 'rtTest', ?, ?)");
  const now = new Date().toISOString();
  insert.run(main, 'hoofd', now);
  insert.run(other, 'ander', now);
  /**
   * De testwaarden die deze verbinding nu ziet.
   * @returns {string[]} De waarden, op volgorde.
   */
  const values = () => db.prepare("SELECT value FROM settings WHERE key = 'rtTest' ORDER BY value").all().map((row) => row.value);
  assert.deepStrictEqual(values(), ['ander', 'hoofd'], 'systeemwerk ziet alle organisaties');
  withScope(() => {
    limitTo([other]);
    assert.deepStrictEqual(values(), ['ander']);
    assert.deepStrictEqual(asSystem(values), ['ander', 'hoofd']);
    // Een injectie die de rol terugzet, komt uit bij de runtimerol en niet bij de eigenaar.
    db.exec('BEGIN');
    try {
      db.exec('RESET ROLE');
      assert.strictEqual(db.prepare('SELECT current_user AS name').get().name, role);
      assertRefused(() => db.exec('DROP TABLE settings'), 'DROP TABLE na RESET ROLE');
    } finally {
      db.exec('ROLLBACK');
    }
  });
});

test('runtimerol: een nieuwe tabel uit een migratie is meteen bereikbaar (rechten en policy bij elke start)', needPg, () => {
  const { schema, url } = openWithRuntimeRole();
  const owner = new PgDatabase(bridgeFor(URL_), schema);
  owner.exec('CREATE TABLE extra_test (id UUID PRIMARY KEY, tenant_id UUID NOT NULL)');
  const reopened = openDatabase({ DATABASE_URL: url, DATABASE_MIGRATE_URL: URL_, DATABASE_SCHEMA: schema });
  const policy = owner.prepare("SELECT count(*)::int AS count FROM pg_policies WHERE schemaname = current_schema() AND tablename = 'extra_test' AND policyname = 'aquatech_runtime'").get();
  assert.deepStrictEqual(policy, { count: 1 }, 'de nieuwe tabel krijgt de policy van de runtimerol');
  assert.ok(owner.prepare("SELECT relrowsecurity AS enabled FROM pg_class WHERE oid = 'extra_test'::regclass").get().enabled, 'en RLS staat aan');
  reopened.prepare('INSERT INTO extra_test (id, tenant_id) VALUES (?, ?)').run(crypto.randomUUID(), crypto.randomUUID());
  assert.deepStrictEqual(reopened.prepare('SELECT count(*)::int AS count FROM extra_test').get(), { count: 1 }, 'systeemwerk leest en schrijft de nieuwe tabel');
});

test('runtimerol zonder lidmaatschap van aquatech_app: de app start niet (geen stil wegvallen van de afscherming)', needPg, () => {
  const { role, url, admin, database } = createRuntimeRole();
  admin.exec(`REVOKE aquatech_app FROM ${role}`);
  const schema = `aqt_test_rt_${crypto.randomBytes(6).toString('hex')}`;
  cleanups.push(() => {
    admin.exec(`DROP SCHEMA IF EXISTS "${schema}" CASCADE`);
    admin.exec(`REVOKE ALL ON DATABASE "${database}" FROM ${role}`);
    admin.exec(`DROP OWNED BY ${role}`);
    admin.exec(`DROP ROLE IF EXISTS ${role}`);
  });
  assert.throws(() => openDatabase({ DATABASE_URL: url, DATABASE_MIGRATE_URL: URL_, DATABASE_SCHEMA: schema }), /geen lid van aquatech_app/);
});

test('zonder DATABASE_MIGRATE_URL werkt alles zoals voorheen (de app is zelf eigenaar)', needPg, () => {
  const schema = `aqt_test_rt_${crypto.randomBytes(6).toString('hex')}`;
  const admin = new PgDatabase(bridgeFor(URL_), 'public');
  cleanups.push(() => admin.exec(`DROP SCHEMA IF EXISTS "${schema}" CASCADE`));
  const db = openDatabase({ DATABASE_URL: URL_, DATABASE_SCHEMA: schema });
  const current = db.prepare('SELECT current_user AS name').get().name;
  assert.strictEqual(admin.prepare('SELECT current_user AS name').get().name, current);
  assert.ok(createStore(db).ensureTenant().id);
});
