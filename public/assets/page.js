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
    let discount = 0, discKind = '';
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
      const total = Math.max(0, sub + ship - discount) + (d.taxIncl === '1' ? 0 : tax);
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
    };
    form.addEventListener('change', update);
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
        msg.style.color = r.ok ? '' : '#d1343a';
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

  init();
  window.vtPageInit = init;

  // Sent back from a payment that didn't go through (?vt_e=pay): say so above the order form.
  const code = new URLSearchParams(location.search).get('vt_e');
  const co = $('form[data-checkout]');
  const text = code && co && co.dataset['msg' + code.charAt(0).toUpperCase() + code.slice(1).replace(/[^a-z]/g, '')];
  if (text) {
    const p = document.createElement('p');
    p.className = 'co-alert'; p.setAttribute('role', 'alert'); p.textContent = text;
    co.prepend(p);
    co.scrollIntoView({ block: 'start' });
  }
})();
