---
titel: Extra wachtwoordcontrole voor Google Drive en 2FA-check in de webshop
---

## Nieuws
- [beheer] Beheer > Koppelingen > Google Drive vraagt nu ook je eigen wachtwoord als je de Google-app (client ID, secret, redirect URI) of de map wijzigt terwijl de kopie aan staat.
- [beheer] Een beheerder die tweestapsverificatie nog niet heeft ingesteld, kan niet meer inloggen in de webshop en ziet het conceptvoorbeeld van de webshop niet.

## Changelog
- Backups: `UpdateDriveRequest` asks the own password when Drive is on and client ID, redirect URI, folder or a different client secret is sent (Melding: TAK-0309). First-time setup with the copy off stays without password.
- Webshop: `LoginController` refuses a shop session to a `beheer` user without confirmed 2FA (`RequireConfirmedTwoFactor::isMissingFor`), same 403 `two_factor` answer; `AppStaffSession::isStaffUser` (used by `ShopPreview` and the staff button) excludes such users and disabled accounts (Melding: TAK-0310).
