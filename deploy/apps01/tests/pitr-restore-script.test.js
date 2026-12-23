// Point-in-time recovery (deploy/apps01/wal/pitr-restore.sh) with a fake docker: the trial mode (throw-away database,
// checks on schema hub, result file) and the refusals (no base backup from before the target, broken integrity, missing
// WAL, apply without --yes), and apply stopping/starting only the app services of the new stack (Melding: TAK-0204).

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const zlib = require('zlib');
const { spawnSync } = require('child_process');

const SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'wal', 'pitr-restore.sh');
const START_WAL = '000000010000000000000010';

const FAKE_DOCKER = `#!/usr/bin/env bash
echo "$*" >> "$FAKE_STATE/calls.log"
case "$1" in
  ps) [[ "$*" == *service=app* ]] && echo cid-app; [[ "$*" == *service=queue* ]] && echo cid-queue; exit 0 ;;
  inspect) if [[ "$*" == *Config.Image* ]]; then echo postgres:17; else echo true; fi; exit 0 ;;
  logs) printf 'restored log file "000000010000000000000010" from archive\\nrestored log file "000000010000000000000011" from archive\\n'; exit 0 ;;
  exec)
    all="$*"
    if [[ "$all" == *"id -u postgres"* ]]; then echo 999; exit 0; fi
    if [[ "$all" == *pg_is_in_recovery* ]]; then echo "\${FAKE_IN_RECOVERY:-f}"; exit 0; fi
    if [[ "$all" == *psql* ]]; then echo "$all" >> "$FAKE_STATE/queries.log"; echo "\${FAKE_CHECK_VALUE:-5}"; exit 0; fi
    exit 0 ;;
esac
exit 0
`;

/**
 * Builds a fake installation with a real encrypted base backup (tar.gz with backup_label), HMAC, start segment and WAL.
 * @param {{ baseAgeDays?: number, withWal?: boolean }} [options] Age of the base backup and whether the start segment exists.
 * @returns {object} appDir, run (runs the script), proof and file.
 */
function install({ baseAgeDays = 1, withWal = true } = {}) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-pitr-'));
  const appDir = path.join(root, 'app');
  const bin = path.join(root, 'bin');
  const state = path.join(root, 'state');
  const baseDir = path.join(appDir, 'backups', 'basebackup');
  const walDir = path.join(appDir, 'wal-archive');
  const statusDir = path.join(appDir, 'update', 'status');
  for (const dir of [bin, state, baseDir, walDir, statusDir, path.join(appDir, 'secrets'), path.join(appDir, 'pgdata')]) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(bin, 'docker'), FAKE_DOCKER, { mode: 0o755 });
  const keyFile = path.join(appDir, 'secrets', 'master-key');
  fs.writeFileSync(keyFile, 'x'.repeat(64));
  const staging = path.join(root, 'staging');
  fs.mkdirSync(staging);
  fs.writeFileSync(path.join(staging, 'backup_label'), 'label');
  // A base backup of an earlier restored cluster: old recovery settings are still in postgresql.auto.conf.
  fs.writeFileSync(path.join(staging, 'postgresql.auto.conf'), "archive_mode = 'on'\nrecovery_target_time = '2020-01-01 00:00:00+00'\nrestore_command = 'oud'\n");
  const tarball = path.join(root, 'base.tar.gz');
  assert.strictEqual(spawnSync('bash', ['-c', `tar -cf - -C '${staging}' backup_label postgresql.auto.conf | gzip > '${tarball}'`]).status, 0);
  const file = path.join(baseDir, 'base-20261129-031500.tar.gz.enc');
  assert.strictEqual(spawnSync('openssl', ['enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', `file:${keyFile}`, '-in', tarball, '-out', file]).status, 0);
  const macKey = spawnSync('bash', ['-c', `{ printf 'aquatech-dump-hmac\\n'; cat '${keyFile}'; } | sha256sum | cut -d' ' -f1`], { encoding: 'utf8' }).stdout.trim();
  const mac = spawnSync('openssl', ['dgst', '-sha256', '-mac', 'HMAC', '-macopt', `hexkey:${macKey}`, '-r', file], { encoding: 'utf8' }).stdout.split(' ')[0];
  fs.writeFileSync(`${file}.hmac`, `${mac}\n`);
  fs.writeFileSync(`${file}.startwal`, `${START_WAL}\n`);
  const time = new Date(Date.now() - baseAgeDays * 86400000);
  fs.utimesSync(file, time, time);
  if (withWal) for (const segment of [START_WAL, '000000010000000000000011']) fs.writeFileSync(path.join(walDir, `${segment}.gz`), zlib.gzipSync('x'));
  /**
   * Runs pitr-restore.sh with the fake docker.
   * @param {string[]} args Arguments (mode and options).
   * @param {object} [env] Extra environment variables.
   * @returns {{ status: number, output: string, calls: string }} Exit code, output and docker calls.
   */
  const run = (args, env = {}) => {
    const result = spawnSync('bash', [SCRIPT, ...args], { env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APP_DIR: appDir, FAKE_STATE: state, RECOVERY_WAIT_SEC: '3', TEST_AS_USER: '1', ...env }, encoding: 'utf8', timeout: 60000 });
    const calls = fs.existsSync(path.join(state, 'calls.log')) ? fs.readFileSync(path.join(state, 'calls.log'), 'utf8') : '';
    return { status: result.status, output: `${result.stdout}${result.stderr}`, calls };
  };
  /**
   * Reads the result of the last trial restore.
   * @returns {any} the parsed result
   */
  const proof = () => JSON.parse(fs.readFileSync(path.join(statusDir, 'pitr-test.json'), 'utf8'));
  const queries = () => (fs.existsSync(path.join(state, 'queries.log')) ? fs.readFileSync(path.join(state, 'queries.log'), 'utf8') : '');
  return { appDir, walDir, run, proof, file, queries };
}

