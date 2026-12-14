// The failure log of the test environment (platform/proefomgeving.js) never blocks the server: a FIFO placed in the
// status directory instead of a regular file is opened without waiting for a writer and then refused.

const test = require('node:test');
const assert = require('node:assert');
const { execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { createProefomgeving } = require('../src/platform/proefomgeving');

test('a FIFO as failure log returns no log and does not hang', { timeout: 5000 }, () => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-proef-fifo-'));
  try {
    execFileSync('mkfifo', [path.join(root, 'proef-fout.log')]);
    fs.writeFileSync(path.join(root, 'proef.json'), JSON.stringify({ state: 'mislukt', message: 'Verversen mislukt', at: '2026-12-14T07:00:00Z', startedAt: '2026-12-14T07:00:00Z' }));
    const proef = createProefomgeving({ statusDir: root, requestDir: root });
    assert.strictEqual(proef.view().log, '');
  } finally {
    fs.rmSync(root, { recursive: true, force: true });
  }
});
