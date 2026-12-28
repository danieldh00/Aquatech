import { expect, test, type Page } from '@playwright/test'

import { mockApi } from './support/api-mock'

/**
 * Saving in the Beregeningsplanner (Melding: TAK-0384), against a small plan server in the test: an older copy never
 * overwrites a newer plan, a save stays with the plan it started with, and undo and a failed save behave.
 */

const planA = '0193a1c2-7d4e-7f00-8a00-000000120001'
const planB = '0193a1c2-7d4e-7f00-8a00-000000120002'
const created = '0193a1c2-7d4e-7f00-8a00-000000120009'

interface Drawing { meta: { name: string }; areas: { id: string; name: string }[]; background?: { scale: number; x: number } | null }
interface Stored { revision: number; data: Drawing }
interface PlannerApp {
  state: Drawing & { serverId: string | null; serverRevision: number | null; sprinklers: unknown[] }
  undoStack: string[]
  _analyzeImage: unknown
  _sync: () => Promise<boolean>
  _save: () => void
  _apply: (data: unknown) => void
  showStep: (step: number) => void
  openServerPlan: (id: string) => Promise<void>
  newProject: () => Promise<void>
  undo: () => void
  checkpoint: () => void
  commit: () => void
  calibrate: (measured: number) => Promise<void>
  makeConcept: () => Promise<void>
  makeQuote: () => Promise<void>
}
type PlannerWindow = Window & { App: PlannerApp }

/** A real 1x1 PNG, so the page can load it as background. */
const PIXEL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='

function drawing(name: string, area = 'Gazon'): Drawing {
  return {
    meta: { name },
    areas: [{ id: 'a1', type: 'lawn', name: area, pts: [{ x: 0, y: 0 }, { x: 10, y: 0 }, { x: 10, y: 8 }, { x: 0, y: 8 }], zone: null } as { id: string; name: string }],
  }
}

/** Plan server with revisions, as PlanStore does it. */
async function plannerWith(page: Page, plans: Record<string, Stored>) {
  const server = { plans, writes: [] as string[], fail: 0, loseAnswer: false as boolean | number, offline: false, hold: null as Promise<void> | null }
  await mockApi(page)
  await page.route('**/api/catalog', (route) => route.fulfill({ json: { configured: false, syncedAt: null, articles: {}, assortment: [], unknownCodes: 0 } }))
  await page.route('**/api/plan/**', (route) => route.fulfill({ status: 404, json: { message: 'Niet gevonden.' } }))
  const review = { status: 'concept', question: '', requestedAt: null, reviewedAt: null, reviewedBy: null, via: '' }
  await page.route(/\/api\/plans(\/[^/]+)?$/, async (route) => {
    const request = route.request()
    const id = /plans\/(.+)$/.exec(request.url())?.[1] ?? null
    if (request.method() === 'GET') {
      if (id === null) return route.fulfill({ json: { items: [], truncated: false } })
      const plan = server.plans[id]
      return plan === undefined ? route.fulfill({ status: 404, json: {} }) : route.fulfill({ json: { id, title: plan.data.meta.name, review, revision: plan.revision, data: plan.data } })
    }
    if (server.hold !== null) await server.hold
    if (server.offline) return route.abort()
    if (server.fail > 0) return route.fulfill({ status: server.fail, json: { message: 'fout' } })
    const body = request.postDataJSON() as { data: Drawing; revision?: number }
    const target = id ?? created
    const known = server.plans[target]
    if (id !== null && known?.revision !== body.revision) return route.fulfill({ status: 409, json: { code: 'plan_changed', message: 'x' } })
    server.writes.push(`${request.method()} ${body.data.meta.name}`)
    server.plans[target] = { revision: (known?.revision ?? 0) + 1, data: body.data }
    if (typeof server.loseAnswer === 'number') return route.fulfill({ status: server.loseAnswer, body: '' })
    if (server.loseAnswer) return route.abort()
    return route.fulfill({ status: id === null ? 201 : 200, json: { id: target, title: body.data.meta.name, reviewStatus: 'concept', revision: server.plans[target].revision } })
  })
  await page.goto('./beregening/')
  await expect(page.locator('#steps')).not.toBeEmpty()
  return server
}

