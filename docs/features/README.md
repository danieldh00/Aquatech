# Feature docs

One short file per feature that exists today, so people and Claude sessions can see what is already built and do not build it twice. A dashboard reads these files over MCP.

- One feature per file in this folder, named `<short-kebab-name>.md`. No shared list, so parallel PRs do not conflict.
- Same shape in every file, at most about 10 lines, no code:
  1. `# Feature name`, in the words the app uses in its menus and screens.
  2. One sentence a non-developer understands. Shared services, components and helpers that new work should reuse start with `Reusable:`.
  3. `Where:` 3 to 5 main folders or key files, including the technical name.
  4. `ADR:` numbers, only if they exist.
- Add or update the file in the same PR as the feature. Remove it when the feature is removed.
- Only features that exist today. No planned work, no secrets, hostnames or customer data.
