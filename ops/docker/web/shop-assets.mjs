// Collects the webshop's own files (/assets/<name> and /assets/fonts/<name>) for nginx (Melding: TAK-0184).
// The list comes from the ASSETS table in hub/backend/src/webshop/storefront.js itself (the storefront may still change,
// so it is read, not copied), plus every picture in its assets/ folder and the Montserrat fonts, as the storefront
// served them. nginx serves the folder with the same Content-Type and Cache-Control (nginx.conf, location /assets/).
// Usage: node ops/docker/web/shop-assets.mjs <repo root> <output folder>   (--check: only verify, write nothing)
import fs from 'node:fs';
import path from 'node:path';

/** The Content-Type nginx gives per extension (nginx.conf); a table entry with another type fails the build. */
const TYPE_OF_EXTENSION = {
  '.css': 'text/css; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.webp': 'image/webp',
  '.svg': 'image/svg+xml',
};
/** The font files the storefront serves (FONT_FILE in storefront.js). */
const FONT_FILE = /^montserrat-latin-(400|600|700|800)-normal\.woff2$/;

/**
 * Reads the ASSETS table of storefront.js: name, source file and Content-Type per entry.
 * @param {string} root The repository root.
 * @returns {{ name: string, file: string, type: string }[]} The entries.
 */
export function assetTable(root) {
  const webshopDir = path.join(root, 'hub/backend/src/webshop');
  const sharedDir = path.join(root, 'hub/frontend/shared');
  const source = fs.readFileSync(path.join(webshopDir, 'storefront.js'), 'utf8');
  const table = /const ASSETS = \{\n([\s\S]*?)\n\};/.exec(source);
  if (!table) throw new Error('ASSETS table not found in storefront.js');
  const entries = [];
  for (const line of table[1].split('\n')) {
    const match = /^\s*'([^']+)': \{ file: path\.join\((SHARED_DIR|__dirname), ((?:'[^']+'(?:, )?)+)\), type: '([^']+)' \},$/.exec(line);
    if (!match) throw new Error(`Unreadable ASSETS line in storefront.js: ${line}`);
    const parts = match[3].split(', ').map((part) => part.slice(1, -1));
    entries.push({ name: match[1], file: path.join(match[2] === 'SHARED_DIR' ? sharedDir : webshopDir, ...parts), type: match[4] });
  }
  // Pictures of the shop itself (logo, hero, brands, icons) from the assets/ folder, as the storefront adds them after the table.
  for (const name of fs.readdirSync(path.join(webshopDir, 'assets')).sort()) {
    const type = { '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.svg': 'image/svg+xml' }[path.extname(name)];
    if (!type) continue;
    const index = entries.findIndex((entry) => entry.name === name);
    const entry = { name, file: path.join(webshopDir, 'assets', name), type };
    if (index >= 0) entries[index] = entry;
    else entries.push(entry);
  }
  return entries;
}

/**
 * Checks the table (served type equals nginx's type, file exists, plain name) and copies the files.
 * @param {string} root The repository root.
 * @param {?string} outputDir The folder to fill, or null to check only.
 * @returns {number} How many files.
 */
export function collect(root, outputDir) {
  const entries = assetTable(root);
  const fontsDir = path.join(root, 'hub/frontend/shared/fonts');
  const fonts = fs.readdirSync(fontsDir).filter((name) => FONT_FILE.test(name));
  if (fonts.length !== 4) throw new Error(`Expected 4 Montserrat fonts, found ${fonts.length}`);
  for (const entry of entries) {
    if (!/^[A-Za-z0-9._-]+$/.test(entry.name)) throw new Error(`Asset name not plain: ${entry.name}`);
    if (TYPE_OF_EXTENSION[path.extname(entry.name)] !== entry.type) throw new Error(`Type of ${entry.name} (${entry.type}) differs from what nginx serves for its extension`);
    if (!fs.statSync(entry.file).isFile()) throw new Error(`Missing file for ${entry.name}: ${entry.file}`);
  }
  if (outputDir) {
    fs.mkdirSync(path.join(outputDir, 'fonts'), { recursive: true });
    for (const entry of entries) fs.copyFileSync(entry.file, path.join(outputDir, entry.name));
    for (const font of fonts) fs.copyFileSync(path.join(fontsDir, font), path.join(outputDir, 'fonts', font));
  }
  return entries.length + fonts.length;
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const [root, output] = process.argv.slice(2);
  const count = collect(root || '.', output && output !== '--check' ? output : null);
  console.log(`Webshop files: ${count}`);
}
