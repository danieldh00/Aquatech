import { describe, expect, it } from 'vitest'
import { defineComponent, h } from 'vue'
import { mount } from '@vue/test-utils'

import { isAbortError, useLeaveSignal } from '../useLeaveSignal'

describe('useLeaveSignal', () => {
  it('aborts when the component unmounts', () => {
    let signal: AbortSignal | undefined
    const wrapper = mount(
      defineComponent({
        setup() {
          signal = useLeaveSignal()
          return () => h('div')
        },
      }),
    )
    expect(signal?.aborted).toBe(false)
    wrapper.unmount()
    expect(signal?.aborted).toBe(true)
  })

  it('recognises an abort error', () => {
    expect(isAbortError(new DOMException('x', 'AbortError'))).toBe(true)
    expect(isAbortError(new Error('x'))).toBe(false)
  })
})
