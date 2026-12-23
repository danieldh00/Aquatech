import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import type { Visma } from '@/api/visma'

import VismaKoppelingView from '../VismaKoppelingView.vue'

const visma: Visma = {
  configured: true, environment: 'sandbox', connected: false, pending: 0, held: 0, failed: 0, categories: [],
  settings: {
    articles: {}, terms_of_payment_id: '', auto_sync: false, since: '', company_name: '', environment: '', connected_at: '', connected_by: '', paused: false,
    parts: { invoices: true, credits: true, customers: true }, scopes: '',
  },
  parts: [{ key: 'invoices', label: 'Facturen' }],
  app: { client_id: 'oud', environment: 'sandbox', redirect_uri: '', secret_set: false, default_redirect: '' },
  overview: { scopes: [], parts: [], not_done: '' },
}

async function mountWith(routes: Routes) {
  stubFetch({ 'GET /api/visma': [200, visma], 'GET /api/visma/log': [200, { items: [], next: null }], ...routes })
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: VismaKoppelingView }, { path: '/visma', name: 'visma-settings', component: VismaKoppelingView }] })
  await router.push('/')
  const wrapper = mount(VismaKoppelingView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

beforeEach(() => signIn())

describe('VismaKoppelingView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('keeps typed fields of the other blocks when pausing (Melding: TAK-0394)', async () => {
    const wrapper = await mountWith({ 'PUT /api/visma/controls': [200, { ...visma, settings: { ...visma.settings, paused: true } }] })
    const since = wrapper.get('input[type="date"]')
    const client = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'oud')
    await since.setValue('2026-12-01')
    await client?.setValue('nieuw')
    await wrapper.findAll('input[type="checkbox"]')[0]?.setValue(true)
    await flushPromises()
    expect(wrapper.text()).toContain('Koppeling gepauzeerd.')
    expect((since.element as HTMLInputElement).value).toBe('2026-12-01')
    expect((client?.element as HTMLInputElement).value).toBe('nieuw')
  })

  it('puts a tick back when saving it fails', async () => {
    const wrapper = await mountWith({ 'PUT /api/visma/controls': [500, { message: 'Kapot' }] })
    const boxes = wrapper.findAll('input[type="checkbox"]')
    await boxes[0]?.setValue(true)
    await flushPromises()
    await boxes[1]?.setValue(false)
    await flushPromises()
    expect((boxes[0]?.element as HTMLInputElement).checked).toBe(false)
    expect((boxes[1]?.element as HTMLInputElement).checked).toBe(true)
  })
})
