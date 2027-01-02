#!/usr/bin/python3 -I
"""Gate for server tasks on the Proxmox host (ADR 0197) and on the VPS (ADR 0199). Installed by installeren.sh as /usr/local/sbin/servertaken-poort.

The MCP server of Claude reaches this host only through an ssh key whose forced command is `sudo -n servertaken-poort verzoek`.
That reads ONE request (JSON) on stdin and answers with JSON. Everything that matters is checked HERE, not in the MCP server:
  - only projects in /etc/servertaken-poort/projecten.json (root only; nobody can change it through this gate);
  - only a commit that is the merge commit of a pull request merged into the branch of that project, whose Claude code review
    and Claude security review passed, and never an older commit than the last one that ran;
  - a task that is not in the project's list of undoable tasks needs the owner's yes, for exactly the tasks that are open.
The only thing it starts is /usr/local/sbin/aquatech-servertaken. On the Proxmox host that runs the tasks on apps01, and nothing of a
repository runs on the host itself. On the VPS it is another script with the same name, and the tasks run there. A project with a
`stack` in projecten.json is one of the VPS. Every request is logged in /var/log/servertaken-poort/log.jsonl.

By hand, as root on this host:
  servertaken-poort uit        close the gate: every request is refused
  servertaken-poort aan        open it again
  servertaken-poort logboek    the last 40 lines of the log
"""
import fcntl
import json
import os
import re
import secrets
import shutil
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

# Only for the tests. sudo and systemd do not pass it on (sudoers: env_reset).
TEST_ROOT = os.environ.get("POORT_TEST_ROOT", "")
CONFIG_DIR = f"{TEST_ROOT}/etc/servertaken-poort"
STATE_DIR = f"{TEST_ROOT}/var/lib/servertaken-poort/staat"
LOG_DIR = f"{TEST_ROOT}/var/log/servertaken-poort"
RUNS_DIR = f"{LOG_DIR}/runs"
STARTER = f"{TEST_ROOT}/usr/local/sbin/aquatech-servertaken"
API = os.environ["POORT_TEST_API"] if TEST_ROOT else "https://api.github.com"
RAW = os.environ["POORT_TEST_API"] + "/raw" if TEST_ROOT else "https://raw.githubusercontent.com"

GITHUB_ACTIONS_APP = 15368  # the checks must come from GitHub Actions, as in the branch rules of the repositories
MAX_REQUEST = 8192
MAX_OUTPUT = 40_000
MAX_COMMITS_TRIED = 10
KEEP_RUNS = 100
MAX_LOG = 5_000_000
RUN_SECONDS = 3 * 3600

SHA = re.compile(r"[0-9a-f]{40}\Z")
TASK_ID = re.compile(r"[0-9]{3}-[a-z0-9-]{1,80}\Z")
JOB_ID = re.compile(r"[a-z][a-z0-9-]{1,80}\Z")
RUN_ID = re.compile(r"[0-9]{8}-[0-9]{6}-[0-9a-f]{8}\Z")
PENDING_LINE = re.compile(r"^  - ([0-9]{3}-[a-z0-9-]{1,80})$", re.M)
PENDING_TITLE = re.compile(r"^  \[ \] (.+)$", re.M)  # the list of the VPS shows titles
# Escape sequences and control characters do not belong in a log that people open in a terminal.
CONTROL = re.compile(r"\x1b\[[0-9;?]*[ -/]*[@-~]|[\x00-\x08\x0b-\x1f\x7f-\x9f]")

# The read-only look at the host itself: fixed commands, no arguments from outside. What a host does not have is left out.
HOST_COMMANDS = {
    "version": ["pveversion"],
    "uptime": ["uptime"],
    "virtual machines": ["qm", "list"],
    "containers": ["pct", "list"],
    "storage": ["pvesm", "status"],
    "disks": ["df", "-h", "-x", "tmpfs", "-x", "devtmpfs"],
    "memory": ["free", "-m"],
    "docker": ["docker", "ps", "--all", "--format", "table {{.Names}}\t{{.Status}}"],
}


class Refused(Exception):
    """A request that is not carried out, with the reason for the caller."""


class GitHubProblem(Refused):
    """GitHub gave no usable answer, so nothing can be judged."""


def clean(text):
    return CONTROL.sub("", text)


