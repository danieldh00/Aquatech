// Server work only happens through versioned server tasks, run by the owner on the host.
// Claude never runs ad-hoc commands against a server.
import { bashCommand } from '../lib/input.mjs';
import { simpleCommands } from '../lib/shell.mjs';

export const name = 'server-commands';

const REMOTE_SHELLS = new Set(['ssh', 'scp', 'sftp', 'mosh', 'ssh-copy-id', 'ansible', 'ansible-playbook', 'pct', 'qm']);
const MESSAGE =
  'Losse servercommando\'s zijn geblokkeerd. Leg het werk vast als servertaak: script in ops/servertaken/ (skill /servertaak) plus een genummerde taak in deploy/apps01/pve/servertaken.sh (skill /servertaak-toevoegen). De eigenaar voert die uit op de server.';

/** @param {import('../lib/input.mjs').HookInput} input */
export function check(input) {
  const command = bashCommand(input);
  if (/\bDOCKER_HOST=/.test(command)) return MESSAGE;
  for (const tokens of simpleCommands(command)) {
    const [program = '', ...args] = tokens;
    if (REMOTE_SHELLS.has(program)) return MESSAGE;
    if (program === 'rsync' && args.some((a) => !a.startsWith('-') && /^[^/\s]*:/.test(a))) return MESSAGE;
    if (program === 'docker') {
      if (args.some((a) => a === '-H' || a.startsWith('--host') || a === '--context' || a.startsWith('--context='))) return MESSAGE;
      if (args[0] === 'context' && args[1] === 'use') return MESSAGE;
    }
  }
  return null;
}
