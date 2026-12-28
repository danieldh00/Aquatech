import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import PrijzenNaTeKijkenView from '@/views/PrijzenNaTeKijkenView.vue'

const first = '0193a1c2-7d4e-7f00-8a00-000000000001'
const second = '0193a1c2-7d4e-7f00-8a00-000000000002'
const rows = [
  { id: first, code: 'ATN.PF230V13A', name: 'Pompfilter', cost_cents: 2135, current_cents: 8292, proposed_cents: 8540, difference_pct: 3 },
  { id: second, code: 'UD.KBI.20.12', name: 'Koppeling', cost_cents: 100, current_cents: null, proposed_cents: 200, difference_pct: null },
]

/** Mounts the screen with these API answers; returns the wrapper and the calls made. */
async function mountWith(routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'price-proposals', component: PrijzenNaTeKijkenView },
      { path: '/artikelen/artikel/:id', name: 'article', component: { template: '<div />' } },
    ],
  })
  await router.push('/')
  await router.isReady()
  const wrapper = mount(PrijzenNaTeKijkenView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

beforeEach(() => signIn())

describe('PrijzenNaTeKijkenView (Melding: TAK-0165)', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists the proposals with current price, proposal and difference', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/price-proposals': [200, { data: rows, truncated: false }] })
    const text = wrapper.text()
    expect(text).toContain('ATN.PF230V13A')
    expect(text).toContain('85,40')
    expect(text).toContain('82,92')
    expect(text).toContain('+3,0%')
    expect(text).toContain('–')
    expect(wrapper.get('[data-testid="accept-selected"]').attributes('disabled')).toBeDefined()
    expect(text).not.toContain('grootste verschillen')
  })

  it('says when the server left rows out', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/price-proposals': [200, { data: rows, truncated: true }] })
    expect(wrapper.text()).toContain('Alleen de 2 grootste verschillen staan hier.')
  })

  it('accepts one row and dismisses a selection', async () => {
    const { wrapper, calls } = await mountWith({
      'GET /api/articles/price-proposals': [200, { data: rows, truncated: false }],
      'POST /api/articles/price-proposals/accept': [200, { changed: 1 }],
      'POST /api/articles/price-proposals/dismiss': [200, { changed: 2 }],
    })
    const rowButtons = wrapper.findAll('tbody button')
    await rowButtons[0]?.trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/articles/price-proposals/accept')).toMatchObject({ ids: [first] })
    expect(wrapper.text()).toContain('1 verkoopprijzen overgenomen.')

    await wrapper.get('.toolbar input[type="checkbox"]').setValue(true)
    expect(wrapper.text()).toContain('2 van 2 gekozen')
    await wrapper.get('[data-testid="dismiss-selected"]').trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/articles/price-proposals/dismiss')).toMatchObject({ ids: [first, second] })
    expect(wrapper.text()).toContain('2 voorstellen genegeerd.')

    await wrapper.get('.toolbar input[type="checkbox"]').setValue(true)
    await wrapper.get('.toolbar input[type="checkbox"]').setValue(false)
    expect(wrapper.text()).toContain('0 van 2 gekozen')
  })

  it('shows a readable message when the list cannot load or a decision fails', async () => {
    const failing = await mountWith({ 'GET /api/articles/price-proposals': [500, { message: 'Kapot' }] })
    expect(failing.wrapper.text()).toContain('De lijst kon niet worden geladen')
    failing.wrapper.unmount()

    const { wrapper } = await mountWith({
      'GET /api/articles/price-proposals': [200, { data: rows, truncated: false }],
      'POST /api/articles/price-proposals/accept': [403, { message: 'Geen recht' }],
    })
    await wrapper.findAll('tbody button')[0]?.trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('takes more than 1.000 proposals over in portions and shows the list in pages (Melding: TAK-0525)', async () => {
    const many = Array.from({ length: 1200 }, (_, index) => ({ id: `0193a1c2-7d4e-7f00-8a00-${String(index).padStart(12, '0')}`, code: `A.${String(index).padStart(4, '0')}`, name: 'Artikel', cost_cents: 100, current_cents: 200, proposed_cents: 300, difference_pct: 50 }))
    const { wrapper } = await mountWith({
      'GET /api/articles/price-proposals': [200, { data: many, truncated: false }],
      'POST /api/articles/price-proposals/accept': [200, { changed: 600 }],
    })
    expect(wrapper.findAll('tbody tr')).toHaveLength(100)
    // Sorting looks at the whole list, not at this page.
    const head = wrapper.findAll('thead button').find((button) => button.text().includes('Code'))
    await head?.trigger('click')
    await head?.trigger('click')
    expect(wrapper.get('tbody tr').text()).toContain('A.1199')

    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await wrapper.get('.toolbar input[type="checkbox"]').setValue(true)
    await wrapper.get('[data-testid="accept-selected"]').trigger('click')
    await flushPromises()
    const posts = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).filter(([, init]) => init?.method === 'POST').map(([, init]) => (JSON.parse(init?.body as string) as { ids: string[] }).ids.length)
    expect(posts).toEqual([1000, 200])
    expect(wrapper.text()).toContain('1200 verkoopprijzen overgenomen.')
    expect(wrapper.text()).toContain('0 van 1200 gekozen')
  })
})