def read_json(path, default):
    try:
        with open(path, encoding="utf-8") as file:
            return json.load(file)
    except FileNotFoundError:
        return default


def write_json(path, value):
    temporary = f"{path}.{os.getpid()}.tmp"
    with open(temporary, "w", encoding="utf-8") as file:
        json.dump(value, file, indent=1)
    os.replace(temporary, path)


def audit(**fields):
    os.makedirs(LOG_DIR, mode=0o700, exist_ok=True)
    path = f"{LOG_DIR}/log.jsonl"
    if os.path.exists(path) and os.path.getsize(path) > MAX_LOG:
        os.replace(path, f"{path}.1")
    with open(path, "a", encoding="utf-8") as file:
        file.write(json.dumps({"at": time.strftime("%Y-%m-%dT%H:%M:%S%z"), **fields}, ensure_ascii=True) + "\n")


# ---------- GitHub ----------
def fetch(url, accept):
    request = urllib.request.Request(url, headers={"Accept": accept, "User-Agent": "servertaken-poort"})
    with urllib.request.urlopen(request, timeout=20) as answer:
        return answer.read(5_000_000).decode("utf-8")


def github(path):
    try:
        return json.loads(fetch(f"{API}/repos/{path}", "application/vnd.github+json"))
    except urllib.error.HTTPError as error:
        if error.code in (403, 429):
            raise GitHubProblem("GitHub refuses more questions from this host for now (limit per hour); try again later") from error
        if error.code in (404, 422):
            raise GitHubProblem("GitHub does not know this commit in this repository") from error
        raise GitHubProblem(f"GitHub answers {error.code}; nothing was started") from error
    except (OSError, ValueError) as error:
        raise GitHubProblem("GitHub cannot be reached; nothing was started") from error


def merged_pull_request(project, sha):
    """The pull request that `sha` is the merge commit of, or None."""
    for pull in github(f"{project['repo']}/commits/{sha}/pulls?per_page=100"):
        if (pull.get("merged_at") and pull.get("merge_commit_sha") == sha and pull["base"]["ref"] == project["branch"]
                and pull["base"]["repo"]["full_name"].lower() == project["repo"].lower()):
            return pull
    return None


def require_reviews(project, pull):
    """Every required check is there on the last commit of the pull request, from GitHub Actions, and its last run passed."""
    for name in project["checks"]:
        query = urllib.parse.urlencode({"check_name": name, "per_page": 100})
        runs = [run for run in github(f"{project['repo']}/commits/{pull['head']['sha']}/check-runs?{query}")["check_runs"]
                if run["name"] == name and run["app"]["id"] == GITHUB_ACTIONS_APP]
        newest = max(runs, key=lambda run: run["id"], default=None)
        if newest is None or newest["status"] != "completed" or newest["conclusion"] != "success":
            raise Refused(f"'{name}' did not pass on pull request {pull['number']}")


class Commits:
    """Which commits of a project may run, with what was approved before (an approved commit never changes)."""

    def __init__(self, name, project):
        self.project = project
        self.path = f"{STATE_DIR}/{name}.json"
        self.state = read_json(self.path, {"approved": {}, "last": None})

    def change(self, edit):
        """Changes the newest state on disk: another request may have written it while this one waited for GitHub."""
        os.makedirs(STATE_DIR, mode=0o700, exist_ok=True)
        with open(f"{self.path}.lock", "w", encoding="utf-8") as file:
            fcntl.flock(file, fcntl.LOCK_EX)
            self.state = read_json(self.path, {"approved": {}, "last": None})
            edit(self.state)
            write_json(self.path, self.state)

    def approve(self, sha):
        """Refuses unless `sha` is merged, reviewed and not older than the last commit that ran."""
        if sha not in self.state["approved"]:
            pull = merged_pull_request(self.project, sha)
            if pull is None:
                raise Refused(f"{sha[:10]} is not the merge commit of a pull request into {self.project['branch']}")
            require_reviews(self.project, pull)
            self.change(lambda state: state["approved"].update({sha: pull["number"]}))
        last = self.state["last"]
        if last and last != sha and github(f"{self.project['repo']}/compare/{last}...{sha}")["status"] != "ahead":
            raise Refused(f"{sha[:10]} is older than the last commit that ran ({last[:10]})")
        return sha

    def newest(self):
        """The newest commit of the branch that may run (release commits of the robot are no pull request: skipped)."""
        query = urllib.parse.urlencode({"sha": self.project["branch"], "per_page": MAX_COMMITS_TRIED})
        reason = "no merged pull request found"
        for commit in github(f"{self.project['repo']}/commits?{query}"):
            try:
                return self.approve(commit["sha"])
            except GitHubProblem:
                raise
            except Refused as refusal:
                reason = str(refusal)
        raise Refused(f"no commit of {self.project['branch']} may run: {reason}")

    def choose(self, sha):
        return self.approve(sha) if sha else self.newest()

    def started(self, sha):
        self.change(lambda state: state.update(last=sha))


