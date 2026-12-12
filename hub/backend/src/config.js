// @ts-check
/**
 * Omgevingsvariabelen (H-19): één lijst van alle variabelen die de server leest, met type, standaardwaarde en uitleg.
 * `readConfig` controleert ze bij het opstarten (een foute of onleesbare waarde valt niet meer stil terug op de
 * standaard) en `describeConfig` geeft een logregel zonder geheimen. De code leest de variabelen nog zelf uit
 * `process.env`; `test/config.test.js` zorgt dat elke variabele die in `src/` wordt gelezen hier staat.
 */

/**
 * @typedef {object} ConfigVariable
 * @property {string} name Naam van de omgevingsvariabele.
 * @property {'string'|'int'|'flag'|'bool'|'path'} kind Soort waarde; `flag` is `1` of `0`, `bool` is `1`, `0`, `true` of `false`.
 * @property {string} doc Uitleg in één zin.
 * @property {string|number|null} [fallback] Standaardwaarde als de variabele ontbreekt (null = geen).
 * @property {number} [min] Kleinste toegestane waarde (alleen `int`).
 * @property {number} [max] Grootste toegestane waarde (alleen `int`).
 * @property {boolean} [secret] Waarde nooit loggen.
 * @property {boolean} [fatal] Een ongeldige waarde stopt het opstarten.
 */

