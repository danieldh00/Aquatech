// The database part of the old compose project on apps01 (deploy/apps01), which still runs PostgreSQL for the new stack:
// compose.localdb.yml without published ports or secrets in variables, the nightly timer, and pg-backup.sh with a fake
// docker: every schema that exists gets an encrypted, verified dump; the old schema `aquatech` is skipped once servertaak
// 0014 dropped it, a missing schema hub is an error (Melding: TAK-0205).

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');

const DEPLOY_DIR = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01');
const PG_BACKUP = path.join(DEPLOY_DIR, 'localdb', 'pg-backup.sh');

/**
 * Reads a file from deploy/apps01.
 * @param {string} relativePath Path inside deploy/apps01.
 * @returns {string} The content.
 */
const read = (relativePath) => fs.readFileSync(path.join(DEPLOY_DIR, relativePath), 'utf8');

// Fake docker: the container is healthy; psql answers whether a schema exists (FAKE_SCHEMAS, or nothing with
// FAKE_DB_DOWN); pg_dump writes a few bytes; pg_restore -l prints a table of contents with one table.
const FAKE_DOCKER = `#!/usr/bin/env bash
echo "$*" >> "$FAKE_STATE/calls.log"
case "$1" in
  inspect) echo healthy; exit 0 ;;
  exec)
    all="$*"
    if [[ "$all" == *pg_namespace* ]]; then
      [[ -z "\${FAKE_DB_DOWN:-}" ]] || exit 2
      schema="$(sed -n "s/.*nspname = '\\([a-z_]*\\)'.*/\\1/p" <<<"$all")"
      if [[ " $FAKE_SCHEMAS " == *" $schema "* ]]; then echo 1; else echo 0; fi
      exit 0
    fi
    if [[ "$all" == *pg_dump* ]]; then echo "dump of $all"; exit 0; fi
    if [[ "$all" == *"pg_restore -l"* ]]; then cat >/dev/null; echo '200; 1259 16400 TABLE hub users app_migrate'; exit 0; fi
    exit 0 ;;
esac
exit 0
`;

/**
 * Builds a fake apps01 directory with a master key and the fake docker.
 * @returns {{ appDir: string, run: (env?: object) => { status: number, output: string, calls: string }, dumps: () => string[] }} helpers
 */
function install() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-pgbackup-'));
  const appDir = path.join(root, 'app');
  const bin = path.join(root, 'bin');
  const state = path.join(root, 'state');
  for (const dir of [path.join(appDir, 'secrets'), bin, state]) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(appDir, 'secrets', 'master-key'), 'k'.repeat(64));
  fs.writeFileSync(path.join(bin, 'docker'), FAKE_DOCKER, { mode: 0o755 });
  const run = (env = {}) => {
    const result = spawnSync('bash', [PG_BACKUP], { env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APP_DIR: appDir, FAKE_STATE: state, FAKE_SCHEMAS: 'aquatech hub', ...env }, encoding: 'utf8', timeout: 60000 });
    const calls = fs.existsSync(path.join(state, 'calls.log')) ? fs.readFileSync(path.join(state, 'calls.log'), 'utf8') : '';
    return { status: result.status, output: `${result.stdout}${result.stderr}`, calls };
  };
  const dumps = () => (fs.existsSync(path.join(appDir, 'backups', 'postgres')) ? fs.readdirSync(path.join(appDir, 'backups', 'postgres')).filter((name) => name.endsWith('.dump.enc')).sort() : []);
  return { appDir, run, dumps };
}

const available = spawnSync('bash', ['-c', 'command -v openssl sha256sum flock']).status === 0;

test('pg-backup.sh parses and is executable', () => {
  const result = spawnSync('bash', ['-n', PG_BACKUP], { encoding: 'utf8' });
  assert.strictEqual(result.status, 0, result.stderr);
  assert.ok(fs.statSync(PG_BACKUP).mode & 0o100, 'pg-backup.sh is not executable');
});

test('pg-backup: both schemas present = one encrypted, verified dump with HMAC per schema', { skip: !available }, () => {
  const setup = install();
  const out = setup.run();
  assert.strictEqual(out.status, 0, out.output);
  const dumps = setup.dumps();
  assert.strictEqual(dumps.length, 2, dumps.join(','));
  assert.ok(dumps.some((name) => /^aquatech-\d{8}-\d{6}\.dump\.enc$/.test(name)));
  assert.ok(dumps.some((name) => /^hub-\d{8}-\d{6}\.dump\.enc$/.test(name)));
  for (const name of dumps) assert.ok(fs.existsSync(path.join(setup.appDir, 'backups', 'postgres', `${name}.hmac`)), `${name}.hmac`);
  assert.match(out.calls, /pg_dump -U postgres -d aquatech -n hub -Fc/);
  assert.ok(fs.existsSync(path.join(setup.appDir, 'backups', 'postgres', 'laatste-geslaagd')));
});

test('pg-backup: after the old schema is dropped only hub is dumped and the run succeeds', { skip: !available }, () => {
  const setup = install();
  const out = setup.run({ FAKE_SCHEMAS: 'hub' });
  assert.strictEqual(out.status, 0, out.output);
  assert.deepStrictEqual(setup.dumps().map((name) => name.split('-')[0]), ['hub']);
  assert.ok(!/-n aquatech/.test(out.calls), 'no pg_dump of a schema that is gone');
});

test('pg-backup: no schema hub or no answer from the database = failure, nothing kept', { skip: !available }, () => {
  const noHub = install();
  const out = noHub.run({ FAKE_SCHEMAS: 'aquatech' });
  assert.strictEqual(out.status, 1);
  assert.match(out.output, /Schema hub bestaat niet/);
  assert.ok(!fs.existsSync(path.join(noHub.appDir, 'backups', 'postgres', 'laatste-geslaagd')));
  const down = install();
  const downOut = down.run({ FAKE_DB_DOWN: '1' });
  assert.strictEqual(downOut.status, 1);
  assert.match(downOut.output, /database antwoordt niet/);
  assert.deepStrictEqual(down.dumps(), []);
});

test('compose.localdb.yml: no published port, password from a secret file', () => {
  const compose = read('compose.localdb.yml');
  assert.ok(!/^\s*ports:/m.test(compose), 'the database must not publish a port');
  assert.match(compose, /image: postgres:\$\{POSTGRES_TAG:-17\}/);
  assert.match(compose, /POSTGRES_PASSWORD_FILE=\/run\/secrets\/postgres-password/);
  assert.doesNotMatch(compose, /POSTGRES_PASSWORD=/, 'no password in an environment variable');
  assert.match(compose, /pg_isready/);
  assert.match(compose, /\.\/pgdata:\/var\/lib\/postgresql\/data/);
  assert.match(compose, /no-new-privileges:true/);
});

test('the backup timer runs every night and catches up a missed run', () => {
  const timer = read('systemd/aquatech-pg-backup.timer');
  assert.match(timer, /OnCalendar=\*-\*-\* 02:30:00/);
  assert.match(timer, /Persistent=true/);
  assert.match(read('systemd/aquatech-pg-backup.service'), /ExecStart=\/bin\/bash \/opt\/apps\/aquatech\/pg-backup\.sh/);
});
