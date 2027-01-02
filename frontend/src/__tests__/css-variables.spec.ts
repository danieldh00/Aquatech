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
 * used in twenty places and never defined, so those gaps were 0 (Melding: TAK-0430). The planner is a page of its own: what
 * its css defines does not exist on the other screens (Melding: TAK-0441). The components of aquatechservice.nl run with the
 * stylesheet of that website, and only they do; that stylesheet itself stays as it
 * came from the old website (Melding: TAK-0635).
 */
describe('CSS variables', () => {
  it('are all defined somewhere, or have a fallback', () => {
    const sources = [...files('src'), ...files('public'), ...files('website-assets')].map((path) => ({ path, text: readFileSync(path, 'utf8') }))
    const inPlanner = (path: string): boolean => path.startsWith(join('src', 'planner', 'ui'))
    const inWebsite = (path: string): boolean => path.startsWith(join('src', 'website'))
    const names = (from: typeof sources): string[] => from.flatMap(({ text }) => [...text.matchAll(/['"\s;{](--[\w-]+)['"]?\s*[:,]/g)].map((match) => match[1] ?? ''))
    const inApp = new Set(names(sources.filter(({ path }) => !inPlanner(path) && !path.startsWith('website-assets'))))
    const everywhere = new Set(names(sources))
    // The website does not load the styles of the app.
    const inSite = new Set(names(sources.filter(({ path }) => inWebsite(path) || path.startsWith('website-assets'))))
    const missing = sources.filter(({ path }) => !path.startsWith('website-assets')).flatMap(({ path, text }) => [...text.matchAll(/var\((--[\w-]+)\s*\)/g)].filter((match) => !(inPlanner(path) ? everywhere : inWebsite(path) ? inSite : inApp).has(match[1] ?? '')).map((match) => `${path}: ${match[1] ?? ''}`))
    expect(missing).toEqual([])
  })
})
