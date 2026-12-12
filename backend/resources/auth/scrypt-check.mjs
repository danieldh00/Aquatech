// Checks a password against a scrypt hash of the old app (hub/backend/src/platform/password-hash.js), with the same
// Node crypto as there. Input on stdin as JSON {password, hash}; prints "1" when it matches, "0" otherwise.
// Used only for accounts taken over from the old app until their first sign-in (ADR 0085).
import { scrypt, timingSafeEqual } from 'node:crypto';

const MAX_MEMORY = 256 * 1024 * 1024;

/**
 * Reads all of stdin as text.
 * @returns {Promise<string>} The input.
 */
async function readInput() {
  const chunks = [];
  for await (const chunk of process.stdin) chunks.push(chunk);
  return Buffer.concat(chunks).toString('utf8');
}

try {
  const { password, hash } = JSON.parse(await readInput());
  const parts = String(hash || '').split('$');
  if (parts.length !== 6 || parts[0] !== 'scrypt') throw new Error('format');
  const [, cost, blockSize, parallelization, salt, digest] = parts;
  const expected = Buffer.from(digest, 'base64url');
  const options = { N: Number(cost), r: Number(blockSize), p: Number(parallelization), maxmem: MAX_MEMORY };
  const actual = await new Promise((resolve, reject) => {
    scrypt(String(password), Buffer.from(salt, 'base64url'), expected.length, options, (error, key) => (error ? reject(error) : resolve(key)));
  });
  process.stdout.write(expected.length > 0 && timingSafeEqual(actual, expected) ? '1' : '0');
} catch {
  process.stdout.write('0');
}
