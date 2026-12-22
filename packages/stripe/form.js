// Stripe's Payment Element on the order form: card fields, wallets and the other ways to pay, in
// Stripe's own frames (this page and its scripts never see a card number). It's drawn without a
// payment; pressing the order button makes the order and a PaymentIntent on the server, and the
// buyer's browser finishes it with that payment's own secret.
// docs.stripe.com/payments/accept-a-payment-deferred, docs.stripe.com/elements/appearance-api
(() => {
  'use strict';
  let lib;
  const stripeJs = () => lib || (lib = new Promise((ok, no) => {
    if (window.Stripe) return ok(window.Stripe); // the store's own code already loads it
    const s = document.createElement('script');
    s.src = 'https://js.stripe.com/endive/stripe.js'; // Stripe's rule: always from js.stripe.com
    s.onload = () => window.Stripe ? ok(window.Stripe) : no(new Error('Stripe.js did not start'));
    s.onerror = () => no(new Error('Stripe.js could not load'));
    document.head.append(s);
  }));

  // The shop's own look, read from the order form's fields, so it follows the store's theme and its own CSS.
  const look = form => {
    const css = (el, p) => getComputedStyle(el)[p];
    const px = v => parseFloat(v) || 0;
    // Stripe wants plain colours: "rgba(17, 18, 22, .12)" is mixed with what's behind it.
    const parts = c => {
      const m = String(c).match(/[\d.]+/g) || [], k = /^color\(/.test(c) ? 255 : 1; // color(srgb 1 0.4 0.2 / 0.5): from color-mix()
      return m.length >= 3 ? [m[0] * k, m[1] * k, m[2] * k, m[3] === undefined ? 1 : +m[3]] : [0, 0, 0, 0];
    };
    const over = (c, back) => { const [r, g, b, a] = parts(c); return [r, g, b].map((v, i) => Math.round(v * a + back[i] * (1 - a))); };
    const hex = c => '#' + c.map(v => Math.max(0, Math.min(255, v)).toString(16).padStart(2, '0')).join('');
    // The colour behind an element: the nearest solid one, with the see-through ones above it laid over.
    const behind = el => {
      const c = el ? css(el, 'backgroundColor') : 'rgb(255, 255, 255)', a = parts(c)[3];
      return a === 1 ? over(c, [0, 0, 0]) : over(c, behind(el.parentElement));
    };
    // Read from a copy of the first field, gone again before anything is drawn: the real one may have the cursor in it, or be marked as wrong.
    const real = form.querySelector('.f input').closest('.f'), copy = real.cloneNode(true), probe = document.createElement('i');
    const field = copy.querySelector('input'), label = copy.querySelector('span');
    field.removeAttribute('name');
    copy.classList.remove('bad');
    copy.style.cssText = 'position:absolute;visibility:hidden;width:' + real.offsetWidth + 'px';
    real.after(copy);
    form.append(probe);
    const card = behind(form), box = behind(field), line = hex(over(css(field, 'borderTopColor'), box));
    const theme = (name, back) => { probe.style.color = 'var(' + name + ')'; return hex(over(css(probe, 'color'), back)); };
    // Coloured words get the shop's accent for text (it reads 4.5:1), borders the one for marks.
    const words = theme('--accent-text', box), mark = theme('--accent-mark', box), glow = theme('--accent-soft', card), muted = theme('--muted', box), bad = theme('--bad', card);
    const size = px(css(field, 'fontSize')), edge = px(css(field, 'borderTopWidth'));
    const border = edge + 'px solid ' + line, flat = { border, boxShadow: 'none' };
    const as = {
      theme: 'stripe',
      labels: 'above',
      variables: {
        colorPrimary: words, colorBackground: hex(box), colorText: hex(over(css(field, 'color'), box)), colorTextSecondary: muted, colorTextPlaceholder: muted,
        colorDanger: bad, iconColor: muted, fontFamily: css(field, 'fontFamily'), fontSizeBase: size + 'px', borderRadius: css(field, 'borderTopLeftRadius'),
        gridRowSpacing: '14px', gridColumnSpacing: '12px',
      },
      rules: {
        '.Input': { ...flat, fontSize: size + 'px', padding: Math.max(8, ((field.offsetHeight || 52) - 2 * edge - size * 1.2) / 2).toFixed(1) + 'px ' + css(field, 'paddingLeft') },
        '.Input:focus': { borderColor: mark, boxShadow: '0 0 0 4px ' + glow, outline: '0' },
        '.Input--invalid': { borderColor: bad, boxShadow: 'none' },
        '.Label': { fontSize: css(label, 'fontSize'), fontWeight: '600', color: hex(over(css(label, 'color'), card)), marginBottom: '6px' },
        '.Error': { fontSize: '14px', color: bad },
        '.Tab': flat,
        '.Tab--selected': { borderColor: mark, boxShadow: '0 0 0 1px ' + mark },
        '.AccordionItem': flat,
        '.Block': flat,
      },
    };
    copy.remove();
    probe.remove();
    return as;
  };

  // The shop's font in Stripe's frames too: its own, or one from Google Fonts that the store's own code loads.
  const fonts = f => [
    ...(f ? [{ family: f.name, src: 'url(' + f.src + ')', weight: f.weight, display: 'swap' }] : []),
    ...[...document.querySelectorAll('link[rel=stylesheet][href^="https://fonts.googleapis.com/"]')].map(l => ({ cssSrc: l.href })),
  ];

  Venturi.payForm('stripe', async (box, d, order) => {
    const Stripe = await stripeJs();
    const stripe = Stripe(d.key, { locale: d.locale, developerTools: { assistant: { enabled: false } } });
    // Everything here must say the same as the PaymentIntent the server makes (gateway.php, startForm).
    const terms = () => ({
      amount: Math.round(order.total * d.scale),
      ...(d.card ? { paymentMethodOptions: { card: { setup_future_usage: order.keep ? 'off_session' : 'none' } } } : {}),
    });
    let shown = JSON.stringify(terms()); // what Stripe's form was last told
    const elements = stripe.elements({
      mode: 'payment', currency: d.currency, ...terms(), appearance: look(order.form), fonts: fonts(d.font), loader: 'never', // the grey boxes are already there
      ...(d.off.length ? { excludedPaymentMethodTypes: d.off } : {}),
    });
    // What the order form asks for itself isn't asked twice; the rest shows only when a way to pay needs it.
    const asked = name => { const i = order.form.elements[name]; return !!i && i.required; };
    // Card banks in some countries want a ZIP code: filled in from the address above until the buyer types their own.
    const home = () => {
      const a = order.buyer.address || {};
      return { billingDetails: { address: { country: a.country || d.country, ...(a.postcode ? { postal_code: a.postcode } : {}) } } };
    };
    let from = JSON.stringify(home());
    const element = elements.create('payment', {
      layout: d.layout === 'list' ? { type: 'accordion', defaultCollapsed: false, radios: 'always', spacedAccordionItems: true } : 'tabs',
      business: { name: d.name },
      wallets: d.wallets,
      defaultValues: home(),
      fields: { billingDetails: { name: 'never', email: asked('email') ? 'never' : 'auto', phone: asked('phone') ? 'never' : 'auto' } },
    });
    // Drawn out of sight over the grey boxes, then swapped in when it's ready to type in.
    const place = document.createElement('div');
    place.className = 'coming';
    box.append(place);
    try {
      await new Promise((ok, no) => {
        element.on('ready', ok);
        element.on('loaderror', e => no(new Error('Stripe: ' + ((e.error || {}).message || 'its form did not load'))));
        element.mount(place);
      });
    } catch (e) { place.remove(); throw e; }
    // Stripe says "ready" a moment before its fields have found their size: swapped in once they have.
    for (let h = 0, n = 0; n < 8; n++) {
      await new Promise(r => setTimeout(r, 120));
      if (place.offsetHeight === h) break;
      h = place.offsetHeight;
    }
    box.querySelector('.ph').remove();
    place.className = '';
    box.classList.add('on');

    return {
      // Something on the order form changed (also while Stripe's form was on its way).
      change() {
        const now = JSON.stringify(terms()), at = JSON.stringify(home());
        if (now !== shown) { shown = now; elements.update(terms()); } // the total, or whether the card is kept
        if (at !== from) { from = at; element.update({ defaultValues: home() }); }
      },
      // Fields filled in and right? Stripe says what isn't under each one. A wallet opens its sheet here.
      async check() {
        const { error } = await elements.submit();
        return error ? (error.type === 'validation_error' ? '' : error.message || '') : null;
      },
      async pay(browser) {
        const b = order.buyer;
        const details = { name: b.name, ...(b.email ? { email: b.email } : {}), ...(b.phone ? { phone: b.phone } : {}) };
        const { error } = await stripe.confirmPayment({
          elements, clientSecret: browser.secret,
          confirmParams: { return_url: browser.return_url, payment_method_data: { billing_details: details } },
        });
        if (!error) return true; // on the way to return_url
        // Paid already: the button pressed again after the line dropped, or back from the next page.
        const pi = error.payment_intent;
        if (pi && (pi.status === 'succeeded' || pi.status === 'processing')) { location.assign(browser.return_url); return true; }
        // Tried and refused (declined, or the bank's check failed): Stripe says why, and another card can pay the same order.
        // Never got that far: something is wrong with how the payment was set up, and Stripe's own page can still take it.
        if (error.type === 'invalid_request_error' && !(pi && pi.last_payment_error)) throw new Error('Stripe: ' + error.message);
        return error.message || '';
      },
    };
  });
})();
