<?php
/** @var array $store @var string $tab @var array $code */
?>
<?= render('studio/settings/_tabs', ['tab' => $tab, 'store' => $store]) ?>

<form method="post" action="<?= e(studio_url('settings/code')) ?>" class="sets" data-dirty><?= csrf_field() ?>
  <section class="set">
    <div class="set-t"><h2 class="h3">Your own CSS</h2>
      <p>Change anything about how this store's pages look: colours, spacing, fonts, one block or all of them.</p>
      <details class="hints small"><summary>What to aim at</summary>
        <ul class="muted">
          <li><code>.b</code> every block, <code>.b-hero</code>, <code>.b-offer</code>, <code>.b-checkout</code>… one kind</li>
          <li><code>.tone-dark</code>, <code>.tone-accent</code> blocks with that background</li>
          <li><code>.k-checkout</code>, <code>.k-upsell</code>… on the page's body, by step kind</li>
          <li>Any block can have its own class: in the editor, open the block's "Advanced" part</li>
          <li>Colours: <code>:root { --accent: #0a7cff; }</code> recolours buttons, ticks and links too. Also <code>--text</code>, <code>--muted</code>, <code>--bg</code>, <code>--soft</code>, <code>--line</code></li>
          <li>Buttons on their own: <code>--btn-bg</code>, <code>--btn-ink</code>. Shape and type: <code>--radius</code>, <code>--font</code></li>
        </ul></details></div>
    <div class="card card-body">
      <textarea class="textarea code-area" name="css" rows="12" spellcheck="false" placeholder=".b-hero h1 { letter-spacing: -0.02em; }&#10;.b-offer .price { font-size: 3rem; }"><?= e($code['css']) ?></textarea>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Code in the &lt;head&gt;</h2>
      <p>Analytics, chat widgets, verification tags, fonts: pasted as it is into the head of every page of this store.</p></div>
    <div class="card card-body">
      <textarea class="textarea code-area" name="head" rows="9" spellcheck="false" placeholder="&lt;meta name=&quot;facebook-domain-verification&quot; content=&quot;…&quot;&gt;"><?= e($code['head']) ?></textarea>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Code before &lt;/body&gt;</h2>
      <p>Scripts that should load after the page shows, so they don't slow it down.</p></div>
    <div class="card card-body">
      <textarea class="textarea code-area" name="end" rows="9" spellcheck="false" placeholder="&lt;script&gt;…&lt;/script&gt;"><?= e($code['end']) ?></textarea>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Outside addresses</h2>
      <p>Pages only load code and data from places they are told about. Venturi finds the addresses in your code by itself; add any it loads on its own.</p></div>
    <div class="card card-body stack">
      <div class="field"><label for="cd-origins">More addresses <span class="muted">(one per line)</span></label>
        <textarea class="textarea mono" id="cd-origins" name="origins" rows="4" spellcheck="false" placeholder="https://www.googletagmanager.com&#10;https://*.google-analytics.com"><?= e(implode("\n", $code['origins'])) ?></textarea>
        <span class="help">Just the start of the address: https://example.com. A star covers every subdomain.</span></div>
      <label class="row between toggle-row" for="cd-open"><span><b>Allow any https address</b><span class="help">For tag managers that load code from many places. Less protection against injected scripts.</span></span>
        <span class="switch"><input type="checkbox" id="cd-open" name="open" value="1"<?= $code['open'] ? ' checked' : '' ?>><span class="track"></span></span></label>
    </div>
  </section>

  <div class="notice"><?= icon('info') ?><div>
    <b>Runs on the live pages only,</b> not in the editor's preview, so a broken script can't lock you out of editing. Code for one page goes in the editor: <i>Page &amp; look</i> tab › <i>Custom code</i>.
    For Meta and TikTok ads, the <a class="linkish" href="<?= e(studio_url('modules')) ?>">modules</a> also send events from the server, which ad blockers can't stop.</div></div>

  <div class="savebar"><span class="small muted" data-dirty-note hidden>Unsaved changes</span><button class="btn primary" type="submit"><?= icon('check') ?>Save</button></div>
</form>
