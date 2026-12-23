import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'

import { describe, expect, it } from 'vitest'

function files(directory: string): string[] {
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = join(directory, entry.name)
    if (entry.isDirectory()) return entry.name === '__tests__' ? [] : files(path)
    return /\.(css|vue|ts)$/.test(entry.name) ? [path] : []
  })
}

/**
 * A `var(--x)` that nobody defines makes the browser drop the whole rule without a word: `--space-1` to `--space-4` were
 * used in twenty places and never defined, so those gaps were 0 (Melding: TAK-0430).
 */
describe('CSS variables', () => {
  it('are all defined somewhere, or have a fallback', () => {
    const sources = [...files('src'), ...files('public')].map((path) => ({ path, text: readFileSync(path, 'utf8') }))
    const defined = new Set(sources.flatMap(({ text }) => [...text.matchAll(/['"\s;{](--[\w-]+)['"]?\s*[:,]/g)].map((match) => match[1])))
    const missing = sources.flatMap(({ path, text }) => [...text.matchAll(/var\((--[\w-]+)\s*\)/g)].filter((match) => !defined.has(match[1])).map((match) => `${path}: ${match[1] ?? ''}`))
    expect(missing).toEqual([])
  })
})
