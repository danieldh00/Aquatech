// PostToolUse-hook voor Claude Code: draait na elke Edit/Write/MultiEdit op een eigen .js-bestand in hub/ de codestijlcontrole
// (tools/codestyle.js) op alleen dat bestand. Exitcode 2 + melding op stderr = Claude ziet de fout meteen.
// Uitzetten voor één sessie kan alleen door de mens: omgevingsvariabele AQUATECH_HOOKS_OFF=1.
import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { existsSync } from 'node:fs';
import { dirname, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

/** Geeft true als het pad een eigen JavaScript-bestand van de app is (geen vendor, node_modules of fixtures). */
export function isOwnSource(relativePath) {
  return /^hub\/(?:backend\/(?:src|test|tools)|frontend)\/.+\.js$/.test(relativePath) && !/\/(?:vendor|node_modules|fixtures)\//.test(relativePath);
}

/** Leest stdin volledig als tekst. */
async function readStdin() {
  const chunks = [];
  for await (const chunk of process.stdin) chunks.push(chunk);
  return Buffer.concat(chunks).toString('utf8');
}

/** Hoofdprogramma: bepaalt het bestand uit de toolaanroep en draait de codestijlcontrole erop. */
async function main() {
  if (process.env.AQUATECH_HOOKS_OFF === '1') return;
  let payload;
  try {
    payload = JSON.parse(await readStdin());
  } catch {
    return;
  }
  const filePath = payload?.tool_input?.file_path;
  if (!filePath) return;
  const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
  const relativePath = relative(projectRoot, resolve(filePath)).split('\\').join('/');
  if (!isOwnSource(relativePath) || !existsSync(resolve(filePath))) return;
  if (!existsSync(resolve(projectRoot, 'hub', 'backend', 'node_modules', 'acorn'))) return; // dependencies niet geïnstalleerd: niets te controleren
  // Bestanden uit de codestijl-baseline zijn nog niet opgeschoond: die slaan we over (alleen bij flink aanraken opschonen).
  const codestyle = createRequire(import.meta.url)(resolve(projectRoot, 'hub', 'backend', 'tools', 'codestyle.js'));
  if (codestyle.readBaseline().includes(relativePath.replace(/^hub\//, ''))) return;
  const run = spawnSync('node', ['tools/codestyle.js', resolve(filePath)], { cwd: resolve(projectRoot, 'hub', 'backend'), encoding: 'utf8', timeout: 20000 });
  if (run.status !== 0 && run.status !== null) {
    process.stderr.write(`Codestijl (${relativePath}):\n${run.stdout}${run.stderr}`);
    process.exit(2);
  }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) await main();
