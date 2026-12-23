// Guardrail rules (guard.mjs): all "do not" rules from CLAUDE.md and AGENTS.md that can be checked mechanically.
// A rule only looks at NEW lines in a change, so existing code blocks nothing.
// Assembled from loose pieces, so this file does not trigger its own patterns.

const MODEL = ['fa' + 'ble', 'op' + 'us', 'son' + 'net', 'hai' + 'ku'].join('|');

/** Rules for file changes: { id, melding, paden, patroon, nietIn?, niveau? } (niveau: deny | warn). */
export const FILE_RULES = [
  {
    id: 'sqlite',
    melding: 'No SQLite (CLAUDE.md: PostgreSQL is the only database, not even in tests).',
    paden: /^(backend|frontend|deploy|ops|scripts)\//,
    patroon: /better-sqlite3|node:sqlite|\bsqlite3\b|\.sqlite\b|sqlite_master/i,
    nietIn: /\.md$/,
  },
  {
    id: 'test-overslaan',
    melding: 'Never skip or isolate a test to get green (test.skip, .only).',
    paden: /^(frontend\/.*\.(spec|test)\.[cm]?[jt]s|deploy\/apps01\/tests\/.*\.js|\.claude\/hooks\/.*\.test\.mjs)$/,
    patroon: /\b(?:test|it|describe)\.(?:skip|only)\(|\.only\(/,
  },
  {
    id: 'geheim',
    melding: 'Never secrets in the repo or in chat (keys only in Beheer > Instellingen).',
    paden: /.*/,
    nietIn: /^\.claude\/hooks\//,
    patroon: /sk-ant-[A-Za-z0-9_-]{20,}|\bgh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}|-----BEGIN [A-Z ]*PRIVATE KEY-----|\bAKIA[0-9A-Z]{16}\b/,
  },
  {
    id: 'modelnaam',
    melding: 'No model names or IDs in code, docs or commits.',
    paden: /.*/,
    nietIn: /^\.claude\//,
    patroon: new RegExp(`claude-(?:${MODEL})-[0-9]|\\b(?:${MODEL})[ -]?[0-9](?:\\.[0-9])\\b`, 'i'),
  },
  {
    id: 'csv',
    melding: 'Exports are Excel (.xlsx), not CSV, unless Daniël explicitly asks for it. If he did, continue.',
    niveau: 'warn',
    paden: /^(backend\/app\/.*\.php|frontend\/src\/.*\.(ts|vue))$/,
    patroon: /text\/csv|\.csv['"`]|\bto[A-Z]?[Cc]sv\(/,
  },
  {
    id: 'nieuwe-dependency',
    melding: 'New dependency? Walk the decision ladder first (CLAUDE.md): existing code, standard library, platform or an installed dependency. Put the reason in the PR description.',
    niveau: 'warn',
    paden: /^(backend\/composer\.json|frontend\/package\.json)$/,
    patroon: /^\s*"(?!version")[@\w./-]+"\s*:\s*"[\^~]?\d+\.\d+/m,
  },
];

/** Files that are never edited by hand (release.yml does that; scripts/release/release-notes.js). VERSION and the
 * version fields of the manifests are guarded by rules/version-files-new-stack.mjs. */
export const RELEASE_FILES = {
  changelog: 'CHANGELOG.md',
  releases: 'backend/resources/releases/releases.js',
};

/** Files whose change must be confirmed first. */
export const ASK_FILES = [
  { pad: /^\.github\/workflows\/claude-review\.yml$/, melding: 'This workflow file holds the required Claude reviews; never disable or skip them. Confirm only if Daniël asked for this.' },
  { pad: /^\.claude\/(settings\.json|hooks\/)/, melding: 'These are the guardrails themselves; change them only at the request of Daniël.' },
];

/** Rules for Bash commands: { id, melding, patroon }. */
export const BASH_RULES = [
  { id: 'admin-merge', melding: 'No admin merge or bypass of branch protection.', patroon: /\bgh\s+pr\s+merge\b[^|;&]*--admin\b/ },
  { id: 'beveiliging-wijzigen', melding: 'Changing branch protection and rulesets is up to Daniël.', patroon: /\bgh\s+api\b[^|;&]*(?:-X|--method)\s*(?:PUT|PATCH|DELETE|POST)\b[^|;&]*\/(?:branches\/[^\s/]+\/protection|rulesets?)\b/i },
  { id: 'pkill', melding: 'Never pkill -f in the cloud sandbox; stop a test server with kill $(lsof -ti tcp:3300).', patroon: /\bpkill\b[^|;&]*\s-\w*f/ },
  { id: 'raw-github', melding: 'Raw GitHub files always at a fixed commit SHA, never on a branch.', patroon: /raw\.githubusercontent\.com\/[^/\s]+\/[^/\s]+\/(?!(?:[0-9a-f]{40})\b)[^\s'"]+/i },
  { id: 'develop', melding: 'Never push to develop directly: open a PR with base develop (ADR 0167).', patroon: /\bgit(?:\s+-\S+(?:\s+[^\s-]\S*)?)*\s+push\b[^|;&\r\n]*(?:[\s'"]\+?|:)(?:refs\/heads\/)?develop(?=['"\s]|$)/ },
  { id: 'modelnaam-commit', melding: 'No model names or IDs in commits or PRs (only the required Co-Authored-By line).', patroon: new RegExp(`claude-(?:${MODEL})-[0-9]|\\b(?:${MODEL})[ -]?[0-9]\\.[0-9]`, 'i'), alleenBij: /\bgit\s+commit\b|\bgh\s+pr\s+(?:create|edit)\b/, negeerTekst: /Co-Authored-By:[^"'\r\n]*<noreply@anthropic\.com>/gi },
  { id: 'geheim', melding: 'Never secrets in the repo or in chat.', patroon: /sk-ant-[A-Za-z0-9_-]{20,}|\bgh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}|-----BEGIN [A-Z ]*PRIVATE KEY-----/ },
];
