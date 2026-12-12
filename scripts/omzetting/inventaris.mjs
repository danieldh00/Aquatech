#!/usr/bin/env node
// Omzetlijst: haalt mechanisch alle HTTP-routes en tabellen uit `hub/` en houdt `docs/omzetting/inventaris.json`
// gelijk aan de code. Modi: --check (standaard, voor CI), --update en --samenvatting.
import { existsSync, readdirSync, readFileSync, statSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { checkSettings } from './instellingen.mjs';

/**
 * Reads a text file; a missing file gives an empty text (no separate existence check, so no race).
 * @param {string} path
 * @returns {string}
 */
function readTextOrEmpty(path) {
  try {
    return readFileSync(path, 'utf8');
  } catch (error) {
    if (error instanceof Error && 'code' in error && error.code === 'ENOENT') return '';
    throw error;
  }
}

const ROUTE_DIR = 'hub/backend/src';
const SCHEMA_FILE = 'hub/backend/src/database/pgschema.js';
const INVENTORY_FILE = 'docs/omzetting/inventaris.json';
const UPDATE_COMMAND = 'node scripts/omzetting/inventaris.mjs --update';
const STATUSES = ['open', 'omgezet', 'vervalt'];
const ROUTE_DOMAINS = new Set(['artikelen', 'verkoop', 'webshop', 'uitvoering', 'platform', 'beregening', 'beveiliging', 'mcp']);

/**
 * Besluiten over wat niet meegaat. Wordt alleen op NIEUWE items toegepast, zodat handmatig gezette statussen blijven.
 * `test` krijgt een item (route: {methode, pad, bestand}; tabel: {naam}) en geeft true als het buiten de omzetting valt.
 * @type {{ soort: 'route'|'tabel', test: (item: any) => boolean, reden: string }[]}
 */
export const OUT_OF_SCOPE = [
  { soort: 'route', reden: 'WooCommerce-koppeling vervalt', test: (item) => /^hub\/backend\/src\/webshop\/(shop-sync|shop-orders|woocommerce|shop)\.js$/.test(item.bestand) },
  { soort: 'route', reden: 'Uitbesteden vervalt', test: (item) => item.bestand === 'hub/backend/src/uitvoering/outsourcing.js' },
  { soort: 'route', reden: 'Tenants en testomgevingen vervallen', test: (item) => item.pad.startsWith('/api/platform/') || item.pad === '/api/platform' },
  { soort: 'route', reden: 'Terugzetten per record vervalt', test: (item) => /^hub\/backend\/src\/platform\/backup-restore[^/]*\.js$/.test(item.bestand) },
  { soort: 'tabel', reden: 'Uitbesteden vervalt', test: (item) => item.naam === 'work_order_offers' },
  { soort: 'tabel', reden: 'WooCommerce-koppeling vervalt', test: (item) => item.naam === 'shop_sync' },
];

/** Tabelnaam naar domein: eerste treffer wint. */
const TABLE_DOMAINS = [
  [/^(tenants|users|sessions|audit|settings|roles|news|support_grants|impersonations|account_tokens|oauth_grants|monitor_incidents|app_logs|mail_outbox|number_floors|schema_version)$/, 'platform'],
  [/^(plans|history|plan_recognitions|sprinkler_library)$/, 'beregening'],
  [/^ai_usage$/, 'platform'],
  [/^(quotes)$/, 'verkoop'],
  [/^(invoices|invoice_|debtors|visma_)/, 'verkoop'],
  [/^(work_order_|service_request|season_reminders)/, 'uitvoering'],
  [/^work_orders$/, 'uitvoering'],
  [/^(web_|wp_|shop_|stock_count)/, 'webshop'],
  [/^(stock_|item_|main_groups|sub_groups|suppliers|supplier_|purchase_|freight_|price_proposal)/, 'artikelen'],
];

/**
 * Bepaalt het domein van een route uit de map onder hub/backend/src.
 * @param {string} file Pad van het bronbestand, relatief aan de repo-root.
 * @returns {string} Domeinnaam; bestanden in de root van src (en database/paginas) zijn `kern`.
 */
export function routeDomain(file) {
  const parts = file.split('/');
  const folder = parts[parts.indexOf('src') + 1];
  return ROUTE_DOMAINS.has(folder) ? folder : 'kern';
}

/**
 * Bepaalt het domein van een tabel uit zijn naam.
 * @param {string} name Tabelnaam.
 * @returns {string} Domeinnaam of `onbekend`.
 */
export function tableDomain(name) {
  for (const [pattern, domain] of TABLE_DOMAINS) if (pattern.test(name)) return domain;
  return 'onbekend';
}

/**
 * Haalt alle routes uit de broncode van één bestand: `<naam>.<methode>('/pad'` met een tekstpad of een lijst tekstpaden.
 * Dynamische paden (template met `${}`) en `.use` zonder pad worden overgeslagen.
 * @param {string} source Inhoud van het bestand.
 * @param {string} file Pad van het bestand, relatief aan de repo-root.
 * @returns {{ methode: string, pad: string, bestand: string }[]} Gevonden routes in volgorde van voorkomen.
 */
export function extractRoutes(source, file) {
  const pattern = /(?<![\w$])[\w$.]+\s*\.\s*(get|post|put|patch|delete|all|use)\(\s*(?:\[([^\]]*)\]|(['"`])((?:\\.|(?!\3)[^\\])*)\3)/g;
  const routes = [];
  for (const match of source.matchAll(pattern)) {
    const method = match[1].toUpperCase();
    const paths = match[2] !== undefined ? literalList(match[2]) : [match[4]];
    for (const path of paths) {
      if (path.startsWith('/') && !path.includes('${')) routes.push({ methode: method, pad: path, bestand: file });
    }
  }
  return routes;
}

/**
 * Leest een lijst tekstliteralen zoals `'/a', "/b"` (andere elementen worden genegeerd).
 * @param {string} list Inhoud tussen de rechte haken.
 * @returns {string[]} De literalen zonder aanhalingstekens.
 */
function literalList(list) {
  return [...list.matchAll(/(['"`])((?:\\.|(?!\1)[^\\])*)\1/g)].map((match) => match[2]);
}

/**
 * Haalt de tabellen uit het schema: alle `CREATE TABLE`, min de tabellen die later met `DROP TABLE` verdwijnen.
 * @param {string} source Inhoud van pgschema.js.
 * @returns {string[]} Tabelnamen in volgorde van aanmaken.
 */
export function extractTables(source) {
  const created = [...source.matchAll(/CREATE TABLE(?: IF NOT EXISTS)?\s+([a-z_][a-z0-9_]*)/gi)].map((match) => match[1].toLowerCase());
  const dropped = new Set([...source.matchAll(/DROP TABLE(?: IF EXISTS)?\s+([a-z_][a-z0-9_]*)/gi)].map((match) => match[1].toLowerCase()));
  return [...new Set(created)].filter((name) => !dropped.has(name));
}

/**
 * Sleutel van een route: methode, pad en bestand (dezelfde route in twee bestanden blijft twee items).
 * @param {{ methode: string, pad: string, bestand: string }} route
 * @returns {string} Unieke sleutel.
 */
const routeKey = (route) => `${route.methode} ${route.pad} ${route.bestand}`;

/**
 * Sorteert twee tekstwaarden deterministisch (niet afhankelijk van de taal van het systeem).
 * @param {string} left
 * @param {string} right
 * @returns {number} Sorteervolgorde.
 */
const compareText = (left, right) => (left < right ? -1 : left > right ? 1 : 0);

/**
 * Voegt wat de code oplevert samen met de bestaande lijst: bestaande status blijft, nieuwe items worden `open`
 * (of `vervalt` als een regel in OUT_OF_SCOPE ze uitsluit), verdwenen items vallen weg. Het domein wordt altijd opnieuw bepaald.
 * @param {{ routes?: any[], tabellen?: any[] }} existing Huidige inventaris (mag leeg zijn).
 * @param {{ routes: { methode: string, pad: string, bestand: string }[], tabellen: string[] }} found Wat de code oplevert.
 * @returns {{ inventaris: { routes: any[], tabellen: any[] }, bijgekomen: string[], verdwenen: string[] }} Nieuwe inventaris en verschil.
 */
export function merge(existing, found) {
  const oldRoutes = new Map((existing.routes ?? []).map((route) => [routeKey(route), route]));
  const oldTables = new Map((existing.tabellen ?? []).map((table) => [table.naam, table]));
  const bijgekomen = [];
  const verdwenen = [];

  const routeMap = new Map();
  for (const route of found.routes) routeMap.set(routeKey(route), route);
  const routes = [...routeMap.values()].map((route) => {
    const old = oldRoutes.get(routeKey(route));
    if (!old) bijgekomen.push(`route ${route.methode} ${route.pad} (${route.bestand})`);
    return { methode: route.methode, pad: route.pad, bestand: route.bestand, domein: routeDomain(route.bestand), status: old ? old.status : initialStatus('route', route) };
  });
  for (const [key, old] of oldRoutes) if (!routeMap.has(key)) verdwenen.push(`route ${old.methode} ${old.pad} (${old.bestand})`);

  const tables = [...new Set(found.tabellen)].map((name) => {
    const old = oldTables.get(name);
    if (!old) bijgekomen.push(`tabel ${name}`);
    return { naam: name, domein: tableDomain(name), status: old ? old.status : initialStatus('tabel', { naam: name }) };
  });
  for (const name of oldTables.keys()) if (!tables.some((table) => table.naam === name)) verdwenen.push(`tabel ${name}`);

  routes.sort((left, right) => compareText(left.pad, right.pad) || compareText(left.methode, right.methode) || compareText(left.bestand, right.bestand));
  tables.sort((left, right) => compareText(left.naam, right.naam));
  return { inventaris: { routes, tabellen: tables }, bijgekomen, verdwenen };
}

/**
 * Beginstatus van een nieuw item: `vervalt` als een besluit het uitsluit, anders `open`.
 * @param {'route'|'tabel'} kind
 * @param {any} item
 * @returns {string} Status.
 */
function initialStatus(kind, item) {
  return OUT_OF_SCOPE.some((rule) => rule.soort === kind && rule.test(item)) ? 'vervalt' : 'open';
}

/**
 * Zoekt alle `.js`-bestanden onder een map, gesorteerd.
 * @param {string} directory Absolute map.
 * @returns {string[]} Absolute paden.
 */
function listJsFiles(directory) {
  const files = [];
  for (const entry of readdirSync(directory).sort()) {
    const full = join(directory, entry);
    if (statSync(full).isDirectory()) files.push(...listJsFiles(full));
    else if (entry.endsWith('.js')) files.push(full);
  }
  return files;
}

/**
 * Leest de code onder `root` en geeft de routes en tabellen die erin staan.
 * @param {string} root Repo-root.
 * @returns {{ routes: { methode: string, pad: string, bestand: string }[], tabellen: string[] }}
 */
export function scan(root) {
  const routeRoot = join(root, ROUTE_DIR);
  const routes = existsSync(routeRoot)
    ? listJsFiles(routeRoot).flatMap((full) => extractRoutes(readFileSync(full, 'utf8'), relative(root, full).split(sep).join('/')))
    : [];
  const schemaPath = join(root, SCHEMA_FILE);
  const tabellen = extractTables(readTextOrEmpty(schemaPath));
  return { routes, tabellen };
}

/**
 * Serialiseert een inventaris zoals het bestand eruit hoort te zien.
 * @param {any} inventory
 * @returns {string} JSON met 2 spaties en een slotnieuwe regel.
 */
export const serialize = (inventory) => `${JSON.stringify(inventory, null, 2)}\n`;

/**
 * Leest de bestaande inventaris, of een lege als het bestand nog niet bestaat.
 * @param {string} root Repo-root.
 * @returns {{ routes: any[], tabellen: any[] }}
 */
function readInventory(root) {
  const path = join(root, INVENTORY_FILE);
  const text = readTextOrEmpty(path);
  return text === '' ? { routes: [], tabellen: [] } : JSON.parse(text);
}

/**
 * Telt de items per domein en status.
 * @param {{ routes: any[], tabellen: any[] }} inventory
 * @returns {string} Tekst voor de terminal.
 */
export function summarize(inventory) {
  const lines = [];
  for (const [label, items] of [['Routes', inventory.routes], ['Tabellen', inventory.tabellen]]) {
    lines.push(`${label}: ${items.length}`);
    const perDomain = new Map();
    for (const item of items) {
      const counts = perDomain.get(item.domein) ?? Object.fromEntries(STATUSES.map((status) => [status, 0]));
      counts[item.status] += 1;
      perDomain.set(item.domein, counts);
    }
    for (const domain of [...perDomain.keys()].sort()) {
      const counts = perDomain.get(domain);
      lines.push(`  ${domain.padEnd(12)} ${STATUSES.map((status) => `${status} ${counts[status]}`).join(', ')}`);
    }
  }
  return lines.join('\n');
}

/**
 * Voert het script uit.
 * @param {string[]} args Argumenten (`--check`, `--update`, `--samenvatting`, `--root <map>`).
 * @param {string} root Repo-root.
 * @returns {number} Exitcode.
 */
export function run(args, root) {
  const mode = args.includes('--update') ? 'update' : args.includes('--samenvatting') ? 'samenvatting' : 'check';
  const existing = readInventory(root);
  if (mode === 'samenvatting') {
    console.log(summarize(existing));
    return 0;
  }
  const { inventaris, bijgekomen, verdwenen } = merge(existing, scan(root));
  const text = serialize(inventaris);
  const path = join(root, INVENTORY_FILE);
  if (mode === 'update') {
    mkdirSync(dirname(path), { recursive: true });
    writeFileSync(path, text);
    console.log(`Omzetlijst bijgewerkt: ${inventaris.routes.length} routes, ${inventaris.tabellen.length} tabellen (${bijgekomen.length} bijgekomen, ${verdwenen.length} verdwenen).`);
    return 0;
  }
  // Elke instelling van de oude app moet een regel hebben in de overnamelijst van de nieuwe app (ADR 0085).
  const settingProblems = checkSettings(root);
  for (const problem of settingProblems) console.error(problem);
  if (readTextOrEmpty(path) === text) {
    console.log(`Omzetlijst klopt: ${inventaris.routes.length} routes, ${inventaris.tabellen.length} tabellen.`);
    return settingProblems.length ? 1 : 0;
  }
  console.error('De omzetlijst (docs/omzetting/inventaris.json) loopt niet gelijk met de code in hub/.');
  if (bijgekomen.length) console.error(`\nBijgekomen (${bijgekomen.length}):\n${bijgekomen.map((line) => `  + ${line}`).join('\n')}`);
  if (verdwenen.length) console.error(`\nVerdwenen (${verdwenen.length}):\n${verdwenen.map((line) => `  - ${line}`).join('\n')}`);
  if (!bijgekomen.length && !verdwenen.length) console.error('\nHet bestand wijkt af in opmaak of in domein; werk het bij.');
  console.error(`\nOplossen: draai \`${UPDATE_COMMAND}\` en commit docs/omzetting/inventaris.json.`);
  return 1;
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  const rootIndex = process.argv.indexOf('--root');
  const root = rootIndex > -1 ? process.argv[rootIndex + 1] : join(dirname(fileURLToPath(import.meta.url)), '..', '..');
  process.exit(run(process.argv.slice(2), root));
}
