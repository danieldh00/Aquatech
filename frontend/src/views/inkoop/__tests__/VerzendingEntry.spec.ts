import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import VerzendingEntry from '../VerzendingEntry.vue'

vi.mock('../VerzendingView.vue', () => ({ __esModule: true, default: { render: () => h('p', 'inkoopzending') } }))
vi.mock('../../webshop/VerkoopzendingView.vue', () => ({ __esModule: true, default: { render: () => h('p', 'verkoopzending') } }))

/** Mounts the entry at the given address and returns its text once the lazy child is in. */
async function textAt(path: string): Promise<string> {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/zendingen/:id', component: VerzendingEntry }] })
  await router.push(path)
  const wrapper = mount(VerzendingEntry, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper.text()
}

describe('VerzendingEntry', () => {
  it('shows the purchase shipment by default and the sales shipment with ?soort=verkoop', async () => {
    expect(await textAt('/zendingen/nieuw')).toBe('inkoopzending')
    expect(await textAt('/zendingen/nieuw?soort=verkoop')).toBe('verkoopzending')
  })
})
