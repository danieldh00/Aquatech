// PostgreSQL als database, met een synchrone interface: db.prepare(sql).get/all/run(...)
// en db.exec(sql). Alle code in store.js, quotes.js enz. schrijft SQL met ?-parameters.
//
// Hoe: een werkthread (pgdb-worker.js) houdt de verbinding open; de
// hoofdthread geeft een query door en wacht met Atomics.wait tot het antwoord
// er is. Elke query is daardoor blokkerend; alle queries
// lopen na elkaar over één verbinding, dus transacties lopen nooit door elkaar.
//
// Daarnaast heeft de database een asynchrone kant (db.async, async-db.js en
// pg-pool.js): losse queries over een pool van verbindingen, zonder de
// hoofdthread stil te zetten.
//
// SQL schrijft de code met ?-parameters ; die worden hier
// omgezet naar $1, $2, ... Verschillen bij JSON en het schema opvragen lost
// db.js op met kleine hulpfuncties.
const fs = require('fs');
const crypto = require('crypto');
const path = require('path');
const { Worker, MessageChannel, receiveMessageOnPort } = require('worker_threads');
const { PG_BASE, PG_BASE_VERSION, PG_MIGRATIONS } = require('./pgschema');
const { scopeKey } = require('./tenant-scope');
const { syncAsync } = require('./async-db');
const { recordQuery } = require('./query-stats');

/** Tenantafscherming via policies (tenant-scope.js); PG_TENANT_RLS=0 zet hem uit als noodgreep. */
const TENANT_RLS = process.env.PG_TENANT_RLS !== '0';
/** De rol zonder BYPASSRLS waarmee een beperkt verzoek zijn queries doet (SET ROLE in de werkthread). */
const APP_ROLE = 'aquatech_app';
/** Tabellen met tenant_id die bewust over organisaties heen gelezen worden (geen policy). */
const CROSS_TENANT_TABLES = ['work_order_offers'];

const TIMEOUT_MS = Math.max(1000, Number(process.env.DATABASE_TIMEOUT_MS) || 30000);
/** Wachttijd van de brug per migratie (DATABASE_MIGRATION_TIMEOUT_MS, standaard 30 minuten): een zware migratie mag langer duren dan een gewone query (TE-05). */
const MIGRATION_TIMEOUT_MS = Math.max(TIMEOUT_MS, Number(process.env.DATABASE_MIGRATION_TIMEOUT_MS) || 30 * 60 * 1000);
/** De wachttijd die callBlocking nu hanteert; tijdens migreren is dat MIGRATION_TIMEOUT_MS. */
let bridgeTimeoutMs = TIMEOUT_MS;
const SUPABASE_CA = path.join(__dirname, 'certs', 'supabase-root-2021.crt');
const SCHEMA_NAME = /^[a-z_][a-z0-9_]{0,62}$/;

class DatabaseError extends Error {
  /**
   * Fout uit PostgreSQL, met code, detail, constraint en tabel zoals pg ze geeft.
   * @param {{ message: string, code?: string, detail?: string, constraint?: string, table?: string }} info De fout zoals de werkthread hem doorgeeft.
   */
  constructor(info) {
    super(info.message);
    this.name = 'DatabaseError';
    Object.assign(this, { code: info.code, detail: info.detail, constraint: info.constraint, table: info.table });
  }
}

const { toleratesInvalidUuid } = require('./pg-pool');

/**
 * Is dit de fout van PostgreSQL voor een waarde die geen geldige UUID is?
 * @param {Error} error De fout.
 * @returns {boolean} true bij code 22P02 voor het type uuid.
 */
const isInvalidUuid = (error) => error instanceof DatabaseError && error.code === '22P02' && /type uuid/.test(error.message);

// Eén verbinding (werkthread) per database-URL per proces; elk geopend
// schema gebruikt die verbinding met een eigen search_path.
const bridges = new Map();

class Bridge {
  /**
   * Start de werkthread met één verbinding naar PostgreSQL en het gedeelde geheugen voor de wachtvlag.
   * @param {object} config Verbindingsinstellingen voor pg (zie pgConfig).
   */
  constructor(config) {
    const { port1, port2 } = new MessageChannel();
    this.port = port1;
    this.signal = new SharedArrayBuffer(4);
    this.flag = new Int32Array(this.signal);
    this.seq = 0;
    this.worker = new Worker(path.join(__dirname, 'pgdb-worker.js'), {
      workerData: { port: port2, signal: this.signal, config },
      transferList: [port2],
    });
    // De werkthread houdt het proces niet in leven (tests en scripts stoppen
    // gewoon als ze klaar zijn).
    this.worker.unref();
    this.worker.on('error', (err) => { this.dead = err; });
    this.worker.on('exit', () => { this.dead ||= new Error('Databaseverbinding gestopt.'); });
  }

