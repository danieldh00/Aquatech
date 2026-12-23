// Tests of scripts/release/migration-numbers.js on a real temporary git repository with a remote.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { checkMigrationNumbers } = require('./migration-numbers');

const FOLDER = 'backend/database/migrations';

/**
 * A clone with a remote whose develop and master hold migration 0001.
 * @returns {{push: function(string, string[]): void, check: function(string): string[], merge: function(string): void}} Helpers.
 */
function makeWorld() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'migration-numbers-'));
  const cwd = path.join(root, 'clone');
  const git = (...args) => execFileSync('git', ['-c', 'user.name=t', '-c', 'user.email=t@example.test', '-c', 'commit.gpgsign=false', ...args], { cwd: fs.existsSync(cwd) ? cwd : root, encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'] });
  git('init', '-q', '--bare', 'remote.git');
  git('init', '-q', '-b', 'master', 'clone');
  git('remote', 'add', 'origin', path.join(root, 'remote.git'));
  const world = {
    /** Makes a branch from develop with these migrations and pushes it. */
    push(branch, names) {
      git('checkout', '-q', '-B', branch, ...(branch === 'master' ? [] : ['origin/develop']));
      fs.mkdirSync(path.join(cwd, FOLDER), { recursive: true });
      for (const name of names) fs.writeFileSync(path.join(cwd, FOLDER, name), name);
      git('add', '-A');
      git('commit', '-q', '--allow-empty', '-m', branch);
      git('push', '-q', '-f', 'origin', branch);
      git('fetch', '-q', 'origin');
    },
    /** What the check says about a branch, as CI runs it: on the branch merged with develop. */
    check(branch) {
      git('checkout', '-q', '--detach', `origin/${branch}`);
      git('merge', '-q', '-m', 'merge', 'origin/develop');
      return checkMigrationNumbers({ cwd, ownBranch: branch });
    },
    merge(branch) {
      git('checkout', '-q', '--detach', 'origin/develop');
      git('merge', '-q', '--squash', `origin/${branch}`);
      git('commit', '-q', '-m', branch);
      git('push', '-q', 'origin', 'HEAD:refs/heads/develop');
      git('fetch', '-q', 'origin');
    },
  };
  world.push('master', ['0001_start.php', '0900_import.php']);
  git('push', '-q', 'origin', 'master:develop');
  git('fetch', '-q', 'origin');
  return world;
}

test('a number that another open branch uses is refused, on both branches', () => {
  const world = makeWorld();
  world.push('claude/a', ['0002_a.php']);
  assert.deepStrictEqual(world.check('claude/a'), []);
  world.push('claude/b', ['0002_b.php', '0003_b.php']);
  const [problem, ...rest] = world.check('claude/b');
  assert.match(problem, /0002_b\.php in deze PR en 0002_a\.php op claude\/a.*vanaf 0004/);
  assert.deepStrictEqual(rest, []);
  // Were b checked before a was pushed, then this is the check that stops it.
  assert.strictEqual(world.check('claude/a').length, 1);
});

test('a number that was merged into develop in the meantime is refused, also when the branch is gone or equal', () => {
  const world = makeWorld();
  world.push('claude/b', ['0002_b.php']);
  world.push('claude/a', ['0002_a.php']);
  world.merge('claude/a');
  assert.match(world.check('claude/b')[0], /0002_a\.php op develop/);
  // The merged branch itself, and a branch without a migration of its own, are fine.
  assert.deepStrictEqual(world.check('claude/a'), []);
  world.push('claude/c', []);
  assert.deepStrictEqual(world.check('claude/c'), []);
});

test('the same file on two branches is no clash', () => {
  const world = makeWorld();
  world.push('claude/a', ['0002_a.php']);
  world.push('claude/a-2', ['0002_a.php', '0003_b.php']);
  assert.deepStrictEqual(world.check('claude/a-2'), []);
});