# ---------- the fixed command ----------
def starter_environment(project, sha):
    environment = {
        "PATH": os.environ["PATH"] if TEST_ROOT else "/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin",
        "HOME": "/root",
        "LANG": "C.UTF-8",
        "TASKS_REF": sha,
    }
    if TEST_ROOT:
        environment["POORT_TEST_ROOT"] = TEST_ROOT
    if "stack" in project:
        return {**environment, "STACK": project["stack"]}
    environment.update({
        "SERVERTAKEN_REPO": project["repo"],
        "SERVERTAKEN_BRANCH": project["branch"],
        "SERVERTAKEN_SCRIPT": project["script"],
        "SERVERTAKEN_DIR_NAME": project["dir_name"],
        "APP_DIR": project["dir"],
    })
    try:
        with open(f"{CONFIG_DIR}/apps01", encoding="utf-8") as file:
            environment["APPS01_SSH"] = file.read().strip()  # user@host, as given at the installation
    except FileNotFoundError:
        pass  # the default of the starter
    return environment


# What a task makes has to be as readable as when the owner runs it by hand: containers read files of the checkout without being root.
# The 077 of main() is only for the files of the gate itself.
TASK_UMASK = 0o022


def ask_starter(project, sha, action):
    try:
        result = subprocess.run([STARTER, action], env=starter_environment(project, sha), stdin=subprocess.DEVNULL,
                                stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=90, start_new_session=True,
                                umask=TASK_UMASK, check=False)
    except subprocess.TimeoutExpired as error:
        raise Refused("the server did not answer within 90 seconds") from error
    return result.returncode, clean(result.stdout.decode("utf-8", "replace"))


def pending_on_vps(project, sha):
    """The open tasks of a project on the VPS. Its list shows titles; the task list at the same commit has the ids."""
    if "task_list" not in project:
        return []  # only jobs: its commits are not for the open tasks of the stack it borrows
    code, output = ask_starter(project, sha, "status")
    titles = PENDING_TITLE.findall(output)
    if code != 0 or f"Servertaken voor {project['stack']} " not in output:
        raise Refused(f"the list of open tasks could not be read (exit code {code}): {output[-1500:]}")
    if not titles:
        return []
    try:
        lines = fetch(f"{RAW}/{project['repo']}/{sha}/{project['task_list']}", "text/plain").splitlines()
    except OSError as error:  # an answer with an error code too
        raise Refused("the task list could not be read from GitHub; nothing was started") from error
    ids = {title: task for task, _, title in (line.partition("|") for line in lines) if TASK_ID.match(task)}
    unknown = [title for title in titles if title not in ids]
    if unknown:
        raise Refused(f"these open tasks are not in the task list: {'; '.join(unknown)[:1500]}")
    return [ids[title] for title in titles]


def pending_tasks(project, sha):
    """The open tasks and which of them need the owner's yes."""
    if "stack" in project:
        tasks = pending_on_vps(project, sha)
        return tasks, tasks  # production: every task needs a yes (ADR 0199)
    code, output = ask_starter(project, sha, "lijst")
    tasks = PENDING_LINE.findall(output)
    if code == 0 and not tasks:
        return [], []
    if code != 10 or not tasks:
        raise Refused(f"the list of open tasks could not be read (exit code {code}): {output[-1500:]}")
    try:
        listed = fetch(f"{RAW}/{project['repo']}/{sha}/{project['no_approval_list']}", "text/plain")
    except urllib.error.HTTPError as error:
        if error.code != 404:
            raise Refused("the list of undoable tasks could not be read; nothing was started") from error
        listed = ""  # no list in this project: every task needs a yes
    except OSError as error:
        raise Refused("GitHub cannot be reached; nothing was started") from error
    undoable = {line.split("|", 1)[0].strip() for line in listed.splitlines() if "|" in line and not line.startswith("#")}
    return tasks, [task for task in tasks if task not in undoable]


