import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { SeriesVariants } from '@/api/specifications'

import ArticleMissingVariants from '../ArticleMissingVariants.vue'

const groupId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const newId = '0193a1c2-7d4e-7f00-8a00-0000000a0009'
const skippedId = '0193a1c2-7d4e-7f00-8a00-0000000d0001'

function open(found: SeriesVariants | null) {
  const wrapper = mount(ArticleMissingVariants, {
    props: { groupId, modelValue: found, 'onUpdate:modelValue': (value: SeriesVariants | null) => wrapper.setProps({ modelValue: value }) },
  })
  return wrapper
}

describe('ArticleMissingVariants (TAK-0639)', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('adds a missing variant, and remembers and takes back what is not stocked', async () => {
    const row = { id: newId, code: 'NIEUW-DW-0-55', name: 'Ebara DW 0,55', label: 'DW 0,55', new: true, values: {} }
    const calls = stubFetch({
      [`POST /api/articles/${groupId}/series-variants`]: [201, { row }],
      [`POST /api/articles/${groupId}/unstocked-variants`]: [201, { id: skippedId, name: 'DW 1,1' }],
      [`DELETE /api/articles/${groupId}/unstocked-variants/${skippedId}`]: [204, null],
    })
    const wrapper = open({
      missing: [{ name: 'DW 0,55', source: 'serie.pdf', doubt: '' }, { name: 'DW 0,37 KIT', source: 'serie.pdf', doubt: 'Lijkt op "0,37 kW".' }, { name: 'DW 1,1', source: 'serie.pdf', doubt: '' }],
      unstocked: [],
    })
    expect(wrapper.text()).toContain('3 varianten uit deze PDF staan nog niet in het systeem')
    expect(wrapper.text()).toContain('Lijkt op "0,37 kW".')
    expect(wrapper.findAll('.ui-pill')).toHaveLength(1)

    await wrapper.get('button[aria-label="DW 0,55 toevoegen"]').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('added')).toEqual([[row]])
    expect(wrapper.text()).toContain('DW 0,55 is toegevoegd.')
    expect(wrapper.text()).toContain('2 varianten uit deze PDF staan')

    await wrapper.get('button[aria-label="DW 1,1 niet voeren"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('1 variant wordt niet gevoerd')
    await wrapper.get('button[aria-label="DW 1,1 toch voeren"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('niet gevoerd')
    expect(wrapper.text()).toContain('Uit PDF serie.pdf')
    expect(wrapper.find('button[aria-label="DW 1,1 toevoegen"]').exists()).toBe(true)
    expect(calls).toHaveLength(3)
  })

  it('keeps the variant in the list when adding fails, and shows nothing when nothing is missing', async () => {
    stubFetch({ [`POST /api/articles/${groupId}/series-variants`]: [422, { message: 'Er is al een subartikel met deze waarde.', errors: { name: ['Er is al een subartikel met deze waarde.'] } }] })
    const wrapper = open({ missing: [{ name: 'DW 0,55', source: 'serie.pdf', doubt: '' }], unstocked: [] })
    await wrapper.get('button[aria-label="DW 0,55 toevoegen"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Er is al een subartikel met deze waarde.')
    expect(wrapper.text()).toContain('1 variant uit deze PDF staat')
    expect(wrapper.emitted('added')).toBeUndefined()

    await wrapper.setProps({ modelValue: { missing: [], unstocked: [] } })
    expect(open(null).find('section').exists()).toBe(false)
    expect(open({ missing: [], unstocked: [] }).find('section').exists()).toBe(false)
  })
})
