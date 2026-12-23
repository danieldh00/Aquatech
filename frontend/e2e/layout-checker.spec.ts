import { expect, test } from '@playwright/test'

import { findCrowding, findDialogCrowding, findLayoutProblems } from './support/layout'
import { selectScreens, type Screen } from './support/screens'

/** Self-tests: each layout rule must catch a known-bad page, and pass a known-good one. */
test.describe('layout checker', () => {
  test.skip(({ viewport }) => viewport?.width !== 1440, 'viewport-independent; runs once')

  const page = (body: string) => `<!doctype html><html><body style="margin:0">${body}</body></html>`

  test('passes a clean page', async ({ page: p }) => {
    await p.setContent(page('<div style="display:flex;gap:8px"><button style="width:44px;height:44px">a</button><button style="width:44px;height:44px">b</button></div>'))
    expect(await findLayoutProblems(p)).toEqual([])
  })

  test('detects horizontal overflow', async ({ page: p }) => {
    await p.setContent(page('<div style="width:3000px;height:10px"></div>'))
    expect((await findLayoutProblems(p)).join('\n')).toContain('page overflows horizontally')
  })

  test('detects overlapping siblings', async ({ page: p }) => {
    await p.setContent(page('<div><div style="height:40px;margin-bottom:-20px">a</div><div style="height:40px">b</div></div>'))
    expect((await findLayoutProblems(p)).join('\n')).toContain('overlap:')
  })

  test('detects a notice, field or button that touches the next one', async ({ page: p }) => {
    await p.setContent(page('<div class="ui-alert" style="height:40px">let op</div><section class="ui-card" style="height:40px">kaart</section>'))
    expect((await findCrowding(p)).join('\n')).toContain('too close (0px)')
    await p.setContent(page('<div class="ui-alert" style="height:40px;margin-bottom:12px">let op</div><section class="ui-card" style="height:40px">kaart</section>'))
    expect(await findCrowding(p)).toEqual([])
  })

  test('detects crowding inside a dialog that is still closed', async ({ page: p }) => {
    await p.setContent(page('<dialog class="ui-dialog" aria-label="Verwijderen"><input style="display:block;height:40px"><button class="ui-button" style="display:block;height:40px">Akkoord</button></dialog>'))
    expect(await findCrowding(p)).toEqual([])
    expect((await findDialogCrowding(p)).join('\n')).toContain('dialog "Verwijderen": too close')
  })

  test('detects clipped text', async ({ page: p }) => {
    await p.setContent(page('<div style="width:40px;overflow:hidden;white-space:nowrap">een veel te lange tekst</div>'))
    expect((await findLayoutProblems(p)).join('\n')).toContain('clipped content')
  })

  test('detects too small targets', async ({ page: p }) => {
    await p.setContent(page('<button style="width:16px;height:16px;padding:0">x</button>'))
    expect((await findLayoutProblems(p)).join('\n')).toContain('target smaller than 24px')
  })

  test('exempts links inside running text from the target size rule', async ({ page: p }) => {
    await p.setContent(page('<p style="font-size:12px;line-height:16px">Lees <a href="#x">meer</a> hier.</p>'))
    expect(await findLayoutProblems(p)).toEqual([])
  })

  test('accepts content that scrolls sideways inside a scroll container', async ({ page: p }) => {
    await p.setViewportSize({ width: 375, height: 600 })
    await p.setContent(
      page(
        '<div data-layout-scroll-x style="overflow-x:auto;display:flex;gap:8px">' +
          '<section style="flex:0 0 280px;height:100px">a</section><section style="flex:0 0 280px;height:100px">b</section>' +
          '</div>',
      ),
    )
    expect(await findLayoutProblems(p)).toEqual([])
  })

  test('still flags a scroll container that itself sticks out of the viewport', async ({ page: p }) => {
    await p.setViewportSize({ width: 375, height: 600 })
    await p.setContent(
      page('<div data-layout-scroll-x style="overflow-x:auto;width:500px;height:20px;position:absolute"><div style="width:900px;height:10px"></div></div>'),
    )
    expect((await findLayoutProblems(p)).join('\n')).toContain('outside viewport: <div> ""')
  })

  test('flags a too-wide child in a vertical scroll area (overflow-y alone makes overflow-x auto)', async ({ page: p }) => {
    await p.setViewportSize({ width: 375, height: 600 })
    await p.setContent(page('<div style="overflow-y:auto;height:100px"><div style="width:600px;height:20px"></div></div>'))
    const problems = (await findLayoutProblems(p)).join('\n')
    expect(problems).toContain('unintended horizontal scroll')
    expect(problems).toContain('outside viewport')
  })

  test('does not count wrapped inline siblings as overlapping', async ({ page: p }) => {
    await p.setViewportSize({ width: 375, height: 600 })
    await p.setContent(
      page('<p style="width:200px;margin:0"><span>Een lange zin die over meerdere regels loopt</span> <strong>en verder gaat</strong></p>'),
    )
    expect(await findLayoutProblems(p)).toEqual([])
  })

  test('lets a sticky first column cover the cells that scroll under it', async ({ page: p }) => {
    await p.setViewportSize({ width: 375, height: 600 })
    await p.setContent(
      page(
        '<div data-layout-scroll-x id="wrap" style="overflow-x:auto;width:300px"><table style="border-collapse:separate;border-spacing:0">' +
          '<tr><td style="position:sticky;left:0;background:#fff;min-width:120px">Naam</td><td style="min-width:200px">Rol</td><td style="min-width:200px">Status</td></tr>' +
          '</table></div>',
      ),
    )
    await p.evaluate(() => {
      const wrap = document.getElementById('wrap')
      if (wrap) wrap.scrollLeft = 150
    })
    expect(await findLayoutProblems(p)).toEqual([])
  })

  test('respects data-layout-ignore', async ({ page: p }) => {
    await p.setContent(page('<div data-layout-ignore style="width:3000px;height:10px;position:absolute"></div>'))
    expect((await findLayoutProblems(p)).filter((x) => !x.startsWith('page overflows'))).toEqual([])
  })
})

