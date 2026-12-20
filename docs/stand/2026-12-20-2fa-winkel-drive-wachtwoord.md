# Drive credentials need the password, shop refuses beheer without 2FA (TAK-0309, TAK-0310)

## Wat er staat
- TAK-0309 (audit N-06): PUT /api/admin/backups/drive asks the own password when the Drive copy is on and the client ID, redirect URI, folder or a different client secret is sent. First-time setup with the copy off needs no password. The hint under "Wachtwoord" on Beheer > Koppelingen > Google Drive says so.
- TAK-0310 (audit N-07): shop login refuses a `beheer` user without confirmed 2FA with the existing 403 `two_factor` answer ("Log in via de app"); the concept preview (`?voorbeeld=1`) and the staff button treat such a user, and a disabled account, as not staff.

## Wat nog niet
- No security mail to the admins on a Drive change: `SecurityChangeMail` speaks of "your account" and does not fit without a new template (nice-to-have in the melding). The change stays in the audit log (`backup_drive.ingesteld`).
- `/api/shop/staff` (ShowAppStaffController) is left as is: the old /api/shop/* routes are removed in TAK-0304.

## Keuzes van de bouwer
- A client secret counts as changed only when it differs from the stored one (hash_equals), so re-sending the same secret needs no password.
- Same refusal text for "2FA on" and "2FA not set up yet"; the audit reason differs (`two_factor` / `two_factor_missing`).

## Handwerk voor de eigenaar
- None.
