import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { settingsMap } from '@/__tests__/settings-fixtures'

import MicrosoftMailView from '../MicrosoftMailView.vue'

const SESSION = 'a'.repeat(32)

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(MicrosoftMailView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

function calls(fetchSpy: ReturnType<typeof vi.spyOn>): [string, RequestInit | undefined][] {
  return fetchSpy.mock.calls as [string, RequestInit | undefined][]
}

const login = { id: SESSION, userCode: 'ABCD-EFGH', verificationUri: 'https://microsoft.com/devicelogin', expiresIn: 900, interval: 5 }

describe('MicrosoftMailView', () => {
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('sends a test mail to the own address and shows where the mail settings come from', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'GET /api/admin/mail': [200, { source: 'settings', delivery: 'graph', import: { at: '2026-12-12T10:00:00Z', complete: true, secret: 'imported' } }],
      'POST /api/admin/mail/test': [202, { message: 'Testmail in de wachtrij gezet naar beheer@example.test.', source: 'settings' }],
    })
    expect(wrapper.text()).toContain('De mail gaat via de gegevens van deze koppeling.')
    expect(wrapper.text()).toContain('Overgenomen uit de oude app op 12 dec 2026.')
    expect(wrapper.text()).toContain('Afzender')
    expect(wrapper.text()).not.toContain('Anthropic')
    await button(wrapper, 'Testmail sturen').trigger('click')
    await flushPromises()
    expect(calls(fetchSpy).some(([url, init]) => url.endsWith('/api/admin/mail/test') && init?.method === 'POST')).toBe(true)
    expect(wrapper.text()).toContain('Testmail in de wachtrij gezet')
  })

  it('shows until when the secret works, warns in the last month and asks for an unknown date', async () => {
    vi.useFakeTimers({ now: new Date('2026-12-28T10:00:00Z'), toFake: ['Date'] })
    const text = async (until: string | null) => {
      const { wrapper } = await mountWith({
        'GET /api/admin/settings': [200, { data: { ...settingsMap, mailGraphSecretUntil: { type: 'text', value: until ?? '', default: '', set: until !== null, hint: null, min: null, max: 10, options: [] } } }],
        'GET /api/admin/mail': [200, { source: 'settings', secret_until: until, delivery: 'graph', import: null }],
      })
      expect(wrapper.get('input[type="date"]').element).toHaveProperty('value', until ?? '')
      return wrapper.text()
    }
    expect(await text('2027-12-12')).toContain('Het clientgeheim is geldig tot 12 december 2027.')
    expect(await text('2027-12-12')).not.toContain('op tijd opnieuw in')
    expect(await text('2027-01-10')).toContain('op tijd opnieuw in')
    expect(await text(null)).toContain('is niet bekend')
  })

  it('warns when the server only logs mail', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'GET /api/admin/mail': [200, { source: 'settings', delivery: 'log', import: null }],
    })
    expect(wrapper.text()).toContain('De server verstuurt nu geen mail')
  })

  it('says on a test stand which mail really goes', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'GET /api/admin/mail': [200, { source: 'settings', delivery: 'test', import: null }],
    })
    expect(wrapper.text()).toContain('Alleen mail die iemand zelf met een knop verstuurt')
    expect(wrapper.text()).not.toContain('De server verstuurt nu geen mail')
  })

  it('sets up automatically: shows the Microsoft code, polls, and reports the organisation', async () => {
    vi.useFakeTimers()
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'GET /api/admin/mail': [200, { source: 'none', delivery: 'log', import: null }],
      'POST /api/admin/mail/graph-setup': [200, login],
      [`POST /api/admin/mail/graph-setup/${SESSION}/poll`]: [200, { status: 'done', tenantId: 't', clientId: 'c', expiresAt: '2027-12-14T10:00:00Z', organization: 'Voorbeeld BV' }],
    })
    await wrapper.get('input[type="email"]').setValue('info@voorbeeld.nl')
    await button(wrapper, 'Automatisch inrichten met Microsoft').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('ABCD-EFGH')
    expect(wrapper.get('a[href="https://microsoft.com/devicelogin"]').attributes('rel')).toContain('noopener')
    const start = calls(fetchSpy).find(([url]) => url.endsWith('/api/admin/mail/graph-setup'))
    expect(JSON.parse(typeof start?.[1]?.body === 'string' ? start[1].body : 'null')).toEqual({ from: 'info@voorbeeld.nl' })

    await vi.advanceTimersByTimeAsync(5000)
    await flushPromises()
    expect(wrapper.text()).toContain('Ingesteld voor Voorbeeld BV')
    expect(wrapper.text()).not.toContain('ABCD-EFGH')
  })

  it('shows the readable refusal of Microsoft', async () => {
    vi.useFakeTimers()
    const { wrapper } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'GET /api/admin/mail': [200, { source: 'none', delivery: 'log', import: null }],
      'POST /api/admin/mail/graph-setup': [200, login],
      [`POST /api/admin/mail/graph-setup/${SESSION}/poll`]: [200, { status: 'denied', message: 'Er is beheerderstoestemming nodig.' }],
    })
    await button(wrapper, 'Automatisch inrichten met Microsoft').trigger('click')
    await flushPromises()
    await vi.advanceTimersByTimeAsync(5000)
    await flushPromises()
    expect(wrapper.text()).toContain('Er is beheerderstoestemming nodig.')
  })
})
