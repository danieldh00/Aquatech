import assert from 'node:assert/strict';
import { test } from 'node:test';
import { check } from '../rules/server-commands.mjs';
import { bash, edit } from './helpers.mjs';

test('blocks ad-hoc server access', () => {
  for (const cmd of [
    'ssh beheer@server',
    'scp dump.sql server:/tmp',
    'rsync -av dist/ server:/srv/app',
    'DOCKER_HOST=ssh://server docker ps',
    'docker -H ssh://server ps',
    'docker --context prod compose up -d',
    'docker context use prod',
    'ansible-playbook site.yml',
    'cd ops && ssh server uptime',
  ]) {
    assert.match(check(bash(cmd)) ?? '', /servertaak/, cmd);
  }
});

test('allows local docker, rsync, git and file edits', () => {
  for (const cmd of ['docker compose -f ops/compose.yml config', 'rsync -a src/ /tmp/src', 'git push -u origin feature', 'grep ssh docs/WERKWIJZE.md']) {
    assert.equal(check(bash(cmd)), null, cmd);
  }
  assert.equal(check(edit('Write', { file_path: 'ops/servertaken/0001-x.sh', content: 'ssh server' })), null);
});
