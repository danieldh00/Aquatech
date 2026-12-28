#!/usr/bin/env bash
# Tests server task 0012 (runner VM) with fake `qm`, `pvesm`, `curl` and `id` on PATH.
# Run: bash ops/servertaken/tests/0012.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0012-runner-vm.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin" "$WORK/state" "$WORK/snippets" "$WORK/fw"
printf '[OPTIONS]\nenable: 1\n' >"$WORK/fw/cluster.fw"
export FAKE_STATE="$WORK/state" CIVM_ENV_FILE="$WORK/none.env" CIVM_SNIPPET_DIR="$WORK/snippets"
export CIVM_FAKE_AVAILABLE_MB=100000 CIVM_FW_DIR="$WORK/fw" CIVM_DNS=192.168.1.1 CIVM_VMID=9100 CIVM_STORAGE=local-lvm RUNNER_TOKEN=ABCDEFGHIJKLMNOPQRSTUVWXYZ012
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
cat >"$WORK/bin/qm" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/qm"
[ "$1" = status ] && { [ -e "$FAKE_STATE/exists" ]; exit; }
[ "$1" = create ] && [ -n "${FAKE_CREATE_EXISTS:-}" ] && touch "$FAKE_STATE/exists"
[ "$1" = guest ] && [ -n "${FAKE_JOB_ACTIVE:-}" ] && { case "$*" in *Runner.Worker*) echo '{"exitcode" : 3}'; exit 0 ;; esac; }
[ "$1" = guest ] && { case "$*" in *is-active*) echo '"out-data" : "active\n"' ;; *) echo '{"exitcode" : 0}' ;; esac; exit 0; }
[ "$1" = config ] && { echo "unused0: dir:9100/vm-9100-disk-0.raw"; echo "scsi0: local-lvm:vm-9100-disk-0,size=40G"; exit 0; }
exit 0
SH
cat >"$WORK/bin/pvesm" <<'SH'
#!/usr/bin/env bash
if [ "$1" = status ] && [ "${2:-}" = --storage ]; then
  echo "Name Type Status Total Used Available %"
  echo "$3 lvmthin active 209715200 104857600 ${FAKE_FREE_KIB:-104857600} 50.00%"
fi
exit 0
SH
cat >"$WORK/bin/pvesh" <<'SH'
#!/usr/bin/env bash
case "$*" in *nextid*) echo 9100 ;; *) echo '{"content": "images,snippets"}' ;; esac
SH
cat >"$WORK/bin/curl" <<'SH'
#!/usr/bin/env bash
out=""; while [ $# -gt 0 ]; do [ "$1" = -o ] && out="$2"; shift; done
case "$out" in
  *SHA256SUMS) echo "$(sha256sum "$(dirname "$out")/noble-server-cloudimg-amd64.img" | cut -d' ' -f1) *noble-server-cloudimg-amd64.img" >"$out"
               [ ! -e "$FAKE_STATE/badsum" ] || echo "0000 *noble-server-cloudimg-amd64.img" >"$out" ;;
  *) echo image >"$out" ;;
esac
SH
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"
fail() { echo "FAIL: $*" >&2; exit 1; }

bash "$TASK" >/dev/null
grep -q '^create 9100 --name aquatech-runner' "$FAKE_STATE/qm" || fail "qm create"
grep -q -- '--scsi0 dir:9100/vm-9100-disk-0.raw' "$FAKE_STATE/qm" || fail "volume from qm config"
grep -q 'cicustom user=local:snippets/aquatech-runner-9100.yaml' "$FAKE_STATE/qm" || fail "cicustom"
grep -q -- '--token "ABCDEFGHIJKLMNOPQRSTUVWXYZ012"' "$WORK/snippets/aquatech-runner-9100.yaml" || fail "token in snippet"
[ "$(stat -c %a "$WORK/snippets/aquatech-runner-9100.yaml")" = 600 ] || fail "snippet not 0600"
grep -qF 'version="$(curl' "$WORK/snippets/aquatech-runner-9100.yaml" || fail "version lookup"
hook_text="$(grep -o "echo '[A-Za-z0-9+/=]*' | base64 -d >/home/ci/hooks/job-completed.sh" "$WORK/snippets/aquatech-runner-9100.yaml" | sed "s/^echo '//; s/' | base64.*//" | base64 -d)"
case "$hook_text" in *'-ge 60'*'-ge 80'*) ;; *) fail "hook cleans from 60% (images) and 80% (caches)" ;; esac
case "$hook_text" in *'df --output=pcent'*) ;; *) fail "disk guard in hook" ;; esac
case "$hook_text" in *'sudo -n find /home/ci/runner/_work'*) ;; *) fail "workspace must be removed with sudo (root-owned container files)" ;; esac
grep -qF 'ACTIONS_RUNNER_HOOK_JOB_STARTED=/home/ci/hooks/job-started.sh' "$WORK/snippets/aquatech-runner-9100.yaml" || fail "separate job-started hook"
start_text="$(grep -o "echo '[A-Za-z0-9+/=]*' | base64 -d >/home/ci/hooks/job-started.sh" "$WORK/snippets/aquatech-runner-9100.yaml" | sed "s/^echo '//; s/' | base64.*//" | base64 -d)"
case "$start_text" in *'chown -R ci:ci'*) ;; *) fail "job-started hook must chown the workspace" ;; esac
case "$start_text" in *'rm -rf'*) fail "job-started hook must not delete the workspace the runner just created" ;; esac
cron_text="$(grep -o "echo '[A-Za-z0-9+/=]*' | base64 -d >/etc/cron.d/aquatech-docker-prune" "$WORK/snippets/aquatech-runner-9100.yaml" | sed "s/^echo '//; s/' | base64.*//" | base64 -d)"
case "$cron_text" in *"docker builder prune -af --filter until=168h"*) ;; *) fail "weekly builder prune" ;; esac

