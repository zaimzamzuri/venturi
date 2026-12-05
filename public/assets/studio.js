// Venturi Studio: the small things every page shares. Plain JavaScript, no packages.
(() => {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const csrf = () => $('meta[name="csrf"]')?.content || '';
  const base = $('meta[name="base"]')?.content || '';
  const V = (window.Venturi = window.Venturi || {});

  // ---- fetch with the form token; JSON in, JSON out -----------------------------------------
  V.api = async (url, opts = {}) => {
    const init = { method: opts.method || (opts.body ? 'POST' : 'GET'), headers: { 'X-CSRF-Token': csrf(), 'X-Requested-With': 'fetch', Accept: 'application/json' }, credentials: 'same-origin' };
    if (opts.body instanceof FormData) init.body = opts.body;
    else if (opts.body !== undefined) { init.body = JSON.stringify(opts.body); init.headers['Content-Type'] = 'application/json'; }
    const res = await fetch(url, init);
    let data = null;
    try { data = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok) {
      const err = new Error((data && (data.message || data.error)) || 'Something went wrong (' + res.status + ').');
      err.status = res.status; err.data = data; throw err;
    }
    return data;
  };

  // ---- toasts -----------------------------------------------------------------------------------
  const icons = { ok: 'check-circle', error: 'alert', info: 'info' };
  V.toast = (msg, type = 'ok', ms = 3800) => {
    const box = $('#toasts'); if (!box) return;
    const t = document.createElement('div');
    t.className = 'toast ' + type;
    const sprite = (document.querySelector('link[rel=stylesheet]')?.href || '').replace(/studio\.css.*$/, 'icons.svg');
    t.innerHTML = '<svg class="i" aria-hidden="true"><use href="' + sprite + '#' + (icons[type] || 'info') + '"/></svg><span></span>';
    t.lastChild.textContent = msg;
    box.appendChild(t);
    setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 300); }, ms);
  };
  try { JSON.parse($('#flashes')?.textContent || '[]').forEach(([type, msg]) => V.toast(msg, type)); } catch (e) {}

  // ---- theme -------------------------------------------------------------------------------------
  $$('[data-theme-toggle]').forEach(b => b.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem('vt-theme', next); } catch (e) {}
    document.dispatchEvent(new CustomEvent('vt:theme', { detail: next }));
  }));

  // ---- the side menu on phones ---------------------------------------------------------------
  const side = $('#side'), scrim = $('.scrim');
  const setSide = open => { side?.classList.toggle('open', open); scrim?.classList.toggle('open', open); };
  $$('[data-side-open]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); setSide(true); }));
  $$('[data-side-close]').forEach(b => b.addEventListener('click', () => setSide(false)));

  // ---- drop-down menus -------------------------------------------------------------------------
  let openMenu = null;
  const closeMenu = () => { if (openMenu) { openMenu.menu.classList.add('hide'); openMenu.btn.setAttribute('aria-expanded', 'false'); openMenu = null; } };
  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-menu]');
    if (btn) {
      const menu = document.getElementById(btn.dataset.menu);
      const was = openMenu && openMenu.menu === menu;
      closeMenu();
      if (!was && menu) {
        menu.classList.remove('hide'); btn.setAttribute('aria-expanded', 'true'); openMenu = { btn, menu };
        // Keep it on screen: a menu that would stick out on one side opens towards the other.
        if (menu.dataset.pos === undefined) menu.dataset.pos = menu.getAttribute('style') || '';
        menu.setAttribute('style', menu.dataset.pos);
        const r = menu.getBoundingClientRect();
        if (r.left < 8) { menu.style.right = 'auto'; menu.style.left = '0'; }
        else if (r.right > innerWidth - 8) { menu.style.left = 'auto'; menu.style.right = '0'; }
        menu.querySelector('a,button')?.focus({ preventScroll: true });
      }
      return;
    }
    if (openMenu && !openMenu.menu.contains(e.target)) closeMenu();
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeMenu(); setSide(false); } });

  // ---- dialogs ----------------------------------------------------------------------------------
  document.addEventListener('click', e => {
    const o = e.target.closest('[data-open]');
    if (o) { e.preventDefault(); const d = document.getElementById(o.dataset.open);
      if (d && o.dataset.set) { try { Object.entries(JSON.parse(o.dataset.set)).forEach(([k, v]) => { const f = d.querySelector('[name="' + k + '"]'); if (f) f.value = v; }); } catch (err) {} }
      d?.showModal(); d?.querySelector('[autofocus],input,select,textarea,button')?.focus(); }
    const c = e.target.closest('[data-close]');
    if (c) { e.preventDefault(); c.closest('dialog')?.close(); }
  });
  $$('dialog').forEach(d => d.addEventListener('click', e => { if (e.target === d) d.close(); }));

  // ---- confirm before dangerous forms ------------------------------------------------------
  V.confirm = (text, { ok = 'Yes, go ahead', danger = true } = {}) => new Promise(resolve => {
    const d = document.createElement('dialog');
    d.innerHTML = '<div class="dlg"><div class="dlg-head"><div><h2></h2></div></div><div class="dlg-foot"><button type="button" class="btn" data-no>Cancel</button><button type="button" class="btn ' + (danger ? 'danger' : 'primary') + '" data-yes></button></div></div>';
    d.querySelector('h2').textContent = text;
    d.querySelector('[data-yes]').textContent = ok;
    document.body.appendChild(d);
    const done = v => { d.close(); d.remove(); resolve(v); };
    d.querySelector('[data-no]').onclick = () => done(false);
    d.querySelector('[data-yes]').onclick = () => done(true);
    d.addEventListener('cancel', () => done(false));
    d.showModal(); d.querySelector('[data-yes]').focus();
  });
  document.addEventListener('submit', async e => {
    const f = e.target;
    if (f.dataset.confirm && !f.dataset.confirmed) {
      e.preventDefault();
      if (await V.confirm(f.dataset.confirm, { ok: f.dataset.confirmOk || 'Yes, go ahead' })) { f.dataset.confirmed = '1'; f.requestSubmit(e.submitter || undefined); }
      return;
    }
    const b = e.submitter || f.querySelector('[type=submit]');
    if (b && f.dataset.fetch === undefined) setTimeout(() => b.classList.add('busy'), 0);
  }, true);

  // ---- forms sent in the background (switches, quick saves) ---------------------------------
  document.addEventListener('submit', async e => {
    const f = e.target;
    if (f.dataset.fetch === undefined || e.defaultPrevented) return;
    e.preventDefault();
    const b = e.submitter || f.querySelector('[type=submit]');
    b?.classList.add('busy');
    try {
      const data = await V.api(f.action, { body: new FormData(f) });
      if (data?.message) V.toast(data.message, 'ok');
      if (data?.redirect) location.href = data.redirect;
      f.dispatchEvent(new CustomEvent('vt:saved', { detail: data, bubbles: true }));
      if (f.dataset.remove) f.closest(f.dataset.remove)?.remove();
      if (f.dataset.reload !== undefined) location.reload();
    } catch (err) {
      V.toast(err.message, 'error', 6000);
      f.dispatchEvent(new CustomEvent('vt:failed', { detail: err, bubbles: true }));
    } finally { b?.classList.remove('busy'); }
  });
  $$('[data-autosubmit]').forEach(el => el.addEventListener('change', () => el.form?.requestSubmit()));

  // ---- copy buttons ---------------------------------------------------------------------------
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    e.preventDefault();
    const src = b.dataset.copy.startsWith('#') ? $(b.dataset.copy) : null;
    const text = src ? (src.value ?? src.textContent) : b.dataset.copy;
    try { await navigator.clipboard.writeText(text); V.toast(b.dataset.copied || 'Copied'); }
    catch (err) { V.toast('Copy didn\'t work here: select the text and copy it yourself.', 'error'); }
  });

  // ---- clickable rows ------------------------------------------------------------------------
  document.addEventListener('click', e => {
    const tr = e.target.closest('tr[data-href]');
    if (!tr || e.target.closest('a,button,input,label,select')) return;
    if (e.metaKey || e.ctrlKey) window.open(tr.dataset.href, '_blank'); else location.href = tr.dataset.href;
  });

  // ---- drop zones -----------------------------------------------------------------------------
  $$('.drop').forEach(z => {
    ['dragenter', 'dragover'].forEach(t => z.addEventListener(t, () => z.classList.add('over')));
    ['dragleave', 'drop'].forEach(t => z.addEventListener(t, () => z.classList.remove('over')));
    const inp = z.querySelector('input[type=file]');
    inp?.addEventListener('change', () => {
      const name = inp.files?.[0]?.name;
      const out = z.querySelector('[data-file-name]');
      if (name && out) out.textContent = name;
      if (z.dataset.autosubmit !== undefined) inp.form?.requestSubmit();
    });
  });

  // ---- a dialog named in the address (#new) opens on arrival ----------------------------------------
  const hashDlg = location.hash.length > 1 && document.querySelector('dialog[data-hash="' + location.hash.slice(1) + '"]');
  if (hashDlg) { hashDlg.showModal(); history.replaceState(null, '', location.pathname + location.search); }

  // ---- picture fields: upload on choose or drop, show it, keep its path in a hidden input --------
  $$('[data-image-field]').forEach(box => {
    const hidden = $('input[type=hidden]', box), prev = $('.preview', box), drop = $('.drop', box), file = $('input[type=file]', box);
    const show = item => { hidden.value = item ? item.path : ''; prev.hidden = !item; drop.hidden = !!item; if (item) $('img', prev).src = item.full || item.url; hidden.dispatchEvent(new Event('input', { bubbles: true })); };
    file?.addEventListener('change', async () => {
      if (!file.files[0]) return;
      const fd = new FormData(); fd.append('file', file.files[0]);
      drop.classList.add('busy');
      try { const r = await V.api(base + '/studio/media', { body: fd }); show(r.item); }
      catch (err) { V.toast(err.message, 'error', 6000); }
      finally { drop.classList.remove('busy'); file.value = ''; }
    });
    $('[data-clear]', box)?.addEventListener('click', () => show(null));
  });

  // ---- parts of a form shown only for some choices: data-when="name=value" or data-when="checkbox" --
  const syncWhen = () => $$('[data-when]').forEach(el => {
    const [name, val] = el.dataset.when.split('=');
    const f = el.closest('form') || document;
    let inputs = $$('[data-show-when="' + name + '"]', f);
    if (!inputs.length) inputs = $$('[name="' + name + '"]', f);
    const on = inputs.some(i => (i.type === 'radio' || i.type === 'checkbox') ? i.checked && (val === undefined || i.value === val) : (val === undefined ? !!i.value : i.value === val));
    el.hidden = !on;
    // An option offered only for some choices: hidden and not pickable, and a select left on one moves to its first choice.
    if (el.tagName === 'OPTION') {
      el.disabled = !on;
      const sel = el.parentElement;
      if (!on && sel && sel.value === el.value) { sel.value = [...sel.options].find(o => !o.disabled)?.value ?? ''; sel.dispatchEvent(new Event('change', { bubbles: true })); }
    }
  });
  document.addEventListener('change', e => { if (e.target.matches('[data-show-when], input[type=radio], select')) syncWhen(); });
  syncWhen();

  // ---- money and slug helpers in forms ------------------------------------------------------
  $$('[data-slug-from]').forEach(slug => {
    const src = document.getElementById(slug.dataset.slugFrom);
    let touched = slug.value !== '';
    slug.addEventListener('input', () => { touched = true; });
    src?.addEventListener('input', () => {
      if (touched) return;
      slug.value = src.value.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
    });
  });

  // ---- warn before leaving a changed form ---------------------------------------------------
  $$('form[data-guard]').forEach(f => {
    let dirty = false;
    f.addEventListener('input', () => { dirty = true; });
    f.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  });

  // ---- command palette (Ctrl/⌘ K) -------------------------------------------------------------
  const jumps = [
    ['Today', base + '/studio', 'today', 'G T'], ['Flows', base + '/studio/flows', 'flows', 'G F'], ['Products', base + '/studio/products', 'products', 'G P'],
    ['Orders', base + '/studio/orders', 'orders', 'G O'], ['Contacts', base + '/studio/contacts', 'contacts', 'G C'], ['Payments', base + '/studio/payments', 'payments', ''],
    ['Modules', base + '/studio/modules', 'modules', ''], ['Settings', base + '/studio/settings', 'settings', ''],
    ['New flow', base + '/studio/flows#new', 'plus', ''], ['New product', base + '/studio/products/new', 'plus', ''],
    ['Make a payment method with AI', base + '/studio/payments/ai', 'sparkle', ''],
  ];
  let pal = null;
  const sprite = () => (document.querySelector('link[rel=stylesheet]')?.href || '').replace(/studio\.css.*$/, 'icons.svg');
  const openPalette = () => {
    if (pal) return;
    pal = document.createElement('dialog');
    pal.innerHTML = '<div class="palette"><div class="q"><svg class="i"><use href="' + sprite() + '#search"/></svg><input type="text" placeholder="Search orders, contacts, flows, products… or jump" aria-label="Search"><span class="kbd">Esc</span></div><div class="res" role="listbox"></div></div>';
    document.body.appendChild(pal);
    const input = pal.querySelector('input'), res = pal.querySelector('.res');
    let sel = 0, items = [], timer = null;
    const draw = groups => {
      res.innerHTML = '';
      items = [];
      groups.forEach(([title, list]) => {
        if (!list.length) return;
        const g = document.createElement('div'); g.className = 'grp'; g.textContent = title; res.appendChild(g);
        list.forEach(([label, href, ic, k]) => {
          const a = document.createElement('a'); a.href = href; a.setAttribute('role', 'option');
          a.innerHTML = '<svg class="i sm"><use href="' + sprite() + '#' + ic + '"/></svg><span></span><span class="k"></span>';
          a.children[1].textContent = label; a.children[2].textContent = k || '';
          res.appendChild(a); items.push(a);
        });
      });
      sel = 0; mark();
    };
    const mark = () => items.forEach((a, i) => a.setAttribute('aria-selected', i === sel ? 'true' : 'false'));
    const local = q => jumps.filter(j => j[0].toLowerCase().includes(q.toLowerCase()));
    draw([['Go to', jumps]]);
    input.addEventListener('input', () => {
      const q = input.value.trim();
      clearTimeout(timer);
      if (q.length < 2) { draw([['Go to', local(q)]]); return; }
      timer = setTimeout(async () => {
        try {
          const data = await V.api(base + '/studio/search?q=' + encodeURIComponent(q));
          draw([['Go to', local(q)], ...data.groups]);
        } catch (e) { draw([['Go to', local(q)]]); }
      }, 140);
    });
    input.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown') { e.preventDefault(); sel = Math.min(items.length - 1, sel + 1); mark(); items[sel]?.scrollIntoView({ block: 'nearest' }); }
      if (e.key === 'ArrowUp') { e.preventDefault(); sel = Math.max(0, sel - 1); mark(); items[sel]?.scrollIntoView({ block: 'nearest' }); }
      if (e.key === 'Enter' && items[sel]) { e.preventDefault(); location.href = items[sel].href; }
    });
    pal.addEventListener('close', () => { pal.remove(); pal = null; });
    pal.addEventListener('click', e => { if (e.target === pal) pal.close(); });
    pal.showModal(); input.focus();
  };
  $$('[data-palette]').forEach(b => b.addEventListener('click', openPalette));
  let g = false;
  document.addEventListener('keydown', e => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openPalette(); return; }
    if (e.target.closest('input,textarea,select,[contenteditable]')) return;
    if (e.key === '/') { e.preventDefault(); openPalette(); return; }
    if (e.key.toLowerCase() === 'g') { g = true; setTimeout(() => { g = false; }, 800); return; }
    if (g) {
      const to = { t: '', f: '/flows', p: '/products', o: '/orders', c: '/contacts' }[e.key.toLowerCase()];
      if (to !== undefined) location.href = base + '/studio' + to;
      g = false;
    }
  });

  // ---- relative times stay fresh --------------------------------------------------------------
  V.ago = iso => {
    const d = (Date.now() - new Date(iso + 'Z').getTime()) / 1000;
    if (d < 45) return 'just now';
    if (d < 3600) return Math.max(1, Math.round(d / 60)) + ' min ago';
    if (d < 86400) return Math.round(d / 3600) + ' h ago';
    return null;
  };
  // A page restored from the back/forward cache: no button stays "busy".
  addEventListener('pageshow', e => { if (e.persisted) $$('.btn.busy').forEach(b => b.classList.remove('busy')); });
  // The installer and store settings: fill in this browser's time zone.
  $$('input[data-tz]').forEach(i => { if (!i.value) try { i.value = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {} });

  setInterval(() => $$('time[data-ago]').forEach(t => { const s = V.ago(t.getAttribute('datetime')); if (s) t.textContent = s; }), 30000);

  // ---- forms that say when they have unsaved changes, and ask before leaving them -----------------
  $$('form[data-dirty]').forEach(f => {
    const note = $('[data-dirty-note]', f);
    const snap = () => new URLSearchParams([...new FormData(f)].filter(([, v]) => typeof v === 'string')).toString();
    let clean = snap(), leaving = false;
    const check = () => { const d = snap() !== clean; f.classList.toggle('dirty', d); if (note) note.hidden = !d; return d; };
    f.addEventListener('input', check); f.addEventListener('change', check);
    f.addEventListener('submit', () => { leaving = true; });
    addEventListener('beforeunload', e => { if (!leaving && check()) { e.preventDefault(); e.returnValue = ''; } });
  });

  // ---- a search box that filters a list on the page: data-filter=".row" data-filter-groups=".group" --
  $$('input[data-filter]').forEach(i => {
    const run = () => {
      const q = i.value.trim().toLowerCase();
      let shown = 0;
      $$(i.dataset.filter).forEach(r => { const on = !q || (r.dataset.text || r.textContent).toLowerCase().includes(q); r.hidden = !on; if (on) shown++; });
      if (i.dataset.filterGroups) $$(i.dataset.filterGroups).forEach(g => { g.hidden = !!q && !$$(i.dataset.filter, g).some(r => !r.hidden); });
      const empty = $('[data-filter-empty]'); if (empty) empty.hidden = shown > 0;
    };
    i.addEventListener('input', run);
  });

  // ---- a button that sends its form somewhere else and says what happened (e.g. "Send a test") ---
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-post-form]');
    if (!b) return;
    e.preventDefault();
    const f = b.closest('form'); if (!f || b.classList.contains('busy')) return;
    if (!f.reportValidity()) return;
    b.classList.add('busy');
    try { const r = await V.api(b.dataset.postForm, { body: new FormData(f) }); V.toast(r.message || 'Done', 'ok', 6000); }
    catch (err) { V.toast(err.message, 'error', 9000); }
    finally { b.classList.remove('busy'); }
  });
})();
