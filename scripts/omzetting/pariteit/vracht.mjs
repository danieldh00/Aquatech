#!/usr/bin/env node
// Golden outputs of the freight core of the old app (hub/backend/src/artikelen/freight.js: resolveRule and allocate),
// for the parity test of the new stack (FreightRules::resolve, FreightAllocation::allocate). Pure functions, no database.
// Inputs are in the units of the new stack: cents, percentages in basis points, quantities in ten-thousandths.
// Output: backend/tests/Fixtures/Pariteit/vracht.json. Regenerate: node scripts/omzetting/pariteit/vracht.mjs
// Check mode: node scripts/omzetting/pariteit/vracht.mjs --check  (fails when the committed file is stale)
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const Freight = require(path.join(root, 'hub/backend/src/artikelen/freight.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/vracht.json');
const CASES = 250;
const SCALE = 10000;
const UNITS = [
  { key: 'trailer', ldm: '13.6' },
  { key: 'container-40ft', ldm: '12' },
  { key: 'europallet', ldm: '0.4' },
  { key: 'blokpallet', ldm: '0.5' },
];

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
 * The settings of the old app for a default percentage in basis points.
 * @param {number} defaultBp The default percentage in basis points.
 * @returns {{ defaultPct: number, units: { key: string, ldm: number }[] }} The old settings.
 */
const oldSettings = (defaultBp) => ({ defaultPct: defaultBp / 100, units: UNITS.map((unit) => ({ key: unit.key, ldm: Number(unit.ldm) })) });

/**
 * A random own rule in the new shape (mode, pct_bp, per_quantity, unit), or null for "no rule".
 * @returns {{ mode: string, pct_bp: number|null, per_quantity: number|null, unit: string }|null} The rule.
 */
function randomRule() {
  const kind = pick(['none', 'none', 'empty', 'pct', 'pct', 'pct_default', 'unit', 'unit', 'unit_bad']);
  if (kind === 'none') return null;
  if (kind === 'empty') return { mode: '', pct_bp: null, per_quantity: null, unit: '' };
  if (kind === 'pct') return { mode: 'percentage', pct_bp: between(0, 2500), per_quantity: null, unit: '' };
  if (kind === 'pct_default') return { mode: 'percentage', pct_bp: null, per_quantity: null, unit: '' };
  if (kind === 'unit') return { mode: 'per_eenheid', pct_bp: null, per_quantity: between(1, 400) * SCALE, unit: pick(UNITS).key };
  return { mode: 'per_eenheid', pct_bp: null, per_quantity: pick([null, between(1, 50) * SCALE]), unit: pick(['', 'onbekend', 'trailer']) };
}

/**
 * The old shape of a rule.
 * @param {{ mode: string, pct_bp: number|null, per_quantity: number|null, unit: string }|null} rule The rule in the new shape.
 * @returns {object|null} The rule as resolveRule reads it.
 */
const oldRule = (rule) => (rule === null ? null : { mode: rule.mode, pct: rule.pct_bp === null ? null : rule.pct_bp / 100, perQty: rule.per_quantity === null ? null : rule.per_quantity / SCALE, unit: rule.unit });

/**
 * Cases for resolveRule: five levels, nearest first.
 * @returns {object[]} The cases.
 */
function resolveCases() {
  const cases = [];
  for (let index = 0; index < CASES; index++) {
    const defaultBp = pick([300, 300, 500, between(0, 1500)]);
    const sources = ['artikel', 'artikelgroep', 'categorie', 'categorie', 'hoofdcategorie'];
    const rules = sources.map(() => (random() < 0.6 ? null : randomRule()));
    const old = Freight.resolveRule({ item: oldRule(rules[0]), group: oldRule(rules[1]), category: oldRule(rules[2]), middle: oldRule(rules[3]), parent: oldRule(rules[4]) }, oldSettings(defaultBp));
    cases.push({
      input: { default_pct_bp: defaultBp, levels: sources.map((source, position) => ({ source, rule: rules[position] })) },
      old: { mode: old.mode, pct_bp: Math.round(old.pct * 100), per_quantity: old.perQty === null ? null : Math.round(old.perQty * SCALE), unit: old.unit, source: old.source, warning: old.warning ?? null },
    });
  }
  return cases;
}

/**
 * Cases for allocate: one shipment with 1-6 lines and an invoice amount.
 * @returns {object[]} The cases.
 */
function allocateCases() {
  const cases = [];
  for (let index = 0; index < CASES; index++) {
    const count = between(1, 6);
    const lines = [];
    for (let position = 0; position < count; position++) {
      const quantity = pick([between(1, 200) * SCALE, between(1, 2000) * 5000, between(1, 99999)]);
      const unitCost = random() < 0.15 ? null : between(1, 50000);
      const unit = pick(UNITS);
      const rule = random() < 0.5
        ? { mode: 'percentage', pct_bp: pick([300, 500, between(0, 2500)]), per_quantity: null, ldm: null }
        : { mode: 'per_eenheid', pct_bp: 300, per_quantity: between(1, 400) * SCALE, ldm: unit.ldm };
      lines.push({ id: `regel-${position + 1}`, quantity, unit_cost_cents: unitCost, rule });
    }
    const amount = pick([between(100, 50000), between(1, 500000), 0]);
    const old = Freight.allocate(amount / 100, lines.map((line) => ({
      id: line.id,
      qty: line.quantity / SCALE,
      unitCost: line.unit_cost_cents === null ? null : line.unit_cost_cents / 100,
      rule: { mode: line.rule.mode, pct: line.rule.pct_bp / 100, perQty: line.rule.per_quantity === null ? null : line.rule.per_quantity / SCALE, ldm: line.rule.ldm === null ? null : Number(line.rule.ldm) },
    })));
    const amounts = {};
    for (const [id, euros] of old.amounts) amounts[id] = Math.round(euros * 100);
    cases.push({ input: { amount_cents: amount, lines }, old: { amounts, basis: old.basis } });
  }
  return cases;
}

const golden = {
  note: 'Generated by scripts/omzetting/pariteit/vracht.mjs from the old hub/ freight core. Do not edit by hand.',
  resolve: resolveCases(),
  allocate: allocateCases(),
};
// One case per line: small enough to commit, and a diff shows which case changed.
const text = `{\n${Object.entries(golden).map(([key, value]) => (Array.isArray(value)
  ? `${JSON.stringify(key)}: [\n${value.map((entry) => JSON.stringify(entry)).join(',\n')}\n]`
  : `${JSON.stringify(key)}: ${JSON.stringify(value)}`)).join(',\n')}\n}\n`;
if (process.argv.includes('--check')) {
  const current = readFileSync(OUTPUT, 'utf8');
  if (current !== text) {
    console.error('vracht.json is stale: run node scripts/omzetting/pariteit/vracht.mjs');
    process.exit(1);
  }
  console.log('vracht.json up to date');
} else {
  writeFileSync(OUTPUT, text);
  console.log(`written ${OUTPUT}`);
}
