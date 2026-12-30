# Fewer CI minutes (2026-12-29)

1. **What is there:** pushes to `develop` and `master` skip jobs with a known result (`.github/scripts/al-getest.sh`), `guards` and `semgrep` are one
   job each, light jobs run on `ubuntu-slim`, `release.yml` does not sleep any more and the smoke tests wait on the cheap runner.
2. **What is not:** no own runner, the repository stays public, and the Claude reviews stay on the normal runner. CodeQL is unchanged.
3. **Choices of the builder:** ADR 0182.
4. **Manual work for the owner:** merge the pull request (it changes workflows). `release.yml` and `rooktests.yml` only run from `master`, so the
   first release after this one is their real test.
