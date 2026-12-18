/** Tests for version-compare.js (run with: node --test version-compare.test.js). */
const test = require('node:test');
const assert = require('node:assert');
const { liveIsAtLeast } = require('./version-compare');

test('equal and newer live versions count as rolled out', () => {
  assert.equal(liveIsAtLeast('1.97.3', '1.97.3'), true);
  assert.equal(liveIsAtLeast('1.97.4', '1.97.3'), true);
  assert.equal(liveIsAtLeast('1.98.0', '1.97.9'), true);
  assert.equal(liveIsAtLeast('2.0.0', '1.99.9'), true);
});

test('older live version keeps waiting', () => {
  assert.equal(liveIsAtLeast('1.97.1', '1.97.3'), false);
  assert.equal(liveIsAtLeast('1.9.9', '1.10.0'), false);
  assert.equal(liveIsAtLeast('', '1.97.3'), false);
});

test('nothing expected always passes', () => {
  assert.equal(liveIsAtLeast('1.0.0', ''), true);
});
