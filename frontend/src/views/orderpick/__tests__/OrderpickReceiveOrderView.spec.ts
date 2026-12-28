import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn } from '@/__tests__/fake-api'

import OrderpickReceiveOrderView from '../OrderpickReceiveOrderView.vue'

const orderId = '11111111-1111-4111-8111-111111111111'
const lineId = '22222222-2222-4222-8222-222222222222'

afterEach(() => {
  vi.unstubAllGlobals()
  localStorage.clear()
})

/** Melding: TAK-0530. The app writes 1250 as "1.250" and 1,5 with a comma, so that is how a quantity is typed. */
it('reads a typed quantity as the rest of the app does, and refuses what it cannot read', async () => {
  await signIn()
  document.cookie = 'XSRF-TOKEN=test'
  const sent: unknown[] = []
  const line = { id: lineId, code: 'A', name: 'Slang', unit: 'm', supplier_sku: '', location: 'A-01', ordered: '1250', received: '0', open: '1250', scan_codes: [] }
  vi.stubGlobal('fetch', vi.fn((url: string, init?: RequestInit) => {
    if (init?.method === 'POST') {
      sent.push(JSON.parse(init.body as string))
      return Promise.resolve(new Response(JSON.stringify({ number: 'IO-1', pieces: '1250', lines: 1, complete: true })))
    }
    if (url.includes('photos')) return Promise.resolve(new Response(JSON.stringify({ data: [] })))
    return Promise.resolve(new Response(JSON.stringify({ order: { id: orderId, number: 'IO-1', supplier_name: 'L', supplier_reference: '', expected_on: null, ordered_at: null, line_count: 1, open_quantity: '1250', partial: false, lines: [line] } })))
  }))
  const page = { template: '<div />' }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/r', name: 'orderpick-receive', component: page }, { path: '/o', name: 'orderpick', component: page }, { path: '/r/:id', component: page }] })
  await router.push(`/r/${orderId}`)
  const wrapper = mount(OrderpickReceiveOrderView, { global: { plugins: [router] } })
  await flushPromises()
  const field = () => wrapper.get<HTMLInputElement>('input.op-qty')
  const ok = () => wrapper.findAll('button').find((button) => button.text() === 'OK')

  expect(field().attributes('type')).toBe('text')
  await field().setValue('12a')
  expect(wrapper.text()).toContain('Geen geldig getal.')
  expect(ok()?.attributes('disabled')).toBeDefined()
  await field().setValue('1,5')
  expect(field().element.value).toBe('1,5')
  await wrapper.get('button[aria-label="Eén meer"]').trigger('click')
  expect(field().element.value).toBe('2,5')
  await field().setValue('1.250')
  expect(field().element.value).toBe('1.250')
  await ok()?.trigger('click')
  await wrapper.findAll('button').find((button) => button.text() === 'Ontvangst boeken')?.trigger('click')
  await flushPromises()
  expect(sent).toEqual([expect.objectContaining({ lines: [expect.objectContaining({ line_id: lineId, quantity: '1250' })] })])
  wrapper.unmount()
})