# ---------- runs ----------
def lock(seconds=0):
    """The lock that a run holds from start to end, or None while another run holds it (after waiting `seconds`)."""
    os.makedirs(STATE_DIR, mode=0o700, exist_ok=True)
    file = open(f"{STATE_DIR}/lock", "w", encoding="utf-8")
    until = time.monotonic() + seconds
    while True:
        try:
            fcntl.flock(file, fcntl.LOCK_EX | fcntl.LOCK_NB)
            return file
        except BlockingIOError:
            if time.monotonic() >= until:
                file.close()
                return None
            time.sleep(0.2)


def run_state(run_id):
    directory = f"{RUNS_DIR}/{run_id}"
    run = read_json(f"{directory}/run.json", None)
    if run is None:
        raise Refused("this run does not exist")
    result = read_json(f"{directory}/result.json", None)
    if result:
        return {**run, **result}
    if run_id == all_runs()[0]:  # an older run without a result cannot be going any more
        held = lock()
        if held is None or time.time() - run["epoch"] < 30:
            return {**run, "state": "running"}
        held.close()
    return {**run, "state": "interrupted"}


def all_runs():
    try:
        return sorted((name for name in os.listdir(RUNS_DIR) if RUN_ID.match(name) and os.path.exists(f"{RUNS_DIR}/{name}/run.json")), reverse=True)
    except FileNotFoundError:
        return []


def remove_old_runs():
    for name in all_runs()[KEEP_RUNS:]:
        for file in ("run.json", "result.json", "output.log"):
            try:
                os.unlink(f"{RUNS_DIR}/{name}/{file}")
            except FileNotFoundError:
                pass
        os.rmdir(f"{RUNS_DIR}/{name}")


