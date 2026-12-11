// Webshopbestellingen (Verkoop): bestellingen bij leveranciers voor een klantorder (TAK-0022). Het blok in de geopende bestelling (status, concept
// aanpassen, goedkeuren en versturen, volgcode van de leverancier) en het overzicht in het tabblad Backorders. De server zet de concepten klaar;
// er gaat niets naar de leverancier zonder klik op "Goedkeuren en versturen" (API /api/purchase-orders/customer-orders en /api/purchase-orders/:id).
(function () {
  /**
   * Zoekt het eerste element bij een CSS-selector.
   * @param {string} selector CSS-selector.
   * @param {ParentNode} [scope] Waarbinnen gezocht wordt.
   * @returns {Element|null} Het element.
   */
  const $ = (selector, scope = document) => scope.querySelector(selector);
  /**
   * Maakt tekst veilig voor HTML.
   * @param {*} value De tekst.
   * @returns {string} De tekst met entiteiten.
   */
  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  /**
   * Datum en tijd in het Nederlands.
   * @param {string} iso Tijdstip als ISO-tekst.
   * @returns {string} Bijvoorbeeld "22 okt 2026 14:05".
   */
  const when = (iso) => (iso ? new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' }) : '');
  const DELIVERY_KINDS = [['klant', 'Adres van de klant (uit de bestelling)'], ['magazijn', 'Ons eigen magazijn'], ['anders', 'Een ander adres (bijvoorbeeld een doorstuurpartij)']];
  const state = { suppliers: null };
  /** Toont een melding; wordt door init vervangen door die van Beheer. */
  let toast = () => {};

  /**
   * Roept de API aan.
   * @param {string} path Pad onder api/purchase-orders.
   * @param {{ method?: string, body?: object }} [options] Methode en inhoud.
   * @returns {Promise<object>} Het antwoord; gooit een fout met de melding van de server.
   */
  async function api(path, { method = 'GET', body } = {}) {
    const res = await fetch(`../api/purchase-orders${path}`, {
      method, cache: 'no-store', headers: body === undefined ? {} : { 'Content-Type': 'application/json' }, body: body === undefined ? undefined : JSON.stringify(body),
    });
    const result = await res.json().catch(() => ({}));
    if (!res.ok) throw Object.assign(new Error(result.message || AquatechCommon.statusMessage(res.status)), { result });
    return result;
  }

  /**
   * De leveranciers met hun adres, voor de keuze van een ander afleveradres (eenmalig geladen).
   * @returns {Promise<object[]>} De leveranciers.
   */
  async function suppliers() {
    if (!state.suppliers) {
      const res = await fetch('../api/suppliers', { cache: 'no-store' });
      state.suppliers = res.ok ? (await res.json()).items || [] : [];
    }
    return state.suppliers;
  }

  /**
   * De status van een leveranciersbestelling in gewone woorden.
   * @param {object} supplierOrder De bestelling.
   * @returns {{ label: string, pill: string }} De tekst en de kleur van het label.
   */
  function statusOf(supplierOrder) {
    if (supplierOrder.status === 'concept') return { label: 'Concept', pill: 'nieuw' };
    if (supplierOrder.trackingCode) return { label: 'Track & trace ontvangen', pill: 'afgerond' };
    if (supplierOrder.status === 'ontvangen' || supplierOrder.status === 'deels_ontvangen') return { label: 'Ontvangen', pill: 'afgerond' };
    return { label: 'Verstuurd', pill: 'verzonden' };
  }

  /**
   * Het afleveradres als korte tekst.
   * @param {object|null} delivery Het adres.
   * @returns {string} Soort en adres.
   */
  function deliveryText(delivery) {
    if (!delivery) return 'onbekend';
    const kind = DELIVERY_KINDS.find(([key]) => key === delivery.kind);
    const place = [delivery.street, [delivery.postcode, delivery.city].filter(Boolean).join(' '), delivery.country && delivery.country !== 'NL' ? delivery.country : ''].filter(Boolean).join(', ');
    return `${kind ? kind[1].split(' (')[0] : ''}${place ? `: ${[delivery.name, place].filter(Boolean).join(', ')}` : ''}`;
  }

  /**
   * Tekent één leveranciersbestelling: een concept als formulier, een verstuurde bestelling als overzicht met volgcode.
   * @param {object} supplierOrder De bestelling met regels.
   * @param {object[]} supplierList De leveranciers (adressen voor een ander afleveradres).
   * @returns {string} De HTML.
   */
  function cardHtml(supplierOrder, supplierList) {
    const status = statusOf(supplierOrder);
    const head = `<h4>${esc(supplierOrder.number)} · ${esc(supplierOrder.supplierName)} <span class="pill ${status.pill}">${esc(status.label)}</span></h4>`;
    if (supplierOrder.status !== 'concept') {
      const mail = supplierOrder.mail.sentAt ? `Mail naar ${esc(supplierOrder.mail.sentTo)} (${esc(when(supplierOrder.mail.sentAt))})` : supplierOrder.mail.error ? `Mail niet verstuurd: ${esc(supplierOrder.mail.error)}` : 'Nog niet gemaild';
      const canTrack = supplierOrder.status === 'besteld';
      const trackingMail = supplierOrder.delivery && supplierOrder.delivery.kind === 'klant'
        ? (supplierOrder.trackingMailedAt ? `Klant gemaild (${esc(when(supplierOrder.trackingMailedAt))})` : 'De klant krijgt een mail zodra je de volgcode opslaat')
        : 'Levering niet naar de klant: geen mail naar de klant';
      return `<div class="card-form so-card" data-so="${esc(supplierOrder.id)}">${head}
        <p class="muted small">${supplierOrder.lines.map((line) => `${esc(line.qty)} × ${esc(line.name)} (${esc(line.code)})`).join(', ')}<br>Afleveren: ${esc(deliveryText(supplierOrder.delivery))}<br>${mail}</p>
        <p>${canTrack ? `<label>Volgcode van de leverancier <input class="so-tracking" maxlength="60" value="${esc(supplierOrder.trackingCode)}" placeholder="Volgcode"></label> <button class="btn so-track-save" type="button">Volgcode opslaan</button>` : (supplierOrder.trackingCode ? `Volgcode: <b>${esc(supplierOrder.trackingCode)}</b>` : '')}
        <span class="muted small">${trackingMail}</span></p>
        ${!supplierOrder.mail.sentAt && supplierOrder.status === 'besteld' ? '<p><button class="btn so-resend" type="button">Mail opnieuw versturen</button></p>' : ''}
        <div class="err" role="alert"></div></div>`;
    }
    const delivery = supplierOrder.delivery || { kind: 'klant' };
    const lines = supplierOrder.lines.map((line, index) => `<tr data-line="${index}" data-item="${esc(line.itemId)}" data-cost="${line.unitCost == null ? '' : esc(line.unitCost)}" data-sku="${esc(line.supplierSku)}"><td>${esc(line.name)}<span class="sub">${esc(line.code)}${line.supplierSku ? ` · leverancier: ${esc(line.supplierSku)}` : ''}</span></td>
      <td class="num"><input class="so-qty" type="number" min="0.001" step="any" value="${esc(line.qty)}" aria-label="Aantal ${esc(line.name)}"></td><td class="num"><button class="btn small danger so-drop" type="button">Weghalen</button></td></tr>`).join('');
    const other = delivery.kind === 'anders';
    return `<div class="card-form so-card" data-so="${esc(supplierOrder.id)}" data-supplier="${esc(supplierOrder.supplierId)}">${head}
      <div class="tablewrap"><table class="grid"><thead><tr><th>Artikel</th><th class="num">Aantal</th><th></th></tr></thead><tbody>${lines}</tbody></table></div>
      <div class="form-grid">
        <label>Afleveradres<select class="so-kind">${DELIVERY_KINDS.map(([key, label]) => `<option value="${key}"${delivery.kind === key ? ' selected' : ''}>${esc(label)}</option>`).join('')}</select></label>
        <label class="so-pick"${other ? '' : ' hidden'}>Leveranciersadres overnemen<select class="so-pick-select"><option value="">Kies…</option>${supplierList.filter((entry) => entry.street && entry.city).map((entry) => `<option value="${esc(entry.id)}">${esc(entry.name)}</option>`).join('')}</select></label>
        <fieldset class="so-address full"${other ? '' : ' hidden'}><div class="form-grid cols-4">
          <label>Naam<input class="so-name" maxlength="120" value="${esc(delivery.name || '')}"></label><label>Straat en nummer<input class="so-street" maxlength="120" value="${esc(delivery.street || '')}"></label>
          <label>Postcode<input class="so-postcode" maxlength="12" value="${esc(delivery.postcode || '')}"></label><label>Plaats<input class="so-city" maxlength="80" value="${esc(delivery.city || '')}"></label>
          <label>Land (code)<input class="so-country" maxlength="2" value="${esc(delivery.country || 'NL')}"></label></div></fieldset>
        <p class="muted small full so-current">${other ? '' : esc(deliveryText(supplierOrder.delivery))}</p>
        <label class="full">Opmerking voor de leverancier<textarea class="so-notes" rows="2" maxlength="2000">${esc(supplierOrder.notes || '')}</textarea></label>
      </div>
      <div class="form-actions"><button class="btn so-save" type="button">Opslaan</button> <button class="btn primary so-approve" type="button">Goedkeuren en versturen</button> <button class="btn danger so-cancel" type="button">Annuleren</button></div>
      <div class="err" role="alert"></div></div>`;
  }

  /**
   * Leest het formulier van een concept en maakt er de inhoud van de PUT van.
   * @param {Element} card Het blok van de bestelling.
   * @returns {object} supplierId, notes, regels en afleveradres.
   */
  function bodyOf(card) {
    const kind = $('.so-kind', card).value;
    return {
      supplierId: card.dataset.supplier, notes: $('.so-notes', card).value,
      lines: [...card.querySelectorAll('tr[data-line]')].map((row) => ({ itemId: row.dataset.item, qty: Number($('.so-qty', row).value), unitCost: row.dataset.cost === '' ? null : Number(row.dataset.cost), supplierSku: row.dataset.sku })),
      delivery: kind === 'anders'
        ? { kind, name: $('.so-name', card).value, street: $('.so-street', card).value, postcode: $('.so-postcode', card).value, city: $('.so-city', card).value, country: $('.so-country', card).value }
        : { kind },
    };
  }

  /**
   * Koppelt de knoppen van één blok.
   * @param {Element} card Het blok van de bestelling.
   * @param {object[]} supplierList De leveranciers.
   * @param {Function} reload Haalt het blok opnieuw op.
   * @returns {void}
   */
  function wire(card, supplierList, reload) {
    const id = card.dataset.so;
    const errorBox = $('.err', card);
    /**
     * Voert een actie uit en toont een fout bij het blok.
     * @param {Function} action De actie.
     * @param {string} [message] Melding bij succes.
     * @returns {Promise<void>}
     */
    const run = async (action, message) => {
      errorBox.textContent = '';
      try { await action(); if (message) toast(message); await reload(); } catch (error) { errorBox.textContent = error.message; if (error.result && error.result.order) await reload(); }
    };
    const kind = $('.so-kind', card);
    if (kind) {
      /** Toont de adresvelden alleen bij een ander adres. */
      kind.onchange = () => {
        const other = kind.value === 'anders';
        $('.so-address', card).hidden = !other;
        $('.so-pick', card).hidden = !other;
        $('.so-current', card).hidden = other;
      };
      /**
       * Neemt het adres van de gekozen leverancier over.
       * @param {Event} event De keuze.
       * @returns {void}
       */
      $('.so-pick-select', card).onchange = (event) => {
        const supplier = supplierList.find((entry) => entry.id === event.target.value);
        if (!supplier) return;
        $('.so-name', card).value = supplier.name || '';
        $('.so-street', card).value = supplier.street || '';
        $('.so-postcode', card).value = supplier.postalCode || '';
        $('.so-city', card).value = supplier.city || '';
        $('.so-country', card).value = (supplier.country || 'NL').slice(0, 2).toUpperCase();
      };
      /**
       * Haalt een regel uit het concept (pas bij Opslaan definitief).
       * @param {Event} event De klik.
       * @returns {void}
       */
      const dropLine = (event) => { event.target.closest('tr').remove(); };
      card.querySelectorAll('.so-drop').forEach((button) => { button.onclick = dropLine; });
      /**
       * Bewaart het concept.
       * @returns {Promise<void>}
       */
      const saveDraft = () => run(() => api(`/${encodeURIComponent(id)}`, { method: 'PUT', body: bodyOf(card) }), 'Concept bewaard');
      $('.so-save', card).onclick = saveDraft;
      /**
       * Bewaart, vraagt bevestiging met het adres van de leverancier en verstuurt.
       * @returns {Promise<void>}
       */
      const approve = () => run(async () => {
        await api(`/${encodeURIComponent(id)}`, { method: 'PUT', body: bodyOf(card) });
        const draft = await api(`/${encodeURIComponent(id)}/mail-draft`);
        if (draft.problem && !draft.canSend) throw new Error(draft.problem);
        if (!confirm(`Bestelling goedkeuren en met de PDF mailen naar ${draft.to || 'de leverancier'}?`)) throw new Error('Niet verstuurd; het concept staat nog klaar.');
        await api(`/${encodeURIComponent(id)}/approve-send`, { method: 'POST', body: { to: draft.to || undefined } });
      }, 'Bestelling verstuurd naar de leverancier');
      $('.so-approve', card).onclick = approve;
      /**
       * Annuleert het concept.
       * @returns {Promise<void>}
       */
      const cancelDraft = async () => { if (confirm('Dit concept annuleren?')) await run(() => api(`/${encodeURIComponent(id)}/cancel`, { method: 'POST' }), 'Concept geannuleerd'); };
      $('.so-cancel', card).onclick = cancelDraft;
      return;
    }
    const save = $('.so-track-save', card);
    if (save) {
      /**
       * Bewaart de volgcode; de klant krijgt een mail als de bestelling naar de klant gaat.
       * @returns {Promise<void>}
       */
      const saveTracking = () => run(async () => {
        const out = await api(`/${encodeURIComponent(id)}/tracking`, { method: 'POST', body: { trackingCode: $('.so-tracking', card).value } });
        if (out.trackingMail) toast(out.trackingMail.sent ? 'Volgcode bewaard en naar de klant gemaild' : `Volgcode bewaard, maar de klant is niet gemaild: ${out.trackingMail.error}`, !out.trackingMail.sent);
        else toast('Volgcode bewaard');
      });
      save.onclick = saveTracking;
    }
    const resend = $('.so-resend', card);
    if (resend) {
      /**
       * Verstuurt de mail opnieuw als het eerder mislukte.
       * @returns {Promise<void>}
       */
      const resendMail = () => run(() => api(`/${encodeURIComponent(id)}/send`, { method: 'POST', body: {} }), 'Mail verstuurd');
      resend.onclick = resendMail;
    }
  }

  /**
   * Tekent het blok Bestelling bij leverancier in de geopende klantbestelling, met de knop die een concept aanmaakt als er nog geen is.
   * @param {Element} box Het blok in het detail.
   * @param {string} webOrderId Id van de klantbestelling.
   * @returns {Promise<void>}
   */
  async function mount(box, webOrderId) {
    /**
     * Haalt de bestellingen op en tekent het blok opnieuw.
     * @returns {Promise<void>}
     */
    async function reload() {
      try {
        const [list, supplierList] = await Promise.all([api(`/customer-orders?webOrderId=${encodeURIComponent(webOrderId)}`), suppliers()]);
        box.innerHTML = `<h3>Bestelling bij leverancier</h3>${list.items.length ? '' : '<p class="muted small">Nog geen bestelling bij een leverancier voor deze klantorder.</p>'}${list.items.map((entry) => cardHtml(entry, supplierList)).join('')}
          <p><button class="btn" type="button" id="so-generate">Bestelling naar leverancier</button> <span class="muted small">Zet een concept klaar voor artikelen met "Laten leveren door leverancier"; er wordt niets verstuurd zonder goedkeuring.</span></p><div class="err" role="alert" id="so-generate-error"></div>`;
        box.querySelectorAll('.so-card').forEach((card) => wire(card, supplierList, reload));
        /** Maakt het concept aan als het er nog niet is. */
        $('#so-generate', box).onclick = async () => {
          try {
            const out = await api('/customer-orders/generate', { method: 'POST', body: { webOrderId } });
            toast(out.created.length ? `${out.created.length} concept(en) klaargezet` : out.existing.length ? 'Er staat al een bestelling klaar' : 'Geen artikel in deze bestelling dat de leverancier levert. Zet het vinkje "Laten leveren door leverancier" bij het artikel aan.', !out.created.length && !out.existing.length);
            await reload();
          } catch (error) { $('#so-generate-error', box).textContent = error.message; }
        };
      } catch (error) {
        box.innerHTML = `<h3>Bestelling bij leverancier</h3><p class="err">Kan de bestellingen niet laden (${esc(error.message)}).</p>`;
      }
    }
    await reload();
  }

  /**
   * Haalt het overzicht voor het tabblad Backorders op en tekent het.
   * @returns {Promise<void>}
   */
  async function loadList() {
    const table = $('#so-table');
    if (!table) return;
    try {
      const out = await api('/customer-orders');
      const statusFilter = $('#so-status').value;
      const rows = out.items.filter((entry) => !statusFilter || statusOf(entry).label === statusFilter);
      table.innerHTML = !rows.length ? '<tbody><tr><td class="empty">Geen bestellingen bij leveranciers voor klantorders.</td></tr></tbody>'
        : `<thead><tr><th>Klantorder</th><th>Klant</th><th>Leverancier</th><th class="num">Regels</th><th>Afleveren</th><th>Status</th><th>Volgcode</th></tr></thead><tbody>${rows.map((entry) => {
          const status = statusOf(entry);
          return `<tr><td><a href="?id=${encodeURIComponent(entry.webOrderId)}#bestellingen">${esc(entry.webOrderNumber)}</a><span class="sub">${esc(entry.number)}</span></td><td>${esc(entry.customerName)}</td><td>${esc(entry.supplierName)}</td><td class="num">${entry.lineCount}</td><td>${esc(deliveryText(entry.delivery))}</td><td><span class="pill ${status.pill}">${esc(status.label)}</span></td><td>${esc(entry.trackingCode)}</td></tr>`;
        }).join('')}</tbody>`;
    } catch (error) {
      table.innerHTML = `<tbody><tr><td class="empty">Kan de bestellingen bij leveranciers niet laden (${esc(error.message)}).</td></tr></tbody>`;
    }
  }

  /**
   * Koppelt het filter van het overzicht (één keer, door Beheer).
   * @param {{ toast: Function }} options De melding van Beheer.
   * @returns {void}
   */
  function init(options) {
    toast = options.toast || toast;
    /** Filtert het overzicht op status. */
    $('#so-status').onchange = () => { loadList(); };
  }

  window.BeheerSupplierOrders = { init, mount, loadList };
})();