const open = (page: Page, id: string) => page.evaluate((plan) => (window as unknown as PlannerWindow).App.openServerPlan(plan), id)
const rename = (page: Page, name: string) => page.evaluate((value) => { const { App } = window as unknown as PlannerWindow; App.state.meta.name = value; App._save() }, name)
const sync = (page: Page) => page.evaluate(() => (window as unknown as PlannerWindow).App._sync())
const state = (page: Page) => page.evaluate(() => { const { state: plan } = (window as unknown as PlannerWindow).App; return { id: plan.serverId, revision: plan.serverRevision, name: plan.meta.name, areas: plan.areas.map((area) => area.name), background: plan.background ?? null } })

/** The open question of the planner, in the app's own dialog (Melding: TAK-0453). */
const question = (page: Page) => page.locator('dialog[open]')
const press = (page: Page, name: string) => question(page).getByRole('button', { name, exact: true }).click()

/** No question may come up, in the app's dialog or in a browser window. */
async function watchQuestions(page: Page): Promise<() => Promise<number>> {
  let windows = 0
  page.on('dialog', (dialog) => { windows++; void dialog.dismiss() })
  await page.evaluate(() => {
    const seen = window as unknown as { questions: number }
    seen.questions = 0
    new MutationObserver((changes) => {
      for (const change of changes) for (const node of change.addedNodes) if (node instanceof HTMLElement && node.querySelector('dialog') !== null) seen.questions++
    }).observe(document.body, { childList: true })
  })
  return async () => windows + await page.evaluate(() => (window as unknown as { questions: number }).questions)
}

test('an old local copy without own changes gives way to the newer plan on the server', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Van de pc') } })
  await open(page, planA)
  server.plans[planA] = { revision: 2, data: drawing('Van de tablet', 'Achtertuin') }
  await page.reload()
  await expect(page.locator('#steps')).not.toBeEmpty()
  await expect.poll(async () => (await state(page)).name).toBe('Van de tablet')
  expect(await state(page)).toMatchObject({ id: planA, revision: 2, areas: ['Achtertuin'] })
  await page.waitForTimeout(4500)
  expect(server.writes).toEqual([])
})

test('own changes on an older version are kept as a copy, or dropped when the user says so', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Start') } })
  await open(page, planA)
  await rename(page, 'Mijn versie')
  server.plans[planA] = { revision: 2, data: drawing('Van de tablet') }
  const kept = sync(page)
  await press(page, 'Mijn versie als kopie bewaren')
  expect(await kept).toBe(true)
  expect(server.plans[planA].data.meta.name).toBe('Van de tablet')
  expect(await state(page)).toMatchObject({ id: created, name: 'Mijn versie (kopie)' })

  await open(page, planA)
  await rename(page, 'Weer anders')
  server.plans[planA] = { revision: 3, data: drawing('Nog nieuwer') }
  const dropped = sync(page)
  await press(page, 'Nieuwste versie openen')
  await dropped
  expect(await state(page)).toMatchObject({ id: planA, revision: 3, name: 'Nog nieuwer' })
  expect(server.plans[planA].data.meta.name).toBe('Nog nieuwer')
})

test('an own save whose answer got lost is no change by someone else', async ({ page }) => {
  const background = { dataUrl: PIXEL, width: 1, height: 1, x: 2, y: 3, scale: 0.5, opacity: 0.6 }
  const server = await plannerWith(page, { [planA]: { revision: 1, data: { ...drawing('Plan A'), background } } })
  await open(page, planA)
  const questions = await watchQuestions(page)
  server.loseAnswer = true
  await rename(page, 'Plan A2')
  expect(await sync(page)).toBe(false)
  server.loseAnswer = false
  expect(await sync(page)).toBe(true)
  expect(await questions()).toBe(0)
  expect(await state(page)).toMatchObject({ id: planA, revision: 2, name: 'Plan A2' })
  await expect(page.locator('#save-state')).toHaveText('Bewaard')
  expect(server.writes).toEqual(['PUT Plan A2'])

  // The same, but the user went on drawing before the next try.
  server.loseAnswer = true
  await rename(page, 'Plan A3')
  expect(await sync(page)).toBe(false)
  server.loseAnswer = false
  // A second try in the same outage never reaches the server.
  server.offline = true
  await rename(page, 'Plan A3b')
  expect(await sync(page)).toBe(false)
  server.offline = false
  await rename(page, 'Plan A4')
  expect(await sync(page)).toBe(true)
  expect(await questions()).toBe(0)
  expect(server.writes).toEqual(['PUT Plan A2', 'PUT Plan A3', 'PUT Plan A4'])
  expect(await state(page)).toMatchObject({ id: planA, revision: 4, name: 'Plan A4' })

  // The proxy gives an error, but the server did store the plan.
  server.loseAnswer = 502
  await rename(page, 'Plan A5')
  expect(await sync(page)).toBe(false)
  server.loseAnswer = false
  await rename(page, 'Plan A6')
  expect(await sync(page)).toBe(true)
  expect(await questions()).toBe(0)
  expect(await state(page)).toMatchObject({ id: planA, revision: 6, name: 'Plan A6' })
})

