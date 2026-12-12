import type { Page } from '@playwright/test'

export const owner = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  name: 'Eigenaar',
  email: 'eigenaar@example.com',
  two_factor_enabled: true,
  role: { key: 'beheerder', name: 'Beheerder', kind: 'medewerker' },
  // The fixed role beheerder has every right, including `beheer` (ADR 0020).
  rights: ['plannen', 'plannen.alle', 'offertes', 'klanten', 'werkorders', 'planning', 'nieuws', 'facturen', 'beheer'],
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
  await mockTeam(page)
  await mockNews(page)
  return state
}

const staffRoles = [
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a001', key: 'beheerder', name: 'Beheerder', description: 'Alles beheren.', kind: 'medewerker', rights: ['plannen', 'beheer'], locked: true, is_default: true, users_count: 1 },
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a002', key: 'installateur', name: 'Installateur', description: null, kind: 'medewerker', rights: ['plannen', 'werkorders'], locked: false, is_default: true, users_count: 2 },
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a003', key: 'werkvoorbereider', name: 'Werkvoorbereider', description: null, kind: 'medewerker', rights: ['plannen'], locked: false, is_default: false, users_count: 0 },
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a004', key: 'klant', name: 'Klant', description: null, kind: 'klant', rights: ['portaal'], locked: false, is_default: true, users_count: 0 },
]

const rightsCatalogue = {
  data: [
    { key: 'plannen', label: 'Beregeningsplanner', description: 'Plannen tekenen en de eigen plannen inzien.', kinds: ['medewerker', 'klant'], locked: false, needs: [] },
    { key: 'plannen.alle', label: 'Alle plannen', description: 'De plannen van de hele organisatie inzien en bewerken.', kinds: ['medewerker'], locked: false, needs: ['plannen'] },
    { key: 'werkorders', label: 'Werkorders en klantdossiers', description: 'Werkorders inzien en bijwerken.', kinds: ['medewerker'], locked: false, needs: [] },
    { key: 'portaal', label: 'Klantportaal', description: 'Mijn portaal.', kinds: ['klant'], locked: false, needs: [] },
    { key: 'beheer', label: 'Beheer', description: 'Gebruikers, rollen, instellingen en historie.', kinds: [], locked: true, needs: [] },
  ],
  kinds: { medewerker: 'Medewerker', klant: 'Klant' },
}

/** A staff account as /api/team/users returns it. */
function teamUser(index: number, name: string, extra: Record<string, unknown> = {}) {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000b${String(index).padStart(4, '0')}`,
    name,
    email: `${name.toLowerCase().replace(/[^a-z]+/g, '.')}@example.com`,
    phone: null,
    role: { key: 'installateur', name: 'Installateur' },
    disabled: false,
    disabled_at: null,
    invite_pending: false,
    two_factor_enabled: true,
    ...extra,
  }
}

/** Beheer > Gebruikers and Rollen; a created account joins the list, so a flow can see it. */
async function mockTeam(page: Page): Promise<void> {
  const users = [
    teamUser(1, 'Eigenaar', { id: owner.id, email: owner.email, role: { key: 'beheerder', name: 'Beheerder' } }),
    teamUser(2, 'Anna de Vries'),
    teamUser(3, 'Bram Jansen', { invite_pending: true, two_factor_enabled: false }),
    teamUser(4, 'Carla Smit', { disabled: true, disabled_at: '2026-12-01T10:00:00Z' }),
  ]
  await page.route('**/api/team/roles', (route) => route.fulfill({ json: { data: staffRoles } }))
  await page.route('**/api/team/rights', (route) => route.fulfill({ json: rightsCatalogue }))
  await page.route(
    (url) => url.pathname.endsWith('/api/team/users'),
    async (route) => {
      if (route.request().method() === 'POST') {
        const input = (await route.request().postDataJSON()) as { name: string; email: string }
        const created = teamUser(users.length + 1, input.name, { email: input.email, invite_pending: true, two_factor_enabled: false })
        users.push(created)
        return route.fulfill({ status: 201, json: created })
      }
      return route.fulfill({ json: { data: users, total: users.length, page: 1, per_page: 25 } })
    },
  )
}

/** A message as /api/news returns it. */
function newsItem(index: number, title: string, extra: Record<string, unknown> = {}) {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000c${String(index).padStart(4, '0')}`,
    title,
    body: 'Vanaf maandag rijden we met de nieuwe bus.\n\nDe oude gaat naar de garage.',
    audience: 'medewerkers',
    pinned: false,
    author_name: 'Eigenaar',
    published_at: '2026-12-11T15:30:00Z',
    updated_at: '2026-12-11T15:30:00Z',
    is_new: false,
    ...extra,
  }
}

/** Nieuws; a placed message joins the top of the list, so a flow can see it. */
async function mockNews(page: Page): Promise<void> {
  const items = [
    newsItem(1, 'Kerstsluiting', { pinned: true, audience: 'iedereen', published_at: '2026-12-01T09:00:00Z' }),
    newsItem(2, 'Nieuwe bus', { is_new: true }),
  ]
  await page.route('**/api/news/seen', (route) => route.fulfill({ json: { unread: 0 } }))
  await page.route(
    (url) => url.pathname.endsWith('/api/news'),
    async (route) => {
      if (route.request().method() === 'POST') {
        const input = (await route.request().postDataJSON()) as { title: string; body: string; audience: string; pinned: boolean; mail: boolean }
        const created = newsItem(items.length + 1, input.title, { body: input.body, audience: input.audience, pinned: input.pinned })
        items.splice(1, 0, created)
        return route.fulfill({ status: 201, json: { data: created, mailed: input.mail ? 3 : null } })
      }
      return route.fulfill({ json: { data: items, unread: 1, seen_at: '2026-12-10T08:00:00Z', can_post: true } })
    },
  )
}
