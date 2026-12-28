import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { openPart } from './support/work-order'

/**
 * Offline working on a work order (ADR 0082): an hours booking without a connection waits in the queue and goes out
 * with the same client id once the connection is back; a work order fetched earlier opens from the offline copy.
 */

const id = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const hoursPath = (url: URL): boolean => url.pathname.endsWith(`/api/workorders/${id}/hours`)

test('an hours booking without connection waits and is sent with the same client id', async ({ page, context }) => {
  await mockApi(page)
  const sent: string[] = []
  let online = false
  await page.route(hoursPath, async (route) => {
    if (!online) return route.abort('internetdisconnected')
    sent.push(String((route.request().postDataJSON() as { client_id?: string }).client_id))
    return route.fulfill({
      status: 201,
      json: { id: '0193a1c2-7d4e-7f00-8a00-0000000b0199', user_id: null, user_name: 'Eigenaar', work_date: '2026-12-12', start_time: null, end_time: null, break_minutes: 0, minutes: 120, kind: 'werk', step_id: '', note: '', editable: true },
    })
  })

  await page.goto(`./werkorders/${id}`)
  await openPart(page, 'Uren en materiaalverbruik')
  await page.getByLabel('Of aantal uren').fill('2')
  // Really without a connection: the code of the waiting list must be there already.
  await context.setOffline(true)
  await page.getByRole('button', { name: 'Uren boeken' }).click()
  await expect(page.getByText('Wacht op verbinding')).toBeVisible()
  const queued = await page.evaluate(() => Object.entries(localStorage).find(([key]) => key.startsWith('aquatech_wachtrij_werkorders:'))?.[1] ?? '[]')
  const clientId = (JSON.parse(queued) as { clientId: string }[])[0]?.clientId

  online = true
  await context.setOffline(false)
  await expect.poll(() => sent).toEqual([clientId])
  await expect(page.getByText('Wacht op verbinding')).toBeHidden()
})

test('a work order opened before shows its offline copy without connection', async ({ page }) => {
  await mockApi(page)
  await page.goto(`./werkorders/${id}`)
  await expect(page.getByRole('heading', { name: /^Aanleg beregening achtertuin/, level: 1 })).toBeVisible()

  await page.route((url) => url.pathname.endsWith(`/api/workorders/${id}`), (route) => route.abort('internetdisconnected'))
  await page.reload()
  await expect(page.getByText(/Geen verbinding: je ziet de versie van/)).toBeVisible()
  await expect(page.getByRole('heading', { name: /^Aanleg beregening achtertuin/, level: 1 })).toBeVisible()
})
