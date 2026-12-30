import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { WORK_ORDER_EDITOR, type WorkOrderEditor } from '../useWorkOrderEditor'
import WorkOrderNumber from '../WorkOrderNumber.vue'

describe('WorkOrderNumber', () => {
  // Melding: TAK-0602: the own error message took the place of the explanation of the field.
  it('is linked to the explanation of the field, and to the error next to it', async () => {
    const editor = { unreadableFields: new Map<string, string>() } as unknown as WorkOrderEditor
    const wrapper = mount(WorkOrderNumber, {
      props: { modelValue: 100, describedBy: 'hours-hint' },
      global: { provide: { [WORK_ORDER_EDITOR as symbol]: editor } },
    })
    const input = wrapper.get('input')
    expect(input.attributes('aria-describedby')).toBe('hours-hint')
    await input.setValue('abc')
    expect(input.attributes('aria-describedby')).toBe(`hours-hint ${wrapper.get('[role=alert]').attributes('id') ?? ''}`)
  })
})
