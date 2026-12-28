import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, routeFetcher, stubFetch } from '@/__tests__/fake-api'
import { duration, uploadBackup, type BackupHostState, type RestoreSources } from '@/api/backupRestore'
import { createApiClient } from '@/api/http'
import { refreshSession, resetSessionForTests } from '@/session'

import BackupRestoreCard from '../BackupRestoreCard.vue'
import BackupScheduleCard from '../BackupScheduleCard.vue'
import RecordRestoreCard from '../RecordRestoreCard.vue'
import RestoreLossCard from '../RestoreLossCard.vue'

const ID = '0193a1c2-7d4e-7f00-8a00-0000000000aa'

function host(): BackupHostState {
  return {
    configured: true,
    schedule: { fullDay: 0, fullTime: '02:00', incrementalTime: '02:00', keepChains: 4, testEnabled: true, testDay: 0, testTime: '04:30' },
    backups: {
      chains: [{ id: '20261213-020000', backups: [{ id: '20261213-020000/20261213-020000-volledig', kind: 'volledig', made_at: '2026-12-13T01:00:00Z', size: 9000 }] }],
      last: { state: 'geslaagd', message: 'Volledige back-up gemaakt.', kind: 'volledig', seconds: 40, at: '2026-12-13T01:00:40Z' },
      space: null,
      summarize_wal: true,
      checked_at: '2026-12-13T09:00:00Z',
    },
    pending: null,
    restore: null,
  }
}

function sources(): RestoreSources {
  return {
    configured: true,
    server: [{ name: 'hub-20261214-031500.dump.enc', size: 2000, made_at: '2026-12-14T02:15:00Z' }],
    chains: host().backups.chains,
    uploads: [],
    drive: { connected: true, files: [{ id: 'f-dump', name: 'hub-20261214-031500.dump.enc', size: 2000, made_at: '2026-12-14T02:15:00Z', hmac: true }], error: '', fetch: null },
    pending: null,
    restore: null,
    chunk_bytes: 4,
    max_bytes: 4294967296,
  }
}

