import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { card, customer as makeCustomer } from '@/__tests__/klanten-fixtures'
import { fakeApi, owner, routeFetcher, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import { pwaActions } from '../in-pwa'
import { pwaRoutes } from '../router'
import PwaCustomerNoteView from '../views/PwaCustomerNoteView.vue'
import PwaCustomerView from '../views/PwaCustomerView.vue'

const customerId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const justin = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const daan = '0193a1c2-7d4e-7f00-8a00-0000000000a2'
const noteId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'

const customer = { ...makeCustomer(1, 'Familie Jansen'), id: customerId }
const note = { id: noteId, customer_id: customerId, customer_name: 'Familie Jansen', kind: 'gesprek', kind_label: 'Gesprek', body: 'Wil sproeier zone 3 verplaatsen', author_name: 'Daan', for_user_id: justin, for_name: 'Justin', status: 'nieuw', status_label: 'Nieuw', created_at: '2026-12-22T10:12:00Z', handled_at: null, handled_by_name: null }

async function signIn(rights: string[], routes: Routes, modules: Record<string, boolean> = {}, init: RequestInit[] = []) {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights.filter((right) => !right.startsWith('mobiel.')), ...rights], modules }] }))
  const calls: string[] = []
  document.cookie = 'XSRF-TOKEN=test'
  const fetcher = routeFetcher(routes, calls)
  vi.stubGlobal('fetch', (input: RequestInfo | URL, request?: RequestInit) => {
    if (request !== undefined) init.push(request)
    return fetcher(input, request)
  })
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push(`/klanten/${customerId}/notitie`)
  await router.isReady()
  return { router, calls }
}

const baseRoutes: Routes = {
  [`GET /api/customers/${customerId}`]: [200, card(customer)],
  'GET /api/customer-notes/colleagues': [200, { users: [{ id: justin, name: 'Justin' }, { id: daan, name: 'Daan' }], default_id: justin }],
}

function bodyOf(request: RequestInit | undefined): string {
  return typeof request?.body === 'string' ? request.body : ''
}

function stubSpeech(transcript: string | null): void {
  if (transcript === null) {
    vi.stubGlobal('SpeechRecognition', undefined)
    vi.stubGlobal('webkitSpeechRecognition', undefined)
    return
  }
  const spoken: string = transcript
  class FakeRecognition {
    lang = ''
    interimResults = false
    onresult: ((event: { results: { transcript: string }[][] }) => void) | null = null
    onend: (() => void) | null = null
    start(): void {
      this.onresult?.({ results: [[{ transcript: spoken }]] })
      this.onend?.()
    }

    stop(): void {
      this.onend?.()
    }
  }
  vi.stubGlobal('SpeechRecognition', FakeRecognition)
}

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
  pwaActions.value = []
})

