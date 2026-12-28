/* Applicatielogica: status, stappen, panelen, opslaan/laden en export. */
export function install(window) {
  'use strict';

  const Geo = window.Geo;
  const Catalog = window.Catalog;
  const Hydraulics = window.Hydraulics;
  const Sim = window.Simulation;
  const BOM = window.BOM;

  // Per omgeving (live/test) een eigen lokaal concept, zie shared/env.js.
  // Tekenen zonder account (beregening/?tekenen, knop op de inlogpagina): het
  // plan blijft in deze browser (eigen opslag) tot het wordt ingediend.
  const PARAMS = new URLSearchParams(location.search);
  const ANON = PARAMS.has('tekenen');
  const STORAGE_KEY = `aquatech-beregeningsplanner-v1${window.AquatechEnv ? window.AquatechEnv.storageSuffix() : ''}${ANON ? '-tekenen' : ''}`;
  const MAX_UNDO_IMAGES = 4; // backgrounds kept in memory for undo; each can be a few MB
  const ANON_STORAGE_KEY = `aquatech-beregeningsplanner-v1${window.AquatechEnv ? window.AquatechEnv.storageSuffix() : ''}-tekenen`;
  const LEGEND_KEY = 'aquatech-legenda-open';
  const REVIEW_LABEL = { concept: 'Concept', ter_controle: 'Ter controle', goedgekeurd: 'Goedgekeurd' };
  /**
   * Zoekt het eerste element bij een CSS-selector.
   * @param {string} selector CSS-selector
   * @param {ParentNode} root waarin gezocht wordt
   * @returns {Element|null} het element
   */
  const $ = (selector, root = document) => root.querySelector(selector);
  /**
   * Maakt tekst veilig voor gebruik in HTML.
   * @param {*} value de tekst
   * @returns {string} de tekst met &, <, >, " en ' als entiteit
   */
  const escapeHtml = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  /**
   * Getal in Nederlandse notatie, of een streepje als er geen getal is.
   * @param {number} value het getal
   * @param {number} decimals aantal decimalen
   * @returns {string} de tekst
   */
  const formatNumber = (value, decimals = 1) => (value == null || !isFinite(value) ? '–' : Number(value).toLocaleString('nl-NL', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }));
  /**
   * Bedrag in euro's met twee decimalen.
   * @param {number} value het bedrag
   * @returns {string} de tekst
   */
  const formatEuro = (value) => `€ ${formatNumber(value, 2)}`;

  const STEPS = [
    { id: 'project', title: 'Project & ondergrond' },
    { id: 'areas', title: 'Gebieden tekenen' },
    { id: 'system', title: 'Systeemelementen' },
    { id: 'sprinklers', title: 'Sproeiers' },
    { id: 'zones', title: 'Zones & leidingen' },
    { id: 'bom', title: 'Stuklijst & export' },
  ];

  // Names of the areas for a visitor on a phone, in the order of the chips (Melding: TAK-0550).
  const GUEST_AREAS = { lawn: 'Gazon', bed: 'Border', hedge: 'Haag', dry: 'Huis of terras', planter: 'Plantenbak' };

  const TYPE_PLURAL = { rotator: 'rotators', spray: 'sproeiers', rotor: 'turbines', strip: 'strooksproeiers' };

  /**
   * Een leeg plan met de standaardinstellingen.
   * @returns {object} de planstand
   */
  function emptyState() {
    return {
      version: 1,
      meta: { name: 'Nieuw beregeningsplan', customer: '', address: '' },
      settings: { pressure: 3.5, flow: 2.0, level: 'expert', targetMm: 20, sessions: 3, sprinklerType: 'auto', radius: null,
        methods: { bed: 'dripline', hedge: 'dripline', planter: 'drippers' }, bedSprinklerType: 'spray' },
      background: null,
      areas: [],
      elements: [],
      sprinklers: [],
      zones: [],
      calc: null,
      // Id van het plan in "Mijn plannen" op de server (null = nog niet bewaard).
      serverId: null,
      // Revision of the plan on the server this drawing is based on; the server refuses an older one (TAK-0384).
      serverRevision: null,
    };
  }

  // Een plan komt ook uit een bestand, de server of een ingediende tekening:
  // nooit zomaar vertrouwen. Tekst blijft tekst, getallen zijn eindige getallen
  // binnen een redelijk bereik, en coördinaten liggen binnen een paar
  // kilometer (anders lopen raster en berekeningen vast).
  const MAX_COORDINATE_M = 5000;

  /**
   * Een eindig getal binnen [min, max], anders de standaardwaarde.
   * @param {*} value De invoer.
   * @param {number} min Ondergrens.
   * @param {number} max Bovengrens.
   * @param {*} fallback Waarde bij ongeldige invoer.
   * @returns {*} Het getal, of fallback.
   */
  function finiteIn(value, min, max, fallback) {
    const number = typeof value === 'number' ? value : typeof value === 'string' && value.trim() ? Number(value) : NaN;
    return Number.isFinite(number) && number >= min && number <= max ? number : fallback;
  }

  /**
   * Of een punt eindige coördinaten binnen het toegestane bereik heeft.
   * @param {*} point Het punt ({ x, y }).
   * @returns {boolean} true als het punt bruikbaar is.
   */
  const validPoint = (point) => Boolean(point) && finiteIn(point.x, -MAX_COORDINATE_M, MAX_COORDINATE_M, null) !== null
    && finiteIn(point.y, -MAX_COORDINATE_M, MAX_COORDINATE_M, null) !== null;

  // Id's en kleuren uit een plan komen ook van klanten en bezoekers: alleen deze vormen komen in de pagina.
  const SAFE_ID = /^[A-Za-z0-9_-]{1,64}$/;
  const SAFE_COLOR = /^#[0-9a-fA-F]{3,8}$/;

  /**
   * Schoont plangegevens op vóór gebruik: tekstvelden in meta als tekst,
   * getallen in de instellingen en de ondergrond binnen hun bereik, geen
   * onderdelen met ongeldige coördinaten en elke zone maar één keer.
   * @param {object} data De plangegevens (bestand, server of lokaal concept).
   * @returns {object} Een opgeschoonde kopie.
   */
  function sanitizePlan(data) {
    const base = emptyState();
    const source = data && typeof data === 'object' ? data : {};
    const meta = { ...base.meta };
    for (const [key, value] of Object.entries(source.meta && typeof source.meta === 'object' ? source.meta : {})) {
      if (typeof value === 'string') meta[key] = value.slice(0, 500);
      else if (typeof value === 'number' || typeof value === 'boolean') meta[key] = value;
    }
    const settings = { ...base.settings, ...(source.settings && typeof source.settings === 'object' ? source.settings : {}) };
    settings.pressure = finiteIn(settings.pressure, 0.5, 15, base.settings.pressure);
    settings.flow = finiteIn(settings.flow, 0.1, 50, base.settings.flow);
    settings.targetMm = finiteIn(settings.targetMm, 1, 200, base.settings.targetMm);
    settings.sessions = finiteIn(settings.sessions, 1, 21, base.settings.sessions);
    settings.radius = finiteIn(settings.radius, 0.5, 40, null);
    if (settings.wandTol !== undefined) settings.wandTol = finiteIn(settings.wandTol, 0, 255, undefined);
    let background = source.background && typeof source.background === 'object' ? { ...source.background } : null;
    if (background) {
      background.x = finiteIn(background.x, -MAX_COORDINATE_M, MAX_COORDINATE_M, 0);
      background.y = finiteIn(background.y, -MAX_COORDINATE_M, MAX_COORDINATE_M, 0);
      background.scale = finiteIn(background.scale, 1e-6, 100, null);
      background.opacity = finiteIn(background.opacity, 0.1, 1, 0.6);
      if (typeof background.dataUrl !== 'string' || !background.scale) background = null;
    }
    /**
     * Alleen objecten uit een lijst; een naam die geen tekst is wordt leeg.
     * @param {*} value De lijst uit het plan.
     * @returns {object[]} De onderdelen.
     */
    const list = (value) => (Array.isArray(value) ? value.filter((item) => item && typeof item === 'object')
      .map((item) => {
        const clean = item.name === undefined || typeof item.name === 'string' ? { ...item } : { ...item, name: '' };
        if (clean.id !== undefined && !SAFE_ID.test(String(clean.id))) clean.id = Geo.uid('x');
        if (clean.color !== undefined && !SAFE_COLOR.test(String(clean.color))) clean.color = '#888888';
        return clean;
      }) : []);
    const seenZones = new Set();
    return {
      ...source,
      meta,
      settings,
      background,
      areas: list(source.areas).filter((area) => Array.isArray(area.pts) && area.pts.every(validPoint)),
      elements: list(source.elements).filter(validPoint),
      sprinklers: list(source.sprinklers).filter(validPoint),
      zones: list(source.zones).filter((zone) => {
        if (seenZones.has(zone.id)) return false;
        seenZones.add(zone.id);
        return true;
      }),
    };
  }

  /**
   * JSON text with sorted keys: PostgreSQL gives the keys of a stored plan back in another order.
   * @param {*} value The value.
   * @returns {string} The text.
   */
  const sortedJson = (value) => JSON.stringify(value, (key, part) => (part && typeof part === 'object' && !Array.isArray(part)
    ? Object.fromEntries(Object.entries(part).sort(([left], [right]) => (left < right ? -1 : 1))) : part));

  /**
   * Which own articles the planner uses, for below the parts list.
   * @param {number} known how many the planner knows
   * @param {number} unknown how many have a code the planner does not know
   * @returns {string} the sentence
   */
  function ownArticlesText(known, unknown) {
    if (!known) return 'Geen van je artikelen heeft een code die de planner kent. Daarom staat er niets in de stuklijst. Koppel je codes in Beheer > Sproeiers of geef een artikel de code van het ontbrekende onderdeel.';
    const used = known === 1 ? 'De planner gebruikt alleen 1 artikel uit je eigen assortiment (Artikelen en webshop).' : `De planner gebruikt alleen de ${known} artikelen uit je eigen assortiment die hij kent (Artikelen en webshop).`;
    if (!unknown) return used;
    return `${used} ${unknown === 1 ? '1 artikel heeft een code die de planner niet kent en wordt' : `${unknown} artikelen hebben een code die de planner niet kent en worden`} niet gebruikt.`;
  }

  /**
   * The drawing of a plan as text, to see whether two copies are the same (without background, calculation and ids of the server).
   * @param {object} data The plan data.
   * @returns {string} The text.
   */
  function drawingText(data) {
    const { areas, elements, sprinklers, zones, settings, meta } = sanitizePlan(data);
    return sortedJson({ areas, elements, sprinklers, zones, settings, meta });
  }

  /**
   * Is the plan here the same as the one on the server, background included?
   * @param {object} own The plan state here.
   * @param {object} stored The plan data of the server.
   * @returns {boolean} True when nothing differs.
   */
  function samePlan(own, stored) {
    const background = (data) => sortedJson(sanitizePlan(data).background);
    // Left out here for lack of room in the browser: the server kept its own.
    const leftOut = Boolean(own.backgroundLeftOut) && !own.background;
    return drawingText(own) === drawingText(stored) && (leftOut || background(own) === background(stored));
  }

  /** Try a failed save again after this many milliseconds. */
  const RETRY_MS = 30000;

  /** Switching to another plan waits at most this many milliseconds for the save, then the user decides. */
  const LEAVE_WAIT_MS = 10000;

  const App = {
    state: emptyState(),
    // Plans (state objects) with changes the server does not have yet. Per object, because a save that is still
    // running belongs to the plan it started with, also when another plan is open by then.
    _unsaved: new WeakSet(),
    // Per plan the saves without an answer since the last one that got through: the server may have any of them, and
    // then the next save is refused (409).
    _unanswered: new WeakMap(),
    /** Backgrounds that undo can put back, by key (see _keepImage). */
    _images: new Map(),
    /** Per plan state the background the server has, as text (see _backgroundText). */
    _storedBackground: new WeakMap(),
    get _syncPending() { return this._unsaved.has(this.state); },
    step: 0,
    undoStack: [],
    redoStack: [],
    editor: null,
    sim: null,

    /** Start de planner: editor, opgeslagen concept, knoppen, stappen, achtergrond, rechten en een plan uit de URL. */
    init() {
      this.editor = new window.Editor($('#canvas'), this);
      this._load();
      this._bindGlobal();
      this.renderSteps();
      this.showStep(this.step);
      this.recalc();
      this.refreshBackground().then(() => this.editor.fit());
      this.refreshAiStatus();
      // Zonder account geen AI-herkenning en geen webshopprijzen (lokale herkenning werkt wel).
      if (window.ShopCatalog && !ANON) {
        window.ShopCatalog.load().then((info) => {
          if (!info && !window.ShopCatalog.library) return;
          this.recalc();
          if (['bom', 'sprinklers'].includes(STEPS[this.step].id)) this.renderStepPanel();
        });
      }
      // Zonder account: assortiment en prijzen voor de prijsindicatie en het bestellen (api/public/planner-catalog).
      if (window.ShopCatalog && ANON) {
        this.publicCatalog = window.ShopCatalog.loadPublic(PARAMS.get('org') || '').then((info) => {
          if (!info) return;
          this.recalc();
          if (['bom', 'sprinklers'].includes(STEPS[this.step].id)) this.renderStepPanel();
          if (this.guest) this.guest.refresh();
        });
      }
      const draft = this._pendingDraft;
      const ready = this._loadRights().then(() => this._restoreOwnedDraft()).then(() => this._adoptAnonymousDraft()).then(() => { this._initReview(); });
      this._loadShop();
      // A draft the server does not have (completely) comes back first; the plan of the URL then asks before it takes its place.
      if (draft && (draft.unsaved !== false || !draft.serverId)) ready.catch(() => {}).then(() => this._openFromUrl());
      else this._openFromUrl();
      // A phone or tablet that closes or leaves the page only gives pagehide.
      for (const event of ['beforeunload', 'pagehide']) window.addEventListener(event, () => this._flushSync());
    },

    // ---------- Status & undo ----------
    /**
     * Momentopname van het plan (zonder berekening) voor ongedaan maken. Van de ondergrond alleen plaats en schaal.
     * @returns {string} het plan als JSON
     */
    snapshot() {
      const { areas, elements, sprinklers, zones, settings, meta, background } = this.state;
      if (background) this._keepImage(background);
      const placement = background && { image: this._imageKey(background), x: background.x, y: background.y, scale: background.scale };
      return JSON.stringify({ areas, elements, sprinklers, zones, settings, meta, placement });
    },
    /**
     * Recognises the image of a background without keeping it: its length and its last characters.
     * @param {object} background The background.
     * @returns {string} The key.
     */
    _imageKey(background) {
      return `${background.dataUrl.length}:${background.dataUrl.slice(-64)}`;
    },
    /**
     * Keeps a background for undo, at most the last few: a step only holds its key and place.
     * @param {object} background The background.
     */
    _keepImage(background) {
      const key = this._imageKey(background);
      this._images.delete(key);
      this._images.set(key, { ...background });
      if (this._images.size > MAX_UNDO_IMAGES) this._images.delete(this._images.keys().next().value);
    },
    /** Bewaart de huidige stand voor ongedaan maken (maximaal 80 stappen) en wist opnieuw doen. */
    checkpoint() {
      this.undoStack.push(this.snapshot());
      if (this.undoStack.length > 80) this.undoStack.shift();
      this.redoStack = [];
    },
    /**
     * Zet een momentopname terug.
     * @param {string} json momentopname uit snapshot()
     */
    _restore(json) {
      const { placement, ...drawing } = JSON.parse(json);
      Object.assign(this.state, drawing);
      const background = this.state.background;
      const image = background ? this._imageKey(background) : null;
      if (placement && image === placement.image) {
        Object.assign(background, { x: placement.x, y: placement.y, scale: placement.scale });
      } else if (!placement ? background : this._images.has(placement.image)) {
        // The background itself was loaded, replaced or removed in this step.
        this.state.background = placement ? { ...this._images.get(placement.image), x: placement.x, y: placement.y, scale: placement.scale } : null;
        this._forgetRecognition();
        this.refreshBackground();
      }
      this.editor.selection = null;
      this.commit();
    },
    /** Forgets the undo steps: they belong to the plan that was open before. */
    _clearHistory() {
      this.undoStack = [];
      this.redoStack = [];
      this._images.clear();
    },
    /** Maakt de laatste wijziging ongedaan. */
    undo() {
      if (!this.undoStack.length) return;
      this.redoStack.push(this.snapshot());
      this._restore(this.undoStack.pop());
      this.toast('Ongedaan gemaakt');
    },
    /** Voert de laatst ongedaan gemaakte wijziging opnieuw uit. */
    redo() {
      if (!this.redoStack.length) return;
      this.undoStack.push(this.snapshot());
      this._restore(this.redoStack.pop());
    },
    /** Markeert de berekening als verouderd (tijdens slepen). */
    invalidate() {
      this.state.calc = null;
    },
    /**
     * Na elke wijziging: herberekenen, opslaan en UI verversen.
     * @param {boolean} save ook opslaan (lokaal en op de server)
     */
    commit(save = true) {
      this.recalc();
      if (save) this._save();
      this.onSelectionChanged();
      this.renderStepPanel();
      this.editor.render();
    },
    /** Berekent zones en leidingen opnieuw, en de neerslagkaart als die aan staat. */
    recalc() {
      const planState = this.state;
      if (planState.zones.length) Hydraulics.calculate(planState); else planState.calc = null;
      if (this.editor.layers.heatmap) this.updateHeat();
      this.renderWarnings();
    },
    /** Berekent de neerslagkaart; de celgrootte volgt de oppervlakte van het gazon. */
    updateHeat() {
      const planState = this.state;
      const lawnArea = planState.areas.filter((area) => area.type === 'lawn').reduce((sum, area) => sum + Geo.netArea(area, planState.areas), 0);
      const cell = Math.max(0.15, Math.min(0.5, Math.sqrt((lawnArea * 2 + 50) / 120000)));
      const sim = planState.sprinklers.length ? Sim.simulate(planState, cell) : null;
      this.sim = sim;
      this.editor.heat = sim ? { sim, canvas: Sim.toCanvas(sim) } : null;
    },

    /** Plant de opslag op de server in en bewaart het plan lokaal; in die volgorde, want de lokale kopie onthoudt of de server hem nog mist. */
    _save() {
      this._scheduleSync();
      this._saveLocal();
    },
    /**
     * Bewaart het concept in deze browser, met de eigenaar erbij (wie er was
     * ingelogd), zodat een volgende gebruiker van de browser het niet te zien krijgt.
     */
    _saveLocal() {
      if (this._pendingDraft) return; // eerst kijken of het bewaarde concept van deze gebruiker is
      const owner = this._owner || undefined;
      const unsaved = this._syncPending || this._syncing === this.state;
      const leftOut = Boolean(this.state.backgroundLeftOut) && !this.state.background;
      try {
        const data = { ...this.state, calc: null, step: this.step, owner, unsaved, backgroundLeftOut: leftOut };
        localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
      } catch (error) {
        // Opslag vol (bijv. grote achtergrond) of geblokkeerd: zonder achtergrond proberen
        try {
          localStorage.setItem(STORAGE_KEY, JSON.stringify({ ...this.state, calc: null, background: null, step: this.step, owner, unsaved, backgroundLeftOut: leftOut || Boolean(this.state.background) }));
        } catch (retryError) { /* negeren */ }
      }
    },
    /**
     * Leest het concept uit deze browser. Op de server wacht het tot api/me
     * bekend is (_restoreOwnedDraft); een concept zonder eigenaar (oude
     * versie) wordt daar gewist. Alleen via file:// en bij ?tekenen meteen.
     */
    _load() {
      try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (!raw) return;
        const data = JSON.parse(raw);
        if (data && !ANON && location.protocol !== 'file:') {
          this._pendingDraft = data;
          return;
        }
        this._apply(data);
        this.step = Math.min(STEPS.length - 1, data.step || 0);
      } catch (error) { /* negeren */ }
    },
    /**
     * Na api/me: het bewaarde concept alleen tonen als het van deze gebruiker
     * (en omgeving) is; van iemand anders wordt het gewist. Van een plan dat al op de server staat eerst de stand
     * daar ophalen: is die nieuwer, dan komt die in beeld en wordt hij nooit ongevraagd overschreven (TAK-0384).
     * @returns {Promise<void>} klaar na tonen
     */
    async _restoreOwnedDraft() {
      const draft = this._pendingDraft;
      // api/me niet gelukt (geen verbinding): niet tonen en niet overschrijven.
      if (!draft || !this.me) return;
      if (!this._owner || draft.owner !== this._owner) {
        this._pendingDraft = null;
        try { localStorage.removeItem(STORAGE_KEY); } catch (error) { /* geen opslag */ }
        return;
      }
      const stored = draft.serverId ? await this._fetchPlan(draft.serverId) : null;
      this._pendingDraft = null;
      // Intussen een ander plan geopend (?plan=, kopie of bestand) of al begonnen met tekenen: dat gaat voor.
      const current = this.state;
      if (current.serverId || current.areas.length || current.sprinklers.length) return;
      const { unsaved, ...data } = draft;
      let changed = unsaved !== false;
      let conflict = false;
      if (stored) {
        // The browser had no room for the background: the one on the server is the only copy.
        if (data.backgroundLeftOut) Object.assign(data, { background: stored.data.background || null, backgroundLeftOut: false });
        const same = drawingText(data) === drawingText(stored.data);
        if (same || data.serverRevision === stored.revision) {
          data.serverRevision = stored.revision;
          // The same drawing: only a background the server does not have still has to go there.
          if (same && unsaved !== true) changed = Boolean(data.background) && !stored.data.background;
        } else if (unsaved === false) {
          this._showServerPlan(stored);
          return;
        } else conflict = true;
      }
      this._apply(data);
      this._clearHistory();
      if (stored) {
        this.review = stored.review || null;
        this._storedBackground.set(this.state, this._backgroundText(sanitizePlan(stored.data).background));
      }
      if (changed) this._unsaved.add(this.state);
      this.step = Math.min(STEPS.length - 1, draft.step || 0);
      this.editor.selection = null;
      this.editor.bgImg = null;
      this.renderSteps();
      this.showStep(this.step);
      this.recalc();
      this.editor.render();
      this.refreshBackground().then(() => this.editor.fit());
      if (conflict) await this._resolveConflict(this.state, stored);
      else if (changed) this._scheduleSync();
    },
    /**
     * Haalt een plan van de server.
     * @param {string} id id van het plan
     * @returns {Promise<object|null>} het plan, of null als dat niet lukt (geen verbinding, verwijderd)
     */
    async _fetchPlan(id) {
      try {
        const res = await fetch(`api/plans/${encodeURIComponent(id)}`, { cache: 'no-store' });
        return res.ok ? await res.json() : null;
      } catch (error) {
        return null;
      }
    },
    /**
     * Het plan is op een ander apparaat of door iemand anders gewijzigd terwijl hier ook wijzigingen staan: de
     * gebruiker kiest. Beide keuzes laten de versie op de server staan.
     * @param {object} planState de planstand met de eigen wijzigingen
     * @param {object|null} stored het plan van de server, als dat al is opgehaald
     * @returns {Promise<boolean>} true als de eigen wijzigingen bewaard zijn of bewust vervallen
     */
    async _resolveConflict(planState, stored = null) {
      const current = stored || await this._fetchPlan(planState.serverId);
      // The change on the server was our own save, whose answer never arrived: go on from there.
      const same = Boolean(current) && samePlan(planState, current.data);
      const sent = this._unanswered.get(planState) || [];
      if (same || (current && sent.some(({ text, ...rest }) => samePlan({ ...JSON.parse(text), ...rest }, current.data)))) {
        planState.serverRevision = current.revision;
        this._unanswered.delete(planState);
        if (planState === this.state && current.review) { this.review = current.review; this._renderReview(); }
        if (!same) return this._syncPlan(planState);
        this._unsaved.delete(planState);
        this._syncError = null;
        return true;
      }
      this._conflictOpen = true;
      if (this._leaveWait) this._leaveWait.stop();
      // Closing the question keeps the own version: nothing is lost that way.
      const keep = planState !== this.state || !(await AquatechCommon.askConfirm({
        title: 'Plan is ergens anders gewijzigd',
        text: `"${planState.meta.name}" is intussen ergens anders gewijzigd. Als je de nieuwste versie opent, vervallen jouw wijzigingen.`,
        cancel: 'Mijn versie als kopie bewaren',
        confirm: 'Nieuwste versie openen',
        danger: true,
      }));
      this._conflictOpen = false;
      if (this._leaveWait) this._leaveWait.start();
      const open = planState === this.state;
      if (keep) {
        planState.serverId = null;
        planState.serverRevision = null;
        planState.meta.name = `${planState.meta.name} (kopie)`;
        if (open) { this.review = null; this._renderReview(); this.renderStepPanel(); }
        return this._syncPlan(planState);
      }
      const newest = current || await this._fetchPlan(planState.serverId);
      if (!newest) { this.toast('De nieuwste versie kon niet worden geladen. Probeer het zo opnieuw.', true); return false; }
      if (planState === this.state) this._showServerPlan(newest);
      return false;
    },
    /**
     * Neemt het ontwerp over dat iemand zonder account in deze browser maakte (?tekenen), zodra die inlogt. Staat er al
     * een plan open, dan wordt dat eerst bewaard en komt het ontwerp erbij als nieuw plan. Pas na het overnemen wordt
     * het lokale ontwerp gewist, zodat een volgend account in deze browser het niet krijgt.
     * @returns {Promise<void>} klaar na overnemen, of als er niets over te nemen is
     */
    async _adoptAnonymousDraft() {
      if (ANON || !this.me || !this.me.user || location.protocol === 'file:') return;
      // The address asks for another plan: the drawing waits for the next time.
      if (PARAMS.get('plan') || PARAMS.get('copy')) return;
      let data;
      try {
        const raw = localStorage.getItem(ANON_STORAGE_KEY);
        if (!raw) return;
        data = JSON.parse(raw);
      } catch (error) { return; }
      const drawn = data && Array.isArray(data.areas) && data.areas.length;
      const current = this.state;
      const occupied = Boolean(current.serverId || current.areas.length || current.sprinklers.length || current.background);
      if (drawn && occupied && !(await this._ensureSaved())) {
        this.toast('Je tekening van voor het inloggen staat nog in deze browser. Hij opent zodra je huidige plan bewaard is en je de planner opnieuw opent.', true);
        return;
      }
      if (drawn) {
        this._apply(data);
        this._clearHistory();
        this.review = null;
        this.step = Math.min(STEPS.length - 1, data.step || 0);
        this.editor.selection = null;
        this.editor.bgImg = null;
        this.renderSteps();
        this.showStep(this.step);
        this.recalc();
        this.editor.render();
        this._save();
        this.refreshBackground().then(() => this.editor.fit());
        if (occupied) this.toast(`Je tekening van voor het inloggen is geopend als nieuw plan. "${current.meta.name}" staat in Mijn plannen.`);
      }
      try { localStorage.removeItem(ANON_STORAGE_KEY); } catch (error) { /* geen opslag */ }
    },
    /**
     * Neemt plangegevens over (opgeschoond, zonder berekening).
     * @param {object} data de plangegevens
     */
    _apply(data) {
      this._leavePlan();
      this.state = { ...emptyState(), ...sanitizePlan(data), calc: null };
      this._forgetRecognition();
    },
    /** Bewaart openstaande wijzigingen van het plan dat plaatsmaakt voor een ander. */
    _leavePlan() {
      if (this._syncPending && this._serverAvailable()) this._sync();
    },
    /** De ingelezen tekening en herkenning horen bij de vorige ondergrond. */
    _forgetRecognition() {
      this._analyzeImage = null;
      this.lastRecognition = null;
    },

    // ---------- Mijn plannen (opslag op de server) ----------
    // Elk plan met inhoud wordt een paar seconden na de laatste wijziging op de
    // server bewaard. Alleen de eigenaar ziet het terug; de beheerder ziet het
    // in de historie van aanvragen. Via file:// is er geen server.
    /**
     * Is er een server om plannen op te bewaren (niet via file:// of zonder account)?
     * @returns {boolean} true als plannen op de server bewaard kunnen worden
     */
    _serverAvailable() {
      return location.protocol !== 'file:' && !ANON;
    },
    /**
     * Plangegevens voor de server (zonder berekening en server-id).
     * @param {object} planState de planstand
     * @returns {object} de plangegevens
     */
    _serverData(planState = this.state) {
      const { calc, serverId, serverRevision, step, owner, unsaved, backgroundLeftOut, ...data } = planState;
      // Without the key the server keeps the background it has (see _saveLocal: no room in the browser).
      if (backgroundLeftOut && !data.background) delete data.background;
      return data;
    },
    /**
     * The background of a plan as text, without its image, to see whether the server has this one.
     * @param {object|null} background The background.
     * @returns {string} The text.
     */
    _backgroundText(background) {
      if (!background) return '';
      const { dataUrl, ...placed } = background;
      return `${this._imageKey(background)}:${sortedJson(placed)}`;
    },
    /**
     * A copy of the plan as it is sent now, for `_unanswered`. The image of the background is shared, not copied.
     * @param {object} planState The plan state.
     * @returns {{text: string, background: object|null, backgroundLeftOut: boolean}} The copy.
     */
    _sentCopy(planState) {
      const { background, ...drawing } = this._serverData(planState);
      return { text: JSON.stringify(drawing), background: background ? { ...background } : null, backgroundLeftOut: Boolean(planState.backgroundLeftOut) };
    },
    /**
     * Remembers a save without an answer; trying the same plan again adds nothing.
     * @param {object} planState The plan state.
     * @param {object} copy The copy from `_sentCopy`.
     */
    _rememberUnanswered(planState, copy) {
      const list = this._unanswered.get(planState) || [];
      const last = list[list.length - 1];
      if (!last || sortedJson(last) !== sortedJson(copy)) list.push(copy);
      this._unanswered.set(planState, list);
    },
    /** Plant het bewaren op de server in, 4 seconden na de laatste wijziging. */
    _scheduleSync() {
      if (!this._serverAvailable()) return;
      const planState = this.state;
      if (!planState.areas.length && !planState.sprinklers.length && !planState.serverId) return;
      this._unsaved.add(planState);
      this._renderSaveState();
      clearTimeout(this._syncT);
      this._syncT = setTimeout(() => this._sync(), 4000);
    },
    /**
     * Bewaart het plan op de server; loopt er al een opslag, dan daarna.
     * @returns {Promise<boolean>} true als de server deze stand heeft
     */
    async _sync() {
      const planState = this.state;
      clearTimeout(this._syncT);
      while (this._syncRun) await this._syncRun;
      // Saved or given up in the meantime (the newest version was opened after a conflict): nothing left to send.
      if (planState !== this.state && !this._unsaved.has(planState)) return true;
      this._syncRun = this._syncPlan(planState);
      try {
        return await this._syncRun;
      } finally {
        this._syncRun = null;
      }
    },
    /**
     * Bewaart één plan op de server (nieuw of bijwerken) en werkt de controlestatus bij. Het antwoord hoort bij het
     * plan waarmee de opslag begon, ook als er intussen een ander plan open is.
     * @param {object} planState de planstand
     * @returns {Promise<boolean>} true als de server deze stand heeft
     */
    async _syncPlan(planState) {
      const id = planState.serverId;
      this._unsaved.delete(planState);
      this._syncing = planState;
      let sent = null;
      /**
       * Stuurt het plan naar de server.
       * @param {string} method POST of PUT
       * @param {string} url adres van de API
       * @returns {Promise<Response>} het antwoord
       */
      const send = (method, url) => {
        sent = this._sentCopy(planState);
        const body = JSON.stringify({ data: this._serverData(planState), ...(method === 'PUT' ? { revision: planState.serverRevision || 0 } : {}) });
        return fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body });
      };
      let status = 0;
      try {
        let res = await send(id ? 'PUT' : 'POST', id ? `api/plans/${encodeURIComponent(id)}` : 'api/plans');
        // Plan niet (meer) van deze gebruiker: als nieuw plan bewaren.
        if (res.status === 404 && id) res = await send('POST', 'api/plans');
        status = res.status;
        if (status === 409 && id) {
          this._unsaved.add(planState);
          return await this._resolveConflict(planState);
        }
        if (!res.ok) throw new Error(status === 422 ? ((await res.json().catch(() => ({}))).message || AquatechCommon.statusMessage(status)) : AquatechCommon.statusMessage(status));
        const plan = await res.json();
        planState.serverId = plan.id;
        planState.serverRevision = plan.revision;
        this._unanswered.delete(planState);
        if (!sent.backgroundLeftOut) this._storedBackground.set(planState, this._backgroundText(sent.background));
        this._syncError = null;
        if (planState === this.state) {
          if (id !== plan.id) {
            this.review = { status: plan.reviewStatus || 'concept' };
            this._renderReview();
          } else if (plan.reviewStatus && this.review && plan.reviewStatus !== this.review.status) {
            // Een klant wijzigde een goedgekeurd plan: opnieuw ter controle.
            this.review = { ...this.review, status: plan.reviewStatus };
            this._renderReview();
          }
        }
        return true;
      } catch (error) {
        // Offline of geen toegang: het plan staat nog in de browser.
        this._unsaved.add(planState);
        // No answer, or an error of the server or proxy: the save may have arrived all the same.
        if (id && sent && (status < 300 || status >= 500)) this._rememberUnanswered(planState, sent);
        this._syncError = status === 0 ? AquatechCommon.statusMessage(0) : error.message;
        // Trying again helps for a connection, session or server problem, not for a plan that is refused.
        if (planState === this.state && (status === 0 || status === 401 || status === 419 || status === 429 || status >= 500)) {
          clearTimeout(this._syncT);
          this._syncT = setTimeout(() => this._sync(), RETRY_MS);
        }
        return false;
      } finally {
        this._syncing = null;
        if (planState === this.state) this._saveLocal();
        this._renderSaveState();
      }
    },
    /**
     * Bewaart het open plan nu, voor een actie die met de versie op de server werkt (offerte, goedkeuren, ter controle).
     * @returns {Promise<boolean>} true als de server precies dit plan heeft
     */
    async _ensureSaved() {
      const planState = this.state;
      if (this._syncRun) await this._syncRun;
      if (planState === this.state && (this._syncPending || !planState.serverId)) await this._sync();
      return planState === this.state && Boolean(planState.serverId) && !this._syncPending;
    },
    /** Toont of het plan op de server bewaard is, met de reden als dat niet lukt. */
    _renderSaveState() {
      const label = $('#save-state');
      if (!label) return;
      const failed = this._syncPending && this._syncError;
      label.classList.toggle('failed', Boolean(failed));
      label.title = failed ? `${this._syncError} Je tekening staat nog wel in deze browser.` : '';
      label.textContent = failed ? 'Niet bewaard' : this._syncPending || this._syncing === this.state ? 'Bewaren…' : this.state.serverId ? 'Bewaard' : '';
    },
    /**
     * Which money the parts list shows (Melding: TAK-0350): a colleague without the right for project amounts sees the
     * price per article but no totals, and without the right for article prices no price at all. Customers, visitors
     * and an offline page see everything that is there.
     * @returns {'total'|'unit'|'none'}
     */
    _amounts() {
      const rights = this.rights;
      if (!Array.isArray(rights) || !rights.includes('plannen.inzien')) return 'total';
      if (!rights.includes('gegevens.artikelprijzen')) return 'none';
      return rights.includes('gegevens.projectbedragen') ? 'total' : 'unit';
    },
    /**
     * Rechten van de gebruiker (shared/roles.js): een klant maakt geen offertes.
     * @returns {Promise<void>} klaar als de rechten bekend zijn
     */
    async _loadRights() {
      if (location.protocol === 'file:') return;
      // Zelfde verzoek als de zijbalk (shared/common.js).
      if (window.AquatechCommon) {
        const me = await window.AquatechCommon.getJson('api/me');
        if (me) this.rights = me.rights || [];
        this.me = me;
        // Van wie het lokale concept is (gebruiker + omgeving).
        this._owner = window.AquatechCommon.ownerOf(me);
        // Ingelogd met ?tekenen: gewoon de planner met Mijn plannen.
        if (ANON && me && me.user) location.replace(location.pathname);
        return;
      }
      if (ANON) return;
      try {
        const res = await fetch('api/me', { cache: 'no-store' });
        if (res.ok) this.rights = (await res.json()).rights || [];
      } catch (error) { /* offline: alles tonen, de server beslist */ }
    },
    /**
     * Leest uit api/config of de eigen webshop aan staat: dan komt er een link terug naar de winkel en,
     * als bestellen aan staat, de knop "Alles in winkelwagen" bij de stuklijst.
     * @returns {Promise<void>} klaar als de link getoond is
     */
    async _loadShop() {
      if (location.protocol === 'file:' || ANON || !window.AquatechCommon) return;
      const config = await window.AquatechCommon.getJson('api/config');
      this.shop = config && config.shop ? config.shop : null;
      if (!this.shop) return;
      for (const link of document.querySelectorAll('[data-shop-link]')) link.hidden = false;
      if (STEPS[this.step].id === 'bom') this.renderStepPanel();
    },
    /**
     * Heeft de gebruiker dit recht (zonder bekende rechten: ja, de server beslist; een bezoeker zonder account: nee)?
     * @param {string} right het recht
     * @returns {boolean} true als het mag
     */
    _can(right) {
      if (ANON) return false;
      return !this.rights || this.rights.includes(right);
    },
    /**
     * Maakt een concept-offerte van dit plan (materiaal, arbeid en voorrijkosten, ADR 0070) en opent hem: eerst het plan
     * op de server bewaren, dan rekent de server de regels met dezelfde kern.
     * @returns {Promise<void>} klaar na doorsturen of melding
     */
    async makeQuote() {
      if (!await this._ensureSaved()) {
        this.toast('Het plan kon niet op de server worden bewaard; probeer het zo opnieuw.', true);
        return;
      }
      const button = document.getElementById('btn-quote');
      if (button) button.disabled = true;
      try {
        const res = await fetch('api/quotes/from-plan', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ plan_id: this.state.serverId }) });
        const body = await res.json().catch(() => ({}));
        if (!res.ok || !body.id) {
          this.toast(body.message || 'De offerte kon niet worden gemaakt; probeer het zo opnieuw.');
          return;
        }
        location.href = `../offertes/${encodeURIComponent(body.id)}`;
      } catch (error) {
        this.toast('Geen verbinding: de offerte is niet gemaakt.');
      } finally {
        if (button) button.disabled = false;
      }
    },
    /** Bewaart een openstaande wijziging nog snel bij het sluiten van de pagina (keepalive). */
    _flushSync() {
      if (!this._syncPending || !this.state.serverId) return;
      const data = this._serverData();
      // Without the key the server keeps the background it has: the drawing alone fits in a request at closing time.
      if (data.background && this._storedBackground.get(this.state) === this._backgroundText(data.background)) delete data.background;
      const body = JSON.stringify({ data, revision: this.state.serverRevision || 0 });
      // keepalive takes 64 kB at most, and beforeunload and pagehide both come by: once is enough.
      if (body.length > 60000 || this._flushed === body) return;
      this._flushed = body;
      this._rememberUnanswered(this.state, this._sentCopy(this.state));
      try {
        fetch(`api/plans/${encodeURIComponent(this.state.serverId)}`, { method: 'PUT', keepalive: true, headers: { 'Content-Type': 'application/json' }, body });
      } catch (error) { /* negeren */ }
      // The page may stay after all (back from the cache of the browser): then the answer still has to come.
      this._syncT = setTimeout(() => this._sync(), 4000);
    },
    /**
     * Opent een plan uit de URL: een kopie uit Beheer (?copy) of een eigen plan (?plan=).
     * @returns {Promise<void>} klaar na openen
     */
    async _openFromUrl() {
      const params = new URLSearchParams(location.search);
      // Kopie vanuit Beheer (historie of plan van een andere gebruiker): wordt
      // een nieuw, eigen plan; het origineel blijft onaangeroerd.
      if (params.get('copy')) {
        history.replaceState(null, '', location.pathname);
        let data = null;
        try { data = JSON.parse(sessionStorage.getItem('aquatech-open-copy') || 'null'); sessionStorage.removeItem('aquatech-open-copy'); } catch (error) { /* geen opslag */ }
        if (!data || !Array.isArray(data.areas)) return;
        if (!(await this._mayReplace('Deze kopie openen?'))) return;
        this._apply(data);
        this._clearHistory();
        this.state.serverId = null;
        this.state.serverRevision = null;
        this.editor.selection = null;
        this.editor.bgImg = null;
        await this.refreshBackground();
        this.commit();
        this.editor.fit();
        this.toast('Kopie geopend als nieuw plan');
        return;
      }
      const id = params.get('plan');
      if (!id || !this._serverAvailable()) return;
      history.replaceState(null, '', location.pathname);
      // The draft in this browser was this very plan, with changes that are still on their way to the server.
      if (this.state.serverId === id) return;
      await this.openServerPlan(id);
    },
    /**
     * Opent een plan van de server. Eerst ophalen, dan pas het open plan laten plaatsmaken: lukt ophalen niet, dan
     * verandert er niets.
     * @param {string} id id van het plan
     * @returns {Promise<void>} klaar na openen of melding
     */
    async openServerPlan(id) {
      try {
        const res = await fetch(`api/plans/${encodeURIComponent(id)}`, { cache: 'no-store' });
        if (!res.ok) throw new Error(res.status === 404 ? 'plan niet gevonden' : AquatechCommon.statusMessage(res.status));
        const plan = await res.json();
        if (!(await this._mayReplace('Dit plan openen?'))) return;
        await this._showServerPlan(plan);
      } catch (error) {
        this.toast(`Kan plan niet openen: ${error.message}`, true);
      }
    },
    /**
     * Zet een plan van de server op het scherm.
     * @param {object} plan het antwoord van api/plans/{id}
     * @returns {Promise<void>} klaar na tonen
     */
    async _showServerPlan(plan) {
      // The own changes on the same plan were given up; do not send them after all.
      if (this.state.serverId === plan.id) this._unsaved.delete(this.state);
      this._apply(plan.data);
      this._clearHistory();
      this.state.serverId = plan.id;
      this.state.serverRevision = plan.revision;
      this._storedBackground.set(this.state, this._backgroundText(this.state.background));
      this.review = plan.review || null;
      this._renderReview();
      this._renderSaveState();
      this.editor.selection = null;
      this.editor.bgImg = null;
      await this.refreshBackground();
      this.commit(false);
      this._saveLocal();
      this.editor.fit();
      this.toast(`Plan "${plan.title}" geopend`);
    },
    /**
     * Toont de eigen plannen op de server, met openen en verwijderen.
     * @returns {Promise<void>} klaar na tonen
     */
    async showMyPlans() {
      const dialog = $('#myplans');
      const list = $('#myplans-list');
      dialog.classList.add('open');
      if (!this._serverAvailable()) {
        list.innerHTML = '<p class="hint">Mijn plannen werkt alleen via de server, niet vanuit een los bestand.</p>';
        return;
      }
      list.innerHTML = '<p class="hint">Laden…</p>';
      try {
        if (this._syncPending) await this._sync();
        const res = await fetch('api/plans', { cache: 'no-store' });
        if (!res.ok) throw new Error(AquatechCommon.statusMessage(res.status));
        const { items } = await res.json();
        if (!items.length) {
          list.innerHTML = '<p class="hint">Nog geen plannen bewaard. Een plan wordt automatisch bewaard zodra je een vlak tekent.</p>';
          return;
        }
        /**
         * Datum en tijd in Nederlandse notatie.
         * @param {string} iso tijdstip (ISO)
         * @returns {string} de tekst
         */
        const when = (iso) => new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' });
        list.innerHTML = `<table class="list"><thead><tr><th>Plan</th><th>Gewijzigd</th><th></th></tr></thead><tbody>${items.map((plan) => `
          <tr${plan.id === this.state.serverId ? ' class="sel"' : ''}>
            <td><b>${escapeHtml(plan.title)}</b>${plan.customer || plan.address ? `<br><span class="hint">${escapeHtml([plan.customer, plan.address].filter(Boolean).join(' · '))}</span>` : ''}</td>
            <td>${escapeHtml(when(plan.updatedAt))}</td>
            <td class="myplans-act">
              ${plan.id === this.state.serverId ? '<span class="hint">Geopend</span>' : `<button class="btn" data-open="${escapeHtml(plan.id)}">Openen</button>`}
              <button class="btn ghost" data-del="${escapeHtml(plan.id)}" title="Verwijderen">🗑</button>
            </td>
          </tr>`).join('')}</tbody></table>`;
        list.querySelectorAll('[data-open]').forEach((button) => {
          /** Sluit de lijst en opent het gekozen plan. */
          button.onclick = async () => { dialog.classList.remove('open'); await this.openServerPlan(button.dataset.open); };
        });
        list.querySelectorAll('[data-del]').forEach((button) => {
          /** Verwijdert het plan na bevestiging en ververst de lijst. */
          button.onclick = async () => {
            if (!(await AquatechCommon.askConfirm({ title: 'Plan verwijderen', text: 'Dit plan verwijderen uit Mijn plannen?', confirm: 'Verwijderen', danger: true }))) return;
            const response = await fetch(`api/plans/${encodeURIComponent(button.dataset.del)}`, { method: 'DELETE' });
            if (!response.ok) { this.toast('Verwijderen mislukt', true); return; }
            if (button.dataset.del === this.state.serverId) { this.state.serverId = null; this.state.serverRevision = null; this._saveLocal(); this._renderSaveState(); }
            this.showMyPlans();
          };
        });
      } catch (error) {
        list.innerHTML = `<p class="hint">Kan de plannen niet laden (${escapeHtml(error.message)}).</p>`;
      }
    },

    // ---------- Objecten ----------
    /**
     * Zoekt het object bij een treffer van de editor.
     * @param {object} hit treffer {kind, id}
     * @returns {object|null} het vlak, de sproeier of het element
     */
    findObject(hit) {
      if (!hit) return null;
      const planState = this.state;
      if (hit.kind === 'area' || hit.kind === 'vertex' || hit.kind === 'midpoint') return planState.areas.find((area) => area.id === hit.id);
      if (hit.kind === 'sprinkler') return planState.sprinklers.find((sprinkler) => sprinkler.id === hit.id);
      if (hit.kind === 'element') return planState.elements.find((element) => element.id === hit.id);
      return null;
    },
    /**
     * Voegt een getekend vlak toe en selecteert het.
     * @param {string} type vlaktype
     * @param {Array<{x: number, y: number}>} points hoekpunten in meters
     */
    addArea(type, points) {
      this.checkpoint();
      const count = this.state.areas.filter((area) => area.type === type).length + 1;
      const area = { id: Geo.uid('a'), type, name: `${Catalog.areaTypes[type].label} ${count}`, pts: points.map((point) => ({ x: +point.x.toFixed(3), y: +point.y.toFixed(3) })), zone: null };
      this.state.areas.push(area);
      // On a phone the shape is done: back to the steps, without the card of the new area over the buttons (TAK-0550).
      const phone = this._isMobile();
      this.editor.selection = phone ? null : { kind: 'area', id: area.id };
      this.commit();
      if (phone) this.editor.setTool('select');
      // The panel is back: the whole garden in the part of the drawing that is left.
      if (this.guest) requestAnimationFrame(() => { this.editor.resize(); this.editor.fit(); });
      this.toast(`${Catalog.areaTypes[type].label} toegevoegd (${formatNumber(Geo.netArea(area, this.state.areas))} m²)`);
    },
    /**
     * Nieuwe vorm voor een bestaand vlak ('Opnieuw tekenen'); naam, type en zone blijven.
     * @param {string} id id van het vlak
     * @param {Array<{x: number, y: number}>} points nieuwe hoekpunten in meters
     */
    replaceAreaPoints(id, points) {
      const area = this.state.areas.find((candidate) => candidate.id === id);
      if (!area) return;
      this.checkpoint();
      area.pts = points.map((point) => ({ x: +point.x.toFixed(3), y: +point.y.toFixed(3) }));
      this.editor.selection = { kind: 'area', id };
      this.areaShapeChanged(id);
      this.toast(`${area.name} opnieuw getekend (${formatNumber(Geo.netArea(area, this.state.areas))} m²)`);
    },
    /**
     * Na een vormwijziging buiten het slepen om (punt weg, opnieuw tekenen).
     * @param {string} id id van het vlak
     */
    areaShapeChanged(id) {
      this.invalidate();
      this._applyMethods(id);
      this.commit();
    },
    /**
     * Plaatst een systeemelement (of verplaatst het als er maar één van mag zijn).
     * @param {string} kind soort element
     * @param {{x: number, y: number}} world plek in meters
     */
    placeElement(kind, world) {
      const elementType = Catalog.elementTypes[kind];
      this.checkpoint();
      let element = elementType.single ? this.state.elements.find((candidate) => candidate.kind === kind) : null;
      if (element) { element.x = world.x; element.y = world.y; } else {
        element = { id: Geo.uid('e'), kind, x: world.x, y: world.y };
        this.state.elements.push(element);
      }
      this.editor.selection = { kind: 'element', id: element.id };
      this.commit();
      if (elementType.single) this.editor.setTool('select');
    },
    /**
     * Plaatst een sproeier; op een hoek of rand van een gazon krijgt hij de passende richting en sproeihoek.
     * @param {string} type sproeiertype
     * @param {{x: number, y: number}} world plek in meters
     * @param {{body: string, model: string}} opts zelf gekozen behuizing en nozzle
     */
    placeSprinkler(type, world, opts = {}) {
      const sprinklerType = Catalog.sprinklerTypes[type];
      this.checkpoint();
      const sprinkler = { id: Geo.uid('s'), type, x: world.x, y: world.y, r: this.state.settings.radius || sprinklerType.rDefault, start: 0, arc: 360, zone: null };
      // zelf gekozen behuizing en nozzle (Zelf een kop plaatsen): worp = volle worp van de nozzle
      if (opts.body && Catalog.bodies[opts.body]) sprinkler.body = opts.body;
      if (opts.model && Catalog.nozzles[opts.model]) {
        sprinkler.model = opts.model;
        sprinkler.r = Catalog.headRange(sprinkler).rMax;
      }
      if (type === 'strip') { sprinkler.r = 0; sprinkler.arc = 0; sprinkler.width = 1.5; sprinkler.len = 4.6; }
      const best = this._boundaryFit(world, Math.max(0.5, 10 / this.editor.view.scale));
      if (best) {
        sprinkler.x = best.pt.x; sprinkler.y = best.pt.y;
        sprinkler.start = Math.round(best.start);
        if (type !== 'strip') sprinkler.arc = Math.round(best.arc);
      }
      Catalog.fitHead(sprinkler);
      this.state.sprinklers.push(sprinkler);
      // een zelf gekozen nozzle met zijn volle worp laten staan; alleen hoek en richting volgen de plek
      if (!sprinkler.model) this.tuneHeads([sprinkler.id]);
      this.editor.selection = { kind: 'sprinkler', id: sprinkler.id };
      this.commit();
    },
    /**
     * Hoekpunt of rand van een gazon binnen een tolerantie van een punt: plek, beginrichting en sproeihoek.
     * @param {{x: number, y: number}} world het punt in meters
     * @param {number} tolerance maximale afstand in meters
     * @returns {{pt: object, start: number, arc: number}|null} plek, richting en sproeihoek, of null
     */
    _boundaryFit(world, tolerance) {
      for (const area of this.state.areas.filter((candidate) => candidate.type === 'lawn' && candidate.pts.length >= 3)) {
        const points = Geo.orientCW(area.pts);
        for (let i = 0; i < points.length; i++) {
          if (Geo.dist(points[i], world) < tolerance) {
            const prev = points[(i - 1 + points.length) % points.length], next = points[(i + 1) % points.length];
            const start = Geo.angleOf(Geo.sub(next, points[i]));
            const interior = Geo.normDeg(Geo.angleOf(Geo.sub(prev, points[i])) - start) || 360;
            return { pt: points[i], start, arc: interior };
          }
        }
        // the edge of an inner area runs the other way round: the lawn is on its outside
        for (const ring of [points, ...Geo.holesOf(area, this.state.areas).map((hole) => Geo.orientCW(hole).reverse())]) {
          const closest = Geo.closestOnPolygon(world, ring);
          if (closest.d < tolerance) {
            const edgeStart = ring[closest.edge], edgeEnd = ring[(closest.edge + 1) % ring.length];
            return { pt: closest.pt, start: Geo.angleOf(Geo.sub(edgeEnd, edgeStart)), arc: 180 };
          }
        }
      }
      return null;
    },
    /**
     * Na verslepen: sproeihoek volgt de nieuwe plek (hoek, rand of binnenin), daarna afstellen.
     * @param {string} id id van de sproeier
     */
    afterSprinklerMoved(id) {
      const sprinkler = this.state.sprinklers.find((candidate) => candidate.id === id);
      if (!sprinkler || sprinkler.type === 'strip') return;
      const best = this._boundaryFit(sprinkler, 0.05);
      if (best) { sprinkler.start = Math.round(best.start); sprinkler.arc = Math.round(best.arc); }
      else if (this.state.areas.some((area) => area.type === 'lawn' && area.pts.length >= 3 && Geo.pointInPolygon(sprinkler, area.pts))) sprinkler.arc = 360;
      Catalog.fitRotator(sprinkler);
      this.tuneHeads([id]);
    },
    /**
     * Koppen optimaal afstellen (worp, sproeihoek, richting en kop) op de neerslagsimulatie
     * van hun vlak. Positie blijft gelijk.
     * @param {string[]|null} ids alleen deze koppen (de rest telt mee maar blijft staan), of null voor alle
     * @returns {number} aantal aangepaste koppen
     */
    tuneHeads(ids = null) {
      const planState = this.state;
      let changed = 0;
      for (const area of planState.areas) {
        if (area.pts.length < 3) continue;
        const own = area.type === 'lawn'
          ? planState.sprinklers.filter((sprinkler) => !sprinkler.areaId && (Geo.pointInPolygon(sprinkler, area.pts) || Geo.closestOnPolygon(sprinkler, area.pts).d < 0.1))
          : planState.sprinklers.filter((sprinkler) => sprinkler.areaId === area.id);
        if (!own.length || (ids && !own.some((sprinkler) => ids.includes(sprinkler.id)))) continue;
        const result = window.Planner.tune(area.pts, own, ids, this._surroundings(area));
        for (const head of result.heads) {
          const sprinkler = planState.sprinklers.find((candidate) => candidate.id === head.id);
          if (!sprinkler || (ids && !ids.includes(sprinkler.id))) continue;
          if (sprinkler.r !== head.r || sprinkler.arc !== head.arc || sprinkler.start !== head.start) changed++;
          Object.assign(sprinkler, { r: head.r, arc: head.arc, start: head.start });
        }
      }
      return changed;
    },
    /** Verwijdert het geselecteerde vlak (met zijn sproeiers), de sproeier of het element. */
    deleteSelection() {
      const selection = this.editor.selection;
      if (!selection) return;
      this.editor.activeVertex = null;
      this.checkpoint();
      const planState = this.state;
      if (selection.kind === 'area') {
        planState.areas = planState.areas.filter((area) => area.id !== selection.id);
        planState.sprinklers = planState.sprinklers.filter((sprinkler) => sprinkler.areaId !== selection.id);
      }
      if (selection.kind === 'sprinkler') planState.sprinklers = planState.sprinklers.filter((sprinkler) => sprinkler.id !== selection.id);
      if (selection.kind === 'element') planState.elements = planState.elements.filter((element) => element.id !== selection.id);
      this.editor.selection = null;
      this._pruneZones();
      this.commit();
    },
    /**
     * Vlak opnieuw tekenen: tekengereedschap met dit vlak als doel; Annuleren laat het vlak staan.
     * @param {string} id id van het vlak
     */
    redrawArea(id) {
      const area = this.state.areas.find((candidate) => candidate.id === id);
      if (!area) return;
      this.editor.setTool('polygon', { areaType: area.type, redrawId: id });
      this.toast(`Teken ${area.name} opnieuw; sluit af op het eerste punt. Annuleren laat het vlak zoals het was.`);
    },
    /** Verwijdert zones zonder sproeiers of vlakken. */
    _pruneZones() {
      const planState = this.state;
      const used = new Set([...planState.sprinklers.map((sprinkler) => sprinkler.zone), ...planState.areas.map((area) => area.zone)].filter(Boolean));
      planState.zones = planState.zones.filter((zone) => used.has(zone.id));
    },

    /**
     * Plaatst automatisch sproeiers in de gazons (en in beplanting met sproeiers).
     * @param {string[]} [areaIds] alleen deze gazons (leeg = alle)
     */
    autoPlace(areaIds) {
      const planState = this.state;
      const lawns = planState.areas.filter((area) => area.type === 'lawn' && area.pts.length >= 3 && (!areaIds || areaIds.includes(area.id)));
      if (!lawns.length) { this.toast('Teken eerst een gazonvlak (stap 2).', true); return; }
      // rekenen duurt op een telefoon enkele seconden: eerst de melding tonen, dan rekenen
      this.busy(planState.settings.sprinklerType === 'auto' ? 'Sproeiers plaatsen en het beste type per gazon kiezen…' : 'Sproeiers plaatsen…');
      setTimeout(() => {
        try {
          this.checkpoint();
          const chosen = [];
          let count = this._placeSprinklers(lawns, planState.settings.sprinklerType, chosen);
          if (!areaIds) count += this._syncBedSprinklers(true);
          this.commit();
          const why = chosen.length ? ` Gekozen: ${chosen.map((choice) => `${choice.area} ${choice.label}`).join(', ')}.` : '';
          this.toast(`${count} sproeiers geplaatst.${why} Controleer de neerslagkaart.`);
        } finally {
          this.busy(null);
        }
      }, 30);
    },
    /**
     * Sproeiers in beplanting/hagen in lijn brengen met de gekozen methode:
     * plaatsen waar 'sproeiers' gekozen is (of opnieuw bij `force`), weghalen waar niet.
     * @param {boolean} force ook opnieuw plaatsen waar al sproeiers staan
     * @param {string|null} onlyArea alleen dit vlak (id), of null voor alle
     * @returns {number} aantal geplaatste sproeiers
     */
    _syncBedSprinklers(force = false, onlyArea = null) {
      const planState = this.state;
      let placed = 0;
      for (const area of planState.areas) {
        if (onlyArea && area.id !== onlyArea) continue;
        if (area.type === 'lawn' || area.pts.length < 3) continue;
        const want = Hydraulics.methodOf(planState, area) === 'sprinklers';
        const has = planState.sprinklers.some((sprinkler) => sprinkler.areaId === area.id);
        if (want && has && !force) continue;
        planState.sprinklers = planState.sprinklers.filter((sprinkler) => sprinkler.areaId !== area.id);
        if (!want) continue;
        const bedType = Catalog.usableType(planState.settings.bedSprinklerType || 'spray', ['spray', 'rotator']);
        const heads = window.Planner.autoPlace(area.pts, bedType, { body: this._bodyFor(`bed-${bedType}`), ...this._surroundings(area) });
        heads.forEach((head) => { head.areaId = area.id; });
        planState.sprinklers.push(...heads);
        placed += heads.length;
      }
      // bestaande indeling klopt niet meer als er sproeiers bij- of afkomen
      planState.sprinklers.forEach((sprinkler) => { if (sprinkler.areaId && !planState.zones.some((zone) => zone.id === sprinkler.zone)) sprinkler.zone = null; });
      this._pruneZones();
      return placed;
    },
    /**
     * Na wijzigen van een methode: sproeiers bijwerken en zones opnieuw indelen als die er al waren.
     * @param {string|null} onlyArea alleen dit vlak (id), of null voor alle
     */
    _applyMethods(onlyArea = null) {
      const hadZones = this.state.zones.length > 0;
      this._syncBedSprinklers(false, onlyArea);
      if (hadZones && Hydraulics.hasIrrigation(this.state)) Hydraulics.autoZones(this.state);
    },
    /**
     * Gekozen behuizing voor automatisch plaatsen (sleutel `rotator`, `bed-spray`, …), als die (nog) bestaat.
     * @param {string} key sproeiertype, voor beplanting met `bed-` ervoor
     * @returns {string|null} sleutel van de behuizing, of null
     */
    _bodyFor(key) {
      const bodyKey = (this.state.settings.bodies || {})[key];
      const type = key.replace(/^bed-/, '');
      return bodyKey && Catalog.bodies[bodyKey] && Catalog.bodiesFor(type).some((body) => body.key === bodyKey) ? bodyKey : null;
    },
    /**
     * Vlakken rondom voor de beoordeling van overspray: droog te houden (huis, terras) en mag nat; en wat er in het vlak
     * zelf ligt en er niet bij hoort.
     * @param {object} area het vlak waarvoor geplaatst of afgesteld wordt
     * @returns {{dry: Array, wet: Array, holes: Array}} hoekpunten van de droge en natte vlakken en van de binnenvlakken
     */
    _surroundings(area) {
      /**
       * Hoekpunten van alle vlakken van een type.
       * @param {string} type vlaktype
       * @returns {Array<Array<{x: number, y: number}>>} de hoekpunten per vlak
       */
      const areasOfType = (type) => this.state.areas.filter((candidate) => candidate.type === type && candidate.pts.length >= 3).map((candidate) => candidate.pts);
      return { dry: areasOfType('dry'), wet: areasOfType('wet'), holes: Geo.holesOf(area, this.state.areas) };
    },
    /**
     * Sproeiers op gazons plaatsen. Type `auto`: per gazon het beste type (rotators, sproeiers of
     * turbines, binnen het assortiment en de druk); `chosen` krijgt dan per gazon de keuze.
     * @param {object[]} lawns de gazons
     * @param {string} wanted sproeiertype of `auto`
     * @param {object[]} chosen lijst die per gazon de keuze krijgt (bij `auto`)
     * @returns {number} aantal geplaatste sproeiers
     */
    _placeSprinklers(lawns, wanted, chosen = []) {
      const planState = this.state;
      const auto = wanted === 'auto';
      const type = auto ? null : Catalog.usableType(wanted);
      let count = 0;
      for (const area of lawns) {
        const around = this._surroundings(area);
        // verwijder bestaande sproeiers binnen of op de rand van dit vlak
        planState.sprinklers = planState.sprinklers.filter((sprinkler) => sprinkler.areaId || !(Geo.pointInPolygon(sprinkler, area.pts) || Geo.closestOnPolygon(sprinkler, area.pts).d < 0.05));
        let heads;
        if (auto) {
          const types = ['rotator', 'spray', 'rotor'].filter((typeKey) => Catalog.typeAvailable(typeKey));
          const bodies = Object.fromEntries(types.map((typeKey) => [typeKey, this._bodyFor(typeKey)]));
          const result = window.Planner.bestPlace(area.pts, { types, bodies, pressure: planState.settings.pressure, fits: (candidate) => Hydraulics.fits(planState, candidate), ...around });
          heads = result.heads;
          if (result.type) chosen.push({ area: area.name || 'gazon', type: result.type, label: TYPE_PLURAL[result.type] || result.type });
        } else heads = window.Planner.autoPlace(area.pts, type, { r: planState.settings.radius || null, body: this._bodyFor(type), ...around });
        planState.sprinklers.push(...heads);
        count += heads.length;
      }
      this._pruneZones();
      planState.zones = [];
      planState.sprinklers.forEach((sprinkler) => { sprinkler.zone = null; });
      this.editor.layers.heatmap = true;
      $('#layer-heatmap').checked = true;
      return count;
    },
    /** Deelt de sproeiers en beplanting automatisch in zones in. */
    autoZones() {
      if (!Hydraulics.hasIrrigation(this.state)) {
        this.toast('Plaats eerst sproeiers of teken beplanting.', true);
        return;
      }
      this.checkpoint();
      Hydraulics.autoZones(this.state);
      this.commit();
      this.toast(`${this.state.zones.length} ${this.state.zones.length === 1 ? 'zone' : 'zones'} ingedeeld`);
    },

    /**
     * Kalibreert de schaal met een gemeten lijn: vraagt de werkelijke lengte en schaalt ondergrond (en eventueel het ontwerp).
     * @param {number} measured gemeten lengte in de huidige eenheid
     * @returns {Promise<void>} klaar na schalen, of als de gebruiker annuleert
     */
    async calibrate(measured) {
      const planState = this.state;
      this.editor.setTool('select');
      const answer = await AquatechCommon.askText({
        title: 'Schaal instellen',
        text: `Gemeten lijn: ${formatNumber(measured, 2)} (huidige eenheid).`,
        label: 'Werkelijke lengte in meters',
        inputmode: 'decimal',
        confirm: 'Schaal instellen',
      });
      const real = parseFloat(String(answer || '').replace(',', '.'));
      if (!real || real <= 0) return;
      const factor = real / measured;
      const hasGeometry = planState.areas.length || planState.sprinklers.length || planState.elements.length;
      const scaleGeometry = hasGeometry && await AquatechCommon.askConfirm({
        title: 'Tekening meeschalen',
        text: 'Ook de reeds getekende vlakken en elementen meeschalen?',
        cancel: 'Alleen de ondergrond',
        confirm: 'Meeschalen',
      });
      // Another plan came on the screen in the meantime (the newest version after a conflict): the measured line is not of that one.
      if (planState !== this.state) return;
      this.checkpoint();
      if (planState.background) {
        planState.background.scale *= factor;
        planState.background.x *= factor;
        planState.background.y *= factor;
      }
      if (scaleGeometry) {
        planState.areas.forEach((area) => { area.pts = area.pts.map((point) => ({ x: point.x * factor, y: point.y * factor })); });
        planState.elements.forEach((element) => { element.x *= factor; element.y *= factor; });
        planState.sprinklers.forEach((sprinkler) => { sprinkler.x *= factor; sprinkler.y *= factor; });
      }
      this.editor.view.scale /= factor;
      this.editor.view.x *= factor;
      this.editor.view.y *= factor;
      this.commit();
      this.toast(`Schaal ingesteld (factor ${factor.toFixed(3)})`);
    },

    /**
     * Laadt de afbeelding van de ondergrond (opnieuw) in de editor.
     * @returns {Promise<void>} klaar na laden
     */
    refreshBackground() {
      const background = this.state.background;
      if (!background || !background.dataUrl) { this.editor.bgImg = null; this.editor.render(); return Promise.resolve(); }
      return new Promise((resolve) => {
        const image = new Image();
        /** Toont de geladen ondergrond. */
        image.onload = () =>{  { this.editor.bgImg = image; this.editor.render(); resolve(); }; };
        /** Gaat door zonder ondergrond als het laden mislukt. */
        image.onerror = () => { resolve(); };
        image.src = background.dataUrl;
      });
    },
    /**
     * Haalt de ondergrond weg, na een vraag.
     * @returns {Promise<void>} klaar na verwijderen, of als de gebruiker hem houdt
     */
    async removeBackground() {
      const planState = this.state;
      if (!planState.background || !(await AquatechCommon.askConfirm({
        title: 'Ondergrond verwijderen',
        text: 'De ondergrond verwijderen? Je vlakken en sproeiers blijven staan. Met ↶ zet je hem terug zolang je plan open staat.',
        confirm: 'Verwijderen',
        danger: true,
      })) || planState !== this.state) return;
      this.checkpoint();
      planState.background = null;
      this._forgetRecognition();
      await this.refreshBackground();
      this.commit();
    },
    /**
     * Laadt een plan (JPG/PNG/PDF) als ondergrond; met `concept` meteen automatisch herkennen.
     * @param {File} file het bestand
     * @param {{concept: boolean}} options meteen een concept maken
     * @returns {Promise<boolean|void>} klaar na laden; met `concept` true als er een concept is gemaakt
     */
    async loadBackground(file, { concept = false } = {}) {
      const planState = this.state;
      if (planState.background && !(await AquatechCommon.askConfirm({
        title: 'Ondergrond vervangen',
        text: 'De huidige ondergrond wordt vervangen door dit plan. Met ↶ zet je hem terug zolang je plan open staat.',
        confirm: 'Vervangen',
        danger: true,
      }))) return;
      if (planState !== this.state) return;
      this.busy('Plan wordt geladen…');
      let loaded;
      try {
        loaded = await window.PlanImport.load(file);
      } catch (error) {
        this.busy(null);
        this.toast(`Kan plan niet laden: ${error.message}`, true);
        return;
      }
      const loadedBackground = loaded.background;
      this.checkpoint();
      // voorlopige schaal: plan ca. 30 m breed; daarna herkennen of kalibreren
      this.state.background = { dataUrl: loadedBackground.dataUrl, width: loadedBackground.width, height: loadedBackground.height, paper: loadedBackground.paper || null, x: 0, y: 0, scale: window.Concept.FALLBACK_WIDTH_M / loadedBackground.width, opacity: 0.6 };
      this._analyzeImage = loaded.analyze;
      this.lastRecognition = null;
      if (!this.state.meta.name || this.state.meta.name === 'Nieuw beregeningsplan') this.state.meta.name = file.name.replace(/\.[^.]+$/, '');
      await this.refreshBackground();
      this._save();
      this.editor.fit();
      this.busy(null);
      this.renderStepPanel();
      if (loaded.pages > 1) this.toast(`PDF heeft ${loaded.pages} pagina's; de eerste pagina is geladen.`);
      if (concept) return this.makeConcept();
      this.toast('Ondergrond geladen. Kalibreer de schaal of laat het concept automatisch maken.');
    },

    /**
     * Plan laten herkennen en er een volledig, bewerkbaar concept van maken.
     * @param {{fresh: boolean}} options met `fresh` opnieuw door de AI laten herkennen
     * @returns {Promise<boolean|void>} true na het concept, anders na een melding
     */
    async makeConcept({ fresh = false } = {}) {
      const planState = this.state;
      if (!planState.background || !planState.background.dataUrl) { this.toast('Laad eerst een plan.', true); return; }
      if ((planState.areas.length || planState.sprinklers.length) && !(await AquatechCommon.askConfirm({
        title: 'Nieuw concept maken',
        text: 'Het huidige ontwerp wordt vervangen door een nieuw concept. Doorgaan?',
        confirm: 'Doorgaan',
      }))) return;
      if (planState !== this.state) return;
      const useAi = this.aiStatus && this.aiStatus.available && planState.settings.recognizer === 'ai';
      let result;
      const extraWarnings = [];
      try {
        const analyzeImage = this._analyzeImage || await window.PlanImport.analyzeImageFrom(planState.background.dataUrl);
        if (!analyzeImage.paper && planState.background.paper) analyzeImage.paper = planState.background.paper;
        this._analyzeImage = analyzeImage;
        let raw = null;
        if (useAi) {
          this.busy('Plan wordt gelezen met AI: schaal, gazon, borders en bebouwing herkennen… Dit duurt meestal 1 à 2 minuten.');
          try {
            raw = await window.Concept.analyze(analyzeImage, { fresh });
            const recognition = raw.recognition;
            this.lastRecognition = recognition || null;
            if (recognition && recognition.cached) extraWarnings.push('Deze tekening is eerder met AI herkend: hetzelfde resultaat is opnieuw gebruikt (zonder kosten). Een nieuwe herkenning kan met "Opnieuw herkennen met AI" in stap 1.');
            // de lokale herkenning leert van deze uitkomst (alleen kleurtellingen naar de server)
            if (recognition && recognition.id && !recognition.learned) {
              const answer = raw;
              window.LocalRecognizer.learn(analyzeImage, answer)
                .then((samples) => samples && window.Concept.teach({ recognitionId: recognition.id, samples }))
                .catch(() => {});
            }
          } catch (error) {
            extraWarnings.push(`AI-herkenning niet gelukt (${error.message}); lokaal herkend.`);
          }
        }
        if (!raw) {
          this.busy('Plan wordt lokaal gelezen (zonder AI)…');
          const learned = ANON ? null : await window.Concept.learned();
          raw = await window.LocalRecognizer.analyze(analyzeImage, (msg) => this.busy(`Plan wordt lokaal gelezen: ${msg}`), { learned });
        }
        result = window.Concept.build(raw, analyzeImage);
        if (result.scaleInfo.estimated && result.gardenWidthPx) {
          // geen maat op het plan: liever de gebruiker vragen dan sproeiers op een verkeerde schaal plaatsen
          this.busy(null);
          const answer = await AquatechCommon.askText({
            title: 'Hoe breed is de tuin?',
            text: `Er staat geen leesbare maat op het plan. Zonder breedte gaat de planner uit van ${window.Concept.FALLBACK_GARDEN_M} meter. Kalibreren kan later altijd in stap 1.`,
            label: 'Breedte van de herkende vlakken, van links naar rechts, in meters (ongeveer)',
            inputmode: 'decimal',
            cancel: 'Overslaan',
            confirm: 'Doorgaan',
          });
          const widthM = parseFloat(String(answer || '').replace(',', '.'));
          if (widthM > 0 && widthM < 1000) result = window.Concept.build(raw, analyzeImage, { gardenWidthM: widthM });
        }
        result.warnings.unshift(...extraWarnings);
        result.local = Boolean(raw.local);
      } catch (error) {
        this.busy(null);
        this.toast(error.message, true);
        this.conceptWarnings = [error.message];
        this.renderWarnings();
        this.refreshAiStatus();
        return;
      }
      // Another plan came on the screen during the recognition or the question: the concept is not of that one.
      if (planState !== this.state) { this.busy(null); return; }
      this.checkpoint();
      Object.assign(planState.background, { x: 0, y: 0, scale: result.backgroundScale });
      planState.areas = result.areas;
      planState.elements = result.elements;
      planState.sprinklers = [];
      planState.zones = [];
      this.editor.selection = null;
      const count = this._layOut();
      this.conceptWarnings = result.warnings;
      this.busy(null);
      this.commit();
      this.editor.fit();
      this.showStep(3);
      const scaleInfo = result.scaleInfo;
      const scaleText = scaleInfo.estimated ? 'schaal niet gevonden' : `schaal via ${scaleInfo.method}${scaleInfo.confidence ? ` (${scaleInfo.confidence})` : ''}`;
      this.toast(`Concept gemaakt${result.local ? ' (lokaal)' : ' (AI)'}: ${planState.areas.length} vlakken, ${count} sproeiers, ${planState.zones.length} ${planState.zones.length === 1 ? 'zone' : 'zones'}; ${scaleText}. Pas aan waar nodig.`);
      this.refreshAiStatus();
      return true;
    },
    /**
     * Places the sprinklers for all areas of the plan and divides them into zones.
     * @param {object[]} [lawns] only these lawns (all when left out)
     * @returns {number} number of sprinklers placed
     */
    _layOut(lawns = this.state.areas.filter((area) => area.type === 'lawn')) {
      const planState = this.state;
      let count = lawns.length ? this._placeSprinklers(lawns, planState.settings.sprinklerType) : 0;
      count += this._syncBedSprinklers(true);
      if (Hydraulics.hasIrrigation(planState)) Hydraulics.autoZones(planState);
      return count;
    },

    // ---------- Steps for a visitor on a phone (src/planner/guest, Melding: TAK-0550) ----------
    /**
     * Makes the whole plan from areas: tap, controller, valve box, sprinklers and zones. Replaces the plan on the screen.
     * @param {Array<{type: string, name: string, pts: Array<{x: number, y: number}>}>} areas the areas in meters
     * @param {number} flow water of the tap in m³ per hour
     */
    designGarden(areas, flow) {
      this.checkpoint();
      const planState = this.state;
      planState.background = null;
      this.editor.bgImg = null;
      this._forgetRecognition();
      planState.settings.flow = flow;
      planState.areas = areas.map((area) => ({ id: Geo.uid('a'), zone: null, ...area }));
      planState.elements = window.Concept.defaultElements(planState.areas, []);
      planState.sprinklers = [];
      planState.zones = [];
      this.conceptWarnings = [];
      this.editor.selection = null;
      this._layOut();
      this.commit();
    },
    /**
     * Sets the water of the tap and adapts the plan to it.
     * @param {number} flow water of the tap in m³ per hour
     * @param {boolean} keepHeads only divide into zones again: the visitor changed the drawing himself
     */
    setWater(flow, keepHeads) {
      this.checkpoint();
      const planState = this.state;
      planState.settings.flow = flow;
      if (!planState.elements.some((element) => element.kind === 'source')) planState.elements = window.Concept.defaultElements(planState.areas, planState.elements);
      if (!keepHeads || !planState.sprinklers.length) this._layOut();
      else if (Hydraulics.hasIrrigation(planState)) Hydraulics.autoZones(planState);
      this.commit();
    },
    /**
     * Completes what the visitor left open in the drawing: a lawn without any sprinkler, a tap that is not there.
     */
    _completeGarden() {
      const planState = this.state;
      const bare = planState.areas.filter((area) => area.type === 'lawn' && !planState.sprinklers.some((sprinkler) => Geo.pointInPolygon(sprinkler, area.pts) || Geo.closestOnPolygon(sprinkler, area.pts).d < 0.1));
      const loose = !planState.zones.length || planState.sprinklers.some((sprinkler) => !sprinkler.zone);
      if (!bare.length && !loose) return;
      this.checkpoint();
      if (!planState.elements.some((element) => element.kind === 'source')) planState.elements = window.Concept.defaultElements(planState.areas, planState.elements);
      if (bare.length) this._layOut(bare);
      else if (Hydraulics.hasIrrigation(planState)) Hydraulics.autoZones(planState);
      this.commit();
    },
    /**
     * The plan in numbers for the last step: price, order lines, quantities and points of attention.
     * @returns {object} see GuestPlan in src/planner/guest/planner-app.ts
     */
    guestPlan() {
      const planState = this.state;
      this._completeGarden();
      // The drawing of the last step shows the rain map, also after the page was opened again.
      if (!this.editor.layers.heatmap) {
        this.editor.layers.heatmap = true;
        $('#layer-heatmap').checked = true;
        this.recalc();
      }
      const calc = planState.calc;
      const rows = calc ? BOM.build(planState) : [];
      const price = this._publicPrice(rows);
      return {
        price: price ? price.total : null,
        partial: Boolean(price && price.partial),
        order: price && price.ordering ? this._cartFields(rows) : [],
        quote: Boolean(this.drawing && this.drawing.enabled),
        heads: planState.sprinklers.length,
        pipeM: calc ? calc.pipes.reduce((sum, pipe) => sum + pipe.len, 0) : 0,
        zones: planState.zones.length,
        minutes: calc ? BOM.schedule(planState).reduce((sum, entry) => sum + entry.minutesSession, 0) : 0,
        rows: rows.map((row) => ({ code: row.code, name: row.name, qty: row.qty, unit: row.unit })),
        flow: planState.settings.flow,
        pressure: planState.settings.pressure,
        warnings: this._warnings(),
      };
    },

    /**
     * Haalt op of AI-herkenning beschikbaar is en ververst stap 1.
     * @returns {Promise<void>} klaar na ophalen
     */
    async refreshAiStatus() {
      this.aiStatus = ANON ? { available: false } : await window.Concept.status();
      if (STEPS[this.step].id === 'project') this.renderStepPanel();
    },

    /**
     * Toverstaf: vlak met dezelfde kleur rond het aangeklikte punt uittrekken.
     * @param {{x: number, y: number}} world aangeklikt punt in meters
     * @param {string} areaType vlaktype van het nieuwe vlak
     */
    wandAt(world, areaType) {
      const background = this.state.background;
      if (!background || !this.editor.bgImg) { this.toast('De toverstaf werkt op een geladen plan (stap 1).', true); return; }
      const imageX = (world.x - background.x) / background.scale, imageY = (world.y - background.y) / background.scale;
      const traced = window.AutoTrace.wand(this.editor.bgImg, imageX, imageY, this.state.settings.wandTol || 40);
      if (traced.error) { this.toast(traced.error, true); return; }
      const points = traced.points.map((point) => ({ x: background.x + point.x * background.scale, y: background.y + point.y * background.scale }));
      this.addArea(areaType, points);
    },

    /**
     * Toont of verbergt de melding dat de planner bezig is.
     * @param {string|null} text de melding, of null om te verbergen
     */
    busy(text) {
      const busyBox = $('#busy');
      if (!busyBox) return;
      busyBox.classList.toggle('open', Boolean(text));
      if (text) $('#busy-text').textContent = text;
    },

    // ---------- Bestanden ----------
    /**
     * Biedt een bestand aan als download.
     * @param {Blob} blob de inhoud
     * @param {string} filename bestandsnaam
     */
    download(blob, filename) {
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 2000);
    },
    /** Bewaart het project als bestand (.aquaplan.json). */
    saveProject() {
      const data = this._serverData();
      const name = (this.state.meta.name || 'beregeningsplan').replace(/[^\w\- ]+/g, '').trim().replace(/\s+/g, '_') || 'beregeningsplan';
      this.download(new Blob([JSON.stringify(data, null, 1)], { type: 'application/json' }), `${name}.aquaplan.json`);
    },
    /**
     * Opent een projectbestand als nieuw plan.
     * @param {File} file het bestand
     */
    openProject(file) {
      const reader = new FileReader();
      /** Neemt het gelezen projectbestand over als nieuw plan. */
      reader.onload = async () => {
        try {
          const data = JSON.parse(reader.result);
          if (!data || !Array.isArray(data.areas)) throw new Error('Ongeldig bestand');
          if (!(await this._mayReplace('Dit bestand openen?'))) return;
          this._apply(data);
          this._clearHistory();
          // Een geopend bestand wordt een nieuw plan in Mijn plannen.
          this.state.serverId = null;
          this.state.serverRevision = null;
          this.editor.selection = null;
          this.refreshBackground().then(() => this.editor.fit());
          this.commit();
          this.toast('Project geopend');
        } catch (error) {
          this.toast(`Kan bestand niet openen: ${error.message}`, true);
        }
      };
      reader.readAsText(file);
    },
    /**
     * Mag het open plan plaatsmaken? Openstaande wijzigingen gaan eerst naar de server (Melding: TAK-0448). Alleen vragen
     * als er echt iets verloren kan gaan: als dat bewaren niet lukt, of bij een plan dat niet in Mijn plannen staat.
     * @param {string} question de vraag, bijvoorbeeld "Nieuw project starten?"
     * @returns {Promise<boolean>} true als het mag
     */
    async _mayReplace(question) {
      if (this._serverAvailable() && (this._syncPending || this._syncing === this.state)) {
        this.busy('Tekening wordt bewaard…');
        let timer;
        const waited = new Promise((resolve) => {
          // Stops during the conflict question: the time someone needs to read it does not count.
          this._leaveWait = { stop: () => { clearTimeout(timer); }, start: () => { if (!this._conflictOpen) timer = setTimeout(resolve, LEAVE_WAIT_MS); } };
          this._leaveWait.start();
        });
        await Promise.race([this._ensureSaved(), waited]);
        clearTimeout(timer);
        this._leaveWait = null;
        this.busy(null);
        if (this._syncPending || this._syncing === this.state) {
          return AquatechCommon.askConfirm({
            title: question,
            text: `De laatste wijzigingen in "${this.state.meta.name || 'je tekening'}" konden niet worden bewaard${this._syncError ? `: ${this._syncError}` : '.'} Als je doorgaat, vervallen ze.`,
            confirm: 'Doorgaan',
            danger: true,
          });
        }
      }
      const planState = this.state;
      const content = planState.areas.length || planState.elements.length || planState.sprinklers.length || planState.background;
      return !content || (this._serverAvailable() && Boolean(planState.serverId)) || AquatechCommon.askConfirm({
        title: question,
        text: 'Niet-opgeslagen wijzigingen gaan verloren.',
        confirm: 'Doorgaan',
        danger: true,
      });
    },
    /**
     * Start een nieuw, leeg project (met een vraag als er iets verloren kan gaan).
     * @returns {Promise<void>} klaar na openen, of als de gebruiker bij het oude plan blijft
     */
    async newProject() {
      if (!(await this._mayReplace('Nieuw project starten?'))) return;
      this._clearHistory();
      this._leavePlan();
      this.state = emptyState();
      this.review = null;
      this._renderReview();
      this._renderSaveState();
      this.conceptWarnings = [];
      this._forgetRecognition();
      this.editor.selection = null;
      this.editor.bgImg = null;
      this.editor.heat = null;
      this.showStep(0);
      this.commit();
      this.editor.fit();
      if (this.guest) this.guest.restart();
    },
    /**
     * Exporteert stuklijst, zones en tekening naar Excel.
     * @returns {Promise<void>} klaar na downloaden of melding
     */
    async exportExcel() {
      const button = $('#btn-export-xlsx');
      try {
        if (button) { button.disabled = true; button.textContent = 'Bezig…'; }
        if (!this.state.zones.length) Hydraulics.autoZones(this.state);
        Hydraulics.calculate(this.state);
        const png = this.editor.exportPng(1500, 1000);
        const { blob, filename } = await BOM.exportXlsx(this.state, png, this._amounts());
        this.download(blob, filename);
        this.commit();
        this.toast('Excel-bestand gedownload');
      } catch (error) {
        console.error(error);
        this.toast(`Export mislukt: ${error.message}`, true);
      } finally {
        if (button) { button.disabled = false; button.textContent = 'Exporteer naar Excel'; }
      }
    },
    /** Exporteert de tekening als PNG. */
    exportPlanPng() {
      const url = this.editor.exportPng(2400, 1600);
      fetch(url).then((response) => response.blob()).then((blob) => this.download(blob, 'beregeningsplan.png'));
    },

    // ---------- UI ----------
    /** Koppelt de knoppen, lagen, legenda en tekenbalk van de planner. */
    _bindGlobal() {
      /** Start een nieuw project. */
      $('#btn-new').onclick = () => { this.newProject(); };
      /** Opent de bestandskeuze voor een projectbestand. */
      $('#btn-open').onclick = () => { $('#file-open').click(); };
      /**
       * Opent het gekozen projectbestand.
       * @param {Event} event de gebeurtenis
       */
      $('#file-open').onchange = (event) =>{  { if (event.target.files[0]) this.openProject(event.target.files[0]); event.target.value = ''; }; };
      /** Bewaart het project als bestand. */
      $('#btn-save').onclick = () => { this.saveProject(); };
      /** Toont Mijn plannen. */
      $('#btn-myplans').onclick = () => { this.showMyPlans(); };
      /** Sluit Mijn plannen. */
      $('#myplans-close').onclick = () => { $('#myplans').classList.remove('open'); };
      /** Sluit Mijn plannen en start een nieuw project. */
      $('#myplans-new').onclick = () =>{  { $('#myplans').classList.remove('open'); this.newProject(); }; };
      /** Maakt de laatste wijziging ongedaan. */
      $('#btn-undo').onclick = () => { this.undo(); };
      /** Voert de wijziging opnieuw uit. */
      $('#btn-redo').onclick = () => { this.redo(); };
      /** Toont of verbergt de hulp. */
      $('#btn-help').onclick = () => { $('#help').classList.toggle('open'); };
      /** Sluit de hulp. */
      $('#help-close').onclick = () => { $('#help').classList.remove('open'); };
      /** Kiest het selectiegereedschap. */
      $('#tool-select').onclick = () => { this.editor.setTool('select'); };
      /** Schakelt verschuiven aan of uit. */
      $('#tool-pan').onclick = () => { this.editor.togglePan(); };
      /** Kiest het meetgereedschap. */
      $('#tool-measure').onclick = () => { this.editor.setTool('measure'); };
      /** Zoomt zodat het hele plan in beeld is. */
      $('#tool-fit').onclick = () => { this.editor.fit(); };
      /** Zoomt in. */
      $('#tool-zoomin').onclick = () => { this.editor.zoomAt(this.editor.w / 2, this.editor.h / 2, 1.25); };
      /** Zoomt uit. */
      $('#tool-zoomout').onclick = () => { this.editor.zoomAt(this.editor.w / 2, this.editor.h / 2, 0.8); };
      /** Gaat naar de vorige stap. */
      $('#btn-prev').onclick = () => { this.showStep(this.step - 1); };
      /** Gaat naar de volgende stap. */
      $('#btn-next').onclick = () => { this.showStep(this.step + 1); };
      for (const key of ['background', 'coverage', 'heatmap', 'pipes', 'labels']) {
        const checkbox = $(`#layer-${key}`);
        checkbox.checked = this.editor.layers[key];
        /** Zet de laag aan of uit. */
        checkbox.onchange = () => {
          this.editor.layers[key] = checkbox.checked;
          if (key === 'heatmap' && checkbox.checked) this.updateHeat();
          this.renderStepPanel();
          this.editor.render();
        };
      }
      $('#snap').checked = this.editor.snap;
      /**
       * Zet uitlijnen op het raster aan of uit.
       * @param {Event} event de gebeurtenis
       */
      $('#snap').onchange = (event) =>{  { this.editor.snap = event.target.checked; }; };
      // Legenda over de tekening: open/dicht onthouden per browser (op een
      // smal scherm standaard dicht, daar is de tekening klein)
      const legend = $('#plan-legend');
      if (legend && this._isMobile()) legend.open = false;
      else if (legend) {
        let open = null;
        try { open = localStorage.getItem(LEGEND_KEY); } catch (error) { /* geen opslag */ }
        legend.open = open == null || open === '1';
        /** Onthoudt of de legenda open is. */
        legend.ontoggle = () =>{  { try { localStorage.setItem(LEGEND_KEY, legend.open ? '1' : '0'); } catch (error) { /* geen opslag */ } }; };
      }
      // Tekenbalk (touch heeft geen Enter/Backspace/Esc)
      document.querySelectorAll('#drawbar [data-db]').forEach((button) => {
        /** Voert de knop van de tekenbalk uit. */
        button.onclick = () => {
          if (button.dataset.db === 'undo') this.editor.undoPoint();
          else if (button.dataset.db === 'pan') this.editor.togglePan();
          else if (button.dataset.db === 'finish') this.editor.finishPolygon();
          else this.editor.cancelDraw();
        };
      });
      // A visitor without an account came from the webshop: always a way back (TAK-0550).
      if (ANON) for (const link of document.querySelectorAll('[data-shop-link]')) link.hidden = false;
      /** Goes back from the drawing to the steps for a visitor. */
      $('#btn-guest-back').onclick = () => { if (this.guest) this.guest.back(); };
      /** Opens the form to submit the drawing. */
      $('#btn-submit-drawing').onclick = () => { this.openSubmit(); };
      /** Folds the panel of the step in or out. */
      $('#sheet-handle').onclick = () => { this._setSheet(document.body.classList.contains('sheet-collapsed')); };
      // Mobiel: projectmenu (hamburger) en uitklapmenu voor raster en lagen
      /** Opent of sluit het projectmenu. */
      $('#btn-menu').onclick = () => { this._setMenu(!document.body.classList.contains('menu-open')); };
      /** Sluit het projectmenu. */
      $('#menu-close').onclick = () => { this._setMenu(false); };
      /** Sluit het projectmenu. */
      $('#menu-backdrop').onclick = () => { this._setMenu(false); };
      $('#menu').addEventListener('click', (event) => { if (event.target.closest('button')) this._setMenu(false); });
      /**
       * Opent of sluit het menu met raster en lagen.
       * @param {Event} event de gebeurtenis
       */
      $('#btn-layers').onclick = (event) =>{  { event.stopPropagation(); this._setLayers(!document.body.classList.contains('layers-open')); }; };
      document.addEventListener('pointerdown', (event) => {
        if (document.body.classList.contains('layers-open') && !event.target.closest('#view-opts, #btn-layers')) this._setLayers(false);
      });
      window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') { this._setMenu(false); this._setLayers(false); }
      });
      /** Klapt het stappenpaneel in of uit. */
      $('#btn-sheet').onclick = () => { this._setSheet(document.body.classList.contains('sheet-collapsed')); };
      /** Sluit het eigenschappenpaneel (selectie opheffen). */
      $('#props-close').onclick = () =>{  { this.editor.selection = null; this.onSelectionChanged(); this.renderStepPanel(); this.editor.render(); }; };
    },

    /**
     * Mobiel: projectmenu (lade van rechts) openen of sluiten.
     * @param {boolean} open true = openen
     */
    _setMenu(open) {
      document.body.classList.toggle('menu-open', open);
      $('#btn-menu').setAttribute('aria-expanded', String(open));
    },
    /**
     * Mobiel: uitklapmenu met raster en lagen openen of sluiten.
     * @param {boolean} open true = openen
     */
    _setLayers(open) {
      document.body.classList.toggle('layers-open', open);
      $('#btn-layers').setAttribute('aria-expanded', String(open));
    },

    /**
     * Mobiel: stappenpaneel in- of uitklappen voor meer tekenruimte.
     * @param {boolean} open true = uitklappen
     */
    _setSheet(open) {
      document.body.classList.toggle('sheet-collapsed', !open);
      const button = $('#btn-sheet');
      button.textContent = open ? '▾ Paneel' : '▴ Paneel';
      button.setAttribute('aria-expanded', String(open));
      $('#sheet-handle').setAttribute('aria-expanded', String(open));
    },
    /**
     * Is het scherm smal (mobiele weergave)?
     * @returns {boolean} true op een smal scherm
     */
    _isMobile() { return !!(window.matchMedia && window.matchMedia('(max-width: 760px)').matches); },

    /** Legenda over het canvas; alleen opnieuw opbouwen als de inhoud wijzigt. */
    updateLegend() {
      const body = $('#plan-legend-body');
      if (!body || !this.editor) return;
      const sections = this.editor.legend();
      const key = JSON.stringify(sections);
      if (key === this._legendKey) return;
      this._legendKey = key;
      body.innerHTML = sections.map((section) => `
        <div class="lg-sec">
          <div class="lg-title">${escapeHtml(section.title)}</div>
          ${section.items.map((item, i) => `<div class="lg-item"><canvas class="lg-sw" data-i="${i}" width="26" height="16"></canvas><span class="lg-lbl">${escapeHtml(item.label)}</span>${item.sub ? `<span class="lg-sub">${escapeHtml(item.sub)}</span>` : ''}</div>`).join('')}
        </div>`).join('');
      const dpr = window.devicePixelRatio || 1;
      body.querySelectorAll('.lg-sec').forEach((sectionElement, sectionIndex) => {
        sectionElement.querySelectorAll('canvas.lg-sw').forEach((canvas) => {
          canvas.width = 26 * dpr; canvas.height = 16 * dpr;
          const ctx = canvas.getContext('2d');
          ctx.scale(dpr, dpr);
          this.editor._legendSwatch(ctx, sections[sectionIndex].items[+canvas.dataset.i], 0, 0, 26, 16);
        });
      });
    },

    /** Toont de tekenbalk zolang er een teken- of plaatsgereedschap actief is. */
    updateDrawBar() {
      const bar = $('#drawbar');
      if (!bar || !this.editor) return;
      const editor = this.editor;
      const tool = editor.tool;
      const show = tool !== 'select' && tool !== 'pan' && (editor.touch || tool === 'polygon');
      bar.hidden = !show;
      if (!show) return;
      const pointCount = editor.draft ? editor.draft.length : 0;
      bar.querySelector('[data-db="undo"]').hidden = tool !== 'polygon';
      bar.querySelector('[data-db="undo"]').disabled = !pointCount;
      bar.querySelector('[data-db="finish"]').hidden = tool !== 'polygon';
      bar.querySelector('[data-db="finish"]').disabled = pointCount < 3;
      const pan = bar.querySelector('[data-db="pan"]');
      pan.classList.toggle('active', !!editor.panHold);
      pan.setAttribute('aria-pressed', editor.panHold ? 'true' : 'false');
      bar.querySelector('[data-db="cancel"] span').textContent = pointCount ? 'Annuleren' : 'Stoppen';
      const options = editor.toolOpts || {};
      const name = options.areaType ? Catalog.areaTypes[options.areaType].label : options.kind ? Catalog.elementTypes[options.kind].label : options.type ? Catalog.sprinklerTypes[options.type].label : '';
      $('#drawbar-label').textContent = editor.panHold ? 'Schuiven: sleep het plan, tik ✋ om verder te tekenen'
        : tool === 'polygon' ? `${options.redrawId ? 'Opnieuw tekenen' : name}: ${pointCount} punt${pointCount === 1 ? '' : 'en'}` : name;
    },

    /** Toont de knoppen van de stappen. */
    renderSteps() {
      $('#steps').innerHTML = STEPS.map((stepInfo, i) => `<button class="step" data-i="${i}"><span class="num">${i + 1}</span><span>${escapeHtml(stepInfo.title)}</span></button>`).join('');
      $('#steps').querySelectorAll('.step').forEach((button) => {
        /** Gaat naar de gekozen stap. */
        button.onclick = () => { this.showStep(+button.dataset.i); };
      });
    },
    /**
     * Gaat naar een stap: knoppen, gereedschap, zones (bij stap 5) en paneel bijwerken.
     * @param {number} index nummer van de stap (vanaf 0)
     */
    showStep(index) {
      this.step = Math.max(0, Math.min(STEPS.length - 1, index));
      document.querySelectorAll('#steps .step').forEach((button, position) => {
        button.classList.toggle('active', position === this.step);
        button.classList.toggle('done', position < this.step);
      });
      $('#btn-prev').disabled = this.step === 0;
      $('#btn-next').disabled = this.step === STEPS.length - 1;
      if (this.editor.tool !== 'select') this.editor.setTool('select');
      // passende lagen per stap
      if (STEPS[this.step].id === 'zones' && !this.state.zones.length && Hydraulics.hasIrrigation(this.state)) {
        Hydraulics.autoZones(this.state);
        this.recalc();
      }
      this.renderStepPanel();
      // Alleen lokaal: bladeren is geen wijziging van het plan (de server deelt ontbrekende zones zelf in).
      this._saveLocal();
      this.editor.render();
    },

    /** Bouwt het paneel van de huidige stap op en koppelt de knoppen. */
    renderStepPanel() {
      const id = STEPS[this.step].id;
      const panel = $('#step-panel');
      panel.innerHTML = `<h2><span class="step-no">${this.step + 1}. </span>${escapeHtml(STEPS[this.step].title)}<span class="step-of">Stap ${this.step + 1} van ${STEPS.length}</span></h2>` + this[`_panel_${id}`]() + this._panelWarnings();
      if ($('#guest-plan', panel)) {
        /** Lets the planner finish the drawing of a visitor. */
        $('#guest-plan', panel).onclick = () => { this.guest.finish(); };
      }
      const bind = this[`_bind_${id}`];
      if (bind) bind.call(this, panel);
    },

    // --- Stap 1
    /**
     * Paneel van stap 1: project, beregeningsmethode, plan laden en schaal.
     * @returns {string} HTML van het paneel
     */
    _panel_project() {
      const meta = this.state.meta;
      const background = this.state.background;
      const ai = this.aiStatus ? { ...this.aiStatus, checked: true } : { available: false, checked: false };
      const settings = this.state.settings;
      return `
        <label>Projectnaam<input id="m-name" value="${escapeHtml(meta.name)}"></label>
        <label>Klant<input id="m-customer" value="${escapeHtml(meta.customer)}"></label>
        <label>Adres<input id="m-address" value="${escapeHtml(meta.address)}"></label>
        <h3>Beregeningsmethode</h3>
        <p class="hint small">Kies per soort vlak hoe het water krijgt. Per vlak kun je hier later van afwijken (eigenschappenpaneel).</p>
        <label>Gazon<select id="mth-lawn"><option value="auto" ${settings.sprinklerType === 'auto' ? 'selected' : ''}>Automatisch: beste type per gazon</option>${['rotator', 'spray', 'rotor'].map((typeKey) => `<option value="${escapeHtml(typeKey)}" ${settings.sprinklerType === typeKey ? 'selected' : ''}${Catalog.typeAvailable(typeKey) ? '' : ' disabled'}>${escapeHtml(Catalog.sprinklerTypes[typeKey].label)}${Catalog.typeAvailable(typeKey) ? '' : ' (niet in assortiment)'}</option>`).join('')}</select></label>
        ${['bed', 'hedge', 'planter'].map((type) => {
          const areaType = Catalog.areaTypes[type];
          const current = (settings.methods && settings.methods[type]) || areaType.defaultMethod;
          return `<label>${escapeHtml(areaType.label)}<select data-mth="${type}">${areaType.methods.map((methodKey) => `<option value="${escapeHtml(methodKey)}" ${current === methodKey ? 'selected' : ''}>${escapeHtml(Catalog.methods[methodKey].label)}</option>`).join('')}</select></label>`;
        }).join('')}
        <h3>Plan</h3>
        <p class="hint">Laad een tuinontwerp, plattegrond, schets of luchtfoto (JPG, PNG of PDF). De planner leest de schaal en de vlakken en maakt een concept met sproeiers, zones en leidingen dat je daarna aanpast.</p>
        ${ai.available ? `<label>Herkennen met<select id="recognizer">
            <option value="local" ${settings.recognizer !== 'ai' ? 'selected' : ''}>Lokaal (zonder AI, gratis)</option>
            <option value="ai" ${settings.recognizer === 'ai' ? 'selected' : ''}>AI (nauwkeuriger, API-tegoed; nog ${ai.remainingToday} vandaag)</option>
          </select></label>` : ''}
        <button id="plan-concept" class="btn primary">Plan laden en concept maken…</button>
        ${background ? '<button id="bg-concept" class="btn">Concept maken van deze ondergrond</button>' : ''}
        ${background && ai.available && settings.recognizer === 'ai' && this.lastRecognition && this.lastRecognition.cached
          ? '<button id="bg-fresh" class="btn">Opnieuw herkennen met AI</button><p class="hint small">Dezelfde tekening geeft altijd hetzelfde AI-resultaat. Alleen als dat niet goed is: opnieuw laten herkennen (kost API-tegoed); de nieuwe uitkomst geldt daarna.</p>'
          : ''}
        <p class="hint small">${settings.recognizer === 'ai' && ai.available
          ? 'De AI leest ook lijntekeningen en schetsen.'
          : 'Lokaal herkennen werkt het best op <b>gekleurde</b> tuinontwerpen: groen = gazon, donkergroen = haag, bruin/roze = beplanting, grijs/beige = bebouwing en verharding, blauw = water. De schaal wordt gelezen uit een maat met maatlijn (bijv. "12,00 m" of "1250").'}</p>
        <button id="bg-load" class="btn">${background ? 'Ander plan als ondergrond laden…' : 'Alleen als ondergrond laden…'}</button>
        <input type="file" id="bg-file" accept="image/*,application/pdf,.pdf" hidden>
        ${background ? `
          <h3>Schaal</h3>
          <p class="hint small">Huidige schaal: plan is ${formatNumber((background.width || (this.editor.bgImg && this.editor.bgImg.naturalWidth) || 0) * background.scale)} m breed.</p>
          <button id="bg-cal" class="btn">Schaal kalibreren</button>
          <p class="hint">Trek een lijn over een bekende maat (bijv. gevel of tegelpad) en voer de lengte in.</p>
          <label>Transparantie <input id="bg-op" type="range" min="0.1" max="1" step="0.05" value="${escapeHtml(background.opacity)}"></label>
          <button id="bg-del" class="btn danger">Ondergrond verwijderen</button>` : ''}
      `;
    },
    /**
     * Koppelt de velden en knoppen van stap 1.
     * @param {HTMLElement} panel het paneel
     */
    _bind_project(panel) {
      const meta = this.state.meta;
      ['name', 'customer', 'address'].forEach((field) => {
        /**
         * Bewaart het gewijzigde projectveld.
         * @param {Event} event de gebeurtenis
         */
        $(`#m-${field}`, panel).oninput = (event) =>{  { meta[field] = event.target.value; this._save(); if (field === 'name') $('#project-title').textContent = meta.name; }; };
      });
      $('#project-title').textContent = meta.name;
      if ($('#recognizer', panel)) {
        /**
         * Kiest lokale of AI-herkenning.
         * @param {Event} event de gebeurtenis
         */
        $('#recognizer', panel).onchange = (event) =>{  { this.state.settings.recognizer = event.target.value; this._save(); this.renderStepPanel(); }; };
      }
      /**
       * Kiest het sproeiertype voor gazons.
       * @param {Event} event de gebeurtenis
       */
      $('#mth-lawn', panel).onchange = (event) =>{  { this.state.settings.sprinklerType = event.target.value; this.state.settings.radius = null; this._save(); }; };
      panel.querySelectorAll('[data-mth]').forEach((select) => {
        /** Kiest de beregeningsmethode voor dit vlaktype. */
        select.onchange = () => {
          this.checkpoint();
          this.state.settings.methods = { ...(this.state.settings.methods || {}), [select.dataset.mth]: select.value };
          this._applyMethods();
          this.commit();
          this.toast(`${Catalog.areaTypes[select.dataset.mth].label}: ${Catalog.methods[select.value].label}`);
        };
      });
      let concept = false;
      /** Kiest een plan om alleen als ondergrond te laden. */
      $('#bg-load', panel).onclick = () =>{  { concept = false; $('#bg-file', panel).click(); }; };
      if ($('#plan-concept', panel)) {
        /** Kiest een plan om te laden en er een concept van te maken. */
        $('#plan-concept', panel).onclick = () =>{  { concept = true; $('#bg-file', panel).click(); }; };
      }
      if ($('#bg-concept', panel)) {
        /** Maakt een concept van de geladen ondergrond. */
        $('#bg-concept', panel).onclick = () => { this.makeConcept(); };
      }
      if ($('#bg-fresh', panel)) {
        /** Laat de ondergrond opnieuw door de AI herkennen. */
        $('#bg-fresh', panel).onclick = () => { this.makeConcept({ fresh: true }); };
      }
      /**
       * Laadt het gekozen plan.
       * @param {Event} event de gebeurtenis
       */
      $('#bg-file', panel).onchange = (event) =>{  { const file = event.target.files[0]; event.target.value = ''; if (file) this.loadBackground(file, { concept }); }; };
      if ($('#bg-cal', panel)) {
        /** Start het kalibreren van de schaal. */
        $('#bg-cal', panel).onclick = () =>{  { this.editor.setTool('calibrate'); this.toast('Trek een lijn over een bekende maat.'); }; };
        /**
         * Past de transparantie van de ondergrond aan.
         * @param {Event} event de gebeurtenis
         */
        $('#bg-op', panel).oninput = (event) =>{  { this.state.background.opacity = +event.target.value; this.editor.render(); }; };
        /** Bewaart de transparantie. */
        $('#bg-op', panel).onchange = () => { this._save(); };
        /** Verwijdert de ondergrond, na een vraag; ongedaan maken zet hem terug. */
        $('#bg-del', panel).onclick = () => this.removeBackground();
      }
    },

    // --- Stap 2
    /**
     * Paneel van stap 2: tekengereedschap per vlaktype en de lijst met vlakken.
     * @returns {string} HTML van het paneel
     */
    _panel_areas() {
      if (this.guest) return this._panelGuestAreas();
      const rows = this.state.areas.map((area) => `
        <tr data-id="${escapeHtml(area.id)}" class="${this.editor.selection && this.editor.selection.id === area.id ? 'sel' : ''}">
          <td><span class="swatch" data-bg="${Catalog.areaTypes[area.type].stroke}"></span>${escapeHtml(area.name)}</td>
          <td class="num">${formatNumber(Geo.netArea(area, this.state.areas))} m²</td>
        </tr>`).join('');
      const btns = Object.entries(Catalog.areaTypes).map(([typeKey, areaType]) => `
        <div class="area-tool">
          <span class="swatch" data-bg="${areaType.stroke}"></span><span class="lbl">${escapeHtml(areaType.label)}</span>
          ${this.state.background ? `<button class="btn sm" data-tool="wand" data-type="${typeKey}" title="Klik in het plan om het vlak automatisch uit te trekken">Toverstaf</button>` : ''}
          <button class="btn sm" data-tool="polygon" data-type="${typeKey}" title="Vrije vorm">Vrije vorm</button>
          <button class="btn sm" data-tool="rect" data-type="${typeKey}" title="Rechthoek">Rechthoek</button>
        </div>`).join('');
      return `
        <p class="hint">Teken eerst het gazon, daarna beplanting en hagen (druppelirrigatie) en vlakken die nat mogen worden of droog moeten blijven.</p>
        ${btns}
        ${this.state.background ? `<label>Gevoeligheid toverstaf <input id="wand-tol" type="range" min="10" max="120" step="5" value="${escapeHtml(this.state.settings.wandTol || 40)}"></label>
        <p class="hint small"><b>Toverstaf:</b> klik midden in een vlak op het plan; de planner trekt de rand met dezelfde kleur uit. Te veel? Verlaag de gevoeligheid. Te weinig? Verhoog hem.</p>` : ''}
        <p class="hint small"><b>Vrije vorm:</b> klik punten, sluit door op het eerste punt te klikken, dubbel te klikken of Enter. Backspace = laatste punt weg, Shift = hoeken van 45°, Alt = niet op het raster uitlijnen.<br>
        <b>Bewerken:</b> selecteer een vlak; sleep hoekpunten of de middenpunten van randen (nieuw hoekpunt).</p>
        <h3>Vlakken</h3>
        ${rows ? `<table class="list">${rows}</table>` : '<p class="hint">Nog geen vlakken.</p>'}
      `;
    },
    /**
     * Panel of step 2 for a visitor on a phone: choose a kind of area, then how to draw it.
     * @returns {string} HTML of the panel
     */
    _panelGuestAreas() {
      const chosen = this.guestArea || 'lawn';
      const chips = Object.entries(GUEST_AREAS).map(([type, label]) => `<button class="chip" type="button" data-chip="${type}" aria-pressed="${type === chosen}"><span class="swatch" data-bg="${Catalog.areaTypes[type].stroke}"></span>${label}</button>`).join('');
      const rows = this.state.areas.map((area) => `<tr data-id="${escapeHtml(area.id)}"><td><span class="swatch" data-bg="${Catalog.areaTypes[area.type].stroke}"></span>${escapeHtml(area.name)}</td><td class="num">${formatNumber(Geo.netArea(area, this.state.areas))} m²</td></tr>`).join('');
      return `
        <div class="chips" role="group" aria-label="Wat ga je tekenen?">${chips}</div>
        <div class="row draw-row">
          <button class="btn${rows ? '' : ' primary'}" data-tool="polygon" data-type="${chosen}">Hoeken aantikken</button>
          <button class="btn" data-tool="rect" data-type="${chosen}">Rechthoek slepen</button>
          ${this.state.background ? `<button class="btn" data-tool="wand" data-type="${chosen}">Toverstaf</button>` : ''}
        </div>
        ${rows ? `<button id="guest-plan" class="btn primary">Klaar met tekenen, maak mijn plan</button><table class="list">${rows}</table>` : '<p class="hint small">Begin met het gazon. Eén vakje op de tekening is 1 meter.</p>'}
      `;
    },
    /**
     * Koppelt de knoppen en de vlakkenlijst van stap 2.
     * @param {HTMLElement} panel het paneel
     */
    _bind_areas(panel) {
      if ($('#wand-tol', panel)) {
        /**
         * Bewaart de gevoeligheid van de toverstaf.
         * @param {Event} event de gebeurtenis
         */
        $('#wand-tol', panel).onchange = (event) =>{  { this.state.settings.wandTol = +event.target.value; this._save(); }; };
      }
      panel.querySelectorAll('[data-chip]').forEach((chip) => {
        /** Chooses the kind of area to draw. */
        chip.onclick = () => { this.guestArea = chip.dataset.chip; this.renderStepPanel(); };
      });
      panel.querySelectorAll('[data-tool]').forEach((button) => {
        /** Kiest het tekengereedschap voor dit vlaktype. */
        button.onclick = () => { this.editor.setTool(button.dataset.tool, { areaType: button.dataset.type }); };
      });
      panel.querySelectorAll('tr[data-id]').forEach((row) => {
        /** Selecteert het vlak uit de lijst. */
        row.onclick = () =>{  { this.editor.selection = { kind: 'area', id: row.dataset.id }; this.onSelectionChanged(); this.renderStepPanel(); this.editor.render(); }; };
      });
    },

    // --- Stap 3
    /**
     * Paneel van stap 3: systeemelementen en de wateraansluiting.
     * @returns {string} HTML van het paneel
     */
    _panel_system() {
      const settings = this.state.settings;
      const btns = Object.entries(Catalog.elementTypes).map(([kind, elementType]) => {
        const placed = this.state.elements.filter((element) => element.kind === kind).length;
        return `<button class="btn elem" data-kind="${kind}"><span class="badge" data-bg="${elementType.color}">${elementType.short}</span>${escapeHtml(elementType.label)}${placed ? ` <span class="ok">✓${placed > 1 ? ' ' + placed : ''}</span>` : ''}</button>`;
      }).join('');
      return `
        <p class="hint">Plaats de wateraansluiting, de beregeningscomputer en de ventielkast. Waterpunten (tappunten) worden op de hoofdleiding aangesloten.</p>
        ${btns}
        <h3>Wateraansluiting</h3>
        <label>Dynamische waterdruk (bar)<input id="s-pressure" type="number" step="0.1" min="1" max="10" value="${escapeHtml(settings.pressure)}"></label>
        <label>Beschikbaar debiet (m³/u)<input id="s-flow" type="number" step="0.1" min="0.3" max="20" value="${escapeHtml(settings.flow)}"></label>
        <p class="hint small"><b>Emmertest:</b> vul een emmer van 10 liter bij volledig geopende kraan en meet de tijd t (s). Debiet = 36 / t m³/u (bijv. 18 s → 2,0 m³/u). Meet de druk met een manometer terwijl de kraan open staat.</p>
        <p class="hint small">Max. debiet per zone: <b>${formatNumber(Hydraulics.maxZoneLph(this.state) / 1000, 2)} m³/u</b> (${Math.round(Catalog.hydraulics.zoneFlowFactor * 100)}% van het beschikbare debiet).</p>
      `;
    },
    /**
     * Koppelt de knoppen en velden van stap 3.
     * @param {HTMLElement} panel het paneel
     */
    _bind_system(panel) {
      panel.querySelectorAll('[data-kind]').forEach((button) => {
        /** Kiest het gereedschap om dit element te plaatsen. */
        button.onclick = () => { this.editor.setTool('element', { kind: button.dataset.kind }); };
      });
      /**
       * Past de waterdruk aan.
       * @param {Event} event de gebeurtenis
       */
      $('#s-pressure', panel).onchange = (event) =>{  { this.checkpoint(); this.state.settings.pressure = +event.target.value || 3.5; this.commit(); }; };
      /**
       * Past het beschikbare debiet aan.
       * @param {Event} event de gebeurtenis
       */
      $('#s-flow', panel).onchange = (event) =>{  { this.checkpoint(); this.state.settings.flow = +event.target.value || 2; this.commit(); }; };
    },

    // --- Stap 4
    /**
     * Paneel van stap 4: sproeiertype, behuizingen, plaatsen en de neerslagsimulatie.
     * @returns {string} HTML van het paneel
     */
    _panel_sprinklers() {
      const settings = this.state.settings;
      const auto = settings.sprinklerType === 'auto';
      const types = `<label class="radio"><input type="radio" name="stype" value="auto" ${auto ? 'checked' : ''}>
          <span><b>Automatisch: beste type per gazon</b><br><span class="small">Rekent rotators, sproeiers en turbines door en kiest per gazon de indeling met de minste koppen, het minste water buiten het gazon en de minste droge/gele plekken, binnen je assortiment en de waterdruk.</span></span></label>` + ['rotator', 'spray', 'rotor'].map((typeKey) => {
        const sprinklerType = Catalog.sprinklerTypes[typeKey];
        const ok = Catalog.typeAvailable(typeKey);
        return `<label class="radio${ok ? '' : ' off'}"><input type="radio" name="stype" value="${escapeHtml(typeKey)}" ${!auto && Catalog.usableType(settings.sprinklerType) === typeKey ? 'checked' : ''}${ok ? '' : ' disabled'}>
          <span><b>${escapeHtml(sprinklerType.label)}</b>${ok ? '' : ' <span class="small">(niet in je assortiment)</span>'}<br><span class="small">${Geo.nlShort(sprinklerType.rMin, 1)}–${Geo.nlShort(sprinklerType.rMax, 1)} m · ${sprinklerType.pr} mm/u · min. ${Geo.nlShort(sprinklerType.minBar, 1)} bar. ${escapeHtml(sprinklerType.note)}</span></span></label>`;
      }).join('');
      const sim = this.editor.layers.heatmap ? this.sim : null;
      const stats = sim && sim.stats;
      const counts = {};
      this.state.sprinklers.forEach((sprinkler) => { counts[sprinkler.type] = (counts[sprinkler.type] || 0) + 1; });
      const countTxt = Object.entries(counts).map(([typeKey, count]) => `${count}× ${Catalog.sprinklerTypes[typeKey].short}`).join(', ') || 'geen';
      return `
        <h3>Sproeiertype</h3>
        ${types}
        ${auto
          ? ['rotator', 'spray', 'rotor'].filter((typeKey) => Catalog.typeAvailable(typeKey)).map((typeKey) => this._bodySelect(`body-lawn-${typeKey}`, `Behuizing gazon (${Catalog.sprinklerTypes[typeKey].short.toLowerCase()})`, typeKey)).join('')
          : this._bodySelect('body-lawn', 'Behuizing gazon', Catalog.usableType(settings.sprinklerType))}
        ${this._bodySelect('body-bed', 'Behuizing beplanting', `bed-${settings.bedSprinklerType || 'spray'}`)}
        ${auto ? '' : `<label class="inline"><input type="checkbox" id="r-auto" ${settings.radius ? '' : 'checked'}> Worpwijdte automatisch</label>
        ${settings.radius ? `<label>Worpwijdte (m)<input id="r-val" type="number" step="0.1" value="${escapeHtml(settings.radius)}"></label>` : ''}`}
        <button id="auto-place" class="btn primary">Automatisch plaatsen</button>
        <p class="hint small">Plaatst sproeiers op alle gazons en in beplanting waarvoor <b>Sproeiers</b> als methode gekozen is (stap 1). Kop (MP-model), worp, sproeihoek en richting worden daarbij automatisch optimaal afgesteld, ook bij handmatig plaatsen en verslepen.</p>
        <button id="tune-spr" class="btn">Alle koppen opnieuw afstellen</button>
        <h3>Zelf een kop plaatsen</h3>
        ${this._manualPick()}
        <div class="row">
          <button class="btn" id="manual-place">Plaatsen</button>
          <button class="btn" id="manual-strip">Strooksproeier</button>
        </div>
        <button class="btn danger" id="clear-spr">Alle sproeiers verwijderen</button>
        <p class="hint small">Smalle stroken (&lt; ${window.Planner.NARROW_WIDTH} m) krijgen automatisch strooksproeiers. Bij handmatig plaatsen op een rand of hoek wordt de sproeihoek automatisch ingesteld. Sleep een sproeier om te verplaatsen; pas sproeihoek en worpwijdte aan in het eigenschappenpaneel.</p>
        <h3>Neerslagsimulatie</h3>
        <p class="small">Sproeiers: ${countTxt}</p>
        ${stats ? `
          <table class="kv">
            <tr><td>Gem. neerslag gazon</td><td>${formatNumber(stats.mean)} mm/u</td></tr>
            <tr><td>Gelijkmatigheid (DU)</td><td class="${stats.du >= 0.7 ? 'good' : stats.du >= 0.55 ? 'warn' : 'bad'}">${formatNumber(stats.du * 100, 0)}%</td></tr>
            <tr><td>Droge plekken</td><td class="${stats.dryPct < 2 ? 'good' : stats.dryPct < 6 ? 'warn' : 'bad'}">${formatNumber(stats.dryPct)}%</td></tr>
            <tr><td>Water op droog te houden vlakken</td><td class="${sim.overspray < 0.5 ? 'good' : 'warn'}">${formatNumber(sim.overspray)} m²</td></tr>
          </table>
          <div class="legend"><span data-bg="#d32f2f"></span>droog <span data-bg="#ffc107"></span>weinig <span data-bg="#388e3c"></span>goed <span data-bg="#1e88e5"></span>veel</div>
          <p class="hint small">Streefwaarde gelijkmatigheid ≥ 70% (goed), ≥ 55% (acceptabel).</p>`
        : '<p class="hint">Zet de laag <b>Neerslagkaart</b> aan om de verdeling te zien.</p>'}
      `;
    },
    /**
     * Koppelt de keuzes en knoppen van stap 4.
     * @param {HTMLElement} panel het paneel
     */
    _bind_sprinklers(panel) {
      const settings = this.state.settings;
      panel.querySelectorAll('input[name=stype]').forEach((radio) => {
        /** Kiest het sproeiertype. */
        radio.onchange = () =>{  { settings.sprinklerType = radio.value; settings.radius = null; this._save(); this.renderStepPanel(); }; };
      });
      if ($('#r-auto', panel)) {
        /**
         * Zet de automatische worpwijdte aan of uit.
         * @param {Event} event de gebeurtenis
         */
        $('#r-auto', panel).onchange = (event) =>{  { settings.radius = event.target.checked ? null : Catalog.sprinklerTypes[Catalog.usableType(settings.sprinklerType)].rDefault; this._save(); this.renderStepPanel(); }; };
      }
      if ($('#r-val', panel)) {
        /**
         * Past de vaste worpwijdte aan (binnen het bereik van het type).
         * @param {Event} event de gebeurtenis
         */
        $('#r-val', panel).onchange = (event) =>{  { const sprinklerType = Catalog.sprinklerTypes[Catalog.usableType(settings.sprinklerType)]; settings.radius = Math.max(sprinklerType.rMin, Math.min(sprinklerType.rMax, +event.target.value || sprinklerType.rDefault)); this._save(); this.renderStepPanel(); }; };
      }
      /** Plaatst de sproeiers automatisch. */
      $('#auto-place', panel).onclick = () => { this.autoPlace(); };
      /** Stelt alle koppen opnieuw af. */
      $('#tune-spr', panel).onclick = () => {
        if (!this.state.sprinklers.length) { this.toast('Plaats eerst sproeiers.', true); return; }
        this.checkpoint();
        const count = this.tuneHeads();
        this.commit();
        this.toast(count ? `${count} kop${count === 1 ? '' : 'pen'} bijgesteld. Controleer de neerslagkaart.` : 'Alle koppen staan al optimaal afgesteld.');
      };
      /** Kiest het gereedschap om de gekozen kop te plaatsen. */
      $('#manual-place', panel).onclick = () => {
        const choice = this._manualChoice();
        this.editor.setTool('sprinkler', { type: choice.type, body: choice.body, model: choice.model });
      };
      ['body-lawn', 'body-lawn-rotator', 'body-lawn-spray', 'body-lawn-rotor', 'body-bed'].forEach((id) => {
        const select = $(`#${id}`, panel);
        if (!select) return;
        /** Bewaart de gekozen behuizing voor automatisch plaatsen. */
        select.onchange = () => {
          settings.bodies = { ...(settings.bodies || {}) };
          if (select.value) settings.bodies[select.dataset.key] = select.value; else delete settings.bodies[select.dataset.key];
          this._save();
        };
      });
      const bodySelect = $('#m-body', panel), nozzleSelect = $('#m-noz', panel);
      if (bodySelect) {
        /** Kiest de behuizing voor Zelf een kop plaatsen. */
        bodySelect.onchange = () =>{  { this.manual = { body: bodySelect.value || null, model: null }; this.renderStepPanel(); }; };
      }
      if (nozzleSelect) {
        /** Kiest de nozzle voor Zelf een kop plaatsen. */
        nozzleSelect.onchange = () =>{  { this.manual = { ...(this.manual || {}), model: nozzleSelect.value || null }; this.renderStepPanel(); }; };
      }
      /** Kiest het gereedschap voor een strooksproeier. */
      $('#manual-strip', panel).onclick = () => { this.editor.setTool('sprinkler', { type: 'strip' }); };
      /** Verwijdert alle sproeiers na bevestiging. */
      $('#clear-spr', panel).onclick = async () => {
        const planState = this.state;
        if (!planState.sprinklers.length) return;
        if (!(await AquatechCommon.askConfirm({ title: 'Sproeiers verwijderen', text: 'Alle sproeiers verwijderen?', confirm: 'Verwijderen', danger: true })) || planState !== this.state) return;
        this.checkpoint();
        this.state.sprinklers = [];
        this._pruneZones();
        this.commit();
      };
    },

    // --- Stap 5
    /**
     * Paneel van stap 5: zones met debiet en druk, en de leidinglengtes.
     * @returns {string} HTML van het paneel
     */
    _panel_zones() {
      const calc = this.state.calc;
      const zoneResults = calc ? calc.zones.filter((zoneResult) => !zoneResult.empty) : [];
      const rows = zoneResults.map((zoneResult) => `
        <tr>
          <td><span class="swatch" data-bg="${escapeHtml(zoneResult.zone.color)}"></span>${escapeHtml(zoneResult.zone.name)}</td>
          <td>${escapeHtml(Catalog.groups[zoneResult.zone.group].label)}</td>
          <td class="num">${zoneResult.members.length}</td>
          <td class="num">${formatNumber(zoneResult.q / 1000, 2)}</td>
          <td class="num ${zoneResult.ok ? 'good' : 'bad'}">${formatNumber(zoneResult.critical, 2)}</td>
        </tr>`).join('');
      const pipeTot = {};
      if (calc) calc.pipes.forEach((pipe) => { pipeTot[pipe.dn] = (pipeTot[pipe.dn] || 0) + pipe.len; });
      return `
        <p class="hint">Sproeiers worden per type gegroepeerd in zones die binnen het beschikbare debiet (${formatNumber(Hydraulics.maxZoneLph(this.state) / 1000, 2)} m³/u) blijven. Leidingen worden als kortste boomstructuur vanaf de ventielkast berekend, inclusief drukverlies (Hazen-Williams).</p>
        <button id="auto-zones" class="btn primary">Zones automatisch indelen</button>
        <p class="hint small">Een sproeier handmatig naar een andere zone verplaatsen? Selecteer de sproeier en kies de zone in het eigenschappenpaneel.</p>
        ${rows ? `
          <table class="list zones">
            <tr><th>Zone</th><th>Type</th><th>Aantal</th><th>m³/u</th><th>bar*</th></tr>
            ${rows}
          </table>
          <p class="hint small">* druk bij de laatste sproeier, na aftrek van de verliezen in hoofdleiding, ventiel en leidingen.</p>
          <h3>Leidingen</h3>
          <table class="kv">${Object.keys(pipeTot).sort((left, right) => left - right).map((dn) => `<tr><td>PE ${dn} mm</td><td>${formatNumber(pipeTot[dn])} m</td></tr>`).join('')}</table>`
        : '<p class="hint">Nog geen zones.</p>'}
      `;
    },
    /**
     * Koppelt de knop van stap 5.
     * @param {HTMLElement} panel het paneel
     */
    _bind_zones(panel) {
      /** Deelt de zones automatisch in. */
      $('#auto-zones', panel).onclick = () => { this.autoZones(); };
    },

    // --- Stap 6
    /**
     * Paneel van stap 6: stuklijst, controle en export.
     * @returns {string} HTML van het paneel
     */
    _panel_bom() {
      const settings = this.state.settings;
      if (!this.state.zones.length && Hydraulics.hasIrrigation(this.state)) {
        Hydraulics.autoZones(this.state);
        Hydraulics.calculate(this.state);
      }
      let rows = [];
      try { rows = this.state.calc ? BOM.build(this.state) : []; } catch (error) { console.error(error); }
      const missing = rows.missing || [];
      const total = rows.reduce((sum, row) => sum + row.total, 0);
      const amounts = this._amounts();
      const schedule = this.state.calc ? BOM.schedule(this.state) : [];
      const levels = Object.entries(Catalog.levels).map(([levelKey, level]) => `
        <label class="radio"><input type="radio" name="level" value="${escapeHtml(levelKey)}" ${settings.level === levelKey ? 'checked' : ''}><span><b>${level.label}</b> – <span class="small">${escapeHtml(level.desc)}</span></span></label>`).join('');
      return `
        ${this._publicPriceCard(rows)}
        <h3>Uitvoeringsniveau</h3>
        ${levels}
        <button id="btn-export-xlsx" class="btn primary">Exporteer naar Excel</button>
        <div class="row">
          <button id="btn-export-png" class="btn">Plan als PNG</button>
          <button id="btn-print" class="btn">Afdrukken</button>
        </div>
        ${this._serverAvailable() && this._can('offertes.bewerken') ? (this.review && this.review.status !== 'goedgekeurd'
          ? '<button id="btn-quote" class="btn" disabled>Offerte maken van dit plan</button><p class="hint small">Een offerte kan pas als het plan is goedgekeurd (knop bovenaan het paneel).</p>'
          : '<button id="btn-quote" class="btn">Offerte maken van dit plan</button>') : ''}
        <h3>Beregeningsschema</h3>
        <div class="row">
          <label>Weekgift (mm)<input id="t-mm" type="number" min="5" max="50" value="${escapeHtml(settings.targetMm)}"></label>
          <label>Beurten/week<input id="t-ses" type="number" min="1" max="7" value="${escapeHtml(settings.sessions)}"></label>
        </div>
        ${schedule.length ? `<table class="list"><tr><th>Zone</th><th>mm/u</th><th>min/beurt</th></tr>
          ${schedule.map((entry) => `<tr><td><span class="swatch" data-bg="${escapeHtml(entry.zone.color)}"></span>${escapeHtml(entry.zone.name)}</td><td class="num">${formatNumber(entry.pr, 0)}</td><td class="num">${Math.round(entry.minutesSession)}</td></tr>`).join('')}</table>` : ''}
        <h3>Stuklijst (${rows.length} regels)</h3>
        ${rows.length ? `<table class="list bom">
          <tr><th>Omschrijving</th><th>Aantal</th>${amounts === 'none' ? '' : `<th>${amounts === 'unit' ? 'Prijs' : 'Totaal'}</th>`}</tr>
          ${rows.map((row) => `<tr title="${escapeHtml(row.code)}${row.sku ? ' / ' + escapeHtml(row.sku) : ''}${row.notes ? ' – ' + escapeHtml(row.notes) : ''}"><td>${row.url ? `<a href="${escapeHtml(row.url)}" target="_blank" rel="noopener">${escapeHtml(row.name)}</a>` : escapeHtml(row.name)}</td><td class="num">${row.qty} ${escapeHtml(row.unit)}</td>${amounts === 'none' ? '' : `<td class="num">${formatEuro(amounts === 'unit' ? row.price : row.total)}</td>`}</tr>`).join('')}
          ${amounts === 'total' ? `<tr class="total"><td>Totaal excl. btw${rows.every((row) => row.url) ? '' : ' (indicatief)'}</td><td></td><td class="num">${formatEuro(total)}</td></tr>` : ''}
        </table>` : '<p class="hint">Nog geen onderdelen – plaats sproeiers en deel zones in.</p>'}
        ${missing.length && (this._can('offertes.bewerken') || this._can('artikelen.bewerken')) ? `<h3>Niet in je assortiment (${missing.length})</h3>
          <p class="hint small">Deze onderdelen zijn nodig, maar staan niet als artikel in Artikelen of de webshop. Ze tellen niet mee in de stuklijst en de offerte.${this._can('artikelen.bewerken') ? ' <a href="../artikelen/">Artikel toevoegen</a>' : ''}</p>
          <table class="list bom missing">${missing.map((row) => `<tr title="${escapeHtml(row.code)}"><td>${escapeHtml(row.name)} <span class="small">(${escapeHtml(row.code)})</span></td><td class="num">${row.qty} ${escapeHtml(row.unit)}</td></tr>`).join('')}</table>` : ''}
        ${this._cartForm(rows)}
        ${this._shopStatus(rows)}
      `;
    },
    /**
     * Knop onder de stuklijst die al het materiaal in één keer in de winkelwagen van de webshop zet
     * (een gewoon formulier naar de winkel: prijzen, btw, subartikelen en voorraad bepaalt de winkel zelf).
     * @param {object[]} rows de regels van de stuklijst (code, qty, unit: de winkel rekent om of laat een artikel in een andere eenheid weg)
     * @param {{ anonymous?: boolean }} [options] anonymous: voor een bezoeker zonder account (de aanroeper weet dat er besteld kan worden)
     * @returns {string} HTML, leeg als de webshop niet bestelbaar is of er geen regels zijn
     */
    _cartForm(rows, { anonymous = false } = {}) {
      if (!anonymous && (!this.shop || !this.shop.ordering)) return '';
      if (!rows.length) return '';
      const fields = this._cartFields(rows).map(({ code, qty, unit }) => `<input type="hidden" name="q:${escapeHtml(code)}" value="${escapeHtml(String(qty))}"><input type="hidden" name="u:${escapeHtml(code)}" value="${escapeHtml(unit)}">`).join('');
      return `<form class="to-cart" method="post" action="../../winkelwagen/planner/">${fields}
        <button type="submit" class="btn primary">${anonymous ? 'Materiaal bestellen' : 'Alles in winkelwagen'}</button>
        <p class="hint small">${anonymous ? 'Het materiaal gaat in je winkelwagen. Je bestelt als gast of met een account en laat het bezorgen.' : 'Zet het materiaal uit deze stuklijst in je winkelwagen in de webshop. Prijzen en voorraad zie je daar.'}</p>
      </form>`;
    },
    /**
     * The order lines of the parts list for the cart of the webshop, one per article.
     * @param {object[]} rows rows of the parts list
     * @returns {Array<{code: string, qty: number, unit: string}>} the lines
     */
    _cartFields(rows) {
      // One article can stand for two parts: one field per article, because the shop skips a field that comes twice. In
      // another unit it cannot be added up; that line goes under the planner code, so the shop reports what it leaves out.
      const lines = new Map();
      for (const row of rows) {
        const unit = row.unit || '';
        const known = lines.get(row.ownCode);
        if (known && known.unit === unit) known.qty += row.qty;
        else lines.set(known ? row.code : row.ownCode, { qty: row.qty, unit });
      }
      return [...lines].map(([code, line]) => ({ code, ...line }));
    },
    /**
     * Prijsindicatie voor een bezoeker zonder account: totaal incl. btw van de stuklijst met twee knoppen,
     * materiaal bestellen (winkelwagen, bezorgen) en een offerte voor de aanleg (het indienformulier).
     * @param {object[]} rows de regels van de stuklijst
     * @returns {string} HTML, leeg als er geen openbare prijzen zijn of geen regels
     */
    _publicPriceCard(rows) {
      const price = this._publicPrice(rows);
      if (!price) return '';
      const partial = price.partial ? ' Niet alle onderdelen hebben een prijs: het totaal is dan lager dan het materiaal dat je nodig hebt.' : '';
      const order = price.ordering ? this._cartForm(rows, { anonymous: true }) : '';
      const quote = this.drawing && this.drawing.enabled ? '<button type="button" id="btn-public-quote" class="btn">Offerte voor aanleg aanvragen</button><p class="hint small">Een installateur controleert je tekening en stuurt een offerte. Geen verplichtingen.</p>' : '';
      return `<div class="public-price"><h3>Prijsindicatie voor jouw tuin</h3>
        <div class="public-price-total">${formatEuro(price.total)}<small>incl. btw, materiaal voor je tekening · exclusief bezorgkosten</small></div>
        ${order}${quote}
        <p class="hint small">Indicatie op basis van de webshopprijzen.${partial} Voorraad en bezorgkosten zie je in de winkelwagen.</p></div>`;
    },
    /**
     * Total of the parts list incl. btw at the prices of the webshop, for a visitor without an account.
     * @param {object[]} rows rows of the parts list (with `missing`: parts without an article)
     * @returns {{total: number, partial: boolean, ordering: boolean}|null} null without public prices
     */
    _publicPrice(rows) {
      const info = ANON && window.ShopCatalog && window.ShopCatalog.publicInfo;
      const priced = info ? rows.filter((row) => row.shop) : [];
      if (!priced.length) return null;
      const total = priced.reduce((sum, row) => sum + row.total * (1 + ((Catalog.articles[row.code] || {}).vatRate ?? 21) / 100), 0);
      return { total, partial: priced.length < rows.length || Boolean(rows.missing && rows.missing.length), ordering: info.ordering };
    },
    /**
     * Regel onder de stuklijst over het eigen assortiment en de webshopprijzen.
     * @param {object[]} rows regels van de stuklijst
     * @returns {string} HTML van de regel
     */
    _shopStatus(rows) {
      const info = window.ShopCatalog && window.ShopCatalog.info;
      const admin = this._can('webshop.inzien') ? ' <a href="../beheer/#webshop">Webshop koppelen</a>' : '';
      const own = window.ShopCatalog && window.ShopCatalog.assortment && (this._can('offertes.bewerken') || this._can('artikelen.bewerken'));
      const ownText = own ? `<p class="hint small">${ownArticlesText(window.ShopCatalog.assortment.length, window.ShopCatalog.unknownCodes)}</p>` : '';
      if (!info) return ownText || (this._serverAvailable() ? `<p class="hint small">Prijzen zijn indicatief.${admin}</p>` : '');
      const linked = rows.filter((row) => row.url).length;
      return `${ownText}<p class="hint small">Prijzen uit de webshop (${escapeHtml(info.shop.replace(/^https?:\/\//, ''))}), bijgewerkt ${new Date(info.syncedAt).toLocaleDateString('nl-NL')}: ${linked} van ${rows.length} regels gekoppeld.${admin.replace('Webshop koppelen', 'Koppeling beheren')}</p>`;
    },
    /**
     * Koppelt de keuzes en knoppen van stap 6.
     * @param {HTMLElement} panel het paneel
     */
    _bind_bom(panel) {
      const settings = this.state.settings;
      panel.querySelectorAll('input[name=level]').forEach((radio) => {
        /** Kiest het uitvoeringsniveau. */
        radio.onchange = () =>{  { settings.level = radio.value; this._save(); this.renderStepPanel(); }; };
      });
      /** Exporteert naar Excel. */
      $('#btn-export-xlsx', panel).onclick = () => { this.exportExcel(); };
      /** Exporteert de tekening als PNG. */
      $('#btn-export-png', panel).onclick = () => { this.exportPlanPng(); };
      /** Drukt de pagina af. */
      $('#btn-print', panel).onclick = () => { window.print(); };
      const publicQuote = $('#btn-public-quote', panel);
      if (publicQuote) {
        /** Opent het indienformulier voor een offerte (planner zonder account). */
        publicQuote.onclick = () => { this.openSubmit(); };
      }
      const quote = $('#btn-quote', panel);
      if (quote) {
        /** Gaat naar Offertes met dit plan. */
        quote.onclick = () => { this.makeQuote(); };
      }
      /**
       * Past de weekgift aan.
       * @param {Event} event de gebeurtenis
       */
      $('#t-mm', panel).onchange = (event) =>{  { settings.targetMm = Math.max(1, +event.target.value || 20); this._save(); this.renderStepPanel(); }; };
      /**
       * Past het aantal beurten per week aan.
       * @param {Event} event de gebeurtenis
       */
      $('#t-ses', panel).onchange = (event) =>{  { settings.sessions = Math.max(1, Math.min(7, +event.target.value || 3)); this._save(); this.renderStepPanel(); }; };
    },

    // --- Eigenschappenpaneel
    /** Toont het eigenschappenpaneel van het geselecteerde vlak, de sproeier of het element. */
    onSelectionChanged() {
      const propsPanel = $('#props');
      const selection = this.editor.selection;
      const obj = this.findObject(selection);
      document.body.classList.toggle('has-sel', !!obj);
      if (!obj) {
        propsPanel.innerHTML = '<p class="hint">Selecteer een vlak, sproeier of element om de eigenschappen te bewerken.</p>';
        return;
      }
      const activeVertex = this.editor.activeVertex;
      if (activeVertex && !(selection.kind === 'area' && activeVertex.id === obj.id && obj.pts[activeVertex.index])) this.editor.activeVertex = null;
      if (selection.kind === 'area') propsPanel.innerHTML = this._propsArea(obj);
      else if (selection.kind === 'sprinkler') propsPanel.innerHTML = this._propsSprinkler(obj);
      else propsPanel.innerHTML = this._propsElement(obj);
      this._bindProps(propsPanel, selection, obj);
    },
    /**
     * Eigenschappen van een vlak: naam, type, maten, vorm aanpassen en de beregening.
     * @param {object} area het vlak
     * @returns {string} HTML van het paneel
     */
    _propsArea(area) {
      const activeVertex = this.editor.activeVertex && this.editor.activeVertex.id === area.id ? this.editor.activeVertex : null;
      const opts = Object.entries(Catalog.areaTypes).map(([typeKey, typeInfo]) => `<option value="${escapeHtml(typeKey)}" ${area.type === typeKey ? 'selected' : ''}>${escapeHtml(typeInfo.label)}</option>`).join('');
      let extra = '';
      const areaType = Catalog.areaTypes[area.type];
      if (areaType.methods && area.pts.length >= 3) {
        const method = Hydraulics.methodOf(this.state, area);
        const defaultMethod = (this.state.settings.methods && this.state.settings.methods[area.type]) || areaType.defaultMethod;
        const methodOptions = `<option value="">Standaard (${escapeHtml(Catalog.methods[defaultMethod].label)})</option>` + areaType.methods.map((methodKey) => `<option value="${escapeHtml(methodKey)}" ${area.method === methodKey ? 'selected' : ''}>${escapeHtml(Catalog.methods[methodKey].label)}</option>`).join('');
        extra = `<label>Beregening<select data-f="method">${methodOptions}</select></label><p class="hint small">${escapeHtml(Catalog.methods[method].desc)}</p>`;
        if (method === 'dripline') {
          const dripInfo = Hydraulics.dripInfo(area, method);
          extra += `<table class="kv"><tr><td>Druppelslang</td><td>${dripInfo.lengthM} m</td></tr><tr><td>Rijafstand</td><td>${formatNumber(dripInfo.spacing * 100, 0)} cm</td></tr><tr><td>Debiet</td><td>${formatNumber(dripInfo.lph / 60)} l/min</td></tr><tr><td>Gift</td><td>${formatNumber(dripInfo.mmh)} mm/u</td></tr></table>`;
        } else if (method === 'drippers') {
          const dripInfo = Hydraulics.dripInfo(area, method);
          extra += `<table class="kv"><tr><td>Druppelaars</td><td>${dripInfo.count} × ${formatNumber(Catalog.drippers.lph, 0)} l/u</td></tr><tr><td>Aanvoerbuis 16 mm</td><td>${dripInfo.supplyM} m</td></tr><tr><td>Microbuis</td><td>${dripInfo.microM} m</td></tr><tr><td>Debiet</td><td>${formatNumber(dripInfo.lph / 60)} l/min</td></tr><tr><td>Gift</td><td>${formatNumber(dripInfo.mmh)} mm/u</td></tr></table>`;
        } else if (method === 'sprinklers') {
          const count = this.state.sprinklers.filter((sprinkler) => sprinkler.areaId === area.id).length;
          extra += `<table class="kv"><tr><td>Sproeiers</td><td>${count}</td></tr></table><button class="btn" data-act="bedplace">Sproeiers opnieuw plaatsen</button>`;
        }
      }
      if (area.type === 'lawn') {
        const rect = Geo.minWidthRect(area.pts);
        extra = `<table class="kv"><tr><td>Min. breedte</td><td>${formatNumber(rect.width, 2)} m</td></tr></table><button class="btn primary" data-act="autoplace">Sproeiers plaatsen in dit vlak</button>`;
      }
      return `
        <h3>Vlak</h3>
        <label>Naam<input data-f="name" value="${escapeHtml(area.name)}"></label>
        <label>Type<select data-f="type">${opts}</select></label>
        <table class="kv"><tr><td>Oppervlak</td><td>${formatNumber(Geo.netArea(area, this.state.areas))} m²</td></tr><tr><td>Omtrek</td><td>${formatNumber(Geo.perimeter(area.pts))} m</td></tr><tr><td>Hoekpunten</td><td>${area.pts.length}</td></tr></table>
        <div class="shape-edit">
          <p class="hint small">Vorm aanpassen: sleep een hoekpunt (□), sleep een middenstip (●) voor een extra punt, tik een hoekpunt aan en kies <b>Punt verwijderen</b>${this.editor.touch ? '' : ' (of Delete / dubbelklik)'}.</p>
          ${activeVertex ? `<button class="btn" data-act="vertexdel" ${area.pts.length <= 3 ? 'disabled' : ''}>Punt ${activeVertex.index + 1} verwijderen</button>` : ''}
          <button class="btn" data-act="redraw">Opnieuw tekenen</button>
        </div>
        ${extra}
        <button class="btn danger" data-act="delete">Verwijderen</button>`;
    },
    /**
     * Eigenschappen van een sproeier: type, worp en hoek (of strookmaat), richting, zone en druk.
     * @param {object} sprinkler de sproeier
     * @returns {string} HTML van het paneel
     */
    _propsSprinkler(sprinkler) {
      const sprinklerType = Catalog.sprinklerTypes[sprinkler.type];
      const typeOpts = Object.entries(Catalog.sprinklerTypes).map(([typeKey, typeInfo]) => `<option value="${escapeHtml(typeKey)}" ${sprinkler.type === typeKey ? 'selected' : ''}${Catalog.typeAvailable(typeKey) || sprinkler.type === typeKey ? '' : ' disabled'}>${escapeHtml(typeInfo.label)}${Catalog.typeAvailable(typeKey) ? '' : ' (niet in assortiment)'}</option>`).join('');
      const zoneOpts = `<option value="">– geen –</option>` + this.state.zones.map((zone) => `<option value="${escapeHtml(zone.id)}" ${sprinkler.zone === zone.id ? 'selected' : ''}>${escapeHtml(zone.name)} (${escapeHtml(Catalog.groups[zone.group].label)})</option>`).join('');
      let pressure = null;
      if (this.state.calc) this.state.calc.zones.forEach((zoneResult) => (zoneResult.members || []).forEach((member) => { if (member.ref === sprinkler) pressure = member.pressure; }));
      const geometry = sprinkler.type === 'strip'
        ? `<label>Breedte (m)<input data-f="width" type="number" step="0.1" min="${sprinklerType.wMin}" max="${sprinklerType.wMax}" value="${escapeHtml(sprinkler.width)}"></label>
           <label>Lengte (m)<input data-f="len" type="number" step="0.1" min="${sprinklerType.lMin}" max="${sprinklerType.lMax}" value="${escapeHtml(sprinkler.len)}"></label>`
        : this._propsHead(sprinkler);
      const minBar = Catalog.headMinBar(sprinkler);
      return `
        <h3>Sproeier</h3>
        <label>Type<select data-f="type">${typeOpts}</select></label>
        ${geometry}
        <label>Richting (°)<input data-f="start" type="number" step="5" value="${escapeHtml(sprinkler.start)}"></label>
        <div class="row"><button class="btn sm" data-rot="-15">⟲ 15°</button><button class="btn sm" data-rot="15">⟳ 15°</button><button class="btn sm" data-rot="90">⟳ 90°</button></div>
        <label>Zone<select data-f="zone">${zoneOpts}</select></label>
        <table class="kv">
          <tr><td>Debiet</td><td>${formatNumber(Catalog.sprinklerFlowLph(sprinkler) / 60, 2)} l/min</td></tr>
          <tr><td>Neerslag</td><td>${formatNumber(Catalog.headPr(sprinkler), 1)} mm/u</td></tr>
          <tr><td>Min. druk</td><td>${Geo.nlShort(minBar, 1)} bar</td></tr>
          ${pressure != null ? `<tr><td>Berekende druk</td><td class="${pressure >= minBar ? 'good' : 'bad'}">${formatNumber(pressure, 2)} bar</td></tr>` : ''}
        </table>
        <button class="btn danger" data-act="delete">Verwijderen</button>`;
    },
    /**
     * Keuzelijst met behuizingen voor automatisch plaatsen (`key` = sproeiertype of bed-<type>).
     * @param {string} id id van de keuzelijst
     * @param {string} label tekst ervoor
     * @param {string} key sproeiertype, voor beplanting met `bed-` ervoor
     * @returns {string} HTML van de keuzelijst (leeg zonder behuizingen)
     */
    _bodySelect(id, label, key) {
      const type = key.replace(/^bed-/, '');
      const list = Catalog.bodiesFor(type);
      if (!list.length) return '';
      const cur = this._bodyFor(key);
      return `<label>${escapeHtml(label)}<select id="${id}" data-key="${escapeHtml(key)}"><option value="">Generiek (stuklijst)</option>${list.map((body) =>
        `<option value="${escapeHtml(body.key)}" ${cur === body.key ? 'selected' : ''}>${escapeHtml(`${body.brand} ${body.name}`.trim())}</option>`).join('')}</select></label>`;
    },
    /**
     * Keuze voor Zelf een kop plaatsen: behuizing, nozzle en daaruit het sproeiertype.
     * @returns {{body: string|null, model: string|null, type: string, nozzles: object[]}} de keuze en de passende nozzles
     */
    _manualChoice() {
      const manual = this.manual || {};
      const body = manual.body && Catalog.bodies[manual.body] && Catalog.available(Catalog.bodies[manual.body].code) ? Catalog.bodies[manual.body] : null;
      const nozzles = Object.values(Catalog.nozzles).filter((candidate) => (!body || candidate.mount === body.mount) && Catalog.available(candidate.code));
      const chosenNozzle = manual.model && nozzles.find((candidate) => candidate.key === manual.model);
      const groups = [...new Set(nozzles.map((candidate) => candidate.group))];
      const lawnType = Catalog.usableType(this.state.settings.sprinklerType);
      const type = chosenNozzle ? chosenNozzle.group : !body || groups.includes(lawnType) ? lawnType : groups[0] || lawnType;
      return { body: body ? body.key : null, model: chosenNozzle ? chosenNozzle.key : null, type, nozzles };
    },
    /**
     * Keuzelijsten voor Zelf een kop plaatsen: behuizing en nozzle (per sproeiergroep).
     * @returns {string} HTML van de keuzelijsten
     */
    _manualPick() {
      const choice = this._manualChoice();
      const bodyOpts = Object.values(Catalog.bodies).filter((body) => Catalog.available(body.code)).map((body) => `<option value="${escapeHtml(body.key)}" ${choice.body === body.key ? 'selected' : ''}>${escapeHtml(`${body.brand} ${body.name}`.trim())}</option>`).join('');
      /**
       * Sector als tekst, bijv. "90–210°".
       * @param {number} low begin in graden
       * @param {number} high einde in graden
       * @returns {string} de tekst
       */
      const range = (low, high) => (low === high ? `${low}°` : `${low}–${high}°`);
      const byGroup = {};
      choice.nozzles.forEach((nozzle) => { (byGroup[nozzle.group] = byGroup[nozzle.group] || []).push(nozzle); });
      const nozOpts = Object.entries(byGroup).map(([group, list]) => `<optgroup label="${escapeHtml(Catalog.sprinklerTypes[group] ? Catalog.sprinklerTypes[group].short : group)}">${list.map((nozzle) => {
        const radiusRange = Catalog.nozzleRange(nozzle, { body: choice.body });
        return `<option value="${escapeHtml(nozzle.key)}" ${choice.model === nozzle.key ? 'selected' : ''}>${escapeHtml(nozzle.name)} · ${Geo.nlShort(radiusRange.rMin, 1)}–${Geo.nlShort(radiusRange.rMax, 1)} m · ${nozzle.arcs.map((arc) => range(arc[0], arc[1])).join(' / ')}</option>`;
      }).join('')}</optgroup>`).join('');
      return `<label>Behuizing<select id="m-body"><option value="">Generiek (${escapeHtml(Catalog.sprinklerTypes[choice.type].short)})</option>${bodyOpts}</select></label>
        <label>Nozzle<select id="m-noz"><option value="">Automatisch (past zich aan de plek aan)</option>${nozOpts}</select></label>
        <p class="hint small">Kies een behuizing (pop-uphoogte) en nozzle en tik op <b>Plaatsen</b>: op een hoek of rand stelt de sproeihoek zich in, de worp staat op de volle worp van de nozzle. Daarna in te stellen in het eigenschappenpaneel of met de grepen in de tekening.</p>`;
    },
    /**
     * Kop met nozzle uit de bibliotheek: behuizing, nozzle en het instelbereik voor worp en sproeihoek.
     * @param {object} sprinkler de sproeier
     * @returns {string} HTML van de velden
     */
    _propsHead(sprinkler) {
      /**
       * Sector als tekst, bijv. "90–210°".
       * @param {number} low begin in graden
       * @param {number} high einde in graden
       * @returns {string} de tekst
       */
      const range = (low, high) => (low === high ? `${low}°` : `${low}–${high}°`);
      const bodies = Catalog.bodiesFor(sprinkler.type);
      const body = Catalog.bodyOf(sprinkler);
      const headRange = Catalog.headRange(sprinkler);
      const nozzle = headRange.nozzle;
      const bodyOpts = `<option value="">Generiek</option>` + bodies.map((bodyOption) => `<option value="${escapeHtml(bodyOption.key)}" ${sprinkler.body === bodyOption.key ? 'selected' : ''}>${escapeHtml(`${bodyOption.brand} ${bodyOption.name}`.trim())}</option>`).join('');
      const auto = Catalog.autoNozzle(sprinkler.type, sprinkler.r, sprinkler.arc, body ? body.key : null);
      const nozOpts = (sprinkler.type === 'rotator' || body ? `<option value="">Automatisch${auto ? ` (${escapeHtml(auto.name)})` : ''}</option>` : '<option value="">Generiek</option>')
        + Catalog.nozzlesFor(sprinkler.type, body ? body.key : null).map((candidate) => {
          const radiusRange = Catalog.nozzleRange(candidate, sprinkler);
          return `<option value="${escapeHtml(candidate.key)}" ${sprinkler.model === candidate.key ? 'selected' : ''}>${escapeHtml(candidate.name)} · ${Geo.nlShort(radiusRange.rMin, 1)}–${Geo.nlShort(radiusRange.rMax, 1)} m · ${candidate.arcs.map((arc) => range(arc[0], arc[1])).join(' / ')}</option>`;
        }).join('');
      const set = nozzle ? Catalog.rotatorArcSet(nozzle.key, sprinkler.arc) : [10, 360];
      const presets = nozzle ? [...new Set(nozzle.arcs.flatMap((arc) => [Math.max(10, arc[0]), arc[1]]))] : [90, 180, 270, 360];
      return `${bodies.length ? `<label>Behuizing<select data-f="body">${bodyOpts}</select></label>` : ''}
           <label>Nozzle<select data-f="model">${nozOpts}</select></label>
           <label>Worpwijdte (m) <span class="small">${Geo.nlShort(headRange.rMin, 1)}–${Geo.nlShort(headRange.rMax, 1)}${nozzle ? ' (stelschroef)' : ''}</span><input data-f="r" type="number" step="0.1" min="${headRange.rMin}" max="${headRange.rMax}" value="${escapeHtml(sprinkler.r)}"></label>
           <label>Sproeihoek (°)${nozzle ? ` <span class="small">sector ${range(set[0], set[1])}</span>` : ''}<input data-f="arc" type="number" step="5" min="${nozzle ? Math.max(10, nozzle.arcs[0][0]) : 10}" max="${nozzle ? nozzle.arcs[nozzle.arcs.length - 1][1] : 360}" value="${escapeHtml(sprinkler.arc)}"></label>
           <div class="row">${presets.map((arc) => `<button class="btn sm" data-arc="${arc}">${arc}°</button>`).join('')}</div>
           <p class="hint small">${nozzle ? `Instelling: ${escapeHtml(Catalog.headSetting(sprinkler))}${body ? ` op ${escapeHtml(body.name)}` : ''}. ` : ''}Sleep in de tekening aan de grepen om worp en sproeihoek${nozzle ? ' binnen dit bereik' : ''} in te regelen.</p>`;
    },
    /**
     * Naam van de gekozen kop voor de hint bij het plaatsen.
     * @param {{type: string, body: string, model: string}} opts gekozen type, behuizing en nozzle
     * @returns {string} de naam
     */
    _toolLabel(opts) {
      const nozzle = opts.model && Catalog.nozzles[opts.model];
      const body = opts.body && Catalog.bodies[opts.body];
      if (nozzle || body) return [body && body.name, nozzle && nozzle.name].filter(Boolean).join(' + ');
      return opts.type ? Catalog.sprinklerTypes[opts.type].label : '';
    },
    /**
     * Eigenschappen van een systeemelement (bij de wateraansluiting ook druk en debiet).
     * @param {object} element het element
     * @returns {string} HTML van het paneel
     */
    _propsElement(element) {
      const elementType = Catalog.elementTypes[element.kind];
      const settings = this.state.settings;
      return `
        <h3>${escapeHtml(elementType.label)}</h3>
        ${element.kind === 'source' ? `
          <label>Waterdruk (bar)<input data-s="pressure" type="number" step="0.1" value="${escapeHtml(settings.pressure)}"></label>
          <label>Debiet (m³/u)<input data-s="flow" type="number" step="0.1" value="${escapeHtml(settings.flow)}"></label>` : ''}
        <table class="kv"><tr><td>Positie</td><td>${formatNumber(element.x, 2)}, ${formatNumber(element.y, 2)} m</td></tr></table>
        <button class="btn danger" data-act="delete">Verwijderen</button>`;
    },
    /**
     * Koppelt de velden en knoppen van het eigenschappenpaneel.
     * @param {HTMLElement} panel het paneel
     * @param {object} selection de selectie {kind, id}
     * @param {object} obj het geselecteerde vlak, de sproeier of het element
     */
    _bindProps(panel, selection, obj) {
      panel.querySelectorAll('[data-f]').forEach((input) => {
        /** Verwerkt een gewijzigd veld van het eigenschappenpaneel. */
        input.onchange = () => {
          this.checkpoint();
          const field = input.dataset.f;
          let value = input.value;
          if (input.type === 'number') value = parseFloat(value);
          if (field === 'zone') value = value || null;
          if (selection.kind === 'sprinkler') {
            const oldType = Catalog.sprinklerTypes[obj.type];
            if (field === 'type') {
              const newType = Catalog.sprinklerTypes[value];
              obj.type = value;
              if (value === 'strip') { obj.width = obj.width || 1.5; obj.len = obj.len || 4.6; }
              else obj.r = Math.max(newType.rMin, Math.min(newType.rMax, obj.r || newType.rDefault));
              if (value !== 'strip' && !obj.arc) obj.arc = 180;
              delete obj.model;
              if (obj.body && !Catalog.bodiesFor(value).some((body) => body.key === obj.body)) delete obj.body;
              const zone = this.state.zones.find((candidate) => candidate.id === obj.zone);
              if (zone && zone.group !== newType.group) obj.zone = null;
            } else if (field === 'r') { const headRange = Catalog.headRange(obj); obj.r = Math.max(headRange.rMin, Math.min(headRange.rMax, value || oldType.rDefault)); }
            else if (field === 'arc') obj.arc = Math.max(10, Math.min(360, value || 180));
            else if (field === 'model') {
              if (value) { obj.model = value; obj.r = Catalog.headRange(obj).rMax; } else delete obj.model;
            } else if (field === 'body') {
              if (value) obj.body = value; else delete obj.body;
              const nozzle = obj.model && Catalog.nozzles[obj.model];
              if (nozzle && Catalog.bodyOf(obj) && nozzle.mount !== Catalog.bodyOf(obj).mount) delete obj.model;
            }
            else if (field === 'start') obj.start = Geo.normDeg(value || 0);
            else if (field === 'width') obj.width = Math.max(oldType.wMin, Math.min(oldType.wMax, value || 1.5));
            else if (field === 'len') obj.len = Math.max(oldType.lMin, Math.min(oldType.lMax, value || 4.6));
            else obj[field] = value;
            Catalog.fitHead(obj);
          } else if (selection.kind === 'area') {
            if (field === 'method') obj.method = value || null;
            else obj[field] = value;
            if (field === 'type') { obj.zone = null; obj.method = null; }
            if (field === 'type' || field === 'method') this._applyMethods(obj.id);
          }
          this._pruneZones();
          this.commit();
        };
      });
      panel.querySelectorAll('[data-s]').forEach((input) => {
        /** Past druk of debiet van de wateraansluiting aan. */
        input.onchange = () =>{  { this.checkpoint(); this.state.settings[input.dataset.s] = parseFloat(input.value) || this.state.settings[input.dataset.s]; this.commit(); }; };
      });
      panel.querySelectorAll('[data-arc]').forEach((button) => {
        /** Zet de sproeihoek op de gekozen waarde. */
        button.onclick = () =>{  { this.checkpoint(); obj.arc = +button.dataset.arc; Catalog.fitRotator(obj); this.commit(); }; };
      });
      panel.querySelectorAll('[data-rot]').forEach((button) => {
        /** Draait de sproeier. */
        button.onclick = () =>{  { this.checkpoint(); obj.start = Geo.normDeg(obj.start + +button.dataset.rot); this.commit(); }; };
      });
      panel.querySelectorAll('[data-act]').forEach((button) => {
        /** Voert de gekozen actie uit (verwijderen, punt weg, opnieuw tekenen, plaatsen). */
        button.onclick = () => {
          if (button.dataset.act === 'delete') this.deleteSelection();
          if (button.dataset.act === 'vertexdel') this.editor.removeVertex();
          if (button.dataset.act === 'redraw') this.redrawArea(obj.id);
          if (button.dataset.act === 'autoplace') this.autoPlace([obj.id]);
          if (button.dataset.act === 'bedplace') { this.checkpoint(); this._syncBedSprinklers(true, obj.id); if (this.state.zones.length) Hydraulics.autoZones(this.state); this.commit(); }
        };
      });
    },

    /**
     * De aandachtspunten van het concept, de berekening en de neerslagsimulatie.
     * @returns {string[]} de aandachtspunten
     */
    _warnings() {
      const calc = this.state.calc;
      const list = (this.conceptWarnings || []).concat(calc ? calc.warnings : []);
      const uncovered = this.sim && this.editor.layers.heatmap ? Sim.coverageWarnings(this.state) : [];
      list.push(...uncovered);
      if (!uncovered.length && this.sim && this.editor.layers.heatmap && this.sim.stats && this.sim.stats.dryPct > 6) list.push(`Droge plekken: ${formatNumber(this.sim.stats.dryPct)}% van het gazon krijgt te weinig water.`);
      if (this.sim && this.editor.layers.heatmap && this.sim.overspray > 0.5) list.push(`Er valt water op ${formatNumber(this.sim.overspray)} m² die droog moet blijven.`);
      return list;
    },
    /**
     * The points of attention inside the panel of the step: on the phone of a visitor there is no room for a card over the drawing.
     * @returns {string} HTML, empty when there are none
     */
    _panelWarnings() {
      const list = this.guest ? this._warnings() : [];
      return list.length ? `<details class="panel-warnings"><summary>Aandachtspunten (${list.length})</summary><ul>${list.map((warning) => `<li>${escapeHtml(warning)}</li>`).join('')}</ul></details>` : '';
    },
    /** Toont de aandachtspunten in het paneel rechts. */
    renderWarnings() {
      const warningsBox = $('#warnings');
      if (!warningsBox) return;
      const list = this._warnings();
      document.body.classList.toggle('has-warnings', list.length > 0);
      warningsBox.innerHTML = list.length ? `<h3>Aandachtspunten</h3><ul>${list.map((warning) => `<li>${escapeHtml(warning)}</li>`).join('')}</ul>` : '';
    },

    /**
     * Toont de hint bij het gereedschap en markeert de actieve knop; op mobiel klapt het paneel in bij tekenen.
     * @param {string} tool het gereedschap
     * @param {object} opts opties van het gereedschap
     */
    onToolChanged(tool, opts) {
      const touch = this.editor && this.editor.touch;
      const touchHints = {
        select: 'Tik om aan te passen · slepen = verschuiven · knijpen = zoomen',
        pan: 'Sleep om het plan te verschuiven · knijpen = zoomen',
        polygon: `Tekenen: ${opts.areaType ? Catalog.areaTypes[opts.areaType].label : ''} – tik de hoeken aan en kies Vorm sluiten`,
        element: `Plaats: ${opts.kind ? Catalog.elementTypes[opts.kind].label : ''} – tik op het plan`,
        sprinkler: `Plaats: ${this._toolLabel(opts)} – tik in of op de rand van het gazon`,
        wand: `Toverstaf: ${opts.areaType ? Catalog.areaTypes[opts.areaType].label : ''} – tik midden in het vlak op het plan`,
      };
      const hints = {
        select: 'Klik om te selecteren · sleep om te verplaatsen · scrollen = verschuiven · Ctrl + scrollen = zoomen · spatie of rechtermuisknop + slepen = verschuiven',
        pan: 'Sleep om het plan te verschuiven',
        polygon: `Tekenen: ${opts.areaType ? Catalog.areaTypes[opts.areaType].label : ''} – klik de hoekpunten aan, sluit af op het eerste punt of met Enter · scrollen, spatie + slepen of ✋ = verschuiven · Ctrl + scrollen = zoomen · Esc = annuleren`,
        rect: `Rechthoek: ${opts.areaType ? Catalog.areaTypes[opts.areaType].label : ''} – sleep van hoek naar hoek`,
        element: `Plaats: ${opts.kind ? Catalog.elementTypes[opts.kind].label : ''} – klik op het plan`,
        sprinkler: `Plaats: ${this._toolLabel(opts)} – klik in of op de rand van het gazon · Esc = stoppen`,
        calibrate: 'Kalibreren: sleep een lijn over een bekende maat',
        wand: `Toverstaf: ${opts.areaType ? Catalog.areaTypes[opts.areaType].label : ''} – klik midden in het vlak op het plan · Esc = stoppen`,
        measure: 'Meten: sleep een lijn',
      };
      const panHint = touch ? 'Schuiven: sleep het plan · knijpen = zoomen · tik ✋ om verder te tekenen' : 'Schuiven: sleep het plan · klik ✋ om verder te tekenen';
      $('#hint').textContent = this.editor && this.editor.panHold ? panHint : (touch && touchHints[tool]) || hints[tool] || '';
      if (this._isMobile() && tool !== 'select') $('#plan-legend').open = false;
      // mobiel: bij tekenen het paneel inklappen voor meer ruimte, bij selecteren weer openen
      if (this._isMobile() && tool !== 'pan' && tool !== this._lastTool) this._setSheet(tool === 'select');
      this._lastTool = tool;
      const hold = !!(this.editor && this.editor.panHold);
      document.querySelectorAll('.toolbar [data-t]').forEach((button) => button.classList.toggle('active', hold ? button.dataset.t === 'pan' : button.dataset.t === tool));
    },
    /**
     * Toont de muispositie in meters.
     * @param {{x: number, y: number}} world de positie
     */
    onMouseMove(world) {
      $('#coords').textContent = `x ${formatNumber(world.x, 2)} m · y ${formatNumber(world.y, 2)} m`;
    },

    /**
     * Toont een korte melding.
     * @param {string} message de melding
     * @param {boolean} isError als foutmelding tonen
     */
    toast(message, isError = false) {
      const toastBox = $('#toast');
      toastBox.textContent = message;
      toastBox.className = `toast show${isError ? ' err' : ''}`;
      clearTimeout(this._toastT);
      this._toastT = setTimeout(() => { toastBox.className = 'toast'; }, 3500);
    },

    /**
     * Voorbeeldproject om de werking te tonen.
     * @returns {Promise<void>} klaar na openen, of als de gebruiker bij het oude plan blijft
     */
    async loadDemo() {
      if (!(await this._mayReplace('Voorbeeldproject openen?'))) return;
      this._clearHistory();
      const demoState = emptyState();
      demoState.meta.name = 'Voorbeeldtuin';
      demoState.areas = [
        { id: Geo.uid('a'), type: 'dry', name: 'Woning', pts: [{ x: 0, y: 0 }, { x: 12, y: 0 }, { x: 12, y: 4 }, { x: 0, y: 4 }] },
        { id: Geo.uid('a'), type: 'dry', name: 'Terras', pts: [{ x: 2, y: 4 }, { x: 9, y: 4 }, { x: 9, y: 8 }, { x: 2, y: 8 }] },
        { id: Geo.uid('a'), type: 'lawn', name: 'Gazon achter', pts: [{ x: 0, y: 8 }, { x: 12, y: 8 }, { x: 12, y: 20 }, { x: 0, y: 20 }] },
        { id: Geo.uid('a'), type: 'lawn', name: 'Gazonstrook', pts: [{ x: 13.5, y: 0 }, { x: 15.5, y: 0 }, { x: 15.5, y: 20 }, { x: 13.5, y: 20 }] },
        { id: Geo.uid('a'), type: 'bed', name: 'Border', pts: [{ x: 0, y: 20 }, { x: 12, y: 20 }, { x: 12, y: 21.5 }, { x: 0, y: 21.5 }] },
        { id: Geo.uid('a'), type: 'hedge', name: 'Haag', pts: [{ x: 0, y: 21.5 }, { x: 15.5, y: 21.5 }, { x: 15.5, y: 22.3 }, { x: 0, y: 22.3 }] },
      ];
      demoState.elements = [
        { id: Geo.uid('e'), kind: 'source', x: 11.5, y: 3.5 },
        { id: Geo.uid('e'), kind: 'controller', x: 11.5, y: 1 },
        { id: Geo.uid('e'), kind: 'valvebox', x: 12.8, y: 6 },
        { id: Geo.uid('e'), kind: 'outlet', x: 9.5, y: 7.5 },
      ];
      this._leavePlan();
      this.state = demoState;
      this.review = null;
      this._renderReview();
      this._forgetRecognition();
      this.editor.selection = null;
      this.editor.bgImg = null;
      this.commit();
      this.autoPlace();
      Hydraulics.autoZones(this.state);
      this.commit();
      this.editor.fit();
      this.showStep(3);
    },
  };

  App.helpers = { $, escapeHtml, ANON, PARAMS, REVIEW_LABEL, STEPS };
  window.App = App;
  // Nieuwe stack: install() draait na het laden van de pagina, dus meteen starten.
  (() => {
    App.init();
    const demo = document.getElementById('btn-demo');
    if (demo) {
      /** Laadt het voorbeeldproject. */
      demo.onclick = () => { App.loadDemo(); };
    }
  })();
}