test('a save that is still running stays with its own plan', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
  await open(page, planA)
  let release = (): void => undefined
  server.hold = new Promise((resolve) => { release = resolve })
  await rename(page, 'Plan A2')
  await page.evaluate(() => { const { App } = window as unknown as PlannerWindow; void App._sync(); void App.newProject() })
  release()
  await expect.poll(() => server.writes).toEqual(['PUT Plan A2'])
  await page.waitForTimeout(200)
  expect(await state(page)).toMatchObject({ id: null, areas: [] })
})

/** Melding: TAK-0448: switching plans waits for the save, and asks when the save fails. */
test('a change that cannot be saved is never lost by switching plans without a question', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') }, [planB]: { revision: 1, data: drawing('Plan B', 'Voortuin') } })
  const startNew = () => page.evaluate(() => (window as unknown as PlannerWindow).App.newProject())
  await open(page, planA)

  server.offline = true
  await rename(page, 'Plan A2')
  const first = startNew()
  await expect(question(page)).toContainText('De laatste wijzigingen in "Plan A2" konden niet worden bewaard')
  await press(page, 'Annuleren')
  await first
  const second = open(page, planB)
  await press(page, 'Annuleren')
  await second
  expect(await state(page)).toMatchObject({ id: planA, name: 'Plan A2' })

  // The connection is back: the change goes along without a question.
  server.offline = false
  const questions = await watchQuestions(page)
  await open(page, planB)
  expect(await questions()).toBe(0)
  expect(server.plans[planA]?.data.meta.name).toBe('Plan A2')
  expect(await state(page)).toMatchObject({ id: planB, areas: ['Voortuin'] })

  server.offline = true
  await rename(page, 'Plan B2')
  const third = startNew()
  await press(page, 'Doorgaan')
  await third
  expect(await questions()).toBe(1)
  expect(await state(page)).toMatchObject({ id: null, areas: [] })
})

test('reading the conflict question for a long time gives no second, wrong question', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
  await open(page, planA)
  const questions = await watchQuestions(page)
  server.plans[planA] = { revision: 2, data: drawing('Van een ander') }
  await rename(page, 'Plan A2')
  const started = page.evaluate(() => (window as unknown as PlannerWindow).App.newProject())
  await expect(question(page)).toContainText('intussen ergens anders gewijzigd')
  // Longer than the 10 seconds the planner waits for a save; saving the copy then takes a moment as well.
  await page.waitForTimeout(10_300)
  server.hold = new Promise((resolve) => { setTimeout(resolve, 700) })
  await press(page, 'Mijn versie als kopie bewaren')
  await started
  expect(await questions()).toBe(1)
  expect(server.plans[created]?.data.meta.name).toBe('Plan A2 (kopie)')
  expect(await state(page)).toMatchObject({ id: null, areas: [] })
})

