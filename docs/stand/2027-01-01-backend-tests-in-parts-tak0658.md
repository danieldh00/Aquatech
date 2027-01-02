# Backend tests in four parts (TAK-0658)

- `app-ci.yml`: `backend-stijl` (audit, Pint, PHPStan), `backend-tests` (four parts, each with its own PostgreSQL) and `backend` (all green, coverage together at least 80%). `ci` stays the required check.
- Pint still checks everything. It runs next to the tests now, so its one and a half minutes no longer count.
- An empty `.env` in the test jobs: without it every test had a warning in the log.
- More parts: change the list `deel` in the workflow, nothing else.
- First run: the slowest part 5.5 minutes, the whole backend 6 minutes; 3797 tests and 95.1% coverage, the same as in one job.
- The backend job now also starts for the files outside `backend/` that its tests use: the nginx configuration, the VPS task script, the planner kernel, the API contracts, the website pages and three files with shared constants.
- Replaces PR 1429 (limit of 45 minutes). The owner merges this pull request.