function bodies(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown[] {
  return (fetchSpy.mock.calls as [string, RequestInit | undefined][])
    .filter(([, init]) => init?.method === method && typeof init.body === 'string')
    .map(([, init]) => JSON.parse(init?.body as string))
}

describe('back-up restore', () => {
  beforeEach(() => {
    // jsdom has no modal dialogs: open and close by the attribute.
    HTMLDialogElement.prototype.showModal = function showModal(this: HTMLDialogElement) { this.setAttribute('open', '') }
    HTMLDialogElement.prototype.close = function close(this: HTMLDialogElement) { this.removeAttribute('open') }
  })

  afterEach(() => {
    resetSessionForTests()
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists what was lost in a restore, with the number of lines and an Excel file', async () => {
    const row = { id: ID, label: 'W-1007', detail: 'Testklant', amount_cents: 12_100, at: '2026-12-14T10:00:00Z' }
    const calls = stubFetch({
      'GET /api/admin/backups/restore/loss': [200, { report: { restored_at: '2026-12-14T12:00:00Z', backup: 'x', kinds: [
        { key: 'bestellingen', title: 'Bestellingen', advice: 'Neem contact op.', count: 12, rows: [row] },
        { key: 'facturen', title: 'Definitieve facturen', advice: 'Maak opnieuw.', count: 0, rows: [] },
      ] } }],
    })
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const restore = { state: 'geslaagd', step: 'klaar', request_id: ID, source: 'server', backup: 'x', started_at: '2026-12-14T11:58:00Z', finished_at: '2026-12-14T12:00:00Z', message: '', safety_backup: '', previous_schema: 'hub_voor_herstel_20261214_130000', steps: [] }
    const wrapper = mount(RestoreLossCard, { props: { restore } })
    await flushPromises()
    expect(wrapper.text()).toContain('Bestellingen: 12')
    expect(wrapper.text()).toContain('W-1007, Testklant')
    expect(wrapper.text()).toContain('alle 12 staan in het Excel-bestand')
    expect(wrapper.text()).not.toContain('Definitieve facturen')
    expect(wrapper.text()).toContain('Exporteer naar Excel')

    const before = calls.length
    const none = mount(RestoreLossCard, { props: { restore: null } })
    await flushPromises()
    expect(none.text()).toBe('')
    expect(calls).toHaveLength(before)
  })

  it('uploads a file in pieces and finishes with its hmac', async () => {
    const calls: string[] = []
    const client = createApiClient({
      readCookies: () => 'XSRF-TOKEN=test',
      fetcher: routeFetcher({
        'POST /api/admin/backups/restore/uploads': [201, { id: ID, chunk_bytes: 4 }],
        [`PUT /api/admin/backups/restore/uploads/${ID}?offset=0`]: [200, { size: 4 }],
        [`PUT /api/admin/backups/restore/uploads/${ID}?offset=4`]: [200, { size: 8 }],
        [`PUT /api/admin/backups/restore/uploads/${ID}?offset=8`]: [200, { size: 10 }],
        [`POST /api/admin/backups/restore/uploads/${ID}/finish`]: [201, { upload: { name: `${ID}.dump.enc`, size: 10, uploaded_at: '2026-12-17T10:00:00Z', hmac: true, label: 'hub.dump.enc' } }],
      }, calls),
    })
    const progress: number[] = []
    const done = await uploadBackup(new File(['Salted__ab'], 'hub.dump.enc'), new File([`${'a'.repeat(64)}\n`], 'hub.dump.enc.hmac'), (sent) => progress.push(sent), client)
    expect(done.hmac).toBe(true)
    expect(progress).toEqual([4, 8, 10])
    expect(calls.filter((call) => call.startsWith('PUT'))).toHaveLength(3)
  })

  it('formats durations', () => {
    expect(duration(0)).toBe('')
    expect(duration(42)).toBe('42 s')
    expect(duration(251)).toBe('4 min 11 s')
    expect(fakeApi({})).toBeDefined()
  })

  it('saves the schedule and starts a full backup', async () => {
    stubFetch({
      'PUT /api/admin/backups/schedule': [200, { schedule: { ...host().schedule, fullDay: 6 } }],
      'POST /api/admin/backups/run': [202, { queued: true, id: ID }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(BackupScheduleCard, { props: { host: host() }, attachTo: document.body })
    expect(wrapper.text()).toContain('13-12-2026')
    await wrapper.get('select').setValue('6')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies(fetchSpy, 'PUT')[0]).toEqual({ ...host().schedule, fullDay: 6 })
    expect(wrapper.text()).toContain('opgeslagen')

    const full = wrapper.findAll('button').find((button) => button.text() === 'Nu volledige back-up')
    await full?.trigger('click')
    await flushPromises()
    expect(bodies(fetchSpy, 'POST')).toContainEqual({ kind: 'volledig' })
    expect(wrapper.emitted('changed')).toHaveLength(2)
  })

  it('restores the whole database only after the password and the word', async () => {
    stubFetch({
      'GET /api/admin/backups/restore/sources': [200, sources()],
      'POST /api/admin/backups/restore': [202, { queued: true, id: ID }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Back-ups op Google Drive')
    const restore = wrapper.findAll('button').find((button) => button.text().startsWith('Volledig terugzetten'))
    expect(restore?.attributes('disabled')).toBeDefined()

    await wrapper.get('select').setValue('server|hub-20261214-031500.dump.enc')
    await restore?.trigger('click')
    await flushPromises()
    const dialog = wrapper.get('dialog')
    expect(dialog.text()).toContain('Gekozen back-up: Nachtelijke back-up: 14 dec 2026')
    const submit = dialog.findAll('button').find((button) => button.text() === 'Terugzetten')
    const inputs = dialog.findAll('input')
    await inputs[0]?.setValue('password')
    expect(submit?.attributes('disabled')).toBeDefined()
    await inputs[1]?.setValue('TERUGZETTEN')
    await dialog.get('form').trigger('submit')
    await flushPromises()
    expect(bodies(fetchSpy, 'POST')).toContainEqual({ source: 'server', name: 'hub-20261214-031500.dump.enc', password: 'password', confirm: 'TERUGZETTEN' })
    expect(wrapper.text()).toContain('Het terugzetten is gestart')
  })

  it('keeps showing the chosen older backup when the older ones are hidden again', async () => {
    const server = Array.from({ length: 12 }, (_, index) => {
      const day = String(26 - index)
      return { name: `hub-202612${day}-031500.dump.enc`, size: 2000, made_at: `2026-12-${day}T02:15:00Z` }
    })
    stubFetch({ 'GET /api/admin/backups/restore/sources': [200, { ...sources(), server }] })
    const wrapper = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    const all = wrapper.get('input[type="checkbox"]')
    await all.setValue(true)
    await wrapper.get('select').setValue('server|hub-20261215-031500.dump.enc')
    await all.setValue(false)
    const select = wrapper.get('select').element
    expect(select.selectedOptions[0]?.text).toContain('15 dec 2026')
    expect(wrapper.get('select').text()).not.toContain('16 dec 2026')
    await wrapper.findAll('button').find((button) => button.text().startsWith('Openen om records'))?.trigger('click')
    expect(wrapper.get('dialog').text()).toContain('15 dec 2026')
  })

  it('keeps following a restore after a check that failed', async () => {
    vi.useFakeTimers()
    try {
      const running = { ...sources(), pending: { id: ID, action: 'terugzetten', requested_at: '2026-12-14T09:00:00Z', by: 'Beheerder' } } satisfies RestoreSources
      const answers: (() => Response)[] = [
        () => Response.json(running),
        () => Response.json({ message: 'down' }, { status: 503 }),
        () => Response.json(sources()),
      ]
      const fetcher = vi.fn(() => Promise.resolve((answers.shift() ?? (() => Response.json(sources())))()))
      vi.stubGlobal('fetch', fetcher)
      const wrapper = mount(BackupRestoreCard, { attachTo: document.body })
      await flushPromises()
      expect(fetcher).toHaveBeenCalledTimes(1)
      await vi.advanceTimersByTimeAsync(5000)
      await flushPromises()
      expect(fetcher).toHaveBeenCalledTimes(2)
      await vi.advanceTimersByTimeAsync(5000)
      await flushPromises()
      expect(fetcher).toHaveBeenCalledTimes(3)
      wrapper.unmount()
    } finally {
      vi.useRealTimers()
    }
  })

  it('compares a record and puts it back', async () => {
    stubFetch({
      'GET /api/admin/backups/records': [200, {
        source: { state: 'open', backup: 'hub-20261214-031500.dump.enc', opened_at: '2026-12-17T09:00:00Z', expires_at: '2026-12-17T13:00:00Z', message: '', note: '' },
        available: true,
        pending: null,
        kinds: [{ key: 'klanten', label: 'Klant' }],
      }],
      'GET /api/admin/backups/records/klanten?q=jansen': [200, { records: [{ id: ID, title: 'Jansen Tuinen', subtitle: 'oud@example.test', live: true }] }],
      [`GET /api/admin/backups/records/klanten/${ID}`]: [200, { record: { id: ID, title: 'Jansen Tuinen', live: true, fields: [{ field: 'email', backup: 'oud@example.test', current: 'nieuw@example.test' }], children: [], locked: '' } }],
      [`POST /api/admin/backups/records/klanten/${ID}`]: [200, { restored: true, created: false }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(RecordRestoreCard, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('input[type="search"]').setValue('jansen')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Vergelijken')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('nieuw@example.test')

    await wrapper.findAll('button').find((button) => button.text() === 'Terugzetten')?.trigger('click')
    await flushPromises()
    const dialog = wrapper.get('dialog')
    await dialog.get('input').setValue('password')
    await dialog.get('form').trigger('submit')
    await flushPromises()
    expect(bodies(fetchSpy, 'POST')).toContainEqual({ password: 'password' })
    expect(wrapper.text()).toContain('Jansen Tuinen is teruggezet.')
  })
})
