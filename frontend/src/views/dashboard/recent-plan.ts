/** The last draft of the planner, kept in this browser (key of the planner), shown as "Verder werken" on the dashboard. */
export interface RecentPlan {
  name: string
  description: string
}

const STORAGE_KEY = 'aquatech-beregeningsplanner-v1'

/** Plural of "vlak" and "sproeier" like the old dashboard: 1 vlak, 2 vlakken. */
function count(amount: number, one: string, many: string): string {
  return `${String(amount)} ${amount === 1 ? one : many}`
}

/** Draft of this owner (`<user>@<tenant>`) with something drawn; null for no draft, another owner or an empty plan. */
export function recentPlanOf(storage: Pick<Storage, 'getItem'>, owner: string): RecentPlan | null {
  let data: unknown = null
  try {
    data = JSON.parse(storage.getItem(STORAGE_KEY) ?? 'null')
  } catch {
    return null
  }
  if (typeof data !== 'object' || data === null) return null
  const draft = data as { owner?: unknown; meta?: { name?: string; customer?: string; address?: string }; areas?: unknown[]; sprinklers?: unknown[] }
  if (draft.meta === undefined || typeof draft.owner !== 'string' || draft.owner !== owner) return null
  const areas = Array.isArray(draft.areas) ? draft.areas.length : 0
  const sprinklers = Array.isArray(draft.sprinklers) ? draft.sprinklers.length : 0
  if (areas === 0 && sprinklers === 0) return null
  const subtitle = [draft.meta.customer, draft.meta.address].filter((part) => typeof part === 'string' && part !== '').join(' · ')
  return {
    name: draft.meta.name !== undefined && draft.meta.name !== '' ? draft.meta.name : 'Beregeningsplan',
    description: `${subtitle === '' ? '' : `${subtitle} · `}${count(areas, 'vlak', 'vlakken')}, ${count(sprinklers, 'sproeier', 'sproeiers')}`,
  }
}