  /**
   * Stuurt een opdracht naar de werkthread en wacht (blokkerend, met Atomics.wait) op het antwoord.
   * @param {{ op: string, schema: string, sql: string, params?: Array }} message De opdracht.
   * @returns {{ rows: object[], rowCount: number }} Het antwoord van de werkthread.
   * @throws {DatabaseError} Bij een fout in de database, een gestopte werkthread of na TIMEOUT_MS.
   */
  call(message) {
    const startedAt = performance.now();
    try {
      return this.callBlocking(message);
    } finally {
      recordQuery(performance.now() - startedAt);
    }
  }

  /**
   * Het eigenlijke blokkerende wachten van `call` (die er de duur van vastlegt voor de log van trage verzoeken).
   * @param {{ op: string, schema: string, sql: string, params?: Array }} message De opdracht.
   * @returns {{ rows: object[], rowCount: number }} Het antwoord van de werkthread.
   * @throws {DatabaseError} Bij een fout in de database, een gestopte werkthread of na TIMEOUT_MS.
   */
  callBlocking(message) {
    if (this.dead) throw new DatabaseError({ message: `Database niet beschikbaar: ${this.dead.message}` });
    const id = ++this.seq;
    Atomics.store(this.flag, 0, 0);
    this.port.postMessage({ ...message, id });
    const waitMs = bridgeTimeoutMs;
    const deadline = Date.now() + waitMs;
    for (;;) {
      const reply = this.take(id);
      if (reply) {
        if (reply.error) throw new DatabaseError(reply.error);
        return reply;
      }
      const remaining = deadline - Date.now();
      if (remaining <= 0 || Atomics.wait(this.flag, 0, 0, remaining) === 'timed-out') {
        // Laatste kans: het antwoord kan net binnen zijn.
        const late = this.take(id);
        if (late) { if (late.error) throw new DatabaseError(late.error); return late; }
        throw new DatabaseError({ message: `Database antwoordt niet binnen ${waitMs} ms.`, code: 'ETIMEDOUT' });
      }
    }
  }

  /**
   * Haalt het antwoord met dit id op; oudere, te late antwoorden vervallen.
   * @param {number} id Volgnummer van de opdracht.
   * @returns {object|null} Het antwoord, of null als het er nog niet is.
   */
  take(id) {
    for (;;) {
      const received = receiveMessageOnPort(this.port);
      if (!received) {
        Atomics.store(this.flag, 0, 0);
        // Tussen leeglezen en de vlag terugzetten kan nog iets binnenkomen.
        const again = receiveMessageOnPort(this.port);
        if (!again) return null;
        if (again.message.id === id) return again.message;
        continue;
      }
      if (received.message.id === id) return received.message;
    }
  }
}

/**
 * Zet ?-parameters om naar $1, $2, ... (niet binnen strings, namen of commentaar).
 * @param {string} sql SQL met ?-parameters.
 * @returns {string} SQL voor PostgreSQL.
 */
function toPgParams(sql) {
  let out = '';
  let paramCount = 0;
  for (let i = 0; i < sql.length; i++) {
    const character = sql[i];
    if (character === "'" || character === '"') {
      const end = sql.indexOf(character, i + 1);
      const stop = end < 0 ? sql.length : end;
      out += sql.slice(i, stop + 1);
      i = stop;
    } else if (character === '-' && sql[i + 1] === '-') {
      const end = sql.indexOf('\n', i);
      const stop = end < 0 ? sql.length : end;
      out += sql.slice(i, stop);
      i = stop - 1;
    } else if (character === '?') {
      out += `$${++paramCount}`;
    } else {
      out += character;
    }
  }
  return out;
}

/**
 * Haalt NUL-tekens uit tekst: PostgreSQL weigert ze in tekst, en in JSON (jsonb) ook de schrijfwijze \\u0000.
 * Een even aantal backslashes ervoor betekent een gewone backslash in de tekst en blijft staan.
 * @param {string} text De parametertekst.
 * @returns {string} De tekst zonder NUL-tekens.
 */
function stripNul(text) {
  if (!text.includes('\u0000') && !text.includes('\\u0000')) return text;
  return text.replace(/\u0000/g, '').replace(/(?<!\\)((?:\\\\)*)\\u0000/g, '$1');
}

/**
 * Zet een parameterwaarde om voor pg: undefined wordt null, BigInt wordt tekst.
 * @param {*} value De waarde.
 * @returns {*} De waarde voor pg.
 */
const toPgValue = (value) => (value === undefined ? null : typeof value === 'bigint' ? value.toString() : typeof value === 'string' ? stripNul(value) : value);

