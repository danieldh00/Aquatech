import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { documentLayout, modulesOverview, settingsMap, themeOverview } from '@/__tests__/settings-fixtures'

import { ApiContractError, ApiValidationError } from '../errors'
import {
  fetchDocumentLayout,
  fetchModules,
  fetchSettings,
  fetchTheme,
  updateDocumentLayout,
  updateModules,
  updateSettings,
  updateTheme,
} from '../settings'

describe('settings api', () => {
  it('reads and changes the general settings', async () => {
    const client = fakeApi({ 'GET /api/admin/settings': [200, { data: settingsMap }], 'PUT /api/admin/settings': [200, { data: settingsMap }] })
    await expect(fetchSettings(client)).resolves.toEqual(settingsMap)
    await expect(updateSettings({ aiDailyLimit: 40 }, client)).resolves.toEqual(settingsMap)
  })

  it('refuses a setting of an unknown type', async () => {
    const wrong = { data: { debugMode: { ...settingsMap.debugMode, type: 'json' } } }
    await expect(fetchSettings(fakeApi({ 'GET /api/admin/settings': [200, wrong] }))).rejects.toBeInstanceOf(ApiContractError)
  })

  it('reads and saves the module switches', async () => {
    const client = fakeApi({ 'GET /api/admin/modules': [200, modulesOverview], 'PUT /api/admin/modules': [200, modulesOverview] })
    await expect(fetchModules(client)).resolves.toEqual(modulesOverview)
    await expect(updateModules({ visma: false }, client)).resolves.toEqual(modulesOverview)
  })

  it('reads the theme and passes a contrast error on', async () => {
    const client = fakeApi({
      'GET /api/admin/theme': [200, themeOverview],
      'PUT /api/admin/theme': [422, { message: 'Ongeldig', errors: { navy: ['Te licht.'] } }],
    })
    await expect(fetchTheme(client)).resolves.toEqual(themeOverview)
    const error: unknown = await updateTheme({ navy: '#ffffff', green: '', teal: '' }, client).catch((caught: unknown) => caught)
    expect(error).toBeInstanceOf(ApiValidationError)
    expect((error as ApiValidationError).fieldErrors.navy).toEqual(['Te licht.'])
  })

  it('refuses a theme colour that is not #rrggbb', async () => {
    const wrong = { ...themeOverview, data: { ...themeOverview.data, navy: 'navy' } }
    await expect(fetchTheme(fakeApi({ 'GET /api/admin/theme': [200, wrong] }))).rejects.toBeInstanceOf(ApiContractError)
  })

  it('reads and saves the document layout', async () => {
    const overview = { data: documentLayout, defaults: documentLayout }
    const client = fakeApi({ 'GET /api/admin/document-layout?kind=handel': [200, overview], 'PUT /api/admin/document-layout?kind=handel': [200, overview] })
    await expect(fetchDocumentLayout('handel', client)).resolves.toEqual(overview)
    await expect(updateDocumentLayout(documentLayout, 'handel', client)).resolves.toEqual(overview)
  })
})
