import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'

/** Beheer > Systeem > Back-ups on a stand-alone server with a WAL archive, Google Drive not connected (TAK-0346). */

const BASE = 'base-20261222-071030-00000001000000000000002C.tar.enc'

test.beforeEach(async ({ page }) => {
  await mockApi(page)
  const at = '2026-12-22T06:10:30Z'
  await page.route((url) => url.pathname.endsWith('/api/admin/backups'), (route) =>
    route.fulfill({
      json: {
        server: { configured: true, readable: true, latest_name: 'hub-20261222-013000.dump.enc', latest_at: at, age_hours: 3, stale: false, stale_hours: 36, last_success_at: at, items: [] },
        drive: { connected: false, enabled: false, needs_reconnect: false, last_ok_at: '2026-12-01T03:00:00Z', last_fail_at: '', failing: false },
        check: { enabled: false, day: 0, time: '04:30', next_at: null, runs: [] },
        restore_test: {
          state: 'geslaagd', trigger: 'handmatig', kind: 'keten', total_seconds: 90, started_at: at, finished_at: at, backup_name: BASE, backup_at: at,
          message: `Teruggezet uit ${BASE}.`, checks: [], tables: { backup: 126, production: 126 }, migrations: { backup: 168, production: 168 },
        },
        host: {
          configured: true,
          schedule: { fullDay: 0, fullTime: '02:00', incrementalTime: '02:00', keepChains: 4, testEnabled: true, testDay: 0, testTime: '04:30' },
          backups: { chains: [], last: null, space: null, summarize_wal: false, checked_at: at },
          wal: { not_on_drive: 31, not_on_drive_oldest_minutes: 430, checked_at: at },
          keys: { master: 'a1b2c3d4e5f6', app: '0f1e2d3c4b5a' },
          keys_home: { master: 'gelijk', app: 'anders' },
          pending: null,
          restore: null,
        },
        copy: { state: 'fout', message: 'De schijf van de VM is te vol voor een nieuwe kopie (4 GB vrij).', last_ok_at: at, dumps: 30, bases: 3, used_mb: 9400, free_mb: 4100, overdue: false },
      },
    }),
  )
})

for (const tab of ['', '#hersteltest']) {
  test(`a long back-up name stays inside its card ${tab}`, async ({ page }) => {
    await page.goto(`./beheer/systeem/back-ups${tab}`)
    await expect(page.getByText(BASE).filter({ visible: true }).first()).toBeVisible()
    // The text itself, not its box: text without a break point runs out of a box that fits.
    const outside = await page.getByText(BASE).evaluateAll((nodes) => nodes.filter((node) => {
      const card = node.closest('.ui-card')
      const range = document.createRange()
      range.selectNodeContents(node)
      return card === null || range.getBoundingClientRect().right > card.getBoundingClientRect().right
    }).length)
    expect(outside).toBe(0)
    expect(await findLayoutProblems(page)).toEqual([])
  })
}

test('the copy on the Proxmox shows the last good round and what is wrong now', async ({ page }) => {
  await page.goto('./beheer/systeem/back-ups')
  const card = page.locator('.ui-card', { hasText: 'Kopie op de Proxmox' })
  await expect(card.getByText('Laatste ronde mislukt')).toBeVisible()
  await expect(card.getByText('Laatste goede kopie:')).toBeVisible()
  await expect(card.getByText('De schijf van de VM is te vol')).toBeVisible()
  await expect(card.getByText('30 nachtelijke en 3 volledige back-ups, 9,2 GB')).toBeVisible()
})

test('the recovery keys say whether the Proxmox holds the same ones', async ({ page }) => {
  await page.goto('./beheer/systeem/back-ups')
  const card = page.locator('.ui-card', { hasText: 'Sleutels voor herstel' })
  await expect(card.locator('dd').nth(0)).toContainText('Gelijk aan de Proxmox')
  await expect(card.locator('dd').nth(1)).toContainText('Verschilt van de Proxmox')
  expect(await findLayoutProblems(page)).toEqual([])
})

test('the overview explains the WAL back-ups and does not present an old Drive copy as current', async ({ page }) => {
  await page.goto('./beheer/systeem/back-ups')
  await expect(page.getByText('Er gaat nu geen kopie naar Google Drive.')).toBeVisible()
  await expect(page.getByText('Laatst gelukt:')).toHaveCount(0)
  await expect(page.getByText('Nog niet op Google Drive: 31 bestanden (oudste 7 uur).')).toBeVisible()
  await expect(page.getByText('staan op de server nog niet aan')).toHaveCount(0)
})
