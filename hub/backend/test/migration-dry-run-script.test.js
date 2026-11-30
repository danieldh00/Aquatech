// De proefrun van de migraties (deploy/apps01/migration-dry-run.sh) met een nagebootste docker: geslaagd, mislukt,
// te lang en niet uitvoerbaar (geen dump, geen sleutel), en dat de wegwerpdatabase altijd wordt opgeruimd.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');

const SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'migration-dry-run.sh');
const IMAGE = 'ghcr.io/danieldh00/aquatech:1.14.2';

// Nagebootste docker: houdt in calls.log bij wat er gebeurt; `run --rm` is de migratie (uitkomst via FAKE_MIGRATE_*).
const FAKE_DOCKER = `#!/usr/bin/env bash
echo "$*" >> "$FAKE_STATE/calls.log"
case "$1" in
  inspect) if [[ "$*" == *Health* ]]; then echo "\${FAKE_PG_HEALTH:-healthy}"; else echo postgres:17; fi; exit 0 ;;
  network|rm) exit 0 ;;
  run)
    if [[ "$2" == "-d" ]]; then exit 0; fi
    echo "\${FAKE_MIGRATE_OUTPUT:-SCHEMAVERSIE 105}"; exit "\${FAKE_MIGRATE_EXIT:-0}" ;;
  exec)
    if [[ "$*" == *pg_restore* ]]; then cat >/dev/null; [[ -n "\${FAKE_RESTORE_ERROR:-}" ]] && echo "pg_restore: error: kapot" >&2; exit 0; fi
    exit 0 ;;
esac
exit 0
`;

/**
 * Maakt een nep-installatie met sleutel en (optioneel) een versleutelde dump.
 * @param {{ dump?: boolean, key?: boolean }} [options] Of de dump en de sleutel er zijn.
 * @returns {object} appDir, state en run (script draaien met extra omgeving).
 */
function install({ dump = true, key = true } = {}) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-dryrun-'));
  const appDir = path.join(root, 'app');
  const bin = path.join(root, 'bin');
  const state = path.join(root, 'state');
  for (const dir of [appDir, bin, state, path.join(appDir, 'secrets'), path.join(appDir, 'backups', 'postgres')]) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(bin, 'docker'), FAKE_DOCKER, { mode: 0o755 });
  if (key) fs.writeFileSync(path.join(appDir, 'secrets', 'master-key'), 'x'.repeat(64));
  if (dump && key) {
    const plain = path.join(root, 'dump');
    fs.writeFileSync(plain, 'PGDMP nep');
    const encrypted = spawnSync('openssl', ['enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', `file:${path.join(appDir, 'secrets', 'master-key')}`, '-in', plain, '-out', path.join(appDir, 'backups', 'postgres', 'aquatech-20261130-023000.dump.enc')]);
    assert.strictEqual(encrypted.status, 0, String(encrypted.stderr));
  }
  /**
   * Draait de proefrun met de nep-docker.
   * @param {object} [env] Extra omgevingsvariabelen.
   * @returns {{ status: number, output: string, calls: string }} Exitcode, uitvoer en de docker-aanroepen.
   */
  const run = (env = {}) => {
    const result = spawnSync('bash', [SCRIPT, IMAGE], { env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APP_DIR: appDir, FAKE_STATE: state, ...env }, encoding: 'utf8', timeout: 60000 });
    const calls = fs.existsSync(path.join(state, 'calls.log')) ? fs.readFileSync(path.join(state, 'calls.log'), 'utf8') : '';
    return { status: result.status, output: `${result.stdout}${result.stderr}`.trim(), calls };
  };
  return { run };
}

const available = spawnSync('bash', ['-c', 'command -v openssl']).status === 0;

test('proefrun migraties: slaagt op een kopie en ruimt de wegwerpdatabase op', { skip: !available }, () => {
  const out = install().run();
  assert.strictEqual(out.status, 0, out.output);
  assert.match(out.output, /Migraties geslaagd .*schemaversie 105/);
  assert.match(out.calls, /network create --internal/);
  assert.match(out.calls, new RegExp(`--entrypoint node ${IMAGE.replace(/[.]/g, '\\.')}`));
  assert.match(out.calls, /--network aquatech-migrate-net-\d+/);
  assert.match(out.calls, /rm -f -v aquatech-migrate-db-/);
  assert.match(out.calls, /network rm aquatech-migrate-net-/);
});

test('proefrun migraties: een falende migratie geeft exitcode 1 met de oorzaak', { skip: !available }, () => {
  const out = install().run({ FAKE_MIGRATE_EXIT: '1', FAKE_MIGRATE_OUTPUT: '[migratie] bezig: 1 migratie(s)\nerror: column "x" already exists' });
  assert.strictEqual(out.status, 1, out.output);
  assert.match(out.output, /De migraties faalden op een kopie van de gegevens: .*already exists/);
  assert.match(out.calls, /rm -f -v aquatech-migrate-db-/, 'ook bij een fout opgeruimd');
});

test('proefrun migraties: een te trage migratie (time-out) telt als falen', { skip: !available }, () => {
  const out = install().run({ FAKE_MIGRATE_EXIT: '124' });
  assert.strictEqual(out.status, 1, out.output);
  assert.match(out.output, /duurden langer dan/);
});

test('proefrun migraties: een dump die nieuwer is dan het image of niet terug te zetten is, wordt overgeslagen (2)', { skip: !available }, () => {
  const newer = install().run({ FAKE_MIGRATE_EXIT: '1', FAKE_MIGRATE_OUTPUT: 'Error: database nieuwer dan de code: schemaversie 106' });
  assert.strictEqual(newer.status, 2, newer.output);
  const broken = install().run({ FAKE_RESTORE_ERROR: '1' });
  assert.strictEqual(broken.status, 2, broken.output);
});

test('proefrun migraties: zonder dump, sleutel of gezonde database wordt hij overgeslagen (2), nooit als fout (1)', { skip: !available }, () => {
  assert.strictEqual(install({ dump: false }).run().status, 2);
  assert.strictEqual(install({ key: false }).run().status, 2);
  const unhealthy = install().run({ FAKE_PG_HEALTH: 'unhealthy' });
  assert.strictEqual(unhealthy.status, 2);
  assert.ok(!/network create/.test(unhealthy.calls), 'niets gestart');
});
