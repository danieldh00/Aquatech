import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { postcodeIn, type ClassQuote } from '@/api/shippingClasses'
import ClassShippingHint from '@/components/webshop/ClassShippingHint.vue'

/** The text of a mounted component with the non-breaking spaces of the euro format as plain spaces. */
function textOf(wrapper: { text: () => string }): string {
  return wrapper.text().replace(/\u00a0/g, ' ')
}

const base: ClassQuote = {
  active: true, class: { id: '00000000-0000-4000-8000-000000000001', name: 'Losse bulk' }, rate_cents: 3500, free_from_cents: 50000,
  free: false, remaining_cents: 40000, shipping_excl_cents: 3500, island: null, island_surcharge_cents: 0, total_excl_cents: 3500,
  delivery_possible: true, blocked_reason: null, blocked_articles: [],
}

describe('ClassShippingHint (Melding: TAK-0080)', () => {
  it('shows the class, the amount and what is left until free shipping', () => {
    const wrapper = mount(ClassShippingHint, { props: { quote: base, current: 3500 } })
    expect(textOf(wrapper)).toContain('Verzendklasse Losse bulk: € 35,00')
    expect(textOf(wrapper)).toContain('nog € 400,00 tot gratis verzending')
    expect(textOf(wrapper)).not.toContain('aangepast')
  })

  it('marks a typed amount as aangepast and asks to recalculate', async () => {
    const wrapper = mount(ClassShippingHint, { props: { quote: base, current: 2000 } })
    expect(textOf(wrapper)).toContain('aangepast')
    await wrapper.get('button').trigger('click')
    expect(wrapper.emitted('recalculate')).toHaveLength(1)
  })

  it('shows free shipping with the island surcharge and a blocked delivery', () => {
    const free = mount(ClassShippingHint, { props: { quote: { ...base, free: true, remaining_cents: null, island: 'Texel', island_surcharge_cents: 2500, total_excl_cents: 2500 }, current: 2500 } })
    expect(textOf(free)).toContain('gratis (vanaf € 500,00) + € 25,00 toeslag Waddeneilanden')
    const blocked = mount(ClassShippingHint, { props: { quote: { ...base, delivery_possible: false, blocked_reason: 'alleen_afhalen', blocked_articles: ['Grind'], total_excl_cents: 0 }, current: null } })
    expect(textOf(blocked)).toContain('Alleen afhalen: Grind kan niet bezorgd worden.')
    expect(blocked.find('button').exists()).toBe(false)
  })

  it('reads the postcode digits from an address text', () => {
    expect(postcodeIn('Dorpsstraat 1\n1792 AB Oosterend')).toBe('1792')
    expect(postcodeIn('Geen postcode')).toBeNull()
  })
})
