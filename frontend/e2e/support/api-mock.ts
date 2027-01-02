import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import type { Page } from '@playwright/test'
import { ALL_RIGHTS } from '../../src/__tests__/all-rights'
import { mockFreight } from './freight-mock'

export const owner = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  name: 'Eigenaar',
  email: 'eigenaar@example.com',
  two_factor_enabled: true,
  role: { key: 'beheerder', name: 'Beheerder', kind: 'medewerker' },
  // The fixed role beheerder has every right, including `beheer` (ADR 0020).
  rights: [...ALL_RIGHTS],
  // The test environment has guides (Melding: TAK-0401).
  guides: [['/offertes']],
}

/** Who the mocked API thinks is visiting. */
export type Visitor = 'owner' | 'guest' | 'owner-without-2fa' | 'customer' | 'app-user'

/** A user of the mobile app (/pwa, Melding: TAK-0036): the owner, whose rights include every part of it. */
export const appUser = owner

/** A customer with an account (Mijn portaal, ADR 0083). */
export const customerUser = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000002',
  name: 'Jan Tuin',
  email: 'jan@example.com',
  two_factor_enabled: true,
  role: { key: 'klant', name: 'Klant', kind: 'klant' },
  rights: ['plannen', 'offertes.klant', 'portaal'],
}

export interface MockState {
  visitor: Visitor
}

/**
 * Default API answers for screens; tests override single routes where they need another state.
 * The returned state is mutable: a test (or a mocked login) can switch the visitor mid-flow.
 */
