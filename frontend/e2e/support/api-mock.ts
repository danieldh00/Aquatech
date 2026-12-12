import type { Page } from '@playwright/test'

export const owner = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  name: 'Eigenaar',
  email: 'eigenaar@example.com',
  two_factor_enabled: true,
}

/** Who the mocked API thinks is visiting. */
export type Visitor = 'owner' | 'guest' | 'owner-without-2fa'

export interface MockState {
  visitor: Visitor
}

/**
 * Default API answers for screens; tests override single routes where they need another state.
 * The returned state is mutable: a test (or a mocked login) can switch the visitor mid-flow.
 */
export async function mockApi(page: Page, visitor: Visitor = 'owner'): Promise<MockState> {
  const state: MockState = { visitor }
  await page.route('**/api/status', (route) => route.fulfill({ json: { status: 'ok', version: '0.0.0-e2e' } }))
  await page.route('**/sanctum/csrf-cookie', (route) =>
    route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=e2e; Path=/; SameSite=Lax' } }),
  )
  await page.route('**/api/me', (route) => {
    if (state.visitor === 'guest') {
      return route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } })
    }
    return route.fulfill({ json: { ...owner, two_factor_enabled: state.visitor === 'owner' } })
  })
  await page.route('**/api/auth/logout', (route) => {
    state.visitor = 'guest'
    return route.fulfill({ status: 204 })
  })
  await page.route('**/api/auth/user/confirmed-password-status', (route) => route.fulfill({ json: { confirmed: true } }))
  return state
}
