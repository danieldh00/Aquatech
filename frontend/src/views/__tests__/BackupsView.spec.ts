import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { BackupsOverview } from '@/api/backups'

import BackupsView from '../BackupsView.vue'

function overview(changes: Partial<BackupsOverview['server']> = {}): BackupsOverview {
  return {
    server: {
      configured: true,
      readable: true,
      latest_name: 'aquatech-20261212-030000.dump.enc',
      latest_at: '2026-12-12T02:00:00Z',
      age_hours: 3,
      stale: false,
      stale_hours: 36,
      last_success_at: '2026-12-12T02:00:05Z',
      items: [
        { name: 'aquatech-20261212-030000.dump.enc', schema: 'aquatech', made_at: '2026-12-12T02:00:00Z', size: 2_500_000, hmac: true },
        { name: 'aquatech-20261211-030000.dump.enc', schema: 'aquatech', made_at: '2026-12-11T02:00:00Z', size: 2_400_000, hmac: true },
      ],
      ...changes,
    },
    drive: { connected: true, enabled: true, needs_reconnect: false, last_ok_at: '2026-12-12T03:00:00Z', last_fail_at: '', failing: false },
    check: {
      enabled: true,
      day: 0,
      time: '04:30',
      next_at: '2026-12-13T03:30:00Z',
      runs: [{
        state: 'geslaagd',
        trigger: 'schema',
        started_at: '2026-12-06T03:30:00Z',
        finished_at: '2026-12-06T03:31:00Z',
        files: [{ name: 'aquatech-20261206-030000.dump.enc', size: 10, drive_size: 10, local: true, match: true, message: 'Gelijk.' }],
        message: 'De kopie op Drive is gelijk aan de server.',
      }],
    },
    restore_test: null,
  }
}

/** `hash` opens a tab: '#drive' holds the check of the Drive copy. */
async function mountWith(routes: Routes, hash = '') {
  stubFetch({ 'GET /api/admin/backups/drive': [200, { drive: {} }], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'backups', component: BackupsView },
    ],
  })
  await router.push({ path: '/', hash })
  await router.isReady()
  const wrapper = mount(BackupsView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, fetchSpy, router }
}

function bodyOf(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  return call?.[1]?.body === undefined ? undefined : JSON.parse(call[1].body as string)
}

