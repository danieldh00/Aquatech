# Release notes per change

A PR does not raise the version number and does not change `VERSION`, `CHANGELOG.md` or
`backend/resources/releases/releases.js` (exception: adding a forgotten audience `for: [...]` to an existing item in
`releases.js`). Instead it adds one file: `changes/<short-name>.md`. After the merge `release.yml`
(`scripts/release/release-notes.js`) gives the change the next version number (patch + 1; after x.y.9 comes x.(y+1).0),
puts the notes in `CHANGELOG.md` and `releases.js` (the version log of the page Nieuws), removes the file and commits
to master. A PR that changes `backend/` or `frontend/` needs such a file.

The file itself is written in Dutch (its text is shown to users):

```
---
titel: Korte titel voor de pagina Nieuws
bump: minor        (optional; only patch or minor, default patch)
---

## Nieuws
- [voorraad.inzien, beheer] Wat een gebruiker merkt, in gewone taal. Tussen [..] de rechten die het punt mogen zien.
- Zonder haakjes ziet iedereen het punt.

## Changelog
Technische beschrijving (markdown), komt onder "## <versie>" in CHANGELOG.md.
```

- `## Nieuws` may be empty or missing (a change without a visible effect); `## Changelog` is required.
- The rights between `[..]` are keys of `backend/app/Domains/Team/Rights.php`, usually `<domain>.inzien` (ADR 0168).
- Never edit a fragment that is already on `develop`: it may be released before your change (ADR 0169), and then `master`
  and `develop` conflict on it. Add your own file; the check `version-must-increase` refuses the edit.
- Docs or CI only, without effect on the app: give the PR the label `geen-releasenotes`; then no file is needed.
- Only the owner raises a major version, by hand.