/** @type {ConfigVariable[]} */
const VARIABLES = [
  { name: 'PORT', kind: 'int', min: 1, max: 65535, fallback: 3300, fatal: true, doc: 'Poort van de webserver in de container.' },
  { name: 'DATA_DIR', kind: 'path', fallback: 'data/ naast de code (hub/../data)', doc: 'Map met sessiesleutel, hoofdsleutel en back-ups.' },
  { name: 'BACKUP_DIR', kind: 'path', fallback: 'DATA_DIR/backups', doc: 'Map voor lokale back-ups.' },
  { name: 'ACCESS_CODE', kind: 'string', secret: true, doc: 'Startwaarde van de gedeelde toegangscode (Beheer > Instellingen gaat voor).' },
  { name: 'ANTHROPIC_API_KEY', kind: 'string', secret: true, doc: 'Startwaarde van de AI-sleutel (Beheer > Instellingen gaat voor).' },
  { name: 'APP_PUBLIC_URL', kind: 'string', doc: 'Startwaarde van het openbare adres van de app.' },
  { name: 'GUEST_ACCESS', kind: 'bool', doc: 'Startwaarde: gasten zonder inloggen toestaan.' },
  { name: 'MULTITENANCY', kind: 'bool', doc: 'Startwaarde: meerdere organisaties toestaan.' },
  { name: 'AI_DAILY_LIMIT', kind: 'int', min: 0, max: 500, doc: 'Startwaarde van het aantal AI-analyses per dag.' },
  { name: 'BACKUP_KEEP_DAYS', kind: 'int', min: 0, max: 365, doc: 'Startwaarde van het aantal dagen dat back-ups bewaard blijven.' },
  { name: 'AUTO_WORK_ORDER', kind: 'string', doc: 'Startwaarde van de automatische werkorder bij akkoord (0 = uit; tests).' },
  { name: 'AUTO_DEPOSIT_INVOICE', kind: 'string', doc: 'Startwaarde van de automatische aanbetalingsfactuur (0 = uit; tests).' },
  { name: 'SHOP_API_URL', kind: 'string', doc: 'Adres van de nieuwe webshop-API (bijv. http://web/api/); met een shopsleutel praat de webshop daartegen in plaats van de eigen database.' },
  { name: 'SHOP_API_KEY', kind: 'string', secret: true, doc: 'Shopsleutel (shp_…) voor de nieuwe webshop-API.' },
  { name: 'SHOP_API_KEY_FILE', kind: 'path', doc: 'Bestand met de shopsleutel (Docker-secret).' },
  { name: 'DATABASE_URL', kind: 'string', secret: true, doc: 'Verbindings-URL van PostgreSQL (bevat een wachtwoord).' },
  { name: 'DATABASE_URL_FILE', kind: 'path', doc: 'Bestand met de verbindings-URL (Docker-secret).' },
  { name: 'DATABASE_MIGRATE_URL', kind: 'string', secret: true, doc: 'Verbindings-URL van de eigenaarsrol die migreert.' },
  { name: 'DATABASE_MIGRATE_URL_FILE', kind: 'path', doc: 'Bestand met de migratie-URL (Docker-secret).' },
  { name: 'DATABASE_SCHEMA', kind: 'string', fallback: 'aquatech', doc: 'PostgreSQL-schema van de app.' },
  { name: 'DATABASE_CA_FILE', kind: 'path', doc: 'Eigen CA-bestand voor de databaseverbinding.' },
  { name: 'DATABASE_TIMEOUT_MS', kind: 'int', min: 1000, fallback: 30000, doc: 'Wachttijd van de synchrone databasebrug per query.' },
  { name: 'DATABASE_MIGRATION_TIMEOUT_MS', kind: 'int', min: 1000, fallback: 1800000, doc: 'Wachttijd van de brug per migratie.' },
  { name: 'PG_POOL_SIZE', kind: 'int', min: 0, max: 50, fallback: 5, doc: 'Verbindingen in de pool voor async queries (0 = uit; boven 50 wordt 50 gebruikt, geen of onleesbare waarde = 5).' },
  { name: 'PG_STATEMENT_TIMEOUT_MS', kind: 'int', min: 0, fallback: 30000, doc: 'statement_timeout van PostgreSQL per query.' },
  { name: 'PG_TENANT_RLS', kind: 'flag', fallback: 1, doc: '0 zet de tenantafscherming (RLS) uit; alleen als noodgreep.' },
  { name: 'AQUATECH_ALLOW_NEWER_SCHEMA', kind: 'flag', fallback: 0, doc: '1 laat een nieuwere database dan de code toe (alleen noodgeval).' },
  { name: 'AQUATECH_MASTER_KEY', kind: 'string', secret: true, doc: 'Hoofdsleutel voor versleuteling (64 hex-tekens).' },
  { name: 'AQUATECH_MASTER_KEY_FILE', kind: 'path', doc: 'Bestand met de hoofdsleutel (Docker-secret).' },
  { name: 'SESSION_SECRET', kind: 'string', secret: true, doc: 'Geheim voor cookies; leeg = bestand in de datamap.' },
  { name: 'SETUP_CODE', kind: 'string', secret: true, doc: 'Vaste installatiecode voor de eerste beheerder.' },
  { name: 'TRUSTED_PROXIES', kind: 'string', doc: 'Vertrouwde proxy-adressen of CIDR (komma\'s) voor het IP-adres van de bezoeker.' },
  { name: 'WAN_IP', kind: 'string', doc: 'Vast WAN-IP-adres voor de mailserver-aanwijzing.' },
  { name: 'UPDATE_STATUS_DIR', kind: 'path', doc: 'Map met de status van de updater (alleen lezen).' },
  { name: 'UPDATE_REQUEST_DIR', kind: 'path', doc: 'Map waar de app aanvragen voor de updater neerzet.' },
  { name: 'SLOW_REQUEST_MS', kind: 'int', min: 1, doc: 'Drempel voor het log van trage verzoeken.' },
  { name: 'SLOW_STALL_MS', kind: 'int', min: 1, doc: 'Drempel voor stilstand van de hoofdthread.' },
  { name: 'SLOW_LOG_QUIET', kind: 'flag', doc: '1 onderdrukt het log van trage verzoeken.' },
  { name: 'API_WRITE_LIMIT', kind: 'int', min: 1, doc: 'Schrijfverzoeken per minuut per bezoeker (standaard in de code).' },
  { name: 'WARM_UP', kind: 'flag', fallback: 1, doc: '0 slaat het opwarmen na de start over.' },
  { name: 'RUN_AS_ROOT', kind: 'flag', fallback: 0, doc: '1 blijft root (alleen ontwikkelen en hersteltest).' },
  { name: 'APP_UID', kind: 'int', min: 1, fallback: 1000, doc: 'Gebruikers-id waarnaar het proces zakt.' },
  { name: 'APP_GID', kind: 'int', min: 1, fallback: 1000, doc: 'Groeps-id waarnaar het proces zakt.' },
  { name: 'ADMIN_TOTP_REQUIRED', kind: 'flag', fallback: 1, doc: '0 maakt tweestapsverificatie voor beheerders niet verplicht (noodrem).' },
  { name: 'ITEM_CATEGORY_REQUIRED', kind: 'flag', fallback: 1, doc: '0 maakt een categorie bij een artikel niet verplicht (noodrem en tests).' },
  { name: 'SHOP_EMAIL_VERIFICATION', kind: 'flag', fallback: 1, doc: '0 zet verplicht bevestigen van het e-mailadres uit (noodrem).' },
  { name: 'CAPTCHA_DISABLED', kind: 'flag', fallback: 0, doc: '1 zet de captcha uit (noodrem bij een foute sleutel).' },
  { name: 'SHOP_ALLOW_INSECURE', kind: 'flag', fallback: 0, doc: '1 staat http en lokale adressen toe voor de webshopbron (alleen tests).' },
  { name: 'ALLOW_PRIVATE_HOSTS', kind: 'flag', fallback: 0, doc: '1 staat verbindingen met lokale adressen toe (alleen tests).' },
  { name: 'GRAPH_SETUP_CLIENT_ID', kind: 'string', doc: 'Eigen client-id voor het inrichten van Microsoft Graph.' },
  { name: 'NODE_ENV', kind: 'string', doc: 'Omgevingssoort van Node (test slaat zware wachtwoordhash over).' },
  { name: 'AQUATECH_TEST_SCRYPT_N', kind: 'int', min: 2, doc: 'Alleen tests: lichtere wachtwoordhash.' },
  { name: 'AQUATECH_BACKUP_RUN', kind: 'string', doc: 'Intern: id van een back-uprun in een kindproces.' },
  { name: 'AQUATECH_RESTORE_TEST', kind: 'flag', doc: 'Intern: alleen de wegwerp-hersteltest mag alles terugzetten.' },
  { name: 'AQUATECH_EMERGENCY_RESTORE', kind: 'flag', doc: 'Intern: noodherstel op een lege database.' },
];

