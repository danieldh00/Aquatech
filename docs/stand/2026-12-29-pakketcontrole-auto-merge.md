# Package updates merge by themselves (TAK-0547)

- `pakketten.yml` turns on auto-merge (squash) for its own PR. The ruleset of `develop` still decides: all required checks and both
  Claude reviews have to be green. A draft stays open. A PR that is already open gets it too.
- Owner decision of 2026-12-29. Only for this workflow, which changes nothing but lock files.
- Tested locally with a fake `gh` and a local git remote: new PR, same update again, newer update, draft.
