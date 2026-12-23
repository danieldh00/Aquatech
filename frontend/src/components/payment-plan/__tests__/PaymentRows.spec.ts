import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ref } from 'vue'

import { newRow, type RowForm } from '../payment-rows'
import PaymentRows from '../PaymentRows.vue'

const MOMENTS = [{ key: 'akkoord', name: 'Bij akkoord', own: false }, { key: 'oplevering', name: 'Na oplevering', own: false }]

async function eventsAfterAcceptance(dates: boolean): Promise<string[]> {
  const rows = ref<RowForm[]>([newRow([])])
  const wrapper = mount(PaymentRows, { props: { modelValue: rows.value, moments: MOMENTS, dates } })
  await wrapper.get('select').setValue('akkoord')
  return rows.value[0]?.events.map((event) => event.type) ?? []
}

/** The request at the acceptance mails itself in an own schedule (Melding: TAK-0402). */
describe('PaymentRows', () => {
  it('adds the automatic mail to the acceptance in a schedule, not on a quote', async () => {
    expect(await eventsAfterAcceptance(false)).toEqual(['mail'])
    expect(await eventsAfterAcceptance(true)).toEqual([])
  })
})
