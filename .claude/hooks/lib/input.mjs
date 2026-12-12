// Normalises the JSON a Claude Code hook receives on stdin.

/**
 * @typedef {object} HookInput
 * @property {string} toolName
 * @property {Record<string, unknown>} toolInput
 * @property {string} cwd
 * @property {string} projectDir
 */

/**
 * @param {string} raw
 * @param {NodeJS.ProcessEnv} env
 * @returns {HookInput}
 */
export function parseHookInput(raw, env = process.env) {
  /** @type {Record<string, unknown>} */
  const data = raw.trim() === '' ? {} : JSON.parse(raw);
  const cwd = typeof data.cwd === 'string' ? data.cwd : process.cwd();
  return {
    toolName: typeof data.tool_name === 'string' ? data.tool_name : '',
    toolInput: isRecord(data.tool_input) ? data.tool_input : {},
    cwd,
    projectDir: env.CLAUDE_PROJECT_DIR ?? cwd,
  };
}

/** @param {unknown} value @returns {value is Record<string, unknown>} */
export function isRecord(value) {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/**
 * The Bash command of a tool call, or '' for other tools.
 * @param {HookInput} input
 */
export function bashCommand(input) {
  const command = input.toolInput.command;
  return input.toolName === 'Bash' && typeof command === 'string' ? command : '';
}

const WRITE_TOOLS = new Set(['Edit', 'Write', 'MultiEdit', 'NotebookEdit']);

/**
 * The file a file-editing tool call targets, or null.
 * @param {HookInput} input
 */
export function editedFile(input) {
  if (!WRITE_TOOLS.has(input.toolName)) return null;
  const path = input.toolInput.file_path ?? input.toolInput.notebook_path;
  return typeof path === 'string' ? path : null;
}

/**
 * All new text a tool call would write: Write content, Edit/MultiEdit new strings, notebook source.
 * @param {HookInput} input
 * @returns {string[]}
 */
export function writtenTexts(input) {
  const { toolInput } = input;
  const texts = [];
  for (const key of ['content', 'new_string', 'new_source']) {
    const value = toolInput[key];
    if (typeof value === 'string') texts.push(value);
  }
  if (Array.isArray(toolInput.edits)) {
    for (const edit of toolInput.edits) {
      if (isRecord(edit) && typeof edit.new_string === 'string') texts.push(edit.new_string);
    }
  }
  return texts;
}
