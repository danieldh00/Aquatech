// Appends one flow outcome to $FLOWRUN_WORK/flows.jsonl so report.py can put it in the Excel.
import fs from 'fs';
import { WORK } from '../lib/env.mjs';

/**
 * Records and prints a flow outcome.
 * @param {string} flow Flow id (F3 ...).
 * @param {string} what What the flow does.
 * @param {string} result same | different | not run.
 * @param {string} evidence What was compared and seen.
 */
export function record(flow, what, result, evidence) {
  const line = { flow, what, result, evidence, at: new Date().toISOString() };
  fs.appendFileSync(`${WORK}/flows.jsonl`, JSON.stringify(line) + '\n');
  console.log(`${flow} ${result}: ${evidence}`);
}