class PgDatabase {
  /**
   * Database in PostgreSQL met een synchrone interface.
   * @param {Bridge} bridge De werkthread met de verbinding.
   * @param {string} schema Het schema van deze database.
   */
  constructor(bridge, schema) {
    this.dialect = 'postgres';
    this.bridge = bridge;
    this.schema = schema;
    this.cache = new Map();
    // Pas na tenantPolicies (rol en policies klaar) gaan beperkte verzoeken als APP_ROLE.
    this.tenantRls = false;
  }

  /**
   * Voert een query uit met parameters.
   * @param {string} sql SQL met $1, $2, ...
   * @param {Array} [params] De parameters.
   * @returns {{ rows: object[], rowCount: number }} Het resultaat.
   */
  query(sql, params = []) {
    return this.bridge.call({ op: 'query', schema: this.schema, scope: this.tenantRls ? scopeKey() : '', sql, params: params.map(toPgValue) });
  }

  /**
   * Leesquery: een waarde die geen UUID is (bijvoorbeeld een verzonnen id in een adres) kan nooit bij een uuid-kolom
   * passen. Buiten een transactie geeft dat daarom geen rijen in plaats van een fout (in een transactie is de
   * transactie na de fout toch onbruikbaar, dus daar blijft de fout).
   * @param {string} sql SQL met $1, $2, ...
   * @param {Array} params De parameters.
   * @returns {{ rows: object[], rowCount: number }} Het resultaat.
   */
  readQuery(sql, params) {
    try {
      return this.query(sql, params);
    } catch (error) {
      if (isInvalidUuid(error) && !this.bridge.inTransaction && toleratesInvalidUuid(sql)) return { rows: [], rowCount: 0 };
      throw error;
    }
  }

  /**
   * Schrijfquery: een UPDATE of DELETE op een waarde die geen UUID is wijzigt niets (buiten een transactie); een
   * INSERT met zo'n waarde blijft een fout, zodat er nooit stilletjes iets niet wordt opgeslagen.
   * @param {string} sql SQL met $1, $2, ...
   * @param {Array} params De parameters.
   * @returns {{ rows: object[], rowCount: number }} Het resultaat.
   */
  writeQuery(sql, params) {
    try {
      return this.query(sql, params);
    } catch (error) {
      if (isInvalidUuid(error) && !this.bridge.inTransaction && toleratesInvalidUuid(sql)) return { rows: [], rowCount: 0 };
      throw error;
    }
  }

  /**
   * De SQL voor PostgreSQL ($1, $2, ...) bij SQL met ?-parameters; de omzetting wordt onthouden (ook voor db.async).
   * @param {string} sql SQL met ?-parameters.
   * @returns {string} SQL met $-parameters.
   */
  pgText(sql) {
    let text = this.cache.get(sql);
    if (!text) {
      text = toPgParams(sql);
      if (this.cache.size > 2000) this.cache.clear();
      this.cache.set(sql, text);
    }
    return text;
  }

  /**
   * Bereidt een SQL-opdracht met ?-parameters voor (de omzetting wordt onthouden).
   * @param {string} sql SQL met ?-parameters.
   * @returns {{ get: Function, all: Function, run: Function }} Statement met get, all en run.
   */
  prepare(sql) {
    const text = this.pgText(sql);
    return {
      /**
       * Eerste rij van het resultaat.
       * @param {...*} params De parameters.
       * @returns {object|undefined} De rij.
       */
      get: (...params) => this.readQuery(text, params).rows[0],
      /**
       * Alle rijen van het resultaat.
       * @param {...*} params De parameters.
       * @returns {object[]} De rijen.
       */
      all: (...params) => this.readQuery(text, params).rows,
      /**
       * Voert een wijziging uit.
       * @param {...*} params De parameters.
       * @returns {{ changes: number }} Aantal gewijzigde rijen.
       */
      run: (...params) => ({ changes: this.writeQuery(text, params).rowCount }),
    };
  }

  /**
   * Voert één of meer statements zonder parameters uit (BEGIN IMMEDIATE wordt BEGIN, voor SQL in de oude stijl).
   * @param {string} sql De SQL.
   * @returns {void}
   */
  exec(sql) {
    const text = String(sql).replace(/^\s*BEGIN\s+IMMEDIATE\b/i, 'BEGIN');
    const ends = /^\s*(COMMIT|ROLLBACK|END)\b/i.test(text);
    try {
      this.bridge.call({ op: 'exec', schema: this.schema, scope: this.tenantRls ? scopeKey() : '', sql: text });
    } finally {
      if (ends) this.bridge.inTransaction = false;
    }
    if (/^\s*BEGIN\b/i.test(text)) this.bridge.inTransaction = true;
  }

  /**
   * Doet niets: de verbinding is gedeeld (per URL) en stopt vanzelf met het proces.
   * @returns {void}
   */
  close() {}
}

