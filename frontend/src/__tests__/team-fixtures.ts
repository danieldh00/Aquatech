/** Example answers of the /api/team routes, shared by the unit tests of the API client and the Beheer screens. */

export const roleBeheerder = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000a001',
  key: 'beheerder',
  name: 'Beheerder',
  description: 'Alles beheren.',
  kind: 'medewerker',
  rights: ['plannen.inzien', 'beheer'],
  locked: true,
  is_default: true,
  users_count: 1,
}

export const roleInstallateur = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000a002',
  key: 'installateur',
  name: 'Installateur',
  description: null,
  kind: 'medewerker',
  rights: ['plannen.inzien', 'werkorders.inzien', 'werkorders.bewerken'],
  locked: false,
  is_default: true,
  users_count: 3,
}

export const roleOwn = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000a003',
  key: 'werkvoorbereider',
  name: 'Werkvoorbereider',
  description: null,
  kind: 'medewerker',
  rights: ['plannen.inzien'],
  locked: false,
  is_default: false,
  users_count: 0,
}

export const roleKlant = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000a004',
  key: 'klant',
  name: 'Klant',
  description: null,
  kind: 'klant',
  rights: ['portaal'],
  locked: false,
  is_default: true,
  users_count: 0,
}

export const roles = [roleBeheerder, roleInstallateur, roleOwn, roleKlant]

const staff = { kinds: ['medewerker'], locked: false }

/** A small catalogue with every type of right: levels, extra actions, sensitive data, mobile, customer and locked. */
export const rightsCatalogue = {
  data: [
    ...['plannen:Beregeningsplanner', 'werkorders:Werkorders', 'inkoop:Inkoop'].flatMap((entry) => {
      const [domain = '', label = ''] = entry.split(':')
      return ['inzien', 'bewerken', 'volledig'].map((level, index, levels) => ({
        ...staff, key: `${domain}.${level}`, label: `${label}: ${level}`, description: label, type: 'niveau', domain,
        needs: [
          ...(index > 0 ? [`${domain}.${levels[index - 1] ?? ''}`] : []),
          ...(domain === 'inkoop' && level === 'bewerken' ? ['gegevens.inkoopprijzen'] : []),
        ],
      }))
    }),
    { ...staff, key: 'plannen.alle', label: 'Beregeningsplanner: alle plannen', description: 'Alle plannen inzien.', needs: ['plannen.bewerken'], type: 'actie', domain: 'plannen' },
    { ...staff, key: 'plannen.goedkeuren', label: 'Beregeningsplanner: goedkeuren', description: 'Plannen goedkeuren.', needs: ['plannen.alle'], type: 'actie', domain: 'plannen' },
    { ...staff, key: 'gegevens.inkoopprijzen', label: 'Inkoopprijzen & kostprijs', description: 'Inkoopprijs en kostprijs.', needs: [], type: 'gegevens', domain: null },
    { ...staff, key: 'mobiel.app', label: 'Mobiele app', description: 'De mobiele app.', needs: [], type: 'mobiel', domain: null },
    { ...staff, key: 'mobiel.werkorders', label: 'Mobiele app: Werkorders', description: 'Werkorders in de app.', needs: ['mobiel.app', 'werkorders.inzien'], type: 'mobiel', domain: 'werkorders' },
    { key: 'portaal', label: 'Klantportaal', description: 'Mijn portaal.', kinds: ['klant'], locked: false, needs: [], type: 'klant', domain: null },
    { key: 'beheer', label: 'Gebruikers & rollen', description: 'Alleen Beheerder.', kinds: [], locked: true, needs: [], type: 'beheer', domain: null },
  ],
  kinds: { medewerker: 'Medewerker', klant: 'Klant' },
  groups: { verkoop: 'Verkoop', logistiek: 'Logistiek', beheer: 'Beheer' },
  levels: { inzien: 'Inzien', bewerken: 'Bewerken', volledig: 'Volledig' },
  domains: [
    { key: 'plannen', group: 'verkoop', label: 'Beregeningsplanner', description: 'Plannen tekenen.' },
    { key: 'werkorders', group: 'verkoop', label: 'Werkorders', description: 'Werkorders.' },
    { key: 'inkoop', group: 'logistiek', label: 'Inkoop', description: 'Inkooporders.' },
  ],
  templates: [{ key: 'monteur', label: 'Monteur', rights: ['werkorders.bewerken', 'mobiel.werkorders'] }],
}

export const userActive = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000b001',
  name: 'Anna de Vries',
  email: 'anna@example.com',
  phone: '0612345678',
  role: { key: 'installateur', name: 'Installateur' },
  rights_added: [] as string[],
  rights_removed: [] as string[],
  disabled: false,
  disabled_at: null,
  invite_pending: false,
  two_factor_enabled: true,
}

export const userInvited = {
  ...userActive,
  id: '0193a1c2-7d4e-7f00-8a00-00000000b002',
  name: 'Bram Jansen',
  email: 'bram@example.com',
  phone: null,
  invite_pending: true,
  two_factor_enabled: false,
}

export const userDisabled = {
  ...userActive,
  id: '0193a1c2-7d4e-7f00-8a00-00000000b003',
  name: 'Carla Smit',
  email: 'carla@example.com',
  disabled: true,
  disabled_at: '2026-12-01T10:00:00Z',
}

export function userPage(data: unknown[], total = data.length) {
  return { data, total, page: 1, per_page: 25 }
}
