import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { movementsPath } from '@/api/stock'
import { saveFile } from '@/utils/save-file'

import MutatiesView from '../MutatiesView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const page = { data: [], total: 0, page: 1, per_page: 50 }

describe('MutatiesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.clearAllMocks()
  })

  it('downloads the Excel with the chosen period and kind, not one page', async () => {
    const calls = stubFetch({
      [`GET ${movementsPath()}`]: [200, page],
      'GET /api/stock/movements/export?kind=correctie&from=2026-12-01': [200, { x: 1 }],
    })
    const wrapper = mount(MutatiesView, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('select').setValue('correctie')
    await wrapper.get('input[type="date"]').setValue('2026-12-01')
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/stock/movements/export?kind=correctie&from=2026-12-01')
    expect(saveFile).toHaveBeenCalledTimes(1)
  })

  it('shows a readable error when the export fails', async () => {
    stubFetch({ [`GET ${movementsPath()}`]: [200, page] })
    const wrapper = mount(MutatiesView, { attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(saveFile).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('konden niet worden geladen')
  })
})
