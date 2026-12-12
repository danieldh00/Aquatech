#!/usr/bin/env node
// Guards the size of the main bundle (ADR 0014): the JavaScript that index.html loads on every first visit
// (the entry script plus its modulepreload links) may not exceed the budget, gzipped.
// Usage: node scripts/bundle-budget.mjs [dist-dir]   (run after `npm run build-only`)
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { gzipSync } from 'node:zlib'

const BUDGET_KB = 50
const dist = process.argv[2] ?? 'dist'
const html = readFileSync(join(dist, 'index.html'), 'utf8')

/** @type {Set<string>} */
const files = new Set()
for (const match of html.matchAll(/<(?:script|link)\b[^>]*>/g)) {
  const tag = match[0]
  const isEntry = tag.startsWith('<script') && /type="module"/.test(tag)
  const isPreload = tag.startsWith('<link') && /rel="modulepreload"/.test(tag)
  const url = /(?:src|href)="([^"]+\.js)"/.exec(tag)?.[1]
  if ((isEntry || isPreload) && url !== undefined) files.add(url.replace(/^\/app\//, ''))
}
if (files.size === 0) {
  console.error('Geen hoofdbundel gevonden in index.html.')
  process.exit(1)
}

let total = 0
for (const file of files) {
  const size = gzipSync(readFileSync(join(dist, file))).length
  total += size
  console.log(`${(size / 1024).toFixed(1).padStart(7)} KB gzip  ${file}`)
}
const totalKb = total / 1024
console.log(`${totalKb.toFixed(1).padStart(7)} KB gzip  totaal (grens ${String(BUDGET_KB)} KB)`)
if (totalKb > BUDGET_KB) {
  console.error('Hoofdbundel te groot: maak het scherm of onderdeel lazy (frontend/CLAUDE.md, Snelheid).')
  process.exit(1)
}
