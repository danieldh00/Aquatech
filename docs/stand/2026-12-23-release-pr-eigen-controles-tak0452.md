# A release PR waits for its own checks (TAK-0452)

- Seen on PR 1242: it merged while its own `ci` was still running, because the push run on `develop` had left a green `ci`, `e2e` and
  `images` on the same commit. Its own `ci` turned red two minutes later. Both Claude reviews had run on the PR itself.
- `release-gate.js` now always puts a merge of `master` on the release branch, also when `develop` has `master` already. That
  commit has no checks yet, so auto-merge waits for the runs of the PR. The files stay the same.
- Test: "the release branch never sits on a commit of develop" in `release-gate.test.js`, with and without `master` merged back.
- No workflow file or ruleset changed. Proof on GitHub follows with the first release PR after the merge.
- Left: a release PR that was closed and opened again on exactly the same commit still counts the checks of its first round.
