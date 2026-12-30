import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'

/** Beheer > Systeem > Updates on the VPS: the card "Versie" is readable (TAK-0582) and the command is that of the VPS (TAK-0583). */

test.beforeEach(async ({ page }) => {
  await mockApi(page)
  const at = '2026-12-30T10:53:00Z'
  await page.route((url) => url.pathname.endsWith('/api/admin/system-update'), (route) =>
    route.fulfill({
      json: {
        configured: true, running: 'f3ab48b', running_label: '1.121.2 (build f3ab48b)', available: 'f3ab48b', available_label: '1.121.2 (build f3ab48b)',
        newer: false, channel: 'master', check_error: '', disk_free_pct: 77, disk_free_gb: 74,
        status: { state: 'geslaagd', step: 'klaar', version: 'f3ab48b', request_id: null, started_at: at, finished_at: at, message: 'Bijgewerkt naar f3ab48b.', automatic: true, checked_at: at },
        pending: null, auto: true, window: { enabled: false, start: '22:00', end: '06:00', open: true }, checking: false,
        host_tasks: [{ id: '001-vps-voorbereiden', title: 'Server voorbereiden', done_at: at }],
        downtime: { seconds: 21, at },
      },
    }),
  )
})

for (const width of [0, 1700]) {
  test(`every value of the card "Versie" stays on one line ${width === 0 ? '' : `at ${String(width)} px`}`, async ({ page }) => {
    if (width > 0) await page.setViewportSize({ width, height: 1000 })
    await page.goto('./beheer/systeem/updates')
    const values = page.locator('.ui-card', { hasText: 'Draait nu' }).locator('dd')
    await expect(values).toHaveCount(5)
    const lines = await values.evaluateAll((nodes) => nodes.map((node) => {
      const range = document.createRange()
      range.selectNodeContents(node)
      return new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size
    }))
    expect(lines).toEqual([1, 1, 1, 1, 1])
    await expect(page.getByTestId('servertaken-command')).toHaveText('sudo aquatech-servertaken')
    expect(await findLayoutProblems(page)).toEqual([])
  })
}
