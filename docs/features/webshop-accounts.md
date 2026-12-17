# Winkelaccounts en zakelijke aanvraag
Shop customers register, confirm their mail and reset passwords; businesses request a business account that staff approve.
Where: backend/app/Domains/Webshop/Accounts/, backend/app/Domains/Webshop/Http/Accounts/
ADR: 0048, 0139
Registering with the address of a customer staff made or imported earlier (no account yet) links the account to that customer instead of a second one, but only when the address still has to be confirmed; otherwise 409 `customer_exists` with a Dutch message. A shop API error never shows a bare "Server Error": `bootstrap/app.php` turns a 500 under /api/shop into a Dutch line (`webshop.server_error`). Melding: TAK-0152.
