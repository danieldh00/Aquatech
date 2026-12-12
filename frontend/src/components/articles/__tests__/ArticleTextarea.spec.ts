import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import ArticleTextarea from '../ArticleTextarea.vue'

describe('ArticleTextarea', () => {
  it('updates v-model and passes the accessibility attributes', async () => {
    const wrapper = mount(ArticleTextarea, { props: { id: 'x', describedBy: 'x-hint', invalid: true, rows: 6, modelValue: 'a' } })
    const area = wrapper.get('textarea')
    expect(area.attributes('id')).toBe('x')
    expect(area.attributes('aria-describedby')).toBe('x-hint')
    expect(area.attributes('aria-invalid')).toBe('true')
    expect(area.attributes('rows')).toBe('6')
    await area.setValue('nieuw')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['nieuw'])
  })

  it('has defaults without invalid state', () => {
    const wrapper = mount(ArticleTextarea)
    expect(wrapper.get('textarea').attributes('rows')).toBe('4')
    expect(wrapper.get('textarea').attributes('aria-invalid')).toBeUndefined()
  })
})