test('a plan opened from the list never pushes out the unsaved draft in this browser', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') }, [planB]: { revision: 1, data: drawing('Plan B', 'Voortuin') } })
  await open(page, planA)
  server.offline = true
  await rename(page, 'Plan A2')
  await page.goto('./klanten')
  await expect(page.locator('h1').first()).toBeVisible()
  server.offline = false
  await page.goto(`./beregening/?plan=${planB}`)
  await expect(page.locator('#steps')).not.toBeEmpty()
  await expect.poll(async () => (await state(page)).id).toBe(planB)
  expect(server.plans[planA]?.data.meta.name).toBe('Plan A2')
  await expect(question(page)).toHaveCount(0)

  // The same plan as the draft: the draft with the newest changes stays.
  server.offline = true
  await rename(page, 'Plan B2')
  await page.goto('./klanten')
  await expect(page.locator('h1').first()).toBeVisible()
  server.offline = false
  await page.goto(`./beregening/?plan=${planB}`)
  await expect(page.locator('#steps')).not.toBeEmpty()
  await expect.poll(() => server.plans[planB]?.data.meta.name, { timeout: 8000 }).toBe('Plan B2')
  expect(await state(page)).toMatchObject({ id: planB, name: 'Plan B2' })
})

test('browsing through the steps does not save the plan', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
  await open(page, planA)
  for (const step of [1, 2, 3, 4, 5]) await page.evaluate((index) => { (window as unknown as PlannerWindow).App.showStep(index) }, step)
  await page.waitForTimeout(4500)
  expect(server.writes).toEqual([])
  await expect(page.locator('#save-state')).toHaveText('Bewaard')
})

test('undo is saved and never reaches back into the plan that was open before', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') }, [planB]: { revision: 1, data: drawing('Plan B', 'Voortuin') } })
  await open(page, planA)
  await page.evaluate(() => { const { App } = window as unknown as PlannerWindow; App.checkpoint(); App.state.areas = []; App.commit() })
  await sync(page)
  expect(server.plans[planA]?.data.areas).toEqual([])
  await page.evaluate(() => { (window as unknown as PlannerWindow).App.undo() })
  await expect.poll(() => server.plans[planA]?.data.areas.length, { timeout: 8000 }).toBe(1)

  await page.evaluate(() => { (window as unknown as PlannerWindow).App._analyzeImage = { stale: true } })
  await open(page, planB)
  await page.evaluate(() => { (window as unknown as PlannerWindow).App.undo() })
  expect(await state(page)).toMatchObject({ id: planB, areas: ['Voortuin'] })
  expect(await page.evaluate(() => (window as unknown as PlannerWindow).App._analyzeImage)).toBeNull()

  await page.evaluate(() => { const { App } = window as unknown as PlannerWindow; App.checkpoint(); return App.newProject().then(() => { App.undo() }) })
  expect(await state(page)).toMatchObject({ id: null, areas: [] })
})

test('undo of a calibration puts the background back too', async ({ page }) => {
  const background = { dataUrl: PIXEL, width: 1, height: 1, x: 2, y: 3, scale: 0.5, opacity: 0.6 }
  await plannerWith(page, { [planA]: { revision: 1, data: { ...drawing('Plan A'), background } } })
  await open(page, planA)
  const scaled = page.evaluate(() => (window as unknown as PlannerWindow).App.calibrate(10))
  await question(page).getByLabel('Werkelijke lengte in meters').fill('20')
  await page.keyboard.press('Enter')
  await press(page, 'Meeschalen')
  await scaled
  expect((await state(page)).background).toMatchObject({ x: 4, scale: 1 })
  await page.evaluate(() => { (window as unknown as PlannerWindow).App.undo() })
  expect((await state(page)).background).toMatchObject({ x: 2, y: 3, scale: 0.5 })
})

test('"Alleen de ondergrond" leaves the drawing, and cancelling the length changes nothing', async ({ page }) => {
  const background = { dataUrl: PIXEL, width: 1, height: 1, x: 2, y: 3, scale: 0.5, opacity: 0.6 }
  await plannerWith(page, { [planA]: { revision: 1, data: { ...drawing('Plan A'), background } } })
  await open(page, planA)
  const corner = () => page.evaluate(() => (window as unknown as { App: { state: { areas: { pts: { x: number }[] }[] } } }).App.state.areas[0]?.pts[1]?.x)
  const calibrate = () => page.evaluate(() => (window as unknown as PlannerWindow).App.calibrate(10))
  const cancelled = calibrate()
  await press(page, 'Annuleren')
  await cancelled
  expect((await state(page)).background).toMatchObject({ scale: 0.5 })
  const scaled = calibrate()
  await question(page).getByRole('textbox').fill('20,0')
  await press(page, 'Schaal instellen')
  await press(page, 'Alleen de ondergrond')
  await scaled
  expect((await state(page)).background).toMatchObject({ scale: 1 })
  expect(await corner()).toBe(10)
})

