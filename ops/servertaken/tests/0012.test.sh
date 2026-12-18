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
[ "$1" = guest ] && { echo '{"exitcode" : 0}'; exit 0; }
[ "$1" = config ] && { echo "unused0: dir:9100/vm-9100-disk-0.raw"; exit 0; }
exit 0
SH
printf '#!/usr/bin/env bash\nexit 0\n' >"$WORK/bin/pvesm"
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
case "$hook_text" in *'df --output=pcent'*) ;; *) fail "disk guard in hook" ;; esac
cron_text="$(grep -o "echo '[A-Za-z0-9+/=]*' | base64 -d >/etc/cron.d/aquatech-docker-prune" "$WORK/snippets/aquatech-runner-9100.yaml" | sed "s/^echo '//; s/' | base64.*//" | base64 -d)"
case "$cron_text" in *"docker builder prune -af --filter until=168h"*) ;; *) fail "weekly builder prune" ;; esac

grep -q '^policy_in: DROP' "$WORK/fw/9100.fw" || fail "fw policy"
grep -q 'OUT ACCEPT -dest 192.168.1.1 -p udp -dport 53' "$WORK/fw/9100.fw" || fail "fw dns"
grep -q 'OUT DROP -dest 192.168.0.0/16' "$WORK/fw/9100.fw" || fail "fw lan drop"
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
grep -q '^guest exec 9100 -- bash -c' "$FAKE_STATE/qm" || fail "--bijwerken must use guest exec"
echo "0012: ok"
