import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiPager from '../UiPager.vue'

describe('UiPager', () => {
  it('is hidden when everything fits the smallest page size', () => {
    expect(mount(UiPager, { props: { total: 25 } }).find('nav').exists()).toBe(false)
  })

  it('shows the range', () => {
    const wrapper = mount(UiPager, { props: { total: 312, page: 1, pageSize: 25 } })
    expect(wrapper.get('.ui-pager__range').text()).toBe('1–25 van 312')
  })

  it('clamps the end of the range on the last page', () => {
    const wrapper = mount(UiPager, { props: { total: 312, page: 13, pageSize: 25 } })
    expect(wrapper.get('.ui-pager__range').text()).toBe('301–312 van 312')
  })

  it('disables previous on the first page and next on the last', () => {
    const first = mount(UiPager, { props: { total: 60, page: 1, pageSize: 25 } })
    expect(first.get('[aria-label="Vorige pagina"]').attributes('disabled')).toBeDefined()
    expect(first.get('[aria-label="Volgende pagina"]').attributes('disabled')).toBeUndefined()
    const last = mount(UiPager, { props: { total: 60, page: 3, pageSize: 25 } })
    expect(last.get('[aria-label="Volgende pagina"]').attributes('disabled')).toBeDefined()
  })

  it('emits the new page on next and previous', async () => {
    const wrapper = mount(UiPager, { props: { total: 60, page: 2, pageSize: 25 } })
    await wrapper.get('[aria-label="Volgende pagina"]').trigger('click')
    await wrapper.setProps({ page: 3 })
    await wrapper.get('[aria-label="Vorige pagina"]').trigger('click')
    expect(wrapper.emitted('update:page')).toEqual([[3], [2]])
  })

  it('resets to page 1 when the page size changes', async () => {
    const wrapper = mount(UiPager, { props: { total: 300, page: 4, pageSize: 25 } })
    await wrapper.get('select').setValue('50')
    expect(wrapper.emitted('update:pageSize')?.[0]).toEqual([50])
    expect(wrapper.emitted('update:page')?.[0]).toEqual([1])
  })


  it('goes to the last page when the page asked for is not there (Melding: TAK-0545)', async () => {
    const wrapper = mount(UiPager, { props: { total: 0, page: 9, pageSize: 25 } })
    expect(wrapper.emitted('update:page')).toBeUndefined()
    await wrapper.setProps({ total: 60 })
    expect(wrapper.emitted('update:page')).toEqual([[3]])
    expect(mount(UiPager, { props: { total: 60, page: 9, pageSize: 25 } }).emitted('update:page')).toEqual([[3]])
  })
})
