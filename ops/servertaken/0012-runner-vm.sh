#!/usr/bin/env bash
# Server task 0012 - CI runner VM on the Proxmox host (ADR 0159).
# Doel:      once the repository is private, GitHub-hosted runners count against a small free quota. This task makes a
#            separate VM that runs the GitHub Actions jobs (self-hosted runner, label "aquatech"). It is a VM of its own,
#            never apps01: CI runs arbitrary code with access to the Docker socket and must not share a machine with
#            production. Ubuntu 24.04 cloud image, cloud-init installs Docker, QEMU (arm64 builds) and the runner.
# Gebruik:   sudo RUNNER_TOKEN=<registration token> bash 0012-runner-vm.sh [--aanmaken|--opruimen|--status]
#              --wizard    interactive, everything in one go: asks VMID/storage/DNS and the token (hidden), turns on the
#                          snippets content type (and, after a yes, the cluster firewall), creates the VM, waits until the
#                          runner service is active, then runs --opruimen and --status. Needs a terminal.
#              --aanmaken  (default) create + start the VM; the runner registers itself on first boot
#              --bijwerken update an EXISTING VM in place (no recreate; refuses while a job runs): adds missing IPv6 firewall rules, rewrites both hooks and the weekly prune cron through the guest agent and first does a full clean-up (docker prune incl. volumes, tool and package caches). Only needs CIVM_VMID.
#              --disk-vergroten  grow the disk of an EXISTING VM by CIVM_DISK_GROW_GB (default 40) GiB: checks the free space of the storage first, runs qm resize and then growpart + resize2fs inside the VM. Refuses while a job runs.
#              --opruimen  after the first boot: remove the cloud-init snippet from the host (it holds the one-hour token; the setup script on the VM deletes itself)
#              --status    read-only: VM state and whether the runner service answers (needs the guest agent)
#            RUNNER_TOKEN: GitHub > repository > Settings > Actions > Runners > New self-hosted runner (valid one hour;
#            only needed for --aanmaken). Settings come from /etc/aquatech/runner-vm.env (or the environment):
#              CIVM_VMID (required, free id)      CIVM_STORAGE (required, e.g. local-lvm)   CIVM_BRIDGE (default vmbr0)
#              CIVM_NAME (default aquatech-runner) CIVM_CORES (2)  CIVM_MEMORY_MB (4096)  CIVM_DISK_GB (40)  CIVM_ALLOW_LOW_RAM (1 = skip the free-RAM check)
#              CIVM_VLAN (optional tag)  CIVM_SSH_KEY_FILE (optional public key for the `ci` user; SSH is closed by the firewall, use `qm terminal`)
#              CIVM_DNS (REQUIRED: IPv4 LAN DNS servers to allow, comma separated)  CIVM_FW_DIR (default /etc/pve/firewall)
#              CIVM_SNIPPET_STORAGE (default local; must have content type "snippets")  CIVM_LABELS (default aquatech)
#              REPO (default danieldh00/Aquatech)
#            Run it from your own checkout of a fixed commit, on the Proxmox host (this one task is the exception to
#            "never run on the hypervisor": there is no other way to create a VM). Nothing else on the host is changed.
# Vereist:   root on a Proxmox host (qm, pvesm), internet access for the host, a free VM id.
# Duur:      ~3 min for the host, ~5 min until the runner shows as Idle in GitHub.
# Idempotent: refuses when the VM id already exists (it never touches an existing VM).
# Terugdraaien: `qm stop <id> && qm destroy <id> --purge`, then remove the runner in GitHub (Settings > Actions > Runners)
#            and unset the repository variable RUNS_ON (the workflows then use GitHub-hosted runners again).
# Network:   the task writes a Proxmox VM firewall (<fwdir>/<vmid>.fw): inbound DROP, outbound drops 10/8, 172.16/12,
#            192.168/16, 100.64/10, 169.254/16 and all IPv6 so CI code cannot reach apps01 or the Proxmox UI. DNS servers on the
#            LAN must be listed in CIVM_DNS (comma separated) or name resolution stops. The cluster firewall must be
#            enabled (Datacenter > Firewall > Options); without it the task refuses (CIVM_ALLOW_NO_FIREWALL=1 overrides,
#            only for a test). `--status` shows whether the rules are in place.
# Hygiene:   the runner is NOT ephemeral. Jobs that publish images or releases (secrets, signing) stay on GitHub-hosted
#            runners (ADR 0159). A job-completed hook wipes the Docker login and the workspace after every job.
set -euo pipefail

