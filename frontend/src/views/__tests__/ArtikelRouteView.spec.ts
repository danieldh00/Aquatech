import { flushPromises, mount } from '@vue/test-utils'
import { h } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import ArtikelRouteView from '../ArtikelRouteView.vue'

vi.mock('../ArtikelNieuwView.vue', () => ({ __esModule: true, default: { render: () => h('p', 'nieuw-scherm') } }))
vi.mock('../ArtikelView.vue', () => ({ __esModule: true, default: { render: () => h('p', 'artikel-scherm') } }))

describe('ArtikelRouteView', () => {
  it('shows the new-article page for id "nieuw" and the article screen otherwise', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/artikelen/artikel/:id', name: 'article', component: ArtikelRouteView }] })
    await router.push('/artikelen/artikel/nieuw')
    const wrapper = mount(ArtikelRouteView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toBe('nieuw-scherm')
    await router.replace('/artikelen/artikel/0193a1c2-7d4e-7f00-8a00-0000000000a9')
    await flushPromises()
    expect(wrapper.text()).toBe('artikel-scherm')
  })
})
