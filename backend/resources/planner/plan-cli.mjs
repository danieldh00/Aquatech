// Rekent één plan uit voor de backend (ADR 0075): leest { method, args } als JSON op stdin, draait de plannerkern
// (frontend/src/planner/kern, in het image gekopieerd naar resources/planner/kern) en schrijft { result } of
// { failed } als JSON op stdout. App\Domains\Planner\PlanKernel start dit per berekening met een tijdslimiet.
import { pathToFileURL } from 'node:url';
import { join } from 'node:path';

const METHODS = new Set(['buildPlan', 'summarizePlan', 'sanitizeLibrary', 'quoteLinesFromPlan', 'workOrderZones']);

/**
 * Leest alles van stdin.
 * @returns {Promise<string>} De invoer.
 */
async function readInput() {
  const chunks = [];
  for await (const chunk of process.stdin) chunks.push(chunk);
  return Buffer.concat(chunks).toString('utf8');
}

try {
  const kernDir = process.argv[2];
  const { method, args } = JSON.parse(await readInput());
  if (!kernDir || !METHODS.has(method) || !Array.isArray(args)) throw new Error('ongeldige opdracht');
  const builder = await import(pathToFileURL(join(kernDir, 'plan-builder.js')).href);
  process.stdout.write(JSON.stringify({ result: builder[method](...args) }));
} catch (error) {
  process.stdout.write(JSON.stringify({ failed: true, message: String((error && error.message) || error).slice(0, 200) }));
}
