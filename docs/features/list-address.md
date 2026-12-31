# Lijsten: zoekopdracht, filters en pagina in het adres
Every list keeps its search, filters, sort and page in the address. Going back, reloading and sharing the link show the same list.
Where: frontend/src/composables/useListAddress.ts, frontend/src/composables/listReturn.ts
Melding: TAK-0545

- A list screen passes its filters to `useListAddress(fields, { page, pageSize, load })` and has no watchers of its own. A field is one of `textField` (waits for a pause in typing), `choiceField`, `flagField`, `dayField`, `idField`, `sortField` (the server sorts) or `rowSortField` (the table sorts, with `v-model:row-sort` on `UiTable`). Names in the address are Dutch: `zoek`, `status`, `van`, `tot`, `sorteer`, `pagina`, `per_pagina`.
- Only values that differ from the start of the screen are in the address. A value the screen does not know is ignored, never sent to the server. A page past the end becomes the last page (`UiPager`).
- A field with `start` has a start value that can change while the list is open (Soort follows the chosen part, TAK-0621). Any value of it but the empty one is always in the address, so a link shared with a part chosen shows the same list to somebody who chose another part. From "Beide" the address has no Soort, and the reader's own part applies.
- The composable does not do the first load. `filtered` tells that the address asks for something else than the plain first page, so the screen loads itself instead of using the page loaded ahead.
- A filter replaces the address (no extra step in the browser history). It never writes while the user is on the way to another screen.
- The trail in the top bar and a screen that closes itself use `backToList(name)`: the last list on screen with its filters. The menu always opens the plain list.
- Planning keeps the day and the weekend; the view and the installer are remembered per device.
- `list-address.spec.ts` fails when a new screen with a pager or a search does not use the composable. Exceptions are listed there with the reason.
- The search text is in the address, so it is in the browser history of the user and in a link that is shared. Whoever opens the link sees only what the own rights allow.
