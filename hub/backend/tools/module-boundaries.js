// @ts-check
/**
 * Modulegrenzen (H-06): welke map onder `src/` een bestand uit een andere map onder `src/` laadt. De bestaande
 * verbindingen staan in `tools/module-boundaries-baseline.json`; een nieuwe verbinding laat de test falen, zodat
 * een afhankelijkheid tussen twee onderwerpen een bewuste keuze is. Gebruik: `node tools/module-boundaries.js [--update]`.
 */
const fs = require('fs');
const path = require('path');

const SOURCE_DIR = path.join(__dirname, '..', 'src');
const BASELINE_FILE = path.join(__dirname, 'module-boundaries-baseline.json');

/**
 * Geeft alle `.js`-bestanden onder een map terug.
 * @param {string} directory Map om te doorlopen.
 * @returns {string[]} Volledige paden.
 */
function listJavaScriptFiles(directory) {
  return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(directory, entry.name);
    if (entry.isDirectory()) return listJavaScriptFiles(full);
    return entry.name.endsWith('.js') ? [full] : [];
  });
}

/**
 * Zoekt in de broncode van één bestand de mappen onder `src/` die het laadt.
 * @param {string} file Pad van het bestand.
 * @param {string} source De broncode.
 * @returns {string[]} Verbindingen als `van->naar`.
 */
function edgesOf(file, source) {
  const from = path.relative(SOURCE_DIR, file).split(path.sep)[0];
  if (!fs.statSync(path.join(SOURCE_DIR, from)).isDirectory()) return [];
  const edges = [];
  for (const match of source.matchAll(/require\(\s*['"](\.[^'"]+)['"]\s*\)/g)) {
    const target = path.relative(SOURCE_DIR, path.resolve(path.dirname(file), match[1])).split(path.sep);
    if (target[0] && target[0] !== '..' && target[0] !== from && fs.existsSync(path.join(SOURCE_DIR, target[0])) && fs.statSync(path.join(SOURCE_DIR, target[0])).isDirectory()) edges.push(`${from}->${target[0]}`);
  }
  return edges;
}

/**
 * Verzamelt alle verbindingen tussen mappen onder `src/`.
 * @returns {string[]} Gesorteerde, unieke verbindingen.
 */
function scanEdges() {
  const edges = new Set();
  for (const file of listJavaScriptFiles(SOURCE_DIR)) for (const edge of edgesOf(file, fs.readFileSync(file, 'utf8'))) edges.add(edge);
  return [...edges].sort();
}

/**
 * Leest de toegestane verbindingen.
 * @returns {string[]} Verbindingen uit de baseline.
 */
function readBaseline() {
  return JSON.parse(fs.readFileSync(BASELINE_FILE, 'utf8'));
}

if (require.main === module && process.argv.includes('--update')) {
  fs.writeFileSync(BASELINE_FILE, `${JSON.stringify(scanEdges(), null, 2)}\n`);
  console.log('Baseline bijgewerkt.');
}

module.exports = { scanEdges, readBaseline, edgesOf };
