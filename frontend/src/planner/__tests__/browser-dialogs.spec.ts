import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'

import { describe, expect, it } from 'vitest'

/** ESLint skips the JavaScript of the planner, so its rule `no-alert` does not see these files (Melding: TAK-0453). */
describe('the planner', () => {
  const folder = join('src', 'planner', 'ui')
  it.each(readdirSync(folder).filter((name) => name.endsWith('.js')))('%s opens no window of the browser', (name) => {
    expect(readFileSync(join(folder, name), 'utf8')).not.toMatch(/(?<![\w.$])(?:window\.)?(?:confirm|prompt|alert)\(/)
  })
})