export async function mockApi(page: Page, visitor: Visitor = 'owner'): Promise<MockState> {
  const state: MockState = { visitor }
  await page.route('**/api/status', (route) => route.fulfill({ json: { status: 'ok' } }))
  await page.route('**/api/release', (route) => route.fulfill({ json: { version: '0.0.0-e2e' } }))
  await page.route('**/sanctum/csrf-cookie', (route) =>
    route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=e2e; Path=/; SameSite=Lax' } }),
  )
  await page.route('**/api/tasks', (route) =>
    route.fulfill({
      json: { tasks: [{ key: 'bestellingen', title: 'Webshopbestellingen verwerken', count: 2, route: '/bestellingen', items: [{ label: 'WEB-2026-0001 · Jan Jansen', meta: '12 dec 2026 · € 12,10', route: '/bestellingen/o1' }] }] },
    }),
  )
  await page.route('**/api/search**', (route) =>
    route.fulfill({
      json: { groups: [{ key: 'klanten', title: 'Klanten', items: [{ id: 'c1', title: 'Jan Jansen', subtitle: 'jan@example.com', href: '/klanten/c1' }] }] },
    }),
  )
  await page.route('**/api/me', (route) => {
    if (state.visitor === 'guest') {
      return route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } })
    }
    if (state.visitor === 'customer') return route.fulfill({ json: customerUser })
    if (state.visitor === 'app-user') return route.fulfill({ json: appUser })
    return route.fulfill({ json: { ...owner, two_factor_enabled: state.visitor === 'owner', two_factor_missing: state.visitor !== 'owner' } })
  })
  await page.route('**/api/guides', (route) =>
    route.fulfill({
      json: {
        data: [{
          melding: 'TAK-0361', title: 'Installatieposten op een offerte', what: 'De klant ziet één regel met één bedrag. Het materiaal en de uren erachter zijn alleen voor ons.',
          screens: ['/offertes'], steps: ['Open een offerte met soort Installatie en klik op "+ Post".', 'Vul de naam in en voeg materiaal toe met "+ Uit voorraad".'],
          modules: [{ label: 'Offertes', ok: true }, { label: 'Werkorders', ok: false }], rights: [{ label: 'Offertes: bewerken', ok: true }, { label: 'Nacalculatie & winst', ok: false }],
          settings: ['Uurtarief hoofdmonteur ingevuld bij Beheer > Modules > Offertes: teksten en tarieven.'],
        }],
      },
    }),
  )
  await page.route('**/api/account/profile', (route) =>
    route.fulfill({ json: { name: owner.name, email: owner.email, phone: '', start_page: '', mail_copy: false, username: owner.email, role: 'Beheerder', created_at: '2026-10-19T10:00:00+00:00', version: '1.77.7', recovery_codes_left: 10 } }),
  )
  // Inloggen met Microsoft (ADR 0186): on, with a refusal on the return page so its buttons are checked.
  await page.route('**/api/auth/microsoft', (route) => route.fulfill({ json: { enabled: true } }))
  await page.route('**/api/auth/microsoft/complete', (route) =>
    route.fulfill({ status: 409, json: { message: 'Dit Microsoft-account is nog niet gekoppeld. Log in met je wachtwoord en koppel het in Mijn profiel.', code: 'microsoft_not_linked' } }),
  )
  await page.route('**/api/account/microsoft', (route) =>
    route.fulfill({ json: { available: true, account: 'eigenaar@example.com', linked_at: '2026-12-29T10:00:00+00:00' } }),
  )
  await page.route('**/api/auth/logout', (route) => {
    state.visitor = 'guest'
    return route.fulfill({ status: 204 })
  })
  await page.route('**/api/auth/user/confirmed-password-status', (route) => route.fulfill({ json: { confirmed: true } }))
  await mockTeam(page)
  await mockArticles(page)
  await mockNews(page)
  await mockInquiries(page)
  await mockCustomers(page)
  await mockPurchasing(page)
  await mockPortal(page)
  await mockStock(page)
  await mockFreight(page)
  await mockOrderpick(page)
  await mockWebshopSettings(page)
  await page.route((url) => url.pathname.endsWith('/api/notes'), (route) =>
    route.fulfill({
      json: {
        open: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0001', kind: 'taak', body: 'Klant terugbellen over de offerte', due_on: '2026-12-18', done_at: null, has_photo: false, created_at: '2026-12-16T09:00:00+00:00' }],
        done: [],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/incoming'), (route) => route.fulfill({ json: { open: '0', orders: [] } }))
  await page.route((url) => url.pathname.endsWith('/api/push'), (route) =>
    route.fulfill({
      json: {
        on: true,
        public_key: 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4',
        quiet: true,
        devices: 0,
        topics: [
          { key: 'werkorders', label: 'Werkorders', on: true, available: true },
          { key: 'aandacht', label: 'Aandacht nodig bij inkoop', on: true, available: true },
          { key: 'meldingen', label: 'Nieuwe meldingen', on: true, available: true },
        ],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/purchasing/attention'), (route) => route.fulfill({ json: { attention: [], recent: [] } }))
  await mockSettings(page)
  await mockAiConnector(page)
  await mockInvoices(page)
  await mockQuotes(page)
  await mockVisma(page)
  await mockReturns(page)
  await mockBackups(page)
  await mockMonitoring(page)
  await page.route('**/api/admin/plan-requests?**', (route) =>
    route.fulfill({
      json: {
        data: [
          { id: 'r1', plan_id: 'p1', action: 'bijgewerkt', title: 'Tuin Jansen', customer: 'Jansen', address: 'Dorpsstraat 1, Nunspeet', user: { id: 'u1', displayName: 'Piet Planner' }, summary: { areas: 3, totalM2: 182.5, sprinklers: 12, zones: 4 }, has_snapshot: true, plan_deleted: false, created_at: '2026-12-13T09:00:00Z', updated_at: '2026-12-13T10:00:00Z' },
          { id: 'r2', plan_id: 'p2', action: 'verwijderd', title: 'Tuin Pieters', customer: 'Pieters', address: '', user: null, summary: {}, has_snapshot: false, plan_deleted: true, created_at: '2026-12-12T09:00:00Z', updated_at: '2026-12-12T09:00:00Z' },
        ],
        total: 2, page: 1, per_page: 50,
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/admin/archive'), (route) =>
    route.fulfill({ json: { kinds: [{ kind: 'plannen', label: 'Plannen', active: 12, archived: 3 }, { kind: 'offertes', label: 'Offertes', active: 8, archived: 5 }, { kind: 'werkorders', label: 'Werkorders', active: 4, archived: 9 }, { kind: 'klanten', label: 'Klanten', active: 40, archived: 2 }] } }),
  )
  await page.route('**/api/admin/archive/list?**', (route) =>
    route.fulfill({
      json: {
        data: [
          { id: 'a1', title: 'Tuin Jansen', subtitle: 'Jansen', archived_at: '2026-12-10T09:00:00Z' },
          { id: 'a2', title: 'Tuin Pieters', subtitle: 'Pieters', archived_at: '2026-12-09T09:00:00Z' },
        ],
        total: 2, page: 1, per_page: 50,
      },
    }),
  )
  await page.route('**/api/admin/logs?**', (route) =>
    route.fulfill({
      json: {
        data: [
          { id: 'l1', logged_at: '2026-12-13T10:00:00Z', level: 'error', source: 'fout', message: 'RuntimeException: Mail niet verzonden', error_id: 'a1b2c3d4', request_id: null, duration_ms: null },
          { id: 'l2', logged_at: '2026-12-13T09:00:00Z', level: 'warn', source: 'traag', message: 'GET /api/quotes duurde 2100 ms', error_id: null, request_id: null, duration_ms: 2100 },
        ],
        total: 2, page: 1, per_page: 50,
      },
    }),
  )
  await mockPlanner(page)
  await mockWorkOrders(page)
  return state
}

const staffRoles = [
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a001', key: 'beheerder', name: 'Beheerder', description: 'Alles beheren.', kind: 'medewerker', rights: [...ALL_RIGHTS], locked: true, is_default: true, users_count: 1 },
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a002', key: 'installateur', name: 'Installateur', description: null, kind: 'medewerker', rights: ['plannen.inzien', 'plannen.bewerken', 'werkorders.inzien', 'werkorders.bewerken', 'gegevens.klantcontact'], locked: false, is_default: true, users_count: 2 },
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a003', key: 'werkvoorbereider', name: 'Werkvoorbereider', description: null, kind: 'medewerker', rights: ['plannen.inzien'], locked: false, is_default: false, users_count: 0 },
  { id: '0193a1c2-7d4e-7f00-8a00-00000000a004', key: 'klant', name: 'Klant', description: null, kind: 'klant', rights: ['portaal'], locked: false, is_default: true, users_count: 0 },
]

/** The real catalogue (`GET /api/team/rights`), so the role editor is checked at its full size. */
const rightsCatalogue: unknown = JSON.parse(readFileSync(new URL('./rights-catalogue.json', import.meta.url), 'utf8'))

/** A staff account as /api/team/users returns it. */
function teamUser(index: number, name: string, extra: Record<string, unknown> = {}) {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000b${String(index).padStart(4, '0')}`,
    name,
    email: `${name.toLowerCase().replace(/[^a-z]+/g, '.')}@example.com`,
    phone: null,
    role: { key: 'installateur', name: 'Installateur' },
    rights_added: [],
    rights_removed: [],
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
    teamUser(2, 'Anna de Vries', { rights_added: ['voorraad.inzien', 'voorraad.bewerken'], rights_removed: ['plannen.bewerken'] }),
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

const NEWS_RELEASES = [{ version: '1.77.8', date: '2026-12-14', title: 'Updates in de nieuwe app', items: [{ text: 'Beheer > Systeem > Updates toont de **draaiende versie**.' }] }]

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
      return route.fulfill({ json: { data: items, releases: NEWS_RELEASES, seen_release: '1.77.7', unread: 1, seen_at: '2026-12-10T08:00:00Z', can_post: true } })
    },
  )
}

/** A customer as /api/customers returns it. */
function customer(index: number, name: string, extra: Record<string, unknown> = {}) {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000d${String(index).padStart(4, '0')}`,
    name,
    company_name: null,
    email: `klant${String(index)}@example.com`,
    phone: '0612345678',
    address: 'Voorbeeldstraat 1\n1234 AB Nunspeet',
    customer_group: 'particulier',
    kvk_number: null,
    vat_number: null,
    vat_check: null,
    business_requested: false,
    wholesale: false,
    wholesale_discount_bp: 0,
    payment_days: null,
    document_language: 'nl',
    reminders_off: false,
    auto_invoice: true,
    login: 'geen',
    archived: false,
    anonymized: false,
    archived_at: null,
    created_at: '2026-12-01T09:00:00Z',
    ...extra,
  }
}

/** A debtor as /api/debtors returns it. */
function debtor(index: number, name: string, customerId: string | null) {
  return {
    id: `0193a1c2-7d4e-7f00-8a00-0000000e${String(index).padStart(4, '0')}`,
    number: 999 + index,
    name,
    contact: null,
    address: 'Voorbeeldstraat 1\n1234 AB Nunspeet',
    email: `klant${String(index)}@example.com`,
    phone: null,
    vat_number: null,
    customer_id: customerId,
    source: 'factuur',
    source_label: 'Factuur',
    created_at: '2026-12-01T09:00:00Z',
    updated_at: '2026-12-01T09:00:00Z',
  }
}

/** Aanvragen of both sites and one aanvraag. */
async function mockInquiries(page: Page): Promise<void> {
  const statuses = { nieuw: 'Nieuw', in_behandeling: 'In behandeling', wacht_op_klant: 'Wacht op klant', afgehandeld: 'Afgehandeld' }
  const colleague = { id: '0193a1c2-7d4e-7f00-8a00-0000000f0009', name: 'Monteur Voorbeeld' }
  const first = {
    id: '0193a1c2-7d4e-7f00-8a00-0000000f0001', number: 'SH-1002', site: 'aquatechshop', site_label: 'Aquatechshop', kind: 'product', kind_label: 'Vraag over een product',
    name: 'Petra Visser', excerpt: 'Past deze sproeier ook op een leiding van 25 mm, of heb ik dan een verloopstuk nodig?', status: 'nieuw', status_label: 'Nieuw',
    assigned_to: null as string | null, assignee_name: null as string | null, customer_id: '0193a1c2-7d4e-7f00-8a00-0000000d0003', customer_name: 'Petra Visser', created_at: '2026-12-30T10:12:00Z',
  }
  const items = [
    first,
    { ...first, id: '0193a1c2-7d4e-7f00-8a00-0000000f0002', number: 'SH-1001', kind: 'bestelling', kind_label: 'Vraag over een bestelling', name: 'Jan de Boer', excerpt: 'Wanneer komt mijn bestelling?', status: 'in_behandeling', status_label: 'In behandeling', assigned_to: colleague.id, assignee_name: colleague.name, customer_id: null, customer_name: null },
  ]
  await page.route(
    (url) => url.pathname.includes('/api/admin/inquiry-tokens/'),
    (route) => route.fulfill({ json: { set: route.request().url().endsWith('shop'), set_at: route.request().url().endsWith('shop') ? '2026-12-30T10:00:00Z' : null } }),
  )
  await page.route(
    (url) => /\/api\/inquiries\/[0-9a-f-]{36}\/photo$/.test(url.pathname),
    (route) => route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="900"><rect width="1200" height="900" fill="#7a9"/></svg>' }),
  )
  await page.route(
    (url) => url.pathname.endsWith('/api/inquiries'),
    (route) => {
      // The mobile app asks for both sites at once: no `site`.
      const site = new URL(route.request().url()).searchParams.get('site')
      const found = items.filter((item) => site === null || item.site === site)
      return route.fulfill({ json: { items: found, total: found.length, kinds: { bestelling: 'Vraag over een bestelling', product: 'Vraag over een product' }, statuses } })
    },
  )
  const lesson = { id: '0193a1c2-7d4e-7f00-8a00-0000000f0201', site: 'aquatechshop', question: 'Sproeier op een leiding van 25 mm', lesson: 'Daar hoort het verloopstuk van 25 naar 20 mm bij.', uses: 3 }
  await page.route((url) => url.pathname.endsWith('/api/inquiry-lessons'), (route) => route.fulfill({ json: { items: [lesson] } }))
  await page.route(
    (url) => /\/api\/inquiries\/[0-9a-f-]{36}\/earlier$/.test(url.pathname),
    (route) =>
      route.fulfill({ json: { lessons: [lesson], inquiries: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0002', number: 'SH-1001', site: 'aquatechshop', reason: 'Zelfde klant', status_label: 'Afgehandeld', excerpt: 'Wanneer komt mijn bestelling?', created_at: '2026-12-20T10:00:00Z', lesson: null }] } }),
  )
  await page.route(
    (url) => /\/api\/inquiries\/[0-9a-f-]{36}$/.test(url.pathname),
    (route) =>
      route.fulfill({
        json: {
          inquiry: { ...first, email: 'klant3@example.com', phone: '0612345678', address: 'Dorpsstraat 1, 8071 AA Nunspeet', reference: 'WS-1234', photo: 'image/gif', message: `${first.excerpt}\n\nAlvast bedankt.`, note: 'Teruggebeld, geen gehoor.', closed_at: null, lesson: null,
            messages: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0101', direction: 'uit', status: 'mislukt', error: 'Het postvak gaf geen antwoord.', can_retry: true, automatic: false, name: colleague.name, email: '', subject: 'Re: Sproeier', body: 'Dat past met een verloopstuk.', sent_at: '2026-12-30T11:00:00Z', files: [] }],
          },
          people: [colleague],
          reply_blocked: null,
          statuses,
        },
      }),
  )
  const total = { requests: 12, visits: 1240, views: 3120 }
  const period = {
    from: '04-12-2026', until: '31-12-2026', since: '29-12-2026', now: total, before: total, bars: [1, 2, 3].map((day) => ({ from: `0${String(day)}-12`, until: `0${String(day)}-12`, requests: day, visits: day * 20 })),
    pages: [{ path: '/beregening/nunspeet', views: 80, visits: 60 }], sources: [{ label: 'Google', visits: 700, requests: 8 }], contact: { phone: 14, whatsapp: 6 }, rate: 0.0125,
    clicks: { since: '29-12-2026', now: { phone: 14, whatsapp: 6 }, before: null, bars: [{ from: '29-12', until: '29-12', phone: 14, whatsapp: 6 }] },
    cookies: { since: '29-12-2026', now: { shown: 320, agreed: 140, refused: 96 }, before: null, bars: [{ from: '29-12', until: '29-12', shown: 320, agreed: 140, refused: 96 }] },
  }
  await page.route(
    (url) => url.pathname.endsWith('/api/site-figures'),
    (route) =>
      route.fulfill({
        json: {
          here: true,
          visits: { sent_at: new Date().toISOString(), figures: { 7: period, 28: period, 91: period, 364: period } },
          search: null,
        },
      }),
  )
  await mockWebsite(page)
  await mockWebsiteFigures(page)
}

/** Websitecijfers > Google and Clarity, and the connections behind them. */
async function mockWebsiteFigures(page: Page): Promise<void> {
  const found = { clicks: 52, impressions: 2300, position: 11.4 }
  const id = '0193a1c2-7d4e-7f00-8a00-0000000f0201'
  await page.route('**/api/website/figures/google', (route) => route.fulfill({ json: {
    site: 'sc-domain:aquatechservice.nl', checked: '31-12-2026 14:10', error: null,
    pages: [
      { key: '/project/nunspeet', label: 'Project in Nunspeet', kind: 'projecten', id, index: { indexed: true, state: 'Ingediend en geïndexeerd', crawled: '20-12-2026' } },
      { key: '/beregening/waterbron-laten-maken-bergen-op-zoom', label: 'Waterbron laten maken Bergen op Zoom', kind: 'paginas', id, index: { indexed: false, state: 'Gecrawld, momenteel niet geïndexeerd', crawled: null } },
    ],
    report: {
      from: '01-12-2026', until: '28-12-2026', now: found, before: { clicks: 31, impressions: 1800, position: 14.2 }, area: 'tot 60 km van Nunspeet', outside: ['beregening maastricht'],
      queries: [{ name: 'beregening nunspeet', ...found, page: '/project/nunspeet' }, { name: 'waterbron laten maken kosten per meter', clicks: 0, impressions: 41, position: 31.2, page: null }],
      pages: [{ name: '/project/nunspeet', ...found }],
      sitemaps: [{ path: 'https://aquatechservice.nl/sitemap.xml', read: '28-12-2026', pending: false, errors: 0, warnings: 2 }],
    },
  } }))
  const clarity = { sessions: 220, scroll: 0.62, seconds: 75, dead_clicks: 14, rage_clicks: 2, quick_backs: 9, errors: 0 }
  await page.route('**/api/website/figures/clarity?*', (route) => route.fulfill({ json: {
    connected: true, error: null, url: 'https://clarity.microsoft.com/projects', since: '29-12-2026', site: { path: '*', ...clarity },
    pages: [{ path: '/beregening/waterbron-laten-maken-bergen-op-zoom', ...clarity }, { path: '', ...clarity, scroll: null, seconds: null }],
  } }))
  await page.route('**/api/website/connections', (route) => route.fulfill({ json: {
    google: { email: 'website@example.iam.gserviceaccount.com', site: '', enable_url: 'https://console.cloud.google.com/apis/library/siteverification.googleapis.com' },
    clarity: { connected: true, measures: false, sessions: null },
  } }))
  await page.route('**/api/website/searches/**', (route) => route.fulfill({ json: { searches: {
    rows: [{ name: 'beregening nunspeet', ...found, elsewhere: true, missing: ['beregening'] }], total: 1, ai: true, fields: [{ name: 'text', label: 'Tekst 1' }],
  } } }))
}

/** The content of the website: a list and one form with every kind of field. */
async function mockWebsite(page: Page): Promise<void> {
  const project = { id: '0193a1c2-7d4e-7f00-8a00-0000000f0201', name: 'Project in Nunspeet', address: '/project/nunspeet' }
  const missing = { check: 'missing-description', level: 'advice', title: 'Geen omschrijving', advice: 'Schrijf wat een bezoeker op deze pagina vindt.', source: 'https://developers.google.com/search/docs/appearance/snippet' }
  const field = (name: string, label: string, type: string, section = '') => ({ name, label, type, section, hint: null, required: name === 'title', locked: false })
  await page.route('**/storage/images/**', (route) => route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="64"><rect width="96" height="64" fill="#37bac8"/></svg>' }))
  await page.route(
    (url) => url.pathname.includes('/api/website/content/'),
    (route) => {
      const single = new URL(route.request().url()).pathname.endsWith(project.id)
      return route.fulfill({
        json: single
          ? {
              ...project, singular: 'Project', site: null, can_delete: true, builder: null, version: 'v1', photo_texts: true,
              fields: [field('title', 'Titel', 'text'), field('text', 'Tekst 1', 'html', 'Teksten'), field('image', 'Foto', 'image', 'Foto\'s'), field('description', 'Meta omschrijving', 'area', 'Zoekmachines')],
              values: { title: project.name, text: '<h2>Bron boren</h2><p>We zijn begonnen met het boren van een bron.</p>', image: null, description: 'Een project.' },
              photos: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0202', image: 'images/proef.jpg', text: '<p>De pomp</p>' }],
              seo: { tips: [{ ...missing, place: 'Meta omschrijving', detail: 'Er is geen omschrijving.' }], ai: true },
            }
          : { ready: true, singular: 'Project', site: null, columns: [{ key: 'title', label: 'Titel' }, { key: 'place', label: 'Plaats' }], rows: [{ ...project, cells: { title: project.name, place: 'Nunspeet' } }] },
      })
    },
  )
  const place = { kind: 'projecten', id: project.id, label: project.name }
  await page.route('**/api/website/photos', (route) => route.fulfill({ json: { ai: true, photos: [
    { path: 'images/1700000000_sproeier-in-de-tuin.webp', size: 412_000, original_size: null, heavy: true, pages: [{ ...place, places: ['Foto'], alt: null, no_alt: false }] },
    { path: 'images/pomp.webp', size: 88_000, original_size: 612_000, heavy: false, pages: [{ ...place, places: ['Tekst 1', 'Tekst 2'], alt: '', no_alt: true }] },
    { path: 'images/put.webp', size: 51_000, original_size: null, heavy: false, pages: [] },
  ] } }))
  await page.route('**/api/website/seo', (route) => route.fulfill({ json: {
    groups: [
      { ...missing, pages: [{ kind: 'projecten', id: project.id, label: project.name, tips: [{ place: 'Meta omschrijving', detail: 'Er is geen omschrijving.' }], can_show: null }] },
      { ...missing, check: 'no-links', title: 'Geen link naar deze pagina', source: null, pages: [{ kind: 'paginas', id: '0193a1c2-7d4e-7f00-8a00-0000000f0206', label: 'Beregening Maarsbergen', tips: [{ place: '', detail: 'Geen enkele pagina linkt hierheen.' }], can_show: true }] },
    ],
    chosen: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0207', label: 'Beregening Elburg', shown: true }],
    total: 168, without_tips: 166, sitemap: 152,
  } }))
  const part = (fields: ReturnType<typeof field>[], values: Record<string, string>) => ({ fields, values, version: 'v1' })
  await page.route('**/api/website/settings', (route) => route.fulfill({ json: {
    contact: part([field('contact_recipients', 'Ontvangers', 'area'), field('contact_send_copy', 'Bezoeker krijgt een bevestiging', 'check', 'Bevestiging')], { contact_recipients: 'info@example.com', contact_send_copy: '1' }),
    company: part([field('company_phone', 'Telefoon', 'text'), field('footer_pages', 'Links', 'links', 'Onder aan de website')], { company_phone: '0341-000000', footer_pages: 'Over ons | /over-ons\nContact | /contact' }),
    measuring: part([field('analytics_id', 'Google Analytics', 'text')], { analytics_id: 'G-ABC123' }),
    area: part([field('search_area_from', 'Woonplaats', 'text'), field('search_area_also', 'Telt ook mee', 'area', 'Uitzonderingen')], { search_area_from: 'Nunspeet', search_area_also: 'Goes' }),
    turnstile: { site_key: '0x4AAAAAAAsitekey', unproven: true, problem: null, hosts: ['aquatechservice.nl', 'www.aquatechservice.nl'] },
    can_mail: true,
  } }))
  await page.route('**/api/website/drafts?*', (route) => route.fulfill({ json: { total: 2, per_page: 100, rows: [
    { id: '0193a1c2-7d4e-7f00-8a00-0000000f0204', name: 'Beregening Putten', address: '/beregening/putten', created_at: '2026-12-10T10:00:00Z', preview: 'https://website.test/concept/1' },
    { id: '0193a1c2-7d4e-7f00-8a00-0000000f0205', name: 'Waterbron laten maken Bergen op Zoom', address: '/beregening/waterbron-laten-maken-bergen-op-zoom', created_at: '2026-12-10T10:00:00Z', preview: null },
  ] } }))
  await page.route('**/api/website/places', (route) => route.fulfill({ json: { max: 100, examples: [{ value: project.id, label: 'Beregening Nunspeet (/beregening/nunspeet)', place: 'Nunspeet' }] } }))
  await page.route('**/api/website/archive?*', (route) => route.fulfill({ json: {
    kinds: [{ value: 'dienst', label: 'Dienst' }, { value: 'review', label: 'Review' }], per_page: 50, total: 2,
    rows: [
      { id: `dienst:${project.id}`, kind: 'Dienst', name: 'Regenput', details: '/diensten/regenput', image: 'images/proef.jpg', deleted_at: '2026-12-10T10:00:00Z' },
      { id: 'review:0193a1c2-7d4e-7f00-8a00-0000000f0203', kind: 'Review', name: 'Voorbeeld', details: 'Netjes gewerkt en goed uitgelegd hoe het systeem werkt.', image: null, deleted_at: '2026-12-09T10:00:00Z' },
    ],
  } }))
}

/** Klanten, the customer card and Debiteuren. */
async function mockCustomers(page: Page): Promise<void> {
  const customers = [
    customer(1, 'Jan de Boer', { login: 'actief' }),
    customer(2, 'Tuinen van Dijk', {
      company_name: 'Tuinen van Dijk B.V.',
      customer_group: 'zakelijk',
      kvk_number: '12345678',
      vat_number: 'NL123456789B01',
      vat_check: { status: 'geldig', checked_at: '2026-12-10T10:00:00Z', name: 'TUINEN VAN DIJK B.V.' },
      wholesale: true,
      wholesale_discount_bp: 1000,
    }),
    customer(3, 'Petra Visser', { business_requested: true, login: 'uitgenodigd' }),
  ]
  const debtors = [debtor(1, 'Jan de Boer', customers[0]?.id ?? null), debtor(2, 'Tuinen van Dijk B.V.', customers[1]?.id ?? null)]
  await page.route(
    (url) => url.pathname.endsWith('/api/customers'),
    (route) => route.fulfill({ json: { data: customers, total: customers.length, page: 1, per_page: 25 } }),
  )
  await page.route(
    (url) => /\/api\/customers\/[0-9a-f-]{36}$/.test(url.pathname),
    (route) => {
      const id = new URL(route.request().url()).pathname.split('/').pop()
      const found = customers.find((row) => row.id === id)
      if (found === undefined) return route.fulfill({ status: 404, json: { message: 'Niet gevonden.' } })
      const linked = debtors.find((row) => row.customer_id === found.id)
      return route.fulfill({ json: { customer: found, debtor: linked ? { id: linked.id, number: linked.number } : null, may_manage: true } })
    },
  )
  await page.route(
    (url) => /\/api\/customers\/[0-9a-f-]{36}\/price-agreements$/.test(url.pathname),
    (route) => route.fulfill({ json: {
      price_group_id: '0193a1c2-7d4e-7f00-8a00-0000000e0102',
      groups: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0101', name: 'Basis' }, { id: '0193a1c2-7d4e-7f00-8a00-0000000e0102', name: 'Installateur M' }],
      agreements: [
        {
          id: '0193a1c2-7d4e-7f00-8a00-0000000e0201', target: 'artikel', category_id: null, article_id: '0193a1c2-7d4e-7f00-8a00-0000000e0301',
          article_code: 'WC-5915', article_name: 'Rainbird 5004+', kind: 'netto', value_bp: null, net_price_cents: 1250,
          project: 'Project Ede', valid_until: '2027-03-31', note: null, expired: false, group_bp: null, group_price_cents: 1442,
        },
      ],
    } }),
  )
  await page.route(
    (url) => url.pathname.endsWith('/api/debtors'),
    (route) => route.fulfill({ json: { data: debtors, total: debtors.length, page: 1, per_page: 25 } }),
  )
}

/** A general setting as /api/admin/settings returns it. */
function setting(type: string, value: string | number | boolean | null, extra: Record<string, unknown> = {}) {
  return { type, value, default: value, set: false, hint: null, min: null, max: null, options: [], ...extra }
}

const aiModels = [
  { value: 'claude-opus-5-6', label: 'Opus' },
  { value: 'claude-sonnet-5-6', label: 'Sonnet' },
]

/** Beheer > Instellingen, Modules, Kleuren and Documentopmaak, plus the theme stylesheet every page loads. */
async function mockSettings(page: Page): Promise<void> {
  await page.route('**/api/theme.css', (route) => route.fulfill({ contentType: 'text/css', body: '' }))
  const settings = {
    appPublicUrl: setting('url', ''),
    debugMode: setting('bool', false),
    auditRetentionDays: setting('int', 365, { min: 30, max: 3650 }),
    logRetentionDays: setting('int', 14, { min: 1, max: 90 }),
    logErrorRetentionDays: setting('int', 30, { min: 1, max: 180 }),
    ipRetentionDays: setting('int', 90, { min: 1, max: 3650 }),
    anthropicApiKey: setting('secret', null, { default: null, set: true, hint: '…abcd' }),
    aiEnabled: setting('bool', true),
    aiModel: setting('choice', 'claude-opus-5-6', { options: aiModels }),
    aiDailyLimit: setting('int', 30, { min: 0, max: 500 }),
    mailGraphTenantId: setting('text', 'voorbeeld.onmicrosoft.com'),
    mailGraphClientId: setting('text', '0193a1c2-7d4e-7f00-8a00-00000000a002'),
    mailSender: setting('text', 'info@voorbeeld.nl'),
    mailGraphSecret: setting('secret', null, { default: null, set: true, hint: null }),
    microsoftLoginTenantId: setting('text', '0193a1c2-7d4e-7f00-8a00-00000000a003'),
    microsoftLoginClientId: setting('text', '0193a1c2-7d4e-7f00-8a00-00000000a004'),
    microsoftLoginSecret: setting('secret', null, { default: null, set: true, hint: null }),
    microsoftLoginSecretUntil: setting('text', '2099-12-31'),
    microsoftLoginTrustMfa: setting('bool', false),
  }
  await page.route('**/api/admin/microsoft-login', (route) =>
    route.fulfill({ json: { configured: true, redirect_uri: 'https://hub.example.com/app/microsoft', secret_until: '2099-12-31' } }),
  )
  await page.route('**/api/admin/settings', (route) => route.fulfill({ json: { data: settings } }))
  await page.route('**/api/admin/mail', (route) => route.fulfill({ json: { source: 'settings', import: null } }))
  const modules = {
    data: [
      { key: 'offertes', label: 'Offertes', summary: 'Offertes maken en versturen.', category: 'verkoop', part_of: null, needs: null, default: true, enabled: true, on: true },
      { key: 'offerte-opvolging', label: 'Automatische opvolging', summary: '', category: null, part_of: 'offertes', needs: null, default: false, enabled: false, on: false },
      { key: 'facturen', label: 'Facturen', summary: 'Facturen en debiteuren.', category: 'verkoop', part_of: null, needs: null, default: true, enabled: false, on: false },
      { key: 'nieuws', label: 'Nieuws', summary: 'Berichten voor collega\'s.', category: 'klantcontact', part_of: null, needs: null, default: true, enabled: true, on: true },
      { key: 'visma', label: 'Visma eAccounting', summary: 'Facturen naar de boekhouding.', category: 'koppelingen', part_of: null, needs: 'facturen', default: true, enabled: true, on: false },
    ],
    categories: [
      { key: 'verkoop', label: 'Verkoop' },
      { key: 'klantcontact', label: 'Klantcontact' },
      { key: 'koppelingen', label: 'Koppelingen' },
    ],
  }
  await page.route('**/api/admin/modules', (route) => route.fulfill({ json: modules }))
  const kpiItems = [
    { key: 'openstaand', title: 'Openstaand bedrag', description: 'Totaal van alle definitieve, nog niet betaalde facturen.', enabled: true, available: true, periodic: false },
    { key: 'omzet', title: 'Gefactureerd', description: 'Omzet excl. btw van definitieve en betaalde facturen in de gekozen periode.', enabled: true, available: true, periodic: true },
    { key: 'webshop_nieuw', title: 'Te verzenden bestellingen', description: 'Webshopbestellingen met status Nieuw.', enabled: false, available: false, periodic: false },
  ]
  await page.route('**/api/admin/dashboard-kpis', (route) =>
    route.fulfill({ json: { items: kpiItems, period: 'maand', periods: { week: 'Deze week', maand: 'Deze maand', jaar: 'Dit jaar' } } }),
  )
  await page.route('**/api/kpis', (route) =>
    route.fulfill({
      json: {
        kpis: [
          { key: 'openstaand', title: 'Openstaand bedrag', value: 30250, unit: 'cents', detail: '3 open facturen (incl. btw)', route: '/facturen' },
          { key: 'omzet', title: 'Gefactureerd', value: 27500, unit: 'cents', detail: 'excl. btw, 4 documenten (deze maand)', route: '/facturen', period: 'Deze maand' },
          { key: 'offertes', title: 'Open offertes', value: 1, unit: 'count', detail: '€ 1.000,00 excl. btw wacht op antwoord', route: '/offertes' },
        ],
      },
    }),
  )
  const colors = { navy: '#172f5e', green: '#137a41', teal: '#2cb0c0' }
  await page.route('**/api/admin/theme', (route) =>
    route.fulfill({ json: { data: colors, defaults: colors, minimum_contrast: { navy: 4.5, green: 4.5, teal: 0 } } }),
  )
  const layout = {
    logoMode: 'default',
    logo: '',
    logoPosition: 'left',
    logoHeight: 40,
    headerStyle: 'band',
    headerColor: '',
    accentColor: '',
    font: 'sans',
    showCompanyInHeader: true,
    footerCompanyInfo: true,
    footerText: '',
    pageNumbers: true,
    companyName: 'Voorbeeld Handel',
    companyWebsite: '',
    companyEmail: '',
    companyPhone: '',
    companyAddress: '',
    companyIban: '',
  }
  const mailTemplate = (key: string, base: string, variant: string | null, group: string, name: string) => ({
    key, base, variant, followsHandel: variant === 'Installatie', group, name, subject: 'Offerte {nummer}', body: 'Beste {klant},\n\n{link}',
    defaultSubject: 'Offerte {nummer}', defaultBody: 'Beste {klant},\n\n{link}', custom: variant === 'Handel', required: [],
    fields: [{ name: 'klant', explanation: 'De naam van de klant, bijvoorbeeld "Jan Jansen".' }],
  })
  await page.route('**/api/admin/mail-templates', (route) => route.fulfill({ json: { data: [
    mailTemplate('quote_followup', 'quote_followup', 'Handel', 'Offertes', 'Opvolging van een offerte zonder reactie'),
    mailTemplate('quote_followup_installatie', 'quote_followup', 'Installatie', 'Offertes', 'Opvolging van een offerte zonder reactie'),
    mailTemplate('stock_alert', 'stock_alert', null, 'Webshop: overig', 'Artikel weer op voorraad'),
  ] } }))
  await page.route(/\/api\/admin\/document-layout\?/, (route) => route.fulfill({ json: { data: layout, defaults: layout } }))
  const mailLayout = {
    logoMode: 'document', logo: '', logoPosition: 'left', logoHeight: 40, headerStyle: 'band', headerColor: '', buttonColor: '', accentColor: '',
    showCompanyInFooter: true, footerText: '',
  }
  await page.route('**/api/admin/mail-layout', (route) =>
    route.fulfill({ json: { data: mailLayout, defaults: mailLayout, effective: { headerColor: '#172f5e', buttonColor: '#19924f', accentColor: '#2cb0c0', hasLogo: true } } }),
  )
}

/** AI-koppeling: a pending consent request and one connected app. */
async function mockAiConnector(page: Page): Promise<void> {
  const scopes = [
    { key: 'klanten.lezen', label: 'Klanten zoeken (naam, adres, e-mail, telefoon)' },
    { key: 'offertes.concept', label: 'Concept-offertes aanmaken (nooit versturen, wijzigen of verwijderen)' },
  ]
  await page.route('**/api/ai-connector/requests/*', (route) =>
    route.fulfill({ json: { data: { app: 'Claude', host: 'claude.ai', account: owner.name, scopes } } }),
  )
  await page.route(
    (url) => url.pathname.endsWith('/api/ai-connector/connections'),
    (route) =>
      route.fulfill({
        json: {
          data: [
            {
              id: '0193a1c2-7d4e-7f00-8a00-00000000c001',
              app: 'Claude',
              host: 'claude.ai',
              scopes,
              created_at: '2026-12-01T09:00:00Z',
              last_used_at: '2026-12-11T15:30:00Z',
              valid_until: '2027-06-09T15:30:00Z',
            },
          ],
          available: true,
          url: 'https://aquatech.example/app/mcp',
          can_manage_all: true,
        },
      }),
  )
}

const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const subCategoryId = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const brandId = '0193a1c2-7d4e-7f00-8a00-0000000e0003'
const kindId = '0193a1c2-7d4e-7f00-8a00-0000000e0004'
const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000e0005'
export const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'

const catalogue = {
  categories: [
    { id: categoryId, parent_id: null, level: 1, name: 'Beregening', sort: 1, price_factor: null, archived: false, article_count: 1 },
    { id: subCategoryId, parent_id: categoryId, level: 2, name: 'Koppelingen', sort: 1, price_factor: '1.9000', archived: false, article_count: 1 },
  ],
  brands: [{ id: brandId, code: 'UD', name: 'Merk UD', sort: 0, archived: false, in_use: true }],
  kinds: [{ id: kindId, brand_id: brandId, code: 'KBI', name: 'Koppeling binnendraad', sort: 0, archived: false, in_use: true }],
  units: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0007', name: 'st' }, { id: '0193a1c2-7d4e-7f00-8a00-0000000e0008', name: 'm' }],
  suppliers: [{ id: supplierId, name: 'Groothandel Noord', archived: false }],
  vat_rates: [21, 9, 0],
  kpis: { articles: 1, article_groups: 0, without_category: 0, following_factor: 1, archived: 0 },
  price_settings: { default_factor: '1.8000', rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

const articleSummary = {
  id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', ean: '8712345678906', category_id: subCategoryId,
  sub_group_id: kindId, is_group: false, group_id: null, sub_items_count: 0, cost_price_cents: 120, sale_price_cents: 228, price_mode: 'factor', archived: false,
  promo: { lowered: true, status: 'actief' },
}

export const article = {
  ...articleSummary,
  description: 'Messing koppeling.', notes: null, main_group_id: brandId, options: null, sub_values: {}, vat_rate: 21, revenue_group: 'producten',
  business_price_cents: null, price_factor: null, weight_grams: 80, unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: null,
  price: { factor: '1.9000', source: 'categorie', factor_price_cents: 228, margin_pct: 47.4, margin_cents: 108, cost_cents: 120, transport_source: 'geschat', transport_at: '2026-12-10T09:30:00+01:00', proposal: { proposed_cents: 228, current_cents: 250 } },
  group: null,
  aliases: [{ alias: 'OUD-123', kind: 'oud' }],
  suppliers: [{ supplier_id: supplierId, supplier_name: 'Groothandel Noord', supplier_sku: 'GN-4711', cost_price_cents: 120, order_qty: 10, lead_days: 3, lead_days_min: 3, preferred: true, supplier_product_name: '', supplier_note: '', packs: [] }],
  packagings: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0009', code: 'DS', name: 'Doos', parent_code: null, parent_qty: null, factor: 25, sale_price_cents: null, business_price_cents: null, ean: null, audience: 'iedereen', active: true, location: '', stock: 0, cost_price_cents: 3000 }],
  stock_split: [],
  stock_loose: null,
  sub_items: [],
}

const supplier = { id: supplierId, name: 'Groothandel Noord', code: 'GN', contact_name: 'Piet Bakker', email: 'inkoop@example.com', phone: '0381234567', city: 'Zwolle', archived: false }

/** Artikelen, Leveranciers, Indeling and Prijsfactor. */
async function mockArticles(page: Page): Promise<void> {
  // The stock line of the article screen: figures, FIFO layers, reservations and movements.
  await page.route((url) => url.pathname.endsWith(`/api/stock/articles/${articleId}`), (route) =>
    route.fulfill({
      json: {
        article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', archived: false, stock_managed: true, location: 'A-01',
        on_hand: '12', reserved: '2', available: '10', min_qty: '15', reorder_qty: null, below_minimum: true, shortage: false, value_cents: 1440, value_complete: true,
        layers: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0a01', received_at: '2026-12-10T09:30:00+01:00', quantity: '12', remaining: '12', unit_cost_cents: 120, source: 'handmatig' }],
        movements: [{
          id: '0193a1c2-7d4e-7f00-8a00-0000000e0a02', article_id: articleId, code: null, name: null, unit: null, kind: 'ontvangst', quantity: '12', balance: '12',
          source: 'handmatig', note: 'Pakbon 1', user_name: 'Daan Beheer', created_at: '2026-12-10T09:30:00+01:00',
        }],
        reservations: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0a03', article_id: articleId, code: null, name: null, unit: null, owner: 'WO-2026-0001', owner_id: null, quantity: '2', updated_at: null }],
      },
    }),
  )
  await page.route('**/api/articles/catalogue', (route) => route.fulfill({ json: catalogue }))
  await page.route('**/api/articles/export/choices', (route) => route.fulfill({ json: { brands: ['Unidelta'] } }))
  await page.route('**/api/articles/price-proposals', (route) =>
    route.fulfill({
      json: {
        data: [{ id: articleId, code: 'ATN.PF230V13A', name: 'Pompfilter 230 V met een lange omschrijving', cost_cents: 2135, current_cents: 8292, proposed_cents: 8540, difference_pct: 3 }],
        truncated: false,
      },
    }),
  )
  await page.route('**/api/articles/price-settings', (route) =>
    route.fulfill({
      json: {
        ...catalogue.price_settings,
        rounding_modes: [{ value: 'cent', label: 'Op de cent' }, { value: 'x.95', label: 'Op ,95' }],
        rounding_directions: [{ value: 'dichtstbij', label: 'Dichtstbij' }, { value: 'omhoog', label: 'Omhoog' }],
        categories: [{ id: subCategoryId, factor: '1.9000' }],
        suppliers: [],
        factor_articles: 1,
        repriced: null,
      },
    }),
  )
  await page.route('**/api/articles/label-templates', (route) =>
    route.fulfill({
      json: {
        templates: [
          { key: 'zebra-57x32', name: 'Zebra 57 × 32 mm', width_mm: 57, height_mm: 32, barcode: 'auto', show_name: true, show_code: true, show_price: true, price: 'incl' },
          { key: 'zebra-102x51', name: 'Zebra 102 × 51 mm', width_mm: 102, height_mm: 51, barcode: 'ean', show_name: true, show_code: false, show_price: false, price: 'excl' },
        ],
        default_key: 'zebra-57x32',
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/articles/${articleId}/media`), (route) =>
    route.fulfill({ json: { images: [], group_documents: [], inherited: null, documents: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0099', name: 'handleiding', size_bytes: 250000, public: true, publish_pending: false, public_problem: '' }] } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/articles/${articleId}/related`), (route) =>
    route.fulfill({ json: { related: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0098', code: 'KBI.25.12', name: 'Koppeling 25 mm', archived: false }], max: 8 } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/webshop/articles/${articleId}/terms`), (route) =>
    route.fulfill({
      json: { article_id: articleId, published: true, promo: { kind: 'pct', value: -2000, from: null, until: '2026-07-31', status: 'actief' }, pack_size: 1, min_qty: 1, price_tiers: [] },
    }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/articles/${articleId}`), (route) => route.fulfill({ json: article }))
  await page.route((url) => url.pathname.endsWith('/api/articles'), (route) => route.fulfill({ json: { data: [articleSummary], total: 1, page: 1, per_page: 50 } }))
  await page.route((url) => url.pathname.endsWith('/api/suppliers'), (route) => route.fulfill({ json: { data: [supplier], total: 1, page: 1, per_page: 25 } }))
}

const purchaseOrderId = '0193a1c2-7d4e-7f00-8a00-0000000f0001'

const purchaseOrderSummary = {
  id: purchaseOrderId, number: 'IO2026-0001', status: 'deels_ontvangen', origin: 'handmatig', supplier: { id: supplierId, name: 'Groothandel Noord' },
  expected_on: '2026-12-20', supplier_reference: 'GN-77', created_at: '2026-12-10T09:00:00+00:00', ordered_at: '2026-12-10T10:00:00+00:00', closed_at: null,
  line_count: 1, total_cents: 1200, open_quantity: '6',
}

const purchaseOrder = {
  ...purchaseOrderSummary,
  notes: 'Graag op een pallet.',
  lines: [
    {
      id: '0193a1c2-7d4e-7f00-8a00-0000000f0002', article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', supplier_sku: 'GN-4711',
      quantity: '10', received_quantity: '4', open_quantity: '6', unit_cost_cents: 120, amount_cents: 1200,
      backup: { preferred_supplier_name: 'Hunter', extra_per_unit_cents: 15, extra_cents: 150 },
      pack: null,
    },
    {
      id: '0193a1c2-7d4e-7f00-8a00-0000000f0003', article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', supplier_sku: 'GN-4711-40',
      quantity: '40', received_quantity: '0', open_quantity: '40', unit_cost_cents: 90, amount_cents: 3600,
      backup: null, pack: { name: 'doos', qty: 40, count: '1' },
    },
  ],
}

const shipmentId = '0193a1c2-7d4e-7f00-8a00-0000000f0021'
const shipmentSummary = {
  id: shipmentId, number: 'ZD2026-0001', status: 'onderweg', transport_type: 'container_40ft',
  container_number: 'MSKU1234567', bill_of_lading: 'BL-778', shipping_line: 'Maersk', vessel: 'Maersk Elba', vessel_imo: '9778',
  load_port: 'Shanghai', discharge_port: 'Rotterdam', tracking_url: 'https://example.com/track', product_type: 'Pvc-leidingwerk',
  expected_weight_kg: 18000, production_start_on: '2026-11-01', production_days: 30, ready_on_manual: null, departure_on_manual: null,
  transit_days: 35, eta_on_manual: null, arrival_on_actual: null, handling_days: 3, free_time_days: 7, notes: '',
  schedule: { ready_on: '2026-12-01', departure_on: '2026-12-01', arrival_on: '2027-01-05', arrival_actual: false, delivery_on: '2027-01-08', pickup_deadline_on: '2027-01-12', days_until_pickup_deadline: 20 },
}

/** Inkooporders, one order and the Bestelvoorstel. */
async function mockPurchasing(page: Page): Promise<void> {
  await page.route((url) => url.pathname.endsWith('/api/purchasing/orders'), (route) =>
    route.fulfill({ json: { data: [purchaseOrderSummary, { ...purchaseOrderSummary, id: '0193a1c2-7d4e-7f00-8a00-0000000f0009', number: 'IO2026-0002', status: 'concept', origin: 'voorstel', total_cents: null }], total: 2, page: 1, per_page: 25 } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/purchasing/orders/${purchaseOrderId}`), (route) => route.fulfill({ json: purchaseOrder }))
  // Shipments of purchase orders (Melding: TAK-0033).
  await page.route((url) => url.pathname.endsWith('/api/purchasing/shipments'), (route) => route.fulfill({ json: { shipments: [shipmentSummary] } }))
  await page.route((url) => url.pathname.endsWith(`/api/purchasing/shipments/${shipmentId}`), (route) =>
    route.fulfill({ json: { ...shipmentSummary, orders: [{ id: purchaseOrderId, number: 'IO2026-0001', status: 'besteld', supplier_id: '0193a1c2-7d4e-7f00-8a00-0000000f0030', supplier_name: 'Groothandel Noord', expected_on: '2027-01-20' }] } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/purchasing/orders/${purchaseOrderId}/shipments`), (route) =>
    route.fulfill({ json: { shipments: [shipmentSummary], expected_delivery_on: '2027-01-20' } }),
  )
  // Supplier orders on the webshop order screen (Melding: TAK-0022).
  await page.route((url) => url.pathname.endsWith('/api/purchasing/customer-orders'), (route) =>
    route.fulfill({
      json: {
        items: [{
          ...purchaseOrder, status: 'concept', origin: 'klantorder', web_order_number: 'W2026-0001', web_order_id: '0193a1c2-7d4e-7f00-8a00-000000150001',
          delivery: { kind: 'klant', address: null, lines: ['Klant', 'Dorpsstraat 1', '8071 AA Nunspeet'] }, mail_sent_at: null, mail_sent_to: '',
        }],
      },
    }),
  )
  await page.route('**/api/purchasing/proposals/refresh', (route) => route.fulfill({ json: { created: 0, updated: 1, removed: 0, skipped: 0, dismissed_skipped: 0 } }))
  await page.route('**/api/purchasing/proposals', (route) =>
    route.fulfill({
      json: {
        orders: [{ ...purchaseOrder, status: 'concept', origin: 'voorstel' }],
        dismissed: [{ article_id: '0193a1c2-7d4e-7f00-8a00-0000000f0005', code: 'UD.KBI.25.34', name: 'Koppeling binnendraad 25 mm × ¾"', dismissed_at: '2026-12-01T08:00:00+00:00' }],
      },
    }),
  )
  await page.route('**/api/purchasing/proposal', (route) =>
    route.fulfill({
      json: {
        items: [
          { article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', available: '1', min_qty: '5', target: '10', incoming: '0', order_quantity: '9', unit_cost_cents: 120, amount_cents: 1080, supplier: { id: supplierId, name: 'Groothandel Noord' }, supplier_sku: 'GN-4711' },
          { article_id: '0193a1c2-7d4e-7f00-8a00-0000000f0006', code: 'KBI.32.1', name: 'Koppeling binnendraad 32 mm × 1"', unit: 'st', available: '0', min_qty: '2', target: '4', incoming: '0', order_quantity: '4', unit_cost_cents: null, amount_cents: null, supplier: null, supplier_sku: null },
        ],
        total_cents: 1080,
      },
    }),
  )
}

export const countId = '0193a1c2-7d4e-7f00-8a00-0000000f0001'

const stockLine = {
  article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', archived: false, stock_managed: true, location: 'A-01',
  on_hand: '12', reserved: '2', available: '10', min_qty: '15', reorder_qty: null, below_minimum: true, shortage: false, value_cents: 1440, value_complete: true,
}

const movement = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000f0002', article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', kind: 'ontvangst',
  quantity: '12', balance: '12', source: 'handmatig', note: null, user_name: 'Daan Beheer', created_at: '2026-12-10T09:30:00+01:00', files: 2,
}

const stockFile = {
  id: '0193a1c2-7d4e-7f00-8a00-000000130001', block: 'inkoop', kind: 'pakbon', name: 'Pakbon 2026-4411 levering koppelingen.pdf', size: 84213, created_at: '2026-12-10T09:31:00+01:00', by: 'Daan Beheer', freight_invoice: null,
}

const count = {
  id: countId, number: 'VT2026-01', kind: 'tussentijds', status: 'tellen', reference_date: '2026-12-12', frozen_at: '2026-12-12T08:00:00+01:00', locations: [],
  threshold_cents: 5000, threshold_pct: 10, note: '', created_by: 'Daan Beheer', closed_at: null, closed_by: '',
}

const countLine = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000f0003', article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', location: 'A-01',
  expected_qty: '12', unit_cost_cents: 120, cost_source: 'fifo', counted_qty: '11', counted_at: '2026-12-12T09:00:00+01:00', counted_by: 'Daan Beheer', status: 'geteld',
  resolution: null, expected_at_count: '12', moved_since: '0', off_shelf_qty: '0', off_shelf: [], difference: '-1', difference_cents: -120, value_before_cents: 1440, value_counted_cents: 1320, recount_needed: false,
}

/** Voorraad, Mutaties, Gereserveerd and Telling. */
async function mockStock(page: Page): Promise<void> {
  await page.route((url) => url.pathname.endsWith('/api/stock'), (route) =>
    route.fulfill({ json: { data: [stockLine], total: 1, page: 1, per_page: 50, kpis: { in_stock: 1, below_minimum: 1, shortage: 0, value_cents: 1440, unknown_quantity: '0', unknown_articles: 0 } } }),
  )
  await page.route((url) => url.pathname.includes('/api/stock/files/'), (route) =>
    route.fulfill({ json: { data: [stockFile, { ...stockFile, id: '0193a1c2-7d4e-7f00-8a00-000000130002', block: 'vracht', kind: 'vrachtfactuur', name: 'VF-2026-118.pdf', freight_invoice: 'VF-2026-118' }] } }))
  await page.route((url) => url.pathname.endsWith('/api/stock/movements'), (route) => route.fulfill({ json: { data: [movement], total: 1, page: 1, per_page: 50 } }))
  await page.route((url) => url.pathname.endsWith('/api/stock/reservations'), (route) =>
    route.fulfill({ json: { data: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0004', article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', owner: 'werkorder', owner_id: '0193a1c2-7d4e-7f00-8a00-0000000f0005', quantity: '2', updated_at: '2026-12-11T10:00:00+01:00' }], total: 1, page: 1, per_page: 50 } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/stock-counts'), (route) => route.fulfill({ json: { data: [{ ...count, totals: null }], total: 1, page: 1, per_page: 25 } }))
  await page.route((url) => url.pathname.endsWith(`/api/stock-counts/${countId}`), (route) =>
    route.fulfill({ json: { ...count, totals: { lines: 1, counted: 1, open: 0, recount: 0, with_difference: 1, recount_needed: 0, value_before_cents: 1440, value_counted_cents: 1320, difference_cents: -120, no_cost_lines: 0 }, write_off: { lines: 0, no_cost_lines: 0, value_cents: 0, largest: [] }, summary: [], location_list: [{ location: 'A-01', lines: 1, open: 0 }] } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/stock-counts/${countId}/lines`), (route) => route.fulfill({ json: { data: [countLine], total: 1, page: 1, per_page: 100 } }))
}

const pickOrderId = '0193a1c2-7d4e-7f00-8a00-000000100001'

export const pickOrder = {
  id: pickOrderId, number: 'W2026-0007', created_at: '2026-12-12T08:30:00+01:00', shipping_method: 'dpd', pickup: false, pickable: true, allow_partial: true, shipment_count: 0,
  lines: [{
    id: '0193a1c2-7d4e-7f00-8a00-000000100002', code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', location: 'A-01',
    ordered: 3, shipped: 0, remaining: 3, ready: 3, packaging: null, scan_codes: ['8712345678906', 'UD.KBI.20.12'],
  }],
  shipments: [],
  label: { needed: true, available: true },
}

const receiptId = '0193a1c2-7d4e-7f00-8a00-000000100010'
const receiptSummary = {
  id: receiptId, number: 'IO2026-0012', supplier_name: 'Bosta', supplier_reference: 'LB-7781', expected_on: '2026-12-15', ordered_at: '2026-12-10T09:00:00+01:00',
  line_count: 2, open_quantity: '14', partial: true,
}
const receiptOrder = {
  ...receiptSummary,
  lines: [
    { id: '0193a1c2-7d4e-7f00-8a00-000000100011', code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', supplier_sku: 'KB-2012', location: 'A-01', ordered: '10', received: '2', open: '8', scan_codes: ['8712345678906', 'UD.KBI.20.12', 'KB-2012'] },
    { id: '0193a1c2-7d4e-7f00-8a00-000000100012', code: 'SL.16', name: 'Slang 16 mm', unit: 'm', supplier_sku: '', location: '', ordered: '6', received: '0', open: '6', scan_codes: [] },
  ],
}

/** Orderpick (list and one order), goods receipt and the DPD connection in Beheer > Koppelingen. */
async function mockOrderpick(page: Page): Promise<void> {
  await page.route((url) => url.pathname.endsWith('/api/stock-counts/open'), (route) =>
    route.fulfill({ json: { data: { id: countId, number: 'T2026-0003', kind: 'tussentijds', reference_date: '2026-12-13', locations: [{ location: 'A-01', lines: 2, open: 1, recount: 0 }, { location: '', lines: 1, open: 1, recount: 1 }] } } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/stock-counts/${countId}/blind-lines`), (route) =>
    route.fulfill({
      json: {
        data: [
          { id: '0193a1c2-7d4e-7f00-8a00-000000100021', code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', ean: '8712345678906', location: 'A-01', status: 'geteld', counted_qty: '12', packagings: [] },
          { id: '0193a1c2-7d4e-7f00-8a00-000000100022', code: 'SL.16', name: 'Slang 16 mm', unit: 'm', ean: '', location: 'A-01', status: 'open', counted_qty: null, packagings: [{ name: 'Rol', factor: 50 }] },
        ],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/orderpick/receipts'), (route) => route.fulfill({ json: { data: [receiptSummary] } }))
  await page.route((url) => url.pathname.endsWith(`/api/orderpick/receipts/${receiptId}`), (route) => route.fulfill({ json: { order: receiptOrder } }))
  await page.route((url) => url.pathname.endsWith('/api/orderpick/orders'), (route) =>
    route.fulfill({ json: { data: [{ id: pickOrderId, number: 'W2026-0007', created_at: '2026-12-12T08:30:00+01:00', shipping_method: 'dpd', pickup: false, line_count: 1, pieces: 3, ready_pieces: 3, waiting_for_stock: false, had_shipments: false }], truncated: false } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/orderpick/orders/${pickOrderId}`), (route) => route.fulfill({ json: { order: pickOrder } }))
  await page.route((url) => url.pathname.endsWith('/api/admin/dpd'), (route) =>
    route.fulfill({ json: { dpd: { enabled: true, test: true, delis_id: 'DELIS01', depot: '0522', sender: { name: 'AquaTech Service', street: 'Industrieweg 1', postcode: '8071AA', city: 'Nunspeet', phone: '0341 000000', email: 'info@example.com' }, password_set: true, missing: [], ready: true } } }),
  )
}

/** Beheer > Systeem > Back-ups and Beheer > Koppelingen > Google Drive (ADR 0114, 0115). */
async function mockBackups(page: Page): Promise<void> {
  const dump = { name: 'aquatech-20261212-030000.dump.enc', schema: 'aquatech', made_at: '2026-12-12T02:00:00Z', size: 2_500_000, hmac: true }
  const run = {
    state: 'geslaagd', trigger: 'schema', started_at: '2026-12-06T03:30:00Z', finished_at: '2026-12-06T03:31:00Z',
    files: [{ name: dump.name, size: dump.size, drive_size: dump.size, local: true, match: true, message: 'Gelijk.' }],
    message: 'De kopie op Drive is gelijk aan de server.',
  }
  const check = { enabled: true, day: 0, time: '04:30', next_at: '2026-12-13T03:30:00Z', runs: [run] }
  await page.route((url) => url.pathname.endsWith('/api/admin/backups'), (route) =>
    route.fulfill({
      json: {
        server: { configured: true, readable: true, latest_name: dump.name, latest_at: dump.made_at, age_hours: 3, stale: false, stale_hours: 36, last_success_at: dump.made_at, items: [dump] },
        drive: { connected: true, enabled: true, needs_reconnect: false, last_ok_at: '2026-12-12T03:00:00Z', last_fail_at: '', failing: false },
        check,
        restore_test: {
          state: 'geslaagd', trigger: 'gepland', kind: 'keten', total_seconds: 28, started_at: '2026-12-21T06:51:00Z', finished_at: '2026-12-21T06:51:28Z',
          backup_name: '20261220-020200/20261221-020203-incrementeel', backup_at: '2026-12-21T01:02:00Z',
          message: 'Het hele systeem kwam uit back-up 20261220-020200/20261221-020203-incrementeel op in 28 seconden (van leeg tot live, inclusief database terugzetten).',
          checks: ['Database teruggezet zonder fouten', 'Gezondheidscontrole /up via nginx, PHP en database', 'Inlogpagina van de app', 'Winkelpagina via Vue SSR', 'Alle migraties gedraaid', 'Alle productietabellen staan in de back-up', 'Migratiestand gelijk aan productie', 'Rijtellingen binnen de marge van productie', 'Gebruikers aanwezig'].map((name) => ({ name, ok: true })),
          tables: { backup: 80, production: 80 }, migrations: { backup: 300, production: 300 },
        },
        disk: {
          checked_at: '2026-12-21T06:15:00Z', free_pct: 70, total_mb: 122_756, used_mb: 35_100, images: 26,
          parts: [{ name: 'Docker (images, containers, volumes)', mb: 23_500 }, { name: 'Nieuwe stack (back-upspiegel, status)', mb: 2_100 }, { name: 'Oude app: back-ups', mb: 1_500 }, { name: 'Logs (/var/log)', mb: 248 }],
        },
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/admin/backups/pull-token'), (route) =>
    route.fulfill({ json: { set: false, set_at: null } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/admin/backups/drive'), (route) =>
    route.fulfill({
      json: {
        drive: {
          configured: true, connected: true, enabled: true, client_id: 'app.apps.googleusercontent.com', secret_set: true, redirect_uri: '',
          default_redirect: 'https://example.com/app/beheer/koppelingen/google-drive/terug',
          effective_redirect: 'https://example.com/app/beheer/koppelingen/google-drive/terug',
          folder_name: 'Back-ups AquaTech', keep_days: 30, scope: 'https://www.googleapis.com/auth/drive.file',
          state: {
            account: 'beheer@example.com', folder_name: 'Back-ups AquaTech', connected_at: '2026-12-01T10:00:00Z', connected_by: 'Beheerder',
            last_ok_at: '2026-12-12T03:00:00Z', last_fail_at: '', needs_reconnect: false, redirect_changed: false,
            uploaded: [{ name: dump.name, size: dump.size, at: '2026-12-12T03:00:00Z' }],
            events: [{ at: '2026-12-12T03:00:00Z', ok: true, kind: 'upload', message: '1 back-up geüpload.', source: 'automatisch' }],
          },
        },
      },
    }),
  )
}

/** Beheer > Systeem > Bewaking (ADR 0116): one open error, a few checks and a resolved incident in the history. */
async function mockMonitoring(page: Page): Promise<void> {
  const open = {
    id: '0193a1c2-7d4e-7f00-8a00-00000000b001', key: 'wachtrij', severity: 'fout', state: 'open', title: 'Wachtrij (achtergrondtaken)',
    message: 'Er wacht al 30 minuten een taak in de wachtrij (drempel 15 minuten): de verwerker van de wachtrij draait mogelijk niet.',
    first_at: '2026-12-12T09:30:00Z', last_at: '2026-12-12T10:00:00Z', resolved_at: '', occurrences: 7, notified_at: '2026-12-12T09:30:00Z', notify_error: '',
  }
  const resolved = { ...open, id: '0193a1c2-7d4e-7f00-8a00-00000000b002', key: 'mail', severity: 'waarschuwing', state: 'opgelost', title: 'Mail (Microsoft Graph)', message: 'Er is geen mail ingesteld.', resolved_at: '2026-12-11T08:00:00Z', occurrences: 2 }
  const check = (key: string, title: string, status: string, severity = '', message = '') => ({ key, title, status, severity, message, last_run_at: '2026-12-12T10:00:00Z', muted: false, interval_minutes: 5 })
  await page.route((url) => url.pathname.endsWith('/api/admin/health-token'), (route) =>
    route.fulfill({ json: { set: true, set_at: '2026-12-20T10:00:00Z' } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/admin/monitoring'), (route) =>
    route.fulfill({
      json: {
        config: {
          enabled: true, recipients: ['beheer@example.com'], webhook_url: '', heartbeat_url: 'https://hc-ping.com/1234-abcd', notify_recovery: true, reminder_hours: 24, muted: [],
          thresholds: { backup_max_hours: 36, disk_min_free_pct: 10, disk_min_free_mb: 1024, errors_per_hour: 20, db_slow_ms: 2000, queue_max_minutes: 15 },
        },
        mail_configured: true, webhook_hosts: ['hooks.slack.com'], heartbeat_hosts: ['hc-ping.com'], last_round_at: '2026-12-12T10:00:00Z', round_stale: false,
        heartbeat: { ok: true, failed: true, message: 'Verstuurd.', at: '2026-12-12T10:00:00Z' },
        open: { fout: 1, waarschuwing: 0 },
        checks: [check('database', 'Database bereikbaar', 'ok'), check('wachtrij', 'Wachtrij (achtergrondtaken)', 'open', 'fout', open.message), check('mollie', 'Online betalen (Mollie)', 'overgeslagen')],
        open_incidents: [open],
        history: { incidents: [open, resolved], next: null },
      },
    }),
  )
}

/** Beheer > Webshop (levermethodes, verzenden, zoekmachines) and Beheer > Captcha en spam. */
async function mockWebshopSettings(page: Page): Promise<void> {
  const carrier = (enabled: boolean, label: string) => ({ enabled, label, lead_days: { min: 1, max: 2 }, zones: [{ country: 'NL', name: 'Nederland', free_from_cents: 15000, tiers: [{ up_to_grams: 2000, price_cents: 695 }], qty_tiers: [] }] })
  await page.route((url) => url.pathname.endsWith('/api/webshop/shipping'), (route) =>
    route.fulfill({ json: { shipping: { pickup: { enabled: true, label: 'Afhalen in Nunspeet', note: '', lead_days: { min: 0, max: 0 } }, default_weight_grams: 1000, lead_help: 'Dit is de verwachte levertijd in werkdagen onder normale omstandigheden.', carriers: { dpd: carrier(true, 'Bezorging door DPD'), pallet: carrier(false, 'Bezorging per pallet'), eigen: carrier(false, 'Eigen transport') } } } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/webshop/payment'), (route) => route.fulfill({ json: { payment: { online: true, hold_hours: 24, payment_reminder: true, account_hold_days: 14 } } }))
  await page.route((url) => url.pathname.endsWith('/api/webshop/return-settings'), (route) => route.fulfill({ json: { returns: { cooling_off_days: 14, receipt_days: 5 } } }))
  await page.route((url) => /\/api\/customers\/[^/]+\/on-account$/.test(url.pathname), (route) => route.fulfill({ json: { on_account: { allowed: true, limit_cents: 250000, open_cents: 84500, overdue: true } } }))
  await page.route((url) => url.pathname.endsWith('/api/webshop/content'), (route) => route.fulfill({ json: webshopContentView() }))
  await page.route((url) => /\/api\/webshop\/content\/(home|pages\/[a-z0-9-]+)$/.test(url.pathname), (route) => route.fulfill({ json: webshopContentView() }))
  await page.route((url) => url.pathname.endsWith('/api/webshop/content/products'), (route) => route.fulfill({ json: { products: [{ code: 'DS.0', name: 'Druppelslang 16 mm', image: '', price_cents: 1045 }] } }))
  await page.route((url) => url.pathname.endsWith('/api/webshop/content/preview'), (route) => route.fulfill({ json: webshopPreview(route.request().postDataJSON() as Record<string, unknown>) }))
  await page.route((url) => /^\/assets\/[\w.-]+$/.test(url.pathname) || /\/api\/webshop\/content\/images\/[0-9a-f-]{36}$/.test(url.pathname), (route) =>
    route.fulfill({ body: tinyPng, contentType: 'image/png' }),
  )
  // The stylesheets of the shop, for the page in the live editor.
  await page.route((url) => /^\/assets\/[\w.-]+\.css$/.test(url.pathname), (route) => route.fulfill({ path: fileURLToPath(new URL(`../../shop-assets/${new URL(route.request().url()).pathname.slice(8)}`, import.meta.url)), contentType: 'text/css' }))
  await page.route((url) => url.pathname.endsWith('/api/webshop/seo'), (route) => route.fulfill({ json: { seo: { indexing: false } } }))
  await page.route((url) => url.pathname.endsWith('/api/webshop/delivery-rules'), (route) =>
    route.fulfill({ json: { categories: [{ category_id: categoryId, rules: [{ method: 'dpd', min_qty: 1, max_qty: 99 }, { method: 'pallet', min_qty: 100, max_qty: null }] }] } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/price-agreements'), (route) =>
    route.fulfill({ json: {
      groups: [
        { id: '0193a1c2-7d4e-7f00-8a00-0000000e0101', name: 'Basis', sort: 0, customer_count: 14 },
        { id: '0193a1c2-7d4e-7f00-8a00-0000000e0102', name: 'Installateur M', sort: 1, customer_count: 9 },
        { id: '0193a1c2-7d4e-7f00-8a00-0000000e0103', name: 'Installatieservice', sort: 2, customer_count: 2 },
      ],
      rules: [
        { price_group_id: '0193a1c2-7d4e-7f00-8a00-0000000e0101', category_id: categoryId, adjustment_bp: -500 },
        { price_group_id: '0193a1c2-7d4e-7f00-8a00-0000000e0102', category_id: categoryId, adjustment_bp: -1500 },
        { price_group_id: '0193a1c2-7d4e-7f00-8a00-0000000e0103', category_id: categoryId, adjustment_bp: 1000 },
      ],
    } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/price-agreements/sign-ups'), (route) =>
    route.fulfill({ json: {
      groups: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0101', name: 'Basis' }, { id: '0193a1c2-7d4e-7f00-8a00-0000000e0102', name: 'Installateur M' }],
      data: [
        { id: '0193a1c2-7d4e-7f00-8a00-0000000e0201', name: 'Piet Groen', company_name: 'Groen Installatie B.V.', email: 'info@groen.example', kvk_number: '12345678',
          vat_number: 'NL001234567B01', vat_status: 'geldig', requested_at: '2026-12-13T09:00:00Z', customer_group: 'zakelijk', price_group_id: '0193a1c2-7d4e-7f00-8a00-0000000e0101' },
        { id: '0193a1c2-7d4e-7f00-8a00-0000000e0202', name: 'J. Jansen', company_name: null, email: 'jansen@example.nl', kvk_number: null,
          vat_number: 'NL009999999B01', vat_status: 'onbereikbaar', requested_at: '2026-12-12T09:00:00Z', customer_group: 'particulier', price_group_id: null },
      ],
    } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/webshop/measurement'), (route) =>
    route.fulfill({ json: { measurement: { analytics_id: 'G-ABC123DEF4', clarity_id: '', ads_id: 'AW-123456789', ads_label: 'AbC-dEfGhIjK', tag_manager_id: 'GTM-ABC1234', analytics_on: true, clarity_on: false, ads_on: true, tag_manager_on: true } } }),
  )
  await page.route('**/api/admin/route-service', (route) => route.fulfill({ json: { route: { enabled: true, api_key_set: true, ready: true } } }))
  await page.route((url) => url.pathname.endsWith('/api/admin/quote-follow-up'), (route) =>
    route.fulfill({ json: { enabled: true, after_days: 7, max_reminders: 1, quotes_on: true, mail_ready: true, address_ready: true } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/admin/captcha'), (route) =>
    route.fulfill({ json: { captcha: { enabled: false, provider: 'turnstile', site_key: '', min_score: 0.5, on_unreachable: 'allow', secret_set: false, active: false, switched_off: false } } }),
  )
}

/** The start page in the live editor: blocks that the editor can draw without the shop. */
const homeBlocks = [
  { type: 'hero', image: '', title: 'Alles voor je tuin', text: 'Beregening van de vakman.', button: 'Bekijk beregening', link: 'groep/beregening/', look: {} },
  { type: 'text', html: '<h2>Welkom</h2><p>Lees de handleiding</p>', look: {} },
  { type: 'quote', text: 'Water waar het nodig is', look: { bg: 'groen' } },
]

/** What the shop draws for the blocks that the editor cannot draw by itself. */
const drawnBlocks: Record<string, Record<string, unknown>> = {
  image: { src: '', alt: 'Tuin', link: '', caption: 'De tuin in de zomer' },
  products: { title: 'Aanbevolen artikelen', cards: [] },
  faq: { title: 'Veelgestelde vragen', items: [{ question: 'Hoe diep?', paragraphs: [['Dertig centimeter.']] }] },
  assortment: { title: 'Assortiment', text: 'Alles voor jouw project', tiles: [{ slug: 'beregening', name: 'Beregening', image: '' }] },
  planner: {},
  popular: { mode: 'single', best: [], featured: [] },
  banners: { items: [{ href: '', image: null, title: 'Druppelslang', button: 'Bekijken' }] },
  'product-columns': { items: [{ title: 'Nieuw', group: '', rows: [] }] },
  benefits: { items: [{ image: '', title: 'Snel in huis', text: 'Op iedere locatie' }] },
  brands: { title: 'Onze merken', items: [] },
  business: { image: null, title: 'Zakelijk account', text: '', button: 'Aanvragen', href: '', form: null },
}

/** What the shop draws for a page in the live editor: the frame of the shop, with the other blocks left to the editor. */
function webshopPreview(body: Record<string, unknown>): Record<string, unknown> {
  const golden = JSON.parse(readFileSync(new URL('../../src/shop/__tests__/golden/cms-page.json', import.meta.url), 'utf8')) as Record<string, { layout?: unknown }>
  const layout = Object.values(golden).find((entry) => entry.layout !== undefined)?.layout
  const fields = body.fields as { title?: string, blocks: { type: string }[] }
  const blocks = fields.blocks.map((block) => (drawnBlocks[block.type] ? { type: block.type, ...drawnBlocks[block.type] } : { type: 'empty', of: block.type, note: 'Nog niets te tonen' }))
  const model = { layout, head: { title: fields.title ?? 'Aquatechshop.nl', description: 'Alles voor beregening', noindex: true, seo: null, events: '' }, canonical: true, root: '/', scripts: { subItems: false, productCards: false } }
  return body.part === 'home'
    ? { component: 'home', model: { ...model, page: { kind: 'home', empty: false, blocks } } }
    : { component: 'cms', model: { ...model, page: { kind: 'content', title: fields.title, blocks, facts: [] } } }
}

/** Beheer > Webshop-inhoud: the real defaults of the shop (generated from the old app), one own page and one picture. */
function webshopContentView(): Record<string, unknown> {
  const defaults = JSON.parse(readFileSync(new URL('../../../backend/resources/webshop/shop-content-defaults.json', import.meta.url), 'utf8')) as {
    site: Record<string, unknown>, menu: { roots: unknown[] }, aboutBody: string, legal: Record<string, unknown>, assets: string[], noticeColors: Record<string, string>, groups: Record<string, string>
  }
  const part = (published: Record<string, unknown> | null) => ({ draft: null, published, has_draft: false, can_revert: false, is_default: published === null, updated_at: null, published_at: published === null ? null : '2026-12-01T09:00:00Z' })
  return {
    site: part(null),
    home: part(null),
    menu: part(null),
    pages: [{ slug: 'klantenservice', ...part({ title: 'Klantenservice', description: '', seoTitle: '', menu: true, footer: true, order: 10, blocks: [{ type: 'text', html: '<h2>Hulp nodig?</h2><p>Bel of mail ons.</p>' }] }) }],
    images: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', name: 'voorjaar.webp', mime: 'image/webp', width: 1600, height: 900, size: 182000, created_at: '2026-12-01T09:00:00Z' }],
    notice_colors: defaults.noticeColors,
    groups: defaults.groups,
    defaults: { site: defaults.site, home: { seoTitle: '', description: '', blocks: homeBlocks }, menu: defaults.menu, about_body: defaults.aboutBody, legal: defaults.legal },
    assets: defaults.assets,
    unplaced: [{ name: 'Zwembadtechniek', count: 4, group: 'beregening' }],
    limits: { pages: 30, images: 100, image_bytes: 4194304 },
  }
}

const invoiceId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'

/** An invoice as /api/invoices/{id} returns it: final, open, with two lines. */
function invoice(status: 'concept' | 'definitief') {
  return {
    id: invoiceId,
    number: status === 'concept' ? null : 'F2026-0001',
    status,
    status_label: status === 'concept' ? 'Concept' : 'Openstaand',
    kind: 'factuur',
    kind_label: 'Factuur',
    credit_of_id: null,
    customer_id: null,
    debtor_id: null,
    source: 'handmatig',
    invoice_date: '2026-12-01',
    due_date: '2026-12-15',
    customer_name: 'Tuinen van Dijk B.V.',
    reference: 'Aanleg beregening achtertuin',
    excl_cents: 54000,
    vat_cents: 11340,
    total_cents: 65340,
    overdue: false,
    paid_at: null,
    credited_at: null,
    sent_at: null,
    handed_over_at: null,
    exported_at: null,
    created_at: '2026-12-01T09:00:00Z',
    payment_days: 14,
    language: 'nl',
    customer: { name: 'Tuinen van Dijk B.V.', contact: 'Petra van Dijk', address: 'Dorpsstraat 1\n8071 AA Nunspeet', email: 'info@example.com', phone: null, vat_number: null },
    intro: null,
    notes: null,
    prices_incl: false,
    vat_reverse_charge: false,
    discount_type: 'pct',
    discount_bp: 0,
    discount_cents: 0,
    discount_note: null,
    subtotal_cents: 54000,
    discount_total_cents: 0,
    vat: [{ rate: 21, excl_cents: 54000, vat_cents: 11340 }],
    categories: [{ group: 'producten', rate: 21, excl_cents: 18000, vat_cents: 3780 }, { group: 'arbeid', rate: 21, excl_cents: 36000, vat_cents: 7560 }],
    paid_via: null,
    sent_to: null,
    send_error: null,
    no_reminder_until: null,
    credit_of_number: null,
    credits: [],
    online_payments: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000a0201', status: 'open', amount_cents: 65340, method: null, created_at: '2026-12-02T09:00:00Z', paid_at: null }],
    reminders: [{ step_key: 'herinnering', title: 'Herinnering', status: 'verstuurd', sent_at: '2026-12-22T08:00:00Z', sent_to: 'info@example.com', reason: null, days_overdue: 7 }],
    lines: [
      { id: '0193a1c2-7d4e-7f00-8a00-0000000a0101', article_id: null, code: 'UD.KBI.20.12', description: 'Pop-up sproeier met een lange omschrijving van het artikel', quantity: '12', unit: 'st', unit_price_cents: 1500, amount_cents: 18000, vat_rate: 21, revenue_group: 'producten', revenue_group_label: 'Producten', is_deposit: false },
      { id: '0193a1c2-7d4e-7f00-8a00-0000000a0102', article_id: null, code: null, description: 'Aanleg', quantity: '8', unit: 'uur', unit_price_cents: 4500, amount_cents: 36000, vat_rate: 21, revenue_group: 'arbeid', revenue_group_label: 'Arbeid', is_deposit: false },
    ],
  }
}

/** Facturen: list, one final invoice, a draft and the settings. */
async function mockInvoices(page: Page): Promise<void> {
  const final = invoice('definitief')
  await page.route(
    (url) => url.pathname.endsWith('/api/invoices'),
    (route) =>
      route.fulfill({
        json: {
          data: [
            { ...final, open_cents: 65340, send_error: null, reminder: { title: 'Betalingsherinnering', sent_at: '2026-12-22T08:00:00Z' }, visma: { number: '1042', synced: true, error: null } },
            { ...invoice('concept'), id: '0193a1c2-7d4e-7f00-8a00-0000000a0002', open_cents: 0, send_error: null, reminder: null, visma: null },
          ],
          total: 2,
          page: 1,
          per_page: 50,
          open_cents: 65340,
          stats: { open_cents: 65340, open_count: 1, overdue_cents: 0, overdue_count: 0, month_excl_cents: 54000, draft_count: 1 },
        },
      }),
  )
  await page.route(
    (url) => /\/api\/invoices\/[0-9a-f-]{36}$/.test(url.pathname),
    (route) => route.fulfill({ json: url(route).endsWith('0002') ? { ...invoice('concept'), id: '0193a1c2-7d4e-7f00-8a00-0000000a0002' } : final }),
  )
  await page.route('**/api/invoices/preview', (route) =>
    route.fulfill({ json: { subtotal_cents: 54000, discount_total_cents: 0, excl_cents: 54000, vat_cents: 11340, total_cents: 65340, vat: [{ rate: 21, excl_cents: 54000, vat_cents: 11340 }] } }),
  )
  const category = (name: string, account: string) => ({ name, account })
  await page.route('**/api/invoices/settings', (route) =>
    route.fulfill({
      json: {
        settings: {
          prefix: 'F', payment_days: 14, payment_text: 'Wij verzoeken u het totaalbedrag binnen {dagen} dagen over te maken.', footer: '', auto_send: false,
          mail_subject: '{soort} {nummer} van {bedrijf}', mail_text: 'Beste {klant},', installation_mail_subject: '', installation_mail_text: '', web_orders: true, web_orders_finalize: true, web_credit_on_approval: false, debtor_start: 1000, draft_on_done: true,
          categories: {
            'producten:21': category('Omzet producten hoog tarief', '8000'), 'producten:9': category('Omzet producten laag tarief', '8010'),
            'arbeid:21': category('Omzet diensten hoog tarief', '8140'), 'overig:21': category('Overige omzet', '8900'),
          },
        },
        profile: { company_name: 'AquaTech Service', address: 'Industrieweg 1, Nunspeet', email: 'info@example.com', phone: null, website: null, kvk: '12345678', vat_number: 'NL000000000B01', iban: 'NL00BANK0123456789', bic: null },
        groups: { producten: 'Producten', arbeid: 'Arbeid', overig: 'Overig' },
        vat_rates: [21, 9, 0],
      },
    }),
  )
  const reminderStep = (key: string, title: string, days: number, enabled: boolean) => ({
    key, title, enabled, days, subject: `${title}: factuur {nummer} van {bedrijf}`, installation_subject: '', installation_text: '', text: 'Beste {klant},\n\nVolgens onze administratie staat factuur {nummer} van {datum} nog open.',
  })
  await page.route('**/api/invoices/reminders/settings', (route) =>
    route.fulfill({
      json: {
        stop_after_days: 90,
        steps: [reminderStep('herinnering', 'Herinnering', 7, true), reminderStep('aanmaning', 'Aanmaning', 21, true), reminderStep('laatste_aanmaning', 'Laatste aanmaning', 35, false)],
        module_on: false, mail_ready: true, iban_ready: true,
        placeholders: ['klant', 'nummer', 'datum', 'vervaldatum', 'bedrag', 'iban', 'dagen_te_laat', 'betaallink', 'bedrijf'],
      },
    }),
  )
}

const quoteId = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const quoteVat = [{ rate: 21, excl_cents: 54000, vat_cents: 11340 }]
const quoteSections = [{ section: 'materiaal', label: 'Materiaal', amount_cents: 18000 }, { section: 'arbeid', label: 'Arbeid', amount_cents: 36000 }]

/** A quote as /api/quotes/{id} returns it: sent, with a material and a labour line. */
function quote(status: 'concept' | 'verzonden') {
  return {
    id: quoteId, number: 'O2026-0001', kind: 'handel', kind_label: 'Handel', status, status_label: status === 'concept' ? 'Concept' : 'Verzonden', title: 'Beregening achtertuin met een lange titel',
    customer_id: null, customer_name: 'Tuinen van Dijk B.V.', quote_date: '2026-12-01', valid_until: '2026-12-31', expired: false, excl_cents: 54000,
    total_cents: 65340, owner: null, sent_at: null, viewed_at: null, responded_at: null, archived_at: null, invoiced: false, created_at: null, updated_at: null,
    reference: null,
    customer: { name: 'Tuinen van Dijk B.V.', contact: 'Petra van Dijk', address: 'Dorpsstraat 1\n8071 AA Nunspeet', email: 'info@example.com', phone: null, vat_number: null },
    delivery_same: true, delivery_address: null, intro: null, terms: null, internal_note: null, discount_type: 'pct', discount_bp: 0, discount_cents: 0,
    discount_note: null, payment_days: 14, language: 'nl', vat_reverse_charge: false, layout: 'specificatie', deposit: { on: false, type: 'pct', bp: 0, cents: 0 },
    deposit_amount_cents: 0, plan_id: null, plan_title: null, subtotal_cents: 54000, discount_total_cents: 0, vat_cents: 11340, vat: quoteVat, sections: quoteSections,
    lines: [
      { id: 'l1', key: 'k1', section: 'materiaal', section_label: 'Materiaal', article_id: null, code: 'UD.KBI.20.12', description: 'Pop-up sproeier met een lange omschrijving van het artikel', quantity: '12', unit: 'st', unit_price_cents: 1500, amount_cents: 18000, vat_rate: 21, optional: false, selected: true, note: null, note_checked: false },
      { id: 'l2', key: 'k2', section: 'arbeid', section_label: 'Arbeid', article_id: null, code: null, description: 'Aanleg', quantity: '8', unit: 'uur', unit_price_cents: 4500, amount_cents: 36000, vat_rate: 21, optional: false, selected: true, note: null, note_checked: false },
    ],
    share: { active: true, url: 'https://example.com/app/offerte#t=een-heel-lang-token-zonder-spaties-0123456789abcdef0123456789abcdef', shared_at: null, viewed_at: null, last_viewed_at: null, view_count: 2 },
    sent_to: null, send_error: null, acceptance: null, locked: false, invoices: [], can_invoice: false, can_deposit_invoice: false,
  }
}

const installationQuoteId = '0193a1c2-7d4e-7f00-8a00-0000000b0003'
const quotePart = {
  key: 'p1', kind: 'artikel', article_id: '0193a1c2-7d4e-7f00-8a00-0000000a0001', code: 'UD.KBI.20.12', description: 'Pop-up sproeier met een lange omschrijving van het artikel', quantity: '12', unit: 'st',
  unit_price_cents: 1500, price_manual: false, minutes_hundredths: 1500, time_manual: false, note: 'Langs de haag', plan_key: 'plan-1', prefab: true,
}
const quoteHelper = { key: 'hulp', name: 'Hulp', cost_rate_cents: 2500, tempo_pct: 50, days: 1 }
const installationResult = {
  hourly_rate_cents: 6500, loose: { amount_cents: 2292, minutes_hundredths: 2116 }, normal_minutes_hundredths: 18000, expected_minutes_hundredths: 24000, labour_cents: 26000, missing: 1, km_rate_missing: false,
  unplaced: { count: 1, amount_cents: 4500, minutes_hundredths: 0, parts: { u1: { amount_cents: 4500, minutes_hundredths: 0 } } },
  travel: { amount_cents: 7900, days: 1, vans: 1, installers: 1, km_hundredths: 6000, minutes_hundredths: 5000, km_rate_cents: 45, hour_rate_cents: 6500, km_cents: 2700, hours_cents: 5200 },
  own_crew_result: { days: 1, lead_minutes_hundredths: 16000, helper_minutes_hundredths: 8000, labour_cost_cents: 14000, travel_cost_cents: 2700, company_cost_cents: 0, cost_cents: 16700, price_cents: 33900, margin_cents: 17200 },
  planning: { onsite_minutes_hundredths: 0, travel_minutes_hundredths: 5000, total_minutes_hundredths: 5000, days: 1, installers: 2 },
}
const postCalc = {
  normal_minutes_hundredths: 18000, expected_minutes_hundredths: 24000, material_cents: 18000, labour_cents: 26000, correction_cents: 0, other_cents: 0, calculated_cents: 44000, other_labour_cents: 0, difference_cents: 6500, missing: 0,
  parts: { p1: { amount_cents: 18000, minutes_hundredths: 18000, labour_cents: 19500, total_cents: 37500 } },
}

const choiceIds = { sprinkler: quotePart.article_id, nozzle: '0193a1c2-7d4e-7f00-8a00-0000000a0002' }
const choiceField = (key: string, name: string, id: string) => ({ key, name, category_id: null, article_ids: [id], default_article_id: id, quantity_hundredths: 100 })
/** The choice fields of a template, and one combination of them in a post (Melding: TAK-0367). */
const choiceFields = { choices: [choiceField('sproeier', 'Sproeier', choiceIds.sprinkler), choiceField('kop', 'Sproeikop', choiceIds.nozzle), choiceField('koppeling', 'Koppeling', choiceIds.nozzle)], time_choice: 'sproeier' }
const choiceOption = (id: string, name: string, minutes: number | null) => ({ id, code: 'UD.KBI.20.12', name, unit: 'st', unit_price_cents: 1500, vat_rate: 21, minutes_hundredths: minutes, category: null, fits: [] })
const combinationParts = ['r1', 'r2'].map((row) => ({ ...quotePart, key: `c-${row}`, plan_key: null, minutes_hundredths: null, row, choice: 'sproeier', per_unit_hundredths: 100 }))

const combinationCalc = { ...postCalc, parts: {}, rows: { r1: { amount_cents: 118000, minutes_hundredths: 4500 }, r2: { amount_cents: 18000, minutes_hundredths: 5000 } } }

/** A concept quote of kind Installatie: one post with material, a travel line, a crew and a part that has no post yet. */
function installationQuote() {
  return {
    ...quote('concept'), id: installationQuoteId, number: 'O2026-0003', kind: 'installatie', kind_label: 'Installatie',
    lines: [{
      id: 'l1', key: 'k1', section: 'post', section_label: 'Installatieposten', article_id: null, code: null, description: 'Beregening zone 1 achtertuin langs de borders', quantity: '1', unit: 'post',
      unit_price_cents: 44000, amount_cents: 44000, vat_rate: 21, optional: false, selected: true, note: 'Let op de kabels', note_checked: false,
      post: { kind: 'materiaal_werk', situation: 'bestrating', situation_text: 'Klinkers', quantity: null, unit: null, unit_minutes_hundredths: null, expected_minutes_hundredths: 24000, expected_basis_hundredths: 18000, reason: 'Veel wortels', amount_cents: null, links: [], parts: [quotePart] },
      calc: postCalc,
    }, {
      id: 'l2', key: 'k2', section: 'post', section_label: 'Installatieposten', article_id: null, code: null, description: 'Pop-up sproeiers leveren en aanbrengen', quantity: '1', unit: 'post',
      unit_price_cents: 44000, amount_cents: 44000, vat_rate: 21, optional: false, selected: true, note: null, note_checked: false,
      post: { kind: 'materiaal_werk', situation: null, situation_text: null, quantity: '5', unit: 'stuk', unit_minutes_hundredths: 2000, expected_minutes_hundredths: null, expected_basis_hundredths: null, reason: null, amount_cents: null, links: [], parts: combinationParts, ...choiceFields, rows: [{ key: 'r1', quantity_hundredths: 300 }, { key: 'r2', quantity_hundredths: 200 }] },
      calc: combinationCalc,
    }],
    payment_plan: paymentPlan,
    installation: {
      hourly_rate_cents: null, correction_bp: 0, workshop_minutes_hundredths: 30000, travel: { mode: 'regel', km_hundredths: 6000, minutes_hundredths: 5000, manual: false, installers: null, days: null, vans: null },
      own_crew: { helpers: [quoteHelper], companies: [] }, unplaced: [{ ...quotePart, key: 'u1', quantity: '3', minutes_hundredths: null, note: null, plan_key: 'plan-2' }], result: installationResult,
    },
  }
}

/** The quote as the public page and Mijn portaal show it. */
const publicQuote = {
    number: 'O2026-0001', title: 'Beregening achtertuin', status: 'verzonden', status_label: 'Verzonden', quote_date: '2026-12-01', valid_until: '2026-12-31', expired: false,
    language: 'nl', company: { name: 'AquaTech Service', address: 'Industrieweg 1\nNunspeet', email: 'info@example.com', phone: null, website: null, kvk: null, vat_number: null, iban: null },
    customer: { name: 'Tuinen van Dijk B.V.', address: 'Dorpsstraat 1' }, delivery_address: null, reference: 'Achtertuin Van Dijk', plan: { title: 'Achtertuin', lawn_m2: 120, sprinklers: 6, zones: 2 }, intro: 'Hierbij onze offerte.', terms: 'Betaling binnen 14 dagen.', layout: 'specificatie',
    lines: [
      { key: 'k1', section: 'materiaal', section_label: 'Materiaal', code: null, description: 'Pop-up sproeier met een lange omschrijving', quantity: '12', unit: 'st', unit_price_cents: 1500, amount_cents: 18000, vat_rate: 21, optional: false, selected: true },
      { key: 'k2', section: 'overig', section_label: 'Overig', code: null, description: 'Extra pomp', quantity: '1', unit: 'st', unit_price_cents: 20000, amount_cents: 20000, vat_rate: 21, optional: true, selected: false },
    ],
    sections: quoteSections, discount_type: 'pct', discount_bp: 0, discount_note: null, subtotal_cents: 18000, discount_total_cents: 0, excl_cents: 18000, vat_cents: 3780,
    total_cents: 21780, vat: [{ rate: 21, excl_cents: 18000, vat_cents: 3780 }], vat_reverse_charge: false, deposit_amount_cents: 0, payment_days: 14, version: 'v1', can_respond: true, acceptance: null,
}

/** Payment moments (Melding: TAK-0402): the schedules of Beheer, and the plan of the installation quote. */
const planRows = [
  { pct_bp: 4000, moment: 'akkoord', due_on: null, description: null, events: [{ type: 'mail', days: 0 }, { type: 'reminder', days: 7 }] },
  { pct_bp: 2500, moment: 'start', due_on: null, description: 'Leidingwerk en sleuven in de achtertuin', events: [{ type: 'notice', days: 7 }, { type: 'reminder', days: 7 }] },
  { pct_bp: 3500, moment: 'datum', due_on: '2027-02-01', description: null, events: [] },
]
const paymentSchedules = {
  moments: [['akkoord', 'Bij akkoord'], ['materiaal', 'Vóór levering materiaal'], ['start', 'Bij start van het werk'], ['halverwege', 'Halverwege het werk'], ['oplevering', 'Na oplevering'], ['datum', 'Op datum'], ['pomp', 'Na plaatsen van de pomp']].map(([key, name]) => ({ key, name, own: key === 'pomp' })),
  schedules: [{ key: 'installatie-40-25-35', name: 'Installatie 40-25-35', rows: planRows }],
  defaults: { handel: null, installatie: 'installatie-40-25-35' }, material_days: 7,
}
const paymentPlan = {
  schedule: 'Installatie 40-25-35', method: 'overschrijving', can_change: false,
  rows: planRows.map((row, index) => ({
    ...row, id: `0193a1c2-7d4e-7f00-8a00-0000000b010${String(index)}`, moment_name: ['Bij akkoord', 'Bij start van het werk', 'Op datum'][index], amount_cents: [25120, 15700, 21979][index],
    status: 'wacht', status_label: 'Nog niet aan de beurt', invoices: [], can_request: false,
  })),
}

/** Offertes: list, one quote, preview, settings and the public page of the customer. */
async function mockQuotes(page: Page): Promise<void> {
  await page.route(
    (url) => url.pathname.endsWith('/api/quotes'),
    (route) => route.fulfill({ json: { data: [quote('verzonden'), { ...quote('concept'), id: '0193a1c2-7d4e-7f00-8a00-0000000b0002' }], total: 2, page: 1, per_page: 50, stats: { open_cents: 21780, open_count: 1, won_cents: 0, won_count: 0 } } }),
  )
  await page.route(
    (url) => /\/api\/quotes\/[0-9a-f-]{36}$/.test(url.pathname),
    (route) => route.fulfill({ json: url(route).endsWith('0003') ? installationQuote() : url(route).endsWith('0002') ? { ...quote('concept'), id: '0193a1c2-7d4e-7f00-8a00-0000000b0002' } : quote('verzonden') }),
  )
  await page.route((url) => /\/api\/quotes\/[0-9a-f-]{36}\/order$/.test(url.pathname), (route) => route.fulfill({ json: { order: null } }))
  await page.route('**/api/quotes/payment-schedules', (route) => route.fulfill({ json: paymentSchedules }))
  await page.route('**/api/quotes/installation-templates', (route) =>
    route.fulfill({ json: { templates: [{ id: 'zone', name: 'Zone gazonberegening', kind: 'materiaal_werk', unit: 'zone', unit_minutes_hundredths: 12000, unit_amount_cents: null, parts: [quotePart], ...choiceFields }], categories: [{ id: choiceIds.nozzle, name: 'Beregening > Sproeiers' }] } }),
  )
  await page.route('**/api/quotes/installation-choices', (route) =>
    route.fulfill({ json: { data: choiceFields.choices.map((field) => ({ key: field.key, options: [choiceOption(choiceIds.sprinkler, 'Pop-up sproeier met een lange omschrijving van het artikel', 1500), choiceOption(choiceIds.nozzle, 'Sproeikop verstelbaar', null)] })) } }),
  )
  await page.route('**/api/quotes/preview', (route) =>
    route.fulfill({ json: (route.request().postDataJSON() as { kind?: string }).kind === 'installatie' ? {
      subtotal_cents: 51900, discount_total_cents: 0, excl_cents: 51900, vat_cents: 10899, total_cents: 62799, vat: [{ rate: 21, excl_cents: 51900, vat_cents: 10899 }], sections: [], deposit_amount_cents: 0,
      lines: [{ amount_cents: 44000, calc: postCalc }, { amount_cents: 44000, calc: combinationCalc }], installation: { result: installationResult }, instalments: paymentPlan.rows.map((row) => ({ amount_cents: row.amount_cents })),
    } : { subtotal_cents: 54000, discount_total_cents: 0, excl_cents: 54000, vat_cents: 11340, total_cents: 65340, vat: quoteVat, sections: quoteSections, deposit_amount_cents: 0, lines: [{ amount_cents: 18000 }, { amount_cents: 36000 }],
      margin: {
        lines: [{ counted: true, margin: { cost_cents: 12000, margin_cents: 6000, margin_bp: 3333, low: false } }, { counted: true, margin: null }],
        unknown: ['Arbeid'], revenue_cents: 18000, cost_cents: 12000, margin_cents: 6000, margin_bp: 3333, min_margin_bp: 2000, low: false, known_lines: 1,
      } } }),
  )
  await page.route('**/api/quotes/templates', (route) =>
    route.fulfill({
      json: { templates: [{ id: 'sjabloon-1', name: 'Gazonberegening', intro: 'Intro', terms: 'Voorwaarden', lines: [{ code: null, description: 'Gazonsproeier', quantity: '4', unit: 'st', unit_price_cents: 1250, vat_rate: 21, section: 'materiaal', optional: false }] }] },
    }),
  )
  await page.route('**/api/quotes/terms-files', (route) =>
    route.fulfill({ json: { data: { handel: null, installatie: { id: '0193a1c2-7d4e-7f00-8a00-0000000000f1', version: 2, name: 'Algemene-voorwaarden.pdf', uploaded_at: '2026-12-01T09:00:00Z' } } } }),
  )
  await page.route('**/api/quotes/settings', (route) =>
    route.fulfill({
      json: {
        number_prefix: 'O', valid_days: 30, hourly_rate_cents: 6500, hourly_cost_cents: 4000, min_margin_bp: 2000, markup_bp: 0, vat_rate: 21, call_out_cents: 0,
        intro: null, terms: null, mail_subject: null, mail_text: null, deposit_invoice: true,
        title: 'Offerte', trade_title: 'Offerte', trade_intro: null, trade_terms: null, trade_mail_subject: null, trade_mail_text: null, terms_line: 'Op deze offerte zijn de algemene voorwaarden van {bedrijf} van toepassing.', trade_terms_line: '',
        departure_address: 'Nunspeet', km_rate_cents: 45, travel_rate_cents: null, day_hours_hundredths: 800, installers_per_van: 2, default_installers: 1, travel_in_day: false, helpers: [{ key: 'hulp', name: 'Hulp', cost_rate_cents: 2500, tempo_pct: 50, days: null }],
      },
    }),
  )
  await page.route('**/api/public/quote', (route) => route.fulfill({ json: publicQuote }))
  await page.route((url) => /\/api\/portal\/quotes\/[0-9a-f-]{36}$/.test(url.pathname), (route) => route.fulfill({ json: publicQuote }))
}

/** Visma: connected in the sandbox, two revenue categories, one held invoice and two log lines. */
async function mockVisma(page: Page): Promise<void> {
  const status = {
    configured: true,
    environment: 'sandbox',
    connected: true,
    settings: {
      articles: { 'producten:21': 'a1' }, terms_of_payment_id: '', auto_sync: false, since: '', company_name: 'Testbedrijf',
      environment: 'sandbox', connected_at: '2026-12-12T09:00:00Z', connected_by: 'Eigenaar', paused: false,
      parts: { invoices: true, credits: true, customers: true }, scopes: 'ea:api offline_access ea:sales',
    },
    pending: 1,
    held: 1,
    failed: 0,
    categories: [
      { key: 'producten:21', name: 'Omzet producten hoog tarief', rate: 21, group: 'Producten' },
      { key: 'arbeid:21', name: 'Omzet diensten hoog tarief', rate: 21, group: 'Arbeid' },
    ],
    parts: [{ key: 'invoices', label: 'Facturen' }, { key: 'credits', label: 'Creditfacturen' }, { key: 'customers', label: 'Klanten aanmaken' }],
    app: { client_id: 'aquatech-test', environment: 'sandbox', redirect_uri: '', secret_set: true, default_redirect: 'https://example.com/app/beheer/koppelingen/visma/terug' },
    overview: {
      scopes: [{ key: 'ea:sales', title: 'Verkoop', text: 'Klanten en verkoopfacturen lezen en schrijven.' }],
      parts: [{ key: 'invoices', title: 'Facturen', direction: 'naar Visma', text: 'Definitieve facturen gaan als verkoopfactuur naar Visma.' }],
      not_done: 'Betalingen komen niet terug uit Visma.',
    },
  }
  await page.route((url) => url.pathname.endsWith('/api/visma'), (route) => route.fulfill({ json: status }))
  await page.route('**/api/visma/log**', (route) =>
    route.fulfill({
      json: {
        items: [
          { id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', at: '2026-12-12T10:00:00Z', last_at: '2026-12-12T10:00:00Z', kind: 'factuur', direction: 'uit', ok: true, source: 'handmatig', actor: 'Eigenaar', reference: 'F2026-0001', message: 'Factuur F2026-0001 naar Visma gestuurd.', count: 1 },
          { id: '0193a1c2-7d4e-7f00-8a00-0000000b0002', at: '2026-12-12T10:05:00Z', last_at: '2026-12-12T10:20:00Z', kind: 'factuur', direction: 'uit', ok: false, source: 'automatisch', actor: 'Systeem', reference: 'F2026-0002', message: 'Geen Visma-artikel gekozen voor Omzet diensten hoog tarief.', count: 3 },
        ],
        next: null,
      },
    }),
  )
}

const webOrderId = '0193a1c2-7d4e-7f00-8a00-000000150001'
const requestedReturnId = '0193a1c2-7d4e-7f00-8a00-000000120001'
const approvedReturnId = '0193a1c2-7d4e-7f00-8a00-000000120002'

/** A webshop order paid online, as /api/webshop/orders/{id} returns it. */
const webOrder = {
  id: webOrderId, number: 'W2026-0012', customer_id: null, customer_group: 'particulier', status: 'verzonden', payment_method: 'online',
  pay_status: 'betaald', name: 'Jan Tuin', email: 'jan@example.nl', shipping_method: 'dpd', total_incl_cents: 3015,
  paid_at: '2026-12-10T09:05:00Z', created_at: '2026-12-10T09:00:00Z', guest: false, wholesale: false, phone: '0612345678', source: 'telefoon', allow_partial: true,
  address: { name: 'Jan Tuin', company: null, street: 'Dorpsstraat', house_number: '1', postcode: '8071AA', city: 'Nunspeet', country: 'NL' },
  billing_address: null, shipping_excl_cents: 595, shipping_vat_cents: 125, prices_excl: false, excl_cents: 2492, vat_cents: 523, note: null,
  cancelled_at: null,
  lines: [{ position: 1, article_id: null, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', qty: 2, vat_rate: 21, unit_excl_cents: 1000, unit_incl_cents: 1210, line_excl_cents: 2000, line_incl_cents: 2420 }],
}

const refund = {
  id: '0193a1c2-7d4e-7f00-8a00-000000130001', return_id: null, amount_cents: 500, status: 'terugbetaald', note: 'Coulance',
  error: null, created_at: '2026-12-11T10:00:00Z', updated_at: '2026-12-11T10:01:00Z',
}

/** A return as /api/webshop/returns/{id} returns it under `return`. */
function webReturn(id: string, number: string, status: 'aangevraagd' | 'goedgekeurd') {
  return {
    id, order_id: webOrderId, number, status, reason: 'verkeerd', note: 'Verkeerde maat besteld.',
    decision_note: status === 'goedgekeurd' ? 'Eén stuk goedgekeurd.' : null, restocked: null,
    decided_at: status === 'goedgekeurd' ? '2026-12-11T09:00:00Z' : null, completed_at: null, created_at: '2026-12-11T08:00:00Z',
    lines: [{ line_id: '0193a1c2-7d4e-7f00-8a00-000000150002', code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', requested_qty: 2, qty: status === 'goedgekeurd' ? 1 : 2 }],
  }
}

/** Retouren (list and two returns) and the refunds of the order. */
async function mockReturns(page: Page): Promise<void> {
  await page.route((url) => url.pathname.endsWith('/api/webshop/orders'), (route) =>
    route.fulfill({
      json: {
        total: 2, page: 1, per_page: 50, counts: { nieuw: 2, verzonden: 0, geannuleerd: 0 },
        data: [['W2026-0012', 'online', 'open'], ['W2026-0011', 'rekening', null]].map(([number, method, pay], index) => ({
          id: index === 0 ? webOrderId : '0193a1c2-7d4e-7f00-8a00-000000150009', number, customer_id: null, customer_group: 'particulier', status: 'nieuw',
          payment_method: method, pay_status: pay, name: 'Jan Tuin', email: 'jan@example.nl', shipping_method: 'dpd', total_incl_cents: 3015,
          paid_at: null, created_at: '2026-12-11T08:00:00Z', source: 'webshop',
        })),
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/webshop/search-misses'), (route) =>
    route.fulfill({ json: { max_age_days: 90, items: [{ term: 'sproeier o20', hits: 7, first_at: '2026-11-02T09:00:00Z', last_at: '2026-12-10T09:00:00Z' }, { term: 'regenmeter', hits: 2, first_at: '2026-12-01T09:00:00Z', last_at: '2026-12-05T09:00:00Z' }] } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/webshop/funnel'), (route) =>
    route.fulfill({
      json: {
        days: 30, from: '2026-11-14', to: '2026-12-13',
        steps: [
          { key: 'product', label: 'Productpagina bekeken', count: 400, of_previous: null },
          { key: 'cart_add', label: 'In winkelwagen gelegd', count: 80, of_previous: 20 },
          { key: 'cart', label: 'Winkelwagen bekeken', count: 60, of_previous: 75 },
          { key: 'checkout', label: 'Afrekenen geopend', count: 30, of_previous: 50 },
          { key: 'order', label: 'Bestelling geplaatst', count: 12, of_previous: 40 },
          { key: 'paid', label: 'Online betaald', count: 9, of_previous: 75 },
        ],
        extra: [{ key: 'checkout_login', label: 'Inlogmuur bij afrekenen getoond', count: 5 }, { key: 'signup', label: 'Account aangemaakt', count: 3 }],
        per_day: [],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/webshop/report'), (route) =>
    route.fulfill({
      json: {
        from: '2026-01-01',
        to: '2026-12-13',
        interval: 'month',
        truncated: false,
        totals: { revenue_cents: 125000, cost_cents: 60000, known_revenue_cents: 110000, qty: 40, unknown_qty: 3, profit_cents: 50000, margin_pct: 45.5, orders: 12, return_lines: 1 },
        series: [
          { start: '2026-10-01', revenue_cents: 40000, cost_cents: 20000, known_revenue_cents: 40000, qty: 10, unknown_qty: 0, profit_cents: 20000, margin_pct: 50 },
          { start: '2026-11-01', revenue_cents: 85000, cost_cents: 40000, known_revenue_cents: 70000, qty: 30, unknown_qty: 3, profit_cents: 30000, margin_pct: 42.9 },
        ],
        items: [{ article_id: null, code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', category: 'Koppelingen', revenue_cents: 85000, cost_cents: 40000, known_revenue_cents: 70000, qty: 30, unknown_qty: 3, profit_cents: 30000, margin_pct: 42.9 }],
        categories: [{ name: 'Koppelingen', revenue_cents: 85000, cost_cents: 40000, known_revenue_cents: 70000, qty: 30, unknown_qty: 3, profit_cents: 30000, margin_pct: 42.9 }],
        stock: { value_cents: 450000, unknown_items: 2 },
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/orderpick/backorders'), (route) =>
    route.fulfill({
      json: {
        truncated: false,
        data: [{ order_id: webOrderId, order_number: 'W2026-0012', ordered_at: '2026-12-11T08:00:00Z', code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', ordered: 5, shipped: 2, remaining: 3, ready: 0, reason: 'onvoldoende_voorraad', since: '2026-12-12T09:00:00Z' }],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/webshop/orders/${webOrderId}`), (route) => route.fulfill({ json: { order: webOrder, payments: [], work_order: null, prepayment: { due_cents: 0, covered: false, registered_by: 'Medewerker' }, terms: { accepted_at: '2026-12-10T09:00:00Z', version: 3 }, ordered_as_business: true } }))
  await page.route((url) => url.pathname.endsWith(`/api/webshop/orders/${webOrderId}/returns`), (route) =>
    route.fulfill({ json: { lines: [{ line_id: '0193a1c2-7d4e-7f00-8a00-000000150002', code: 'UD.KBI.20.12', name: 'Koppeling binnendraad 20 mm × ½"', unit: 'st', shipped: 2, returnable: 1 }], reasons: ['niet_nodig', 'verkeerd', 'defect', 'anders'], returns: [{ ...webReturn(approvedReturnId, 'R2026-0002', 'goedgekeurd'), entered_by: 'Medewerker' }] } }),
  )
  await page.route((url) => url.pathname.endsWith(`/api/webshop/orders/${webOrderId}/refunds`), (route) =>
    route.fulfill({ json: { refundable_cents: 2515, refunds: [refund] } }),
  )
  await page.route((url) => url.pathname.endsWith('/api/webshop/returns'), (route) =>
    route.fulfill({
      json: {
        total: 2,
        data: [requestedReturnId, approvedReturnId].map((id, index) => ({
          id, number: `R2026-000${String(index + 1)}`, status: index === 0 ? 'aangevraagd' : 'goedgekeurd', reason: 'verkeerd',
          created_at: '2026-12-11T08:00:00Z', order_id: webOrderId, order_number: 'W2026-0012', customer_name: 'Jan Tuin',
        })),
      },
    }),
  )
  for (const [id, number, status] of [[requestedReturnId, 'R2026-0001', 'aangevraagd'], [approvedReturnId, 'R2026-0002', 'goedgekeurd']] as const) {
    await page.route((url) => url.pathname.endsWith(`/api/webshop/returns/${id}`), (route) =>
      route.fulfill({
        json: {
          return: webReturn(id, number, status),
          order: { id: webOrderId, number: 'W2026-0012', name: 'Jan Tuin', email: 'jan@example.nl', payment_method: 'online', pay_status: 'betaald', total_incl_cents: 3015 },
          refundable_cents: 2515, suggested_refund_cents: 1210, refunds: [refund],
        },
      }),
    )
  }
}

async function mockPlanner(page: Page): Promise<void> {
  const review = { status: 'ter_controle', question: 'Kan de haag mee in zone 2?', requestedAt: '2026-12-11T09:00:00Z', reviewedAt: null, reviewedBy: null, via: 'account' }
  const plan = (index: number, title: string, extra: Record<string, unknown> = {}) => ({
    id: `0193a1c2-7d4e-7f00-8a00-0000001100${String(index).padStart(2, '0')}`,
    title, customer: 'Familie Jansen', address: 'Dorpsstraat 12, 8071 AB Nunspeet',
    createdAt: '2026-12-10T09:00:00Z', updatedAt: '2026-12-11T09:00:00Z', revision: 3,
    owner: { id: '0193a1c2-7d4e-7f00-8a00-000000000001', displayName: 'Eigenaar' }, review,
    summary: { areas: 3, totalM2: 182.4, m2ByType: { lawn: 150, bed: 32.4 }, sprinklers: 14, zones: 3, elements: 2 },
    deletedAt: null, archivedAt: null, historyCount: 4, ...extra,
  })
  const plans = [
    plan(1, 'Achtertuin Jansen met een heel lange naam die netjes moet afbreken'),
    plan(2, 'Voortuin Pietersen', { customer: '', owner: null, review: { ...review, status: 'concept', question: '' } }),
  ]
  await page.route((url) => url.pathname.endsWith('/api/plans'), (route) => route.fulfill({ json: { items: plans, truncated: false } }))
  await page.route('**/api/plans/*/history', (route) => route.fulfill({ json: { items: [] } }))
  await page.route('**/api/sprinkler-library', (route) => route.fulfill({ json: { own: null, updatedAt: null } }))
}

function url(route: { request: () => { url: () => string } }): string {
  return new URL(route.request().url()).pathname
}

/** The nacalculatie of the work order (ADR 0170): more hours than planned, one part without an article, a cost of its own. */
const costing = {
  work_order: { id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', number: 'WO-2026-0001', title: 'Aanleg achtertuin' },
  status: 'concept', revision: 0, basis: 'e2e', finalized_at: null, finalized_by: '', blockers: ['Zet de werkorder eerst op Gereed.'],
  lines: [
    { key: 'a:0193a1c2-7d4e-7f00-8a00-0000000a0001', kind: 'materiaal', origin: 'registratie', article_id: '0193a1c2-7d4e-7f00-8a00-0000000a0001', code: 'KBI.20.12', description: 'Knie 20 mm × ½" met binnendraad en overgangskoppeling', unit: 'st', planned_hundredths: 200, actual_hundredths: 300, unit_cost_cents: 100, edited: false, cost_cents: 300 },
    { key: 't:LOSSE KOPPELING', kind: 'materiaal', origin: 'registratie', article_id: null, code: '', description: 'Losse koppeling', unit: 'st', planned_hundredths: 0, actual_hundredths: 100, unit_cost_cents: null, edited: false, cost_cents: null },
    { key: 'uren', kind: 'uren', origin: 'registratie', article_id: null, code: '', description: 'Uren', unit: 'uur', planned_hundredths: 250, actual_hundredths: 200, unit_cost_cents: 3000, edited: false, cost_cents: 6000 },
    { key: 'o:1', kind: 'overig', origin: 'opdracht', article_id: null, code: '', description: 'Huur minigraver', unit: '', planned_hundredths: 100, actual_hundredths: 100, unit_cost_cents: 12500, edited: false, cost_cents: 12500 },
  ],
  planned: { materials_cents: 200, labour_cents: 7500, other_cents: 12500, total_cents: 20200 },
  cost: { materials_cents: 300, labour_cents: 6000, other_cents: 12500, total_cents: 18800, complete: false },
  invoiced: { amount_cents: 0, count: 0, concepts: 0, numbers: [] },
  revenue_cents: 29675, revenue_source: 'offerte', margin_cents: 10875, margin_bp: 3665,
  warnings: ['Geen kostprijs voor Losse koppeling; die kosten tellen niet mee.'],
  returns: [{ article_id: '0193a1c2-7d4e-7f00-8a00-0000000a0001', code: 'KBI.20.12', name: 'Knie 20 mm × ½" met binnendraad en overgangskoppeling', unit: 'st', quantity_hundredths: 400, corrected: true }],
}

/** Meerwerk as the administrator gets it: an article and hours that wait for a decision. */
const extras = {
  data: [
    { id: '0193a1c2-7d4e-7f00-8a00-0000000b0401', kind: 'artikel', status: 'verstuurd', status_label: 'Wacht op goedkeuring', article_id: '0193a1c2-7d4e-7f00-8a00-0000000a0001', code: 'UD.KBI.20.12', description: 'Koppeling binnendraad 20 mm × ½ inch', unit: 'st', quantity_hundredths: 200, created_by_name: 'Installateur', created_at: '2026-12-12T12:00:00Z', submitted_at: '2026-12-12T15:00:00Z', invoiced: false, to_bill: false, editable: false, article_price_cents: 250, article_amount_cents: 500, unit_price_cents: 250, amount_cents: 500 },
    { id: '0193a1c2-7d4e-7f00-8a00-0000000b0402', kind: 'uren', status: 'goedgekeurd', status_label: 'Goedgekeurd', article_id: null, code: '', description: 'Extra sleuf langs de schutting gegraven', unit: 'uur', quantity_hundredths: 150, created_by_name: 'Installateur', created_at: '2026-12-12T12:00:00Z', submitted_at: '2026-12-12T15:00:00Z', invoiced: true, to_bill: false, editable: false, unit_price_cents: 5500, amount_cents: 8250 },
  ],
  article_amount_cents: 500, can_edit: true, can_decide: true,
  totals: { articles_cents: 500, hours_cents: 8250, total_cents: 8750, approved_cents: 8250 },
}

const resultTotals = { revenue_cents: 29675, cost_cents: 18800, materials_cents: 300, labour_cents: 6000, other_cents: 12500, planned_cost_cents: 20200, margin_cents: 10875, margin_bp: 3665, own_hours_hundredths: 250, margin_per_own_hour_cents: 8350 }
const resultRow = { ...resultTotals, id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', number: 'WO-2026-0001', title: 'Aanleg beregening achtertuin met druppelleiding', customer_name: 'Familie Van den Tuinbouwer-Groenewoud', completed_on: '2026-12-12', status: 'concept', complete: false, revenue_source: 'offerte' }
const projectResults = {
  groups: [{ key: 'offerte:1', label: 'Offerte O2026-0004', customer_name: 'Familie Van den Tuinbouwer-Groenewoud', rows: [resultRow, { ...resultRow, id: '0193a1c2-7d4e-7f00-8a00-0000000b0002', number: 'WO-2026-0002', status: 'definitief', complete: true }], totals: resultTotals }],
  totals: resultTotals, count: 2, truncated: false, owner: { id: owner.id, name: 'Eigenaar' },
}

/** A work order as /api/workorders/{id} returns it: planned, two steps, booked hours and material. */
function workOrder() {
  const id = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
  return {
    id, number: 'WO-2026-0001', status: 'gepland', status_label: 'Gepland', title: 'Aanleg beregening achtertuin met druppelleiding langs de borders',
    customer_name: 'Familie Van den Tuinbouwer-Groenewoud', address: 'Dorpsstraat 1, 8071 AA Nunspeet', customer_id: null, quote_id: null, quote_number: 'O2026-0004', web_order_id: null, web_order_number: null,
    assignee_id: owner.id, assignee_name: 'Eigenaar', planned_date: '2026-12-14', start_time: '08:00', end_time: '16:00', days: 2, summary: 'Sleuven graven',
    progress: { steps: 2, done: 1, pct: 50, hours: 6, actual_hours: 0, materials: 1, picked: 0 }, logged: { minutes: 90, materials: 1 }, revision: 3,
    updated_at: '2026-12-12T09:00:00Z', deleted_at: null, owner_id: owner.id, plan_id: null, plan_title: null,
    customer: { name: 'Familie Van den Tuinbouwer-Groenewoud', address: 'Dorpsstraat 1, 8071 AA Nunspeet', phone: '0612345678' },
    crew: null, instructions: 'Eerst de sleuven, dan de leidingen.', site_notes: null, internal_note: null,
    data: {
      design: { lawn_m2: 180, sprinklers: 9, zones: 2, pressure_bar: 3, flow_m3h: 2.4, main_pipe: '32 mm', level: '' },
      zones: [{ name: 'Zone 1', kind: 'gazon', parts: '5 sproeiers', flow_lph: 1200, pipe_m: 30, pressure_bar: 3, required_bar: 2.5, ok: true }],
      heads: [{ nr: 1, zone: 'Zone 1', kind: 'rotor', nozzle: 'MP2000', body: 'Hunter PGP', sector: '90°-180°', arc: 90, r: 6.5, left: 90, left_text: 'noordwest', x: 1.5, y: 2 }],
      steps: [
        { id: 's1', phase: 'uitvoering', title: 'Sleuven graven', details: 'Diepte 30 cm', hours: 4, actual_hours: null, done: true },
        { id: 's2', phase: 'uitvoering', title: 'Leidingen leggen', details: '', hours: 2, actual_hours: null, done: false },
      ],
      materials: [{ id: 'm1', article_id: null, code: 'UD.KBI.20.12', description: 'Koppeling binnendraad 20 mm', quantity_hundredths: 400, unit: 'st', unit_price_cents: 250, vat_rate: 21, from_order: false, picked: false, post_id: 'p1', note: 'Langs de haag', prefab: true }],
      posts: [
        { id: 'p1', name: 'Beregening zone 1 achtertuin langs de borders', kind: 'materiaal_werk', situation: 'Bestrating', situation_text: 'Klinkers', note: 'Let op de kabels', normal_hours: 3, expected_hours: 4, reason: 'veel wortels', no_material: false },
        { id: 'p2', name: 'Ventielkast', kind: 'materiaal_werk', situation: 'Gazon', situation_text: '', note: '', normal_hours: 1, expected_hours: 1, reason: '', no_material: false },
      ],
      travel: { km_hundredths: 6000, minutes_hundredths: 5000, installers: 2 }, workshop_hours: 7,
      crew_days: [
        { id: 'c1', kind: 'hulp', name: 'Hulp', days: [1], tempo_pct: 50, cost_rate_cents: 2500, hours_hundredths: 0, hired_cents: 0 },
        { id: 'c2', kind: 'bedrijf', name: 'Grondwerken Van den Tuinbouwer', days: [], tempo_pct: 0, cost_rate_cents: 0, hours_hundredths: 400, hired_cents: 25000 },
      ],
      other_costs: [{ id: 'o1', description: 'Huur minigraver', quantity_hundredths: 100, unit_price_cents: 12500, vat_rate: 21 }],
      report: { notes: '', completed_on: null, signed_by: '' },
    },
    drawing: {
      areas: [{ type: 'lawn', points: [[0, 0], [12, 0], [12, 8], [0, 8]] }], elements: [{ kind: 'valvebox', x: 1, y: 1 }],
      heads: [{ nr: 1, x: 0, y: 0, r: 5, arc: 90, start: 0 }, { nr: 2, x: 12, y: 8, r: 5, arc: 90, start: 180 }],
    },
    locked: false, work_days: ['2026-12-14', '2026-12-15'],
    hours: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000b0101', user_id: owner.id, user_name: 'Eigenaar', work_date: '2026-12-12', start_time: '08:00', end_time: '09:30', break_minutes: 0, minutes: 90, kind: 'werk', step_id: '', note: '', editable: true }],
    materials: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000b0201', user_id: owner.id, user_name: 'Eigenaar', used_on: '2026-12-12', article_id: null, code: 'UD.KBI.20.12', description: 'Koppeling binnendraad 20 mm', unit: 'st', quantity_hundredths: 250, note: '', editable: true }],
    invoices: [],
    created_at: '2026-12-10T09:00:00Z',
    appointment_state: 'ander_moment',
    appointment: { state: 'ander_moment', response: { answer: 'ander_moment', name: 'Familie Van den Tuinbouwer', at: '2026-12-12T10:00:00Z', reason: 'Liever een week later, dan zijn we thuis.', current: true } },
    share: { active: true, url: 'https://example.com/app/afspraak#t=e2e-afspraak-token-123456', shared_at: '2026-12-11T09:00:00Z', viewed_at: '2026-12-12T09:30:00Z', sent_at: '2026-12-11T09:00:00Z', sent_to: 'klant@example.com' },
    photo_count: 1,
  }
}

const tinyPng = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==', 'base64')

/** Werkorders: list, one work order, staff and the timesheet. */
async function mockWorkOrders(page: Page): Promise<void> {
  const one = workOrder()
  await page.route('**/api/installation', (route) => route.fulfill({
    json: {
      today: '2026-12-14',
      work_orders: {
        counts: { today: 1, open: 7, unplanned: 3 },
        week: [
          { id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', number: 'WO-2026-0001', status: 'gepland', status_label: 'Gepland', title: 'Aanleg achtertuin', customer_name: 'Jan Tuin', address: 'Dorpsstraat 1, Nunspeet', assignee_name: 'Eigenaar', day: '2026-12-14', start_time: '08:00' },
          { id: '0193a1c2-7d4e-7f00-8a00-0000000b0002', number: 'WO-2026-0002', status: 'bezig', status_label: 'In uitvoering', title: 'Onderhoud beregening sportveld met een lange omschrijving', customer_name: '', address: '', assignee_name: null, day: '2026-12-16', start_time: null },
        ],
      },
      quotes: { count: 1, items: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', number: 'OF-2026-0003', title: 'Beregening voortuin', customer_name: 'Familie Proef', accepted_on: '2026-12-10' }] },
    },
  }))
  await page.route((url) => url.pathname.endsWith('/api/workorders'), (route) => route.fulfill({ json: { data: [one], total: 1, counts: { open: 0, gepland: 1, bezig: 0, gereed: 0, geannuleerd: 0, soon: 1, unlinked: 0 }, page: 1, per_page: 50 } }))
  await page.route((url) => /\/api\/workorders\/[0-9a-f-]{36}$/.test(url.pathname), (route) => route.fulfill({ json: one }))
  await page.route('**/api/workorder-staff', (route) => route.fulfill({ json: { data: [{ id: owner.id, name: 'Eigenaar' }] } }))
  await page.route((url) => /\/api\/workorders\/[0-9a-f-]{36}\/costing$/.test(url.pathname), (route) => route.fulfill({ json: costing }))
  await page.route((url) => /\/api\/workorders\/[0-9a-f-]{36}\/extras$/.test(url.pathname), (route) => route.fulfill({ json: extras }))
  await page.route((url) => /\/api\/workorder-sources\/(quotes|orders)$/.test(url.pathname), (route) => route.fulfill({ json: { data: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000b0501', number: 'O2026-0005', title: 'Aanleg beregening voortuin', customer_name: 'Familie Van den Tuinbouwer-Groenewoud', date: '2026-12-10' }] } }))
  await page.route((url) => url.pathname.endsWith('/api/workorders-results'), (route) => route.fulfill({ json: projectResults }))
  await page.route((url) => /\/api\/workorders\/[0-9a-f-]{36}\/photos$/.test(url.pathname), (route) =>
    route.fulfill({
      json: {
        data: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000b0301', work_order_id: one.id, kind: 'voor', caption: 'Achtertuin', customer_visible: true, width: 2, height: 2, taken_at: null, created_at: '2026-12-12T09:00:00Z', uploaded_by: { id: owner.id, name: 'Eigenaar' } }],
        max: 100, kinds: { voor: 'Voor', tijdens: 'Tijdens', oplevering: 'Oplevering' },
      },
    }),
  )
  await page.route((url) => /\/api\/workorders\/[0-9a-f-]{36}\/photos\/[0-9a-f-]{36}$/.test(url.pathname), (route) => route.fulfill({ body: tinyPng, contentType: 'image/png' }))
  await page.route((url) => url.pathname.endsWith('/api/my-day'), (route) =>
    route.fulfill({
      json: {
        date: '2026-12-14', today: '2026-12-14', all: false, next: null,
        items: [{ ...one, day_number: 1, total_days: 2, contact: 'Mevrouw Van den Tuinbouwer', phone: '0612345678', instructions: one.instructions, site_notes: null, photos: 1 }],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/public/tracking'), (route) => route.fulfill({ json: { number: 'IO2027-0001', company: 'AquaTech Service' } }))
  await page.route((url) => url.pathname.endsWith('/api/admin/dhl-tracking'), (route) => route.fulfill({ json: { key_set: false } }))
  await page.route((url) => url.pathname.endsWith('/delivery-locations'), (route) =>
    route.fulfill({
      json: {
        locations: [
          { id: '0193a1c2-7d4e-7f00-8a00-0000000f0201', name: 'Werkplaats', street: 'Loodsstraat 1', postcode: '8071 AB', city: 'Nunspeet', country: 'NL', contact_name: 'Kees', contact_phone: '0341-000000', extra_work_days: 0, is_default: true },
          { id: '0193a1c2-7d4e-7f00-8a00-0000000f0202', name: 'Opslag', street: 'Industrieweg 12', postcode: '8071 CD', city: 'Nunspeet', country: 'NL', contact_name: '', contact_phone: '', extra_work_days: 1, is_default: false },
        ],
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/public/appointment'), (route) =>
    route.fulfill({
      json: {
        appointment: {
          number: one.number, status: 'gepland', title: one.title, customer: one.customer_name, address: one.address, planned_date: '2099-12-14', start_time: '08:00', end_time: '16:00',
          days: 2, dates: ['2099-12-14', '2099-12-15'], quote_number: one.quote_number, appointment: { state: 'wacht', response: null }, today: '2026-12-12',
        },
        profile: { company_name: 'AquaTech Service', phone: '0341-000000', email: 'info@example.com', website: '' },
      },
    }),
  )
  await page.route((url) => url.pathname.endsWith('/api/worklog'), (route) =>
    route.fulfill({
      json: {
        from: '2026-12-01', to: '2026-12-12', hours: 1.5, hour_lines: 1, material_lines: 1, truncated: false,
        sheets: [{ name: 'Per medewerker', header: ['Medewerker', 'Uren'], rows: [['Eigenaar', 1.5]] }],
      },
    }),
  )
}

/** Mijn portaal (ADR 0083): one work order waiting for an answer, a quote, an invoice, a plan and a shared photo. */
async function mockPortal(page: Page): Promise<void> {
  const workOrder = {
    id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', number: 'WO-2026-0007', title: 'Aanleg beregening achtertuin met druppelleiding langs de borders', status: 'gepland',
    status_label: 'Gepland', planned_date: '2026-12-14', start_time: '08:00', end_time: '16:00', days: 2, appointment_state: 'wacht',
    location: 'l-aaaaaaaaaaaaaaaa', address: 'Dorpsstraat 1, 8071 AA Nunspeet', installer: 'Piet de Vries', quote_id: '0193a1c2-7d4e-7f00-8a00-0000000d0001',
    quote_number: 'O2026-0001', progress: { steps: 2, done: 1, pct: 50 }, completed_on: null,
  }
  await page.route((url) => url.pathname.endsWith('/api/portal'), (route) =>
    route.fulfill({
      json: {
        customer: { name: 'Jan Tuin' },
        contact: { company_name: 'AquaTech Service', address: 'Industrieweg 1, 8071 AA Nunspeet', email: 'info@example.com', phone: '0341-000000', website: '' },
        quotes: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000d0001', number: 'O2026-0001', status: 'verzonden', title: 'Beregening achtertuin', quote_date: '2026-12-01', valid_until: '2026-12-31', total_cents: 21780, open: true }],
        work_orders: [workOrder],
        invoices: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000e0001', number: 'F2026-0003', status: 'definitief', kind: 'factuur', invoice_date: '2026-12-02', due_date: '2026-12-16', total_cents: 12100 }],
        plans: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0001', title: 'Achtertuin', review_status: 'goedgekeurd', updated_at: '2026-11-30T10:00:00+01:00', address: 'Dorpsstraat 1, Nunspeet', summary: { areas: 4, sprinklers: 14 } }],
      },
    }),
  )
  await page.route((url) => /\/api\/portal\/workorders\/[0-9a-f-]{36}$/.test(url.pathname), (route) =>
    route.fulfill({
      json: {
        ...workOrder,
        appointment: {
          number: workOrder.number, status: 'gepland', title: workOrder.title, customer: 'Jan Tuin', address: 'Dorpsstraat 1, 8071 AA Nunspeet', planned_date: '2026-12-14',
          start_time: '08:00', end_time: '16:00', days: 2, dates: ['2026-12-14', '2026-12-15'], quote_number: 'O2026-0001', appointment: { state: 'wacht', response: null }, today: '2026-12-12',
        },
        steps: [{ title: 'Sleuven graven', phase: 'uitvoering', phase_label: 'Uitvoering', done: true }, { title: 'Leidingen leggen', phase: 'uitvoering', phase_label: 'Uitvoering', done: false }],
        design: { lawn_m2: 120, sprinklers: 14, zones: 3, pressure_bar: 3.5, flow_m3h: 1.8, main_pipe: '32 mm PE', level: '' },
        zones: [{ name: 'Zone 1 gazon voor', kind: 'gazon', parts: '6 sproeiers' }],
        materials: [{ code: 'KBI.20.12', description: 'Koppelstuk binnendraad', quantity_hundredths: 1200, unit: 'st' }],
        report: { notes: '', completed_on: '', signed_by: '' },
        photos: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000c0101', kind: 'voor', caption: 'Achtertuin voor de aanleg', taken_at: null, created_at: '2026-12-10T09:00:00+01:00' }],
      },
    }),
  )
  await page.route((url) => /\/api\/portal\/workorders\/[0-9a-f-]{36}\/photos\/[0-9a-f-]{36}$/.test(url.pathname), (route) => route.fulfill({ body: tinyPng, contentType: 'image/png' }))
  await page.route((url) => url.pathname.endsWith('/api/portal/invoices'), (route) =>
    route.fulfill({
      json: {
        online: true,
        invoices: [{
          id: '0193a1c2-7d4e-7f00-8a00-0000000e0001', number: 'F2026-0003', invoice_date: '2026-12-02', due_date: '2026-12-16', total_cents: 12100,
          outstanding_cents: 12100, status: 'definitief', overdue: false, paid_at: null, credited: false, payable: true,
        }],
      },
    }),
  )
  await page.route((url) => url.pathname === '/api/locations', (route) =>
    route.fulfill({
      json: {
        items: [{
          key: 'l-aaaaaaaaaaaaaaaa', address: 'Dorpsstraat 1, 8071 AA Nunspeet', customers: ['Familie De Vries'], installations: 2, completed: 1,
          photos: 5, requests: 2, open_requests: 1, last_completed_on: '2026-12-15', last_activity: '2026-12-15',
        }],
      },
    }),
  )
  await page.route((url) => /\/api\/locations\/l-[0-9a-f]{16}$/.test(url.pathname), (route) =>
    route.fulfill({
      json: {
        key: 'l-aaaaaaaaaaaaaaaa', address: 'Dorpsstraat 1, 8071 AA Nunspeet', customers: [{ name: 'Familie De Vries', customer_id: null }],
        installations: [{
          id: '0193a1c2-7d4e-7f00-8a00-0000000e0101', number: 'WO-2026-0007', status: 'gereed', status_label: 'Gereed', title: 'Beregening achtertuin',
          planned_date: '2026-12-10', completed_on: '2026-12-15', quote_number: 'O2026-0001',
          report: { notes: 'Alles getest, alle zones werken.', completed_on: '2026-12-15', signed_by: 'Jan Tuin' },
          design: { lawn_m2: 120, sprinklers: 14, zones: 3, pressure_bar: 3.5, flow_m3h: 1.8 },
          zones: [{ name: 'Zone 1 gazon voor', kind: 'gazon', parts: '6 sproeiers', flow_lph: 1424, pipe_m: 48.9, pressure_bar: 2.9, ok: true }],
          photos: [
            { id: '0193a1c2-7d4e-7f00-8a00-0000000c0101', kind: 'oplevering', caption: 'Na de aanleg', customer_visible: true, taken_at: null, created_at: '2026-12-15T10:00:00+01:00' },
            { id: '0193a1c2-7d4e-7f00-8a00-0000000c0102', kind: 'tijdens', caption: 'Leidingen gelegd', customer_visible: false, taken_at: null, created_at: '2026-12-14T10:00:00+01:00' },
          ],
          address: 'Dorpsstraat 1, 8071 AA Nunspeet', quote_id: '0193a1c2-7d4e-7f00-8a00-0000000d0001', plan_id: null, plan_title: '', installer: 'Ivo', assignee_name: 'Iris',
          materials: [{ code: 'KBI.20.12', description: 'Koppelstuk binnendraad 20 mm x 1/2 inch', unit: 'st', placed_hundredths: 1200 }],
        }],
        plans: [{ title: 'Achtertuin', work_order_number: 'WO-2026-0007' }],
        quotes: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000d0001', number: 'O2026-0001', status: 'akkoord', title: 'Beregening achtertuin', quote_date: '2026-12-01', total_cents: 261533 }],
        requests: [],
        materials: [{ code: 'KBI.20.12', description: 'Koppelstuk binnendraad 20 mm x 1/2 inch', unit: 'st', placed_hundredths: 1200 }],
      },
    }),
  )
  await page.route((url) => /\/api\/portal\/locations\/l-[0-9a-f]{16}$/.test(url.pathname), (route) =>
    route.fulfill({
      json: {
        key: 'l-aaaaaaaaaaaaaaaa', address: 'Dorpsstraat 1, 8071 AA Nunspeet',
        installations: [{
          ...workOrder, status: 'gereed', status_label: 'Gereed', address: 'Dorpsstraat 1, 8071 AA Nunspeet', completed_on: '2026-12-15', quote_id: null, quote_number: 'O2026-0001',
          plan_title: 'Achtertuin', report: { notes: 'Alles getest, alle zones werken.', completed_on: '2026-12-15', signed_by: 'Jan Tuin' },
          design: { lawn_m2: 120, sprinklers: 14, zones: 3, pressure_bar: 3.5, flow_m3h: 1.8, main_pipe: '32 mm PE', level: '' },
          zones: [{ name: 'Zone 1 gazon voor', kind: 'gazon', parts: '6 sproeiers' }, { name: 'Zone 2 borders', kind: 'druppel', parts: '40 m druppelleiding' }],
          photos: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000c0101', kind: 'na', caption: 'Na de aanleg', taken_at: null, created_at: '2026-12-15T15:00:00+01:00' }],
        }],
        plans: [{ title: 'Achtertuin', work_order_number: 'WO-2026-0007' }],
        quotes: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000d0001', number: 'O2026-0001', status: 'akkoord', title: 'Beregening achtertuin', quote_date: '2026-12-01' }],
        requests: [],
        materials: [{ code: 'KBI.20.12', description: 'Koppelstuk binnendraad 20 mm x 1/2 inch', unit: 'st', placed_hundredths: 1200 }, { code: '', description: 'Druppelleiding 16 mm', unit: 'm', placed_hundredths: 4000 }],
      },
    }),
  )
  await mockMeldingen(page)
}

/** Meldingen (ADR 0100): one urgent melding with a photo, for the portal and for staff. */
async function mockMeldingen(page: Page): Promise<void> {
  const summary = {
    id: '0193a1c2-7d4e-7f00-8a00-000000100001', number: 'M-2026-0001', customer_id: '0193a1c2-7d4e-7f00-8a00-000000000010', customer_name: 'Jan Tuin',
    kind: 'storing', kind_label: 'Storing', urgent: true, subject: 'Sproeier bij het terras blijft lekken na het uitzetten van de beregening',
    status: 'nieuw', status_label: 'Nieuw', work_order_id: null, created_at: '2026-12-12T09:00:00+01:00', updated_at: '2026-12-12T09:00:00+01:00',
    photo_count: 1, reply: '', address: 'Dorpsstraat 1, 8071 AA Nunspeet', location: 'l-aaaaaaaaaaaaaaaa', work_order_planned_date: null,
  }
  const detail = {
    ...summary, description: 'De sproeier bij het terras lekt al twee dagen.\nOok als de beregening uit staat.', address: 'Dorpsstraat 1, 8071 AA Nunspeet',
    phone: '0612345678', email: 'jan@example.com', preferred: 'Liefst dinsdag in de ochtend', installation_id: null, reply: '', handled_by_name: '', open: true,
    photos: [{ id: '0193a1c2-7d4e-7f00-8a00-000000100101', mime: 'image/jpeg', width: 800, height: 600, size_bytes: 1000, created_at: '2026-12-12T09:01:00+01:00' }],
  }
  await page.route((url) => url.pathname.endsWith('/api/portal/requests'), (route) => route.fulfill({ json: { items: [summary] } }))
  await page.route((url) => /\/api\/portal\/requests\/[0-9a-f-]{36}$/.test(url.pathname), (route) => route.fulfill({ json: detail }))
  await page.route((url) => url.pathname.endsWith('/api/service-requests'), (route) => route.fulfill({ json: { items: [summary], kinds: {}, statuses: {} } }))
  await page.route((url) => /\/api\/service-requests\/[0-9a-f-]{36}$/.test(url.pathname), (route) => route.fulfill({ json: { ...detail, note: 'Klant belt liever dan mailen.' } }))
  const seasonItems = [
    { key: 'voorjaar', title: 'Beregening weer opstarten', month: 3, day: 15, text: 'Het voorjaar komt eraan. Tijd om de beregening weer aan te zetten: wij controleren de leidingen, sproeiers en de besturing.' },
    { key: 'najaar', title: 'Beregening winterklaar maken', month: 10, day: 1, text: 'De eerste nachtvorst komt eraan. Laat de beregening op tijd winterklaar maken.' },
  ]
  await page.route((url) => url.pathname.endsWith('/api/portal/season'), (route) => route.fulfill({
    json: { reminders: [{ key: 'voorjaar', title: seasonItems[0]?.title, text: seasonItems[0]?.text, date: '2026-03-15' }], subscribed: true },
  }))
  await page.route((url) => url.pathname.endsWith('/api/admin/season-reminders'), (route) => route.fulfill({ json: { enabled: false, items: seasonItems } }))
  await page.route((url) => /\/api\/(portal\/requests|service-requests)\/[0-9a-f-]{36}\/photos\/[0-9a-f-]{36}$/.test(url.pathname), (route) => route.fulfill({ body: tinyPng, contentType: 'image/png' }))
}
