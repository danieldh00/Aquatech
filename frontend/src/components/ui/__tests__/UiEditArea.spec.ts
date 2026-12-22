import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { h } from 'vue'

import { signIn } from '@/__tests__/fake-api'

import { COLLAPSIBLE_CARDS } from '../collapsible-cards'
import UiButton from '../UiButton.vue'
import UiCard from '../UiCard.vue'
import UiEditArea from '../UiEditArea.vue'
import UiTable from '../UiTable.vue'

function area() {
  return mount(UiEditArea, {
    props: { right: 'voorraad.bewerken', note: true },
    global: { provide: { [COLLAPSIBLE_CARDS as symbol]: { enabled: true, openAllToken: 0 } } },
    slots: { default: () => h(UiCard, { title: 'Locatie' }, () => [h('input', { name: 'location' }), h(UiButton, null, () => 'Opslaan')]) },
  })
}

describe('UiEditArea', () => {
  beforeEach(() => signIn(['voorraad.inzien']))

  it('disables everything inside without the right and says so, while a card still opens', async () => {
    const wrapper = area()
    expect(wrapper.get('fieldset').attributes('disabled')).toBeDefined()
    expect(wrapper.get('[role="note"]').text()).toContain('Alleen inzien')
    const toggle = wrapper.get('.ui-card__toggle')
    expect(toggle.element.tagName).toBe('SPAN')
    const before = toggle.attributes('aria-expanded')
    await toggle.trigger('keydown', { key: 'Enter' })
    expect(wrapper.get('.ui-card__toggle').attributes('aria-expanded')).not.toBe(before)
  })

  it('changes nothing for someone with the right', async () => {
    await signIn(['voorraad.inzien', 'voorraad.bewerken'])
    const wrapper = area()
    expect(wrapper.get('fieldset').attributes('disabled')).toBeUndefined()
    expect(wrapper.find('[role="note"]').exists()).toBe(false)
    expect(wrapper.get('.ui-card__toggle').element.tagName).toBe('BUTTON')
  })
})

describe('UiTable', () => {
  it('leaves out a column whose data the role may not see', async () => {
    const columns = [{ key: 'name', label: 'Artikel' }, { key: 'cost', label: 'Kostprijs', right: 'gegevens.inkoopprijzen' }]
    const headers = () => mount(UiTable, { props: { columns, rows: [], rowKey: () => '' } }).findAll('th').map((cell) => cell.text())
    await signIn(['artikelen.inzien'])
    expect(headers().join()).not.toContain('Kostprijs')
    await signIn(['artikelen.inzien', 'gegevens.inkoopprijzen'])
    expect(headers().join()).toContain('Kostprijs')
  })
})
