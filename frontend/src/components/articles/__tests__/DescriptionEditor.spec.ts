import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import DescriptionEditor from '../DescriptionEditor.vue'

describe('DescriptionEditor', () => {
  it.each([
    [0, '**Pomp** en slang'],
    [1, '## Pomp en slang'],
    [2, '* Pomp en slang'],
  ])('button %i puts its mark on the selection', async (button, expected) => {
    const wrapper = mount(DescriptionEditor, { props: { modelValue: 'Pomp en slang' } })
    wrapper.get('textarea').element.setSelectionRange(0, 4)
    await wrapper.findAll('button')[button]?.trigger('click')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([expected])
    expect(wrapper.find('.preview').exists()).toBe(true)
  })

  it('renders headings, bold text and lists in the preview', () => {
    const wrapper = mount(DescriptionEditor, { props: { modelValue: '## Kop\n\nEen **vette** regel\n\n* punt' } })
    expect(wrapper.get('h3').text()).toBe('Kop')
    expect(wrapper.get('strong').text()).toBe('vette')
    expect(wrapper.get('li').text()).toBe('punt')
  })
})