ENV_FILE="${CIVM_ENV_FILE:-/etc/aquatech/runner-vm.env}"
# shellcheck disable=SC1090
[ -f "$ENV_FILE" ] && . "$ENV_FILE"

log() { printf '[%s] %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }

MODE="${1:---aanmaken}"
[[ "$MODE" =~ ^(--wizard|--aanmaken|--opruimen|--status|--bijwerken|--disk-vergroten)$ ]] || die "gebruik --wizard, --aanmaken, --opruimen, --status, --bijwerken of --disk-vergroten"
[ "$(id -u)" = 0 ] || die "draai als root"
command -v qm >/dev/null 2>&1 || die "'qm' ontbreekt: dit draait op de Proxmox-host"
# Check the tools this task needs before any prompt (apt-get install -y <package> when one is missing).
if [ "$MODE" = "--wizard" ] || [ "$MODE" = "--aanmaken" ]; then
  for tool in curl awk sed grep tr sha256sum; do command -v "$tool" >/dev/null 2>&1 || die "'$tool' ontbreekt: installeer het met apt-get install -y $( [ "$tool" = sha256sum ] && echo coreutils || echo "$tool" )"; done
fi

if [ "$MODE" = "--wizard" ]; then
  ( exec </dev/tty ) 2>/dev/null || die "--wizard heeft een terminal nodig"
  ask() { local answer; read -r -p "$1" answer </dev/tty; printf '%s' "${answer:-$2}"; }
  command -v pvesm >/dev/null 2>&1 && command -v pvesh >/dev/null 2>&1 || die "'pvesm'/'pvesh' ontbreken"
  log "Runner-VM wizard (ADR 0159). Opslag voor VM-schijven:"
  pvesm status --content images || true
  default_id="$(pvesh get /cluster/nextid 2>/dev/null | tr -d '"')"
  for _ in 1 2 3; do
    CIVM_VMID="$(ask "VM-id (nummer) [$default_id]: " "$default_id")"
    [[ "$CIVM_VMID" =~ ^[0-9]{3,9}$ ]] && ! qm status "$CIVM_VMID" >/dev/null 2>&1 && break
    echo "Geen geldig of vrij VM-id." >&2; CIVM_VMID=""
  done
  [ -n "$CIVM_VMID" ] || die "geen geldig VM-id"
  echo "De schijf van de VM is vast ${CIVM_DISK_GB:-40} GB; je kiest hieronder alleen de NAAM van de opslag." >&2
  for _ in 1 2 3; do
    CIVM_STORAGE="$(ask "Opslagnaam, zoals in de lijst hierboven [${CIVM_STORAGE:-local-lvm}]: " "${CIVM_STORAGE:-local-lvm}")"
    [[ "$CIVM_STORAGE" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] && pvesm status --storage "$CIVM_STORAGE" >/dev/null 2>&1 && break
    echo "Opslag '$CIVM_STORAGE' bestaat niet; kies een naam uit de lijst." >&2; CIVM_STORAGE=""
  done
  [ -n "$CIVM_STORAGE" ] || die "geen geldige opslagnaam"
  # Propose a LAN resolver; skip loopback, Tailscale (100.64/10) and link-local ones: they do not work inside the VM.
  default_dns="$(awk '/^nameserver [0-9.]+$/ && $2 !~ /^(127\.|100\.(6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7])\.|169\.254\.)/ {printf "%s%s", sep, $2; sep=","}' /etc/resolv.conf)"
  default_dns="${default_dns:-1.1.1.1}"
  for _ in 1 2 3; do
    CIVM_DNS="$(ask "DNS-server(s) voor de VM, komma-gescheiden [${CIVM_DNS:-$default_dns}]: " "${CIVM_DNS:-$default_dns}")"
    [[ "$CIVM_DNS" =~ ^[0-9.]+(,[0-9.]+)*$ ]] && break
    echo "Geef IPv4-adressen, bijvoorbeeld 192.168.1.1 of 1.1.1.1." >&2; CIVM_DNS=""
  done
  [ -n "$CIVM_DNS" ] || die "geen geldige DNS-server"
  printf 'Registratietoken (GitHub > Settings > Actions > Runners > New self-hosted runner; invoer verborgen): '
  read -rs RUNNER_TOKEN </dev/tty; printf '\n'
  RUNNER_TOKEN="$(printf '%s' "$RUNNER_TOKEN" | tr -d '[:space:]')"
  # Validate everything before the first change to the host.
  [[ "$CIVM_VMID" =~ ^[0-9]{3,9}$ ]] || die "VM-id ongeldig"
  qm status "$CIVM_VMID" >/dev/null 2>&1 && die "VM $CIVM_VMID bestaat al"
  [[ "$CIVM_STORAGE" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] && pvesm status --storage "$CIVM_STORAGE" >/dev/null 2>&1 || die "opslag ongeldig of onbekend"
  [[ "$CIVM_DNS" =~ ^[0-9.]+(,[0-9.]+)*$ ]] || die "DNS ongeldig: geef IPv4-adressen, komma-gescheiden"
  [[ "$RUNNER_TOKEN" =~ ^[A-Za-z0-9_=-]{20,200}$ ]] || die "registratietoken ongeldig (${#RUNNER_TOKEN} tekens ontvangen; verwacht het lange token uit 'New self-hosted runner', zonder spaties)"
  export CIVM_VMID CIVM_STORAGE CIVM_DNS RUNNER_TOKEN
  # Snippets must be allowed on the snippet storage (the cloud-init file lives there).
  snip="${CIVM_SNIPPET_STORAGE:-local}"
  content="$(pvesh get "/storage/$snip" --output-format json 2>/dev/null | grep -o '"content" *: *"[^"]*"' | head -n1 | sed 's/.*: *"//; s/"$//')"
  if [[ ",$content," != *,snippets,* ]]; then
    log "inhoudstype 'snippets' aanzetten op opslag $snip"
    pvesm set "$snip" --content "${content:+$content,}snippets"
  fi
  if ! grep -q '^enable: 1' "${CIVM_FW_DIR:-/etc/pve/firewall}/cluster.fw" 2>/dev/null; then
    if grep -q '^policy_in: DROP' "${CIVM_FW_DIR:-/etc/pve/firewall}/cluster.fw" 2>/dev/null; then
      die "cluster.fw heeft policy_in: DROP; aanzetten kan apps01 en de Proxmox-UI afsluiten. Zet de firewall zelf aan na controle van de regels (Datacenter > Firewall) en start opnieuw"
    fi
    echo "De cluster-firewall staat uit; de VM-regels werken pas als hij aan staat. Standaard blijven Proxmox-web (8006) en SSH vanaf het lokale netwerk open."
    [ "$(ask "Cluster-firewall nu aanzetten? [j/N]: " n)" = j ] || die "zet de cluster-firewall aan (Datacenter > Firewall > Options) en start opnieuw"
    pvesh set /cluster/firewall/options --enable 1
  fi
  # Fall through to the normal --aanmaken flow below, in this same shell: the script cannot be re-read when it was
  # started as `bash <(curl ...)`, so it must never call itself ($0 is then a pipe). The follow-up steps run at the end.
  WIZARD=1
  MODE="--aanmaken"
fi

VMID="${CIVM_VMID:-}"
[[ "$VMID" =~ ^[0-9]{3,9}$ ]] || die "CIVM_VMID ontbreekt of is ongeldig"
STORAGE="${CIVM_STORAGE:-}"
# Storage and DNS only matter when a VM is created.
CREATING=0; [[ "$MODE" =~ ^(--wizard|--aanmaken)$ ]] && CREATING=1
[ "$CREATING" = 1 ] && { [[ "$STORAGE" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] || die "CIVM_STORAGE ontbreekt of is ongeldig"; }
BRIDGE="${CIVM_BRIDGE:-vmbr0}"
NAME="${CIVM_NAME:-aquatech-runner}"
CORES="${CIVM_CORES:-2}"
MEMORY_MB="${CIVM_MEMORY_MB:-4096}"
DISK_GB="${CIVM_DISK_GB:-40}"
SNIPPET_STORAGE="${CIVM_SNIPPET_STORAGE:-local}"
LABELS="${CIVM_LABELS:-aquatech}"
REPO="${REPO:-danieldh00/Aquatech}"
IMAGE_BASE="${CIVM_IMAGE_BASE:-https://cloud-images.ubuntu.com/noble/current}"
IMAGE_FILE="noble-server-cloudimg-amd64.img"
FW_DIR="${CIVM_FW_DIR:-/etc/pve/firewall}"
DNS="${CIVM_DNS:-}"
[ "$CREATING" = 1 ] && { [[ "$DNS" =~ ^[0-9.]+(,[0-9.]+)*$ ]] || die "CIVM_DNS is verplicht (IPv4-adressen, komma-gescheiden)"; }
SNIPPET_NAME="aquatech-runner-$VMID.yaml"
SNIPPET_DIR="${CIVM_SNIPPET_DIR:-/var/lib/vz/snippets}"
[[ "$NAME" =~ ^[A-Za-z0-9][A-Za-z0-9-]*$ ]] || die "CIVM_NAME ongeldig"
[[ "$LABELS" =~ ^[A-Za-z0-9,_.-]+$ ]] || die "CIVM_LABELS ongeldig"
[[ "$REPO" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || die "REPO ongeldig"
for value in "$CORES" "$MEMORY_MB" "$DISK_GB"; do [[ "$value" =~ ^[0-9]+$ ]] || die "CORES, MEMORY_MB en DISK_GB moeten getallen zijn"; done

# Hook and cron text live here once; the cloud-init script (new VM) and --bijwerken (existing VM) both write them from base64.
HOOK_B64="$(base64 -w0 <<'HOOK'
#!/usr/bin/env bash
# Runs after every job: forget registry logins and leftover files so the next job (another branch) starts clean.
# The workspace is removed with sudo: containers (docker, compose) leave root-owned files in it that user ci cannot delete,
# and a half-removed workspace makes the next checkout fail with "Permission denied".
rm -rf /home/ci/.docker /home/ci/.npmrc /home/ci/.config/gh
docker ps -aq | xargs -r docker rm -f >/dev/null 2>&1 || true
# CI smoke tests create a fixed-name network; a leftover one would fail the next job.
docker network prune -f >/dev/null 2>&1 || true
sudo -n find /home/ci/runner/_work -mindepth 1 -maxdepth 1 ! -name _tool ! -name _actions ! -name _temp -exec rm -rf {} + 2>/dev/null || true
docker volume prune -af >/dev/null 2>&1 || true
# Disk guard (the VM disk is thin-provisioned on the host): from 60% used drop all unused images and the whole build
# cache; from 80% also the tool, npm and composer caches (they are downloaded again by the next job).
used="$(df --output=pcent / | tail -n1 | tr -dc 0-9)"
if [ "${used:-0}" -ge 60 ]; then docker image prune -af >/dev/null 2>&1 || true; docker builder prune -af >/dev/null 2>&1 || true; fi
if [ "${used:-0}" -ge 80 ]; then rm -rf /home/ci/.npm /home/ci/.cache /home/ci/.composer /home/ci/runner/_work/_tool 2>/dev/null || true; fi
HOOK
)"
# Runs before every job (the runner has already created the workspace by then, so nothing is deleted here): give the
# workspace back to user ci, in case containers of an earlier job left root-owned files that make the checkout fail.
START_B64="$(base64 -w0 <<'START'
#!/usr/bin/env bash
sudo -n find /home/ci/runner/_work -mindepth 1 -maxdepth 1 ! -name _tool ! -name _actions ! -name _temp -exec chown -R ci:ci {} + 2>/dev/null || true
START
)"
# Weekly clean-up of images and build cache so the disk never fills up.
CRON_B64="$(printf '%s\n' '0 4 * * 0 root docker system prune -af --filter until=168h >/dev/null 2>&1; docker builder prune -af --filter until=168h >/dev/null 2>&1' | base64 -w0)"

vm_exists() { qm status "$VMID" >/dev/null 2>&1; }

# The runner needs no IPv6: GitHub, Docker and the package mirrors answer on IPv4. All unicast IPv6 is refused (global,
# link-local and unique local), so the LAN's own public prefix, which the provider can change, needs no setting. REJECT
# instead of DROP: a program that tries IPv6 first then goes on with IPv4 at once instead of waiting for a time-out.
ipv6_rules() { for net in 2000::/3 fe80::/10 fc00::/7; do printf 'OUT REJECT -dest %s\n' "$net"; done; }
# The IPv6 rules that are missing in the firewall file of the VM.
missing_ipv6_rules() { ipv6_rules | grep -vxFf "$FW_DIR/$VMID.fw" 2>/dev/null || true; }

# Shows the VM state, thin pool usage, firewall rules and the runner service.
do_status() {
  vm_exists || die "VM $VMID bestaat niet"
  qm status "$VMID"
  # LVM thin pools overcommit: warn when a pool is above 80% (a full pool freezes every VM on it).
  if command -v lvs >/dev/null 2>&1; then
    lvs --noheadings -o lv_name,lv_attr,data_percent 2>/dev/null | awk '$2 ~ /^t/ && $3+0 >= 80 {printf "WAARSCHUWING: thin pool %s is %s%% vol: ruim ruimte op of vergroot de pool\n", $1, $3}' >&2 || true
    lvs --noheadings -o lv_name,lv_attr,data_percent 2>/dev/null | awk '$2 ~ /^t/ {printf "thin pool %s: %s%% gebruikt\n", $1, $3}' || true
  fi
  if grep -q '^policy_in: DROP' "$FW_DIR/$VMID.fw" 2>/dev/null && grep -q 'dest 192.168.0.0/16' "$FW_DIR/$VMID.fw"; then log "firewall: regels aanwezig"; else log "WAARSCHUWING: firewall-regels ontbreken in $FW_DIR/$VMID.fw; zet RUNS_ON niet"; fi
  if [ ! -f "$FW_DIR/$VMID.fw" ] || [ -n "$(missing_ipv6_rules)" ]; then log "WAARSCHUWING: IPv6 is niet geblokkeerd: CI-code kan het thuisnetwerk bereiken; draai --bijwerken"; else log "firewall: IPv6 geblokkeerd"; fi
  grep -q '^enable: 1' "$FW_DIR/cluster.fw" 2>/dev/null || log "WAARSCHUWING: cluster-firewall staat niet aan"
  qm guest exec "$VMID" -- systemctl is-active 'actions.runner.*' 2>/dev/null || log "runner-service niet te lezen (guest agent nog niet klaar?)"
}

# Removes the cloud-init snippet (it holds the registration token) from the host.
do_opruimen() {
  vm_exists || die "VM $VMID bestaat niet"
  qm set "$VMID" --delete cicustom >/dev/null
  rm -f "$SNIPPET_DIR/$SNIPPET_NAME"
  log "cloud-init snippet met het registratietoken verwijderd"
}

case "$MODE" in
  --status)
    do_status
    exit 0 ;;
  --bijwerken)
    vm_exists || die "VM $VMID bestaat niet"
    # The IPv6 rules of a VM made before they existed; first, because they do not depend on a running job.
    if [ -f "$FW_DIR/$VMID.fw" ] && [ -n "$(missing_ipv6_rules)" ]; then
      # The appended lines belong to [RULES], the last section this task writes.
      added="$(missing_ipv6_rules)"
      printf '%s\n' "$added" >>"$FW_DIR/$VMID.fw"
      log "firewall: IPv6 geblokkeerd"
    fi
    log "hook en opruim-cron bijwerken in VM $VMID (guest agent)"
    update_out="$(qm guest exec "$VMID" -- bash -c "set -e; if pgrep -x Runner.Worker >/dev/null; then echo 'job actief, probeer later opnieuw'; exit 3; fi; { docker system prune -af --volumes >/dev/null 2>&1 || true; rm -rf /home/ci/.npm /home/ci/.cache /home/ci/.composer /home/ci/runner/_work/_tool; } && install -d /home/ci/hooks && echo '$HOOK_B64' | base64 -d >/home/ci/hooks/job-completed.sh && chmod 0755 /home/ci/hooks/job-completed.sh && echo '$CRON_B64' | base64 -d >/etc/cron.d/aquatech-docker-prune && (grep -q ACTIONS_RUNNER_HOOK_JOB_COMPLETED /home/ci/runner/.env || echo ACTIONS_RUNNER_HOOK_JOB_COMPLETED=/home/ci/hooks/job-completed.sh >>/home/ci/runner/.env) && echo '$START_B64' | base64 -d >/home/ci/hooks/job-started.sh && chmod 0755 /home/ci/hooks/job-started.sh && sed -i '/^ACTIONS_RUNNER_HOOK_JOB_STARTED=/d' /home/ci/runner/.env && echo ACTIONS_RUNNER_HOOK_JOB_STARTED=/home/ci/hooks/job-started.sh >>/home/ci/runner/.env && { chown -R ci:ci /home/ci/runner/_work 2>/dev/null || true; } && rm -rf /home/ci/runner/_work/Aquatech && systemctl restart 'actions.runner.*'" 2>&1)" || die "guest exec mislukt: $update_out"
    case "$update_out" in *'"exitcode" : 0'*|*'"exitcode": 0'*) log "klaar: hook (voor en na elke job) actief, werkmap opgeruimd, runner herstart, cron bijgewerkt" ;; *) die "bijwerken mislukt: $update_out" ;; esac
    exit 0 ;;
  --disk-vergroten)
    vm_exists || die "VM $VMID bestaat niet"
    GROW_GB="${CIVM_DISK_GROW_GB:-40}"
    [[ "$GROW_GB" =~ ^[0-9]{1,3}$ ]] && [ "$GROW_GB" -ge 1 ] && [ "$GROW_GB" -le 200 ] || die "CIVM_DISK_GROW_GB moet 1-200 zijn"
    disk_line="$(qm config "$VMID" | grep '^scsi0:' || true)"
    [ -n "$disk_line" ] || die "scsi0 van VM $VMID niet gevonden"
    disk_storage="${disk_line#scsi0: }"; disk_storage="${disk_storage%%:*}"
    [[ "$disk_storage" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] || die "opslagnaam van scsi0 onleesbaar"
    free_kib="$(pvesm status --storage "$disk_storage" 2>/dev/null | awk 'NR==2{print $6}')"
    [[ "$free_kib" =~ ^[0-9]+$ ]] || die "vrije ruimte van opslag $disk_storage niet te lezen"
    # The host also runs production: keep 10 GiB free on the storage after growing (thin pools overcommit, a full pool freezes every VM).
    [ "$free_kib" -ge $(( (GROW_GB + 10) * 1024 * 1024 )) ] || die "opslag $disk_storage heeft $((free_kib / 1024 / 1024)) GiB vrij; nodig: $((GROW_GB + 10)) GiB (vergroting + 10 GiB marge). Kies een kleinere CIVM_DISK_GROW_GB of ruim eerst op"
    log "opslag $disk_storage: $((free_kib / 1024 / 1024)) GiB vrij; schijf van VM $VMID +${GROW_GB} GiB"
    guard_out="$(qm guest exec "$VMID" -- bash -c "if pgrep -x Runner.Worker >/dev/null; then echo 'job actief, probeer later opnieuw'; exit 3; fi" 2>&1)" || die "guest exec mislukt: $guard_out"
    case "$guard_out" in *'"exitcode" : 0'*|*'"exitcode": 0'*) ;; *) die "er loopt een job; probeer later opnieuw: $guard_out" ;; esac
    qm resize "$VMID" scsi0 "+${GROW_GB}G" >/dev/null
    grow_out="$(qm guest exec "$VMID" -- bash -c "set -e; src=\$(findmnt -no SOURCE /); disk=\$(lsblk -no PKNAME \"\$src\"); part=\$(cat /sys/class/block/\$(basename \"\$src\")/partition); growpart /dev/\$disk \$part || true; resize2fs \"\$src\"; df -h /" 2>&1)" || die "schijf vergroten in de VM mislukt: $grow_out"
    case "$grow_out" in *'"exitcode" : 0'*|*'"exitcode": 0'*) log "klaar: schijf vergroot en bestandssysteem uitgebreid" ;; *) die "schijf vergroten in de VM mislukt: $grow_out" ;; esac
    exit 0 ;;
  --opruimen)
    do_opruimen
    exit 0 ;;