const available = spawnSync('bash', ['-c', 'command -v openssl gzip tar']).status === 0;

test('pitr-restore test: restores into a throw-away database without network and writes the result', { skip: !available }, () => {
  const setup = install();
  const out = setup.run(['test']);
  assert.strictEqual(out.status, 0, out.output);
  const proof = setup.proof();
  assert.strictEqual(proof.state, 'geslaagd');
  assert.strictEqual(proof.walSegments, 2);
  assert.strictEqual(proof.base, 'base-20261129-031500.tar.gz.enc');
  assert.ok(proof.checks.every((check) => check.ok));
  assert.match(out.calls, /network create --internal/);
  assert.match(out.calls, /archive_mode=off/, 'the throw-away database never archives to the real archive');
  assert.match(out.calls, /:\/wal-archive:ro/);
  assert.ok(!/compose stop|^stop /m.test(out.calls), 'production untouched');
  assert.ok(fs.readdirSync(setup.appDir).every((name) => !name.startsWith('.pitr-work')), 'work dir removed');
  assert.match(setup.queries(), /FROM hub\.migrations/, 'checks the schema of the new app');
  assert.ok(!/aquatech\./.test(setup.queries()), 'never the removed old schema');
});

test('pitr-restore test: a check without result or a recovery that never finishes = failed', { skip: !available }, () => {
  const emptyCheck = install().run(['test'], { FAKE_CHECK_VALUE: '0' });
  assert.strictEqual(emptyCheck.status, 1);
  const stuck = install();
  assert.strictEqual(stuck.run(['test'], { FAKE_IN_RECOVERY: 't' }).status, 1);
  assert.strictEqual(stuck.proof().state, 'mislukt');
});

test('pitr-restore: no base backup before the target, broken integrity and a missing start segment are refused', { skip: !available }, () => {
  const tooEarly = install({ baseAgeDays: 1 }).run(['test', '--target', '2026-11-01 12:00']);
  assert.strictEqual(tooEarly.status, 1);
  assert.match(tooEarly.output, /geen basisback-up van vóór dat moment/);
  const broken = install();
  fs.writeFileSync(`${broken.file}.hmac`, 'abc\n');
  assert.match(broken.run(['test']).output, /integriteitscontrole/);
  const noWal = install({ withWal: false });
  assert.match(noWal.run(['test']).output, /mist het segment/);
  assert.match(install().run(['test', '--target', 'geen tijd']).output, /Ongeldige tijd/);
});

test('pitr-restore apply: without --yes nothing is restored or stopped', { skip: !available }, () => {
  const setup = install();
  const out = setup.run(['apply']);
  assert.strictEqual(out.status, 1);
  assert.match(out.output, /Zonder --yes/);
  assert.ok(!/compose stop|^stop /m.test(out.calls));
  assert.ok(fs.existsSync(path.join(setup.appDir, 'pgdata')), 'the current database is still there');
});