test('keys pressed in a question never change the drawing, and the question fits the screen', async ({ page }) => {
  await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
  await open(page, planA)
  await page.evaluate(() => {
    const { App } = window as unknown as { App: PlannerApp & { editor: { selection: unknown } } }
    App.checkpoint()
    App.state.meta.name = 'Na de wijziging'
    App.editor.selection = { kind: 'area', id: 'a1' }
    App.state.sprinklers = [{ id: 's1', x: 1, y: 1 }]
  })
  await page.evaluate((dataUrl) => { (window as unknown as PlannerWindow).App.state.background = { dataUrl, scale: 1, x: 0 } as unknown as Drawing['background'] }, PIXEL)
  const concept = page.evaluate(() => (window as unknown as PlannerWindow).App.makeConcept())
  await expect(question(page)).toContainText('vervangen door een nieuw concept')
  await page.keyboard.press('Delete')
  await page.keyboard.press('Control+z')
  expect(await state(page)).toMatchObject({ name: 'Na de wijziging', areas: ['Gazon'] })
  for (const width of [1440, 375]) {
    await page.setViewportSize({ width, height: 800 })
    const box = await question(page).boundingBox()
    expect(box?.x).toBeGreaterThanOrEqual(8)
    expect((box?.x ?? 0) + (box?.width ?? 0)).toBeLessThanOrEqual(width - 8)
  }
  // Space presses the button in focus, which is "Annuleren".
  await page.keyboard.press('Space')
  await concept
  expect(await state(page)).toMatchObject({ name: 'Na de wijziging', areas: ['Gazon'] })
})

/** A question does not hold back the save, so the conflict question can come on top of another one (Melding: TAK-0453). */
test.describe('the newest version is opened while another question is still open', () => {
  const withHeads = (name: string) => ({ ...drawing(name), sprinklers: [{ id: 's1', x: 1, y: 1, type: 'spray' }] })
  const heads = (page: Page) => page.evaluate(() => (window as unknown as PlannerWindow).App.state.sprinklers.length)

  test('removing all sprinklers then leaves the newest version alone', async ({ page }) => {
    const server = await plannerWith(page, { [planA]: { revision: 1, data: withHeads('Plan A') } })
    await open(page, planA)
    await page.evaluate(() => { (window as unknown as PlannerWindow).App.showStep(3) })
    await page.evaluate(() => { document.querySelector<HTMLButtonElement>('#clear-spr')?.click() })
    await expect(question(page)).toContainText('Alle sproeiers verwijderen?')
    server.plans[planA] = { revision: 2, data: withHeads('Van een ander') }
    await rename(page, 'Plan A2')
    const saved = sync(page)
    await page.getByRole('button', { name: 'Nieuwste versie openen' }).click()
    await saved
    await press(page, 'Verwijderen')
    await expect(question(page)).toHaveCount(0)
    expect(await state(page)).toMatchObject({ id: planA, revision: 2, name: 'Van een ander' })
    expect(await heads(page)).toBe(1)
  })

  test('a concept of the old drawing is not put in the newest version', async ({ page }) => {
    const background = { dataUrl: PIXEL, width: 1, height: 1, x: 0, y: 0, scale: 1, opacity: 0.6 }
    const server = await plannerWith(page, { [planA]: { revision: 1, data: { ...drawing('Plan A'), areas: [], background } } })
    await open(page, planA)
    await page.evaluate(() => {
      const planner = window as unknown as { LocalRecognizer: { analyze: unknown }; Concept: { build: unknown }; App: PlannerApp }
      planner.LocalRecognizer.analyze = () => Promise.resolve({ local: true })
      planner.Concept.build = () => ({
        scaleInfo: { estimated: true }, gardenWidthPx: 100, backgroundScale: 1, warnings: [], elements: [],
        areas: [{ id: 'c1', type: 'lawn', name: 'Concept', pts: [{ x: 0, y: 0 }, { x: 10, y: 0 }, { x: 10, y: 8 }, { x: 0, y: 8 }], zone: null }],
      })
    })
    const concept = page.evaluate(() => (window as unknown as PlannerWindow).App.makeConcept())
    await expect(question(page)).toContainText('Hoe breed is de tuin?')
    server.plans[planA] = { revision: 2, data: withHeads('Van een ander') }
    await rename(page, 'Plan A2')
    const saved = sync(page)
    await page.getByRole('button', { name: 'Nieuwste versie openen' }).click()
    await saved
    await press(page, 'Doorgaan')
    await concept
    expect(await state(page)).toMatchObject({ id: planA, revision: 2, name: 'Van een ander', areas: ['Gazon'] })
    expect(await heads(page)).toBe(1)
  })

  test('changes given up in the question do not come back as a copy', async ({ page }) => {
    const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
    await open(page, planA)
    server.plans[planA] = { revision: 2, data: drawing('Van een ander') }
    await rename(page, 'Plan A2')
    const first = sync(page)
    await expect(question(page)).toBeVisible()
    // The save timer of a change made during the first save.
    const second = sync(page)
    await press(page, 'Nieuwste versie openen')
    await Promise.all([first, second])
    expect(server.writes).toEqual([])
    expect(await state(page)).toMatchObject({ id: planA, revision: 2, name: 'Van een ander' })
  })
})

