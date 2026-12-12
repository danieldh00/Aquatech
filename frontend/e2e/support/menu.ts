import type { Page } from '@playwright/test'

/** On a narrow screen the sidebar is a drawer: opens it when the menu button is there and the drawer is closed. */
export async function openMenu(page: Page): Promise<void> {
  const toggle = page.getByRole('button', { name: 'Menu', exact: true })
  if ((await toggle.isVisible()) && (await toggle.getAttribute('aria-expanded')) !== 'true') {
    await toggle.click()
  }
}
