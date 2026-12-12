// New stack: a migration that is already on master has run somewhere; changing it splits the schema history.
import { bashCommand, editedFile } from '../lib/input.mjs';
import { existsOnMaster, repoRelative } from '../lib/repo.mjs';
import { writeTargets } from '../lib/shell.mjs';

export const name = 'applied-migrations';

const MIGRATION = /^backend\/database\/migrations\/[^/\s]+\.php$/;

/** @param {string} path @param {string} cwd */
function isAppliedMigration(path, cwd) {
  if (!/database\/migrations\/[^/\s]+\.php$/.test(path)) return false;
  const rel = repoRelative(path, cwd);
  return rel !== null && MIGRATION.test(rel) && existsOnMaster(rel, cwd);
}

/** @param {string} path */
function message(path) {
  return `${path} staat al op master en mag niet meer wijzigen. Maak een nieuwe migratie met het volgende nummer (skill /nieuwe-migratie).`;
}

/** @param {import('../lib/input.mjs').HookInput} input */
export function check(input) {
  const file = editedFile(input);
  if (file !== null && isAppliedMigration(file, input.cwd)) return message(file);

  const command = bashCommand(input);
  if (command === '') return null;
  const hit = writeTargets(command).find((target) => isAppliedMigration(target, input.cwd));
  return hit === undefined ? null : message(hit);
}