grep -q '^policy_in: DROP' "$WORK/fw/9100.fw" || fail "fw policy"
grep -q 'OUT ACCEPT -dest 192.168.1.1 -p udp -dport 53' "$WORK/fw/9100.fw" || fail "fw dns"
grep -q 'OUT DROP -dest 192.168.0.0/16' "$WORK/fw/9100.fw" || fail "fw lan drop"
for net in 2000::/3 fe80::/10 fc00::/7; do grep -qx "OUT REJECT -dest $net" "$WORK/fw/9100.fw" || fail "fw IPv6 $net"; done
[ "$(grep -n 'ACCEPT -dest 192.168.1.1' "$WORK/fw/9100.fw" | head -1 | cut -d: -f1)" -lt "$(grep -n 'DROP -dest 192.168.0.0' "$WORK/fw/9100.fw" | cut -d: -f1)" ] || fail "dns rule must precede drop"
grep -qF 'ACTIONS_RUNNER_HOOK_JOB_COMPLETED' "$WORK/snippets/aquatech-runner-9100.yaml" || fail "job hook"
# refuses without cluster firewall
rm -f "$WORK/fw/9100.fw" "$WORK/snippets/aquatech-runner-9100.yaml"; mv "$WORK/fw/cluster.fw" "$WORK/fw/cluster.off"
bash "$TASK" >/dev/null 2>&1 && fail "must refuse without cluster firewall"
mv "$WORK/fw/cluster.off" "$WORK/fw/cluster.fw"
# cleanup removes snippet
bash "$TASK" >/dev/null
touch "$FAKE_STATE/exists"
bash "$TASK" --opruimen >/dev/null
[ ! -e "$WORK/snippets/aquatech-runner-9100.yaml" ] || fail "snippet kept"
# refuses when the host lacks free RAM
CIVM_FAKE_AVAILABLE_MB=3000 bash "$TASK" >/dev/null 2>&1 && fail "low RAM must be refused"
# refuses an existing VM
bash "$TASK" >/dev/null 2>&1 && fail "existing VM must be refused"
rm "$FAKE_STATE/exists"
# refuses a bad token and a bad checksum
RUNNER_TOKEN=" ABCDEFGHIJKLMNOPQRSTUVWXYZ012 " bash "$TASK" >/dev/null 2>&1 || fail "token with surrounding spaces must be accepted"
RUNNER_TOKEN=kort bash "$TASK" >/dev/null 2>&1 && fail "bad token"
CIVM_DNS= bash "$TASK" >/dev/null 2>&1 && fail "empty CIVM_DNS must be refused"
grep -q "find /var/lib/cloud" "$TASK" || fail "cloud-init copy not removed"
touch "$FAKE_STATE/badsum"
bash "$TASK" >/dev/null 2>&1 && fail "bad checksum"
wizard_out="$(setsid -w bash "$TASK" --wizard </dev/null 2>&1 || true)"
case "$wizard_out" in *"heeft een terminal nodig"*) ;; *) fail "wizard terminal message: $wizard_out" ;; esac
grep -q -- "--wizard" "$TASK" || fail "wizard missing"
# in-place update of an existing VM needs only the VM id and goes through the guest agent
touch "$FAKE_STATE/exists"
( unset CIVM_STORAGE CIVM_DNS; bash "$TASK" --bijwerken >/dev/null ) || fail "--bijwerken"
# a VM from before the IPv6 rules: --status warns, --bijwerken adds them once
sed -i '/::/d' "$WORK/fw/9100.fw"
( unset CIVM_STORAGE CIVM_DNS; bash "$TASK" --status 2>&1 ) | grep -c 'IPv6 is niet geblokkeerd' >/dev/null || fail "--status must warn about open IPv6"
( unset CIVM_STORAGE CIVM_DNS; bash "$TASK" --bijwerken >/dev/null; bash "$TASK" --bijwerken >/dev/null ) || fail "--bijwerken with an old firewall file"
[ "$(grep -c '^OUT REJECT -dest .*::/' "$WORK/fw/9100.fw")" = 3 ] || fail "--bijwerken must add the IPv6 rules exactly once"
( unset CIVM_STORAGE CIVM_DNS; bash "$TASK" --status 2>&1 ) | grep -c 'firewall: IPv6 geblokkeerd' >/dev/null || fail "--status must see the IPv6 rules"
grep -q '^guest exec 9100 -- bash -c' "$FAKE_STATE/qm" || fail "--bijwerken must use guest exec"
grep -q 'ACTIONS_RUNNER_HOOK_JOB_STARTED' "$FAKE_STATE/qm" || fail "--bijwerken must add the job-started hook"
grep -q "systemctl restart" "$FAKE_STATE/qm" || fail "--bijwerken must restart the runner so .env is re-read"
grep -q 'docker system prune -af --volumes' "$FAKE_STATE/qm" || fail "--bijwerken must clean up first"
# a running job blocks both in-place modes: no restart, no resize
rm -f "$FAKE_STATE/qm"
( unset CIVM_STORAGE CIVM_DNS; FAKE_JOB_ACTIVE=1 bash "$TASK" --bijwerken >/dev/null 2>&1 ) && fail "--bijwerken must refuse while a job runs"
rm -f "$FAKE_STATE/qm"
( unset CIVM_STORAGE CIVM_DNS; FAKE_JOB_ACTIVE=1 bash "$TASK" --disk-vergroten >/dev/null 2>&1 ) && fail "--disk-vergroten must refuse while a job runs"
grep -q '^resize' "$FAKE_STATE/qm" && fail "no qm resize while a job runs"
# disk grow: refuses without enough free space, otherwise resizes and grows the filesystem inside the VM
rm -f "$FAKE_STATE/qm"
( FAKE_FREE_KIB=20971520 bash "$TASK" --disk-vergroten >/dev/null 2>&1 ) && fail "--disk-vergroten must refuse with too little free space"
grep -q '^resize' "$FAKE_STATE/qm" 2>/dev/null && fail "no qm resize when space is short"
( unset CIVM_STORAGE CIVM_DNS; CIVM_DISK_GROW_GB=40 bash "$TASK" --disk-vergroten >/dev/null ) || fail "--disk-vergroten"
grep -q '^resize 9100 scsi0 +40G' "$FAKE_STATE/qm" || fail "qm resize +40G"
grep -q 'growpart' "$FAKE_STATE/qm" || fail "growpart in the guest"
grep -q 'resize2fs' "$FAKE_STATE/qm" || fail "resize2fs in the guest"
# full wizard on a pty, started as `bash <(cat task)` like `bash <(curl ...)`: the script must never call itself ($0 is a pipe)
rm -rf "$FAKE_STATE/exists" "$FAKE_STATE/badsum" "$FAKE_STATE/qm" "$WORK/snippets/"* "$WORK/fw/9100.fw"
FAKE_CREATE_EXISTS=1 WIZ_OUT="$WORK/wizard.out" WIZ_TASK="$TASK" python3 - <<'PY' || fail "wizard on a pty failed"
import os, pty, sys, time, select
task = os.environ["WIZ_TASK"]
answers = [(b"VM-id", b"9100\n"), (b"Opslagnaam", b"local-lvm\n"), (b"DNS-server", b"192.168.1.1\n"), (b"Registratietoken", b"ABCDEFGHIJKLMNOPQRSTUVWXYZ012\n")]
for key in ("CIVM_VMID", "CIVM_STORAGE", "CIVM_DNS", "RUNNER_TOKEN"):
    os.environ.pop(key, None)
