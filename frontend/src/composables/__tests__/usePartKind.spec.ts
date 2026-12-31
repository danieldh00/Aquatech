import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { defineComponent, h, nextTick } from 'vue'
import { fakeApi, owner } from '@/__tests__/fake-api'
import { choosePart } from '@/part'
import { refreshSession, resetSessionForTests } from '@/session'
import { usePartKind } from '../usePartKind'

describe('usePartKind', () => {
  beforeEach(() => {
    resetSessionForTests()
    localStorage.clear()
  })

  it('starts on the kind of the chosen part, follows a new choice and leaves an own choice alone', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    choosePart('aquatechshop')
    const wrapper = mount(defineComponent({
      setup() {
        const kind = usePartKind()
        return () => h('button', { onClick: () => { kind.value = 'handel' } }, kind.value)
      },
    }))
    expect(wrapper.text()).toBe('handel')
    choosePart('aquatechservice')
    await nextTick()
    expect(wrapper.text()).toBe('installatie')
    await wrapper.trigger('click')
    expect(wrapper.text()).toBe('handel')
    choosePart('')
    await nextTick()
    expect(wrapper.text()).toBe('')
  })
})
