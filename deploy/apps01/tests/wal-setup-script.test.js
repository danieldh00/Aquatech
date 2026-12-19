// Setting up WAL archiving (deploy/apps01/wal/wal-setup.sh) with a fake docker: switching it on with a check that a real
// segment reaches the archive, rolling back when it does not, and never touching the removed old app (Melding: TAK-0204).

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');

const WAL_DIR = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'wal');
const COMPOSE_WAL = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'compose.wal.yml');

// Fake docker: pg_switch_wal makes a segment appear in wal-archive (unless FAKE_NO_ARCHIVE).
const FAKE_DOCKER = `#!/usr/bin/env bash
echo "$*" >> "$FAKE_STATE/calls.log"
case "$1" in
  inspect) if [[ "$*" == *Running* ]]; then echo true; else echo healthy; fi; exit 0 ;;
  restart|compose) exit 0 ;;
  exec)
    all="$*"
    if [[ "$all" == *"id -u postgres"* ]]; then echo 999; exit 0; fi
    # Like PostgreSQL: several ALTER SYSTEM in one -c form one transaction and are refused.
    if [[ "$(grep -o 'ALTER SYSTEM' <<<"$all" | wc -l)" -gt 1 ]]; then echo "ERROR:  ALTER SYSTEM cannot run inside a transaction block" >&2; exit 1; fi
    if [[ "$all" == *"current_setting('archive_mode')"* ]]; then cat "$FAKE_STATE/archive_mode" 2>/dev/null || echo off; exit 0; fi
    if [[ "$all" == *"ALTER SYSTEM SET archive_mode"* ]]; then echo on > "$FAKE_STATE/archive_mode"; exit 0; fi
    if [[ "$all" == *"ALTER SYSTEM RESET"* ]]; then echo off > "$FAKE_STATE/archive_mode"; exit 0; fi
    if [[ "$all" == *pg_switch_wal* ]]; then [[ -n "\${FAKE_NO_ARCHIVE:-}" ]] || echo x > "$APP_DIR/wal-archive/000000010000000000000001.gz"; exit 0; fi
    exit 0 ;;
esac
exit 0
`;

/**
 * Builds a fake installation with .env, a source directory with the real files and the fake docker.
 * @returns {object} appDir, systemdDir, run and composeFile.
 */
function install() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-walsetup-'));
  const appDir = path.join(root, 'app');
  const bin = path.join(root, 'bin');
  const state = path.join(root, 'state');
  const source = path.join(root, 'source');
  const systemdDir = path.join(root, 'systemd');
  for (const dir of [appDir, bin, state, source, systemdDir]) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(appDir, '.env'), 'AQUATECH_TAG=1.0.0\nCOMPOSE_FILE=compose.yml:compose.localdb.yml:compose.runtime-role.yml\n');
  fs.writeFileSync(path.join(bin, 'docker'), FAKE_DOCKER, { mode: 0o755 });
  fs.writeFileSync(path.join(bin, 'systemctl'), '#!/usr/bin/env bash\nexit 0\n', { mode: 0o755 });
  for (const name of fs.readdirSync(WAL_DIR)) fs.copyFileSync(path.join(WAL_DIR, name), path.join(source, name));
  fs.copyFileSync(COMPOSE_WAL, path.join(source, 'compose.wal.yml'));
  /**
   * Runs wal-setup.sh with the fake docker.
   * @param {object} [env] Extra environment variables.
   * @returns {{ status: number, output: string, calls: string }} Exit code, output and docker calls.
   */
  const run = (env = {}) => {
    const result = spawnSync('bash', [path.join(WAL_DIR, 'wal-setup.sh')], {
      env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APP_DIR: appDir, SOURCE_DIR: source, SYSTEMD_DIR: systemdDir, FAKE_STATE: state, TEST_AS_USER: '1', SKIP_FIRST_BASE: '1', HEALTH_SLEEP: '0', ARCHIVE_WAIT_TRIES: '2', ARCHIVE_WAIT_SLEEP: '0', HEALTH_TRIES: '2', ...env },
      encoding: 'utf8', timeout: 60000,
    });
    return { status: result.status, output: `${result.stdout}${result.stderr}`, calls: fs.existsSync(path.join(state, 'calls.log')) ? fs.readFileSync(path.join(state, 'calls.log'), 'utf8') : '' };
  };
  /**
   * Returns the COMPOSE_FILE value of the .env file.
   * @returns {string} the value
   */
  const composeFile = () => /^COMPOSE_FILE=(.*)$/m.exec(fs.readFileSync(path.join(appDir, '.env'), 'utf8'))[1];
  return { appDir, systemdDir, run, composeFile };
}

test('wal-setup: switches archiving on, installs scripts and timers and checks a real segment', () => {
  const setup = install();
  const out = setup.run();
  assert.strictEqual(out.status, 0, out.output);
  assert.strictEqual(setup.composeFile(), 'compose.yml:compose.localdb.yml:compose.runtime-role.yml:compose.wal.yml');
  assert.ok(fs.existsSync(path.join(setup.appDir, 'wal-backup.sh')) && fs.existsSync(path.join(setup.appDir, 'pitr-restore.sh')));
  assert.ok(fs.existsSync(path.join(setup.systemdDir, 'aquatech-wal-base.timer')));
  assert.match(out.calls, /ALTER SYSTEM SET archive_command = 'test ! -f \/wal-archive\/%f\.gz && gzip -c %p/);
  assert.match(out.calls, /ALTER SYSTEM SET archive_timeout = 300/);
  assert.match(out.calls, /restart aquatech-postgres/);
  assert.ok(!/(restart|stop|up -d[^\n]*) aquatech$/m.test(out.calls), 'the removed old app container is never touched');
  // Second run: already on, only refresh the scripts, no PostgreSQL restart.
  const again = setup.run();
  assert.strictEqual(again.status, 0, again.output);
  assert.match(again.output, /stond al aan/);
  assert.strictEqual((again.calls.match(/restart aquatech-postgres/g) || []).length, 1);
});

test('wal-setup: no segment in the archive puts everything back', () => {
  const setup = install();
  const out = setup.run({ FAKE_NO_ARCHIVE: '1' });
  assert.strictEqual(out.status, 1);
  assert.match(out.output, /archive_command werkt niet/);
  assert.strictEqual(setup.composeFile(), 'compose.yml:compose.localdb.yml:compose.runtime-role.yml');
  assert.match(out.calls, /ALTER SYSTEM RESET archive_mode/);
});

test('wal-setup: refuses without the own PostgreSQL in COMPOSE_FILE', () => {
  const setup = install();
  fs.writeFileSync(path.join(setup.appDir, '.env'), 'COMPOSE_FILE=compose.yml\n');
  const out = setup.run();
  assert.strictEqual(out.status, 1);
  assert.match(out.output, /zonder compose\.localdb\.yml/);
});