/**
 * Verbindingsinstellingen voor pg uit een postgres://-URL. Weigert de
 * transaction pooler van Supabase (poort 6543, verliest search_path) en regelt
 * TLS zelf: sslmode=disable zonder TLS (alleen lokaal), no-verify zonder
 * controle, anders TLS met controle van certificaat en hostnaam (met de root-CA
 * van Supabase of DATABASE_CA_FILE).
 * @param {string} url De database-URL.
 * @param {{ caFile?: string }} [options] Eigen CA-bestand.
 * @returns {object} Instellingen voor new pg.Client().
 * @throws {Error} Bij een ongeldige URL of de transaction pooler.
 */
function pgConfig(url, { caFile = process.env.DATABASE_CA_FILE } = {}) {
  let parsed;
  try {
    parsed = new URL(url);
  } catch {
    throw new Error('DATABASE_URL is geen geldige postgres://-URL.');
  }
  if (!/^postgres(ql)?:$/.test(parsed.protocol)) throw new Error('DATABASE_URL moet met postgres:// of postgresql:// beginnen.');
  // De transaction pooler van Supabase (poort 6543) wisselt per transactie
  // van verbinding; dan gaan search_path en sessie-instellingen verloren.
  if (/\.pooler\.supabase\.com$/i.test(parsed.hostname) && parsed.port === '6543') {
    throw new Error('Gebruik de Session pooler van Supabase (poort 5432), niet de Transaction pooler (6543).');
  }
  // sslmode zelf afhandelen (pg zou 'require' anders anders uitleggen):
  // disable = geen TLS (alleen lokaal), no-verify = TLS zonder controle,
  // verder altijd TLS met controle van certificaat en hostnaam.
  const mode = (parsed.searchParams.get('sslmode') || '').toLowerCase();
  for (const param of ['sslmode', 'sslrootcert', 'sslcert', 'sslkey', 'uselibpqcompat']) parsed.searchParams.delete(param);
  const local = ['localhost', '127.0.0.1', '::1', '[::1]'].includes(parsed.hostname);
  let ssl;
  if (mode === 'disable' || (local && !mode)) ssl = false;
  else if (mode === 'no-verify') ssl = { rejectUnauthorized: false };
  else {
    ssl = { rejectUnauthorized: true };
    // Supabase tekent zijn databasecertificaten met een eigen root-CA
    // (openbaar, meegeleverd); een eigen CA kan via DATABASE_CA_FILE.
    const extraCas = [];
    if (caFile) extraCas.push(fs.readFileSync(caFile, 'utf8'));
    else if (/\.supabase\.(co|com)$/i.test(parsed.hostname)) extraCas.push(fs.readFileSync(SUPABASE_CA, 'utf8'));
    if (extraCas.length) ssl.ca = [...require('tls').rootCertificates, ...extraCas];
  }
  return {
    connectionString: parsed.toString(),
    ssl,
    keepAlive: true,
    connectionTimeoutMillis: Math.min(TIMEOUT_MS, 15000),
    application_name: 'aquatech',
  };
}

/**
 * De werkthread voor deze URL (één per URL per proces); een gestopte wordt vervangen.
 * @param {string} url De database-URL.
 * @returns {Bridge} De werkthread.
 */
function bridgeFor(url) {
  let bridge = bridges.get(url);
  if (!bridge || bridge.dead) {
    bridge = new Bridge(pgConfig(url));
    bridges.set(url, bridge);
  }
  return bridge;
}

/**
 * Opent (en migreert) de database in PostgreSQL, in een eigen schema voor de
 * app (standaard "aquatech"; niet "public", want dat stelt Supabase via de
 * REST-API open).
 * @param {string} url De database-URL.
 * @param {{ schema?: string, build?: Function }} [options] Naam van het schema; `build` vervangt alleen in de testsuite
 *   het migreren (test-template.js kopieert daar een al gemigreerd sjabloonschema).
 * @returns {PgDatabase} De database.
 */
function openPg(url, { schema = process.env.DATABASE_SCHEMA || 'aquatech', build = migratePg } = {}) {
  if (!SCHEMA_NAME.test(schema)) throw new Error(`DATABASE_SCHEMA "${schema}": alleen kleine letters, cijfers en _.`);
  const db = new PgDatabase(bridgeFor(url), schema);
  build(db);
  db.tenantRls = TENANT_RLS && (tenantPolicies(db) || tenantPolicies(db));
  return withAsync(db, url);
}

/**
 * Geeft de database losse queries die de hoofdthread niet stilzetten (pg-pool.js); zonder pool (PG_POOL_SIZE=0) via
 * de verbinding van de database zelf.
 * @param {PgDatabase} db De database.
 * @param {string} url De database-URL van de pool.
 * @returns {PgDatabase} Dezelfde database, met `async`.
 */
