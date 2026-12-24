import { expect, type Page } from '@playwright/test'

/** Opens a part of the work order, which is one line at first (Melding: TAK-0472). */
export async function openPart(page: Page, title: string): Promise<void> {
  const line = page.locator('.ui-fold__toggle').filter({ has: page.getByText(title, { exact: true }) })
  await line.click()
  await expect(line).toHaveAttribute('aria-expanded', 'true')
}
