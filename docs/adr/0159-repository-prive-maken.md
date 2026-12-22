# ADR 0159: Make the repository private (self-hosted runner, private images, read-only tokens)

Status: accepted (2026-12-16)

## Context
The repository is public to keep the code away from others. On the free plan a private repository gets ~2000 workflow
minutes a month (we use ~7000 per 14 days) and, without GitHub Pro, no rulesets or auto-merge. GHCR packages of a
public repository stay public (the images contain the code), and the servers fetch raw files, the API and images
without a credential. Daniël takes GitHub Pro (private rulesets, auto-merge, 3000 minutes, 2 GB packages).

## Decision
1. **CI runs on our own runner** (all workflows except `claude-review.yml`: claude-code-action refuses to run when that file differs from master, so it stays on hosted runners). `runs-on` of every workflow is `${{ fromJSON(vars.RUNS_ON || '"ubuntu-latest"') }}`.
   With the repository variable `RUNS_ON` unset nothing changes; set it to `["self-hosted","aquatech"]` to move CI
   and unset it to move back (the rollback is one variable, no PR). The runner is its own VM on the Proxmox host
   (`ops/servertaken/0012-runner-vm.sh`: Ubuntu 24.04, Docker, QEMU, 4 vCPU, 6 GB, 80 GB), never apps01, with no
   route to the LAN: the task writes a Proxmox VM firewall (inbound drop, outbound drops the private ranges, LAN DNS allowed via `CIVM_DNS`) and refuses when the cluster firewall is off. The runner is not ephemeral, so jobs with secrets or signing (`images.yml` publish, `release.yml` prepare and publish) stay on GitHub-hosted runners, and a job-completed hook wipes the Docker login and workspace after each job. **One runner per VM**: jobs publish fixed ports (PostgreSQL 5432, smoke tests 3300/3301), so two
   runners on one VM would collide; add capacity as a second VM with the same label.
2. **Servers get read-only credentials** (`ops/servertaken/0011-github-toegang.sh`, run once on the Proxmox host and
   apps01): a fine-grained token (this repository, Contents read-only) wired in through a netrc that only matches
   GitHub hosts and a git credential helper, and a classic token with only `read:packages` for `docker login ghcr.io`.
   No existing script changes. Rotate with `--vervangen`.
3. **Images become private** (package settings, linked to the repository). Cosign verification keeps working: the
   signature identity is the workflow on master, and cosign reads the docker login.
4. **Code scanning that needs GitHub Advanced Security is switched off for private** (CodeQL, SARIF upload of Semgrep and
   Trivy, via `github.event.repository.private`). Semgrep and Trivy still run and still fail the check; only the
   Security tab upload goes. Gitleaks, Claude reviews, ruleset checks are unchanged.
5. **Package retention**: `ghcr-opruimen.yml` (weekly) keeps the newest 10 versions per image plus latest/master/stable
   and the signatures of kept images (`.github/scripts/ghcr-opruimen.sh`, tested).

## Order of work (owner)
1. Merge the PR with the task scripts and workflows (workflow files: owner merges).
2. Proxmox host: enable the cluster firewall (Datacenter > Firewall > Options), then `0012` (with a registration token and `CIVM_DNS`), wait for *Idle*, then `0012 --opruimen`.
3. Set `RUNS_ON`; a PR runs green on the runner.
4. `0011` on the Proxmox host and on apps01; `0011 --status` is OK on both.
5. Pro plan, set the image packages to private, then Settings > Danger zone > private. Check the ruleset, secrets and
   the Claude review secret survived; run the server update once (`0002 --controleren`).
6. Rollback: repository public again, unset `RUNS_ON`.

## While the repository is public (Melding: TAK-0336)
- Keep `RUNS_ON` empty and no self-hosted runner registered (Settings > Actions > Runners). The workflows send a pull
  request from a fork to a hosted runner even when `RUNS_ON` is set, but a fork can change the workflow file in its own
  pull request, so that rule only prevents accidents. What really protects: no registered runner, or Settings > Actions >
  General > *Require approval for all external contributors*.

## Consequences
- The `ci` user on the runner VM has passwordless sudo and is in the docker group (Playwright `--with-deps` and setup-php need root). The docker group is root on the VM anyway, so removing sudo would add no real isolation. The VM is the boundary: it holds no secrets (jobs with secrets or signing run on hosted runners), has no route to the LAN (firewall written by `0012`) and can be rebuilt in minutes. Do not put a secret or a credential on it.
- Jobs with secrets (`release`, `images` publish, `rooktests`, `ghcr-opruimen`, Claude reviews) stay on `ubuntu-latest`; the VM holds no secrets. The one-hour registration token is removed from the VM after setup (setup script and cloud-init's user-data copies); it exists until then and expires after an hour; it also stays readable on the cloud-init seed drive until it expires. The firewall rules are IPv4 only and SSH into the VM is closed (use `qm terminal`).
- A non-ephemeral runner can carry state between jobs of different branches. Only the owner and Claude push branches (private repo); the hook and hosted publish jobs limit the damage. Revisit ephemeral runners (needs a token-minting service) before adding other contributors. Check `0012 --status` shows the firewall rules before setting `RUNS_ON`.
- The old public raw URLs in docs stop working for anyone but our servers.
- CI is serial per runner VM, so a PR takes longer than on parallel hosted runners until a second VM exists.
- A full image pull needs the docker login on every machine that pulls (apps01 for `0002`, `update.sh`).
