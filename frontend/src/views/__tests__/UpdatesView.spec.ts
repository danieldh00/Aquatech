import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { SystemUpdateView } from '@/api/systemUpdate'

import UpdatesView from '../UpdatesView.vue'

function answer(changes: Partial<SystemUpdateView> = {}): SystemUpdateView {
  return {
    configured: true,
    running: 'aaaaaaa',
    available: 'bbbbbbb',
    newer: true,
    channel: 'master',
    check_error: '',
    status: {
      state: 'idle', step: null, version: null, request_id: null, started_at: null, finished_at: null, message: '', automatic: false,
      checked_at: '2026-12-14T09:50:00+00:00',
    },
    pending: null,
    auto: true,
    window: { enabled: false, start: '22:00', end: '06:00', open: true },
    checking: false,
    ...changes,
  }
}

async function mountWith(routes: Routes) {
  const calls = stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(UpdatesView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls, fetchSpy }
}

function bodyOf(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  return call?.[1]?.body === undefined ? undefined : JSON.parse(call[1].body as string)
}

describe('UpdatesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the running and the available build and asks for the password', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer()] })
    expect(wrapper.text()).toContain('aaaaaaa')
    expect(wrapper.text()).toContain('bbbbbbb (nieuw)')
    expect(wrapper.text()).toContain('Bevestig met je wachtwoord')
    expect(wrapper.text()).toContain('Nu updaten')
  })

  it('says it is up to date and hides the update form without a newer build', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ available: 'aaaaaaa', newer: false })] })
    expect(wrapper.text()).toContain('Je hebt de nieuwste versie.')
    expect(wrapper.text()).not.toContain('Bevestig met je wachtwoord')
  })

  it('shows how long the site was away at the last update', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ downtime: { seconds: 23, at: '2026-12-14T09:50:00+00:00' } })] })
    expect(wrapper.text()).toContain('23 seconden (14 dec 2026, 10:50)')
  })

  it('says when updating from the app is not set up', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, { configured: false, running: null }] })
    expect(wrapper.text()).toContain('Niet ingericht')
    expect(wrapper.text()).not.toContain('Nu controleren')
  })

  it('shows a failed check', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ check_error: 'Controle mislukt: handtekening niet bevestigd' })] })
    expect(wrapper.text()).toContain('Controle mislukt: handtekening niet bevestigd')
  })

  it('shows the version number with the build', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ running_label: '1.77.9 (build aaaaaaa)', available_label: 'bbbbbbb' })] })
    expect(wrapper.text()).toContain('1.77.9 (build aaaaaaa)')
  })

  it('warns when the disk is nearly full', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ disk_free_pct: 5, disk_free_gb: 6 })] })
    expect(wrapper.text()).toContain('5% (6 GB)')
    expect(wrapper.text()).toContain('te weinig: updates stoppen onder 8 GB')
  })

  it('does not warn about a low percentage on a disk with enough GB free', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ disk_free_pct: 15, disk_free_gb: 30 })] })
    expect(wrapper.text()).toContain('15% (30 GB)')
    expect(wrapper.text()).not.toContain('te weinig')
  })

  it('sends the shown build and the password to install', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/system-update': [200, answer()],
      'POST /api/admin/system-update': [202, answer({ pending: { id: 'x', kind: 'installatie', version: 'bbbbbbb', requested_at: null, by: 'Daniël' } })],
    })
    await wrapper.get('input[type="password"]').setValue('geheim-wachtwoord')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'POST')).toEqual({ version: 'bbbbbbb', password: 'geheim-wachtwoord' })
    expect(wrapper.text()).toContain('Update naar bbbbbbb aangevraagd door Daniël.')
    expect(wrapper.text()).toContain('Aanvraag intrekken')
  })

  it('shows the progress of a running update', async () => {
    const run = { ...(answer().status as NonNullable<SystemUpdateView['status']>), state: 'bezig', step: 'herstarten', started_at: '2026-12-14T09:58:00+00:00' }
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ status: run })] })
    expect(wrapper.text()).toContain('Nieuwe versie starten…')
    expect(wrapper.text()).not.toContain('Bevestig met je wachtwoord')
  })

  it('checks now', async () => {
    const { wrapper, calls } = await mountWith({
      'GET /api/admin/system-update': [200, answer()],
      'POST /api/admin/system-update/check': [202, answer({ checking: true })],
    })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Nu controleren op updates')
    await button?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/admin/system-update/check')
    expect(wrapper.text()).toContain('Er wordt gezocht naar een nieuwe versie…')
  })

  it('saves automatic updating and the roll-out window', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/system-update': [200, answer()],
      'PUT /api/admin/system-update/auto': [200, answer({ auto: false })],
      'PUT /api/admin/system-update/window': [200, answer({ window: { enabled: true, start: '23:00', end: '05:00', open: false } })],
    })
    await wrapper.get('input[name="auto"]').setValue(false)
    await flushPromises()
    const puts = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).filter(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(puts[0]?.[1]?.body as string)).toEqual({ auto: false })

    await wrapper.get('input[name="window-enabled"]').setValue(true)
    const times = wrapper.findAll('input[type="time"]')
    await times[0]?.setValue('23:00')
    await times[1]?.setValue('05:00')
    const save = wrapper.findAll('button').find((candidate) => candidate.text() === 'Venster opslaan')
    await save?.trigger('click')
    await flushPromises()
    const windowCall = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([url]) => url.endsWith('/window'))
    expect(JSON.parse(windowCall?.[1]?.body as string)).toEqual({ enabled: true, start: '23:00', end: '05:00' })
    expect(wrapper.text()).toContain('Het venster is nu dicht; automatisch installeren wacht tot 23:00.')
  })

  it('shows the fixed servertaken command', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer()] })
    const text = wrapper.find('[data-testid="servertaken-command"]').text()
    expect(text).toContain('/usr/local/sbin/aquatech-servertaken')
    expect(text).toContain('TASKS_REF="$REF"')
    wrapper.unmount()
  })

  it('shows the task list and its own fixed command on a stand-alone server (TAK-0335)', async () => {
    const tasks = [
      { id: '001-vps-voorbereiden', title: 'Server voorbereiden', done_at: '2026-12-22T08:00:00+00:00' },
      { id: '006-back-ups', title: 'Back-ups inrichten', done_at: null },
    ]
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ host_tasks: tasks })] })
    expect(wrapper.text()).toContain('Er staat 1 servertaak open.')
    expect(wrapper.text()).toContain('✓ Server voorbereiden')
    expect(wrapper.text()).toContain('○ Back-ups inrichten')
    expect(wrapper.text()).toContain('op deze server zelf (de VPS), dus niet op de Proxmox-host')
    expect(wrapper.find('[data-testid="servertaken-command"]').text()).toBe('sudo aquatech-servertaken')
    wrapper.unmount()

    // Nothing done yet: the command itself still has to be installed, with the script of the VPS and never that of the Proxmox host.
    const fresh = tasks.map((task) => ({ ...task, done_at: null }))
    const { wrapper: first } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ host_tasks: fresh })] })
    const command = first.find('[data-testid="servertaken-command"]').text()
    expect(command).toContain('/$REF/deploy/vps/servertaken.sh')
    expect(command).not.toContain('/pve/')
    expect(command).not.toContain('/master/')
    expect(first.text()).toContain('Word daar eerst root met sudo -i.')
    first.unmount()

    const done = tasks.map((task) => ({ ...task, done_at: '2026-12-22T08:00:00+00:00' }))
    const { wrapper: finished } = await mountWith({ 'GET /api/admin/system-update': [200, answer({ host_tasks: done })] })
    expect(finished.text()).toContain('Alle servertaken zijn gedaan.')
  })

  it('keeps a typed window while the state is asked again (Melding: TAK-0394)', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/system-update': [200, answer()], 'POST /api/admin/system-update/check': [200, answer()], 'PUT /api/admin/system-update/auto': [200, answer({ auto: false })] })
    await wrapper.get('input[type="time"]').setValue('23:30')
    await wrapper.findAll('button').find((button) => button.text() === 'Nu controleren op updates')?.trigger('click')
    await flushPromises()
    expect((wrapper.get('input[type="time"]').element as HTMLInputElement).value).toBe('23:30')
  })
})
