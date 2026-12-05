<?php
/** @var array $store @var string $tab @var array $stores @var array $pages @var bool $priced @var string $publicUrl */
use Venturi\Auth;
use Venturi\Countries;
use Venturi\Lang;
use Venturi\Media;
use Venturi\Money;

$s = $store['settings'];
$cur = $store['currency'];
$sym = Money::symbol($cur);
$ship = (array) ($s['shipping'] ?? []);
$tax = \Venturi\Tax::of($store);
$taxName = (string) ($s['tax']['name'] ?? '') !== '' ? $tax['name'] : ($store['country'] === 'MY' ? 'SST' : 'Tax');
$foot = (array) ($s['footer'] ?? []);
$major = fn($minor) => (int) $minor > 0 ? Money::major((int) $minor, $cur) : '';
?>
<?= render('studio/settings/_tabs', ['tab' => $tab, 'store' => $store]) ?>

<form method="post" action="<?= e(studio_url('settings')) ?>" class="sets" data-dirty><?= csrf_field() ?>
  <section class="set">
    <div class="set-t"><h2 class="h3">The store</h2><p>What buyers see on every page, receipt and email.</p></div>
    <div class="card card-body stack">
      <div class="set-brand">
        <div class="image-field logo-field" data-image-field>
          <input type="hidden" name="logo" value="<?= e($store['logo']) ?>">
          <div class="preview"<?= $store['logo'] ? '' : ' hidden' ?>><img src="<?= e($store['logo'] ? Media::url($store['logo'], 480) : '') ?>" alt="Logo"><button type="button" class="btn icon sm" data-clear aria-label="Remove the logo"><?= icon('x', 'sm') ?></button></div>
          <label class="drop"<?= $store['logo'] ? ' hidden' : '' ?>><input type="file" accept="image/*" aria-label="Logo"><?= icon('image') ?><span><b>Logo</b></span></label>
        </div>
        <div class="field grow"><label for="st-name">Store name</label><input class="input" id="st-name" name="name" value="<?= e($store['name']) ?>" maxlength="120" required>
          <span class="help">The logo shows at the top of emails and as the icon in the browser tab. A square works best.</span></div>
      </div>
      <div class="form-grid">
        <div class="field"><label for="st-email">Store email</label><input class="input" id="st-email" type="email" name="email" value="<?= e($store['email']) ?>" placeholder="hello@yourshop.com">
          <span class="help">When buyers reply to a receipt, it lands here.</span></div>
        <div class="field"><label for="st-phone">Phone <span class="muted">(optional)</span></label><input class="input" id="st-phone" name="phone" value="<?= e($store['phone']) ?>" maxlength="40"></div>
        <div class="field full"><label for="st-wa">WhatsApp number <span class="muted">(optional)</span></label><input class="input" id="st-wa" name="whatsapp" value="<?= e((string) ($s['whatsapp'] ?? '')) ?>" placeholder="+60 12 345 6789" inputmode="tel">
          <span class="help">For "Chat on WhatsApp" buttons on your pages. With the country code.</span></div>
      </div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Money and language</h2><p>The currency prices are in, and the language of the order form, messages and emails.</p></div>
    <div class="card card-body form-grid">
      <div class="field"><label for="st-cur">Currency</label>
        <select class="select" id="st-cur" name="currency"><?php foreach (Money::options() as $c => $l): ?><option value="<?= e($c) ?>"<?= $c === $cur ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <?php if ($priced): ?><span class="help">Products and orders are in <?= e($cur) ?>. For another currency with different decimals, add a store.</span><?php endif; ?></div>
      <div class="field"><label for="st-country">Country</label><select class="select" id="st-country" name="country"><?= Countries::options($store['country']) ?></select>
        <span class="help">The order form starts with this country, and phone numbers get its code.</span></div>
      <div class="field"><label for="st-lang">Language for buyers</label>
        <select class="select" id="st-lang" name="locale"><?php foreach (Lang::NAMES as $c => $l): ?><option value="<?= e($c) ?>"<?= $c === $store['locale'] ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <span class="help">Any word can be changed in <a class="linkish" href="<?= e(studio_url('settings/wording')) ?>">Wording</a>.</span></div>
      <div class="field"><label for="st-tz">Time zone</label>
        <select class="select" id="st-tz" name="timezone"><?php foreach (\DateTimeZone::listIdentifiers() as $z): ?><option<?= $z === $store['timezone'] ? ' selected' : '' ?>><?= e($z) ?></option><?php endforeach; ?></select>
        <span class="help">For countdowns, "today" and dates in Studio.</span></div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Web address</h2><p>Where buyers open this store's pages.</p></div>
    <div class="card card-body stack">
      <div class="copy"><code id="pub-url"><?= e($publicUrl) ?></code><button class="btn sm ghost icon" type="button" data-copy="#pub-url" data-copied="Address copied" aria-label="Copy the address"><?= icon('copy', 'sm') ?></button></div>
      <div class="form-grid">
        <div class="field"><label for="st-domain">Own domain <span class="muted">(optional)</span></label><input class="input mono" id="st-domain" name="domain" value="<?= e((string) $store['domain']) ?>" placeholder="shop.yourbrand.com" spellcheck="false">
          <span class="help">Point the domain's DNS at this server first, with HTTPS set up for it.</span></div>
        <div class="field"><label for="st-prefix">Folder on this site</label>
          <div class="affix"><span>/</span><input class="input mono" id="st-prefix" name="prefix" value="<?= e($store['prefix']) ?>" placeholder="(none: the top of the site)" spellcheck="false"></div>
          <span class="help">Used when there's no own domain. Each store needs its own folder, except one.</span></div>
        <div class="field full"><label for="st-home">Page at the address itself</label>
          <select class="select" id="st-home" name="home"><option value="">None (a short "nothing here" page)</option>
            <?php foreach ($pages as $p): ?><option value="<?= e($p['slug']) ?>"<?= ($s['home'] ?? '') === $p['slug'] ? ' selected' : '' ?>><?= e($p['flow'] . ' › ' . $p['name'] . ' (/' . $p['slug'] . ')') ?></option><?php endforeach; ?></select>
          <span class="help">What opens when someone types just the address, without a page name.</span></div>
      </div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Delivery</h2><p>Added to orders with physical products. Digital products never pay delivery.</p></div>
    <div class="card card-body form-grid">
      <div class="field"><label for="st-flat">Delivery fee</label><div class="affix"><span><?= e($sym) ?></span><input class="input num" id="st-flat" name="ship_flat" inputmode="decimal" value="<?= e($major($ship['flat'] ?? 0)) ?>" placeholder="0 (free)"></div></div>
      <div class="field"><label for="st-free">Free delivery from <span class="muted">(optional)</span></label><div class="affix"><span><?= e($sym) ?></span><input class="input num" id="st-free" name="ship_free" inputmode="decimal" value="<?= e($major($ship['free_over'] ?? 0)) ?>" placeholder="<?= e(Money::major(15000, $cur)) ?>"></div>
        <span class="help">Orders at or above this pay no delivery. It also nudges buyers to add more.</span></div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Tax</h2><p>Sales tax, SST, VAT or GST on orders. Each product uses this rate unless you give it its own (or none) on the product.</p></div>
    <div class="card card-body stack">
      <label class="row between toggle-row" for="st-tax"><span><b>Charge tax on orders</b><span class="help">Leave it off if you aren't registered for a sales tax.</span></span>
        <span class="switch"><input type="checkbox" id="st-tax" name="tax_on" value="1" data-show-when="tax_on"<?= $tax['on'] ? ' checked' : '' ?>><span class="track"></span></span></label>
      <div class="form-grid" data-when="tax_on">
        <div class="field"><label for="st-taxn">Name on receipts</label><input class="input" id="st-taxn" name="tax_name" value="<?= e($taxName) ?>" maxlength="30" placeholder="SST, VAT, GST"></div>
        <div class="field"><label for="st-taxr">Rate</label><div class="affix right"><input class="input num" id="st-taxr" name="tax_rate" inputmode="decimal" value="<?= $tax['rate'] ? e(rtrim(\Venturi\Tax::pct($tax['rate']), '%')) : '' ?>" placeholder="8"><span>%</span></div></div>
        <div class="field"><label for="st-taxi">Prices</label><select class="select" id="st-taxi" name="tax_included">
          <option value="1"<?= $tax['included'] ? ' selected' : '' ?>>Include tax: buyers pay the price shown</option>
          <option value="0"<?= !$tax['included'] ? ' selected' : '' ?>>Don't include it: tax is added at checkout</option></select>
          <span class="help">Receipts show the tax either way.</span></div>
        <div class="field"><label for="st-taxno">Your tax number <span class="muted">(optional)</span></label><input class="input" id="st-taxno" name="tax_number" value="<?= e($tax['number']) ?>" maxlength="40" placeholder="W10-1808-32000123">
          <span class="help">Shown on receipts and invoices.</span></div>
        <label class="row between toggle-row full" for="st-taxs"><span><b>Tax delivery too</b></span>
          <span class="switch"><input type="checkbox" id="st-taxs" name="tax_shipping" value="1"<?= $tax['shipping'] ? ' checked' : '' ?>><span class="track"></span></span></label>
      </div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Page footer</h2><p>A line and links at the bottom of every page. Ad platforms and payment services often ask for terms and a refund policy.</p></div>
    <div class="card card-body form-grid">
      <div class="field full"><label for="st-ft">Footer text <span class="muted">(optional)</span></label><input class="input" id="st-ft" name="footer_text" value="<?= e((string) ($foot['text'] ?? '')) ?>" maxlength="200" placeholder="Company name, registration number, address"></div>
      <?php foreach (['terms' => 'Terms', 'privacy' => 'Privacy policy', 'refunds' => 'Refund policy', 'contact' => 'Contact'] as $k => $l): ?>
        <div class="field"><label for="st-f-<?= $k ?>"><?= e($l) ?> link</label><input class="input" id="st-f-<?= $k ?>" name="footer_<?= $k ?>" value="<?= e((string) ($foot[$k] ?? '')) ?>" placeholder="https://… or /page-name"></div>
      <?php endforeach; ?>
      <p class="small muted full">Tip: make each one a page in a flow (for example a "Policies" flow), then link it here as /its-page-name.</p>
    </div>
  </section>

  <?php $subSet = \Venturi\Subscriptions::settings($store); ?>
  <section class="set">
    <div class="set-t"><h2 class="h3">Subscriptions and payment plans</h2><p>For products paid again and again. Saved cards are charged on the day; any other way to pay gets an email with a link.</p></div>
    <div class="card card-body stack">
      <div class="form-grid">
        <div class="field"><label for="st-sremind">Email the link to pay</label><div class="affix right"><input class="input num" id="st-sremind" name="sub_remind" inputmode="numeric" value="<?= (int) $subSet['remind'] ?>"><span>days before</span></div>
          <span class="help">For buyers who don't pay by saved card. 0: on the day only.</span></div>
        <div class="field"><label for="st-sgrace">A late payment ends it after</label><div class="affix right"><input class="input num" id="st-sgrace" name="sub_grace" inputmode="numeric" value="<?= (int) $subSet['grace'] ?>"><span>days</span></div>
          <span class="help">Until then they keep it, and get reminders (and card tries) on days 1, 3 and 5.</span></div>
      </div>
      <label class="row between toggle-row" for="st-scancel"><span><b>Buyers can cancel by themselves</b><span class="help">On their subscription page, for the end of what they paid for. Payment plans can't be cancelled by the buyer.</span></span>
        <span class="switch"><input type="checkbox" id="st-scancel" name="sub_cancel" value="1"<?= $subSet['buyer_cancel'] ? ' checked' : '' ?>><span class="track"></span></span></label>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">New-order emails</h2><p>An email to you for every order, with what to send and where.</p></div>
    <div class="card card-body stack">
      <label class="row between toggle-row" for="st-notify"><span><b>Email me each new order</b></span>
        <span class="switch"><input type="checkbox" id="st-notify" name="notify" value="1"<?= empty($s['notify_off']) ? ' checked' : '' ?>><span class="track"></span></span></label>
      <div class="field"><label for="st-nto">Send them to <span class="muted">(optional)</span></label><input class="input" id="st-nto" type="email" name="notify_to" value="<?= e((string) ($s['notify_to'] ?? '')) ?>" placeholder="<?= e($store['email'] ?: 'The store email') ?>">
        <span class="help">Leave empty to use the store email.</span></div>
    </div>
  </section>

  <div class="savebar"><span class="small muted" data-dirty-note hidden>Unsaved changes</span><button class="btn primary" type="submit"><?= icon('check') ?>Save</button></div>
