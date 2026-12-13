import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import EersteStartView from '../EersteStartView.vue'

const stub = { template: '<div />' }

async function mountView(routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/inloggen', name: 'login', component: stub },
      { path: '/eerste-start', name: 'first-start', component: EersteStartView },
    ],
  })
  await router.push('/eerste-start')
  const wrapper = mount(EersteStartView, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

async function fill(wrapper: ReturnType<typeof mount>) {
  const inputs = wrapper.findAll('input')
  const values = ['de-code', 'Daniël', 'eigenaar@example.com', 'een lang genoeg wachtwoord', 'een lang genoeg wachtwoord']
  for (const [index, value] of values.entries()) await inputs[index]?.setValue(value)
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('EersteStartView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('goes to the sign-in page when the first start is closed', async () => {
    const { router, wrapper } = await mountView({ 'GET /api/setup': [200, { data: { open: false } }] })
    expect(router.currentRoute.value.name).toBe('login')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('creates the owner and sends the user to sign in', async () => {
    const { calls, router, wrapper } = await mountView({
      'GET /api/setup': [200, { data: { open: true } }],
      'POST /api/setup': [201, { data: { created: true } }],
    })
    await fill(wrapper)
    expect(calls).toContain('POST /api/setup')
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('shows a wrong setup code at the field and stays', async () => {
    const { router, wrapper } = await mountView({
      'GET /api/setup': [200, { data: { open: true } }],
      'POST /api/setup': [422, { message: 'De setupcode klopt niet.', errors: { code: ['De setupcode klopt niet.'] } }],
    })
    await fill(wrapper)
    expect(wrapper.text()).toContain('De setupcode klopt niet.')
    expect(router.currentRoute.value.name).toBe('first-start')
  })
})
