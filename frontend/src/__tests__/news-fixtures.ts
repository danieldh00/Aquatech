import type { NewsItem, NewsPage, Release } from '@/api/news'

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

/** The version log as /api/news returns it, newest first. */
export const releaseLog: Release[] = [
  { version: '1.77.8', date: '2026-12-14', title: 'Updates in de nieuwe app', items: [{ text: 'Beheer > Systeem > Updates toont de **draaiende versie**.' }] },
  { version: '1.77.7', date: '2026-12-08', title: 'Sorteren in tabellen', items: [{ text: 'Kolommen sorteren op de echte waarde.' }, { text: 'Ook bedragen.' }] },
]

export function newsPage(items: NewsItem[] = [newsPinned, newsFresh], canPost = true, releases: Release[] = releaseLog): NewsPage {
  return {
    data: items,
    releases,
    seen_release: '1.77.7',
    unread: items.filter((item) => item.is_new).length,
    seen_at: '2026-12-10T08:00:00Z',
    can_post: canPost,
  }
}