/**
 * Controleert één variabele.
 * @param {ConfigVariable} variable De beschrijving van de variabele.
 * @param {string} raw De ruwe waarde (niet leeg).
 * @returns {string|null} Een uitleg als de waarde ongeldig is, anders null.
 */
function checkValue(variable, raw) {
  if (variable.kind === 'int') {
    const number = Number(raw);
    if (!/^-?\d+$/.test(raw.trim()) || !Number.isFinite(number)) return `moet een geheel getal zijn, kreeg "${raw}"`;
    if (variable.min !== undefined && number < variable.min) return `moet minstens ${variable.min} zijn, kreeg ${number}`;
    if (variable.max !== undefined && number > variable.max) return `mag hoogstens ${variable.max} zijn, kreeg ${number}`;
  }
  // Vlaggen worden zonder trim vergeleken, net als in de code: " 0" telt daar niet als 0.
  if (variable.kind === 'flag' && !['0', '1'].includes(raw)) return `moet 0 of 1 zijn, kreeg "${raw}"`;
  if (variable.kind === 'bool' && !['0', '1', 'true', 'false'].includes(raw)) return `moet 1, 0, true of false zijn, kreeg "${raw}"`;
  return null;
}

/**
 * Leest en controleert alle bekende omgevingsvariabelen.
 * @param {Record<string, string|undefined>} env De omgeving (standaard `process.env`).
 * @returns {{ problems: { name: string, message: string, fatal: boolean }[], set: string[] }} Gevonden problemen en de namen van de ingestelde variabelen.
 */
function readConfig(env = process.env) {
  const problems = [];
  const set = [];
  for (const variable of VARIABLES) {
    const raw = env[variable.name];
    if (raw === undefined || raw === '') continue;
    set.push(variable.name);
    const message = checkValue(variable, raw);
    if (message) problems.push({ name: variable.name, message, fatal: Boolean(variable.fatal) });
  }
  return { problems, set };
}

/**
 * Regel voor het opstartlog: wat is ingesteld, zonder geheimen en zonder paden of adressen.
 * @param {Record<string, string|undefined>} env De omgeving.
 * @returns {string} Een leesbare regel.
 */
function describeConfig(env = process.env) {
  const { set } = readConfig(env);
  const parts = set.map((name) => {
    const variable = VARIABLES.find((entry) => entry.name === name);
    return !variable || variable.secret || variable.kind === 'path' || variable.kind === 'string' ? `${name}=(ingesteld)` : `${name}=${env[name]}`;
  });
  return parts.length ? `Configuratie: ${parts.join(', ')}` : 'Configuratie: alleen standaardwaarden';
}

module.exports = { VARIABLES, readConfig, describeConfig, checkValue };
