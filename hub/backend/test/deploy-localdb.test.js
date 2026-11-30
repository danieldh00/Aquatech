// De scripts en het compose-bestand voor de eigen PostgreSQL naast de app (deploy/apps01): syntaxis, geen geheimen of
// gepubliceerde poorten, de Supabase-URL blijft de terugvaloptie, en de bediening vanaf de Proxmox-host weigert onbekende opdrachten.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');
const { spawnSync } = require('child_process');

const DEPLOY_DIR = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01');
const SCRIPTS = ['localdb/local-db.sh', 'localdb/pg-backup.sh', 'pve/db-local.sh'];

/**
 * Leest een bestand uit deploy/apps01.
 * @param {string} relativePath Pad binnen deploy/apps01.
 * @returns {string} De inhoud.
 */
const read = (relativePath) => fs.readFileSync(path.join(DEPLOY_DIR, relativePath), 'utf8');

test('de scripts hebben geen syntaxfouten en zijn uitvoerbaar', () => {
  for (const script of SCRIPTS) {
    const file = path.join(DEPLOY_DIR, script);
    const result = spawnSync('bash', ['-n', file], { encoding: 'utf8' });
    assert.strictEqual(result.status, 0, `${script}: ${result.stderr}`);
    assert.ok(fs.statSync(file).mode & 0o100, `${script} is niet uitvoerbaar`);
  }
});

test('compose.localdb.yml: geen gepubliceerde poort, app wacht op de database, URL en wachtwoord uit secrets', () => {
  const compose = read('compose.localdb.yml');
  assert.ok(!/^\s*ports:/m.test(compose), 'de database mag geen poort publiceren');
  assert.match(compose, /image: postgres:\$\{POSTGRES_TAG:-17\}/);
  assert.match(compose, /POSTGRES_PASSWORD_FILE=\/run\/secrets\/postgres-password/);
  assert.doesNotMatch(compose, /POSTGRES_PASSWORD=/, 'geen wachtwoord in een omgevingsvariabele');
  assert.match(compose, /condition: service_healthy/);
  assert.match(compose, /file: \.\/secrets\/database-url-local/);
  assert.match(compose, /pg_isready/);
  assert.match(compose, /\.\/pgdata:\/var\/lib\/postgresql\/data/);
  assert.match(compose, /no-new-privileges:true/);
});

test('de basis compose.yml blijft op Supabase (terugvaloptie) en update.sh herkent de database nog', () => {
  const compose = read('compose.yml');
  assert.match(compose, /file: \.\/secrets\/database-url\s*$/m);
  assert.match(compose, /^\s*- DATABASE_URL_FILE=/m);
  assert.doesNotMatch(compose, /localdb/);
});

test('migrate: eerst controleren, dan pas omzetten, en terugdraaien bij een fout', () => {
  const script = read('localdb/local-db.sh');
  const order = ['pg_dump -Fc -n aquatech', 'pg_restore -U aquatech', 'fingerprint bron', 'env_set COMPOSE_FILE'].map((needle) => script.indexOf(needle));
  assert.ok(order.every((position) => position > 0), 'een stap ontbreekt');
  assert.deepStrictEqual([...order].sort((left, right) => left - right), order, 'volgorde: dump, restore, controle, omzetten');
  assert.match(script, /--single-transaction --exit-on-error/);
  assert.match(script, /trap on_migrate_exit EXIT/);
  assert.match(script, /--env-file "\$ENV_FILE"/, 'het Supabase-wachtwoord gaat via een env-file, niet via een argument');
  assert.doesNotMatch(script, /PGPASSWORD=\$/, 'geen wachtwoord op een opdrachtregel');
});

test('pg-backup.sh versleutelt, controleert en ruimt op', () => {
  const script = read('localdb/pg-backup.sh');
  assert.match(script, /openssl enc -aes-256-cbc -pbkdf2/);
  assert.match(script, /pg_restore -l/);
  assert.match(script, /KEEP_DAILY_DAYS:-14/);
  assert.match(script, /umask 077/);
});

test('de timer draait elke nacht en haalt een gemiste back-up in', () => {
  const timer = read('systemd/aquatech-pg-backup.timer');
  assert.match(timer, /OnCalendar=\*-\*-\* 02:30:00/);
  assert.match(timer, /Persistent=true/);
  assert.match(read('systemd/aquatech-pg-backup.service'), /ExecStart=\/bin\/bash \/opt\/apps\/aquatech\/pg-backup\.sh/);
});

test('pve/db-local.sh weigert een onbekende opdracht (exitcode 2) en ondersteunt LXC en VM', () => {
  const file = path.join(DEPLOY_DIR, 'pve', 'db-local.sh');
  if (process.getuid && process.getuid() === 0) {
    const result = spawnSync('bash', [file, 'onzin'], { encoding: 'utf8' });
    assert.strictEqual(result.status, 2);
  }
  const script = read('pve/db-local.sh');
  assert.match(script, /pct exec/);
  assert.match(script, /qm list/);
  assert.match(script, /APPS01_VMID/);
  assert.match(script, /APPS01_CTID/);
  assert.match(script, /systemd-run/);
});

test('restore-app (noodherstel): vraagt de hoofdsleutel, start de app pas na een geslaagd terugzetten en kent alleen app-back-ups', () => {
  const script = read('localdb/local-db.sh');
  const body = script.slice(script.indexOf('cmd_restore_app() {'), script.indexOf('cmd_status() {'));
  assert.match(body, /secrets\/master-key ontbreekt/);
  assert.match(body, /aquatech-\[0-9\]\{8\}-\[0-9\]\{6\}/);
  assert.match(body, /AQUATECH_EMERGENCY_RESTORE=1/);
  assert.match(body, /node src\/backup\.js noodherstel/);
  assert.ok(body.indexOf('noodherstel /in/backup.db.enc') < body.indexOf('dc_now up -d aquatech'), 'de app start pas na het terugzetten');
  assert.match(body, /de app is NIET gestart/);
  assert.ok(body.indexOf('noodherstel is alleen voor een lege database') < body.indexOf('provision_local_db'), 'eerst de lege-database-controle, dan pas wachtwoorden en de app');
  assert.match(script, /restore-app\) cmd_restore_app/);
  const wrapper = read('pve/db-local.sh');
  assert.match(wrapper, /migrate \| rollback \| status \| backup \| restore \| restore-app \| restore-pitr\)/);
  assert.match(wrapper, /backups\/noodherstel/);
});

test('migrate en restore-app delen dezelfde inrichting van de eigen database', () => {
  const script = read('localdb/local-db.sh');
  assert.strictEqual(script.split('provision_local_db\n').length - 1, 2, 'aanroepen in migrate en restore-app');
  assert.match(script, /provision_local_db\(\) \{[\s\S]*postgres-password[\s\S]*CREATE ROLE aquatech_app[\s\S]*unset app_password\n\}/);
});

test('voorbeeld-compose en Dockerfile: geen standaardwachtwoord, wel een gezondheidscontrole in het image', () => {
  const root = path.join(__dirname, '..', '..', '..');
  const compose = fs.readFileSync(path.join(root, 'docker-compose.yml'), 'utf8');
  assert.doesNotMatch(compose, /aquatech-lokaal/, 'geen publiek bekend standaardwachtwoord');
  assert.match(compose, /\$\{POSTGRES_PASSWORD:\?/, 'POSTGRES_PASSWORD is verplicht');
  const dockerfile = fs.readFileSync(path.join(root, 'hub', 'Dockerfile'), 'utf8');
  assert.match(dockerfile, /^HEALTHCHECK /m);
});