pid, fd = pty.fork()
if pid == 0:
    os.execvp("bash", ["bash", "-c", 'bash <(cat "$1") --wizard', "x", task])
out = b""; pending = list(answers); end = time.time() + 120
while time.time() < end:
    ready, _, _ = select.select([fd], [], [], 1)
    if ready:
        try: chunk = os.read(fd, 4096)
        except OSError: break
        if not chunk: break
        out += chunk
        if pending and pending[0][0] in out.split(b"\n")[-1] + b"" or (pending and pending[0][0] in out[-200:]):
            os.write(fd, pending.pop(0)[1])
_, status = os.waitpid(pid, 0)
open(os.environ["WIZ_OUT"], "wb").write(out)
sys.exit(0 if os.waitstatus_to_exitcode(status) == 0 else 1)
PY
case "$(cat "$WORK/wizard.out")" in *"command not found"*) fail "wizard lost a function" ;; esac
grep -q "klaar. Controleer in GitHub" "$WORK/wizard.out" || { cat "$WORK/wizard.out" >&2; fail "wizard did not finish"; }
grep -q '^create 9100 ' "$FAKE_STATE/qm" || fail "wizard did not create the VM"
[ ! -e "$WORK/snippets/aquatech-runner-9100.yaml" ] || fail "wizard left the token snippet"
echo "0012: ok"
