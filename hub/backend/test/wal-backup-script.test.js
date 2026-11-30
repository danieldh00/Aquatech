// De basisback-up en statusronde van de WAL-archivering (deploy/apps01/wal/wal-backup.sh) met een nagebootste docker:
// versleutelde basisback-up met controle, opruimen van oude basisback-ups en het WAL dat ze niet meer nodig hebben, en de status.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');

const SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'wal', 'wal-backup.sh');

// Nagebootste docker: psql antwoordt op de vragen van het script, pg_basebackup geeft een echte gzip-tar met backup_label.
const FAKE_DOCKER = `#!/usr/bin/env bash
echo "$*" >> "$FAKE_STATE/calls.log"
case "$1" in
  inspect) echo "\${FAKE_HEALTH:-healthy}"; exit 0 ;;
  exec)
    all="$*"
    if [[ "$all" == *pg_basebackup* ]]; then
      [[ -n "\${FAKE_BASEBACKUP_FAIL:-}" ]] && exit 1
      dir="$(mktemp -d)"; echo label > "$dir/backup_label"; tar -cf - -C "$dir" backup_label | gzip; rm -rf "$dir"; exit 0
    fi
    if [[ "$all" == *"current_setting('archive_mode')"* && "$all" != *pg_stat_archiver* ]]; then echo "\${FAKE_ARCHIVE_MODE:-on}"; exit 0; fi
    if [[ "$all" == *pg_stat_archiver* ]]; then echo "\${FAKE_ARCHIVER_ROW:-on|2026-11-30T11:50:00Z||120|0}"; exit 0; fi
    if [[ "$all" == *pg_walfile_name* ]]; then echo 000000010000000000000010; exit 0; fi
    exit 0 ;;
esac
exit 0
`;

/**
 * Maakt een nep-installatie met sleutel, WAL-segmenten en een paar oude basisback-ups.
 * @returns {object} appDir, state en run (script draaien).
 */
function install() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-walbackup-'));
  const appDir = path.join(root, 'app');
  const bin = path.join(root, 'bin');
  const state = path.join(root, 'state');
  const baseDir = path.join(appDir, 'backups', 'basebackup');
  const walDir = path.join(appDir, 'wal-archive');
  for (const dir of [bin, state, baseDir, walDir, path.join(appDir, 'secrets'), path.join(appDir, 'update', 'status')]) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(bin, 'docker'), FAKE_DOCKER, { mode: 0o755 });
  fs.writeFileSync(path.join(appDir, 'secrets', 'master-key'), 'x'.repeat(64));
  /**
   * Zet een oude basisback-up neer die begint bij een WAL-segment.
   * @param {string} stamp Tijdstempel in de naam.
   * @param {string} startWal Beginsegment.
   * @param {number} daysOld Hoe oud (bestandstijd).
   * @returns {void}
   */
  const oldBase = (stamp, startWal, daysOld) => {
    const file = path.join(baseDir, `base-${stamp}.tar.gz.enc`);
    fs.writeFileSync(file, 'x'); fs.writeFileSync(`${file}.startwal`, `${startWal}\n`); fs.writeFileSync(`${file}.hmac`, 'x');
    const time = new Date(Date.now() - daysOld * 86400000);
    fs.utimesSync(file, time, time);
  };
  for (const name of ['000000010000000000000001', '000000010000000000000005', '000000010000000000000008', '000000010000000000000010']) fs.writeFileSync(path.join(walDir, `${name}.gz`), 'x');
  /**
   * Draait wal-backup.sh met de nep-docker.
   * @param {string} mode base of status.
   * @param {object} [env] Extra omgevingsvariabelen.
   * @returns {{ status: number, output: string }} Exitcode en uitvoer.
   */
  const run = (mode, env = {}) => {
    const result = spawnSync('bash', [SCRIPT, mode], { env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APP_DIR: appDir, FAKE_STATE: state, ...env }, encoding: 'utf8', timeout: 60000 });
    return { status: result.status, output: `${result.stdout}${result.stderr}` };
  };
  /**
   * Leest het statusbestand van het WAL-archief.
   * @returns {any} het gelezen resultaat
   */
  const status = () => JSON.parse(fs.readFileSync(path.join(appDir, 'update', 'status', 'wal-archive.json'), 'utf8'));
  return { appDir, baseDir, walDir, run, status, oldBase };
}

