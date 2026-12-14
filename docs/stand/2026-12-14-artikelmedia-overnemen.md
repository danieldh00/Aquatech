# Article pictures and PDFs from the old app (2026-12-14)

- Done: take-over step `artikelmedia:import-oud --auto` (ADR 0146) opens the old `item_images` (with thumbnail) and
  `item_documents` with `LEGACY_MASTER_KEY_FILE` and stores them per article through `ArticleMedia`; step in
  `entrypoint.sh` right after the articles, shown in Beheer > Systeem > Overname oude app.
- Found on proef: the shop showed no product photos because `artikelen:import-oud` only counted them.
- Follows: nothing; the proef picks it up at its next image update (migrate container runs the step).
