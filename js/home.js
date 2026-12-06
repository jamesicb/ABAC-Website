(() => {
  'use strict';

  /* ---------------- Job photos: show the next one every 3 seconds ---------------- */
  const slides = [...document.querySelectorAll('.photo-img')];
  const dots = [...document.querySelectorAll('.photo-dot')];
  const pause = document.querySelector('.photo-pause');
  let current = 0;
  let timer = null;

  // Photos after the first only download when they're next up, to keep the page light
  function load(img) {
    if (!img.dataset.src) return;
    img.srcset = img.dataset.srcset;
    img.src = img.dataset.src;
    delete img.dataset.src;
  }
  function ready(img) { return !img.dataset.src && img.complete && img.naturalWidth > 0; }

  // Each photo is sized from its own shape, with a blurred copy of it behind
  // to fill any room at its sides (see .photo-img in css/home.css)
  slides.forEach((img) => {
    img.style.setProperty('--r', img.getAttribute('width') / img.getAttribute('height'));
    const bg = document.createElement('span');
    bg.className = 'photo-bg';
    bg.setAttribute('aria-hidden', 'true');
    bg.classList.toggle('is-on', img.classList.contains('is-on'));
    img.before(bg);
    img.bg = bg;
    const paint = () => { if (img.currentSrc) bg.style.backgroundImage = `url("${img.currentSrc}")`; };
    if (img.complete) paint();
    img.addEventListener('load', paint);
  });

  // The card's tiles show the figures for the house in the photo (data-ber etc. on each photo)
  const heroTiles = document.querySelector('.hero-tiles');
  const heroVals = [...heroTiles.querySelectorAll('.ht-val, .ht-note')];
  let swapTimer = null;
  function showFigures(img) {
    const fill = () => heroVals.forEach((el) => {
      const v = img.dataset[el.dataset.key] || '';
      el.textContent = v;
      el.hidden = !v;
    });
    clearTimeout(swapTimer);
    // Fade the old figures out first, unless there are none showing
    if (heroVals.every((el) => el.hidden)) { fill(); return; }
    heroTiles.classList.add('is-swapping');
    swapTimer = setTimeout(() => { fill(); heroTiles.classList.remove('is-swapping'); }, 300);
  }

  function show(i) {
    current = (i + slides.length) % slides.length;
    showFigures(slides[current]);
    load(slides[current]);
    slides.forEach((s, n) => { s.classList.toggle('is-on', n === current); s.bg.classList.toggle('is-on', n === current); });
    dots.forEach((d, n) => d.setAttribute('aria-current', String(n === current)));
    load(slides[(current + 1) % slides.length]);
  }
  function play() {
    clearInterval(timer);
    timer = setInterval(() => {
      // Wait for the next photo to finish loading rather than fading to a blank box
      const next = slides[(current + 1) % slides.length];
      load(next);
      if (ready(next)) show(current + 1);
    }, 3000);
  }
  if (document.readyState === 'complete') load(slides[1]);
  else addEventListener('load', () => load(slides[1]));
  function paused() { return pause.getAttribute('aria-pressed') === 'true'; }

  pause.addEventListener('click', () => {
    const nowPaused = !paused();
    pause.setAttribute('aria-pressed', String(nowPaused));
    if (nowPaused) clearInterval(timer);
    else play();
  });
  dots.forEach((d, n) => d.addEventListener('click', () => {
    show(n);
    if (!paused()) play();
  }));
  showFigures(slides[0]);
  play();

  /* ---------------- Benefit tiles open their details; "Get my free quote" jumps to the form ---------------- */
  // The quote form sits beside the FAQs (id "enquire")
  const quoteBox = document.getElementById('enquire');
  const nameInput = document.getElementById('q2-name');
  function goToForm() {
    quoteBox.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
    nameInput.focus({ preventScroll: true });
  }
  document.querySelectorAll('.svc[aria-controls]').forEach((tile) => {
    const dlg = document.getElementById(tile.getAttribute('aria-controls'));
    tile.addEventListener('click', () => dlg.showModal());
    // A click on the dimmed backdrop (outside the box) closes it
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    dlg.querySelector('.more-cta').addEventListener('click', (e) => {
      e.preventDefault();
      dlg.close();
      goToForm();
    });
  });
  // The button under the top card's tiles
  document.querySelector('.hero-cta').addEventListener('click', (e) => {
    e.preventDefault();
    goToForm();
  });
  if (location.hash === '#enquire') nameInput.focus({ preventScroll: true });

  /* ---------------- Testimonial cards rise into place when scrolled to ---------------- */
  const reviews = document.querySelector('.reviews');
  if (reviews && 'IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    reviews.classList.add('will-rise');
    // Watch the list items, not the moving cards, so the start offset doesn't delay the trigger
    const rise = new IntersectionObserver((entries) => {
      entries.forEach((e) => {
        if (!e.isIntersecting) return;
        e.target.classList.add('is-up');
        reviews.classList.add('is-up');
        rise.unobserve(e.target);
      });
    }, { rootMargin: '0px 0px -12% 0px' });
    reviews.querySelectorAll('.rev-list > li').forEach((li) => rise.observe(li));
  }

  /* ---------------- FAQs: leave room for the longest answer ---------------- */
  // Beside the form, the FAQs panel is kept tall enough for its longest answer,
  // so opening one doesn't make either panel grow. Stacked (tablets, phones) it grows as normal.
  const faq = document.querySelector('.faq');
  const sideBySide = matchMedia('(min-width: 1024px)');
  function fitFaq() {
    faq.style.minHeight = '';
    if (!sideBySide.matches) return;
    // An invisible copy at the same width, opened one answer at a time
    const copy = faq.cloneNode(true);
    copy.classList.add('faq-measure');
    copy.setAttribute('aria-hidden', 'true');
    copy.inert = true;
    copy.querySelectorAll('[id]').forEach((el) => el.removeAttribute('id'));
    const items = [...copy.querySelectorAll('details')];
    items.forEach((d) => d.removeAttribute('name'));
    copy.style.width = `${faq.getBoundingClientRect().width}px`;
    faq.after(copy);
    let tallest = 0;
    items.forEach((d) => {
      items.forEach((o) => { o.open = o === d; });
      tallest = Math.max(tallest, copy.getBoundingClientRect().height);
    });
    copy.remove();
    faq.style.minHeight = `${Math.ceil(tallest)}px`;
  }
  if (faq) {
    let queued = false;
    const refit = () => {
      if (queued) return;
      queued = true;
      requestAnimationFrame(() => { queued = false; fitFaq(); });
    };
    fitFaq();
    // Text wrapping changes once the web fonts arrive and when the window is resized
    if (document.fonts) document.fonts.ready.then(refit);
    addEventListener('resize', refit);
  }

  /* ---------------- Card over the photo: fit it, and keep the section below clear of it ---------------- */
  // If a screen is too short for the card over the photo, the card hangs
  // below it. The heading and tiles under the photo then move down just enough
  // to clear it (the heading only when it's beside the card, not off to its right).
  const heroCards = document.querySelector('.hero-cards');
  const whyTitle = document.getElementById('why-title');
  const svcList = document.querySelector('.svc-list');
  const first = document.querySelector('.first');
  const photo = document.querySelector('.photo');
  const mainCard = document.querySelector('.card');
  const wide = matchMedia('(min-width: 1024px)');
  // On screens wide for their height the photo frame can't use all the width
  // (see .photo's max-width in css/home.css). The card grows into that room,
  // keeping its shape, as far as the photo's height allows; whatever is
  // still left is cut from the right, and the badges move in with the frame.
  // On screens too short for the card it shrinks a little to stay inside the photo.
  function fitHero() {
    first.style.removeProperty('--s');
    document.documentElement.style.removeProperty('--cut');
    // Phones: the card sits under the photo, so there's nothing to fit
    if (getComputedStyle(heroCards).position !== 'absolute') return;
    const edge = () => first.getBoundingClientRect().right - parseFloat(getComputedStyle(first).paddingRight);
    const ph = photo.getBoundingClientRect(), m = mainCard.getBoundingClientRect();
    const s = parseFloat(getComputedStyle(first).getPropertyValue('--s'));
    // As tall as the photo less 16px at the top and bottom, at most
    const fit = (ph.height - 32) / m.height;
    let spare = wide.matches ? edge() - ph.right : 0;
    // Grow into spare width as far as the height allows; shrink a little if
    // the card is too tall (not below 85%, so the text stays readable)
    const k = Math.max(.85, spare > 0.5 ? Math.min(fit, (m.width + spare) / m.width) : Math.min(fit, 1));
    if (Math.abs(k - 1) > 0.001) first.style.setProperty('--s', (s * k).toFixed(4));
    if (!wide.matches) return;
    spare = edge() - photo.getBoundingClientRect().right;
    if (spare > 0.5) document.documentElement.style.setProperty('--cut', `${Math.round(spare)}px`);
  }
  function clearCard() {
    whyTitle.style.marginTop = '';
    svcList.style.marginTop = '';
    if (getComputedStyle(heroCards).position !== 'absolute') return;
    const gap = 24;
    const card = mainCard.getBoundingClientRect();
    const text = document.createRange();
    text.selectNodeContents(whyTitle);
    const t = text.getBoundingClientRect();
    if (t.left < card.right + gap && t.right > card.left - gap && t.top < card.bottom + gap) {
      whyTitle.style.marginTop = `${Math.ceil(card.bottom + gap - t.top)}px`;
    }
    const tiles = svcList.getBoundingClientRect();
    if (tiles.top < card.bottom + gap) svcList.style.marginTop = `${Math.ceil(card.bottom + gap - tiles.top)}px`;
  }
  if (heroCards && whyTitle && svcList && first && photo && mainCard) {
    let queued = false;
    const refit = () => {
      if (queued) return;
      queued = true;
      requestAnimationFrame(() => { queued = false; fitHero(); clearCard(); });
    };
    fitHero();
    clearCard();
    if (document.fonts) document.fonts.ready.then(refit);
    addEventListener('resize', refit);
  }

  /* ---------------- Quote form (Supabase + FormSubmit) ---------------- */
  // Each enquiry is saved to the quote_enquiries table in Supabase (see supabase/quote_enquiries.sql)
  // and emailed through FormSubmit. Only the public anon / publishable key belongs here, never the
  // service_role or secret key. Leave these blank to send by email only.
  const SUPABASE_URL = 'https://tfnjbqnagdfrexoegbdi.supabase.co';
  const SUPABASE_ANON_KEY = 'sb_publishable_YAYhL3jvYUOkC0zZqc7CRw_-E-zueFx';
  const QUOTE_EMAIL = 'fiona.abac@gmail.com';
  const FORM_ENDPOINT = `https://formsubmit.co/ajax/${QUOTE_EMAIL}`;

  async function saveToSupabase(kind, data, signal) {
    if (!SUPABASE_URL || !SUPABASE_ANON_KEY) throw new Error('Supabase not set up');
    const headers = {
      'Content-Type': 'application/json',
      apikey: SUPABASE_ANON_KEY,
      // The site can add rows but not read them back, so ask for no reply body.
      Prefer: 'return=minimal',
    };
    // Legacy anon keys are JWTs and go in Authorization too; new publishable keys go in apikey only.
    if (SUPABASE_ANON_KEY.startsWith('eyJ')) headers.Authorization = `Bearer ${SUPABASE_ANON_KEY}`;
    const row = {
      name: data.name.trim(),
      phone: data.phone.trim(),
      email: data.email ? data.email.trim() : null,
      address: data.address.trim(),
      form: kind,
    };
    const message = data.message ? data.message.trim() : '';
    const insert = (r) => fetch(`${SUPABASE_URL.replace(/\/+$/, '')}/rest/v1/quote_enquiries`, {
      method: 'POST', headers, body: JSON.stringify(r), signal,
    });
    let res = await insert(message ? { ...row, message } : row);
    // Until the message column is added (supabase/quote_enquiries.sql), save the rest;
    // the emailed copy still carries the message
    if (res.status === 400 && message) res = await insert(row);
    if (!res.ok) throw new Error(`Supabase HTTP ${res.status}`);
  }

  async function sendEmail(kind, data, signal) {
    const res = await fetch(FORM_ENDPOINT, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        ...data,
        _subject: `${kind} from ${data.name}`,
        _template: 'table',
        _captcha: 'false',
        ...(data.email ? { _replyto: data.email } : {}),
      }),
      signal,
    });
    const body = await res.json().catch(() => ({}));
    // Only call it sent when FormSubmit says it accepted the request.
    if (!res.ok || String(body.success) !== 'true') throw new Error(body.message || `HTTP ${res.status}`);
  }
  const LABELS = { name: 'Name', phone: 'Phone', email: 'Email', address: 'Address', message: 'Message', service: 'Interested in' };
  const checks = {
    name: (v) => (v.trim().length >= 2 ? '' : 'Enter your name.'),
    phone: (v) => (v.replace(/\D/g, '').length >= 7 ? '' : 'Enter a phone number with at least 7 digits.'),
    email: (v) => (!v.trim() || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim()) ? '' : 'Check the email address, or leave it blank.'),
    address: (v) => (v.trim().length >= 4 ? '' : 'Enter your address so we can price your home.'),
  };

  const summary = (data) => Object.entries(data).filter(([, v]) => v).map(([k, v]) => `${LABELS[k] || k}: ${v}`).join('\n');

  // The result shows in a pop-up, so the form itself never grows
  const sentOk = document.getElementById('sent-ok');
  const sentFail = document.getElementById('sent-fail');
  const failDetails = sentFail.querySelector('.sent-details');
  const failMail = sentFail.querySelector('a.copy');
  const copyBtn = sentFail.querySelector('button.copy');
  [sentOk, sentFail].forEach((dlg) => dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); }));

  function showFallback(kind, text) {
    failDetails.textContent = text;
    failMail.href = `mailto:${QUOTE_EMAIL}?subject=${encodeURIComponent(kind)}&body=${encodeURIComponent(text)}`;
    copyBtn.textContent = 'Copy details';
    sentFail.showModal();
  }
  copyBtn.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(`To: ${QUOTE_EMAIL}\n\n${failDetails.textContent}`);
      copyBtn.textContent = 'Copied';
    } catch {
      const range = document.createRange();
      range.selectNodeContents(failDetails);
      const sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(range);
      copyBtn.textContent = 'Selected, press copy';
    }
  });

  // Every quote form on the page works the same way (there's one now, beside the FAQs)
  function setupQuoteForm(form) {
    const kind = form.dataset.kind;
    const errs = form.querySelector('.errs');
    const submit = form.querySelector('[type="submit"]');
    const SUBMIT_LABEL = submit.textContent;

    function setFieldError(input, msg) {
      input.closest('.field').classList.toggle('has-err', !!msg);
      if (msg) input.setAttribute('aria-invalid', 'true');
      else input.removeAttribute('aria-invalid');
    }

    function validate() {
      const problems = [];
      Object.entries(checks).forEach(([name, fn]) => {
        const input = form.elements[name];
        const msg = fn(input.value);
        setFieldError(input, msg);
        if (msg) problems.push({ input, msg });
      });
      errs.innerHTML = '';
      errs.hidden = !problems.length;
      problems.forEach(({ input, msg }) => {
        const li = document.createElement('li');
        const a = document.createElement('a');
        a.href = `#${input.id}`;
        a.textContent = msg;
        a.addEventListener('click', (e) => { e.preventDefault(); input.focus(); });
        li.append(a);
        errs.append(li);
      });
      if (problems.length) problems[0].input.focus();
      return !problems.length;
    }

    // Once a field has been flagged, re-check it as the person types.
    form.addEventListener('input', (e) => {
      const fn = checks[e.target.name];
      if (fn && e.target.closest('.field').classList.contains('has-err')) setFieldError(e.target, fn(e.target.value));
    });

    let sending = false;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (sending || form.elements._honey.value) return;
      if (!validate()) return;
      const data = Object.fromEntries(new FormData(form).entries());
      delete data._honey;
      const text = summary(data);

      sending = true;
      form.setAttribute('aria-busy', 'true');
      submit.disabled = true;
      submit.textContent = 'Sending…';
      const abort = new AbortController();
      const timer = setTimeout(() => abort.abort(), 20000);
      try {
        // It has reached us if either the Supabase save or the email went through.
        await Promise.any([saveToSupabase(kind, data, abort.signal), sendEmail(kind, data, abort.signal)]);
        form.reset();
        sentOk.showModal();
      } catch {
        showFallback(kind, text);
      } finally {
        clearTimeout(timer);
        sending = false;
        form.removeAttribute('aria-busy');
        submit.disabled = false;
        submit.textContent = SUBMIT_LABEL;
      }
    });
  }
  document.querySelectorAll('.lead-form').forEach(setupQuoteForm);

  /* ---------------- "See your home with a new finish" ---------------- */
  // Its script (and everything it loads) waits until the section is near or a
  // link to it is used, so the rest of the page loads no slower
  const vis = document.getElementById('visualise');
  if (vis) {
    let loaded = false;
    const loadVis = () => {
      if (loaded) return;
      loaded = true;
      const s = document.createElement('script');
      s.src = 'js/visualiser.js?v=20261206b';
      s.async = true;
      document.head.append(s);
    };
    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        if (entries.some((e) => e.isIntersecting)) { io.disconnect(); loadVis(); }
      }, { rootMargin: '600px 0px' });
      io.observe(vis);
    } else {
      loadVis();
    }
    document.querySelectorAll('[data-vis-open]').forEach((a) => a.addEventListener('click', loadVis));
  }
})();