esac

# --aanmaken
vm_exists && die "VM $VMID bestaat al; er wordt niets aangepast"
# The host also runs production: refuse a VM that does not leave 1 GiB of headroom.
FREE_MB="${CIVM_FAKE_AVAILABLE_MB:-$(awk '/^MemAvailable:/{print int($2/1024)}' /proc/meminfo)}"
if [ "$MEMORY_MB" -gt $((FREE_MB - 1024)) ] && [ "${CIVM_ALLOW_LOW_RAM:-0}" != 1 ]; then
  die "host heeft ${FREE_MB} MiB beschikbaar; de VM wil ${MEMORY_MB} MiB en er moet 1 GiB over blijven. Maak eerst RAM vrij (bijv. HAOS verlagen) of kies CIVM_MEMORY_MB kleiner"
fi
RUNNER_TOKEN="$(printf '%s' "${RUNNER_TOKEN:-}" | tr -d '[:space:]')"
[[ "$RUNNER_TOKEN" =~ ^[A-Za-z0-9_=-]{20,200}$ ]] || die "RUNNER_TOKEN ontbreekt of is ongeldig (registratietoken uit GitHub, één uur geldig)"
command -v pvesm >/dev/null 2>&1 || die "'pvesm' ontbreekt"
pvesm status --storage "$STORAGE" >/dev/null 2>&1 || die "opslag $STORAGE bestaat niet"
[ -d "$SNIPPET_DIR" ] || die "$SNIPPET_DIR bestaat niet: zet op opslag $SNIPPET_STORAGE het inhoudstype 'Snippets' aan (Datacenter > Storage)"
if ! grep -q '^enable: 1' "$FW_DIR/cluster.fw" 2>/dev/null && [ "${CIVM_ALLOW_NO_FIREWALL:-0}" != 1 ]; then
  die "de cluster-firewall staat niet aan (Datacenter > Firewall > Options): zonder die zijn de VM-regels dode letter"
