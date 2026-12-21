import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'

import { describe, expect, it } from 'vitest'

/**
 * Guard for TAK-0319: the header bar is sticky, so an element that sticks to the top of the screen with `top: 0` (or a
 * plain px value) slides behind it and part of the content disappears. Every `position: sticky` rule with a `top`
 * must offset by `--topbar-height`. Add an exception below only for a bar that sits above the header or in its own
 * scroll box, and say why.
 */
const root = join(import.meta.dirname, '..', '..')
const folders = ['src', 'shop-assets', 'public']
const exceptions = [
  // The header bar itself and its twin in the first-paint shell.
  /(^|[\s,])\.topbar\b/,
  /\.shell-header\b/,
  // Banners above the header bar (in the page flow, in front of it).
  /\.imp-bar\.customer-view-bar/,
  /body\.updating::before/,
  // Sticks inside `.pg` (overflow: hidden), never to the page.
  /\.pg-head\b/,
  // The old Beregeningsplanner has its own shell (own top bar, own scroll box).
  /^src\/planner\//,
]

function files(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)
    if (name === 'node_modules' || name === '__tests__') return []
    if (statSync(path).isDirectory()) return files(path)
    return /\.(css|vue)$/.test(name) ? [path] : []
  })
}

describe('sticky elements stay below the header bar', () => {
  it('uses --topbar-height in every sticky top offset', () => {
    const offenders: string[] = []
    for (const folder of folders) {
      for (const file of files(join(root, folder))) {
        const name = relative(root, file)
        if (exceptions.some((rule) => rule.test(name))) continue
        const text = readFileSync(file, 'utf8')
        for (const match of text.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
          const selector = (match[1] ?? '').trim()
          const body = match[2] ?? ''
          if (!/position:\s*sticky/.test(body)) continue
          const top = /(?:^|[;\s])top:\s*([^;]+)/.exec(body)?.[1]
          if (top === undefined || exceptions.some((rule) => rule.test(selector))) continue
          if (!top.includes('--topbar-height')) offenders.push(`${name}: ${selector.split('\n').pop() ?? selector} { top: ${top.trim()} }`)
        }
      }
    }
    expect(offenders).toEqual([])
  })
})
