#!/usr/bin/env node
// Golden outputs of the work order core of the old app (hub/frontend/werkorders/workorder-core.js: fromQuote steps and
// materials, progress), for the parity test of the new stack (WorkOrderBook::stepsFromQuote/materialsFromQuote,
// WorkOrderData::clean/progress). Pure functions, no database. Quantities are in hundredths, as in the new stack.
// Output: backend/tests/Fixtures/Pariteit/werkorder.json. Regenerate: node scripts/omzetting/pariteit/werkorder.mjs
// Check mode: node scripts/omzetting/pariteit/werkorder.mjs --check  (fails when the committed file is stale)
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const WorkOrderCore = require(path.join(root, 'hub/frontend/werkorders/workorder-core.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/werkorder.json');
const CASES = 200;
const LABOUR = [
  'Wateraansluiting maken', 'Sleuven graven en leidingen leggen', 'Ventielkast plaatsen', 'Waterpunt plaatsen',
  'Sproeiers plaatsen en afstellen', 'Druppelslang leggen', 'Druppelaars plaatsen', 'Beregeningscomputer aansluiten',
  'Inregelen en opleveren', 'Testen van de installatie', 'Grond afvoeren', 'Bestrating herstellen', '',
];
const MATERIAL = ['PE-buis 25 mm', 'Rotor 5004', 'Ventiel 1"', 'Druppelslang 16 mm', 'Knelkoppeling 25x25'];

/**
 * Seeded pseudo-random generator (mulberry32), so every run makes the same cases.
 * @param {number} seed The start value.
 * @returns {() => number} A function that returns a number from 0 (inclusive) to 1 (exclusive).
 */
function seededRandom(seed) {
  let state = seed >>> 0;
  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let mixed = Math.imul(state ^ (state >>> 15), 1 | state);
    mixed = (mixed + Math.imul(mixed ^ (mixed >>> 7), 61 | mixed)) ^ mixed;
    return ((mixed ^ (mixed >>> 14)) >>> 0) / 4294967296;
  };
}

const random = seededRandom(20261213);

/**
 * A whole number from min to max (both inclusive).
 * @param {number} min Lowest value.
 * @param {number} max Highest value.
 * @returns {number} The number.
 */
const between = (min, max) => min + Math.floor(random() * (max - min + 1));

/**
 * One element of a list.
 * @param {Array} list The list.
 * @returns {*} A random element.
 */
const pick = (list) => list[between(0, list.length - 1)];

/**
 * One random quote line in the new shape (quantity in hundredths), with the optional flags of the old quote.
 * @returns {object} The line.
 */
function randomLine() {
  const labour = random() < 0.5;
  return {
    section: labour ? 'arbeid' : 'materiaal',
    code: labour ? null : pick(['PE25', 'RB5004', 'VT1', null]),
    description: labour ? pick(LABOUR) : pick(MATERIAL),
    quantity_hundredths: pick([between(1, 40) * 100, between(1, 4000), 50]),
    unit: labour ? pick(['uur', 'u', 'Uren', 'st', '', null]) : pick(['m', 'st', null]),
    optional: random() < 0.15,
    selected: random() < 0.5,
  };
}

/**
 * Cases: quote lines → steps and materials, then progress with some steps done and some materials picked.
 * @returns {object[]} The cases.
 */
function cases() {
  const list = [];
  for (let index = 0; index < CASES; index++) {
    const lines = Array.from({ length: between(0, 9) }, randomLine);
    const quote = { id: 'q1', number: 'O2026-0001', data: { title: 'Test', lines: lines.map((line) => ({ section: line.section, code: line.code ?? '', description: line.description, qty: line.quantity_hundredths / 100, unit: line.unit ?? '', optional: line.optional, selected: line.selected })) } };
    const data = WorkOrderCore.fromQuote(quote).data;
    const done = data.steps.map(() => random() < 0.4);
    const actual = data.steps.map(() => (random() < 0.3 ? between(0, 800) / 100 : 0));
    const picked = data.materials.map(() => random() < 0.5);
    const progress = WorkOrderCore.progress({
      steps: data.steps.map((step, position) => ({ ...step, done: done[position], actualHours: actual[position] })),
      materials: data.materials.map((material, position) => ({ ...material, picked: picked[position] })),
    });
    list.push({
      input: { lines, done, actual_hours: actual, picked },
      old: {
        steps: data.steps.map((step) => ({ phase: step.phase, title: step.title, hours_hundredths: Math.round(step.hours * 100) })),
        materials: data.materials.map((material) => ({ code: material.code, description: material.description, quantity_hundredths: Math.round(material.qty * 100), unit: material.unit })),
        progress: { steps: progress.steps, done: progress.done, pct: progress.pct, hours_hundredths: Math.round(progress.hours * 100), actual_hours_hundredths: Math.round(progress.actualHours * 100), materials: progress.materials, picked: progress.picked },
      },
    });
  }
  return list;
}

const golden = { note: 'Generated by scripts/omzetting/pariteit/werkorder.mjs from the old hub/ work order core. Do not edit by hand.', cases: cases() };
// One case per line: small enough to commit, and a diff shows which case changed.
const text = `{\n${Object.entries(golden).map(([key, value]) => (Array.isArray(value)
  ? `${JSON.stringify(key)}: [\n${value.map((entry) => JSON.stringify(entry)).join(',\n')}\n]`
  : `${JSON.stringify(key)}: ${JSON.stringify(value)}`)).join(',\n')}\n}\n`;
if (process.argv.includes('--check')) {
  const current = readFileSync(OUTPUT, 'utf8');
  if (current !== text) {
    console.error('werkorder.json is stale: run node scripts/omzetting/pariteit/werkorder.mjs');
    process.exit(1);
  }
  console.log('werkorder.json up to date');
} else {
  writeFileSync(OUTPUT, text);
  console.log(`written ${OUTPUT}`);
}