test('pitr-restore apply: with --yes the old pgdata is kept and the restored one put in place', { skip: !available }, () => {
  const setup = install();
  fs.writeFileSync(path.join(setup.appDir, 'pgdata', 'OUD'), 'oud');
  const out = setup.run(['apply', '--yes']);
  assert.strictEqual(out.status, 0, out.output);
  const kept = fs.readdirSync(setup.appDir).filter((name) => name.startsWith('pgdata.voor-pitr-'));
  assert.strictEqual(kept.length, 1);
  assert.ok(fs.existsSync(path.join(setup.appDir, kept[0], 'OUD')));
  assert.ok(fs.existsSync(path.join(setup.appDir, 'pgdata', 'backup_label')), 'the restored database is on pgdata');
  assert.ok(fs.existsSync(path.join(setup.appDir, 'pgdata', 'recovery.signal')));
  assert.match(out.calls, /^stop cid-app cid-queue/m, 'app services of the new stack stopped by id');
  assert.match(out.calls, /^start cid-app cid-queue/m, 'and started again');
  assert.match(out.calls, /label=com\.docker\.compose\.project=hub-prod/);
  assert.ok(!/aquatech( |$)/m.test(out.calls.replace(/aquatech-(postgres|pitr)\S*/g, '')), 'never the removed old app container');
  const conf = fs.readFileSync(path.join(setup.appDir, 'pgdata', 'postgresql.auto.conf'), 'utf8');
  assert.ok(!conf.includes('2020-01-01') && !conf.includes("'oud'"), 'old recovery settings removed');
  assert.ok(conf.includes("archive_mode = 'on'"), 'other settings stay');
  assert.match(out.calls, /ALTER SYSTEM RESET recovery_target_time/);
});

test('pitr-restore apply: a second restore without target does not inherit the old target', { skip: !available }, () => {
  const setup = install();
  assert.strictEqual(setup.run(['apply', '--yes']).status, 0);
  const conf = fs.readFileSync(path.join(setup.appDir, 'pgdata', 'postgresql.auto.conf'), 'utf8');
  assert.ok(!/recovery_target_time\s*=/.test(conf), 'without --target there is no target');
  assert.match(conf, /recovery_target_action = 'promote'/);
});

test('pitr-restore: a missing or damaged WAL file is refused before anything changes; WAL_GAP=toestaan restores up to it', { skip: !available }, () => {
  const gap = install();
  fs.writeFileSync(path.join(gap.walDir, '000000010000000000000013.gz'), zlib.gzipSync('x'));
  const refused = gap.run(['test']);
  assert.strictEqual(refused.status, 1);
  assert.match(gap.proof().message, /000000010000000000000012 ontbreekt/);
  const apply = gap.run(['apply', '--yes']);
  assert.strictEqual(apply.status, 1);
  assert.ok(!/compose stop|^stop /m.test(apply.calls), 'nothing stopped');
  assert.strictEqual(gap.run(['apply', '--yes'], { WAL_GAP: 'toestaan' }).status, 0);
  // With a target after the gap: the replay never gets there, and PostgreSQL refuses to start on a target it did not reach.
  const target = install({ baseAgeDays: 3 });
  fs.writeFileSync(path.join(target.walDir, '000000010000000000000013.gz'), zlib.gzipSync('x'));
  const old = new Date(Date.now() - 2.5 * 86400000);
  for (const name of fs.readdirSync(target.walDir)) fs.utimesSync(path.join(target.walDir, name), old, old);
  const moment = new Date(Date.now() - 2 * 86400000).toISOString().slice(0, 16).replace('T', ' ');
  assert.strictEqual(target.run(['apply', '--target', moment, '--yes']).status, 1);
  assert.strictEqual(target.run(['apply', '--target', moment, '--yes'], { WAL_GAP: 'toestaan' }).status, 0);
  assert.ok(!/recovery_target_time\s*=/.test(fs.readFileSync(path.join(target.appDir, 'pgdata', 'postgresql.auto.conf'), 'utf8')), 'no target left');
  const damaged = install();
  fs.writeFileSync(path.join(damaged.walDir, '000000010000000000000011.gz'), 'kapot');
  assert.match(damaged.run(['test']).output, /000000010000000000000011 is beschadigd/);
});

test('pitr-restore: a gap after the target does not matter; a new timeline and a new log file are no gap', { skip: !available }, () => {
  const late = install({ baseAgeDays: 3 });
  const old = new Date(Date.now() - 2.5 * 86400000);
  fs.utimesSync(path.join(late.walDir, `${START_WAL}.gz`), old, old);
  fs.writeFileSync(path.join(late.walDir, '000000010000000000000013.gz'), zlib.gzipSync('x'));
  const target = new Date(Date.now() - 2 * 86400000).toISOString().slice(0, 16).replace('T', ' ');
  assert.strictEqual(late.run(['test', '--target', target]).status, 0);
  const row = install();
  for (let segment = 0x12; segment <= 0xff; segment++) fs.writeFileSync(path.join(row.walDir, `0000000100000000000000${segment.toString(16).toUpperCase()}.gz`), zlib.gzipSync('x'));
  for (const name of ['000000010000000100000000', '000000020000000100000000']) fs.writeFileSync(path.join(row.walDir, `${name}.gz`), zlib.gzipSync('x'));
  const out = row.run(['test']);
  assert.match(out.output, /stopte te vroeg: WAL-bestand 000000020000000100000000/, 'the row is complete, but the fake database did not replay its end');
});
