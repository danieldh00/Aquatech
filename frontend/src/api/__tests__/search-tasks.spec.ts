import { describe, expect, it, vi } from 'vitest'

import { fakeApi, stubFetch } from '@/__tests__/fake-api'
import { dropPreloads } from '@/preload-generation'

import { ApiContractError } from '../errors'
import { search } from '../search'
import { fetchTasks, openTasks, refreshTasks, taskTotal } from '../tasks'

const task = { key: 'in-te-plannen', title: 'Werkorders in te plannen', count: 2, route: '/werkorders', items: [{ label: 'WO-1', meta: 'Jansen', route: '/werkorders/1' }] }

describe('search api', () => {
  it('encodes the text and returns the groups', async () => {
    const groups = [{ key: 'klanten', title: 'Klanten', items: [{ id: '1', title: 'Jan', subtitle: 'Nunspeet', href: '/klanten/1' }] }]
    const client = fakeApi({ 'GET /api/search?q=jan%20de': [200, { groups }] })
    await expect(search('jan de', undefined, client)).resolves.toEqual(groups)
  })

  it('rejects a reply without groups', async () => {
    const client = fakeApi({ 'GET /api/search?q=x': [200, {}] })
    await expect(search('x', undefined, client)).rejects.toBeInstanceOf(ApiContractError)
  })
})

describe('tasks api', () => {
  it('reads the tasks and sums the open points', async () => {
    const client = fakeApi({ 'GET /api/tasks': [200, { tasks: [task, { ...task, key: 'b', count: 3 }] }] })
    const tasks = await fetchTasks(client)
    expect(tasks).toHaveLength(2)
    expect(taskTotal(tasks)).toBe(5)
    expect(taskTotal([])).toBe(0)
  })

  it('rejects a task without a count', async () => {
    const client = fakeApi({ 'GET /api/tasks': [200, { tasks: [{ ...task, count: 'veel' }] }] })
    await expect(fetchTasks(client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('keeps the shared list when refreshing fails', async () => {
    openTasks.tasks = [task]
    openTasks.loaded = true
    await refreshTasks()
    expect(openTasks.tasks).toEqual([task])
  })

  it('drops an answer that arrives after the session ended', async () => {
    openTasks.tasks = []
    stubFetch({ 'GET /api/tasks': [200, { tasks: [task] }] })
    const refreshing = refreshTasks()
    dropPreloads()
    await refreshing
    vi.unstubAllGlobals()
    expect(openTasks.tasks).toEqual([])
  })
})
