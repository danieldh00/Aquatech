---
name: adr-toevoegen
description: Add a decision record in docs/adr/ with a collision-free number. Use when a PR takes a decision that others could ask about again.
disable-model-invocation: true
---

# Add an ADR

ADRs are numbered by parallel threads; numbers collided before (two 0133, two 0138). Take the number at the last moment.

1. Skip when no decision was taken, or when an ADR already covers it (`scripts/adr-index.sh | grep -i <topic>`).
2. Number: highest `NNNN` in `docs/adr/` on `origin/develop` plus 1:
   `git fetch -q origin develop && git ls-tree --name-only origin/develop docs/adr/ | sed -E 's#.*/([0-9]{4})-.*#\1#' | grep -E '^[0-9]{4}$' | sort | tail -1`
3. File `docs/adr/NNNN-<topic-in-kebab-case>.md`, English, short:
   ```
   # ADR NNNN: Title

   Status: accepted (YYYY-MM-DD)

   ## Context
   ## Decision
   ## Consequences
   ```
   Never edit `docs/adr/README.md` (a shared list caused conflicts); `scripts/adr-index.sh` builds the list.
4. Before the push fetch `develop` again. If another file now has your number, take the next free one: rename the file and change its first line. No need to ask or report this.
5. Superseding an old ADR: set its status line to `superseded by NNNN`, nothing else.