const available = spawnSync('bash', ['-c', 'command -v openssl gzip tar']).status === 0;

test('wal-backup status: schrijft de stand van het archief', { skip: !available }, () => {
  const setup = install();
  assert.strictEqual(setup.run('status').status, 0);
  const status = setup.status();
  assert.strictEqual(status.archiving, 'ok');
  assert.strictEqual(status.archivedCount, 120);
  assert.strictEqual(status.wal.files, 4);
  assert.strictEqual(status.lastArchivedAt, '2026-11-30T11:50:00Z');
});

test('wal-backup status: een mislukte poging na de laatste gelukte = fout; archivering uit = uit', { skip: !available }, () => {
  const failing = install();
  failing.run('status', { FAKE_ARCHIVER_ROW: 'on|2026-11-30T10:00:00Z|2026-11-30T11:00:00Z|120|3' });
  assert.strictEqual(failing.status().archiving, 'fout');
  const off = install();
  off.run('status', { FAKE_ARCHIVER_ROW: 'off|||0|0' });
  assert.strictEqual(off.status().archiving, 'uit');
});

test('wal-backup base: versleutelde basisback-up met HMAC en beginsegment, daarna opruimen', { skip: !available }, () => {
  const setup = install();
  setup.oldBase('20261101-031500', '000000010000000000000001', 29);
  setup.oldBase('20261120-031500', '000000010000000000000005', 10);
  setup.oldBase('20261128-031500', '000000010000000000000008', 2);
  const out = setup.run('base');
  assert.strictEqual(out.status, 0, out.output);
  const bases = fs.readdirSync(setup.baseDir).filter((name) => name.endsWith('.tar.gz.enc')).sort();
  assert.strictEqual(bases.length, 2, 'de nieuwe en die van twee dagen oud; de twee oudere zijn ouder dan 7 dagen');
  assert.ok(!bases.includes('base-20261101-031500.tar.gz.enc') && !bases.includes('base-20261120-031500.tar.gz.enc'));
  const fresh = bases[bases.length - 1];
  assert.ok(fs.existsSync(path.join(setup.baseDir, `${fresh}.hmac`)));
  assert.strictEqual(fs.readFileSync(path.join(setup.baseDir, `${fresh}.startwal`), 'utf8').trim(), '000000010000000000000010');
  assert.notStrictEqual(fs.readFileSync(path.join(setup.baseDir, fresh), 'utf8').slice(0, 2), '\x1f\x8b', 'versleuteld, geen kale gzip');
  // WAL ouder dan het oudste bewaarde begin (…08) is weg, de rest blijft.
  const wal = fs.readdirSync(setup.walDir).sort();
  assert.deepStrictEqual(wal, ['000000010000000000000008.gz', '000000010000000000000010.gz']);
  assert.strictEqual(setup.status().baseCount, 2);
});

test('wal-backup base: een mislukte basisback-up bewaart niets en meldt de fout in de status', { skip: !available }, () => {
  const setup = install();
  const out = setup.run('base', { FAKE_BASEBACKUP_FAIL: '1' });
  assert.strictEqual(out.status, 1);
  assert.deepStrictEqual(fs.readdirSync(setup.baseDir).filter((name) => !name.startsWith('.')), []);
  assert.match(setup.status().message, /leeg of mislukt/);
});

test('wal-backup base: zonder archive_mode geen basisback-up', { skip: !available }, () => {
  const setup = install();
  const out = setup.run('base', { FAKE_ARCHIVE_MODE: 'off' });
  assert.strictEqual(out.status, 1);
  assert.match(setup.status().message, /archivering staat niet aan/);
});
