// Convention guards (Melding: TAK-0193). A v-for key is a stable id, not the loop index: with an index key an edited
// or reordered row keeps the wrong input state. Existing uses are counted in conventions-baseline.json; a file may only
// get fewer of them, and a new file starts at zero.
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'
import baseline from './conventions-baseline.json'

// vitest runs from the frontend folder (vitest.config.ts sets root).
const root = process.cwd()
const INDEX_KEY = /:key="(?:i|idx|index|n|\w*Index)"/g

/** Every .vue file under src/ as a path relative to src/. */
function vueFiles(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) return name === '__tests__' ? [] : vueFiles(path)
    return path.endsWith('.vue') ? [relative(root, path).split('\\').join('/')] : []
  })
}

describe('conventions', () => {
  it('uses no more index keys in v-for than the baseline allows', () => {
    const allowed = baseline.indexKeys as Record<string, number>
    const counts: Record<string, number> = {}
    for (const file of vueFiles(join(root, 'src'))) {
      const found = readFileSync(join(root, file), 'utf8').match(INDEX_KEY)?.length ?? 0
      if (found > 0) counts[file] = found
    }
    const worse = Object.entries(counts).filter(([file, count]) => count > (allowed[file] ?? 0))
    expect(worse, 'New :key="index": use a stable id instead').toEqual([])
    const fixed = Object.entries(allowed).filter(([file, count]) => (counts[file] ?? 0) < count)
    expect(fixed, 'Fewer index keys now: lower these numbers in conventions-baseline.json').toEqual([])
  })
})