function withAsync(db, url) {
  const { createPoolAsync, POOL_SIZE } = require('./pg-pool');
  db.async = POOL_SIZE ? createPoolAsync({ url, config: pgConfig(url), db, toPgValue, DatabaseError }) : syncAsync(db);
  return db;
}

/** Een rolnaam die veilig in SQL past (de runtimerol komt uit de gebruikersnaam van DATABASE_URL). */
const ROLE_NAME = /^[a-z_][a-z0-9_]{0,62}$/;

/**
 * Opent de database met een aparte rol voor de draaiende app (aanvalsanalyse 1.50.4, AV-11). Eerst migreert de eigenaar
 * (ownerUrl) op een eigen verbinding, zet de afscherming en geeft de runtimerol (de gebruiker uit url) rechten op de
 * gegevens; daarna sluit die verbinding en draait alles als de runtimerol. Die mag lezen en schrijven, maar geen
 * tabellen, policies of rollen wijzigen. Lidmaatschap van aquatech_app en CONNECT/CREATE op de database regelt de
 * beheerder van de server (servertaak 021).
 * @param {{ url: string, ownerUrl: string, schema?: string }} options De URL van de runtimerol, die van de eigenaar en het schema.
 * @returns {PgDatabase} De database als runtimerol.
 * @throws {Error} Bij een ongeldige rolnaam of als de runtimerol het schema niet kan lezen.
 */
function openPgAsRuntime({ url, ownerUrl, schema = process.env.DATABASE_SCHEMA || 'aquatech' }) {
  if (!SCHEMA_NAME.test(schema)) throw new Error(`DATABASE_SCHEMA "${schema}": alleen kleine letters, cijfers en _.`);
  const runtimeRole = decodeURIComponent(new URL(url).username);
  if (!ROLE_NAME.test(runtimeRole)) throw new Error('De gebruikersnaam in DATABASE_URL is geen geldige rolnaam (kleine letters, cijfers en _).');
  // Een eigen verbinding voor de eigenaar (niet uit `bridges`), zodat hij na het migreren echt dicht gaat.
  const ownerBridge = new Bridge(pgConfig(ownerUrl));
  let policies;
  try {
    const owner = new PgDatabase(ownerBridge, schema);
    migratePg(owner);
    policies = TENANT_RLS && (tenantPolicies(owner) || tenantPolicies(owner));
    grantRuntime(owner, runtimeRole);
  } finally {
    ownerBridge.dead = new Error('Eigenaarverbinding gesloten na het migreren.');
    ownerBridge.worker.terminate();
  }
  const db = new PgDatabase(bridgeFor(url), schema);
  const current = db.prepare('SELECT current_user AS name').get().name;
  if (current !== runtimeRole) throw new Error(`Verbonden als ${current}, verwacht ${runtimeRole}.`);
  // Met een aparte runtimerol mag de afscherming per organisatie nooit stil wegvallen: zonder lidmaatschap van
  // aquatech_app start de app niet (servertaak 021 regelt dat lidmaatschap).
  const problem = policies ? appRoleProblem(db) : '';
  if (problem) throw new Error(`De runtimerol ${runtimeRole} is geen lid van ${APP_ROLE} (${problem}); de tenantafscherming zou wegvallen. Voer servertaak 021 uit of haal DATABASE_MIGRATE_URL weg.`);
  db.tenantRls = Boolean(policies);
  return withAsync(db, url);
}

/**
 * Geeft de runtimerol rechten op de gegevens van het schema (geen DDL) en een policy die alles doorlaat zolang de rol
 * zelf de query doet (systeemwerk); een beperkt verzoek doet SET ROLE aquatech_app en valt dan onder aquatech_tenant.
 * Draait bij elke start, zodat een nieuwe tabel uit een migratie meteen bereikbaar is.
 * @param {PgDatabase} owner De database als eigenaar.
 * @param {string} role De runtimerol (gecontroleerd met ROLE_NAME).
 * @returns {void}
 */
function grantRuntime(owner, role) {
  if (!ROLE_NAME.test(role)) throw new Error('Ongeldige rolnaam.');
  owner.exec(`DO $$
DECLARE t record;
BEGIN
  EXECUTE format('GRANT USAGE ON SCHEMA %I TO ${role}', current_schema());
  EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA %I TO ${role}', current_schema());
  EXECUTE format('GRANT USAGE, SELECT, UPDATE ON ALL SEQUENCES IN SCHEMA %I TO ${role}', current_schema());
  FOR t IN SELECT tablename FROM pg_tables WHERE schemaname = current_schema() LOOP
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE schemaname = current_schema() AND tablename = t.tablename AND policyname = 'aquatech_runtime') THEN
      EXECUTE format('CREATE POLICY aquatech_runtime ON %I TO ${role} USING (true) WITH CHECK (true)', t.tablename);
    ELSIF NOT EXISTS (SELECT 1 FROM pg_policies WHERE schemaname = current_schema() AND tablename = t.tablename AND policyname = 'aquatech_runtime' AND '${role}' = ANY (roles)) THEN
      EXECUTE format('ALTER POLICY aquatech_runtime ON %I TO ${role}', t.tablename);
    END IF;
  END LOOP;
END $$`);
}

