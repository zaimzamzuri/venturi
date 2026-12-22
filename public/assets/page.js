// Venturi buyer pages: countdowns, videos that load on play, and the order form's live total.
// Small on purpose (no packages): pages must open fast on a phone with a weak signal.
(() => {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];

  // Everything that belongs to elements of the page. Runs once on load, and again when Studio's
  // editor swaps the page body in its live preview (each element is set up only once).
  const init = () => {
  // One id per form send: ad pixels in the browser and the same event sent from the server carry
  // it, so the ad platform counts the lead or sale once.
  $$('form[action*="/_v/"]').forEach(f => {
    if (f.querySelector('input[name="vt_eid"]')) return;
    const i = document.createElement('input');
    i.type = 'hidden'; i.name = 'vt_eid';
    i.value = 'vt-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
    f.appendChild(i);
  });
  // Countdowns: to a date, or a number of minutes from this visitor's first visit (kept on the device).
  $$('[data-countdown]').forEach(el => {
    if (el.dataset.on) return;
    el.dataset.on = '1';
    let end = +el.dataset.end * 1000;
    if (el.dataset.mode !== 'date' || !end) {
      const key = 'vt-cd-' + el.dataset.key;
      let first = 0;
      try { first = +localStorage.getItem(key) || 0; if (!first) { first = Date.now(); localStorage.setItem(key, first); } } catch (e) { first = Date.now(); }
      end = first + (+el.dataset.minutes || 15) * 60000;
    }
    const pad = n => String(n).padStart(2, '0');
    const tick = () => {
      if (!el.isConnected) return;
      const left = Math.max(0, Math.floor((end - Date.now()) / 1000));
      $('[data-h]', el).textContent = pad(Math.floor(left / 3600));
      $('[data-m]', el).textContent = pad(Math.floor(left % 3600 / 60));
      $('[data-s]', el).textContent = pad(left % 60);
      if (!left) { el.classList.add('done'); return; }
      setTimeout(tick, 1000 - Date.now() % 1000);
    };
    tick();
  });

  // The order form.
  $$('form[data-checkout]').forEach(form => {
    if (form.dataset.on) return;
    form.dataset.on = '1';
    checkout(form);
  });

  // Chats.
  $$('[data-chat]').forEach(box => {
    if (box.dataset.on) return;
    box.dataset.on = '1';
    try { chat(box); } catch (e) { /* the first messages and the order button still work */ }
  });
  };

  // Videos: only the picture loads until play is pressed.
  document.addEventListener('click', e => {
    const f = e.target.closest('[data-embed]');
    if (!f || $('iframe', f)) return;
    const i = document.createElement('iframe');
    i.src = f.dataset.embed; i.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media'; i.allowFullscreen = true; i.title = 'Video';
    f.appendChild(i);
  });

  // Buttons stay pressed while a form is sent (no double orders).
  document.addEventListener('submit', e => {
    const f = e.target;
    if (f.dataset.busy === undefined || e.defaultPrevented) return;
    const b = e.submitter || $('[type=submit]', f);
    if (b) { if (b.classList.contains('busy')) { e.preventDefault(); return; } b.classList.add('busy'); }
  });
  addEventListener('pageshow', () => $$('.busy').forEach(b => b.classList.remove('busy')));

  // An empty or wrong field: the browser's message says what to fix, in the store's words.
  const fieldMsg = { name: 'msgName', email: 'msgEmail', phone: 'msgPhone' };
  document.addEventListener('invalid', e => {
    const i = e.target, d = i.form && i.form.dataset;
    const m = d && d[fieldMsg[i.name] || (i.hasAttribute('data-req') ? 'msgAddr' : '')];
    if (m && !i.validity.customError) i.setCustomValidity(m);
  }, true);
  document.addEventListener('input', e => { if (e.target.validity && e.target.validity.customError) e.target.setCustomValidity(''); }, true);

  // The order form: live total, address fields only when needed, discount codes.
  function checkout(form) {
    const d = form.dataset;
    const fmt = minor => {
      // The same shape as the server's prices ("RM 49.90", "$49.90", "€49.90"), so nothing jumps when it updates.
      const num = (Math.abs(minor) / 10 ** +d.dec).toFixed(+d.dec).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
      const sep = /^[A-Za-z]/.test(d.sym) && d.sym.length > 1 && !d.sym.includes('$') ? ' ' : '';
      return (minor < 0 ? '−' : '') + d.sym + sep + num;
    };
    let discount = 0, discKind = '', total = 0;
    // Tax worked out the way the server does (app/Tax.php): per rate, the discount spread over the items by price.
    const taxOf = (items, sub, ship) => {
      if (d.taxRate === undefined) return 0;
      const incl = d.taxIncl === '1', onShip = discKind === 'shipping';
      const itemsOff = onShip ? 0 : Math.min(discount, sub), shipOff = onShip ? Math.min(discount, ship) : 0;
      let given = 0, big = 0;
      const shares = items.map((i, k) => {
        const s = sub > 0 ? Math.floor((+i.dataset.price || 0) * itemsOff / sub) : 0;
        given += s;
        if ((+i.dataset.price || 0) > (+items[big].dataset.price || 0)) big = k;
        return s;
      });
      if (given < itemsOff && items.length) shares[big] += itemsOff - given;
      const bases = {};
      items.forEach((i, k) => { const r = +i.dataset.tax || 0; bases[r] = (bases[r] || 0) + (+i.dataset.price || 0) - shares[k]; });
      if (d.taxShip === '1' && ship > 0) bases[+d.taxRate] = (bases[+d.taxRate] || 0) + ship - shipOff;
      let t = 0;
      for (const r in bases) {
        const b = bases[r], n = +r;
        if (n > 0 && b > 0) t += incl ? b - Math.round(b * 10000 / (10000 + n)) : Math.round(b * n / 10000);
      }
      return t;
    };
    const chosen = () => $('input[name=product]:checked', form) || $('input[type=hidden][name=product]', form);
    const update = () => {
      const p = chosen(), bump = $('input[name=bump]', form);
      const items = [p, bump && bump.checked ? bump : null].filter(Boolean);
      const sub = items.reduce((s, i) => s + (+i.dataset.price || 0), 0);
      const physical = items.some(i => i.dataset.kind === 'physical');
      const ship = physical && +d.ship > 0 && !(+d.free > 0 && sub >= +d.free) ? +d.ship : 0;
      const tax = taxOf(items, sub, ship);
      total = Math.max(0, sub + ship - discount) + (d.taxIncl === '1' ? 0 : tax);
      const trow = $('[data-row=tax]', form);
      if (trow) { trow.hidden = !tax; $('[data-sum=tax]', form).textContent = fmt(tax); }
      $('[data-sum=sub]', form).textContent = fmt(sub);
      $('[data-sum=ship]', form).textContent = ship ? fmt(ship) : '';
      $('[data-row=ship]', form).hidden = !ship;
      $('[data-sum=disc]', form).textContent = '−' + fmt(discount);
      $('[data-row=disc]', form).hidden = !discount;
      $('[data-sum=total]', form).textContent = fmt(total);
      const addr = $('[data-address-fields]', form);
      if (addr) {
        const need = d.address === 'required' || (d.address === 'auto' && physical);
        addr.hidden = !need;
        $$('[data-req]', addr).forEach(i => { i.required = need; });
      }
      form.dispatchEvent(new CustomEvent('vt:total'));
    };
    form.addEventListener('change', update);
    // For card fields on this form (pay.js): what's owed now, and the discount the server worked out.
    form.vt = { get total() { return total; }, fmt, discount(off, kind) { discount = off; discKind = kind; update(); } };
    update();

    // Discount codes are checked by the server.
    const cbtn = $('[data-coupon]', form);
    cbtn?.addEventListener('click', async () => {
      const code = $('input[name=coupon]', form).value.trim(), msg = $('[data-coupon-msg]', form);
      if (!code) return;
      cbtn.classList.add('busy');
      try {
        const fd = new FormData(form);
        const r = await fetch(cbtn.dataset.coupon, { method: 'POST', body: fd, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const j = await r.json();
        discount = r.ok ? +j.discount || 0 : 0;
        discKind = r.ok ? j.kind || '' : '';
        msg.textContent = j.message || '';
        msg.style.color = r.ok ? '' : 'var(--bad)';
      } catch (e) { msg.textContent = 'Could not check the code. Try again.'; }
      cbtn.classList.remove('busy');
      update();
    });

    // Clear messages from the browser when a field is fixed; scroll to the first problem.
    form.addEventListener('invalid', e => {
      const f = e.target.closest('.f');
      if (f) f.classList.add('bad');
      if (!form.dataset.scrolled) { form.dataset.scrolled = '1'; e.target.scrollIntoView({ block: 'center', behavior: 'smooth' }); setTimeout(() => { delete form.dataset.scrolled; }, 400); }
    }, true);
    form.addEventListener('input', e => e.target.closest('.f')?.classList.remove('bad'));

    // Sent back to the form (a payment that didn't go through, a sold-out product): what the buyer
    // typed is still there. Kept only in this tab, and only until the order goes through.
    const key = 'vt-co-' + (form.getAttribute('action') || '');
    form.addEventListener('submit', () => {
      const keep = {};
      new FormData(form).forEach((v, k) => { if (typeof v === 'string' && !/^(_csrf|website|product)$/.test(k)) keep[k] = v; });
      $$('input[type=checkbox][name]', form).forEach(c => { keep[c.name] = c.checked ? c.value : ''; });
      const p = chosen();
      if (p && p.type === 'radio') keep.product = p.value;
      try { sessionStorage.setItem(key, JSON.stringify(keep)); } catch (e) {}
    });
    if (new URLSearchParams(location.search).has('vt_e')) {
      let kept = null;
      try { kept = JSON.parse(sessionStorage.getItem(key) || 'null'); } catch (e) {}
      if (kept) {
        Object.entries(kept).forEach(([k, v]) => {
          $$('[name="' + CSS.escape(k) + '"]', form).forEach(i => {
            if (i.type === 'radio') i.checked = i.value === v;
            else if (i.type === 'checkbox') i.checked = v !== '' && v !== '0';
            else if (i.type !== 'hidden' && i.type !== 'file') i.value = v;
          });
        });
        update();
      }
    } else {
      try { sessionStorage.removeItem(key); } catch (e) {}
    }
  }

  // The chat: answers the owner wrote, matched here in the browser (nothing to wait for, no AI).
  // Only questions it can't answer go to the server, for the owner's list in Studio, and, with the
  // AI answers module on, to the owner's AI (cfg.ai), which answers from what the shop's pages say.
  function chat(box) {
    const cfg = JSON.parse(box.dataset.chat || '{}');
    const rules = cfg.rules || [], txt = cfg.txt || {}, same = cfg.same || [], person = cfg.person || [];
    const log = $('.chat-log', box), form = $('.chat-in', box), input = $('input', form), all = $('[data-chat-all]', box);
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const root = document.documentElement;
    let misses = 0, started = false, contacted = false, choices = [], queue = Promise.resolve(), aiLeft = 12;
    const asked = new Set(), hist = [];
    // The chat so far, for the AI's follow-ups ("and to Sabah?"): the newest few lines, as text. The
    // shop's lines go with proof (k: which answer; s: the server's signature), else the server drops them.
    const remember = (r, t, x) => { t = String(t || '').trim(); if (t) { hist.push(Object.assign({ r, t: x && x.s ? t : t.slice(0, 500) }, x || {})); if (hist.length > 8) hist.shift(); } };
    const textOf = html => { const d = document.createElement('div'); d.innerHTML = html; return d.textContent; };
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    form.hidden = false;

    // Text as the matcher reads it (the same as Chat::plain on the server).
    const plain = s => String(s).toLowerCase().normalize('NFD').replace(/\p{Mn}+/gu, '')
      .replace(/ß/g, 'ss').replace(/æ/g, 'ae').replace(/œ/g, 'oe').replace(/ø/g, 'o').replace(/đ/g, 'd').replace(/ł/g, 'l').replace(/ı/g, 'i')
      .replace(/[^\p{L}\p{N}]+/gu, ' ').replace(/(\p{L})\1{2,}/gu, '$1').replace(/\s+/g, ' ').trim();
    const squeeze = w => w.replace(/(.)\1+/g, '$1'); // "good" and "goood" read the same
    const bare = w => w.length > 5 ? w.replace(/(nya|lah|kah|pun)$/, '') : w; // Malay and Indonesian endings: harganya = harga
    // Letters to change, add, drop or swap to turn a into b (stops once past max).
    const dist = (a, b, max) => {
      if (Math.abs(a.length - b.length) > max) return max + 1;
      let p2 = null, p1 = Array.from({ length: b.length + 1 }, (_, j) => j);
      for (let i = 1; i <= a.length; i++) {
        const c = [i]; let low = i;
        for (let j = 1; j <= b.length; j++) {
          let v = Math.min(p1[j] + 1, c[j - 1] + 1, p1[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
          if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) v = Math.min(v, p2[j - 2] + 1);
          c.push(v); if (v < low) low = v;
        }
        if (low > max) return max + 1;
        p2 = p1; p1 = c;
      }
      return p1[b.length];
    };
    // One typed word against one word of an answer: 1 the same, .9 the same start, .8 a small typo.
    const wordFit = (w, k) => {
      if (w === k || squeeze(w) === squeeze(k) || bare(w) === k) return 1;
      if (k.length >= 4 && w.startsWith(k)) return 0.9;
      if (w.length >= 5 && k.startsWith(w) && k.length - w.length <= 2) return 0.9;
      const max = k.length <= 4 ? 0 : k.length <= 8 ? 1 : 2;
      if (max && dist(w, k, max) <= max) return 0.8;
      if (k.length >= 5 && w.length > k.length && dist(w.slice(0, k.length), k, 1) <= 1) return 0.7;
      return 0;
    };
    // A word or a few words ("how much") against everything typed: [how well, which typed words].
    const fit = (words, line, k) => {
      const best = part => { let b = 0, at = -1; words.forEach((w, n) => { if (b < 1) { const f = wordFit(w, part); if (f > b) { b = f; at = n; } } }); return [b, at]; };
      if (!k.includes(' ')) { const [b, at] = best(k); return [b, at < 0 ? [] : [at]]; }
      const parts = k.split(' '), at = [];
      let sum = 0;
      for (const part of parts) { const [b, n] = best(part); if (!b) return [0, []]; sum += b; at.push(n); }
      return [(' ' + line + ' ').includes(' ' + k + ' ') ? 1 : 0.85 * sum / parts.length, [...new Set(at)]];
    };
    const alts = k => { const out = [k]; same.forEach(g => { if (g.includes(k)) g.forEach(x => { if (!out.includes(x)) out.push(x); }); }); return out; };
    // Rare words count more: a word only one answer lists says more than one that five answers list.
    const df = {};
    rules.forEach(r => new Set(r.k || []).forEach(k => { df[k] = (df[k] || 0) + 1; }));
    const idf = n => Math.log((rules.length - n + 0.5) / (n + 0.5) + 1);
    const one = idf(1) || 1;
    const score = text => {
      const line = plain(text), words = line.split(' ').filter(Boolean);
      return rules.map((r, i) => {
        if ((r.n || []).some(k => fit(words, line, k)[0] >= 0.9)) return { i, s: 0 };
        // Each typed word counts once per answer, by its best match ("deliver" and "delivery" both
        // listed don't make "delivery" count twice); a few words found together share the weight.
        const got = words.map(() => 0);
        (r.k || []).forEach(k => {
          const w = idf(df[k] || 1) / one;
          alts(k).forEach(a => { const [f, at] = fit(words, line, a); at.forEach(n => { got[n] = Math.max(got[n], f * w / at.length); }); });
        });
        return { i, s: got.reduce((x, y) => x + y, 0) };
      }).sort((a, b) => b.s - a.s);
    };
    const asksPerson = line => person.some(k => k.includes(' ') ? (' ' + line + ' ').includes(' ' + k + ' ') : line.split(' ').some(w => w === k || squeeze(w) === squeeze(k)));

    // Events for the ad and analytics tags (they listen for vt:track). Never what was typed.
    const track = (name, data) => {
      if (cfg.pv) return;
      try { document.dispatchEvent(new CustomEvent('vt:track', { detail: { name, data: data || {}, id: 'vt-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8) } })); } catch (e) {}
    };
    const start = () => { if (!started) { started = true; track('ChatStart'); } };
    const post = (q, kind) => {
      if (!cfg.post) return;
      const fd = new FormData(); fd.append('q', q); fd.append('kind', kind); fd.append('v', cfg.v || 0);
      try { if (!(navigator.sendBeacon && navigator.sendBeacon(cfg.post, fd))) fetch(cfg.post, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(() => {}); } catch (e) {}
    };

    // Messages.
    const scroll = node => {
      const behavior = reduce ? 'auto' : 'smooth';
      if (node && node.offsetHeight > log.clientHeight * 0.8) log.scrollTo({ top: node.offsetTop - 10, behavior });
      else log.scrollTo({ top: log.scrollHeight, behavior });
    };
    const row = (who, node, label = true) => {
      const m = document.createElement('div');
      m.className = 'cm new ' + who;
      if (label) { const s = document.createElement('span'); s.className = 'sr'; s.textContent = (who === 'me' ? txt.you : txt.bot) + ': '; m.appendChild(s); }
      if (node) m.appendChild(node);
      log.appendChild(m);
      return m;
    };
    const clearChoices = () => {
      $$('.chips', log).forEach(c => { if (c.contains(document.activeElement)) log.focus({ preventScroll: true }); c.remove(); });
      choices = [];
    };
    const say = text => { clearChoices(); remember('u', text); const b = document.createElement('div'); b.className = 'bub'; b.textContent = text; row('me', b); scroll(); };
    const chips = (list, focus) => {
      const wrap = document.createElement('div');
      wrap.className = 'chips';
      list.filter(Boolean).forEach(c => wrap.appendChild(c));
      choices = [...wrap.children];
      if (focus && choices[0]) setTimeout(() => choices[0].focus(), 30);
      return choices.length ? wrap : null;
    };
    const typing = () => {
      const dots = row('typing', null, false);
      dots.setAttribute('aria-hidden', 'true');
      dots.innerHTML = '<span></span><span></span><span></span>';
      scroll();
      return dots;
    };
    // A message from the chat, after a short "typing" (none when the answer already took its time: wait 0).
    const bot = (html, list, focus, wait) => {
      queue = queue.then(() => new Promise(done => {
        const show = () => {
          const b = document.createElement('div'); b.className = 'bub'; b.innerHTML = html;
          const m = row('bot', b);
          const c = chips(list || [], focus);
          if (c) m.appendChild(c);
          scroll(m);
          done();
        };
        if (wait === 0) { show(); return; }
        const dots = typing();
        setTimeout(() => { dots.remove(); show(); }, reduce ? 120 : Math.min(1100, 420 + html.length * 1.4));
      }));
    };
    const arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13m-5-5.5L18.5 12 13 17.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    const link = (l, cls) => {
      if (!l || !l.h) return null;
      const a = document.createElement('a');
      a.className = 'chip ' + (cls || 'go'); a.href = l.h; a.innerHTML = arrow; a.prepend(document.createTextNode(l.x));
      if (/^https?:/.test(l.h) && !l.h.startsWith(location.origin)) { a.target = '_blank'; a.rel = 'noopener'; }
      return a;
    };
    const ruleChip = i => {
      const r = rules[i]; if (!r || !r.t) return null;
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'chip'; b.textContent = r.t; b.dataset.r = i;
      return b;
    };
    // Up to three questions not asked yet, for the next tap.
    const more = (n = 3, skip = []) => rules.map((r, i) => i).filter(i => rules[i].t && !asked.has(i) && !skip.includes(i)).slice(0, n);
    const order = () => link(cfg.order);
    const reply = (i, focus) => {
      const r = rules[i];
      asked.add(i); misses = 0;
      remember('a', textOf(r.a), { k: i });
      track('ChatAnswer', { answer: r.t || '#' + (i + 1) });
      const own = link(r.l);
      bot(r.a, [own, ...more().map(ruleChip), own && cfg.order && r.l.h === cfg.order.h ? null : order()], focus);
    };
    // WhatsApp and email, with the question typed in.
    const contacts = text => {
      const about = cfg.product || cfg.name || '';
      const wa = cfg.wa ? link({ h: 'https://wa.me/' + cfg.wa + '?text=' + encodeURIComponent((txt.hello || '%s').replace('%s', about) + '\n' + text), x: txt.wa }, 'go contact') : null;
      const mail = cfg.email ? link({ h: 'mailto:' + cfg.email + '?subject=' + encodeURIComponent(about) + '&body=' + encodeURIComponent(text), x: txt.mail }, 'contact') : null;
      return [wa, mail].filter(Boolean);
    };
    const reach = (text, stuck) => {
      const c = contacts(text);
      if (!c.length) { bot(cfg.miss, [...more().map(ruleChip), order()]); return; }
      bot(stuck ? txt.stuck : txt.person, [...c, order()]);
    };
    const miss = (text, near, saved) => {
      misses++;
      if (!saved) post(text, 'miss');
      if (misses >= 3 && (cfg.wa || cfg.email)) { reach(text, true); return; }
      // The closest answers, else ones not asked yet, else the first ones again.
      const list = near.length ? near : more().length ? more() : rules.map((r, i) => i).filter(i => rules[i].t).slice(0, 3);
      bot(cfg.miss, [...list.map(ruleChip), misses >= 2 ? order() : null]);
    };
    // No answer of the owner's fits: their AI answers from the shop's own words (the server checks
    // every amount in it first). Anything that goes wrong ends as an ordinary "no answer".
    const askAi = text => {
      if (!cfg.ai || aiLeft <= 0) return false;
      aiLeft--;
      const h = hist.slice(0, -1);
      queue = queue.then(() => new Promise(done => {
        const dots = typing();
        const ctl = window.AbortController ? new AbortController() : null;
        const stop = setTimeout(() => { if (ctl) ctl.abort(); }, 30000);
        fetch(cfg.ai, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ q: text, h, v: cfg.v || 0 }), credentials: 'same-origin', signal: ctl ? ctl.signal : undefined })
          .then(r => r.json()).catch(() => ({}))
          .then(j => {
            clearTimeout(stop); dots.remove(); done();
            j = j || {};
            if (j.a && !j.reach) {
              misses = 0;
              remember('a', j.t, { s: j.s });
              track('ChatAnswer', { answer: 'AI' });
              bot(j.a + '<small class="ai-tag">' + esc(txt.ai || 'AI') + '</small>', [...more().map(ruleChip), order()], false, 0);
            } else if (j.a) bot(j.a, [...contacts(text), order()], false, 0);
            else if (j.reach) reach(text, true);
            else miss(text, [], !!j.saved);
          });
      }));
      return true;
    };
    const ask = (text, viaKeys) => {
      const line = plain(text);
      if (!line) return;
      start();
      // "1", "2"…: the buttons of the last message, in order.
      if (/^[1-9]$/.test(line) && choices[+line - 1]) { choices[+line - 1].click(); return; }
      say(text);
      const exact = rules.findIndex(r => r.t && plain(r.t) === line);
      if (exact >= 0) { reply(exact, viaKeys); return; }
      const ranked = score(text), [a, b] = ranked;
      // Asking for a person goes to a person ("a real person" isn't "is this real?"), unless the
      // owner wrote an answer for that very word (say, "phone").
      if (asksPerson(line) && !(a && a.s >= 0.75 && (rules[a.i].k || []).some(k => person.includes(k)))) { post(text, 'person'); reach(text, false); return; }
      if (a && a.s >= 0.75 && (!b || b.s < a.s * 0.75)) { reply(a.i, viaKeys); return; }
      if (a && a.s >= 0.4) { bot(txt.mean, ranked.filter(r => r.s >= Math.max(0.4, a.s * 0.5)).slice(0, 3).map(r => ruleChip(r.i)).concat(order()), viaKeys); return; }
      if (!askAi(text)) miss(text, []);
    };

    form.addEventListener('submit', e => { e.preventDefault(); const t = input.value.trim().slice(0, 300); input.value = ''; ask(t, false); input.focus(); });
    box.addEventListener('click', e => {
      const b = e.target.closest('button.chip');
      if (b) { start(); say(b.textContent); reply(+b.dataset.r, e.detail === 0); return; }
      const a = e.target.closest('a.chip, .chat-log a');
      if (!a) return;
      start();
      if (a.classList.contains('contact') && !contacted) { contacted = true; track('Contact', { method: a.href.startsWith('mailto:') ? 'email' : 'whatsapp' }); }
      // A link to a part of this page (an order form further down): show the whole page and go there.
      const id = (a.getAttribute('href') || '').startsWith('#') ? a.getAttribute('href').slice(1) : '';
      const to = id && document.getElementById(id);
      if (to && !box.contains(to) && root.classList.contains('chat-only')) {
        e.preventDefault(); whole(false);
        requestAnimationFrame(() => to.scrollIntoView({ block: 'start' }));
      }
    });

    // The whole page as a chat: the rest of the page is one tap away. Not in Studio's preview, not when
    // a buyer comes back to an order form further down (a payment that didn't go through).
    const vv = window.visualViewport;
    const fitScreen = () => {
      if (!vv || !root.classList.contains('chat-only')) return;
      box.closest('.b-chat').style.setProperty('--chat-h', Math.round(vv.height) + 'px');
      box.closest('.b-chat').style.setProperty('--chat-top', Math.round(vv.offsetTop) + 'px');
    };
    // On the whole page, a small button brings the chat back (shown while the chat is out of sight).
    let fab = null, seen = true;
    const fabShow = () => { if (fab) fab.hidden = root.classList.contains('chat-only') || seen; };
    const whole = on => {
      root.classList.toggle('chat-only', on);
      if (all) all.textContent = on ? all.dataset.whole : all.dataset.back;
      if (!on) {
        box.closest('.b-chat').style.cssText = '';
        if (!fab) {
          fab = document.createElement('button');
          fab.type = 'button'; fab.className = 'chat-fab'; fab.hidden = true;
          fab.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 18.5V6.8A2.8 2.8 0 0 1 7.8 4h8.4A2.8 2.8 0 0 1 19 6.8v6.4a2.8 2.8 0 0 1-2.8 2.8H9z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>';
          fab.appendChild(document.createTextNode(all.dataset.back));
          fab.addEventListener('click', () => { whole(true); scrollTo(0, 0); });
          document.body.appendChild(fab);
          if ('IntersectionObserver' in window) new IntersectionObserver(es => { seen = es[0].isIntersecting; fabShow(); }).observe(box);
        }
      }
      fabShow();
      fitScreen();
    };
    const target = location.hash.length > 1 && document.getElementById(location.hash.slice(1));
    if (box.classList.contains('full') && !cfg.pv && !new URLSearchParams(location.search).has('vt_e') && !(target && !box.contains(target)) && !$('.chat.full.on')) {
      box.classList.add('on');
      all.dataset.whole = all.textContent; all.dataset.back = txt.back || all.textContent; all.hidden = false;
      all.addEventListener('click', () => {
        const on = !root.classList.contains('chat-only');
        whole(on);
        if (!on) { const next = box.closest('.b-chat').nextElementSibling; if (next) next.scrollIntoView({ block: 'start' }); } else scrollTo(0, 0);
      });
      whole(true);
      if (vv) { vv.addEventListener('resize', fitScreen); vv.addEventListener('scroll', fitScreen); }
      input.addEventListener('focus', () => setTimeout(() => scroll(), 300));
    }

    // Questions to tap, under the first messages.
    const first = chips(more(5).map(ruleChip));
    if (first) row('bot', first, false);
  }

  init();
  window.vtPageInit = init;

  // Sent back from a payment that didn't go through (?vt_e=pay): say so above the order form.
  const code = new URLSearchParams(location.search).get('vt_e');
  const co = $('form[data-checkout]');
  const text = code && co && co.dataset['msg' + code.charAt(0).toUpperCase() + code.slice(1).replace(/[^a-z]/g, '')];
  if (text) {
    const p = document.createElement('p');
    p.className = 'co-alert'; p.setAttribute('role', 'alert'); p.textContent = text.replace('%s', () => co.vt ? co.vt.fmt(co.vt.total) : '');
    co.prepend(p);
    co.scrollIntoView({ block: 'start' });
  }
})();
