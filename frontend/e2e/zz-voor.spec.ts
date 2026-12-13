import { test } from '@playwright/test'
import { mockApi } from './support/api-mock'
import { screens } from './support/screens'

const only = (process.env.ONLY ?? '').split(',').filter(Boolean)
for (const screen of screens) {
  if (only.length && !only.includes(screen.name)) continue
  test(`shot ${screen.name}`, async ({ page }, info) => {
    await mockApi(page, screen.visitor ?? 'owner')
    await page.goto(screen.path)
    await page.waitForLoadState('networkidle')
    await page.waitForTimeout(400)
    const width = info.project.name.includes('375') ? '375' : '1440'
    await page.screenshot({ path: `/tmp/shots-voor/voor-${screen.name}-${width}.png`, fullPage: true })
  })
}
