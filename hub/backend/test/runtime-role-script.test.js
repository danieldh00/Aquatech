// Het inrichtscript van de aparte databaserol (deploy/apps01/runtime-role.sh, servertaak 021, AV-11) met een nagebootste
// docker: bij succes staat compose.runtime-role.yml in COMPOSE_FILE en heeft de runtimerol een eigen secret; start de app
// niet goed of verbindt hij niet als aquatech_runtime, dan gaat COMPOSE_FILE terug en houdt de eigenaar CREATEROLE.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');

const SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'runtime-role.sh');
const OVERRIDE = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'compose.runtime-role.yml');
const runsAsRoot = typeof process.getuid === 'function' && process.getuid() === 0;
const needRoot = { skip: !runsAsRoot && 'het script draait alleen als root' };

// Nagebootste docker: legt alle aanroepen en de SQL vast; gezondheid en verbonden sessies komen uit omgevingsvariabelen.
const FAKE_DOCKER = `#!/usr/bin/env bash
echo "$*" >> "$FAKE_STATE/calls.log"
case "$1" in
  inspect)
    if [[ "$*" == *Health* ]]; then echo "\${FAKE_HEALTH:-healthy}"; else echo true; fi
    exit 0 ;;
  compose) exit 0 ;;
  exec)
    sql="$(cat)"
    printf '%s\\n' "$sql" >> "$FAKE_STATE/sql.log"
    if [[ "$sql" == *pg_stat_activity* ]]; then echo "\${FAKE_CONNECTED:-1}"; fi
    exit 0 ;;
esac
exit 0
`;

/**
 * Zet een nagebootste appmap en docker neer en draait het script.
 * @param {object} [env] Extra omgevingsvariabelen voor de nagebootste docker.
 * @returns {{ status: number, output: string, appDir: string, state: string }} De uitkomst en de mappen.
 */
function run(env = {}) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'runtimerol-'));
  const appDir = path.join(root, 'app');
  const bin = path.join(root, 'bin');
  const state = path.join(root, 'state');
  for (const dir of [path.join(appDir, 'secrets'), bin, state]) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(appDir, '.env'), 'AQUATECH_TAG=1.2.3\nCOMPOSE_FILE=compose.yml:compose.localdb.yml\n', { mode: 0o600 });
  fs.writeFileSync(path.join(appDir, 'secrets', 'database-url-local'), 'postgresql://aquatech:x@postgres:5432/aquatech');
  fs.writeFileSync(path.join(bin, 'docker'), FAKE_DOCKER, { mode: 0o755 });
  const result = spawnSync('bash', [SCRIPT], {
    encoding: 'utf8',
    env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APP_DIR: appDir, OVERRIDE_SOURCE: OVERRIDE, HEALTH_TRIES: '1', FAKE_STATE: state, ...env },
  });
  return { status: result.status, output: result.stdout + result.stderr, appDir, state };
}

/**
 * De waarde van COMPOSE_FILE in de .env van de nagebootste appmap.
 * @param {string} appDir De appmap.
 * @returns {string} De waarde.
 */
const composeFileOf = (appDir) => /^COMPOSE_FILE=(.*)$/m.exec(fs.readFileSync(path.join(appDir, '.env'), 'utf8'))[1];

test('runtime-role.sh: rol, secret en COMPOSE_FILE ingericht, daarna pas CREATEROLE eraf', needRoot, () => {
  const { status, output, appDir, state } = run();
  assert.strictEqual(status, 0, output);
  assert.strictEqual(composeFileOf(appDir), 'compose.yml:compose.localdb.yml:compose.runtime-role.yml');
  const secret = path.join(appDir, 'secrets', 'database-url-runtime');
  assert.match(fs.readFileSync(secret, 'utf8'), /^postgresql:\/\/aquatech_runtime:[0-9a-f]{64}@postgres:5432\/aquatech\?sslmode=disable$/);
  assert.strictEqual(fs.statSync(secret).mode & 0o777, 0o400);
  assert.strictEqual(fs.statSync(path.join(appDir, '.env')).mode & 0o777, 0o600, '.env blijft alleen voor root');
  assert.ok(fs.existsSync(path.join(appDir, 'compose.runtime-role.yml')));
  const sql = fs.readFileSync(path.join(state, 'sql.log'), 'utf8');
  assert.match(sql, /GRANT aquatech_app TO aquatech_runtime/);
  assert.match(sql, /NOBYPASSRLS/);
  assert.ok(sql.indexOf('pg_stat_activity') < sql.indexOf('ALTER ROLE aquatech NOCREATEROLE'), 'eigenaar pas beperken na een geslaagde start');
  assert.doesNotMatch(fs.readFileSync(path.join(state, 'calls.log'), 'utf8'), /[0-9a-f]{64}/, 'geen wachtwoord in een argument');
  // Een tweede keer zet het bestand niet dubbel in COMPOSE_FILE.
  const again = spawnSync('bash', [SCRIPT], { encoding: 'utf8', env: { ...process.env, PATH: `${path.join(appDir, '..', 'bin')}:${process.env.PATH}`, APP_DIR: appDir, OVERRIDE_SOURCE: OVERRIDE, HEALTH_TRIES: '1', FAKE_STATE: state } });
  assert.strictEqual(again.status, 0, again.stderr);
  assert.strictEqual(composeFileOf(appDir), 'compose.yml:compose.localdb.yml:compose.runtime-role.yml');
});

test('runtime-role.sh: app niet healthy of niet als runtimerol verbonden = alles terug', needRoot, () => {
  for (const env of [{ FAKE_HEALTH: 'unhealthy' }, { FAKE_CONNECTED: '0' }]) {
    const { status, output, appDir, state } = run(env);
    assert.notStrictEqual(status, 0, output);
    assert.strictEqual(composeFileOf(appDir), 'compose.yml:compose.localdb.yml');
    assert.doesNotMatch(fs.readFileSync(path.join(state, 'sql.log'), 'utf8'), /NOCREATEROLE;/, 'eigenaar niet beperkt na terugdraaien');
  }
});

test('runtime-role.sh: weigert zonder eigen PostgreSQL', needRoot, () => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'runtimerol-'));
  fs.writeFileSync(path.join(root, '.env'), 'COMPOSE_FILE=compose.yml\n');
  const result = spawnSync('bash', [SCRIPT], { encoding: 'utf8', env: { ...process.env, APP_DIR: root, OVERRIDE_SOURCE: OVERRIDE } });
  assert.notStrictEqual(result.status, 0);
  assert.match(result.stderr, /eigen PostgreSQL/);
});
