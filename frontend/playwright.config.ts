import { defineConfig, devices } from '@playwright/test'

import { SHOP_SSR_PORT } from './e2e/support/shop-pages'

/**
 * Playwright runs e2e, layout and accessibility (axe) checks against the production build
 * (`vite preview`). The API is mocked per test with `page.route`, so no backend is needed.
 * Layout is checked at the two widths from the standard: 1440 px (desktop) and 375 px (phone).
 *
 * PW_CHROMIUM_PATH lets a machine with a preinstalled Chromium skip `playwright install`.
 */
const port = 4173
const executablePath = process.env.PW_CHROMIUM_PATH

export default defineConfig({
  testDir: './e2e',
  fullyParallel: true,
  forbidOnly: Boolean(process.env.CI),
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['github'], ['list']] : 'list',
  use: {
    baseURL: `http://localhost:${String(port)}/app/`,
    locale: 'nl-NL',
    timezoneId: 'Europe/Amsterdam',
    trace: 'off',
    launchOptions: executablePath ? { executablePath } : {},
  },
  projects: [
    { name: 'desktop-1440', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
    {
      name: 'mobile-375',
      use: { ...devices['Desktop Chrome'], viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true },
    },
  ],
  webServer: [
    {
      command: `npm run build-only && npx vite preview --port ${String(port)} --strictPort`,
      port,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
    },
    {
      // Draws the pages of the webshop (e2e/support/shop-pages.ts).
      command: 'npx vite build --config vite.shop.config.ts && node dist-shop-ssr/ssr.mjs',
      env: { SHOP_SSR_PORT: String(SHOP_SSR_PORT) },
      port: SHOP_SSR_PORT,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
    },
  ],
})
