# Parts of the company: Aquatechshop and Aquatechservice
The menu shows which entries belong to the webshop, which to the installation work and which to both, and the user can choose one part. Melding: TAK-0621.
Where: frontend/src/part.ts, frontend/src/components/PartSwitch.vue, frontend/src/navigation.ts (`part`, `partsIn`, `forPart`, `zonesOf`), frontend/src/composables/usePartKind.ts

- It is a view, not a lock: nobody gains or loses a right, and a link or the search still opens a screen of the other part.
- Menu: a blue block Aquatechshop (Bestellingen, Verkooprapport), an orange block Aquatechservice (Installatie with Klantdossiers), and "Voor allebei" (Verkoop, Magazijn, Artikelen, Inkoop, Beheer). Aanvragen is its own heading with an entry per site.
- A new menu entry gets `part` on the item or the group; `'both'` puts a group under "Voor allebei".
- The switch Beide / Aquatechshop / Aquatechservice is in the top bar from 1100 px, below that in the menu. It only shows for somebody who sees entries of both parts; for others an old choice is cleared.
- The choice is kept per user in this browser (`aquatech_part_<user id>`), like the open menu group and the collapsed sidebar. A page of a group unfolds that group; a page without one (Overzicht, Beheer) leaves the menu as it was (Melding: TAK-0681).
- Lists of quotes, orders, work orders and invoices start with the filter Soort on the chosen part: Handel is Aquatechshop, Installatie is Aquatechservice. The user can change the filter; a choice in the address wins. Links behind a count (tasks, KPI's, tiles) go through `ofBothParts`, because those counts cover both parts.
- The planner draws its own menu (`src/planner/nav.ts`) from the same data and follows the choice; the switch itself is in the app.
- Colours: the variables `--color-part-*` in `public/huisstijl.css`.
