// Btw-nummer controleren bij VIES in een formulier (klanten, leveranciers; TAK-0024). Bij het verlaten van het veld, of met de knop
// Controleren, vraagt de pagina de server naar het nummer. Is het geldig, dan staat er "geldig" met de datum, worden lege velden (naam,
// adres) vooraf ingevuld en toont de pagina wat VIES anders noemt dan wat er staat, met een knop om het over te nemen. Er wordt niets
// ongezien overschreven en niets opgeslagen: de uitslag wordt bewaard als de relatie wordt opgeslagen.
(function (root) {
  const STATUS_TEXT = {
    geldig: 'Btw-nummer geldig bij VIES',
    ongeldig: 'VIES kent dit btw-nummer niet. Controleer het nummer.',
    onbereikbaar: 'Btw-nummer nog controleren: VIES is nu niet bereikbaar.',
  };

  /**
   * Een datum als dd-mm-jjjj.
   * @param {string} value Tijdstip (ISO).
   * @returns {string} De datum, of leeg.
   */
  function formatDate(value) {
    const date = value ? new Date(value) : null;
    return date && !Number.isNaN(date.getTime()) ? date.toLocaleDateString('nl-NL', { timeZone: 'Europe/Amsterdam' }) : '';
  }

  /**
   * Vergelijkt twee teksten zonder op hoofdletters en spaties te letten.
   * @param {string} left Eerste tekst.
   * @param {string} right Tweede tekst.
   * @returns {boolean} true als ze gelijk zijn.
   */
  function sameText(left, right) {
    /**
     * Maakt een tekst vergelijkbaar: kleine letters, leestekens en dubbele spaties weg.
     * @param {string} text De tekst.
     * @returns {string} De vergelijkbare tekst.
     */
    function flat(text) { return String(text || '').toLowerCase().replace(/[\s,.\-]+/g, ' ').trim(); }
    return flat(left) === flat(right);
  }

  /**
   * Koppelt het btw-nummerveld aan de controle bij VIES.
   * @param {{ input: HTMLInputElement, lookup: (number: string) => Promise<object>, fields?: { key: string, label: string, input: HTMLInputElement }[], status?: { status: string, checkedAt: string|null }|null }} options
   *   `input` is het btw-nummerveld; `lookup(nummer)` vraagt de server (antwoord: status, name, address en parsed {street, postalCode, city}); `fields` zijn de velden die uit VIES
   *   te vullen zijn (sleutel name, street, postalCode of city); `status` is de bewaarde uitslag van de relatie, die onder het veld staat.
   * @returns {{ check: Function, show: Function }|null} `check()` controleert het nu ingevulde nummer; `show(status)` toont een bewaarde uitslag. Null als het veld al gekoppeld is.
   */
  function attach({ input, lookup, fields = [], status = null }) {
    if (!input || input.dataset.vatCheck) return null;
    input.dataset.vatCheck = '1';
    const row = document.createElement('div');
    row.className = 'vat-check';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn small';
    button.textContent = 'Controleren';
    const hint = document.createElement('span');
    hint.className = 'hint';
    hint.setAttribute('aria-live', 'polite');
    row.append(button, ' ', hint);
    input.after(row);

    /**
     * Toont een bewaarde uitslag (geldig, ongeldig of nog te controleren) met de datum.
     * @param {{ status: string, checkedAt: string|null }|null} saved De uitslag.
     * @returns {void}
     */
    function show(saved) {
      hint.textContent = '';
      if (!saved || !saved.status || !STATUS_TEXT[saved.status]) return;
      const date = formatDate(saved.checkedAt);
      hint.textContent = `${STATUS_TEXT[saved.status]}${date && saved.status !== 'onbereikbaar' ? ` (gecontroleerd op ${date})` : ''}${saved.status === 'geldig' ? '.' : ''}`;
    }

    /**
     * Controleert het ingevulde nummer, vult lege velden en toont wat VIES anders noemt.
     * @returns {Promise<void>}
     */
    async function check() {
      hint.textContent = '';
      const number = input.value.replace(/[\s.\-]/g, '');
      if (!number) return;
      button.disabled = true;
      try {
        const out = await lookup(number);
        if (out.status !== 'geldig') { show({ status: out.status, checkedAt: out.checkedAt }); return; }
        const given = { name: out.name, ...(out.parsed || {}) };
        const filled = [];
        const different = [];
        for (const field of fields) {
          const wanted = given[field.key];
          if (!wanted || !field.input) continue;
          if (!field.input.value.trim()) { field.input.value = wanted; field.input.dispatchEvent(new Event('input', { bubbles: true })); filled.push(field.label); } else if (!sameText(field.input.value, wanted)) different.push({ field, wanted });
        }
        const parts = [`${STATUS_TEXT.geldig} (gecontroleerd op ${formatDate(out.checkedAt) || 'vandaag'}).`];
        if (filled.length) parts.push(`Ingevuld uit VIES: ${filled.join(', ')}.`);
        if (!out.parsed || !out.parsed.street) { if (out.address) parts.push(`Adres volgens VIES: ${out.address.replace(/\n/g, ', ')}.`); }
        hint.textContent = parts.join(' ');
        if (different.length) {
          const note = document.createElement('span');
          note.textContent = ` VIES noemt: ${different.map((entry) => `${entry.field.label.toLowerCase()} ${entry.wanted}`).join('; ')}. `;
          const adopt = document.createElement('button');
          adopt.type = 'button';
          adopt.className = 'btn small';
          adopt.textContent = 'Overnemen uit VIES';
          adopt.addEventListener('click', () => {
            for (const entry of different) { entry.field.input.value = entry.wanted; entry.field.input.dispatchEvent(new Event('input', { bubbles: true })); }
            hint.textContent = 'Overgenomen uit VIES. Sla de wijziging op om het te bewaren.';
          });
          hint.append(note, adopt);
        }
      } catch (error) {
        hint.textContent = error.message;
      } finally {
        button.disabled = false;
      }
    }

    button.addEventListener('click', check);
    input.addEventListener('change', check);
    show(status);
    return { check, show };
  }

  root.AquatechVatCheck = { attach, formatDate };
}(window));
