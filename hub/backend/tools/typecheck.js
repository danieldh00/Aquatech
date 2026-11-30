// Typecontrole in kleine stappen (zie CLAUDE.md, "Typecontrole"): bewaakt dat elk backendbestand
// buiten tools/typecheck-baseline.json `// @ts-check` heeft en dat `tsc` geen fouten vindt.
// De lijst met nog niet gecontroleerde bestanden wordt alleen korter. Gebruik: `npm run typecheck`
// (alleen tsc) of `node tools/typecheck.js` (ook de controle op de lijst).
const fs = require('fs');
const path = require('path');
const { spawnSync } = require('child_process');

const BACKEND_ROOT = path.resolve(__dirname, '..');
const BASELINE_FILE = path.join(__dirname, 'typecheck-baseline.json');
const PRAGMA = '// @ts-check';

/**
 * Zoekt recursief alle JavaScript-bestanden van de backendbron.
 * @returns {string[]} Paden relatief aan backend/, met '/' als scheidingsteken, gesorteerd.
 */
function listSourceFiles() {
  const found = [];
  /**
   * Loopt één map door en voegt de .js-bestanden toe aan `found`.
   * @param {string} relativeDir Map relatief aan backend/.
   * @returns {void}
   */
  const visit = (relativeDir) => {
    for (const entry of fs.readdirSync(path.join(BACKEND_ROOT, relativeDir), { withFileTypes: true })) {
      const relativePath = `${relativeDir}/${entry.name}`;
      if (entry.isDirectory()) visit(relativePath);
      else if (entry.name.endsWith('.js')) found.push(relativePath);
    }
  };
  visit('src');
  return found.sort();
}

/**
 * Leest de lijst met bestanden die nog niet op typefouten gecontroleerd worden.
 * @returns {string[]} Paden relatief aan backend/.
 */
function readBaseline() {
  return JSON.parse(fs.readFileSync(BASELINE_FILE, 'utf8'));
}

/**
 * Geeft aan of een bestand `// @ts-check` heeft in de aanloop (vóór de eerste code).
 * @param {string} file Pad relatief aan backend/.
 * @returns {boolean} Waar als de pragma er staat.
 */
function hasPragma(file) {
  const lines = fs.readFileSync(path.join(BACKEND_ROOT, file), 'utf8').split('\n');
  let inBlock = false;
  for (const line of lines) {
    const text = line.trim();
    if (inBlock) {
      if (text.includes('*/')) inBlock = false;
      continue;
    }
    if (text === PRAGMA) return true;
    if (text === '' || text.startsWith('//')) continue;
    if (text.startsWith('/*')) {
      if (!text.includes('*/')) inBlock = true;
      continue;
    }
    return false;
  }
  return false;
}

/**
 * Zet `// @ts-check` in een bestand, direct onder het kopcommentaar.
 * @param {string} file Pad relatief aan backend/.
 * @returns {void}
 */
function addPragma(file) {
  const fullPath = path.join(BACKEND_ROOT, file);
  const lines = fs.readFileSync(fullPath, 'utf8').split('\n');
  let index = 0;
  let inBlock = false;
  for (; index < lines.length; index++) {
    const text = lines[index].trim();
    if (inBlock) {
      if (text.includes('*/')) inBlock = false;
      continue;
    }
    if (text === '' || text.startsWith('//')) continue;
    if (text.startsWith('/*')) {
      if (!text.includes('*/')) inBlock = true;
      continue;
    }
    break;
  }
  // Staat er alleen een JSDoc-blok van de eerste functie boven, dan hoort de pragma bovenaan (anders raakt dat blok los van de functie).
  if (index > 0 && lines[index - 1].trim() === '*/') index = 0;
  lines.splice(index, 0, PRAGMA);
  fs.writeFileSync(fullPath, lines.join('\n'));
}

/**
 * Draait `tsc --noEmit` en geeft de foutregels terug.
 * @returns {string[]} Eén regel per fout (leeg als alles klopt).
 */
function runTsc() {
  const tsc = path.join(BACKEND_ROOT, 'node_modules', 'typescript', 'bin', 'tsc');
  const result = spawnSync(process.execPath, [tsc, '-p', BACKEND_ROOT, '--pretty', 'false'], { encoding: 'utf8' });
  return `${result.stdout}${result.stderr}`.split('\n').filter((line) => /error TS\d+/.test(line));
}

module.exports = { listSourceFiles, readBaseline, hasPragma, addPragma, runTsc };

if (require.main === module) {
  const baseline = new Set(readBaseline());
  const problems = [];
  for (const file of listSourceFiles()) {
    const checked = hasPragma(file);
    if (!checked && !baseline.has(file)) problems.push(`${file}: voeg ${PRAGMA} toe (of zet het bestand in de lijst, alleen met reden)`);
    if (checked && baseline.has(file)) problems.push(`${file}: haal het uit tools/typecheck-baseline.json`);
  }
  problems.push(...runTsc());
  if (problems.length) {
    console.error(problems.join('\n'));
    process.exit(1);
  }
  console.log('Typecontrole: geen fouten.');
}
