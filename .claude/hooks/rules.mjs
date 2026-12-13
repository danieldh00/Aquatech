// Guardrail rules (guard.mjs): all "do not" rules from CLAUDE.md and AGENTS.md that can be checked mechanically.
// A rule only looks at NEW lines in a change, so existing code blocks nothing.
// Assembled from loose pieces, so this file does not trigger its own patterns.

const MODEL = ['fa' + 'ble', 'op' + 'us', 'son' + 'net', 'hai' + 'ku'].join('|');

/** Rules for file changes: { id, melding, paden, patroon, nietIn?, niveau? } (niveau: deny | warn). */
export const FILE_RULES = [
  {
    id: 'sqlite',
    melding: 'No SQLite (CLAUDE.md: PostgreSQL is the only database, not even in tests).',
    paden: /^(hub|deploy|tests|docker-compose)/,
    patroon: /better-sqlite3|node:sqlite|\bsqlite3\b|\.sqlite\b|sqlite_master/i,
    nietIn: /\.md$/,
  },
  {
    id: 'vue',
    melding: 'No Vue in the old app (hub/): plain script tags. The new stack in frontend/ is Vue (ADR 0010).',
    paden: /^hub\/(frontend|backend\/package\.json|.*\.vue$)/,
    patroon: /["'`]vue["'`]|vue@|\bfrom ['"]vue|createApp\(\{[^}]*template/,
    nietIn: /\.md$/,
  },
  {
    id: 'select-star',
    melding: 'No SELECT * or t.* in the backend (name columns explicitly).',
    paden: /^hub\/backend\/src\/.*\.js$/,
    patroon: /\bSELECT\s+(?:DISTINCT\s+)?\*|\bSELECT\s+(?:DISTINCT\s+)?\w+\.\*|,\s*\w+\.\*\s+FROM\b/i,
  },
  {
    id: 'cdn',
    melding: 'No CDN in the frontend: vendor files locally in frontend/<module>/vendor/.',
    paden: /^hub\/frontend\/.*\.(html|css|js)$/,
    nietIn: /\/vendor\//,
    patroon: /<(?:script|link)\b[^>]*(?:src|href)=["']https?:\/\/|@import\s+url\(["']?https?:/i,
  },
  {
    id: 'absolute-url',
    melding: 'All URLs in the frontend relative (css/app.css, never /css/...).',
    paden: /^hub\/frontend\/.*\.html$/,
    nietIn: /\/vendor\//,
    patroon: /<(?:script|link|img)\b[^>]*(?:src|href)=["']\/(?!\/)/i,
  },
  {
    id: 'es-modules',
    melding: 'Frontend uses plain <script> tags, no ES modules (otherwise it does not work via file://).',
    paden: /^hub\/frontend\/.*\.html$/,
    patroon: /<script\b[^>]*type=["']module["']/i,
  },
  {
    id: 'http-status',
    melding: 'Fallback message via AquatechCommon.statusMessage(status), never `HTTP ${status}`.',
    paden: /^hub\/frontend\/.*\.js$/,
    nietIn: /\/vendor\//,
    patroon: /['"`]HTTP \$\{/,
  },
  {
    id: 'voorraad-direct',
    melding: 'Change stock only via stock.book, never on_hand directly.',
    paden: /^hub\/backend\/src\/.*\.js$/,
    nietIn: /artikelen\/stock[^/]*\.js$|database\/pgschema\.js$/,
    patroon: /\bUPDATE\s+stock_items\s+SET\b[^;`'"]*\bon_hand\b/i,
  },
  {
    id: 'refund-direct',
    melding: 'Refund via webPayments.refund, never mollie.createRefund directly.',
    paden: /^hub\/backend\/src\/.*\.js$/,
    nietIn: /webshop\/(web-payments|mollie)\.js$/,
    patroon: /\bmollie\.createRefund\(/,
  },
  {
    id: 'pakbon-direct',
    melding: 'A packing slip of an order via pdfFor, never packingSlipsPdf directly.',
    paden: /^hub\/backend\/src\/.*\.js$/,
    nietIn: /webshop\/packing-slips\.js$/,
    patroon: /\bpackingSlipsPdf\(/,
  },
  {
    id: 'test-overslaan',
    melding: 'Never skip or isolate a test to get green (test.skip, .only).',
    paden: /^hub\/backend\/test\/.*\.js$/,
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
    paden: /^hub\/(backend\/src|frontend)\/.*\.js$/,
    nietIn: /\/vendor\//,
    patroon: /text\/csv|\.csv['"`]|\bto[A-Z]?[Cc]sv\(/,
  },
  {
    id: 'nieuwe-dependency',
    melding: 'New dependency? Walk the decision ladder first (CLAUDE.md): existing code, standard library, platform or an installed dependency. Put the reason in the PR description.',
    niveau: 'warn',
    paden: /^hub\/backend\/package\.json$/,
    patroon: /^\s*"(?!version")[@\w./-]+"\s*:\s*"[\^~]?\d+\.\d+/m,
  },
];

/** Files that are never edited by hand (release.yml does that). */
export const RELEASE_FILES = {
  changelog: 'hub/CHANGELOG.md',
  releases: 'hub/frontend/nieuws/releases.js',
  packageJson: 'hub/backend/package.json',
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
  { id: 'develop', melding: 'The branch develop no longer exists (decision Daniël 2026-11-25).', patroon: /\bgit\s+(?:push|checkout|switch|branch|merge)\b[^|;&]*\bdevelop\b/ },
  { id: 'modelnaam-commit', melding: 'No model names or IDs in commits or PRs (only the required Co-Authored-By line).', patroon: new RegExp(`claude-(?:${MODEL})-[0-9]|\\b(?:${MODEL})[ -]?[0-9]\\.[0-9]`, 'i'), alleenBij: /\bgit\s+commit\b|\bgh\s+pr\s+(?:create|edit)\b/, negeerTekst: /Co-Authored-By:[^"'\r\n]*<noreply@anthropic\.com>/gi },
  { id: 'geheim', melding: 'Never secrets in the repo or in chat.', patroon: /sk-ant-[A-Za-z0-9_-]{20,}|\bgh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}|-----BEGIN [A-Z ]*PRIVATE KEY-----/ },
];
