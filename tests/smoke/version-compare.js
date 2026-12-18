/**
 * Version comparison for the smoke tests: a live version that is equal to or newer than the expected one counts as
 * rolled out (a newer release may have overtaken the one that triggered the run).
 */

/**
 * Splits a version like "1.97.3" into numbers.
 * @param {string} version Version text.
 * @returns {number[]} Numeric parts, empty when the text is not a version.
 */
function parts(version) {
  const match = /^(\d+)\.(\d+)\.(\d+)$/.exec(String(version || '').trim());
  return match ? match.slice(1).map(Number) : [];
}

/**
 * Tells whether the live version is at least the expected version.
 * @param {string} live Version reported by /api/health.
 * @param {string} expected Version the run waits for (empty = any).
 * @returns {boolean} True when live >= expected (or nothing is expected).
 */
function liveIsAtLeast(live, expected) {
  if (!expected) return true;
  const liveParts = parts(live);
  const expectedParts = parts(expected);
  if (!liveParts.length || !expectedParts.length) return live === expected;
  for (let i = 0; i < 3; i += 1) {
    if (liveParts[i] !== expectedParts[i]) return liveParts[i] > expectedParts[i];
  }
  return true;
}

module.exports = { liveIsAtLeast };
