/**
 * Refuses a pull request whose migration number is taken by another branch (Melding: TAK-0396). MigrationNumberingTest
 * only sees the branch itself, so two pull requests with the same number were both green and broke develop for everyone.
 *
 * Works without a check at the moment of merging: every push runs this after the branch is on GitHub, so of two branches
 * with one number at least the one that is checked last sees the other, on its branch or already on develop. That is also why
 * both are refused and not only the newest: which one that is cannot be told from a check that ran before the other push.
 */
const { execFileSync } = require('node:child_process');

const MIGRATIONS = 'backend/database/migrations';
/** The branches that hold what is merged. */
const MERGED = ['develop', 'master'];

/**
 * Compares the migrations a branch adds with those of all other branches of the remote.
 * @param {{cwd: string, ownBranch: string, remote?: string}} options Repository with all remote branches fetched, the name of the branch of this pull request.
 * @returns {string[]} Problems (empty when every new number is free).
 */
function checkMigrationNumbers({ cwd, ownBranch, remote = 'origin' }) {
  const git = (args, input) => execFileSync('git', args, { cwd, encoding: 'utf8', input, maxBuffer: 1 << 28 });
  const files = (tree) => git(['ls-tree', '--name-only', tree]).split('\n').filter((name) => /^\d{4}_.*\.php$/.test(name));
  const prefix = `refs/remotes/${remote}/`;
  const branches = git(['for-each-ref', '--format=%(refname)', prefix]).split('\n').filter(Boolean).map((ref) => ref.slice(prefix.length)).filter((name) => name !== 'HEAD');
  // One line per branch: the id of its folder with migrations, or "<name> missing". Most branches share a folder.
  const trees = git(['cat-file', '--batch-check=%(objectname) %(objecttype)'], [...branches.map((name) => `${prefix}${name}:${MIGRATIONS}`), `HEAD:${MIGRATIONS}`].join('\n')).trim().split('\n').map((line) => (line.endsWith(' tree') ? line.split(' ')[0] : null));
  const own = trees.pop();
  const merged = new Set(branches.flatMap((name, index) => (MERGED.includes(name) && trees[index] ? files(trees[index]) : [])));
  const added = own ? files(own).filter((name) => !merged.has(name)) : [];
  if (!added.length) return [];

  // Per folder one branch that has it; develop and master last, so they are named rather than a branch that equals them.
  const holders = new Map();
  for (const name of [...branches.filter((branch) => !MERGED.includes(branch) && branch !== ownBranch), ...MERGED]) {
    const tree = trees[branches.indexOf(name)];
    if (tree) holders.set(tree, name);
  }
  const taken = new Map([...holders].flatMap(([tree, branch]) => files(tree).map((name) => [name, branch])));
  // 0900-0999 are the import tables of the old app (docs/omzetting/migratienummers.md).
  const free = String(Math.max(0, ...[...taken.keys(), ...added].map((name) => Number(name.slice(0, 4))).filter((number) => number < 900 || number > 999)) + 1).padStart(4, '0');
  const problems = [];
  for (const mine of added) {
    for (const [other, branch] of taken) {
      if (other === mine || other.slice(0, 4) !== mine.slice(0, 4)) continue;
      problems.push(`Migratienummer ${mine.slice(0, 4)} is al bezet: ${mine} in deze PR en ${other} op ${branch}. Geef de migratie die nog niet op develop staat een vrij nummer, vanaf ${free}; daarna opnieuw pushen (of deze controle opnieuw starten als de andere branch hernoemt).`);
    }
  }
  return problems;
}

module.exports = { checkMigrationNumbers };
