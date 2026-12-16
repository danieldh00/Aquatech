# Prijsafspraken part 2: Beheer > Prijsafspraken (Melding: TAK-0043)

1. **What exists:** default groups (migration 0550), API for groups and the matrix (`/api/price-agreements`, right `beheer`), screen Beheer > Verkoop > Prijsafspraken with expandable categories, inherited values greyed, discounts and surcharges coloured, customer count per group, rename and delete (asks where customers go).
2. **What not yet:** prices are not applied yet (slice 4); customer card (slice 3); Nieuwe aanmeldingen (slice 5). The old Zakelijke kortingen screen stays until slice 4.
3. **Builder choices:** a value without sign is a discount (as in the screen proposal), `+` marks a surcharge, 0 stops inheritance; new menu group "Verkoop" in Beheer.
4. **Rollout:** no manual steps.
5. **Manual work for the owner:** none.
