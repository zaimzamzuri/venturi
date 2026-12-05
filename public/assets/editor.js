// Venturi page editor. The page is a list of blocks (JSON); this file edits that list, shows it in
// a live preview rendered by the server (the same code that publishes it), and saves as you go.
(() => {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const V = window.Venturi;
  const B = JSON.parse($('#ed-boot').textContent);
  const S = B.schema;
  const sprite = ($('link[href*="studio.css"]')?.href || '').replace(/studio\.css.*$/, 'icons.svg');
  const ic = (n, c = 'sm') => '<svg class="i ' + c + '" aria-hidden="true"><use href="' + sprite + '#' + n + '"/></svg>';
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstElementChild; };
  const uid = () => Math.random().toString(36).slice(2, 9);
  const clone = o => JSON.parse(JSON.stringify(o));

  let doc = B.doc; doc.blocks = doc.blocks || []; doc.meta = doc.meta || {};
  let theme = B.theme;
  let sel = doc.blocks.length ? 0 : -1;
  const past = [], future = [];
  let lastKey = '', lastAt = 0;

  // ---- history -------------------------------------------------------------------------------
  const snapshot = (key) => {
    const now = Date.now();
    if (key && key === lastKey && now - lastAt < 900) { lastAt = now; return; }
    past.push(JSON.stringify({ doc, sel })); if (past.length > 120) past.shift();
    future.length = 0; lastKey = key || ''; lastAt = now; histButtons();
  };
  const histButtons = () => { $('[data-undo]').disabled = !past.length; $('[data-redo]').disabled = !future.length; };
  const restore = (from, to) => {
    if (!from.length) return;
    to.push(JSON.stringify({ doc, sel }));
    const st = JSON.parse(from.pop()); doc = st.doc; sel = Math.min(st.sel, doc.blocks.length - 1);
    lastKey = ''; histButtons(); renderAll(); changed(false);
  };
  $('[data-undo]').addEventListener('click', () => restore(past, future));
  $('[data-redo]').addEventListener('click', () => restore(future, past));
  document.addEventListener('keydown', e => {
    if (!(e.ctrlKey || e.metaKey)) { if (e.key === 'Escape' && !$('dialog[open]')) { select(-1); } return; }
    const k = e.key.toLowerCase();
    if (k === 'z' && !e.shiftKey) { e.preventDefault(); restore(past, future); }
    else if ((k === 'z' && e.shiftKey) || k === 'y') { e.preventDefault(); restore(future, past); }
    else if (k === 's') { e.preventDefault(); save(true); }
  });

  // ---- saving ----------------------------------------------------------------------------------
  let saveTimer = 0, saving = false, pending = false, unsaved = false;
  const state = (t, cls) => { const s = $('[data-state]'); s.className = 'ed-state ' + (cls || ''); s.lastElementChild.textContent = t; };
  const save = async (now) => {
    clearTimeout(saveTimer);
    if (!now) { saveTimer = setTimeout(() => save(true), 900); return; }
    if (saving) { pending = true; return; }
    saving = true; state('Saving…', 'busy');
    try { await V.api(B.urls.save, { body: { doc } }); unsaved = false; state('Saved', 'ok'); }
    catch (err) { state('Not saved', 'bad'); V.toast(err.message + ' Trying again…', 'error'); saveTimer = setTimeout(() => save(true), 4000); }
    saving = false;
    if (pending) { pending = false; save(true); }
  };
  addEventListener('beforeunload', e => { if (unsaved) { e.preventDefault(); e.returnValue = ''; } });
  const changed = (withHistory = true, key = '') => {
    if (withHistory) snapshot(key);
    unsaved = true; state('Editing…', 'busy'); save(); preview();
  };

  // ---- preview ---------------------------------------------------------------------------------
  const frame = $('[data-preview]');
  let pTimer = 0, pSeq = 0, loaded = false;
  const EDIT_CSS = '[data-b]{position:relative;cursor:pointer;transition:box-shadow .12s}[data-b]:hover{box-shadow:inset 0 0 0 2px rgba(61,123,255,.45)}'
    + '[data-b].vt-sel{box-shadow:inset 0 0 0 2px #3d7bff}[data-b].vt-sel::before{content:attr(data-label);position:absolute;z-index:40;top:0;left:0;background:#3d7bff;color:#fff;font:600 11px/1 system-ui,sans-serif;padding:5px 8px;border-radius:0 0 6px 0;letter-spacing:.02em}'
    + 'a,button,input,select,label,summary{cursor:pointer}';
  const preview = () => { clearTimeout(pTimer); pTimer = setTimeout(runPreview, 220); };
  const runPreview = async () => {
    const seq = ++pSeq;
    try {
      const r = await V.api(B.urls.render, { body: { variant: B.variant.id, doc, theme } });
      if (seq !== pSeq) return;
      const d = frame.contentDocument;
      if (!loaded || !d || !d.body) { frame.srcdoc = r.html; return; }
      const fresh = new DOMParser().parseFromString(r.html, 'text/html');
      // The page's own styles (font, colours, layout): replace them when the look changed.
      const olds = $$('style:not([data-ed])', d.head), news = $$('style', fresh.head);
      if (olds.map(s => s.textContent).join('\n') !== news.map(s => s.textContent).join('\n')) {
        olds.forEach(s => s.remove());
        const edStyle = $('style[data-ed]', d.head);
        news.forEach(s => d.head.insertBefore(d.importNode(s, true), edStyle));
      }
      d.body.className = fresh.body.className;
      d.body.replaceChildren(...[...fresh.body.childNodes].filter(n => n.nodeName !== 'SCRIPT').map(n => d.importNode(n, true)));
      try { frame.contentWindow.vtPageInit?.(); } catch (e) { /* the page script may still be loading */ }
      decorate();
    } catch (err) { if (seq === pSeq) V.toast(err.message, 'error'); }
  };
  frame.addEventListener('load', () => {
    loaded = true;
    const d = frame.contentDocument;
    const s = d.createElement('style'); s.dataset.ed = '1'; s.textContent = EDIT_CSS; d.head.appendChild(s);
    d.addEventListener('click', e => {
      const b = e.target.closest('[data-b]');
      if (e.target.closest('a,button,form,summary,label,input,select')) e.preventDefault();
      if (b) select(+b.dataset.b, false);
    }, true);
    d.addEventListener('submit', e => e.preventDefault(), true);
    decorate(true);
  });
  const decorate = (scroll) => {
    const d = frame.contentDocument; if (!d) return;
    $$('[data-b]', d).forEach(n => { const b = doc.blocks[+n.dataset.b]; n.dataset.label = b ? (S[b.t]?.label || b.t) : ''; n.classList.toggle('vt-sel', +n.dataset.b === sel); });
    if (scroll) $('[data-b].vt-sel', d)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  };
  $$('[data-device]').forEach(b => b.addEventListener('click', () => {
    $$('[data-device]').forEach(x => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
    $('[data-frame]').classList.toggle('phone', b.dataset.device === 'phone');
  }));

  // ---- the block list (outline) ----------------------------------------------------------------
  const summary = b => {
    const d = b.d || {};
    const t = d.heading || d.title || d.label || d.yes || d.caption || d.url || (d.items && d.items[0] && (d.items[0].title || d.items[0].q || d.items[0].quote)) || d.body || d.text || '';
    return String(t).replace(/\*\*|==|\*/g, '').replace(/\s+/g, ' ').trim().slice(0, 60);
  };
  const renderOutline = () => {
    const ol = $('[data-outline]');
    ol.innerHTML = '';
    doc.blocks.forEach((b, i) => {
      const s = S[b.t] || { label: b.t, icon: 'layout' };
      const li = el('<li draggable="true" data-i="' + i + '" class="' + (i === sel ? 'on' : '') + '"><button type="button" class="ol-main">' + ic(s.icon) + '<span><b>' + esc(s.label) + '</b><small>' + esc(summary(b) || ' ') + '</small></span></button>'
        + '<span class="tone t-' + esc(b.tone || 'plain') + '" title="' + esc(B.tones[b.tone || 'plain']) + ' background"></span><span class="grip" aria-hidden="true">' + ic('grip') + '</span></li>');
      li.querySelector('.ol-main').addEventListener('click', () => select(i, true));
      ol.appendChild(li);
    });
    if (!doc.blocks.length) ol.appendChild(el('<li class="ol-empty">This page is empty. Add a block to start.</li>'));
  };
  // Drag to reorder.
  let dragFrom = -1;
  $('[data-outline]').addEventListener('dragstart', e => { const li = e.target.closest('li[data-i]'); if (!li) return; dragFrom = +li.dataset.i; li.classList.add('drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(dragFrom)); });
  $('[data-outline]').addEventListener('dragend', () => { dragFrom = -1; $$('[data-outline] li').forEach(l => l.classList.remove('drag', 'over')); });
  $('[data-outline]').addEventListener('dragover', e => { const li = e.target.closest('li[data-i]'); if (dragFrom < 0 || !li) return; e.preventDefault(); $$('[data-outline] li').forEach(l => l.classList.toggle('over', l === li)); });
  $('[data-outline]').addEventListener('drop', e => {
    const li = e.target.closest('li[data-i]'); if (dragFrom < 0 || !li) return; e.preventDefault();
    const to = +li.dataset.i; if (to === dragFrom) return;
    snapshot(); const [b] = doc.blocks.splice(dragFrom, 1); doc.blocks.splice(to, 0, b); sel = to; renderAll(); changed(false);
  });

  const select = (i, scroll) => {
    sel = i; renderOutline(); renderInspector(); decorate(scroll);
    if (i >= 0 && $('.ed-left [data-tab="page"]').getAttribute('aria-selected') === 'true') tab('blocks');
  };

  // ---- block actions -------------------------------------------------------------------------
  const move = (i, dir) => { const j = i + dir; if (j < 0 || j >= doc.blocks.length) return; snapshot(); [doc.blocks[i], doc.blocks[j]] = [doc.blocks[j], doc.blocks[i]]; sel = j; renderAll(); changed(false); };
  const dup = i => { snapshot(); const c = clone(doc.blocks[i]); c.id = uid(); c.anchor = ''; doc.blocks.splice(i + 1, 0, c); sel = i + 1; renderAll(); changed(false); };
  const del = async i => {
    const b = doc.blocks[i];
    if (['checkout', 'accept', 'optin'].includes(b.t) && !(await V.confirm('Remove the ' + (S[b.t]?.label || '') + '? Without it, buyers can\'t ' + (b.t === 'optin' ? 'sign up' : 'order') + ' on this page.', { ok: 'Remove' }))) return;
    snapshot(); doc.blocks.splice(i, 1); sel = Math.min(i, doc.blocks.length - 1); renderAll(); changed(false);
  };
  const blank = t => {
    const d = {};
    (S[t].fields || []).forEach(f => { d[f.k] = f.t === 'list' ? [] : f.t === 'toggle' ? false : f.t === 'seg' ? Object.keys(f.o)[0] : ''; });
    if (t === 'features') d.items = [{ title: 'A benefit', text: '' }, { title: 'Another benefit', text: '' }];
    if (t === 'faq') d.items = [{ q: 'A question buyers ask', a: 'The answer.' }];
    if (t === 'testimonials') d.items = [{ quote: 'What a buyer said.', name: 'Name', detail: '', photo: '', stars: '5' }];
    if (t === 'hero') { d.heading = 'Your headline'; d.layout = 'center'; }
    if (t === 'text') d.heading = 'A heading';
    if (t === 'cta') { d.button = 'Get it now'; d.to = 'next'; }
    if (t === 'countdown') { d.mode = 'visitor'; d.minutes = 15; d.label = 'Offer ends in'; }
    if (t === 'image') d.width = 'wide';
    if (t === 'spacer') d.size = 'm';
    if (t === 'chat') {
      const c = B.chat || {}, p = (B.products || [])[0];
      Object.assign(d, { layout: 'full', messages: [{ text: c.first || 'Hi! Ask me anything.', image: '' }], product: p ? p.id : null, button: c.order || 'Order now', to: 'next',
        rules: clone(c.starter || []), miss: '', words: '', status: '', placeholder: '', fine: '' });
    }
    return { t, id: uid(), tone: 'plain', d };
  };
  const add = t => { snapshot(); const at = sel >= 0 ? sel + 1 : doc.blocks.length; doc.blocks.splice(at, 0, blank(t)); sel = at; $('#block-palette').close(); renderAll(); changed(false); setTimeout(() => decorate(true), 400); };

  // Palette.
  const palette = () => {
    const body = $('[data-palette-body]'); body.innerHTML = '';
    const groups = {};
    Object.entries(S).forEach(([t, s]) => { if (s.only && !s.only.includes(B.step.kind)) return; (groups[s.group] = groups[s.group] || []).push([t, s]); });
    Object.entries(groups).forEach(([g, list]) => {
      body.appendChild(el('<div class="pal-g">' + esc(g) + '</div>'));
      const grid = el('<div class="pal"></div>');
      list.forEach(([t, s]) => { const b = el('<button type="button" class="pal-b">' + ic(s.icon, 'lg') + '<b>' + esc(s.label) + '</b></button>'); b.addEventListener('click', () => add(t)); grid.appendChild(b); });
      body.appendChild(grid);
    });
    $('#block-palette').showModal();
  };
  $('[data-add-block]').addEventListener('click', palette);

  // ---- the inspector (fields of the selected block) --------------------------------------------
  const insp = $('[data-inspector]');
  const renderInspector = () => {
    insp.innerHTML = '';
    if (sel < 0 || !doc.blocks[sel]) {
      insp.appendChild(el('<div class="insp-empty">' + ic('layout', 'lg') + '<b>Nothing selected</b><p>Click a block in the preview or in the list to change it.</p><button type="button" class="btn sm" data-add>' + ic('plus') + 'Add a block</button></div>'));
      $('[data-add]', insp).addEventListener('click', palette);
      return;
    }
    const b = doc.blocks[sel], s = S[b.t] || { label: b.t, fields: [] };
    const head = el('<div class="insp-head"><span class="ic">' + ic(s.icon) + '</span><b>' + esc(s.label) + '</b><span class="spacer"></span>'
      + '<button type="button" class="btn ghost icon sm" data-act="up" title="Move up" aria-label="Move up"' + (sel === 0 ? ' disabled' : '') + '>' + ic('chevron-up') + '</button>'
      + '<button type="button" class="btn ghost icon sm" data-act="down" title="Move down" aria-label="Move down"' + (sel === doc.blocks.length - 1 ? ' disabled' : '') + '>' + ic('chevron-down') + '</button>'
      + '<button type="button" class="btn ghost icon sm" data-act="dup" title="Duplicate" aria-label="Duplicate">' + ic('dup') + '</button>'
      + '<button type="button" class="btn ghost icon sm danger" data-act="del" title="Remove" aria-label="Remove">' + ic('trash') + '</button></div>');
    head.addEventListener('click', e => { const a = e.target.closest('[data-act]')?.dataset.act; if (a === 'up') move(sel, -1); if (a === 'down') move(sel, 1); if (a === 'dup') dup(sel); if (a === 'del') del(sel); });
    insp.appendChild(head);
    const body = el('<div class="insp-body"></div>');
    if (s.hint) body.appendChild(el('<p class="notice small">' + ic('info') + '<span>' + esc(s.hint) + ' <a class="linkish" href="' + esc(B.urls.flow) + '#step-' + B.step.id + '">Open the step</a></span></p>'));
    (s.fields || []).forEach(f => body.appendChild(field(f, b.d, () => b.d, 'b' + sel)));
    // Look: background tone, anchor.
    const look = el('<div class="insp-look"><div class="flabel">Background</div><div class="tones"></div>'
      + '<details class="adv"' + (b.anchor || b.cls ? ' open' : '') + '><summary>Advanced</summary>'
      + '<div class="field"><label for="adv-anchor">Name for links (#name)</label><input class="input mono sm" id="adv-anchor" data-adv="anchor" maxlength="40" placeholder="order" value="' + esc(b.anchor || '') + '"><span class="help">Buttons elsewhere can jump here with "#' + esc(b.anchor || 'name') + '".</span></div>'
      + '<div class="field"><label for="adv-cls">CSS class</label><input class="input mono sm" id="adv-cls" data-adv="cls" maxlength="200" placeholder="big-quote" value="' + esc(b.cls || '') + '"><span class="help">Style it in Settings › Custom code, or in this page\'s custom code (Page &amp; look tab).</span></div></details></div>');
    Object.entries(B.tones).forEach(([k, l]) => {
      const t = el('<button type="button" class="tone-b t-' + k + '" aria-pressed="' + ((b.tone || 'plain') === k) + '"><i></i>' + esc(l) + '</button>');
      t.addEventListener('click', () => { snapshot(); b.tone = k; renderInspector(); renderOutline(); changed(false); });
      $('.tones', look).appendChild(t);
    });
    $('[data-adv="anchor"]', look).addEventListener('input', e => { b.anchor = e.target.value.replace(/[^a-z0-9_-]/gi, ''); changed(true, 'anchor' + sel); });
    $('[data-adv="cls"]', look).addEventListener('input', e => { b.cls = e.target.value.replace(/[^a-z0-9_ -]/gi, ''); changed(true, 'cls' + sel); });
    body.appendChild(look);
    insp.appendChild(body);
  };

  // One field. get() returns the object holding the value (so list items work the same way).
  const field = (f, obj, get, key) => {
    const wrap = el('<div class="field"></div>');
    const id = 'f-' + key + '-' + f.k;
    const val = obj[f.k];
    const set = (v, coalesce) => { get()[f.k] = v; if (coalesce) changed(true, id); else { snapshot(); changed(false); } renderOutlineSoon(); };
    const label = '<label for="' + id + '">' + esc(f.l) + '</label>';
    const help = f.h ? '<span class="help">' + esc(f.h) + '</span>' : '';
    if (f.when) { const [wk, wv] = f.when.split('='); if (String(obj[wk] || '') !== wv && !(wv === 'visitor' && !obj[wk])) wrap.hidden = true; wrap.dataset.when = f.when; }
    switch (f.t) {
      case 'text': case 'number': case 'datetime': {
        wrap.innerHTML = label + '<input class="input' + (f.big ? ' big' : '') + '" id="' + id + '" type="' + (f.t === 'number' ? 'number' : f.t === 'datetime' ? 'datetime-local' : 'text') + '"' + (f.p ? ' placeholder="' + esc(f.p) + '"' : '') + '>' + help;
        const i = $('input', wrap); i.value = val ?? ''; i.addEventListener('input', () => set(f.t === 'number' ? (i.value === '' ? '' : +i.value) : i.value, true));
        break;
      }
      case 'code': {
        wrap.innerHTML = label + '<textarea class="textarea code-area" id="' + id + '" rows="' + (f.rows || 8) + '" spellcheck="false" autocapitalize="off" autocomplete="off"' + (f.p ? ' placeholder="' + esc(f.p) + '"' : '') + '></textarea>' + help;
        const ta = $('textarea', wrap); ta.value = val ?? '';
        ta.addEventListener('input', () => set(ta.value, true));
        ta.addEventListener('keydown', e => {
          if (e.key !== 'Tab' || e.shiftKey || e.ctrlKey || e.metaKey) return;
          e.preventDefault(); ta.setRangeText('  ', ta.selectionStart, ta.selectionEnd, 'end'); set(ta.value, true);
        });
        break;
      }
      case 'textarea': case 'rich': {
        wrap.innerHTML = label + (f.t === 'rich' ? '<div class="rich-bar"><button type="button" data-w="**" title="Bold"><b>B</b></button><button type="button" data-w="*" title="Italic"><i>I</i></button><button type="button" data-w="==" title="Highlight">' + ic('star') + '</button><button type="button" data-l title="List">' + ic('list') + '</button><button type="button" data-a title="Link">' + ic('link') + '</button></div>' : '')
          + '<textarea class="textarea" id="' + id + '" rows="' + (f.rows || 4) + '"' + (f.p ? ' placeholder="' + esc(f.p) + '"' : '') + '></textarea>' + (help || (f.t === 'rich' ? '<span class="help">**bold**, *italic*, ==highlight==, lines starting with "- " make a list.</span>' : ''));
        const ta = $('textarea', wrap); ta.value = val ?? ''; ta.addEventListener('input', () => set(ta.value, true));
        wrap.addEventListener('click', e => {
          const b = e.target.closest('.rich-bar button'); if (!b) return;
          const [s0, s1] = [ta.selectionStart, ta.selectionEnd], txt = ta.value.slice(s0, s1);
          let ins;
          if (b.dataset.w) ins = b.dataset.w + (txt || 'text') + b.dataset.w;
          else if (b.dataset.l !== undefined) ins = (txt || 'A point').split('\n').map(l => '- ' + l.replace(/^- /, '')).join('\n');
          else { const u = prompt('Link address (https://…)', 'https://'); if (!u) return; ins = '[' + (txt || 'link text') + '](' + u + ')'; }
          ta.setRangeText(ins, s0, s1, 'end'); ta.focus(); set(ta.value, false);
        });
        break;
      }
      case 'seg': {
        wrap.innerHTML = '<span class="flabel">' + esc(f.l) + '</span><div class="seg"></div>' + help;
        Object.entries(f.o).forEach(([k, l]) => {
          const b = el('<button type="button" aria-pressed="' + (String(val || Object.keys(f.o)[0]) === k) + '">' + esc(l) + '</button>');
          b.addEventListener('click', () => { set(k); renderInspector(); });
          $('.seg', wrap).appendChild(b);
        });
        break;
      }
      case 'toggle': {
        wrap.innerHTML = '<label class="row between"><span>' + esc(f.l) + '</span><span class="switch"><input type="checkbox" id="' + id + '"' + (val ? ' checked' : '') + '><span class="track"></span></span></label>' + help;
        $('input', wrap).addEventListener('change', e => set(e.target.checked));
        break;
      }
      case 'product': {
        wrap.innerHTML = label + '<select class="select" id="' + id + '"><option value="">Choose a product</option>' + B.products.map(p => '<option value="' + p.id + '"' + (+val === p.id ? ' selected' : '') + '>' + esc(p.name + ' · ' + p.price) + '</option>').join('') + '</select>'
          + (B.products.length ? help : '<span class="help">No products yet. Add them in Products.</span>');
        $('select', wrap).addEventListener('change', e => set(e.target.value ? +e.target.value : null));
        break;
      }
      case 'link': {
        const opts = [['next', 'The next step'], ...B.steps.filter(s => s.id !== B.step.id).map(s => ['step:' + s.id, s.name === s.label ? s.name : s.name + ' (' + s.label + ')'])];
        const anchors = doc.blocks.filter(b => b.anchor).map(b => ['#' + b.anchor, 'On this page: ' + (S[b.t]?.label || '') + ' #' + b.anchor]);
        const all = [...opts, ...anchors];
        const isUrl = val && !all.some(o => o[0] === val);
        wrap.innerHTML = label + '<select class="select" id="' + id + '">' + all.map(o => '<option value="' + esc(o[0]) + '"' + ((val || 'next') === o[0] ? ' selected' : '') + '>' + esc(o[1]) + '</option>').join('')
          + '<option value="url"' + (isUrl ? ' selected' : '') + '>A web address…</option></select><input class="input" type="url" placeholder="https://wa.me/60123456789"' + (isUrl ? '' : ' hidden') + '>' + help;
        const s = $('select', wrap), u = $('input', wrap); if (isUrl) u.value = val;
        s.addEventListener('change', () => { u.hidden = s.value !== 'url'; if (s.value !== 'url') set(s.value); else u.focus(); });
        u.addEventListener('input', () => set(u.value.trim(), true));
        break;
      }
      case 'image': {
        wrap.innerHTML = '<span class="flabel">' + esc(f.l) + '</span><div class="img-pick"></div>' + help;
        const box = $('.img-pick', wrap);
        const draw = () => {
          const v = get()[f.k];
          box.innerHTML = v ? '<img alt="" src="' + esc(mediaUrl(v)) + '"><div class="ip-acts"><button type="button" class="btn sm" data-pick>Change</button><button type="button" class="btn sm ghost" data-clear>Remove</button></div>'
            : '<button type="button" class="ip-empty" data-pick>' + ic('image', 'lg') + '<span>Choose or drop a picture</span></button>';
        };
        draw();
        box.addEventListener('click', e => {
          if (e.target.closest('[data-pick]')) openLibrary(item => { set(item.path); draw(); });
          if (e.target.closest('[data-clear]')) { set(''); draw(); }
        });
        box.addEventListener('dragover', e => { e.preventDefault(); box.classList.add('over'); });
        box.addEventListener('dragleave', () => box.classList.remove('over'));
        box.addEventListener('drop', async e => { e.preventDefault(); box.classList.remove('over'); const file = e.dataTransfer.files[0]; if (!file) return; const item = await upload(file); if (item) { set(item.path); draw(); } });
        break;
      }
      case 'list': {
        wrap.innerHTML = '<span class="flabel">' + esc(f.l) + '</span><div class="items"></div><button type="button" class="btn sm block" data-add-item>' + ic('plus') + esc(f.add || 'Add') + '</button>';
        const items = $('.items', wrap);
        const drawItems = () => {
          items.innerHTML = '';
          const list = get()[f.k] = Array.isArray(get()[f.k]) ? get()[f.k] : [];
          list.forEach((it, n) => {
            const title = it.title || it.q || it.name || it.quote || it.text || it.keywords || 'Item ' + (n + 1);
            const box = el('<details class="item"' + (list.length <= 2 || n === list.length - 1 ? ' open' : '') + '><summary><span>' + esc(String(title).slice(0, 48)) + '</span><span class="spacer"></span>'
              + '<button type="button" class="btn ghost icon sm" data-up title="Up" aria-label="Move up">' + ic('chevron-up') + '</button><button type="button" class="btn ghost icon sm danger" data-rm title="Remove" aria-label="Remove">' + ic('x') + '</button></summary><div class="item-body"></div></details>');
            f.sub.forEach(sf => $('.item-body', box).appendChild(field(sf, it, () => get()[f.k][n], key + f.k + n)));
            $('[data-rm]', box).addEventListener('click', e => { e.preventDefault(); snapshot(); list.splice(n, 1); drawItems(); changed(false); });
            $('[data-up]', box).addEventListener('click', e => { e.preventDefault(); if (!n) return; snapshot(); [list[n - 1], list[n]] = [list[n], list[n - 1]]; drawItems(); changed(false); });
            items.appendChild(box);
          });
        };
        drawItems();
        $('[data-add-item]', wrap).addEventListener('click', () => {
          snapshot(); const it = {}; f.sub.forEach(sf => { it[sf.k] = sf.t === 'seg' ? Object.keys(sf.o)[0] : ''; });
          get()[f.k].push(it); drawItems(); changed(false);
        });
        break;
      }
    }
    return wrap;
  };
  let olTimer = 0;
  const renderOutlineSoon = () => { clearTimeout(olTimer); olTimer = setTimeout(renderOutline, 300); };
  // Show or hide fields that depend on another (countdown: minutes or date).
  insp.addEventListener('click', () => setTimeout(() => {
    const b = doc.blocks[sel]; if (!b) return;
    $$('[data-when]', insp).forEach(w => { const [k, v] = w.dataset.when.split('='); w.hidden = !((b.d[k] || (v === 'visitor' ? 'visitor' : '')) === v); });
  }, 0));

  // ---- pictures --------------------------------------------------------------------------------
  const base = $('meta[name=base]').content;
  const known = {};
  const mediaUrl = p => known[p] || (/^https?:/.test(p) ? p : base + '/media/' + p);
  const upload = async file => {
    const fd = new FormData(); fd.append('file', file);
    state('Uploading…', 'busy');
    try { const r = await V.api(B.urls.media, { body: fd }); known[r.item.path] = r.item.url; state('Saved', 'ok'); return r.item; }
    catch (err) { V.toast(err.message, 'error', 6000); state('Saved', 'ok'); return null; }
  };
  let onPick = null;
  const openLibrary = async cb => {
    onPick = cb;
    const dlg = $('#media-lib'), lib = $('[data-lib]', dlg);
    lib.innerHTML = '<p class="muted small">Loading…</p>';
    dlg.showModal();
    try {
      const r = await V.api(B.urls.media);
      lib.innerHTML = r.items.length ? '' : '<p class="muted small">No pictures yet. Upload the first one above.</p>';
      r.items.forEach(it => { known[it.path] = it.url; const b = el('<button type="button" class="lib-i"><img alt="" loading="lazy" src="' + esc(it.url) + '"></button>'); b.addEventListener('click', () => { dlg.close(); onPick?.(it); }); lib.appendChild(b); });
    } catch (err) { lib.innerHTML = '<p class="muted small">' + esc(err.message) + '</p>'; }
  };
  $('[data-lib-upload]').addEventListener('change', async e => { const f = e.target.files[0]; e.target.value = ''; if (!f) return; const it = await upload(f); if (it) { $('#media-lib').close(); onPick?.(it); } });

  // ---- Page & look tab ---------------------------------------------------------------------------
  const tab = t => {
    $$('.ed-tabs [data-tab]').forEach(b => b.setAttribute('aria-selected', b.dataset.tab === t ? 'true' : 'false'));
    $$('.ed-left [data-pane]').forEach(p => { p.hidden = p.dataset.pane !== t; });
    if (t === 'page') renderPage();
  };
  $$('.ed-tabs [data-tab]').forEach(b => b.addEventListener('click', () => tab(b.dataset.tab)));
  let themeTimer = 0;
  const saveTheme = () => { clearTimeout(themeTimer); preview(); themeTimer = setTimeout(async () => { try { await V.api(B.urls.theme, { body: theme }); } catch (err) { V.toast(err.message, 'error'); } }, 700); };
  const renderPage = () => {
    const p = $('[data-pane="page"]'); p.innerHTML = '';
    const m = doc.meta;
    const sec = el('<div class="stack tight"><div class="flabel">Shared in links</div></div>');
    [{ k: 'title', t: 'text', l: 'Title (tab and shares)', p: 'The first headline is used if empty' }, { k: 'description', t: 'textarea', l: 'Description (search and shares)', rows: 3 }, { k: 'image', t: 'image', l: 'Picture when shared' }]
      .forEach(f => sec.appendChild(field(f, m, () => doc.meta, 'meta')));
    const ni = field({ k: 'noindex', t: 'toggle', l: 'Hide from search engines' }, m, () => doc.meta, 'meta'); sec.appendChild(ni);
    p.appendChild(sec);
    const code = el('<details class="stack tight page-code"' + (m.css || m.head || m.end ? ' open' : '') + '><summary class="flabel">Custom code <span class="faint">(this page only)</span></summary>'
      + '<p class="small muted">For every page of the store, use Settings › Custom code. Head and body code run on the live page, not in this preview.</p></details>');
    [{ k: 'css', t: 'code', l: 'CSS', rows: 6, p: '.b-hero h1 { font-size: 4rem; }' },
     { k: 'head', t: 'code', l: 'Code in the <head>', rows: 4, p: '<meta …>' },
     { k: 'end', t: 'code', l: 'Code before </body>', rows: 4, p: '<script>…</script>' }]
      .forEach(f => code.appendChild(field(f, m, () => doc.meta, 'meta')));
    p.appendChild(code);
    const look = el('<div class="stack tight look"><div class="flabel">Look of the store <span class="faint">(every page)</span></div><div class="swatches"></div>'
      + '<label class="row small">Own colour <input type="color" class="color" value="' + esc(theme.accent) + '"></label>'
      + '<div class="field page-bg"' + (theme.dark ? ' hidden' : '') + '><span class="flabel">Page background</span><div class="swatches bgs"></div>'
      + '<label class="row small">Own background <input type="color" class="bgcolor" value="' + esc(theme.bg || '#ffffff') + '"></label></div>'
      + '<div class="field"><span class="flabel">Font</span><div class="fonts"></div></div>'
      + '<div class="field"><span class="flabel">Headings</span><div class="seg heads"></div></div>'
      + '<div class="field"><span class="flabel">Corners</span><div class="seg corners"></div></div>'
      + '<label class="row between small"><span>Dark pages</span><span class="switch"><input type="checkbox" class="dark"' + (theme.dark ? ' checked' : '') + '><span class="track"></span></span></label></div>');
    Object.entries(B.presets).forEach(([k, [name, hex]]) => {
      const s = el('<button type="button" class="sw" title="' + esc(name) + '" aria-label="' + esc(name) + '" aria-pressed="' + (theme.accent === hex) + '" style="--c:' + hex + '"></button>');
      s.addEventListener('click', () => { theme.accent = hex; renderPage(); saveTheme(); });
      $('.swatches', look).appendChild(s);
    });
    $('.color', look).addEventListener('input', e => { theme.accent = e.target.value; saveTheme(); });
    Object.entries(B.pages).forEach(([k, [name, hex]]) => {
      const s = el('<button type="button" class="sw sw-bg" title="' + esc(name) + '" aria-label="' + esc(name) + ' background" aria-pressed="' + ((theme.bg || '#ffffff') === hex) + '" style="--c:' + hex + '"></button>');
      s.addEventListener('click', () => { theme.bg = hex; renderPage(); saveTheme(); });
      $('.bgs', look).appendChild(s);
    });
    $('.bgcolor', look).addEventListener('input', e => { theme.bg = e.target.value; saveTheme(); });
    Object.entries(B.fonts).forEach(([k, [name, sub]]) => {
      const b = el('<button type="button" class="font-b f-' + k + '" aria-pressed="' + (theme.font === k) + '"><b>' + esc(name) + '</b><span>' + esc(sub) + '</span></button>');
      b.addEventListener('click', () => { theme.font = k; renderPage(); saveTheme(); });
      $('.fonts', look).appendChild(b);
    });
    Object.entries(B.headings || {}).forEach(([k, l]) => {
      const b = el('<button type="button" aria-pressed="' + ((theme.headings || 'normal') === k) + '">' + esc(l) + '</button>');
      b.addEventListener('click', () => { theme.headings = k; renderPage(); saveTheme(); });
      $('.heads', look).appendChild(b);
    });
    [[0, 'Square'], [8, 'Soft'], [14, 'Round'], [24, 'Pill']].forEach(([r, l]) => {
      const b = el('<button type="button" aria-pressed="' + (+theme.radius === r) + '">' + l + '</button>');
      b.addEventListener('click', () => { theme.radius = r; renderPage(); saveTheme(); });
      $('.corners', look).appendChild(b);
    });
    $('.dark', look).addEventListener('change', e => { theme.dark = e.target.checked; $('.page-bg', look).hidden = theme.dark; saveTheme(); });
    p.appendChild(look);
  };

  // ---- publish -------------------------------------------------------------------------------------
  $('[data-publish]').addEventListener('click', async e => {
    const b = e.currentTarget; b.classList.add('busy');
    try { await save(true); const r = await V.api(B.urls.publish, { body: {} }); V.toast(r.message, 'ok'); }
    catch (err) { V.toast(err.message, 'error', 6000); }
    b.classList.remove('busy');
  });

  const renderAll = () => { renderOutline(); renderInspector(); };
  renderAll();
  histButtons();
  runPreview();
})();
