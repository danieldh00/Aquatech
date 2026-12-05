// Test voor de PostToolUse-hook: alleen eigen bronbestanden in hub/ worden gecontroleerd.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isOwnSource } from './post-edit.mjs';

test('eigen backend- en frontendbestanden worden gecontroleerd', () => {
  assert.equal(isOwnSource('hub/backend/src/platform/store.js'), true);
  assert.equal(isOwnSource('hub/frontend/shared/common.js'), true);
});

test('vendor, fixtures en andere bestanden niet', () => {
  assert.equal(isOwnSource('hub/frontend/beregening/vendor/pdf.min.js'), false);
  assert.equal(isOwnSource('hub/backend/test/fixtures/x.js'), false);
  assert.equal(isOwnSource('hub/backend/package.json'), false);
  assert.equal(isOwnSource('docs/x.js'), false);
});
