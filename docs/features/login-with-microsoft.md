# Login with Microsoft
Staff sign in with the Microsoft account of the own organisation, so the second step is only needed at Microsoft. The account in the app stays the same; password plus code keeps working as the emergency way in.
Where: backend/app/Domains/Auth/Microsoft/, backend/app/Domains/Auth/Http/Microsoft/, backend/app/Domains/Auth/microsoft-routes.php, backend/lang/nl/microsoft.php, frontend/src/views/MicrosoftTerugView.vue, frontend/src/components/security/MicrosoftAccount.vue, frontend/src/views/koppelingen/MicrosoftInloggenView.vue, frontend/src/api/microsoft.ts
ADR: 0182, 0183
- The server itself calls Microsoft at every sign-in, so a stack with a closed way out needs `EGRESS=microsoft` (servertaak 0027, ADR 0185).
- Off until Beheer > Koppelingen > Microsoft (inloggen) is set up (Melding: TAK-0574): tenant id, client id and secret, per organisation. Only `beheer` may change them. "Automatisch inrichten" makes an own app registration "AquaTech Hub inloggen", apart from the one for mail.
- Linking is done by each user in Mijn profiel, with the password and a code of the authenticator app. An account is recognised by tenant id and object id, never by e-mail address: nobody is linked automatically. One Microsoft account belongs to one user.
- The second step is skipped only when Microsoft says there was one, or when an administrator left it to Microsoft (`amr` holds `mfa`, an optional claim of the app registration). Otherwise the own code follows, through the normal challenge.
- An administrator can leave the second step to Microsoft (`microsoftLoginTrustMfa`, off by default, Melding: TAK-0576): then the own code is never asked after a sign-in with Microsoft. Only safe when the tenant requires MFA of everybody. Another tenant id turns it off again. The password keeps its code.
- The audit log shows the reported methods (`methods`, empty = Microsoft reported nothing) in `auth.microsoft_passed` and `auth.microsoft_code_asked`.
- Refused: another tenant, a guest, an account that is not linked, a disabled user, a customer.
- Microsoft returns to the page `/app/microsoft`, which calls the API itself: the session cookie is SameSite=Strict and does not travel along with a redirect from another site. The page removes the code from the address first.
- Turning off the own two-step verification removes the link too. An administrator who resets someone's also removes it, as that person must prove who they are again.
- Linking and unlinking are in the audit log and mail the owner of the account.
- Browser test without Microsoft: a local HTTPS server that plays login.microsoftonline.com (hosts file plus `curl.cainfo`); no code in the app for it.
