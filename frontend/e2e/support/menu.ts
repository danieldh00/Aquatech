import type { Page } from '@playwright/test'

/** On a narrow screen the sidebar is a drawer: opens it when the menu button is there and the drawer is closed. */
export async function openMenu(page: Page): Promise<void> {
  const toggle = page.getByRole('button', { name: 'Menu', exact: true })
  if ((await toggle.isVisible()) && (await toggle.getAttribute('aria-expanded')) !== 'true') {
    await toggle.click()
  }
}

/** Opens a folded sub-heading of the sidebar (for example "Organisatie & gebruikers") unless it is open already. */
export async function openSection(page: Page, title: string): Promise<void> {
  const section = page.locator('details', { has: page.locator('summary', { hasText: title }) })
  if ((await section.getAttribute('open')) === null) {
    await section.locator('summary').click()
  }
}
