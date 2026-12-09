// Opmaak van de omschrijving van een artikel (webshoptekst): gewone tekst met een paar tekens voor opmaak.
// Zuivere functies zonder afhankelijkheden (UMD): de server maakt er de productpagina mee, de browser het voorbeeld
// onder het invoerveld. Opmaak: "## kop" = tussenkop, "**vet**" = vet, regel met "* ", "- " of "• " = lijstpunt,
// lege regel = nieuwe alinea. Oude teksten zonder deze tekens blijven zoals ze waren.
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.DescriptionFormat = factory();
}(typeof self !== 'undefined' ? self : this, () => {
  /** Een regel die met een opsommingsteken begint. */
  const BULLET = /^(?:[*•-])\s+(.*)$/;
  /** Een regel die een tussenkop is. */
  const HEADING = /^#{2,3}\s+(.*)$/;

  /**
   * Maakt een tekst veilig voor in HTML.
   * @param {string} value De tekst.
   * @returns {string} De tekst met &, <, > en aanhalingstekens vervangen.
   */
  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  }

  /**
   * Zet **vet** om in een strong-element in een tekst die al veilig is gemaakt.
   * @param {string} escaped De veilige tekst.
   * @returns {string} De tekst met vetgedrukte delen.
   */
  function inline(escaped) {
    return escaped.replace(/\*\*(?=\S)(.+?)\*\*/g, '<strong>$1</strong>');
  }

  /**
   * Zet de opgemaakte tekst om in HTML: tussenkoppen (h3), alinea's (p) en lijsten (ul).
   * @param {string} text De omschrijving.
   * @returns {string} De HTML, leeg als er geen tekst is.
   */
  function toHtml(text) {
    const lines = String(text || '').replace(/\r\n?/g, '\n').split('\n');
    const html = [];
    let paragraph = [];
    let list = [];
    /** Sluit de lopende alinea. */
    const flushParagraph = () => { if (paragraph.length) html.push(`<p>${paragraph.map((line) => inline(escapeHtml(line))).join('<br>')}</p>`); paragraph = []; };
    /** Sluit de lopende lijst. */
    const flushList = () => { if (list.length) html.push(`<ul>${list.map((item) => `<li>${inline(escapeHtml(item))}</li>`).join('')}</ul>`); list = []; };
    for (const rawLine of lines) {
      const line = rawLine.trim();
      const bullet = BULLET.exec(line);
      const heading = HEADING.exec(line);
      if (!line) { flushParagraph(); flushList(); } else if (heading) { flushParagraph(); flushList(); html.push(`<h3>${inline(escapeHtml(heading[1]))}</h3>`); } else if (bullet) { flushParagraph(); list.push(bullet[1]); } else { flushList(); paragraph.push(line); }
    }
    flushParagraph();
    flushList();
    return html.join('\n');
  }

  /**
   * Haalt de opmaaktekens uit de tekst, voor plaatsen waar geen opmaak kan (zoekresultaten, productfeed).
   * @param {string} text De omschrijving.
   * @returns {string} De tekst zonder ##, ** en * of - voor een lijstpunt (• blijft staan).
   */
  function toPlain(text) {
    return String(text || '').replace(/^#{2,3}\s+/gm, '').replace(/^[*-]\s+/gm, '\u2022 ').replace(/\*\*(?=\S)(.+?)\*\*/g, '$1');
  }

  return { toHtml, toPlain };
}));
