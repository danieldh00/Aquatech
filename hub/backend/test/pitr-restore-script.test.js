// Herstel tot op een moment (deploy/apps01/wal/pitr-restore.sh) met een nagebootste docker: de proefmodus (wegwerpdatabase,
// controles, uitslag voor de app) en de weigeringen (geen basisback-up van vóór het doel, kapotte integriteit, ontbrekend WAL,
// apply zonder --yes).

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');

const SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'wal', 'pitr-restore.sh');
const START_WAL = '000000010000000000000010';

const FAKE_DOCKER = `#!/usr/bin/env bash
echo "$*" >> "$FAKE_STATE/calls.log"
case "$1" in
  inspect) if [[ "$*" == *Config.Image* ]]; then echo postgres:17; else echo true; fi; exit 0 ;;
  logs) printf 'restored log file "000000010000000000000010" from archive\\nrestored log file "000000010000000000000011" from archive\\n'; exit 0 ;;
  exec)
    all="$*"
    if [[ "$all" == *"id -u postgres"* ]]; then echo 999; exit 0; fi
    if [[ "$all" == *pg_is_in_recovery* ]]; then echo "\${FAKE_IN_RECOVERY:-f}"; exit 0; fi
    if [[ "$all" == *psql* ]]; then echo "\${FAKE_CHECK_VALUE:-5}"; exit 0; fi
    exit 0 ;;
esac
exit 0
`;

/**
 * Maakt een nep-installatie met een echte versleutelde basisback-up (tar.gz met backup_label), HMAC, beginsegment en WAL.
 * @param {{ baseAgeDays?: number, withWal?: boolean }} [options] Leeftijd van de basisback-up en of het beginsegment bestaat.
 * @returns {object} appDir, statusDir en run (script draaien).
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
  // Een basisback-up van een eerder hersteld cluster: oude herstelinstellingen staan nog in postgresql.auto.conf.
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
  if (withWal) fs.writeFileSync(path.join(walDir, `${START_WAL}.gz`), 'x');
  /**
   * Draait pitr-restore.sh met de nep-docker.
   * @param {string[]} args Argumenten (modus en opties).
   * @param {object} [env] Extra omgevingsvariabelen.
   * @returns {{ status: number, output: string, calls: string }} Exitcode, uitvoer en docker-aanroepen.
   */
  const run = (args, env = {}) => {
    const result = spawnSync('bash', [SCRIPT, ...args], { env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APP_DIR: appDir, FAKE_STATE: state, RECOVERY_WAIT_SEC: '3', TEST_AS_USER: '1', ...env }, encoding: 'utf8', timeout: 60000 });
    const calls = fs.existsSync(path.join(state, 'calls.log')) ? fs.readFileSync(path.join(state, 'calls.log'), 'utf8') : '';
    return { status: result.status, output: `${result.stdout}${result.stderr}`, calls };
  };
  /**
   * Leest het bewijs van de laatste proefherstelling.
   * @returns {any} het gelezen resultaat
   */
  const proof = () => JSON.parse(fs.readFileSync(path.join(statusDir, 'pitr-test.json'), 'utf8'));
  return { appDir, run, proof, file };
}

const available = spawnSync('bash', ['-c', 'command -v openssl gzip tar']).status === 0;

test('pitr-restore test: herstelt in een wegwerpdatabase zonder netwerk en schrijft de uitslag', { skip: !available }, () => {
  const setup = install();
  const out = setup.run(['test']);
  assert.strictEqual(out.status, 0, out.output);
  const proof = setup.proof();
  assert.strictEqual(proof.state, 'geslaagd');
  assert.strictEqual(proof.walSegments, 2);
  assert.strictEqual(proof.base, 'base-20261129-031500.tar.gz.enc');
  assert.ok(proof.checks.every((check) => check.ok));
  assert.match(out.calls, /network create --internal/);
  assert.match(out.calls, /archive_mode=off/, 'de wegwerpdatabase archiveert nooit naar het echte archief');
  assert.match(out.calls, /:\/wal-archive:ro/);
  assert.ok(!/compose stop/.test(out.calls), 'productie blijft ongemoeid');
  assert.ok(fs.readdirSync(setup.appDir).every((name) => !name.startsWith('.pitr-work')), 'werkmap opgeruimd');
});

test('pitr-restore test: een controle zonder resultaat of een herstel dat niet klaar komt = mislukt', { skip: !available }, () => {
  const emptyCheck = install().run(['test'], { FAKE_CHECK_VALUE: '0' });
  assert.strictEqual(emptyCheck.status, 1);
  const stuck = install();
  assert.strictEqual(stuck.run(['test'], { FAKE_IN_RECOVERY: 't' }).status, 1);
  assert.strictEqual(stuck.proof().state, 'mislukt');
});

test('pitr-restore: geen basisback-up van vóór het doel, kapotte integriteit en ontbrekend beginsegment worden geweigerd', { skip: !available }, () => {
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

test('pitr-restore apply: zonder --yes wordt er niets hersteld of gestopt', { skip: !available }, () => {
  const setup = install();
  const out = setup.run(['apply']);
  assert.strictEqual(out.status, 1);
  assert.match(out.output, /Zonder --yes/);
  assert.ok(!/compose stop/.test(out.calls));
  assert.ok(fs.existsSync(path.join(setup.appDir, 'pgdata')), 'de huidige database staat er nog');
});

test('pitr-restore apply: met --yes wordt de oude pgdata bewaard en de herstelde neergezet', { skip: !available }, () => {
  const setup = install();
  fs.writeFileSync(path.join(setup.appDir, 'pgdata', 'OUD'), 'oud');
  const out = setup.run(['apply', '--yes']);
  assert.strictEqual(out.status, 0, out.output);
  const kept = fs.readdirSync(setup.appDir).filter((name) => name.startsWith('pgdata.voor-pitr-'));
  assert.strictEqual(kept.length, 1);
  assert.ok(fs.existsSync(path.join(setup.appDir, kept[0], 'OUD')));
  assert.ok(fs.existsSync(path.join(setup.appDir, 'pgdata', 'backup_label')), 'de herstelde database staat op pgdata');
  assert.ok(fs.existsSync(path.join(setup.appDir, 'pgdata', 'recovery.signal')));
  assert.match(out.calls, /compose stop aquatech/);
  assert.match(out.calls, /compose up -d aquatech/);
  const conf = fs.readFileSync(path.join(setup.appDir, 'pgdata', 'postgresql.auto.conf'), 'utf8');
  assert.ok(!conf.includes('2020-01-01') && !conf.includes("'oud'"), 'oude herstelinstellingen zijn gewist');
  assert.ok(conf.includes("archive_mode = 'on'"), 'overige instellingen blijven staan');
  assert.match(out.calls, /ALTER SYSTEM RESET recovery_target_time/);
});

test('pitr-restore apply: een tweede herstel zonder doel neemt het oude doel niet over', { skip: !available }, () => {
  const setup = install();
  assert.strictEqual(setup.run(['apply', '--yes']).status, 0);
  const conf = fs.readFileSync(path.join(setup.appDir, 'pgdata', 'postgresql.auto.conf'), 'utf8');
  assert.ok(!/recovery_target_time\s*=/.test(conf), 'zonder --target staat er geen doel in');
  assert.match(conf, /recovery_target_action = 'promote'/);
});
