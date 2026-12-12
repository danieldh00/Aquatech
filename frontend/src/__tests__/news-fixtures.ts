import type { NewsItem, NewsPage } from '@/api/news'

/** Messages as /api/news returns them. */
export const newsPinned: NewsItem = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000c0001',
  title: 'Kerstsluiting',
  body: 'Tussen kerst en oud en nieuw zijn we dicht.\n\nFijne feestdagen!',
  audience: 'iedereen',
  pinned: true,
  author_name: 'Eigenaar',
  published_at: '2026-12-01T09:00:00Z',
  updated_at: '2026-12-01T09:00:00Z',
  is_new: false,
}

export const newsFresh: NewsItem = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000c0002',
  title: 'Nieuwe bus',
  body: 'Vanaf maandag rijden we met de nieuwe bus.',
  audience: 'medewerkers',
  pinned: false,
  author_name: 'Anna de Vries',
  published_at: '2026-12-11T15:30:00Z',
  updated_at: '2026-12-11T15:30:00Z',
  is_new: true,
}

export function newsPage(items: NewsItem[] = [newsPinned, newsFresh], canPost = true): NewsPage {
  return { data: items, unread: items.filter((item) => item.is_new).length, seen_at: '2026-12-10T08:00:00Z', can_post: canPost }
}