test('a failed save is shown and stops a quote on the older drawing', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
  let quotes = 0
  await page.route('**/api/quotes/from-plan', (route) => { quotes++; return route.fulfill({ status: 422, json: { message: 'x' } }) })
  await open(page, planA)
  server.fail = 500
  await rename(page, 'Plan A2')
  await page.evaluate(() => (window as unknown as PlannerWindow).App.makeQuote())
  expect(quotes).toBe(0)
  await expect(page.locator('#save-state')).toHaveText('Niet bewaard')
  await expect(page.locator('#toast')).toContainText('kon niet op de server worden bewaard')

  server.fail = 0
  await page.evaluate(() => (window as unknown as PlannerWindow).App.makeQuote())
  expect(quotes).toBe(1)
  expect(server.plans[planA]?.data.meta.name).toBe('Plan A2')
})

/** Melding: TAK-0526. */
const background = { dataUrl: PIXEL, width: 1, height: 1, x: 2, y: 3, scale: 0.5, opacity: 0.6 }

test('removing the background asks first, and undo puts it back', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: { ...drawing('Plan A'), background } } })
  await open(page, planA)
  await page.evaluate(() => { (window as unknown as PlannerWindow).App.showStep(0) })
  await page.locator('#bg-del').click()
  await press(page, 'Annuleren')
  expect((await state(page)).background).toMatchObject({ scale: 0.5 })
  await page.locator('#bg-del').click()
  await press(page, 'Verwijderen')
  await expect.poll(async () => (await state(page)).background).toBeNull()
  await sync(page)
  expect(server.plans[planA]?.data.background).toBeNull()

  await page.evaluate(() => { (window as unknown as PlannerWindow).App.undo() })
  expect((await state(page)).background).toMatchObject({ dataUrl: PIXEL, x: 2, y: 3, scale: 0.5 })
  await sync(page)
  expect(server.plans[planA]?.data.background).toMatchObject({ dataUrl: PIXEL })
})

test('another file as background asks first, and undo and redo switch between the two', async ({ page }) => {
  await plannerWith(page, { [planA]: { revision: 1, data: { ...drawing('Plan A'), background } } })
  await open(page, planA)
  await page.evaluate(() => { (window as unknown as { PlanImport: { load: unknown } }).PlanImport.load = () => Promise.resolve({ pages: 1, analyze: null, background: { dataUrl: document.createElement('canvas').toDataURL(), width: 300, height: 150 } }) })
  const load = () => page.evaluate(() => (window as unknown as { App: { loadBackground: (file: File) => Promise<void> } }).App.loadBackground(new File([''], 'nieuw.png')))
  const cancelled = load()
  await press(page, 'Annuleren')
  await cancelled
  expect((await state(page)).background).toMatchObject({ dataUrl: PIXEL })
  const replaced = load()
  await press(page, 'Vervangen')
  await replaced
  expect((await state(page)).background).toMatchObject({ width: 300 })
  await page.evaluate(() => { (window as unknown as PlannerWindow).App.undo() })
  expect((await state(page)).background).toMatchObject({ dataUrl: PIXEL, x: 2, scale: 0.5 })
  await page.evaluate(() => { (window as unknown as { App: { redo: () => void } }).App.redo() })
  expect((await state(page)).background).toMatchObject({ width: 300 })
})

