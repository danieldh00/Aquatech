# Winkelaccounts en zakelijke aanvraag
Shop customers register, confirm their mail and reset passwords; businesses request a business account that staff approve.
Where: backend/app/Domains/Webshop/Accounts/, backend/app/Domains/Webshop/Http/Accounts/
ADR: 0048, 0139
Registering with the address of a customer staff made or imported earlier (no account yet) never gets the registrant's account: when the shop can mail, that customer gets its own account with the "wachtwoord instellen" mail (as Klanten > Uitnodigen) and the registration answers 409 `customer_invited`; the registrant's password and details are discarded. Without mail, or for an archived/anonymised customer: 409 `customer_exists`. A shop API error never shows a bare "Server Error": `bootstrap/app.php` turns a 500 under /api/shop into a Dutch line (`webshop.server_error`). Melding: TAK-0152.

Shop login and 2FA: an account with confirmed 2FA, or a user whose mandatory 2FA (ADR 0198) is not set up yet (`RequireConfirmedTwoFactor::isMissingFor`), gets no shop session: 403 `two_factor`, "Log in via de app" (LoginController, audit reason `two_factor` / `two_factor_missing`; TAK-0310).
Registering while the shop cannot mail yet: the account works, but its address stays unconfirmed (`email_verified_at` empty). Once mail works, the next sign-in asks to confirm it. Melding: TAK-0652.
