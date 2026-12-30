// The preloaded fonts are the very files brand.css asks for (Melding: TAK-0594); another address would load a font twice.
import { readFileSync } from 'node:fs'
import { expect, it } from 'vitest'
import { PRELOADED_FONTS } from '../head'

it('preloads only font addresses that brand.css uses', () => {
  const css = readFileSync('shop-assets/brand.css', 'utf8')
  expect(PRELOADED_FONTS).toHaveLength(3)
  for (const font of PRELOADED_FONTS) expect(css).toContain(`url("${font}")`)
})
