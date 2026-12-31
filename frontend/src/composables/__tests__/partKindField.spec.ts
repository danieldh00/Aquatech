import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { defineComponent, h, ref, type Ref } from 'vue'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'

import { fakeApi, owner } from '@/__tests__/fake-api'
import type { QuoteKind } from '@/api/quote-installation'
import { choosePart } from '@/part'
import { refreshSession, resetSessionForTests } from '@/session'

import { choiceField, useListAddress } from '../useListAddress'
import { partKindField, usePartKind } from '../usePartKind'

describe('partKindField', () => {
  let list: { kind: Ref<QuoteKind | ''>; status: Ref<string> }
  beforeEach(() => {
    resetSessionForTests()
    localStorage.clear()
  })

  it('keeps the menu entry of an open list on the part of now, and the kind in a link to share', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    choosePart('aquatechshop')
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/facturen', component: defineComponent({
      setup() {
        list = { kind: usePartKind(), status: ref('') }
        useListAddress({ status: choiceField(list.status, [{ value: 'open' }]), soort: partKindField(list.kind) })
        return () => h('div')
      },
    }) }] })
    await router.push('/facturen')
    mount({ render: () => h(RouterView) }, { global: { plugins: [router] } })
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/facturen')
    list.status.value = 'open'
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/facturen?status=open&soort=handel')

    choosePart('aquatechservice')
    await flushPromises()
    await router.push('/facturen')
    await flushPromises()
    expect(list.kind.value).toBe('installatie')
    choosePart('')
    await flushPromises()
    expect(router.currentRoute.value.query.soort).toBeUndefined()
    choosePart('aquatechshop')
    await flushPromises()
    await router.push('/facturen')
    await flushPromises()
    expect(list.kind.value).toBe('handel')
  })
})
