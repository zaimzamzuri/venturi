// The site's clickable mock: pages Venturi really published, with the server swapped for this file.
// Nothing is sent anywhere: forms move to the next page, WhatsApp shows a note instead of opening.
(() => {
  'use strict';
  const page = document.body.dataset.demo || '';
  const steps = [['chat', 'Sales page'], ['order', 'Order form'], ['upsell', 'One more offer'], ['thanks', 'Thank you']];
  const at = page === 'classic' ? 0 : steps.findIndex(s => page.startsWith(s[0]));
  const store = (k, v) => { try { if (v === undefined) return sessionStorage.getItem('vt-demo-' + k); sessionStorage.setItem('vt-demo-' + k, v); } catch (e) { return null; } };
  if (page === 'chat' || page === 'classic') store('from', page);

  // The bar on top: back to the demo's start, where you are, and a shortcut on the order form.
  const bar = document.createElement('div');
  bar.className = 'demo-bar';
  bar.innerHTML = '<a class="demo-home" href="./">‹ Demo</a><ol class="demo-steps" aria-label="Steps of this funnel"></ol>';
  const ol = bar.querySelector('ol');
  steps.forEach((s, i) => {
    const li = document.createElement('li');
    li.textContent = s[1];
    li.dataset.n = i + 1;
    if (i === at) { li.className = 'on'; li.setAttribute('aria-current', 'step'); }
    if (i < at) li.className = 'done';
    ol.appendChild(li);
  });
  const fill = document.createElement('button');
  if (page === 'order') {
    fill.type = 'button'; fill.className = 'demo-fill'; fill.textContent = 'Fill it in for me';
    bar.appendChild(fill);
  }
  // In the phone frame on the demo's first page, "Demo" leaves the frame.
  if (window.top !== window.self) bar.querySelector('.demo-home').target = '_top';
  document.body.prepend(bar);
  document.documentElement.classList.add('has-demo-bar');

  const note = text => {
    let n = document.querySelector('.demo-note');
    if (!n) { n = document.createElement('div'); n.className = 'demo-note'; n.setAttribute('role', 'status'); document.body.appendChild(n); }
    n.textContent = text; n.classList.add('show');
    clearTimeout(note.t); note.t = setTimeout(() => n.classList.remove('show'), 3800);
  };

  // Order form: sample details, then on to the extra offer.
  const sample = { name: 'Demo Buyer', phone: '+15550100001', email: 'buyer@example.com', line1: '1 Demo Street', postcode: '10001', city: 'New York', state: 'NY' };
  fill.addEventListener('click', () => {
    const f = document.querySelector('form[data-checkout]');
    if (!f) return;
    Object.entries(sample).forEach(([k, v]) => { const i = f.querySelector('[name="' + k + '"]'); if (i && !i.closest('[hidden]')) { i.value = v; i.dispatchEvent(new Event('input', { bubbles: true })); } });
    const cod = f.querySelector('input[name=method][value=cod]');
    if (cod) { cod.checked = true; cod.dispatchEvent(new Event('change', { bubbles: true })); }
    f.querySelector('[type=submit]').scrollIntoView({ block: 'center', behavior: 'smooth' });
  });

  document.addEventListener('submit', e => {
    const f = e.target;
    const action = f.getAttribute('action') || '';
    if (!action.includes('/_v/')) return;
    e.preventDefault();
    const b = e.submitter || f.querySelector('[type=submit]');
    if (b) b.classList.add('busy');
    let to = '';
    if (f.matches('[data-checkout]')) {
      store('bump', f.querySelector('input[name=bump]')?.checked ? '1' : '0');
      store('method', f.querySelector('input[name=method]:checked')?.value || 'cod');
      to = 'upsell.html';
    } else if (action.includes('/_v/offer/')) {
      const yes = f.querySelector('input[name=answer]')?.value === 'yes';
      to = 'thanks-' + (store('bump') === '0' ? '0' : '1') + (yes ? '1' : '0') + (store('method') === 'bank-transfer' ? '-bank' : '') + '.html';
    }
    if (to) setTimeout(() => { location.href = to; }, 650);
  }, true);

  // Links the demo can't follow: WhatsApp, email, and the shop's own footer pages.
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href]');
    if (!a) return;
    const h = a.getAttribute('href');
    if (/^https:\/\/wa\.me\//.test(h)) { e.preventDefault(); note('In a real shop, this opens WhatsApp with the buyer\'s question already typed in.'); }
    else if (h.startsWith('mailto:')) { e.preventDefault(); note('In a real shop, this opens an email with the question already typed in.'); }
    else if (h === '#') { e.preventDefault(); note('A demo shop: this page isn\'t part of the demo.'); }
  }, true);

  // A question to try, from the demo's first page: ?ask=… on the link, or a message from the page around the phone frame.
  if (page === 'chat') {
    const ask = text => {
      const form = document.querySelector('form.chat-in'), input = form && form.querySelector('input');
      if (!input || !text) return;
      // Once the chat is ready (its form shows) and its first messages are in.
      const go = () => {
        if (form.hidden) { setTimeout(go, 200); return; }
        input.value = String(text).slice(0, 300);
        form.requestSubmit();
      };
      go();
    };
    const q = new URLSearchParams(location.search).get('ask');
    if (q) setTimeout(() => ask(q), 1600);
    window.addEventListener('message', e => { if (e.origin === location.origin && e.data && typeof e.data.ask === 'string') ask(e.data.ask); });
  }

  // The thank-you page: where to go from here.
  if (page.startsWith('thanks')) {
    // Paid by card: the receipt says paid, with nothing left to do.
    if (store('method') === 'stripe') {
      const badge = document.querySelector('.receipt .badge');
      if (badge) { badge.className = 'badge ok'; badge.textContent = 'Paid'; }
      document.querySelector('.instructions')?.remove();
    }
    const end = document.createElement('section');
    end.className = 'demo-end';
    end.innerHTML = '<h2>That\'s the whole flow</h2><p>Sales page, order form with a live total and an add-on, a one-tap extra offer, and the receipt. '
      + 'Every page here was published by Venturi as it is.</p><div><a class="demo-btn" href="' + (store('from') === 'classic' ? 'chat.html' : 'classic.html') + '">Try the '
      + (store('from') === 'classic' ? 'chat' : 'classic') + ' sales page</a><a class="demo-btn line" href="../">Back to Venturi</a></div>';
    document.querySelector('main').appendChild(end);
  }
})();
