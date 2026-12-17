import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

/**
 * Melding: TAK-0150. The Start screen scrolled on the iPhone because its minimum height was a calc() of the viewport
 * minus guessed paddings and the safe-area inset was subtracted once too few. The shell now fills the screen with flex;
 * a calc() on the viewport height in the Start view would bring the guess back.
 */
describe('mobile app shell sizing', () => {
  it('Start fills the shell with flex, not with a viewport calc', () => {
    const start = readFileSync(resolve(process.cwd(), 'src/pwa/views/PwaStartView.vue'), 'utf8')
    expect(start).not.toMatch(/100d?vh/)
    expect(start).toMatch(/\.pwa-start \{[^}]*flex: 1 0 auto/)
  })

  it('the shell is a flex column that scrolls inside, between header and tab bar', () => {
    const app = readFileSync(resolve(process.cwd(), 'src/pwa/PwaApp.vue'), 'utf8')
    expect(app).toMatch(/body\.pwa \.app-main \{[^}]*position: fixed/)
    expect(app).toMatch(/body\.pwa \.app-main \{[^}]*inset: var\(--pwa-bar-h/)
    expect(app).toMatch(/body\.pwa \{\s*overflow: hidden/)
    expect(app).toMatch(/flex: 1 0 auto/)
  })
})
