# Security points (Meldingen: TAK-0652, TAK-0653, TAK-0654)

- Leaked passwords: the check could not reach its service from the containers. Its host is now on the egress list, and the smoke test fails without it.
- Shop accounts: an address counts as confirmed only after proof, also when the shop cannot mail yet.
- `RouteRightsTest` has the list of /api routes without a sign-in, each with its reason. A new one outside the list fails.
- 2FA is mandatory with any right on customers, quotes, sales orders or invoices. Fitters and pickers keep their password only (ADR 0198).
- The link of a guest order stops after 2 years. Retention already cleared finished orders by then; this also covers the others.
- The texts of the website are cleaned in the take-over, after the checksums. On the texts in the website's own repository: 511 checked, layout, headings and images the same.
- gitleaks: no folders with tests exempt any more, only known made-up keys by value. The whole history is clean.
- Dependabot for images and Actions. How its PRs get their checks: `docs/afhankelijkheden.md`.
- Owner: the server tasks 049 (apps01) and 015 (VPS) put the new host in the running network; until then the check lets every password through, as before. Tell staff with an
  office role that they set up 2FA once, before the release.
