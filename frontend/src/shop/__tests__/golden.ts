// Golden answers of the old Node storefront (Melding: TAK-0201). The parity tests of the Vue shop pages compared every
// page with the old storefront's renderer and view model. That storefront (hub/) is gone, so its answers for exactly the
// inputs these tests use are kept in golden/<test>.json: the same inputs still give the same old page and model, and a
// change in the Vue side is still caught against them. An input without a stored answer fails the test: never a guess.
import { createHash } from 'node:crypto'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const DIRECTORY = resolve(dirname(fileURLToPath(import.meta.url)), 'golden')
const loaded = new Map<string, Record<string, unknown>>()

/**
 * The stored answers of one test file.
 * @param file The test name, e.g. browse-page.
 * @returns The answers by key.
 */
function answersOf(file: string): Record<string, unknown> {
  let answers = loaded.get(file)
  if (!answers) {
    const path = resolve(DIRECTORY, `${file}.json`)
    answers = existsSync(path) ? (JSON.parse(readFileSync(path, 'utf8')) as Record<string, unknown>) : {}
    loaded.set(file, answers)
  }
  return answers
}

/**
 * The key of one call: the function's name and a hash of its arguments as JSON (a Map as its entries, a
 * function as its source: the fixtures pass small pure helpers such as packagingsForMany).
 * @param name The function's name.
 * @param args The arguments.
 * @returns The key.
 */
export function goldenKey(name: string, args: unknown[]): string {
  const json = JSON.stringify(args, (_key, value: unknown) => (value instanceof Map ? { map: [...(value as Map<unknown, unknown>).entries()] } : typeof value === 'function' ? `function ${String(value)}` : value))
  return `${name}:${createHash('sha256').update(json).digest('hex').slice(0, 24)}`
}

/**
 * A function of the old storefront that answers from its stored answers.
 * @param file The test name, e.g. browse-page.
 * @param name The function's name within that test, e.g. oldPage.
 * @returns The function; it throws when the inputs have no stored answer.
 */
// eslint-disable-next-line @typescript-eslint/no-unnecessary-type-parameters -- the caller names the old function's types
export function golden<A extends unknown[], R>(file: string, name: string): (...args: A) => R {
  return (...args: A): R => {
    const answers = answersOf(file)
    const key = goldenKey(name, args)
    if (!(key in answers)) throw new Error(`No golden answer of the old storefront for ${file} ${name} with these inputs`)
    return structuredClone(answers[key]) as R
  }
}
