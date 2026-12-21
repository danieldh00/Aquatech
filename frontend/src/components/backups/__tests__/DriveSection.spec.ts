import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { DriveBackup } from '@/api/backups'

import GoogleDriveTerugView from '@/views/koppelingen/GoogleDriveTerugView.vue'

import GoogleDriveView from '../DriveSection.vue'

function drive(changes: Partial<DriveBackup> = {}, state: Partial<DriveBackup['state']> = {}): DriveBackup {
  return {
    configured: true,
    connected: true,
    enabled: true,
    client_id: 'app.apps.googleusercontent.com',
    secret_set: true,
    redirect_uri: '',
    default_redirect: 'https://example.com/app/beheer/koppelingen/google-drive/terug',
    effective_redirect: 'https://example.com/app/beheer/koppelingen/google-drive/terug',
    folder_name: 'Back-ups AquaTech',
    keep_days: 30,
    scope: 'https://www.googleapis.com/auth/drive.file',
    state: {
      account: 'beheer@example.com',
      folder_name: 'Back-ups AquaTech',
      connected_at: '2026-12-01T10:00:00Z',
      connected_by: 'Beheerder',
      last_ok_at: '2026-12-12T03:00:00Z',
      last_fail_at: '',
      needs_reconnect: false,
      redirect_changed: false,
      uploaded: [{ name: 'aquatech-20261212-030000.dump.enc', size: 2_500_000, at: '2026-12-12T03:00:00Z' }],
      events: [{ at: '2026-12-12T03:00:00Z', ok: true, kind: 'upload', message: '1 back-up geüpload.', source: 'automatisch' }],
      ...state,
    },
    ...changes,
  }
}

async function mountView(component: typeof GoogleDriveView, routes: Routes, path = '/back-ups') {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/drive/terug', name: 'google-drive-return', component: GoogleDriveTerugView },
      { path: '/back-ups', name: 'backups', component: GoogleDriveView },
    ],
  })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, fetchSpy, router }
}

function calls(fetchSpy: ReturnType<typeof vi.spyOn>): [string, RequestInit | undefined][] {
  return fetchSpy.mock.calls as [string, RequestInit | undefined][]
}

describe('DriveSection', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the connection, the files on Drive and the log, never the secret', async () => {
    const { wrapper } = await mountView(GoogleDriveView, { 'GET /api/admin/backups/drive': [200, { drive: drive() }] })
    expect(wrapper.text()).toContain('beheer@example.com')
    expect(wrapper.text()).toContain('aquatech-20261212-030000.dump.enc')
    expect(wrapper.text()).toContain('1 back-up geüpload.')
    const secret = wrapper.findAll('input').filter((input) => input.attributes('type') === 'password')
    expect(secret.every((input) => (input.element as HTMLInputElement).value === '')).toBe(true)
  })

  it('asks to connect again after the take-over from the old app', async () => {
    const { wrapper } = await mountView(GoogleDriveView, { 'GET /api/admin/backups/drive': [200, { drive: drive({}, { redirect_changed: true, needs_reconnect: true }) }] })
    expect(wrapper.text()).toContain('Opnieuw verbinden')
    expect(wrapper.text().toLowerCase()).toContain('terugkeeradres')
  })

  it('saves the settings without a new secret', async () => {
    const { wrapper, fetchSpy } = await mountView(GoogleDriveView, {
      'GET /api/admin/backups/drive': [200, { drive: drive({ connected: false }) }],
      'PUT /api/admin/backups/drive': [200, { drive: drive({ connected: false, keep_days: 14 }) }],
    })
    const keep = wrapper.findAll('input').find((input) => input.attributes('inputmode') === 'numeric' || input.attributes('type') === 'number')
    await keep?.setValue('14')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const put = calls(fetchSpy).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ client_secret: '', keep_days: 14, folder_name: 'Back-ups AquaTech' })
    expect(wrapper.text()).toContain('zijn opgeslagen')
  })

  it('starts an upload with Nu uploaden', async () => {
    const { wrapper, fetchSpy } = await mountView(GoogleDriveView, {
      'GET /api/admin/backups/drive': [200, { drive: drive() }],
      'POST /api/admin/backups/drive/sync': [202, { queued: true }],
    })
    await wrapper.findAll('button').find((button) => button.text() === 'Nu uploaden')?.trigger('click')
    await flushPromises()
    expect(calls(fetchSpy).some(([url, init]) => init?.method === 'POST' && url.includes('/drive/sync'))).toBe(true)
    expect(wrapper.text()).toContain('Het uploaden is gestart')
  })
})

describe('DriveSection scrolling', () => {
  afterEach(() => {
    // jsdom has no scrollIntoView: the test adds it, so remove it again.
    Reflect.deleteProperty(Element.prototype, 'scrollIntoView')
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('scrolls into view when opened with #drive', async () => {
    const scroll = vi.fn()
    Element.prototype.scrollIntoView = scroll
    await mountView(GoogleDriveView, { 'GET /api/admin/backups/drive': [200, { drive: drive() }] }, '/back-ups#drive')
    expect(scroll).toHaveBeenCalledTimes(1)
  })
})

describe('GoogleDriveTerugView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('hands code and state to the API and goes back to Google Drive', async () => {
    const { fetchSpy, router } = await mountView(GoogleDriveTerugView, {
      'POST /api/admin/backups/drive/callback': [200, { drive: drive() }],
    }, '/drive/terug?state=abc&code=xyz')
    const post = calls(fetchSpy).find(([, init]) => init?.method === 'POST')
    expect(JSON.parse(post?.[1]?.body as string)).toEqual({ state: 'abc', code: 'xyz', error: null })
    expect(router.currentRoute.value.name).toBe('backups')
    expect(router.currentRoute.value.query.drive).toBe('verbonden')
  })

  it('shows an error without a state', async () => {
    const { wrapper, fetchSpy } = await mountView(GoogleDriveTerugView, {}, '/drive/terug?code=xyz')
    expect(wrapper.text()).toContain('geen geldige aanmelding')
    expect(calls(fetchSpy)).toHaveLength(0)
  })
})
