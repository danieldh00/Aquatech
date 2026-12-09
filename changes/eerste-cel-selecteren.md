---
titel: Eerste cel selecteert de rij
---

## Nieuws
- In elke tabel met selectievakjes zet een klik in de eerste cel (naast het vakje) de rij aan of uit, zonder de rij te openen.

## Changelog
`shared/pager.js`: klikluisteraar (capture) op het document; een klik in de eerste cel van een rij met precies één selectievakje zet dat vakje om en stopt de klik (`selectBoxFor`), alleen in `table.grid` zonder `data-no-select-click` en niet na tekst selecteren. Links, knoppen en labels in de cel blijven werken. Test in `pager.test.js`.
