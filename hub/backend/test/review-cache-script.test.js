// Tests for .github/scripts/review-cache.sh: the diff key stays equal after a master rebase and changes with the diff.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const SCRIPT = path.join(__dirname, '..', '..', '..', '.github', 'scripts', 'review-cache.sh');

/**
 * Runs git in a directory and returns trimmed output.
 * @param {string} cwd working directory
 * @param {...string} args git arguments
 * @returns {string} trimmed stdout
 */
function git(cwd, ...args) {
  return execFileSync('git', args, { cwd, encoding: 'utf8' }).trim();
}

/**
 * Returns the review-cache key for base...head.
 * @param {string} cwd repository directory
 * @param {string} base base ref
 * @param {string} head head ref
 * @returns {string} key
 */
function keyOf(cwd, base, head) {
  return execFileSync('bash', [SCRIPT, 'hash', base, head], { cwd, encoding: 'utf8' }).trim();
}

test('review-cache key survives a master rebase and changes with the diff', () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'review-cache-'));
  try {
    git(dir, 'init', '-q', '-b', 'master');
    git(dir, 'config', 'user.email', 'a@b.c');
    git(dir, 'config', 'user.name', 'x');
    const lines = Array.from({ length: 30 }, (_, index) => `line ${index}`).join('\n') + '\n';
    fs.writeFileSync(path.join(dir, 'file.txt'), lines);
    git(dir, 'add', '.');
    git(dir, 'commit', '-qm', 'base');
    git(dir, 'checkout', '-qb', 'pr');
    fs.writeFileSync(path.join(dir, 'file.txt'), lines.replace('line 20', 'changed 20'));
    git(dir, 'commit', '-qam', 'pr');
    const before = keyOf(dir, 'master', 'pr');

    git(dir, 'checkout', '-q', 'master');
    fs.writeFileSync(path.join(dir, 'file.txt'), 'new top\n' + lines);
    git(dir, 'commit', '-qam', 'master moves');
    git(dir, 'checkout', '-q', 'pr');
    git(dir, 'rebase', '-q', 'master');
    assert.strictEqual(keyOf(dir, 'master', 'pr'), before);

    fs.appendFileSync(path.join(dir, 'file.txt'), 'extra\n');
    git(dir, 'commit', '-qam', 'more');
    assert.notStrictEqual(keyOf(dir, 'master', 'pr'), before);
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
});
