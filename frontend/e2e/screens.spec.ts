import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findCrowding, findDialogCrowding, findHeaderOverlap, findLayoutProblems } from './support/layout'
import { selectScreens } from './support/screens'

/** Layout and accessibility for every (changed) screen, at 1440 and 375 px (see projects). */
for (const screen of selectScreens(process.env.E2E_CHANGED_FILES)) {
  test.describe(`screen: ${screen.name}`, () => {
    test.beforeEach(async ({ page }) => {
      await mockApi(page, screen.visitor)
      await page.goto(screen.path)
      await page.waitForLoadState('networkidle')
    })

    test('has no layout problems', async ({ page }) => {
      expect(await findLayoutProblems(page)).toEqual([])
    })

    test('has room between fields, notices, cards and buttons, also in its dialogs', async ({ page }) => {
      expect([...await findCrowding(page), ...await findDialogCrowding(page)]).toEqual([])
    })

    test('has no content under the header bar while scrolling', async ({ page }) => {
      expect(await findHeaderOverlap(page)).toEqual([])
    })

    test('has no axe violations (WCAG 2.2 AA)', async ({ page }) => {
      const axe = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
      for (const part of screen.axeExclude ?? []) axe.exclude(part)
      const results = await axe.analyze()
      expect(results.violations.map((v) => `${v.id}: ${v.help} (${String(v.nodes.length)}x)`)).toEqual([])
    })
  })
}
