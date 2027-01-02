export interface FooterLink { label: string, path: string }

/** Links as they are stored: one per line, "text | address". */
export function readLinks(lines: string): FooterLink[] {
  return lines.split('\n').filter((line) => line.trim() !== '').map((line) => {
    const [label = '', ...path] = line.split('|')
    return { label: label.trim(), path: path.join('|').trim() }
  })
}

/** A row that is still empty is left out; one that is half filled in stays, so that the server can say so. */
export function writeLinks(links: readonly FooterLink[]): string {
  return links
    .map(({ label, path }) => ({ label: label.replace(/\|/g, ' ').trim(), path: path.trim() }))
    .filter(({ label, path }) => label !== '' || path !== '')
    .map(({ label, path }) => `${label} | ${path}`)
    .join('\n')
}