/**
 * Kan de runtimerol aquatech_app aannemen? Zonder lidmaatschap zou elk beperkt verzoek mislukken.
 * @param {PgDatabase} db De database als runtimerol.
 * @returns {string} '' als SET ROLE lukt, anders de foutmelding van de database.
 */
function appRoleProblem(db) {
  try {
    db.exec(`SET ROLE ${APP_ROLE}; RESET ROLE`);
    return '';
  } catch (error) {
    return error.message;
  }
}

/**
 * Schemaversie in de tabel schema_version (maakt de tabel zo nodig aan).
 * @param {PgDatabase} db De database.
 * @returns {number} De versie, 0 bij een nieuw schema.
 */
const versionOf = (db) => {
  db.exec('CREATE TABLE IF NOT EXISTS schema_version (version BIGINT NOT NULL)');
  return db.prepare('SELECT version FROM schema_version').get()?.version || 0;
};

/**
 * Brengt het schema naar de nieuwste versie: een nieuw schema krijgt PG_BASE,
 * daarna de migraties uit PG_MIGRATIONS. Twee processen tegelijk migreren nooit
 * samen (advisory lock).
 * @param {PgDatabase} db De database.
 * @returns {void}
 */
function migratePg(db) {
  bridgeTimeoutMs = MIGRATION_TIMEOUT_MS;
  try {
    migrateInTransaction(db);
  } finally {
    bridgeTimeoutMs = TIMEOUT_MS;
  }
}

/**
 * Voert de migraties uit in één transactie, zonder de grens van een gewone query: een zware migratie (tabel herschrijven,
 * index op een grote tabel) mag langer duren dan 30 seconden, anders mislukt elke start en daarmee elke update (TE-05).
 * @param {PgDatabase} db De database.
 * @returns {void}
 */
function migrateInTransaction(db) {
  db.exec('BEGIN');
  try {
    db.exec('SET LOCAL statement_timeout = 0');
    // Wachten op een slot (bijv. een lopende dump) mag even, maar niet eeuwig: dan faalt de migratie en draait de update terug (H-03).
    db.exec("SET LOCAL lock_timeout = '300s'");
    // Twee processen tegelijk (bijv. bij een update) migreren nooit samen.
    db.prepare('SELECT pg_advisory_xact_lock(hashtext(current_schema()))').get();
    let version = versionOf(db);
    if (version === 0) {
      const existing = db.prepare("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = current_schema() AND table_name <> 'schema_version'").get().n;
      if (existing) throw new Error(`Schema "${db.schema}" bevat al tabellen maar geen schema_version; kies een leeg schema.`);
      db.exec(PG_BASE);
      db.prepare('INSERT INTO schema_version (version) VALUES (?)').run(PG_BASE_VERSION);
      version = PG_BASE_VERSION;
    }
    if (version < PG_BASE_VERSION) throw new Error(`Onbekende schemaversie ${version} in PostgreSQL.`);
    // Een database die nieuwer is dan deze code (bijv. na een terugval naar een oudere versie) wordt niet stil
    // geaccepteerd: migraties zijn niet altijd alleen toevoegingen, dus oude code kan er fout op schrijven.
    // Alleen bewust te omzeilen met AQUATECH_ALLOW_NEWER_SCHEMA=1 (bijv. voor alleen lezen of een noodgeval).
    const newest = PG_BASE_VERSION + PG_MIGRATIONS.length;
    if (version > newest && process.env.AQUATECH_ALLOW_NEWER_SCHEMA !== '1') {
      throw new Error(`database nieuwer dan de code: schemaversie ${version}, deze versie kent tot ${newest}. Herstel een back-up of start de nieuwere versie (AQUATECH_ALLOW_NEWER_SCHEMA=1 slaat deze controle over).`);
    }
    const pending = PG_BASE_VERSION + PG_MIGRATIONS.length - version;
    // update.sh leest deze regels: zolang de laatste "bezig" is wacht het script op de migratie in plaats van terug te draaien.
    if (pending > 0) console.log(`[migratie] bezig: ${pending} migratie(s) vanaf versie ${version}`);
    for (let step = version; step < PG_BASE_VERSION + PG_MIGRATIONS.length; step++) {
      db.exec(PG_MIGRATIONS[step - PG_BASE_VERSION]);
      db.prepare('UPDATE schema_version SET version = ?').run(step + 1);
    }
    lockDown(db);
    db.exec('COMMIT');
    if (pending > 0) console.log('[migratie] klaar');
  } catch (err) {
    db.exec('ROLLBACK');
    // Zo blijft update.sh niet wachten op een migratie die al is mislukt (de laatste [migratie]-regel is niet meer "bezig").
    console.log('[migratie] mislukt');
    throw err;
  }
}