fi
SSH_KEY=""
if [ -n "${CIVM_SSH_KEY_FILE:-}" ]; then
  [ -f "$CIVM_SSH_KEY_FILE" ] || die "CIVM_SSH_KEY_FILE bestaat niet"
  SSH_KEY="$(head -n1 "$CIVM_SSH_KEY_FILE")"
  [[ "$SSH_KEY" =~ ^ssh-[a-z0-9-]+\ [A-Za-z0-9+/=]+(\ [^\"]*)?$ ]] || die "dat is geen openbare SSH-sleutel"
fi

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
log "image ophalen en controleren"
curl -fsSL -m 600 "$IMAGE_BASE/$IMAGE_FILE" -o "$WORK/$IMAGE_FILE" || die "image ophalen mislukt"
curl -fsSL -m 60 "$IMAGE_BASE/SHA256SUMS" -o "$WORK/SHA256SUMS" || die "SHA256SUMS ophalen mislukt"
( cd "$WORK" && grep " \*$IMAGE_FILE\$" SHA256SUMS | sha256sum -c - >/dev/null ) || die "controlesom van het image klopt niet"

log "cloud-init schrijven"
( umask 077
  cat >"$SNIPPET_DIR/$SNIPPET_NAME" <<YAML
#cloud-config
hostname: $NAME
users:
  - name: ci
    shell: /bin/bash
    sudo: ALL=(ALL) NOPASSWD:ALL
    lock_passwd: true
$( [ -n "$SSH_KEY" ] && printf '    ssh_authorized_keys:\n      - %s\n' "$SSH_KEY" )
package_update: true
packages: [ca-certificates, curl, git, jq, unzip, qemu-user-static, binfmt-support, qemu-guest-agent, cron]
write_files:
  - path: /usr/local/sbin/aquatech-runner-setup
    permissions: '0700'
    content: |
      #!/usr/bin/env bash
      set -euo pipefail
      install -m 0755 -d /etc/apt/keyrings
      curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
      echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu noble stable" >/etc/apt/sources.list.d/docker.list
      apt-get update -y
      apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
      usermod -aG docker ci
      systemctl enable --now qemu-guest-agent docker
      version="\$(curl -fsSL https://api.github.com/repos/actions/runner/releases/latest | jq -r .tag_name | sed 's/^v//')"
      [[ "\$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+\$ ]]
      # Swap file: the VM is small and arm64 image builds (QEMU) peak in memory.
      if [ ! -e /swapfile ]; then fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile && echo '/swapfile none swap sw 0 0' >>/etc/fstab; fi
      install -d -o ci -g ci /home/ci/runner
      cd /home/ci/runner
      sudo -u ci curl -fsSL "https://github.com/actions/runner/releases/download/v\$version/actions-runner-linux-x64-\$version.tar.gz" -o runner.tgz
      sudo -u ci tar xzf runner.tgz && rm runner.tgz
      ./bin/installdependencies.sh
      sudo -u ci ./config.sh --unattended --replace --url "https://github.com/$REPO" --token "$RUNNER_TOKEN" --name "$NAME" --labels "$LABELS" --work _work
      # The one-hour token is only needed above; remove this script and cloud-init's copies of the user data.
      rm -f /usr/local/sbin/aquatech-runner-setup
      find /var/lib/cloud -type f \( -name 'user-data*' -o -name 'cloud-config*' -o -path '*/scripts/*' \) -delete
      install -d -o ci -g ci /home/ci/hooks
      echo '$HOOK_B64' | base64 -d >/home/ci/hooks/job-completed.sh
      chmod 0755 /home/ci/hooks/job-completed.sh
      echo "ACTIONS_RUNNER_HOOK_JOB_COMPLETED=/home/ci/hooks/job-completed.sh" >>/home/ci/runner/.env
      echo '$START_B64' | base64 -d >/home/ci/hooks/job-started.sh
      chmod 0755 /home/ci/hooks/job-started.sh
      echo "ACTIONS_RUNNER_HOOK_JOB_STARTED=/home/ci/hooks/job-started.sh" >>/home/ci/runner/.env
      ./svc.sh install ci
      ./svc.sh start
      # Weekly clean-up of images and build cache so the disk never fills up.
      echo '$CRON_B64' | base64 -d >/etc/cron.d/aquatech-docker-prune
runcmd:
  - [ bash, -c, "/usr/local/sbin/aquatech-runner-setup >>/var/log/aquatech-runner-setup.log 2>&1" ]
YAML
)

log "firewall voor VM $VMID schrijven"
{
  printf '[OPTIONS]\nenable: 1\npolicy_in: DROP\npolicy_out: ACCEPT\n\n[RULES]\n'
  for server in ${DNS//,/ }; do
    printf 'OUT ACCEPT -dest %s -p udp -dport 53\nOUT ACCEPT -dest %s -p tcp -dport 53\n' "$server" "$server"
  done
  for net in 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16 100.64.0.0/10 169.254.0.0/16; do printf 'OUT DROP -dest %s\n' "$net"; done
  ipv6_rules
} >"$FW_DIR/$VMID.fw"

log "VM $VMID aanmaken"
qm create "$VMID" --name "$NAME" --cores "$CORES" --memory "$MEMORY_MB" --ostype l26 --agent enabled=1 \
  --net0 "virtio,bridge=$BRIDGE,firewall=1${CIVM_VLAN:+,tag=$CIVM_VLAN}" --scsihw virtio-scsi-pci --serial0 socket --vga serial0
qm importdisk "$VMID" "$WORK/$IMAGE_FILE" "$STORAGE" >/dev/null
# The volume name differs per storage type (block storage vs directory): ask the VM where the import ended up.
VOLUME="$(qm config "$VMID" | sed -n 's/^unused0: //p' | head -n1)"
[ -n "$VOLUME" ] || { qm destroy "$VMID" --purge >/dev/null 2>&1 || true; die "geïmporteerde schijf niet gevonden; de half gemaakte VM $VMID is verwijderd"; }
qm set "$VMID" --scsi0 "$VOLUME" --boot order=scsi0 --ide2 "$STORAGE:cloudinit" \
  --ipconfig0 ip=dhcp --cicustom "user=$SNIPPET_STORAGE:snippets/$SNIPPET_NAME" --onboot 1 >/dev/null
qm resize "$VMID" scsi0 "${DISK_GB}G" >/dev/null
qm start "$VMID"
log "VM $VMID gestart. Over ~5 minuten staat de runner op Idle in GitHub (Settings > Actions > Runners)."
if [ "${WIZARD:-0}" = 1 ]; then
  log "wachten tot de runner-service actief is (max 20 min)"
  for _ in $(seq 1 120); do
    if qm guest exec "$VMID" -- systemctl is-active 'actions.runner.*' 2>/dev/null | grep -q '"out-data" *: *"active'; then ready=1; break; fi
    sleep 10
  done
  [ "${ready:-0}" = 1 ] || die "runner niet actief na 20 min: kijk met 'qm terminal $VMID' in /var/log/aquatech-runner-setup.log; het token blijft in het snippet tot --opruimen"
  do_opruimen
  do_status
  log "klaar. Controleer in GitHub (Settings > Actions > Runners) dat 'aquatech' Idle is; zet daarna RUNS_ON."
else
  log "Daarna: sudo bash $0 --opruimen   (haalt het snippet met het registratietoken van de host weg)"
fi
