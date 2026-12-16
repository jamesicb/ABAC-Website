/* "See your home with a new finish" (the #visualise section of index.html).
   Loaded by js/home.js when the section comes near or a link to it is used.
   The homeowner adds a photo, marks their house, picks a finish and gets an AI
   preview from api/visualise.php. The photo is shrunk to 1600px and re-encoded
   here (which drops its location and camera data) and is never stored. */
(() => {
  const root = document.getElementById('visualise');
  if (!root || root.dataset.ready) return;
  root.dataset.ready = '1';

  const API = 'api/';
  const FINISHES = 'assets/finishes/finishes.json?v=20261216q';
  const HEIC_LIB = 'js/vendor/heic2any.min.js';
  const TURNSTILE = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
  const MAX_RAW = 40 * 1024 * 1024; // what we accept from the phone or computer
  const MAX_SIDE = 1600; // what we send
  const DEFAULT_BOX = [0.1, 0.1, 0.9, 0.95];
  const MIN = 0.08; // smallest box, as a share of the photo

  const $ = (s, el = root) => el.querySelector(s);
  const $$ = (s, el = root) => [...el.querySelectorAll(s)];
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');

  const body = $('.vis-body');
  const steps = $$('.vis-steps li');
  const panes = $$('.vis-pane');
  const drop = $('.vis-drop');
  const frame = $('.vis-frame');
  const photo = $('.vis-photo');
  const before = $('.vis-before');
  const afterImg = $('.vis-after img');
  const box = $('.vis-box');
  const range = $('.vis-range');
  const busy = $('.vis-busy');
  const bar = $('.vis-bar span');
  const busyText = $('.vis-busy-text');
  const alertBox = $('.vis-alert');
  const alertMsg = $('.vis-alert-msg');
  const retryBtn = $('.vis-retry');
  const live = $('.vis-live');
  const consent = $('#vis-consent');
  const consentErr = $('#vis-consent-err');
  const fileIn = $('.vis-file');
  const camIn = $('.vis-camera');
  const status = $('.vis-status');
  const form = $('.vis-form');
  const submitBtn = form.querySelector('[type="submit"]');

  const state = {
    step: 'photo',
    blob: null, // the photo as sent: JPEG, at most 1600px
    url: '',
    box: [...DEFAULT_BOX],
    brick: false,
    data: null, // finishes.json
    info: null, // from api/status.php
    result: null,
    busy: false,
  };

  /* ---------- Small helpers ---------- */
  function say(text) {
    live.textContent = '';
    setTimeout(() => { live.textContent = text; }, 60);
  }

  function el(tag, props = {}, ...kids) {
    const n = document.createElement(tag);
    Object.entries(props).forEach(([k, v]) => {
      if (k === 'class') n.className = v;
      else if (k === 'style') n.setAttribute('style', v);
      else if (k in n) n[k] = v;
      else n.setAttribute(k, v);
    });
    kids.forEach((k) => k != null && n.append(k));
    return n;
  }

  const scripts = {};
  function loadScript(src) {
    if (!scripts[src]) {
      scripts[src] = new Promise((resolve, reject) => {
        const s = el('script', { src, async: true });
        s.onload = resolve;
        s.onerror = () => { delete scripts[src]; reject(new Error('script')); };
        document.head.append(s);
      });
    }
    return scripts[src];
  }

  /* ---------- Steps ---------- */
  const ORDER = ['photo', 'house', 'finish', 'preview'];
  function go(step, { focus = true } = {}) {
    state.step = step;
    body.dataset.step = step;
    const at = ORDER.indexOf(step);
    steps.forEach((li, i) => {
      if (i === at) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
      li.classList.toggle('is-done', i < at);
    });
    panes.forEach((p) => { p.hidden = p.dataset.pane !== step; });
    drop.hidden = step !== 'photo';
    frame.hidden = step === 'photo';
    frame.dataset.mode = step;
    hideAlert();
    if (step === 'house') drawBox();
    if (focus) {
      const h = $(`.vis-pane[data-pane="${step}"] h3`);
      if (h) h.focus({ preventScroll: true });
      // Bring the photo back into view if the page has scrolled away from it
      const r = $('.vis-stage').getBoundingClientRect();
      if (r.top < 0 || r.top > innerHeight * 0.6) $('.vis-stage').scrollIntoView({ block: 'start' });
    }
  }
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-go]');
    if (!b || state.busy) return;
    if (b.dataset.go === 'photo') resetPhoto();
    go(b.dataset.go);
  });

  /* ---------- Errors ---------- */
  const MESSAGES = {
    too_large: 'That photo is too large. Please choose one under 40 MB, or take a new photo.',
    bad_file: "We couldn't read that file. Please choose a JPEG, PNG or iPhone (HEIC) photo.",
    network: "We couldn't reach the preview service. Check your connection and try again.",
    ai_failed: "Our preview service didn't respond. Please try again in a minute.",
    unavailable: "The preview is resting until next month. We'd still be glad to give you a free quote.",
    limit: "You've reached today's limit of previews. Please try again tomorrow, or ask us for a free quote.",
    bot: "The quick check that you're not a robot didn't finish. Please try again.",
  };
  let retryFn = null;
  function showError(code, message, { retry = null, retryLabel = 'Try again' } = {}) {
    alertMsg.textContent = message || MESSAGES[code] || MESSAGES.ai_failed;
    retryFn = retry;
    retryBtn.hidden = !retry;
    retryBtn.textContent = retryLabel;
    alertBox.hidden = false;
    status.hidden = true;
    say(alertMsg.textContent);
  }
  function hideAlert() { alertBox.hidden = true; retryFn = null; }
  retryBtn.addEventListener('click', () => { const fn = retryFn; hideAlert(); if (fn) fn(); });

  // Every error offers the quote form instead
  function toQuote(message) {
    const qf = document.getElementById('quote-form-2');
    if (!qf) return;
    if (message) {
      const m = qf.elements.message;
      if (m && (!m.value.trim() || m.dataset.auto === '1')) { m.value = message; m.dataset.auto = '1'; }
    }
    document.getElementById('enquire').scrollIntoView({ block: 'start' });
    qf.elements.name.focus({ preventScroll: true });
  }
  $('.vis-to-quote').addEventListener('click', (e) => { e.preventDefault(); toQuote(); });
  const quoteMsg = document.getElementById('q2-message');
  if (quoteMsg) quoteMsg.addEventListener('input', () => { delete quoteMsg.dataset.auto; });

  /* ---------- Talking to the server ---------- */
  let tsWidget = null;
  // The request waiting for a token. Kept here, not in a closure, because the widget
  // is drawn once and its callbacks must answer whichever request is waiting now.
  let tsWaiting = null;
  const tsAsk = $('.vis-ts-ask');
  function tsDone(token) {
    tsAsk.hidden = true;
    const w = tsWaiting;
    if (!w) return;
    tsWaiting = null;
    clearTimeout(w.timer);
    w.resolve(token || '');
  }
  // A Cloudflare Turnstile token for each request, if the site has a key set up
  async function humanToken() {
    const key = state.info && state.info.turnstileSiteKey;
    if (!key) return '';
    try { await loadScript(TURNSTILE); } catch { return ''; }
    const ts = window.turnstile;
    if (!ts) return '';
    return new Promise((resolve) => {
      tsDone('');
      tsWaiting = { resolve, timer: setTimeout(() => tsDone(''), 30000) };
      try {
        if (tsWidget === null) {
          tsWidget = ts.render($('.vis-turnstile'), {
            sitekey: key, execution: 'execute', appearance: 'interaction-only', action: 'preview',
            callback: (t) => tsDone(t),
            'error-callback': (code) => { console.warn('Turnstile error', code); tsDone(''); },
            'expired-callback': () => {},
            // Cloudflare wants the visitor to tick its box: say so, show it, and give them time
            'before-interactive-callback': () => {
              if (!tsWaiting) return;
              tsAsk.hidden = false;
              say(tsAsk.textContent);
              clearTimeout(tsWaiting.timer);
              tsWaiting.timer = setTimeout(() => tsDone(''), 180000);
              requestAnimationFrame(() => tsAsk.scrollIntoView({ block: 'center', behavior: 'smooth' }));
            },
          });
        } else {
          ts.reset(tsWidget);
        }
        ts.execute(tsWidget);
      } catch (e) {
        console.warn('Turnstile', e);
        tsDone('');
      }
    });
  }

  async function post(path, fields, timeout) {
    const fd = new FormData();
    Object.entries(fields).forEach(([k, v]) => (v instanceof Blob ? fd.append(k, v, 'photo.jpg') : fd.append(k, v)));
    fd.append('turnstile', await humanToken());
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), timeout);
    try {
      const res = await fetch(API + path, { method: 'POST', body: fd, signal: abort.signal, credentials: 'same-origin' });
      const json = await res.json().catch(() => null);
      return json && typeof json === 'object' ? json : { ok: false, error: res.status === 413 ? 'too_large' : 'ai_failed' };
    } catch {
      return { ok: false, error: 'network' };
    } finally {
      clearTimeout(timer);
    }
  }

  function noteLeft(info) {
    if (!info) return;
    state.info = { ...state.info, ...info };
    const n = state.info.remaining;
    $$('.vis-left').forEach((p) => {
      p.hidden = typeof n !== 'number';
      p.textContent = n === 0 ? "You've made all of today's previews." : `You can make ${n} more preview${n === 1 ? '' : 's'} today.`;
    });
  }

  /* ---------- Step 1: the photo ---------- */
  if (matchMedia('(pointer: coarse)').matches) $('[data-pick="camera"]').hidden = false;

  function needConsent() {
    if (consent.checked) return false;
    consentErr.hidden = false;
    consent.focus();
    return true;
  }
  consent.addEventListener('change', () => { if (consent.checked) consentErr.hidden = true; });
  $$('[data-pick]').forEach((b) => b.addEventListener('click', () => {
    if (state.busy || needConsent()) return;
    const input = b.dataset.pick === 'camera' ? camIn : fileIn;
    input.value = '';
    input.click();
  }));
  [fileIn, camIn].forEach((input) => input.addEventListener('change', () => {
    if (input.files && input.files[0]) takeFile(input.files[0]);
  }));
  drop.addEventListener('click', () => { if (!state.busy && !needConsent()) { fileIn.value = ''; fileIn.click(); } });
  ['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.add('is-over'); }));
  ['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, () => drop.classList.remove('is-over')));
  drop.addEventListener('drop', (e) => {
    e.preventDefault();
    const f = e.dataTransfer && e.dataTransfer.files[0];
    if (!f || state.busy) return;
    if (needConsent()) { consentErr.textContent = 'Tick the box, then drop your photo again.'; return; }
    takeFile(f);
  });

  function setStatus(text) {
    status.hidden = !text;
    status.textContent = text || '';
    if (text) say(text);
  }

  // Reads the photo the way the phone took it (upright), whatever its format
  async function decode(file) {
    try {
      return await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
      const url = URL.createObjectURL(file);
      try {
        const img = new Image();
        img.src = url;
        await img.decode();
        return img;
      } finally {
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      }
    }
  }

  async function prepare(file) {
    const heic = /hei[cf]/i.test(file.type) || /\.hei[cf]$/i.test(file.name || '');
    let pic;
    try {
      pic = await decode(file);
    } catch {
      if (!heic) throw new Error('bad_file');
      // Most browsers can't open iPhone photos, so convert those to JPEG first
      setStatus('Converting your iPhone photo…');
      await loadScript(HEIC_LIB);
      let jpeg = await window.heic2any({ blob: file, toType: 'image/jpeg', quality: 0.92 });
      if (Array.isArray(jpeg)) [jpeg] = jpeg;
      pic = await decode(jpeg);
    }
    const w = pic.naturalWidth || pic.width;
    const h = pic.naturalHeight || pic.height;
    if (!w || !h) throw new Error('bad_file');
    const k = Math.min(1, MAX_SIDE / Math.max(w, h));
    const c = document.createElement('canvas');
    c.width = Math.round(w * k);
    c.height = Math.round(h * k);
    const g = c.getContext('2d');
    g.imageSmoothingQuality = 'high';
    g.drawImage(pic, 0, 0, c.width, c.height);
    if (pic.close) pic.close();
    // A fresh JPEG carries none of the original's metadata (location, camera, time)
    const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.88));
    if (!blob) throw new Error('bad_file');
    return blob;
  }

  const pickAgain = { retry: () => { fileIn.value = ''; fileIn.click(); }, retryLabel: 'Choose another photo' };
  async function takeFile(file) {
    hideAlert();
    if (file.size > MAX_RAW) return showError('too_large', MESSAGES.too_large, pickAgain);
    const isImage = !file.type || file.type.startsWith('image/') || /\.(hei[cf]|jpe?g|png|webp)$/i.test(file.name || '');
    if (!isImage) return showError('bad_file', null, pickAgain);
    state.busy = true;
    root.setAttribute('aria-busy', 'true');
    setStatus('Getting your photo ready…');
    try {
      state.blob = await prepare(file);
    } catch {
      state.busy = false;
      root.removeAttribute('aria-busy');
      return showError('bad_file', null, pickAgain);
    }
    if (state.url) URL.revokeObjectURL(state.url);
    state.url = URL.createObjectURL(state.blob);
    before.src = state.url;
    await before.decode().catch(() => {});
    await check();
  }

  // A quick look at the photo: is it a house, where is it, is its ground floor brick?
  async function check() {
    state.busy = true;
    root.setAttribute('aria-busy', 'true');
    setStatus('Checking your photo…');
    const res = await post('check.php', { photo: state.blob }, 45000);
    state.busy = false;
    root.removeAttribute('aria-busy');
    setStatus('');
    if (res.ok) {
      noteLeft(res);
      state.box = res.box;
      state.brick = !!res.groundFloorBrick;
      $('.vis-found').hidden = !res.boxSuggested;
      applyBrickHint();
      go('house');
      say('Your photo is ready. Check the box covers your house.');
      return;
    }
    if (res.error === 'not_house') return showError('not_house', res.message, pickAgain);
    if (res.error === 'ai_failed' || res.error === 'network' || res.error === 'server_error') {
      // The check only helps: carry on, with the box for the homeowner to place
      state.box = [...DEFAULT_BOX];
      state.brick = false;
      $('.vis-found').hidden = true;
      go('house');
      say("We couldn't check your photo automatically, so please place the box yourself.");
      return;
    }
    const pick = res.error === 'too_large' || res.error === 'bad_file';
    return showError(res.error, res.message, pick ? pickAgain : { retry: res.error === 'bot' ? check : null });
  }

  function resetPhoto() {
    state.blob = null;
    state.result = null;
    if (state.url) URL.revokeObjectURL(state.url);
    state.url = '';
    before.removeAttribute('src');
    afterImg.removeAttribute('src');
    consentErr.textContent = 'Tick the box to add your photo.';
  }

  /* ---------- Step 2: the box around the house ---------- */
  function drawBox() {
    const [x0, y0, x1, y1] = state.box;
    frame.style.setProperty('--x0', `${x0 * 100}%`);
    frame.style.setProperty('--y0', `${y0 * 100}%`);
    frame.style.setProperty('--x1', `${(1 - x1) * 100}%`);
    frame.style.setProperty('--y1', `${(1 - y1) * 100}%`);
  }
  const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
  function setBox(b) {
    let [x0, y0, x1, y1] = b;
    x0 = clamp(x0, 0, 1 - MIN); y0 = clamp(y0, 0, 1 - MIN);
    x1 = clamp(x1, x0 + MIN, 1); y1 = clamp(y1, y0 + MIN, 1);
    state.box = [x0, y0, x1, y1];
    drawBox();
  }
  function moveBy(dx, dy) {
    const [x0, y0, x1, y1] = state.box;
    const w = x1 - x0;
    const h = y1 - y0;
    const nx = clamp(x0 + dx, 0, 1 - w);
    const ny = clamp(y0 + dy, 0, 1 - h);
    setBox([nx, ny, nx + w, ny + h]);
  }
  function corner(h, x, y) {
    const b = [...state.box];
    if (h.includes('w')) b[0] = clamp(x, 0, b[2] - MIN); else b[2] = clamp(x, b[0] + MIN, 1);
    if (h.includes('n')) b[1] = clamp(y, 0, b[3] - MIN); else b[3] = clamp(y, b[1] + MIN, 1);
    setBox(b);
  }
  const at = (e) => {
    const r = photo.getBoundingClientRect();
    return [(e.clientX - r.left) / r.width, (e.clientY - r.top) / r.height];
  };

  let drag = null;
  box.addEventListener('pointerdown', (e) => {
    if (state.step !== 'house' || e.button > 0) return;
    e.preventDefault();
    const h = e.target.dataset && e.target.dataset.h;
    drag = { h, start: at(e), box: [...state.box], id: e.pointerId, moved: false };
    box.setPointerCapture(e.pointerId);
    box.classList.add('is-dragging');
  });
  box.addEventListener('pointermove', (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const [x, y] = at(e);
    drag.moved = true;
    if (drag.h) {
      corner(drag.h, x, y);
    } else {
      state.box = [...drag.box];
      moveBy(x - drag.start[0], y - drag.start[1]);
    }
  });
  const endDrag = (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    drag = null;
    box.classList.remove('is-dragging');
  };
  box.addEventListener('pointerup', endDrag);
  box.addEventListener('pointercancel', endDrag);

  // No dragging needed: a tap outside the box moves its nearest corner there
  photo.addEventListener('click', (e) => {
    if (state.step !== 'house') return;
    const [x, y] = at(e);
    const [x0, y0, x1, y1] = state.box;
    const h = (Math.abs(y - y0) < Math.abs(y - y1) ? 'n' : 's') + (Math.abs(x - x0) < Math.abs(x - x1) ? 'w' : 'e');
    corner(h, clamp(x, 0, 1), clamp(y, 0, 1));
  });

  let sayBoxTimer = 0;
  box.addEventListener('keydown', (e) => {
    if (state.step !== 'house') return;
    const d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
    if (!d) return;
    e.preventDefault();
    const s = 0.02;
    if (e.shiftKey) {
      const b = [...state.box];
      b[2] += d[0] * s;
      b[3] += d[1] * s;
      setBox(b);
    } else {
      moveBy(d[0] * s, d[1] * s);
    }
    clearTimeout(sayBoxTimer);
    sayBoxTimer = setTimeout(() => {
      const p = state.box.map((v) => Math.round(v * 100));
      say(`Box from ${p[0]} to ${p[2]} percent across, and ${p[1]} to ${p[3]} percent down.`);
    }, 400);
  });

  /* ---------- Step 3: the finish ---------- */
  const byId = (list, id) => (list || []).find((o) => o.id === id);

  function radio(name, value, label, { cls = 'vis-pill', swatch = '', img = '', blurb = '' } = {}) {
    const input = el('input', { type: 'radio', name, value, class: 'vis-radio' });
    const kids = [input];
    if (img) kids.push(el('img', { src: img, alt: '', loading: 'lazy', decoding: 'async', width: 160, height: 110 }));
    if (swatch) kids.push(el('span', { class: 'vis-chip', style: `--c:${swatch}`, 'aria-hidden': 'true' }));
    // An NCS colour code, as in "Pink beige (2005-Y70R)", goes on its own small line
    const code = cls === 'vis-swatch' && /^(.+) \((\d{4}-[A-Z0-9]+)\)$/.exec(label);
    if (code) kids.push(el('span', { class: 'vis-name' }, code[1], ' ', el('span', { class: 'vis-code' }, code[2])));
    else kids.push(el('span', { class: 'vis-name' }, label));
    if (blurb) kids.push(el('span', { class: 'vis-card-blurb' }, blurb));
    return el('label', { class: cls }, ...kids);
  }
  function fill(container, items) { container.replaceChildren(...items); }
  function options(select, list) {
    select.replaceChildren(...list.map((o) => el('option', { value: o.id }, o.name)));
  }
  const val = (name) => {
    const f = form.elements[name];
    if (!f) return '';
    return f.value !== undefined ? f.value : '';
  };
  function check1(name, value) {
    const r = $$(`input[name="${name}"]`, form).find((i) => i.value === value) || $$(`input[name="${name}"]`, form)[0];
    if (r) r.checked = true;
  }

  function buildForm() {
    const d = state.data;
    fill($('.vis-groups .vis-cards'), d.groups.map((g) => radio('group', g.id, g.name, { cls: 'vis-card', img: g.card, blurb: g.blurb })));
    options($('#vis-pointing-main'), d.pointing);
    options($('#vis-pointing-area'), d.pointing);
    fill($('.vis-areas .vis-pills'), d.brickAreas.map((a) => radio('brickArea', a.id, a.name)));
    fill($('.vis-area-brick .vis-swatches'), d.brickColours.map((c) => radio('brickColour', c.id, c.name, { cls: 'vis-swatch', swatch: c.swatch })));
    options($('#vis-quoins'), d.details.quoins);
    options($('#vis-band'), d.details.bands);
    options($('#vis-sills'), d.details.sills);
    check1('group', d.groups[0].id);
    check1('brickArea', 'none');
    check1('brickColour', d.brickColours[0].id);
    $('#vis-pointing-area').value = byId(d.pointing, 'grey') ? 'grey' : d.pointing[0].id;
    $('#vis-pointing-main').value = $('#vis-pointing-area').value;
    groupChanged();
  }

  function groupChanged() {
    const d = state.data;
    const g = val('group');
    const list = d.finishes.filter((f) => f.group === g);
    fill($('.vis-finishes .vis-pills'), list.map((f) => radio('finish', f.id, f.name)));
    $('.vis-finishes').hidden = list.length < 2;
    check1('finish', list[0] && list[0].id);
    // Brick on part of the house only applies to a render or dash house
    $('.vis-areas').hidden = g === 'brick';
    finishChanged();
  }

  function finishChanged() {
    const d = state.data;
    const f = byId(d.finishes, val('finish'));
    if (!f) return;
    $('.vis-blurb').textContent = f.blurb || '';
    const colours = f.useBrickColours ? d.brickColours : f.colours;
    const was = val('colour');
    fill($('.vis-colours .vis-swatches'), colours.map((c) => radio('colour', c.id, c.name, { cls: 'vis-swatch', swatch: c.swatch })));
    check1('colour', byId(colours, was) ? was : colours[0].id);
    $('.vis-main-pointing').hidden = !f.useBrickColours;
    areaChanged();
  }

  function areaChanged() {
    $('.vis-area-brick').hidden = val('brickArea') === 'none' || $('.vis-areas').hidden;
  }

  form.addEventListener('change', (e) => {
    if (e.target.name === 'group') groupChanged();
    else if (e.target.name === 'finish') finishChanged();
    else if (e.target.name === 'brickArea') areaChanged();
  });

  // If the ground floor is brick now, start with brick there (the homeowner can change it)
  function applyBrickHint() {
    if (!state.data) return;
    const on = state.brick && byId(state.data.brickAreas, 'ground-floor');
    $('.vis-brick-note').hidden = !on;
    if (on && val('group') !== 'brick') {
      check1('brickArea', 'ground-floor');
      areaChanged();
    }
  }

  function choice() {
    const f = byId(state.data.finishes, val('finish'));
    const allBrick = f && f.group === 'brick';
    const area = allBrick ? 'none' : val('brickArea');
    return {
      finish: val('finish'),
      colour: val('colour'),
      brickArea: area,
      brickColour: area !== 'none' ? val('brickColour') : '',
      pointing: f && f.useBrickColours ? val('pointingMain') : (area !== 'none' ? val('pointingArea') : ''),
      quoins: val('quoins'),
      band: val('band'),
      sills: val('sills'),
      // The photo check saw brick on the ground floor now: the preview must cover it
      brickNow: !!state.brick,
    };
  }

  /* ---------- Step 4: the preview ---------- */
  let ticker = 0;
  function setBusy(on) {
    state.busy = on;
    busy.hidden = !on;
    submitBtn.disabled = on;
    submitBtn.textContent = on ? 'Making your preview…' : 'Show my preview';
    frame.classList.toggle('is-busy', on);
    if (on) root.setAttribute('aria-busy', 'true'); else root.removeAttribute('aria-busy');
    clearInterval(ticker);
    if (on) {
      // Fills towards 90% over about half a minute, then waits for the real thing
      const t0 = Date.now();
      bar.style.width = '4%';
      ticker = setInterval(() => {
        const s = (Date.now() - t0) / 1000;
        bar.style.width = `${Math.min(92, 4 + 88 * (1 - Math.exp(-s / 14)))}%`;
        if (s > 45) busyText.textContent = 'Nearly there';
      }, 500);
    } else {
      busyText.textContent = 'Making your preview';
    }
  }

  async function makePreview() {
    if (!state.blob || state.busy) return;
    hideAlert();
    const c = choice();
    setBusy(true);
    say('Making your preview. This usually takes 20 to 40 seconds.');
    const res = await post('visualise.php', { photo: state.blob, box: JSON.stringify(state.box), choice: JSON.stringify(c) }, 150000);
    if (!res.ok) {
      setBusy(false);
      noteLeft(res.remaining !== undefined ? res : null);
      const again = ['ai_failed', 'network', 'bot', 'server_error', 'unclear'].includes(res.error);
      return showError(res.error, res.message, again ? { retry: makePreview } : {});
    }
    afterImg.src = res.image;
    await afterImg.decode().catch(() => {});
    setBusy(false);
    state.result = res;
    noteLeft(res);
    fill($('.vis-summary'), String(res.summary || '').split('; ').filter(Boolean).map((t) => el('li', {}, t)));
    $('.vis-download').href = res.image;
    go('preview');
    reveal();
    say('Your preview is ready. Use the slider to compare your photo with the preview.');
  }
  form.addEventListener('submit', (e) => { e.preventDefault(); makePreview(); });

  // Before on the left of the divider, the preview on the right
  function setPos(v) {
    range.value = String(v);
    frame.style.setProperty('--pos', `${v}%`);
    range.setAttribute('aria-valuetext', v >= 100 ? 'Showing your photo only'
      : v <= 0 ? 'Showing the preview only'
        : `Your photo on the left, the preview on the right, divider at ${Math.round(v)} percent`);
  }
  range.addEventListener('input', () => setPos(Number(range.value)));
  setPos(50);
  // Drag (or tap) anywhere on the picture to move the divider; up-and-down
  // swipes still scroll the page
  let sliding = null;
  const slideTo = (e) => {
    const r = photo.getBoundingClientRect();
    setPos(Math.round(clamp((e.clientX - r.left) / r.width, 0, 1) * 1000) / 10);
  };
  // Stop the browser picking up the photo itself (its drag-the-image gesture),
  // which cancels the slide after the first few pixels
  frame.addEventListener('dragstart', (e) => e.preventDefault());
  frame.querySelectorAll('img').forEach((img) => { img.draggable = false; });
  frame.addEventListener('pointerdown', (e) => {
    if (state.step !== 'preview' || state.busy || e.button > 0) return;
    if (e.pointerType === 'mouse') e.preventDefault();
    sliding = e.pointerId;
    frame.setPointerCapture(e.pointerId);
    slideTo(e);
  });
  frame.addEventListener('pointermove', (e) => { if (sliding === e.pointerId) slideTo(e); });
  ['pointerup', 'pointercancel'].forEach((t) => frame.addEventListener(t, (e) => { if (sliding === e.pointerId) sliding = null; }));

  // The one moment of motion: the divider sweeps across to show the new finish
  function reveal() {
    if (reduce.matches) { setPos(50); return; }
    const t0 = performance.now();
    const step = (t) => {
      const k = Math.min(1, (t - t0) / 1100);
      const ease = 1 - (1 - k) ** 3;
      setPos(100 - 50 * ease);
      if (k < 1) requestAnimationFrame(step);
    };
    setPos(100);
    requestAnimationFrame(step);
  }

  $('.vis-quote').addEventListener('click', () => {
    const look = state.result && state.result.summary;
    toQuote(look ? `I'd like a quote for this look: ${look}.` : '');
  });

  /* ---------- Start ---------- */
  async function start() {
    let info = null;
    try {
      const res = await fetch(`${API}status.php`, { credentials: 'same-origin' });
      info = await res.json();
    } catch { /* treated as resting below */ }
    if (!info || !info.ok || !info.available) {
      $$('[data-pick]').forEach((b) => { b.hidden = true; });
      drop.classList.add('is-off');
      return showError('unavailable', info && info.reason === 'cap' ? null
        : "The preview isn't available just now. We'd still be glad to give you a free quote.");
    }
    state.info = info;
    noteLeft(info);
    try {
      const res = await fetch(FINISHES);
      state.data = await res.json();
      buildForm();
    } catch {
      $$('[data-pick]').forEach((b) => { b.hidden = true; });
      showError('ai_failed', "The finishes didn't load. Please refresh the page, or ask us for a free quote.");
    }
  }
  start();
})();
