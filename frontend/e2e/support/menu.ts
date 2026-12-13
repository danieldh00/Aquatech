import type { Page } from '@playwright/test'

/** On a narrow screen the sidebar is a drawer: opens it when the menu button is there and the drawer is closed. */
export async function openMenu(page: Page): Promise<void> {
  const toggle = page.getByRole('button', { name: 'Modules', exact: true })
  if ((await toggle.isVisible()) && (await toggle.getAttribute('aria-expanded')) !== 'true') {
    await toggle.click()
  }
}

/** Opens a menu group of the sidebar (for example "Beheer") unless it is open already. */
export async function openSection(page: Page, title: string): Promise<void> {
  const head = page.locator('.at-nav-sec-head', { hasText: title })
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click()
  }
}
