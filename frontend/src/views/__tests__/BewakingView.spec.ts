import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import type { Incident, MonitoringOverview } from '@/api/monitoring'

import BewakingView from '../BewakingView.vue'

const openIncident: Incident = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000b001',
  key: 'wachtrij',
  severity: 'fout',
  state: 'open',
  title: 'Wachtrij (achtergrondtaken)',
  message: 'Er wacht al 30 minuten een taak in de wachtrij.',
  first_at: '2026-12-12T09:30:00Z',
  last_at: '2026-12-12T10:00:00Z',
  resolved_at: '',
  occurrences: 7,
  notified_at: '2026-12-12T09:30:00Z',
  notify_error: 'Webhook: Het adres gaf status 500.',
}

function overview(changes: Partial<MonitoringOverview> = {}): MonitoringOverview {
  return {
    config: {
      enabled: true,
      recipients: ['beheer@example.com'],
      webhook_url: '',
      heartbeat_url: '',
      notify_recovery: true,
      reminder_hours: 24,
      muted: [],
      thresholds: { backup_max_hours: 36, disk_min_free_pct: 10, disk_min_free_mb: 1024, errors_per_hour: 20, db_slow_ms: 2000, queue_max_minutes: 15 },
    },
    mail_configured: true,
    webhook_hosts: ['hooks.slack.com'],
    heartbeat_hosts: ['hc-ping.com'],
    last_round_at: '2026-12-12T10:00:00Z',
    round_stale: false,
    heartbeat: null,
    open: { fout: 1, waarschuwing: 0 },
    checks: [
      { key: 'database', title: 'Database bereikbaar', status: 'ok', severity: '', message: '', last_run_at: '2026-12-12T10:00:00Z', muted: false, interval_minutes: 5 },
      { key: 'wachtrij', title: 'Wachtrij (achtergrondtaken)', status: 'open', severity: 'fout', message: openIncident.message, last_run_at: '2026-12-12T10:00:00Z', muted: false, interval_minutes: 5 },
    ],
    open_incidents: [openIncident],
    history: { incidents: [openIncident], next: null },
    ...changes,
  }
}

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(BewakingView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function bodyOf(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  return call?.[1]?.body === undefined ? undefined : JSON.parse(call[1].body as string)
}

beforeEach(() => signIn())

describe('BewakingView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the open problem, the checks and a failed notice', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/monitoring': [200, overview()] })
    expect(wrapper.text()).toContain('1 fout openstaand')
    expect(wrapper.text()).toContain('Database bereikbaar')
    expect(wrapper.text()).toContain('In orde')
    expect(wrapper.text()).toContain('Melding versturen mislukt: Webhook: Het adres gaf status 500.')
    expect(wrapper.text()).toContain('Meldingen gaan naar 1 adres.')
  })

  it('warns when the rounds have stopped', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/monitoring': [200, overview({ round_stale: true })] })
    expect(wrapper.text()).toContain('planner van de server')
  })

  it('saves the settings with the muted checks', async () => {
    const answer = overview()
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/monitoring': [200, answer],
      'PUT /api/admin/monitoring/config': [200, answer],
    })
    await wrapper.get('input[aria-label="Wachtrij (achtergrondtaken) dempen"]').setValue(true)
    const inputs = wrapper.findAll('input.ui-input')
    await inputs[0]?.setValue('a@example.nl, b@example.nl')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({
      enabled: true,
      recipients: ['a@example.nl', 'b@example.nl'],
      webhook_url: '',
      heartbeat_url: '',
      notify_recovery: true,
      reminder_hours: 24,
      muted: ['wachtrij'],
      thresholds: answer.config.thresholds,
    })
    expect(wrapper.text()).toContain('zijn opgeslagen')
  })

  it('sends a test notice and shows the outcome per channel', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/monitoring': [200, overview()],
      'POST /api/admin/monitoring/test': [200, {
        mail: { ok: true, message: 'Verstuurd naar 1 ontvanger.', skipped: false },
        webhook: { ok: false, message: 'Geen webhook ingesteld.', skipped: true },
        heartbeat: { ok: false, message: 'Geen heartbeat-adres ingesteld.', skipped: true },
      }],
    })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Testmelding versturen')
    await button?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Mail: Verstuurd naar 1 ontvanger.')
    expect(wrapper.text()).toContain('Webhook: Overgeslagen: Geen webhook ingesteld.')
  })
})
