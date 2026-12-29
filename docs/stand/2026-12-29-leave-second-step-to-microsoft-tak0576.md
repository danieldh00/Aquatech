# Leave the second step to Microsoft (Melding: TAK-0576)

- Setting in Beheer > Koppelingen > Microsoft (inloggen), off by default. See ADR 0183 and docs/features/login-with-microsoft.md.
- Tested with a simulated Microsoft only. Whether the real one reports `amr` shows in the audit log after a real sign-in.
- For the owner: check that the tenant requires MFA of everybody, then turn the setting on.
