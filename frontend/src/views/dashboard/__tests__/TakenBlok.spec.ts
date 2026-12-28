import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { stubFetch } from '@/__tests__/fake-api'
import { openTasks } from '@/api/tasks'

import TakenBlok from '../TakenBlok.vue'

const id = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const failed = {
  key: 'mail-factuur', title: 'Factuur niet aangekomen', count: 1, route: '/facturen',
  items: [{ label: 'F2026-0001 · Jan Tuin', meta: 'De server weigerde het adres', route: `/facturen/${id}`, resend: `factuur/${id}`, to: 'jan@example.nl' }],
}
const other = { key: 'werkorders-afronden', title: 'Werkorders afronden', count: 1, route: '/werkorders', items: [{ label: 'WO2026-0001', meta: '', route: '/werkorders/1' }] }

describe('TakenBlok', () => {
  let restoreDialog: () => void

  beforeEach(() => {
    openTasks.tasks = []
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('sends an undelivered mail again only after a yes, and reads the tasks again', async () => {
    const calls = stubFetch({ 'GET /api/tasks': [200, { tasks: [failed, other] }], [`POST /api/tasks/mail/factuur/${id}`]: [204, null] })
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:all(.*)*', component: { render: () => null } }] })
    const wrapper = mount(TakenBlok, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()

    const buttons = wrapper.findAll('.task-resend')
    expect(buttons).toHaveLength(1)
    await buttons[0]?.trigger('click')
    expect(calls).toEqual(['GET /api/tasks'])
    expect(wrapper.get('dialog').text()).toContain('F2026-0001 · Jan Tuin gaat opnieuw naar jan@example.nl, met de standaardtekst')

    await wrapper.findAll('dialog button').find((button) => button.text() === 'Versturen')?.trigger('click')
    await flushPromises()
    expect(calls).toEqual(['GET /api/tasks', `POST /api/tasks/mail/factuur/${id}`, 'GET /api/tasks'])
  })
})
