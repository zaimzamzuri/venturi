// Venturi: paying right on the order form. A payment method's own form (card fields in the service's
// frame) sits under its name, drawn by its package's form.js. Loaded only on order forms that have one.
//
// A service's script is heavy, so it comes when the buyer gets near the payment part. Until its form
// is ready, and when it can't load (blocked, offline, very slow), the button sends the buyer to the
// service's page, as every other order form does: nobody is left without a way to pay.
(() => {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const makers = {}, scripts = {};
  const PATIENCE = 20000; // ms for a form to be ready, then the service's page it is

  // form.js says how to draw its form: Venturi.payForm('my-pay', async (box, data, order) => ({ change, check, pay })).
  window.Venturi = Object.assign(window.Venturi || {}, { payForm(id, make) { makers[id] = make; } });
  const maker = (id, src) => scripts[id] || (scripts[id] = new Promise((ok, no) => {
    const s = document.createElement('script');
    s.src = src;
    s.onload = () => makers[id] ? ok(makers[id]) : no(new Error(id + ': form.js calls no Venturi.payForm()'));
    s.onerror = () => no(new Error(id + ': form.js could not load'));
    document.head.append(s);
  }));
  const note = e => console.warn('Venturi: ' + (e && e.message || e));

  $$('form[data-checkout]').forEach(form => {
    const boxes = $$('[data-pay-form]', form);
    if (!boxes.length || !form.vt || form.dataset.pay) return;
    form.dataset.pay = '1';
    const words = form.dataset, button = $('button[type=submit]', form), message = $('[data-pay-msg]', form);
    const value = name => ((form.elements[name] || {}).value || '').trim();
    const forms = new Map(boxes.map(box => [box.dataset.payForm, { box, state: 'waiting', order: order(box) }]));
    const picked = () => forms.get(value('method'));
    let near = false, last = null; // last: the order made for what's in the form now, and what finishes its payment
    addEventListener('pageshow', e => { if (e.persisted && last) last.left = true; }); // on another page meanwhile, and back

    // What a form.js knows about the order: always as it is this moment.
    function order(box) {
      return {
        form,
        get total() { return form.vt.total; }, // in the currency's smallest unit
        // Keep the card for one-click offers after this page, or for renewals of a repeating product.
        get keep() {
          return 'keeps' in box.dataset && ('offers' in words
            || !!$('input[type=hidden][name=product][data-repeats], input[name=product][data-repeats]:checked, input[name=bump][data-repeats]:checked', form));
        },
        get buyer() {
          const a = $('[data-address-fields]', form);
          return { name: value('name'), email: value('email'), phone: value('phone'), address: a && !a.hidden
            ? { line1: value('line1'), line2: value('line2'), city: value('city'), state: value('state'), postcode: value('postcode'), country: value('country') } : null };
        },
      };
    }

    const show = () => {
      const now = picked(), owed = form.vt.total > 0;
      forms.forEach(f => { f.box.hidden = f !== now || f.state === 'off' || !owed; });
      if (!now || !owed) return;
      if (near) draw(now);
      if (now.state === 'ready' && now.api.change) now.api.change();
    };

    async function draw(f) {
      if (f.state !== 'waiting') return;
      f.state = 'loading';
      try {
        const id = f.box.dataset.payForm;
        const late = new Promise((ok, no) => setTimeout(() => no(new Error(id + ': its form took too long')), PATIENCE));
        f.api = await Promise.race([maker(id, f.box.dataset.src).then(make => make(f.box, JSON.parse(f.box.dataset.with || '{}'), f.order)), late]);
        f.state = 'ready';
      } catch (e) {
        f.state = 'off';
        note(e);
      }
      show();
    }

    const say = text => {
      message.textContent = text || '';
      message.hidden = !text;
      if (text) message.scrollIntoView({ block: 'nearest' }); // smoothly, unless the buyer prefers less motion (page.css)
    };
    // This form can't take the payment after all: on to the service's page, with everything as it was typed, and the order made for it.
    const elsewhere = f => {
      f.state = 'off';
      if (last) {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = 'again'; i.value = last.code;
        form.append(i);
      }
      form.submit();
      return true;
    };

    // The order on the server. Returns what finishes its payment here, true when the buyer is on their
    // way to another page, or null (it said why).
    async function place(f) {
      const sent = new FormData(form);
      sent.set('on_page', '1');
      sent.set('shown', f.order.total);
      sent.set('keep', f.order.keep ? '1' : '0');
      const same = JSON.stringify([...sent]);
      // Pressed again with nothing changed (a declined card, another one typed in): the order is already there.
      if (last && last.same === same) return last.browser;
      if (last) sent.set('again', last.code);
      if (last && last.left) sent.set('back', '1');
      const r = await fetch(form.getAttribute('action'), { method: 'POST', body: sent, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      if (r.status === 429) { say(words.msgMany); return null; }
      // Not this shop's answer but a page, a firewall's check for example: the buyer has to see that, so the form goes the plain way.
      if (r.status !== 500 && !/json/.test(r.headers.get('content-type') || '')) return elsewhere(f);
      const j = await r.json();
      if (j.go) { location.assign(j.go); return true; }
      if (j.error === 'total') {
        form.vt.discount(+j.discount || 0, j.kind || '');
        if (form.vt.total !== j.total) {
          // This page is older than the prices: a fresh one, with what was typed kept. Still old: the service's page shows the total.
          const u = new URL(location.href);
          if (u.searchParams.get('vt_e') === 'total') return elsewhere(f);
          u.searchParams.set('vt_e', 'total');
          location.replace(u);
          return true;
        }
        say(words.msgTotal.replace('%s', () => form.vt.fmt(j.total)));
        return null;
      }
      if (j.error) {
        if (j.error === 'code') form.vt.discount(0, '');
        say(words['msg' + String(j.error).charAt(0).toUpperCase() + String(j.error).slice(1)] || words.msgStart);
        return null;
      }
      last = { same, code: j.code, browser: j.same && last ? last.browser : j.browser };
      return last.browser;
    }

    // Returns true when the buyer is on their way to the next page, else false (and says why).
    async function pay(f) {
      // The form's own check comes first, still inside the tap: phone wallets only open their sheet then.
      const wrong = await f.api.check();
      if (typeof wrong === 'string') {
        say(wrong);
        if (!wrong) f.box.scrollIntoView({ block: 'nearest' });
        return false;
      }
      const browser = await place(f);
      if (browser === true || browser === null) return !!browser;
      let why;
      try { why = await f.api.pay(browser); } catch (e) { note(e); return elsewhere(f); }
      if (why === true) return true;
      say(why || words.msgPay);
      return false;
    }

    form.addEventListener('submit', async e => {
      const f = picked();
      if (!f || f.state !== 'ready' || !(form.vt.total > 0)) return; // the service's page, or nothing to pay
      e.preventDefault();
      if (button.classList.contains('busy')) return;
      button.classList.add('busy');
      say('');
      let away = false;
      try { away = await pay(f); } catch (err) { note(err); say(words.msgStart); }
      if (!away) button.classList.remove('busy');
    });

    form.addEventListener('vt:total', show);
    const come = () => { if (!near) { near = true; show(); } };
    form.addEventListener('focusin', come, { once: true });
    // The page's own pictures and fonts first, then the payment form once its place is within two screens.
    const watch = () => {
      if (!window.IntersectionObserver) return come();
      const o = new IntersectionObserver(es => { if (es.some(x => x.isIntersecting)) { o.disconnect(); come(); } }, { rootMargin: '1200px 0px' });
      o.observe($('.co-pay', form));
    };
    document.readyState === 'complete' ? watch() : addEventListener('load', watch, { once: true });
    show();
  });
})();
