# CI job "backend": room on a slow runner (TAK-0439)

**Done**
- Pint runs with `--parallel`: same files and rules, 82 s became 30 s on 4 cores in the sandbox. In CI it took 2 to 3 minutes of the job.
- The limit of the job goes from 20 to 30 minutes. Ten successful runs of 2026-12-23 took 10 to 17 minutes, of which the tests 7.5 to 12.5.
  A runner that is twice as slow needs more than 20 minutes for the tests alone, so a faster Pint is not enough.

**Choices**
- Pint, PHPStan, the tests and the coverage threshold all still run and still block; nothing is skipped.
- Pint only on changed files was not chosen: a change of rules or of Pint itself would then go unnoticed.

**Work for the owner**
- Merge this PR (workflow file).
