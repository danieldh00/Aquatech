import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { newsFresh, newsPage } from '@/__tests__/news-fixtures'

import { ApiContractError, ApiValidationError } from '../errors'
import { createNews, deleteNews, fetchNews, markNewsSeen, updateNews } from '../news'

const input = { title: 'Nieuwe bus', body: 'Tekst', audience: 'medewerkers' as const, pinned: false }

describe('news api', () => {
  it('reads the page with the unread count', async () => {
    const client = fakeApi({ 'GET /api/news': [200, newsPage()] })
    await expect(fetchNews(client)).resolves.toEqual(newsPage())
  })

  it('rejects an unknown audience or a missing new mark', async () => {
    const wrongAudience = fakeApi({ 'GET /api/news': [200, newsPage([{ ...newsFresh, audience: 'klanten' as 'iedereen' }])] })
    await expect(fetchNews(wrongAudience)).rejects.toBeInstanceOf(ApiContractError)
    const withoutMark = Object.fromEntries(Object.entries(newsFresh).filter(([key]) => key !== 'is_new'))
    const client = fakeApi({ 'GET /api/news': [200, { ...newsPage([]), data: [withoutMark] }] })
    await expect(fetchNews(client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('places, changes and removes a message', async () => {
    const client = fakeApi({
      'POST /api/news': [201, { data: newsFresh, mailed: 3 }],
      [`PUT /api/news/${newsFresh.id}`]: [200, { data: newsFresh }],
      [`DELETE /api/news/${newsFresh.id}`]: [204],
    })
    await expect(createNews({ ...input, mail: true }, client)).resolves.toEqual({ data: newsFresh, mailed: 3 })
    await expect(updateNews(newsFresh.id, input, client)).resolves.toEqual(newsFresh)
    await expect(deleteNews(newsFresh.id, client)).resolves.toBeUndefined()
  })

  it('passes field errors of a refused message on', async () => {
    const client = fakeApi({ 'POST /api/news': [422, { message: 'Ongeldig', errors: { title: ['Titel is verplicht.'] } }] })
    const error: unknown = await createNews({ ...input, mail: false }, client).catch((caught: unknown) => caught)
    expect(error).toBeInstanceOf(ApiValidationError)
    expect((error as ApiValidationError).fieldErrors.title).toEqual(['Titel is verplicht.'])
  })

  it('marks everything as seen', async () => {
    const client = fakeApi({ 'POST /api/news/seen': [200, { unread: 0 }] })
    await expect(markNewsSeen(client)).resolves.toBe(0)
  })
})
