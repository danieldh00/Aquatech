'use strict';

// Id's en zonekleuren in een plan mogen geen HTML bevatten (BV-01).

const test = require('node:test');
const assert = require('node:assert');
const { hasUnsafePlanFields } = require('../src/beregening/plan-fields');

test('gewone id\'s en hex-kleuren zijn veilig', () => {
  assert.strictEqual(hasUnsafePlanFields({ areas: [{ id: 'a1b2', pts: [] }], zones: [{ id: 'z-1', color: '#d50000' }], elements: [], sprinklers: [{ id: 's9' }] }), false);
});

test('een id of kleur met HTML wordt herkend', () => {
  assert.strictEqual(hasUnsafePlanFields({ areas: [{ id: '"><img src=x onerror=alert(1)>' }] }), true);
  assert.strictEqual(hasUnsafePlanFields({ areas: [], zones: [{ id: 'z1', color: 'red;"><b>' }] }), true);
});