/**
 * Afscherming in Supabase: row level security aan op elke tabel (zonder
 * policies: de rollen anon en authenticated van de REST-API zien niets; de
 * eigenaar, waarmee de app verbindt, wel) en geen rechten op het schema.
 * @param {PgDatabase} db De database.
 * @returns {void}
 */
function lockDown(db) {
  db.exec(`DO $$
DECLARE t record;
BEGIN
  FOR t IN SELECT tablename FROM pg_tables WHERE schemaname = current_schema() AND NOT rowsecurity LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t.tablename);
  END LOOP;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    EXECUTE format('REVOKE ALL ON SCHEMA %I FROM anon', current_schema());
    EXECUTE format('REVOKE ALL ON ALL TABLES IN SCHEMA %I FROM anon', current_schema());
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    EXECUTE format('REVOKE ALL ON SCHEMA %I FROM authenticated', current_schema());
    EXECUTE format('REVOKE ALL ON ALL TABLES IN SCHEMA %I FROM authenticated', current_schema());
  END IF;
END $$`);
}

/**
 * Tenantafscherming (2 uit de audit van 1.7.3): de rol APP_ROLE (zonder BYPASSRLS, ook als de eigenaar dat wel heeft,
 * zoals in Supabase) krijgt rechten op de tabellen, en elke tabel een policy voor die rol: met tenant_id alleen rijen
 * van de omgevingen in `aquatech.tenants` (tenant-scope.js), zonder tenant_id alles. Een beperkt verzoek doet zijn
 * queries als APP_ROLE; opstarten, onderhoud en de hoofdbeheerder blijven de eigenaar. Lukt het aanmaken van de rol
 * niet (te weinig rechten), dan werkt de app zoals voorheen (met het tenantfilter in de code) en meldt dat.
 * @param {PgDatabase} db De database.
 * @returns {boolean} true als de afscherming actief is.
 */
function tenantPolicies(db) {
  const excluded = CROSS_TENANT_TABLES.map((name) => `'${name}'`).join(', ');
  try {
    db.exec(`DO $$
DECLARE t record;
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '${APP_ROLE}') THEN
    BEGIN
      CREATE ROLE ${APP_ROLE} NOLOGIN NOBYPASSRLS;
    EXCEPTION WHEN duplicate_object OR unique_violation THEN NULL;
    END;
  END IF;
  BEGIN
    EXECUTE format('GRANT ${APP_ROLE} TO %I', current_user);
  EXCEPTION WHEN OTHERS THEN NULL;
  END;
  EXECUTE format('GRANT USAGE ON SCHEMA %I TO ${APP_ROLE}', current_schema());
  EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA %I TO ${APP_ROLE}', current_schema());
  EXECUTE format('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA %I TO ${APP_ROLE}', current_schema());
  FOR t IN SELECT tb.table_name AS tablename,
      EXISTS (SELECT 1 FROM information_schema.columns c WHERE c.table_schema = tb.table_schema AND c.table_name = tb.table_name AND c.column_name = 'tenant_id')
        AND tb.table_name NOT IN (${excluded}) AS scoped
      FROM information_schema.tables tb WHERE tb.table_schema = current_schema() AND tb.table_type = 'BASE TABLE' LOOP
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE schemaname = current_schema() AND tablename = t.tablename AND policyname = 'aquatech_tenant') THEN
      IF t.scoped THEN
        EXECUTE format($p$CREATE POLICY aquatech_tenant ON %I TO ${APP_ROLE} USING (tenant_id::text = ANY (string_to_array(current_setting('aquatech.tenants', true), ',')))$p$, t.tablename);
      ELSE
        EXECUTE format('CREATE POLICY aquatech_tenant ON %I TO ${APP_ROLE} USING (true)', t.tablename);
      END IF;
    END IF;
  END LOOP;
END $$`);
    // Controle: kan deze verbinding de rol aannemen? Anders zou elk beperkt verzoek mislukken.
    db.exec(`SET ROLE ${APP_ROLE}; RESET ROLE`);
    return true;
  } catch (error) {
    console.warn(`Tenantafscherming in PostgreSQL niet actief (${error.message}); het tenantfilter in de code blijft gelden.`);
    return false;
  }
}

/**
 * Schemaversie (het aantal uitgevoerde migraties).
 * @param {PgDatabase} db De database.
 * @returns {number} De versie.
 */
const pgVersion = (db) => db.prepare('SELECT version FROM schema_version').get()?.version || 0;

