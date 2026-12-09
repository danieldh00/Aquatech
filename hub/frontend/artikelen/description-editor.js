// Opmaakknoppen en voorbeeld bij het veld "Omschrijving in de webshop" van het artikel: vet, kop en opsomming.
// De opmaak staat als gewone tekst in het veld (## kop, **vet**, regel met • = lijstpunt); het voorbeeld gebruikt
// dezelfde omzetting als de webshop (shared/description-format.js).
(function () {
  /**
   * Zet vóór en na de selectie een teken (vet maken); zonder selectie komt er een voorbeeldwoord.
   * @param {HTMLTextAreaElement} area Het invoerveld.
   * @param {string} mark Het teken om de selectie.
   */
  function wrapSelection(area, mark) {
    const { selectionStart: start, selectionEnd: end, value } = area;
    const selected = value.slice(start, end) || 'tekst';
    area.setRangeText(`${mark}${selected}${mark}`, start, end, 'select');
  }

  /**
   * Zet aan het begin van elke geselecteerde regel een voorvoegsel (kop of lijstpunt).
   * @param {HTMLTextAreaElement} area Het invoerveld.
   * @param {string} prefix Het voorvoegsel, bijvoorbeeld "## ".
   */
  function prefixLines(area, prefix) {
    const { selectionStart: start, selectionEnd: end, value } = area;
    const from = value.lastIndexOf('\n', start - 1) + 1;
    const lineEnd = value.indexOf('\n', end);
    const to = lineEnd === -1 ? value.length : lineEnd;
    const lines = value.slice(from, to).split('\n').map((line) => (line.startsWith(prefix) ? line : `${prefix}${line.replace(/^(?:#{2,3}|[*•-])\s+/, '')}`));
    area.setRangeText(lines.join('\n'), from, to, 'select');
  }

  /**
   * Zet de knoppenbalk boven en het voorbeeld onder het veld.
   * @param {HTMLTextAreaElement} area Het invoerveld voor de omschrijving.
   */
  function attach(area) {
    if (!window.DescriptionFormat || area.dataset.editor) return;
    area.dataset.editor = '1';
    const bar = document.createElement('div');
    bar.className = 'desc-toolbar row';
    const actions = [['Vet', 'vet maken', () => wrapSelection(area, '**')], ['Kop', 'regel als tussenkop', () => prefixLines(area, '## ')], ['Opsomming', 'regels als lijstpunten', () => prefixLines(area, '• ')]];
    for (const [label, title, run] of actions) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'secondary small';
      button.textContent = label;
      button.title = title;
      button.addEventListener('click', () => { run(); area.focus(); area.dispatchEvent(new Event('input', { bubbles: true })); });
      bar.append(button);
    }
    const preview = document.createElement('details');
    preview.className = 'desc-preview';
    const summary = document.createElement('summary');
    summary.textContent = 'Voorbeeld van de opmaak';
    const body = document.createElement('div');
    body.className = 'desc-preview-body product-details';
    preview.append(summary, body);
    /** Tekent het voorbeeld opnieuw als het open staat. */
    const render = () => { if (preview.open) body.innerHTML = window.DescriptionFormat.toHtml(area.value) || '<p class="muted">Nog geen tekst.</p>'; };
    preview.addEventListener('toggle', render);
    area.addEventListener('input', render);
    area.before(bar);
    area.after(preview);
  }

  const area = document.querySelector('#edit-form textarea[name="description"]');
  if (area) attach(area);
  window.ArtikelenDescriptionEditor = { attach };
})();