def launch(run_id):
    """Starts the run apart from this ssh session, so it goes on when the connection or the MCP container stops."""
    command = [os.path.realpath(__file__), "uitvoeren", run_id]
    if TEST_ROOT:
        subprocess.Popen(command, stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        return
    subprocess.run(["systemd-run", "--quiet", "--collect", "--no-block", f"--unit=servertaken-poort-{run_id}",
                    f"--property=RuntimeMaxSec={RUN_SECONDS}", *command], check=True, stdin=subprocess.DEVNULL,
                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=30)


def carry_out(run_id):
    """Internal (systemd): runs the tasks of one prepared run and records how it ended."""
    directory = f"{RUNS_DIR}/{run_id}"
    run = read_json(f"{directory}/run.json", None)
    if run is None or os.path.exists(f"{directory}/result.json"):
        sys.exit("unknown or finished run")
    held = lock(15)  # somebody who reads the state holds it for a moment
    if held is None:
        write_json(f"{directory}/result.json", {"state": "failed", "error": "another run was faster", "exit_code": None})
        return
    project = projects()[run["project"]]
    job = run.get("job")
    arguments = project["jobs"][job]["arguments"] if job else ["openstaand"]
    with open(f"{directory}/output.log", "wb") as output:
        code = subprocess.run([STARTER, *arguments, "--yes"], env=starter_environment(project, run["commit"]),
                              stdin=subprocess.DEVNULL, stdout=output, stderr=subprocess.STDOUT, umask=TASK_UMASK, check=False).returncode
    state = "done" if code == 0 else "failed"
    write_json(f"{directory}/result.json", {"state": state, "exit_code": code, "ended": time.strftime("%Y-%m-%dT%H:%M:%S%z")})
    audit(action="end", run=run_id, project=run["project"], commit=run["commit"], outcome=state, exit_code=code)
    remove_old_runs()


# ---------- requests ----------
def projects():
    return read_json(f"{CONFIG_DIR}/projecten.json", {})


def text_field(request, name, required=True):
    value = request.get(name)
    if value is None and not required:
        return ""
    if not isinstance(value, str) or not 2 <= len(value.strip()) <= 500:
        raise Refused(f"{name} must be a text of 2 to 500 characters")
    return clean(value.strip())


def chosen_project(request):
    name = request.get("project")
    known = projects()
    if not isinstance(name, str) or name not in known:
        raise Refused(f"unknown project; this host knows: {', '.join(sorted(known))}")
    return name, known[name]


def chosen_commit(request):
    sha = request.get("commit")
    if sha is not None and not (isinstance(sha, str) and SHA.match(sha)):
        raise Refused("commit must be a full commit SHA of 40 characters")
    return sha


def do_projects(_request):
    return {"projects": {name: {"repo": item["repo"], "branch": item["branch"]} for name, item in projects().items()}}


def do_host(_request):
    answer = {}
    for title, command in HOST_COMMANDS.items():
        if not shutil.which(command[0]):
            continue
        try:
            result = subprocess.run(command, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=20, check=False)
            answer[title] = clean(result.stdout.decode("utf-8", "replace"))[:6000]
        except subprocess.TimeoutExpired:
            answer[title] = "no answer"
    return {"host": answer}


def do_status(request):
    name, project = chosen_project(request)
    action = project.get("status_action", "status")  # a fixed action of the starter that only looks
    if action is None:
        raise Refused("this project has no state of its own; host_status shows its containers")
    sha = Commits(name, project).choose(chosen_commit(request))
    code, output = ask_starter(project, sha, action)
    return {"commit": sha, "exit_code": code, "output": output[-MAX_OUTPUT:]}


def do_open(request):
    name, project = chosen_project(request)
    sha = Commits(name, project).choose(chosen_commit(request))
    tasks, need_yes = pending_tasks(project, sha)
    answer = {"commit": sha, "open_tasks": tasks, "need_owner_approval": need_yes}
    if "jobs" in project:  # work that is not in the list; each one needs the owner's yes
        answer["jobs"] = {job: item["what"] for job, item in project["jobs"].items()}
    return answer


def do_start(request):
    name, project = chosen_project(request)
    reason = text_field(request, "reason")
    approved = request.get("approved_tasks", [])
    if not isinstance(approved, list) or len(approved) > 200 or not all(
            isinstance(task, str) and (TASK_ID.match(task) or JOB_ID.match(task)) for task in approved):
        raise Refused("approved_tasks must be a list of task ids")
    owner_said = text_field(request, "owner_said", required=bool(approved))
    wanted = chosen_commit(request)
    job = approved[0] if len(approved) == 1 and approved[0] in project.get("jobs", {}) else None
    still_going = "a run is still going; read it with list_runs and wait until it has ended"
    held = lock(0.5)  # somebody who reads the state holds it for a moment
    if held is None:
        raise Refused(still_going)
    try:
        # A run that was just prepared and whose own process does not hold the lock yet. Not run_state(): that tries the lock itself.
        for other in all_runs():
            prepared = read_json(f"{RUNS_DIR}/{other}/run.json", {}).get("epoch", 0)
            if not os.path.exists(f"{RUNS_DIR}/{other}/result.json") and time.time() - prepared < 30:
                raise Refused(still_going)
        commits = Commits(name, project)  # under the lock, so no other start can change the last commit in between
        sha = commits.choose(wanted)
        tasks, need_yes = ([job], [job]) if job else pending_tasks(project, sha)
        if not tasks:
            return {"commit": sha, "open_tasks": [], "note": "nothing is open; nothing was started"}
        if sorted(set(approved)) != sorted(need_yes):
            if need_yes:
                raise Refused("nothing was started. These open tasks delete something or cannot be undone, or are not marked as undoable, "
                              f"and need the owner's yes for exactly this list: {', '.join(need_yes)}")
            raise Refused("nothing was started: none of the open tasks needs an approval any more; look at the open tasks again")
        # UTC, so the names also sort by time in the hour after the clock goes back.
        run_id = f"{time.strftime('%Y%m%d-%H%M%S', time.gmtime())}-{secrets.token_hex(4)}"
        os.makedirs(f"{RUNS_DIR}/{run_id}", mode=0o700)
        write_json(f"{RUNS_DIR}/{run_id}/run.json", {
            "run": run_id, "project": name, "commit": sha, "tasks": tasks, "approved_tasks": need_yes, "owner_said": owner_said,
            "reason": reason, "job": job, "started": time.strftime("%Y-%m-%dT%H:%M:%S%z"), "epoch": int(time.time())})
        commits.started(sha)
    finally:
        held.close()
    launch(run_id)
    return {"run": run_id, "commit": sha, "tasks": tasks, "state": "running"}


def do_run(request):
    run_id = request.get("run")
    offset = request.get("offset", 0)
    if not isinstance(run_id, str) or not RUN_ID.match(run_id):
        raise Refused("run must be an id as given by start or list_runs")
    if not isinstance(offset, int) or isinstance(offset, bool) or offset < 0:
        raise Refused("offset must be a number of bytes, 0 or more")
    state = run_state(run_id)  # before the output, so "done" never comes with half of it
    try:
        with open(f"{RUNS_DIR}/{run_id}/output.log", "rb") as file:
            size = os.fstat(file.fileno()).st_size
            file.seek(min(offset, size))
            part = file.read(MAX_OUTPUT)
            following = file.tell()
    except FileNotFoundError:
        part, size, following = b"", 0, 0
    return {**state, "output": clean(part.decode("utf-8", "replace")), "next_offset": following, "more": following < size}


def do_runs(_request):
    wanted = ("run", "project", "commit", "tasks", "state", "started", "ended", "exit_code", "reason")
    return {"runs": [{key: value for key, value in run_state(name).items() if key in wanted} for name in all_runs()[:20]]}


ACTIONS = {"projects": do_projects, "host": do_host, "status": do_status, "open": do_open, "start": do_start, "run": do_run, "runs": do_runs}


def handle_request():
    """One request on stdin, one answer on stdout."""
    raw = sys.stdin.buffer.read(MAX_REQUEST + 1)
    request, outcome = {}, "refused"
    try:
        if len(raw) > MAX_REQUEST:
            raise Refused("the request is too long")
        try:
            request = json.loads(raw)
        except (ValueError, RecursionError) as error:
            request = {}
            raise Refused("the request is not JSON") from error
        if not isinstance(request, dict):
            request = {}
            raise Refused("the request must be an object")
        if os.path.exists(f"{CONFIG_DIR}/uit"):
            raise Refused("the owner has closed the gate on the host (servertaken-poort uit)")
        action = request.get("action")
        if not isinstance(action, str) or action not in ACTIONS:
            raise Refused("unknown action")
        answer = {"ok": True, **ACTIONS[action](request)}
        outcome = "ok"
    except Refused as refusal:
        answer = {"ok": False, "error": str(refusal)}
    except Exception as error:  # the caller always gets an answer, the details stay in the log
        answer = {"ok": False, "error": "internal error on the host; see its log"}
        outcome = f"error: {type(error).__name__}: {error}"
    fields = {key: clean(str(request[key]))[:600] for key in ("action", "who", "project", "commit", "run", "approved_tasks", "owner_said", "reason") if key in request}
    audit(**fields, outcome=outcome, answer=answer.get("error") or answer.get("run") or answer.get("commit"))
    print(json.dumps(answer))


def main():
    command = sys.argv[1] if len(sys.argv) > 1 else ""
    os.umask(0o077)
    if not TEST_ROOT and os.geteuid() != 0:
        sys.exit("FOUT: draai dit als root.")
    if command == "verzoek" and len(sys.argv) == 2:
        handle_request()
    elif command == "uitvoeren" and len(sys.argv) == 3 and RUN_ID.match(sys.argv[2]):
        carry_out(sys.argv[2])
    elif command == "uit":
        with open(f"{CONFIG_DIR}/uit", "w", encoding="utf-8"):
            pass
        print("De poort is dicht: Claude kan op deze host niets meer bekijken of starten. Een taak die al loopt, gaat door.")
    elif command == "aan":
        if os.path.exists(f"{CONFIG_DIR}/uit"):
            os.unlink(f"{CONFIG_DIR}/uit")
        print("De poort is open.")
    elif command == "logboek":
        if os.path.exists(f"{LOG_DIR}/log.jsonl"):
            with open(f"{LOG_DIR}/log.jsonl", encoding="utf-8") as file:
                print("".join(file.readlines()[-40:]), end="")
        else:
            print("Nog niets gebeurd.")
    else:
        sys.exit("Gebruik: servertaken-poort uit | aan | logboek")


if __name__ == "__main__":
    main()