/** Tijdelijke schema's die dit proces zelf geopend heeft en nog niet heeft gesloten (die ruimt dropStaleScratch nooit op). */
const activeScratch = new Set();
/** Voorvoegsel van de namen van tijdelijke schema's: aqt_scratch_<aanmaaktijd in hex>_<willekeur>. */
const SCRATCH_PREFIX = 'aqt_scratch_';

/**
 * Maakt naast de database een tijdelijk schema met lege kopieën van alle tabellen (zelfde kolommen en standaardwaarden,
 * zonder sleutels, foreign keys en afscherming) op dezelfde verbinding. Gebruikt om een back-up in te lezen en alleen te
 * lezen; ruim op met dropScratch. De naam bevat het aanmaakmoment, zodat dropStaleScratch resten van een afgebroken
 * proces kan herkennen.
 * @param {PgDatabase} db De bestaande database (levert de verbinding en de tabelvorm).
 * @returns {PgDatabase} De tijdelijke database.
 */
function openScratch(db) {
  const schema = `${SCRATCH_PREFIX}${Date.now().toString(16)}_${crypto.randomUUID().replace(/-/g, '').slice(0, 20)}`;
  const scratch = new PgDatabase(db.bridge, schema);
  const tables = db.prepare("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'").all().map((row) => row.name);
  activeScratch.add(schema);
  // De werkthread maakt het schema zelf aan bij de eerste query.
  try {
    for (const name of tables) scratch.exec(`CREATE TABLE "${schema}"."${name}" (LIKE "${db.schema}"."${name}" INCLUDING DEFAULTS)`);
    scratch.prepare('DELETE FROM schema_version').run();
    scratch.prepare('INSERT INTO schema_version (version) VALUES (?)').run(pgVersion(db));
  } catch (error) {
    activeScratch.delete(schema);
    scratch.exec(`DROP SCHEMA IF EXISTS "${schema}" CASCADE`);
    throw error;
  }
  return scratch;
}

/**
 * Verwijdert een tijdelijk schema uit openScratch.
 * @param {PgDatabase} scratch De tijdelijke database.
 * @returns {void}
 */
function dropScratch(scratch) {
  if (!/^aqt_scratch_[0-9a-f_]+$/.test(scratch.schema)) throw new Error('Geen tijdelijk schema.');
  activeScratch.delete(scratch.schema);
  scratch.exec(`DROP SCHEMA IF EXISTS "${scratch.schema}" CASCADE`);
}

/**
 * Verwijdert tijdelijke schema's (aqt_scratch_*) die een afgebroken proces achterliet: ouder dan de gegeven tijd volgens
 * de aanmaaktijd in de naam, of zonder aanmaaktijd (oudere naamvorm) en niet van dit proces. Schema's die dit proces
 * nu gebruikt blijven altijd staan. Draait met de gewone verbinding, zonder de organisatie-afscherming.
 * @param {PgDatabase} db De database (levert de verbinding).
 * @param {{ maxAgeMs?: number, now?: number }} [options] De maximale leeftijd (standaard een uur) en het huidige moment (voor tests).
 * @returns {string[]} De namen van de verwijderde schema's.
 */
function dropStaleScratch(db, { maxAgeMs = 3600 * 1000, now = Date.now() } = {}) {
  const plain = new PgDatabase(db.bridge, db.schema);
  const removed = [];
  for (const row of plain.prepare('SELECT nspname FROM pg_namespace WHERE starts_with(nspname, ?)').all(SCRATCH_PREFIX)) {
    const name = row.nspname;
    if (activeScratch.has(name) || !/^aqt_scratch_[0-9a-f_]+$/.test(name)) continue;
    const created = /^aqt_scratch_([0-9a-f]{8,})_[0-9a-f]+$/.exec(name);
    if (created && now - parseInt(created[1], 16) < maxAgeMs) continue;
    plain.exec(`DROP SCHEMA IF EXISTS "${name}" CASCADE`);
    removed.push(name);
  }
  return removed;
}

/**
 * Verwijdert alle schema's met dit voorvoegsel (alleen voor tests).
 * @param {string} url De database-URL.
 * @param {string} prefix Voorvoegsel van de schemanamen.
 * @returns {void}
 */
function dropSchemas(url, prefix) {
  const db = new PgDatabase(bridgeFor(url), 'public');
  for (const row of db.prepare('SELECT nspname FROM pg_namespace WHERE starts_with(nspname, ?)').all(prefix)) {
    db.exec(`DROP SCHEMA "${row.nspname}" CASCADE`);
  }
}

module.exports = { bridgeFor, lockDown, openPgAsRuntime, isInvalidUuid, toleratesInvalidUuid, stripNul, openPg, openScratch, dropScratch, dropStaleScratch, pgConfig, pgVersion, toPgParams, dropSchemas, DatabaseError, PgDatabase };