test('the last change of a plan with a large background is saved when the page closes', async ({ page }) => {
  const large = { ...background, dataUrl: `${PIXEL}${'A'.repeat(80_000)}` }
  const server = await plannerWith(page, { [planA]: { revision: 1, data: { ...drawing('Plan A'), background: large } } })
  const bodies: { data: Drawing }[] = []
  page.on('request', (request) => { if (request.method() === 'PUT') bodies.push(request.postDataJSON() as { data: Drawing }) })
  await open(page, planA)
  await rename(page, 'Plan A2')
  await page.evaluate(() => { window.dispatchEvent(new Event('beforeunload')); window.dispatchEvent(new Event('pagehide')) })
  await expect.poll(() => server.writes).toEqual(['PUT Plan A2'])
  expect(bodies).toHaveLength(1)
  expect(bodies[0]?.data).not.toHaveProperty('background')
})

test('a drawing made before signing in is kept next to the plan that was open', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
  await open(page, planA)
  await rename(page, 'Plan A2')
  await page.evaluate((data) => { localStorage.setItem('aquatech-beregeningsplanner-v1-tekenen', JSON.stringify(data)) }, drawing('Zonder account', 'Nieuwe tuin'))
  await page.goto('./beregening/')
  await expect(page.locator('#steps')).not.toBeEmpty()
  await expect.poll(async () => (await state(page)).areas).toEqual(['Nieuwe tuin'])
  expect(server.plans[planA]?.data.meta.name).toBe('Plan A2')
  await expect.poll(() => server.plans[created]?.data.meta.name, { timeout: 8000 }).toBe('Zonder account')
  expect(await page.evaluate(() => localStorage.getItem('aquatech-beregeningsplanner-v1-tekenen'))).toBeNull()
})

test('a drawing made before signing in stays in the browser while the open plan cannot be saved', async ({ page }) => {
  const server = await plannerWith(page, { [planA]: { revision: 1, data: drawing('Plan A') } })
  await open(page, planA)
  server.fail = 500
  await rename(page, 'Plan A2')
  await page.evaluate((data) => { localStorage.setItem('aquatech-beregeningsplanner-v1-tekenen', JSON.stringify(data)) }, drawing('Zonder account', 'Nieuwe tuin'))
  await page.goto('./beregening/')
  await expect(page.locator('#toast')).toContainText('staat nog in deze browser')
  expect(await state(page)).toMatchObject({ id: planA, name: 'Plan A2' })
  expect(await page.evaluate(() => localStorage.getItem('aquatech-beregeningsplanner-v1-tekenen'))).toContain('Nieuwe tuin')
})

test('says so when the planner cannot start', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/me', (route) => route.fulfill({ status: 502, body: 'Bad gateway' }))
  await page.goto('./beregening/')
  await expect(page.getByRole('alert')).toContainText('De planner kan nu niet starten.')
  await expect(page.getByRole('button', { name: 'Opnieuw proberen' })).toBeVisible()
})

test('two parts that are the same own article go to the cart as one line', async ({ page }) => {
  await plannerWith(page, {})
  const fields = await page.evaluate(() => {
    const { App } = window as unknown as { App: { _cartForm: (rows: object[], options: { anonymous: boolean }) => string } }
    const form = document.createElement('div')
    form.innerHTML = App._cartForm([
      { code: 'PE-25', ownCode: 'BUIS', qty: 10, unit: 'm' }, { code: 'PE-32', ownCode: 'BUIS', qty: 5, unit: 'm' }, { code: 'KOP', ownCode: 'BUIS', qty: 2, unit: 'st' },
    ], { anonymous: true })
    return [...form.querySelectorAll('input')].map((input) => `${input.name}=${input.value}`)
  })
  expect(fields).toEqual(['q:BUIS=15', 'u:BUIS=m', 'q:KOP=2', 'u:KOP=st'])
})