</form>

<section class="set" id="stores">
  <div class="set-t"><h2 class="h3">Stores</h2><p>Each store has its own pages, products, currency, look and orders. Switch between them at the top of the menu.</p></div>
  <div class="card">
    <div class="rows">
      <?php foreach ($stores as $x): $pub = $x['domain'] ?: '/' . $x['prefix']; ?>
        <div class="r"><span class="avatar sq"><?= e(mb_strtoupper(mb_substr($x['name'], 0, 1))) ?></span>
          <span class="grow"><b><?= e($x['name']) ?></b><?php if ($pub === '/'): ?><span class="small muted">At the top of this site</span><?php else: ?><span class="small muted mono"><?= e($pub) ?></span><?php endif; ?></span>
          <span class="tag"><?= e($x['currency']) ?></span>
          <?php if ((int) $x['id'] === (int) $store['id']): ?><span class="pill ok">Open now</span>
          <?php else: ?><form method="post" action="<?= e(studio_url('store/switch')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $x['id'] ?>"><button class="btn sm" type="submit">Open</button></form><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (Auth::can('owner')): ?>
    <form class="card-foot add-store" method="post" action="<?= e(studio_url('settings/stores')) ?>"><?= csrf_field() ?>
      <input class="input" name="name" placeholder="New store's name" aria-label="New store's name" maxlength="120" required>
      <select class="select" name="currency" aria-label="Its currency"><?php foreach (Money::options() as $c => $l): ?><option value="<?= e($c) ?>"<?= $c === $cur ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
      <button class="btn" type="submit"><?= icon('plus') ?>Add a store</button>
    </form>
    <?php endif; ?>
  </div>
</section>

<?php if (Auth::can('owner') && count($stores) > 1): ?>
<section class="set" id="danger">
  <div class="set-t"><h2 class="h3">Delete this store</h2><p>Its pages go offline right away. Orders and contacts stay in the database.</p></div>
  <form class="card card-body stack danger-zone" method="post" action="<?= e(studio_url('settings/stores/' . $store['id'] . '/delete')) ?>"><?= csrf_field() ?>
    <div class="field"><label for="del-name">Type <b><?= e($store['name']) ?></b> to confirm</label><input class="input" id="del-name" name="confirm" autocomplete="off" required></div>
    <div><button class="btn danger" type="submit"><?= icon('trash') ?>Delete <?= e($store['name']) ?></button></div>
  </form>
</section>
<?php endif; ?>
