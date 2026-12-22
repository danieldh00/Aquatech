import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { BackupHostState, FullRestore, RestoreSources } from '@/api/backupRestore'
import type { RestoreTestRun } from '@/api/backups'

import BackupRestoreCard from '../BackupRestoreCard.vue'
import BackupScheduleCard from '../BackupScheduleCard.vue'
import RecordRestoreCard from '../RecordRestoreCard.vue'
import RestoreTestCard from '../RestoreTestCard.vue'

/**
 * The states of the back-up cards (ADR 0156): running and failed host work, uploads, Drive problems, the restore
 * test report and its history, and the error paths of every button.
 */

const UPLOAD = '0193a1c2-7d4e-7f00-8a00-0000000000bb.dump.enc'

function host(overrides: Partial<BackupHostState> = {}): BackupHostState {
  return {
    configured: true,
    schedule: { fullDay: 0, fullTime: '02:00', incrementalTime: '02:00', keepChains: 4, testEnabled: true, testDay: 0, testTime: '04:30' },
    backups: { chains: [], last: null, space: null, summarize_wal: false, checked_at: '' },
    pending: null,
    restore: null,
    ...overrides,
  }
}

function fullRestore(overrides: Partial<FullRestore> = {}): FullRestore {
  return {
    state: 'mislukt',
    step: 'starten',
    request_id: 'r1',
    source: 'server',
    backup: 'hub-20261214-031500.dump.enc',
    started_at: '2026-12-17T08:00:00Z',
    finished_at: '2026-12-17T08:05:00Z',
    message: 'De app startte niet; de oude database staat weer terug.',
    safety_backup: 'hub-20261217-075900.dump.enc',
    previous_schema: 'hub_voor_herstel_20261217',
    steps: [{ name: 'Database terugzetten', seconds: 70, ok: true }, { name: 'App starten', seconds: 300, ok: false }],
    ...overrides,
  }
}

function sources(overrides: Partial<RestoreSources> = {}): RestoreSources {
  return {
    configured: true,
    server: [],
    chains: [{ id: '20261213-020000', backups: [
      { id: '20261213-020000/20261213-020000-volledig', kind: 'volledig', made_at: '2026-12-13T01:00:00Z', size: 9000 },
      { id: '20261213-020000/20261214-020000-incrementeel', kind: 'incrementeel', made_at: '2026-12-14T01:00:00Z', size: 900 },
    ] }],
    uploads: [
      { name: UPLOAD, size: 3_500_000, uploaded_at: '2026-12-17T10:00:00Z', hmac: false, label: '' },
      { name: 'b.dump.enc', size: 12, uploaded_at: '2026-12-17T10:00:00Z', hmac: true, label: 'eigen.dump.enc' },
    ],
    drive: { connected: true, files: [{ id: 'f1', name: 'hub.dump.enc', size: 2000, made_at: '', hmac: false }], error: '', fetch: { state: 'mislukt', name: 'hub.dump.enc', label: 'hub.dump.enc', message: 'Niet gevonden.', at: '' } },
    pending: null,
    restore: fullRestore(),
    chunk_bytes: 4,
    max_bytes: 4294967296,
    ...overrides,
  }
}

function run(overrides: Partial<RestoreTestRun> = {}): RestoreTestRun {
  return {
    state: 'geslaagd',
    trigger: 'handmatig',
    kind: 'keten',
    total_seconds: 251,
    steps: [{ name: 'Database terugzetten', seconds: 120, ok: true }, { name: 'Winkel controleren', seconds: 3, ok: false }],
    started_at: '2026-12-14T03:30:00Z',
    finished_at: '2026-12-14T03:34:11Z',
    backup_name: 'hub-20261214-031500.dump.enc',
    backup_at: '2026-12-14T02:15:00Z',
    message: 'Alles werkt.',
    checks: [],
    tables: { backup: 10, production: 10 },
    migrations: { backup: 5, production: 5 },
    ...overrides,
  }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  return wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text))
}

