import { readFileSync } from 'node:fs'

import { expect, test } from '@playwright/test'

import { findLayoutProblems } from './support/layout'

/** A long option text in a filter select must not push the Artikelen filter row past the phone viewport. */
test('art-filters select with a long option stays inside the viewport', async ({ page, viewport }) => {
  test.skip(viewport?.width !== 375, 'phone only')
  const css = readFileSync('src/assets/main.css', 'utf8')
  const longOption = 'Beregening > Leidingen en koppelingen > PE buis en hulpstukken voor drukleiding'
  await page.setContent(
    `<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>select.ui-select{padding:12px 10px;font:inherit}${css}</style></head><body style="margin:0;padding:16px">` +
      '<div class="art-filters"><select class="ui-select auto" aria-label="Categorie">' +
      `<option>${longOption}</option></select></div></body></html>`,
  )
  expect(await findLayoutProblems(page)).toEqual([])
})