test.describe('screen selection', () => {
  test.skip(({ viewport }) => viewport?.width !== 1440, 'viewport-independent; runs once')

  const all: Screen[] = [
    { name: 'a', path: '/a', view: 'src/views/AView.vue' },
    { name: 'b', path: '/b', view: 'src/views/BView.vue' },
  ]

  test('runs all screens without a change list', () => {
    expect(selectScreens(undefined, all)).toEqual(all)
  })

  test('runs only changed views', () => {
    expect(selectScreens('src/views/BView.vue\nREADME.md', all).map((s) => s.name)).toEqual(['b'])
  })

  test('runs all screens when shared code changed', () => {
    expect(selectScreens('src/views/BView.vue\nsrc/components/Card.vue', all)).toEqual(all)
  })

  test('runs all screens when a non-screen file under src/views changed', () => {
    expect(selectScreens('src/views/projects/ProjectCard.vue', all)).toEqual(all)
  })

  test('runs all screens when the test setup changed', () => {
    expect(selectScreens('e2e/support/layout.ts', all)).toEqual(all)
  })

  test('runs all screens when the e2e workflow changed', () => {
    expect(selectScreens('.github/workflows/e2e.yml', all)).toEqual(all)
    expect(selectScreens('.env.production', all)).toEqual(all)
    expect(selectScreens('tsconfig.app.json', all)).toEqual(all)
  })

  test('runs nothing for a PR without frontend changes', () => {
    expect(selectScreens('', all)).toEqual([])
  })

  test('runs nothing when no frontend source changed', () => {
    expect(selectScreens('README.md\nCLAUDE.md', all)).toEqual([])
  })
})