describe('BackupsView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists the server back-ups and the last check', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/backups': [200, overview()] })
    expect(wrapper.text()).toContain('aquatech-20261212-030000.dump.enc')
    expect(wrapper.text()).toContain('aquatech-20261211-030000.dump.enc')
    expect(wrapper.text()).toContain('3 uur geleden')
  })

  it('does not present the last copy as current when Google Drive is not connected (TAK-0346)', async () => {
    const drive = { connected: false, enabled: false, needs_reconnect: false, last_ok_at: '2026-12-12T03:00:00Z', last_fail_at: '', failing: false }
    const { wrapper } = await mountWith({ 'GET /api/admin/backups': [200, { ...overview(), drive }] })
    expect(wrapper.text()).toContain('Er gaat nu geen kopie naar Google Drive.')
    expect(wrapper.text()).not.toContain('Laatst gelukt:')
  })

  it('splits the page into tabs and opens the Google Drive tab from the hash (TAK-0316)', async () => {
    const { wrapper, router } = await mountWith({
      'GET /api/admin/backups': [200, overview()],
      'GET /api/admin/backups/drive': [200, { drive: {} }],
    })
    const tabs = wrapper.findAll('[role="tab"]').map((button) => button.text())
    expect(tabs).toEqual(['Overzicht', 'Terugzetten', 'Hersteltest', 'Google Drive'])
    expect(wrapper.find('#drive').exists()).toBe(false)
    await router.replace({ name: 'backups', hash: '#drive' })
    await flushPromises()
    expect(wrapper.find('#drive').exists()).toBe(true)
    expect(wrapper.find('[role="tab"][aria-selected="true"]').text()).toBe('Google Drive')
  })

  it('shows the restore test written by the server task, or that it has not run yet', async () => {
    const { wrapper: never } = await mountWith({ 'GET /api/admin/backups': [200, overview()] })
    expect(never.text()).toContain('Nog niet gedraaid')
    never.unmount()

    const answer = { ...overview(), restore_test: {
      state: 'waarschuwing',
      started_at: '2026-12-13T03:30:00Z',
      finished_at: '2026-12-13T03:41:00Z',
      backup_name: 'hub-20261213-031500.dump.enc',
      backup_at: '2026-12-13T02:15:00Z',
      message: 'Teruggezet, maar: 1 tabel(len) met een afwijkend aantal rijen.',
      checks: [{ name: 'Gebruikers aanwezig', ok: true }, { name: 'Rijtellingen binnen de marge van productie', ok: false }],
      tables: { backup: 80, production: 80 },
      migrations: { backup: 300, production: 300 },
    } }
    const { wrapper } = await mountWith({ 'GET /api/admin/backups': [200, answer] })
    expect(wrapper.text()).toContain('Hersteltest van de back-up')
    expect(wrapper.text()).toContain('Waarschuwing')
    expect(wrapper.text()).toContain('hub-20261213-031500.dump.enc')
    expect(wrapper.text()).toContain('✓ Gebruikers aanwezig')
    expect(wrapper.text()).toContain('✗ Rijtellingen binnen de marge van productie')
  })

  it('shows the disk usage of the server and warns when little is free', async () => {
    const { wrapper: never } = await mountWith({ 'GET /api/admin/backups': [200, overview()] })
    expect(never.text()).toContain('Nog geen meting')
    never.unmount()

    const answer = { ...overview(), disk: {
      checked_at: '2026-12-16T05:15:00Z', free_pct: 21, total_mb: 40_960, used_mb: 32_358, images: 14,
      parts: [{ name: 'Docker (images, containers, volumes)', mb: 12_288 }, { name: 'Logs (/var/log)', mb: 300 }],
    } }
    const { wrapper } = await mountWith({ 'GET /api/admin/backups': [200, answer] })
    expect(wrapper.text()).toContain('Schijfruimte van de server')
    expect(wrapper.text()).toContain('21% vrij')
    expect(wrapper.text()).toContain('Updates stoppen onder 20% vrij')
    expect(wrapper.text()).toContain('Docker (images, containers, volumes): 12,0 GB')
    expect(wrapper.text()).toContain('Logs (/var/log): 300 MB')
  })

  it('downloads the restore test as Excel', async () => {
    const answer = { ...overview(), restore_test: {
      state: 'geslaagd', started_at: '2026-12-13T03:30:00Z', finished_at: '2026-12-13T03:41:00Z', backup_name: 'hub.dump.enc',
      backup_at: '2026-12-13T02:15:00Z', message: '', checks: [{ name: 'Gebruikers aanwezig', ok: true }],
      tables: { backup: 80, production: 80 }, migrations: { backup: 300, production: 300 },
    } }
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/backups': [200, answer],
      'GET /api/admin/backups/restore-test/export': [200, 'x'],
    })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect((fetchSpy.mock.calls as [string][]).map(([url]) => url)).toContain('/api/admin/backups/restore-test/export')
  })

  it('warns when the last back-up is too old', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/backups': [200, overview({ age_hours: 80, stale: true })] })
    expect(wrapper.text()).toContain('3 dagen geleden')
    expect(wrapper.find('[role="alert"], .ui-alert').exists()).toBe(true)
  })

  it('shows the results of the Drive check on the Google Drive tab', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/backups': [200, overview()] }, '#drive')
    expect(wrapper.text()).toContain('De kopie op Drive is gelijk aan de server.')
  })

  it('saves the schedule of the check', async () => {
    const answer = overview()
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/backups': [200, answer],
      'PUT /api/admin/backups/check': [200, { check: { ...answer.check, day: 3 } }],
    }, '#drive')
    const form = wrapper.findAll('form').find((candidate) => candidate.text().includes('Elke week controleren'))
    if (form === undefined) throw new Error('check form missing')
    await form.get('select').setValue('3')
    await form.trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({ enabled: true, day: 3, time: '04:30' })
  })

  it('starts a check right away', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/backups': [200, overview()],
      'POST /api/admin/backups/check/run': [202, { queued: true }],
    }, '#drive')
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Nu controleren')
    await button?.trigger('click')
    await flushPromises()
    const calls = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).map(([url, init]) => `${init?.method ?? 'GET'} ${url}`)
    expect(calls.some((call) => call.startsWith('POST') && call.includes('/api/admin/backups/check/run'))).toBe(true)
  })
})