describe('PwaCustomerNoteView', () => {
  it('asks nothing when the part is switched off', async () => {
    stubSpeech(null)
    const { router, calls } = await signIn(['mobiel.app', 'mobiel.klanten'], baseRoutes, { 'pwa-klantnotities': false })
    const wrapper = mount(PwaCustomerNoteView, { props: { id: customerId }, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('geen toegang')
    expect(calls).toEqual([])
  })

  it('hides the microphone where the browser cannot recognise speech, and typing saves with an idempotency key', async () => {
    stubSpeech(null)
    const sent: RequestInit[] = []
    const { router } = await signIn(['mobiel.app', 'mobiel.klanten'], { ...baseRoutes, [`POST /api/customers/${customerId}/notes`]: [201, note] }, {}, sent)
    const wrapper = mount(PwaCustomerNoteView, { props: { id: customerId }, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Inspreken')
    expect(wrapper.text()).toContain('Familie Jansen')
    // Justin (the default of the setting) is chosen first.
    expect(wrapper.findAll('[role="radio"]').find((chip) => chip.text() === 'Justin')?.attributes('aria-checked')).toBe('true')

    await wrapper.find('textarea').setValue('Dinsdag 14u langs')
    expect(pwaActions.value[0]?.label).toBe('Opslaan en melden')
    pwaActions.value[0]?.run?.()
    await flushPromises()

    const post = sent.find((request) => request.method === 'POST')
    expect(JSON.parse(bodyOf(post))).toEqual({ kind: 'gesprek', body: 'Dinsdag 14u langs', for_user_id: justin })
    expect((post?.headers as Record<string, string>)['Idempotency-Key']).toMatch(/^[0-9a-f-]{36}$/)
    expect(router.currentRoute.value.name).toBe('pwa-customer')
  })

  it('fills the same field by speech, which stays editable, and Niemand sends no colleague', async () => {
    stubSpeech('Wil een offerte voor zone 3')
    const sent: RequestInit[] = []
    const { router } = await signIn(['mobiel.app', 'mobiel.klanten'], { ...baseRoutes, [`POST /api/customers/${customerId}/notes`]: [201, note] }, {}, sent)
    const wrapper = mount(PwaCustomerNoteView, { props: { id: customerId }, global: { plugins: [router] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Inspreken')?.trigger('click')
    expect((wrapper.find('textarea').element as HTMLTextAreaElement).value).toBe('Wil een offerte voor zone 3')

    await wrapper.find('textarea').setValue('Wil een offerte voor zone 3 en 4')
    await wrapper.findAll('[role="radio"]').find((chip) => chip.text() === 'Klacht')?.trigger('click')
    await wrapper.findAll('[role="radio"]').find((chip) => chip.text() === 'Niemand')?.trigger('click')
    pwaActions.value[0]?.run?.()
    await flushPromises()

    expect(JSON.parse(bodyOf(sent.find((request) => request.method === 'POST')))).toEqual({ kind: 'klacht', body: 'Wil een offerte voor zone 3 en 4', for_user_id: null })
  })

  it('does not save an empty note', async () => {
    stubSpeech(null)
    const sent: RequestInit[] = []
    const { router } = await signIn(['mobiel.app', 'mobiel.klanten'], baseRoutes, {}, sent)
    const wrapper = mount(PwaCustomerNoteView, { props: { id: customerId }, global: { plugins: [router] } })
    await flushPromises()
    await wrapper.find('textarea').setValue('   ')
    expect(pwaActions.value[0]?.disabled).toBe(true)
    pwaActions.value[0]?.run?.()
    await flushPromises()
    expect(sent.some((request) => request.method === 'POST')).toBe(false)
  })
})

describe('PwaCustomerView with customer notes', () => {
  it('shows the banner and the notes and handles one', async () => {
    stubSpeech(null)
    const handled = { ...note, status: 'afgehandeld', status_label: 'Afgehandeld', handled_by_name: 'Justin' }
    const { router, calls } = await signIn(['mobiel.app', 'mobiel.klanten'], {
      ...baseRoutes,
      [`GET /api/customers/${customerId}/notes`]: [200, { notes: [note] }],
      [`POST /api/customer-notes/${noteId}/handle`]: [200, handled],
    })
    await router.push(`/klanten/${customerId}`)
    const wrapper = mount(PwaCustomerView, { props: { id: customerId }, global: { plugins: [router] } })
    await flushPromises()

    expect(wrapper.text()).toContain('1 open klantnotitie')
    expect(wrapper.text()).toContain('Wil sproeier zone 3 verplaatsen')
    expect(wrapper.text()).toContain('Notitie')
    await wrapper.findAll('button').find((button) => button.text() === 'Afhandelen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/customer-notes/${noteId}/handle`)
    expect(wrapper.text()).not.toContain('1 open klantnotitie')
    expect(wrapper.text()).toContain('Afgehandeld')
  })

  it('shows no notes card while the part is off', async () => {
    stubSpeech(null)
    const { router, calls } = await signIn(['mobiel.app', 'mobiel.klanten'], baseRoutes, { 'pwa-klantnotities': false })
    await router.push(`/klanten/${customerId}`)
    const wrapper = mount(PwaCustomerView, { props: { id: customerId }, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Klantnotities')
    expect(calls.some((call) => call.includes('/notes'))).toBe(false)
  })
})