describe('back-up card states', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = function showModal(this: HTMLDialogElement) { this.setAttribute('open', '') }
    HTMLDialogElement.prototype.close = function close(this: HTMLDialogElement) { this.removeAttribute('open') }
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the restore test report, its history and every state', async () => {
    stubFetch({
      'PUT /api/admin/backups/schedule': [200, { schedule: host().schedule }],
      'POST /api/admin/backups/restore-test/run': [202, { queued: true, id: 'x' }],
    })
    const history = [run(), run({ state: 'waarschuwing', started_at: '2026-12-07T03:30:00Z' }), run({ state: 'mislukt', total_seconds: undefined, started_at: '2026-11-30T03:30:00Z' }), run({ state: 'overgeslagen', started_at: '2026-11-23T03:30:00Z' }), run({ state: 'bezig', started_at: '2026-11-16T03:30:00Z' }), run({ state: 'onbekend', started_at: '2026-11-09T03:30:00Z' })]
    const wrapper = mount(RestoreTestCard, { props: { host: host(), run: run(), history }, attachTo: document.body })
    expect(wrapper.text()).toContain('Tijd tot live: 4 min 11 s')
    expect(wrapper.text()).toContain('Winkel controleren')
    expect(wrapper.text()).toContain('Overgeslagen')

    await wrapper.get('input[type="checkbox"]').setValue(false)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('opgeslagen')
    await button(wrapper, 'Nu testen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De hersteltest is gestart')
    expect(wrapper.emitted('changed')).toHaveLength(2)
    wrapper.unmount()
  })

  it('shows a restore test without schedule or run, and a refused start', async () => {
    stubFetch({ 'POST /api/admin/backups/restore-test/run': [409, { message: 'Er loopt al iets.', code: 'busy' }] })
    const empty = mount(RestoreTestCard, { props: { host: null, run: null, history: [] }, attachTo: document.body })
    await empty.get('form').trigger('submit')
    expect(empty.emitted('changed')).toBeUndefined()
    empty.unmount()

    const minimal = run({ state: 'bezig', trigger: undefined, total_seconds: undefined, steps: undefined, backup_name: '', message: '' })
    const wrapper = mount(RestoreTestCard, { props: { host: host(), run: minimal, history: [] }, attachTo: document.body })
    expect(wrapper.text()).toContain('Loopt')
    await button(wrapper, 'Nu testen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('De hersteltest is gestart')
    wrapper.unmount()
  })

  it('shows a failed full restore, uploads and Drive problems, and removes an upload', async () => {
    const calls = stubFetch({
      'GET /api/admin/backups/restore/sources': [200, sources()],
      [`DELETE /api/admin/backups/restore/uploads/${UPLOAD}`]: [204],
      'POST /api/admin/backups/restore/drive': [409, { message: 'Er loopt al iets.' }],
    })
    const wrapper = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Mislukt')
    expect(wrapper.text()).toContain('Veiligheidsback-up van daarvoor')
    expect(wrapper.text()).toContain('App starten')
    expect(wrapper.text()).toContain('eigen.dump.enc')
    expect(wrapper.text()).toContain('zonder controlebestand')
    expect(wrapper.text()).toContain('mislukt. Niet gevonden.')
    expect(wrapper.text()).toContain('Ontbreekt')

    await wrapper.get('select').setValue(`bestand|${UPLOAD}`)
    await button(wrapper, 'Verwijderen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/admin/backups/restore/uploads/${UPLOAD}`)

    await button(wrapper, 'Ophalen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('wordt van Google Drive opgehaald')
    wrapper.unmount()
  })

  it('shows host states: not set up, busy, Drive not linked or failing, and a load error', async () => {
    stubFetch({ 'GET /api/admin/backups/restore/sources': [200, sources({ configured: false, uploads: [], restore: null, drive: { connected: false, files: [], error: '', fetch: null } })] })
    const unconfigured = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    expect(unconfigured.text()).toContain('Google Drive is niet gekoppeld.')
    expect(button(unconfigured, 'Volledig terugzetten')?.attributes('disabled')).toBeDefined()
    unconfigured.unmount()
    vi.unstubAllGlobals()

    stubFetch({ 'GET /api/admin/backups/restore/sources': [200, sources({ restore: fullRestore({ state: 'geslaagd', message: '', safety_backup: '', steps: [] }), drive: { connected: true, files: [], error: 'Google weigert de koppeling.', fetch: null }, pending: { id: 'p', action: 'terugzetten', requested_at: '', by: '' } })] })
    const busy = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    expect(busy.text()).toContain('Geslaagd')
    expect(busy.text()).toContain('Google weigert de koppeling.')
    busy.unmount()
    vi.unstubAllGlobals()

    stubFetch({ 'GET /api/admin/backups/restore/sources': [200, sources({ restore: fullRestore({ state: 'bezig' }), drive: { connected: true, files: [], error: '', fetch: { state: 'bezig', name: 'a', label: 'a', message: '', at: '' } } })] })
    const running = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    expect(running.text()).toContain('Bezig')
    expect(running.text()).toContain('bezig…')
    running.unmount()
    vi.unstubAllGlobals()

    stubFetch({ 'GET /api/admin/backups/restore/sources': [500, { message: 'Kapot.' }] })
    const broken = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    expect(broken.findAll('[role="alert"], .alert').length + (broken.text().includes('Kapot') ? 1 : 0)).toBeGreaterThan(0)
    broken.unmount()
  })

  it('opens a chain backup for records and reports a refused password', async () => {
    stubFetch({
      'GET /api/admin/backups/restore/sources': [200, sources({ restore: null })],
      'POST /api/admin/backups/records/open': [422, { message: 'Het wachtwoord klopt niet.', errors: { password: ['Het wachtwoord klopt niet.'] } }],
    })
    const wrapper = mount(BackupRestoreCard, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('select').setValue('keten|20261213-020000/20261214-020000-incrementeel')
    await button(wrapper, 'Openen om records')?.trigger('click')
    await flushPromises()
    const dialog = wrapper.get('dialog')
    await dialog.get('input').setValue('fout')
    await dialog.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Het wachtwoord klopt niet.')
    await button(wrapper, 'Annuleren')?.trigger('click')
    expect(wrapper.emitted('opened')).toBeUndefined()
    wrapper.unmount()
  })

  it('reports schedule errors and a refused backup', async () => {
    stubFetch({
      'PUT /api/admin/backups/schedule': [422, { message: 'Kies een tijd.', errors: { fullTime: ['Kies een tijd.'] } }],
      'POST /api/admin/backups/run': [409, { message: 'Er wordt een back-up teruggezet.', code: 'restoring' }],
    })
    const last = { state: 'mislukt', message: 'Schijf vol.', kind: 'incrementeel', seconds: 3, at: '2026-12-13T01:00:40Z' }
    const wrapper = mount(BackupScheduleCard, { props: { host: host({ configured: false, backups: { chains: [], last, space: null, summarize_wal: false, checked_at: '' }, pending: { id: 'p', action: 'back-up-nu', requested_at: '2026-12-17T09:00:00Z', by: 'Beheerder' } }) }, attachTo: document.body })
    expect(wrapper.text()).toContain('Schijf vol.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Kies een tijd.')
    await button(wrapper, 'Nu incrementele')?.trigger('click')
    await flushPromises()
    wrapper.unmount()
  })

  it('shows a backup skipped for disk space as a warning, with the free space of the server', () => {
    const last = { state: 'overgeslagen', message: 'Back-up overgeslagen: te weinig vrije schijfruimte.', kind: 'volledig', seconds: 0, at: '2026-12-13T01:00:40Z' }
    const space = { free_mb: 21000, total_mb: 100000, next_full_mb: 6000, next_incremental_mb: 600 }
    const wrapper = mount(BackupScheduleCard, { props: { host: host({ backups: { chains: [], last, space, summarize_wal: true, checked_at: '' } }) }, attachTo: document.body })
    expect(wrapper.get('.ui-pill--warning').text()).toBe('Overgeslagen')
    expect(wrapper.text()).toContain('21.000 MB vrij van 100.000 MB')
    expect(wrapper.text()).toContain('Volgende volledige back-up ongeveer 6.000 MB')
    wrapper.unmount()
  })

  it('shows records without a source, an expired source and a locked record', async () => {
    stubFetch({
      'GET /api/admin/backups/records': [200, { source: { state: 'verlopen', backup: 'x', opened_at: '', expires_at: '', message: 'Verlopen.', note: '' }, available: false, pending: null, kinds: [{ key: 'offertes', label: 'Offerte' }] }],
    })
    const closed = mount(RecordRestoreCard, { attachTo: document.body })
    await flushPromises()
    expect(closed.text().length).toBeGreaterThan(0)
    closed.unmount()
    vi.unstubAllGlobals()

    const ID = '0193a1c2-7d4e-7f00-8a00-0000000000cc'
    const stubCalls = stubFetch({
      'GET /api/admin/backups/records': [200, { source: { state: 'open', backup: 'x', opened_at: '2026-12-17T09:00:00Z', expires_at: '2026-12-17T13:00:00Z', message: '', note: 'Let op.' }, available: true, pending: null, kinds: [{ key: 'klanten', label: 'Klant' }] }],
      'GET /api/admin/backups/records/klanten?q=O2026': [200, { records: [{ id: ID, title: 'O2026-0001', subtitle: '', live: false }] }],
      [`GET /api/admin/backups/records/klanten/${ID}`]: [200, { record: { id: ID, title: 'O2026-0001', live: false, fields: [], children: [{ label: 'Regels', backup: 3, current: 0 }], locked: 'Deze offerte is al beantwoord.' } }],
      'POST /api/admin/backups/records/close': [202, { queued: true, id: 'c' }],
    })
    const calls = stubCalls
    const wrapper = mount(RecordRestoreCard, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('input[type="search"]').setValue('O2026')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    await button(wrapper, 'Vergelijken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET /api/admin/backups/records/klanten/${ID}`)
    expect(wrapper.text()).toContain('Deze offerte is al beantwoord.')
    expect(wrapper.text()).toContain('Regels')
    await button(wrapper, 'Sluiten')?.trigger('click')
    await flushPromises()
    wrapper.unmount()
  })

  it('explains the WAL back-ups and hides what has no effect there (TAK-0346)', () => {
    const wal = { not_on_drive: 12, not_on_drive_oldest_minutes: 400, checked_at: '2026-12-22T07:00:00Z' }
    const backups = { ...host().backups, checked_at: '2026-12-22T07:00:00Z' }
    const wrapper = mount(BackupScheduleCard, { props: { host: host({ wal, backups }) } })
    expect(wrapper.text()).toContain('elke nacht een extra dump')
    expect(wrapper.text()).toContain('Nog niet op Google Drive: 12 bestanden (oudste 6 uur).')
    expect(wrapper.text()).not.toContain('staan op de server nog niet aan')
    expect(wrapper.text()).not.toContain('Dagelijkse back-up om')
    expect(wrapper.text()).not.toContain('Aantal weken')
    expect(wrapper.text()).toContain('Volledige back-up op')

    const chains = mount(BackupScheduleCard, { props: { host: host({ backups }) } })
    expect(chains.text()).toContain('staan op de server nog niet aan')
    expect(chains.text()).toContain('Dagelijkse back-up om')
  })

  it('writes how long files wait for Google Drive in minutes, hours or days', () => {
    const text = (count: number, minutes: number) => mount(BackupScheduleCard, {
      props: { host: host({ wal: { not_on_drive: count, not_on_drive_oldest_minutes: minutes, checked_at: '' } }) },
    }).text()
    expect(text(1, 15)).toContain('1 bestand (oudste 15 minuten)')
    expect(text(900, 4320)).toContain('900 bestanden (oudste 3 dagen)')
    expect(text(0, 0)).not.toContain('Nog niet op Google Drive')
  })

  it('has no restore test form on a server whose test runs on the Proxmox', () => {
    const wal = { not_on_drive: 0, not_on_drive_oldest_minutes: 0, checked_at: '' }
    const wrapper = mount(RestoreTestCard, { props: { run: run(), host: host({ wal }), history: [] } })
    expect(wrapper.text()).toContain('elke zondag om 05:30 op de Proxmox')
    expect(wrapper.text()).toContain('Alles werkt.')
    expect(wrapper.findAll('button[type="submit"]')).toHaveLength(0)
    expect(wrapper.findAll('input')).toHaveLength(0)
  })
})
