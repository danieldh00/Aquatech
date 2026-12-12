// Minimal shell-command helpers for the guard rules.
// This is deliberately a heuristic, not a full shell parser: it errs on the side of blocking.

const SEPARATORS = /&&|\|\||[;|\n&]|\$\(|`|\)/;

/**
 * Splits a command line into simple commands and tokenises each one.
 * Leading environment assignments and wrappers like `sudo` are stripped,
 * so `FOO=1 sudo git push` yields ['git', 'push'].
 * @param {string} command
 * @returns {string[][]}
 */
export function simpleCommands(command) {
  return command
    .split(SEPARATORS)
    .map((part) => tokenize(part.trim()))
    .map(stripPrefixes)
    .filter((tokens) => tokens.length > 0);
}

/**
 * Splits on whitespace while respecting single and double quotes.
 * @param {string} text
 * @returns {string[]}
 */
export function tokenize(text) {
  const tokens = [];
  const pattern = /"((?:\\.|[^"\\])*)"|'([^']*)'|(\S+)/g;
  for (const match of text.matchAll(pattern)) {
    tokens.push(match[1] ?? match[2] ?? match[3] ?? '');
  }
  return tokens;
}

const WRAPPERS = new Set(['sudo', 'command', 'exec', 'env', 'nohup', 'time', 'xargs']);

/** @param {string[]} tokens */
function stripPrefixes(tokens) {
  let i = 0;
  while (i < tokens.length) {
    const token = tokens[i] ?? '';
    if (/^[A-Za-z_][A-Za-z0-9_]*=/.test(token) || WRAPPERS.has(token)) {
      i += 1;
      continue;
    }
    break;
  }
  return tokens.slice(i);
}

/**
 * Returns the git subcommand and its arguments, skipping global options like `-C dir`.
 * @param {string[]} tokens
 * @returns {{ sub: string, args: string[] } | null}
 */
export function gitSubcommand(tokens) {
  if (tokens[0] !== 'git') return null;
  let i = 1;
  while (i < tokens.length) {
    const token = tokens[i] ?? '';
    if (token === '-C' || token === '-c' || token === '--git-dir' || token === '--work-tree') {
      i += 2;
    } else if (token.startsWith('-')) {
      i += 1;
    } else {
      break;
    }
  }
  const sub = tokens[i];
  return sub === undefined ? null : { sub, args: tokens.slice(i + 1) };
}

/**
 * Paths a command writes to through output redirection (`>`, `>>`, `2>`, `&>`).
 * @param {string} command
 * @returns {string[]}
 */
export function redirectTargets(command) {
  const targets = [];
  for (const match of command.matchAll(/(?:^|[^<>&\d])(?:\d|&)?>>?\s*([^\s;&|]+)/g)) {
    const target = match[1];
    if (target !== undefined && !target.startsWith('&')) targets.push(target.replace(/^['"]|['"]$/g, ''));
  }
  return targets;
}

const ALWAYS_WRITE = new Set(['rm', 'mv', 'tee', 'truncate', 'ln', 'dd', 'patch', 'touch']);

/**
 * Paths a command line writes to, moves or deletes: redirect targets plus the path arguments of
 * writing programs. `sed` and `perl` only count with an in-place flag, `cp` only for its destination,
 * so reading a file (`sed -n 1,40p file`, `cp file /tmp/`) is never reported.
 * @param {string} command
 * @returns {string[]}
 */
export function writeTargets(command) {
  const targets = redirectTargets(command);
  for (const tokens of simpleCommands(command)) {
    const [program = '', ...rest] = tokens;
    const paths = rest.filter((token) => !token.startsWith('-'));
    const gitCmd = gitSubcommand(tokens);
    if (gitCmd !== null) {
      if (['rm', 'mv', 'checkout', 'restore'].includes(gitCmd.sub)) targets.push(...gitCmd.args.filter((arg) => !arg.startsWith('-')));
    } else if (ALWAYS_WRITE.has(program)) {
      targets.push(...paths);
    } else if (program === 'cp') {
      targets.push(...paths.slice(-1));
    } else if (program === 'sed' && rest.some((token) => /^(?:-[a-zA-Z]*i|--in-place)/.test(token))) {
      targets.push(...paths);
    } else if (program === 'perl' && rest.some((token) => /^-[a-zA-Z]*i/.test(token))) {
      targets.push(...paths);
    }
  }
  return targets;
}
