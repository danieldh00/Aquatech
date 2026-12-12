/** Example answers of the /api/team routes, shared by the unit tests of the API client and the Beheer screens. */

export const roleBeheerder = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000a001',
  key: 'beheerder',
  name: 'Beheerder',
  description: 'Alles beheren.',
  kind: 'medewerker',
  rights: ['plannen', 'beheer'],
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
  rights: ['plannen', 'werkorders'],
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
  rights: ['plannen'],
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

export const rightsCatalogue = {
  data: [
    { key: 'plannen', label: 'Beregeningsplanner', description: 'Plannen tekenen.', kinds: ['medewerker', 'klant'], locked: false, needs: [] },
    { key: 'plannen.alle', label: 'Alle plannen', description: 'Alle plannen inzien.', kinds: ['medewerker'], locked: false, needs: ['plannen'] },
    { key: 'plannen.goedkeuren', label: 'Plannen goedkeuren', description: 'Plannen goedkeuren.', kinds: ['medewerker'], locked: false, needs: ['plannen.alle'] },
    { key: 'werkorders', label: 'Werkorders en klantdossiers', description: 'Werkorders.', kinds: ['medewerker'], locked: false, needs: [] },
    { key: 'portaal', label: 'Klantportaal', description: 'Mijn portaal.', kinds: ['klant'], locked: false, needs: [] },
    { key: 'beheer', label: 'Beheer', description: 'Gebruikers en rollen.', kinds: [], locked: true, needs: [] },
  ],
  kinds: { medewerker: 'Medewerker', klant: 'Klant' },
}

export const userActive = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000b001',
  name: 'Anna de Vries',
  email: 'anna@example.com',
  phone: '0612345678',
  role: { key: 'installateur', name: 'Installateur' },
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
