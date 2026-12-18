// Parity run part 5: click through the actions of the new SPA as a real user and record what happens.
// Usage: node p5-clicks.mjs <section ...>   (sections: beheer klanten offertes ... ; default all)
// Output: /tmp/flowrun/part5/clicks.json (merged per run). Needs the sandbox + Vite on :5173 (see screens.mjs).
import fs from 'fs';
import { chromium, pageAs, open, summary } from './p5-lib.mjs';
import { one, all, exec, close } from '../lib/db.mjs';
import { SECTIONS } from './p5-sections.mjs';

const OUT = '/tmp/flowrun/part5/clicks.json';
const results = fs.existsSync(OUT) ? JSON.parse(fs.readFileSync(OUT, 'utf8')) : {};
const wanted = process.argv.slice(2);
const browser = await chromium.launch();
const sessions = {};

/** Page + recorder for a role (one browser context per role). */
async function as(role) { return (sessions[role] ??= await pageAs(browser, role)); }

/** Records one verdict and prints it. */
function record(id, verdict, evidence, tak = '') {
  results[id] = [verdict, String(evidence).slice(0, 250), tak];
  fs.writeFileSync(OUT, JSON.stringify(results, null, 1));
  console.log(id, verdict, '-', String(evidence).slice(0, 200));
}

const ctx = { as, record, open, summary, one, all, exec, results, sleep: (ms) => new Promise((resolve) => setTimeout(resolve, ms)) };
for (const [name, run] of Object.entries(SECTIONS)) {
  if (wanted.length && !wanted.includes(name)) continue;
  console.log('== section', name);
  try { await run(ctx); } catch (error) { console.log('SECTION FAIL', name, String(error.stack).slice(0, 400)); }
}
await browser.close();
await close();
