<?php
/**
 * The look of Venturi's small buyer pages (finish an order, confirm an order): the store's own
 * colours, font and corners from its theme, an order summary, a form. No script.
 * @var array $store
 */
use Venturi\Theme;

$t = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
?>
<style>
  :root { <?= Theme::vars(['font' => 'system'] + $t) ?> }
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100dvh; padding: clamp(20px, 5vw, 48px) 18px 40px; background: var(--bg); color: var(--text);
    font: 17px/1.55 var(--font); -webkit-font-smoothing: antialiased; }
  main { width: 100%; max-width: 480px; margin: 0 auto; }
  .store { font-size: 13px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); margin: 0 0 8px; }
  .logo { display: block; max-height: 44px; max-width: 180px; margin: 0 0 18px; }
  h1 { font-size: clamp(26px, 6.4vw, 32px); line-height: 1.15; letter-spacing: -.02em; margin: 0 0 10px; }
  .lead { margin: 0 0 22px; color: var(--muted); }
  .box { border: 1px solid var(--line); border-radius: var(--radius); padding: 6px 16px; margin: 0 0 18px; background: var(--bg); }
  .r { display: flex; justify-content: space-between; gap: 14px; padding: 9px 0; font-size: 15px; }
  .r + .r { border-top: 1px solid var(--line); }
  .r span:last-child { white-space: nowrap; font-variant-numeric: tabular-nums; }
  .r.tot { font-weight: 800; font-size: 17px; }
  .r.head { font-weight: 700; }
  .muted { color: var(--muted); }
  .tag { display: inline-block; margin-left: 6px; padding: 0 7px; border: 1px dashed var(--line); border-radius: 6px; font-size: 13px; letter-spacing: .03em; }
  .addr { margin: 0 0 18px; font-size: 15px; color: var(--muted); white-space: pre-line; }
  .addr b { display: block; color: var(--text); }
  fieldset { border: 0; margin: 0 0 18px; padding: 0; }
  legend { font-weight: 700; margin-bottom: 10px; padding: 0; }
  .paym { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1.5px solid var(--line); border-radius: var(--radius); cursor: pointer; }
  .paym + .paym { margin-top: 8px; }
  .paym:has(input:checked) { border-color: var(--accent); box-shadow: 0 0 0 1px var(--accent); }
  .paym:has(input:focus-visible) { outline: 3px solid var(--accent-text); outline-offset: 2px; }
  .paym input { position: absolute; opacity: 0; pointer-events: none; }
  .paym .ic { display: grid; place-items: center; width: 34px; height: 34px; flex: none; }
  .paym .ic svg { width: 30px; height: 30px; }
  .paym .nm { flex: 1; min-width: 0; display: grid; }
  .paym small { color: var(--muted); font-size: 13px; }
  .paym .dot { width: 20px; height: 20px; border-radius: 50%; border: 2px solid var(--line); flex: none; }
  .paym:has(input:checked) .dot { border: 6px solid var(--accent); }
  .btn { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 16px 20px; border: 0; border-radius: var(--radius);
    background: var(--accent); color: var(--accent-ink); font: 750 17px/1.2 var(--font); cursor: pointer; text-decoration: none; }
  .btn:focus-visible { outline: 3px solid var(--accent-text); outline-offset: 3px; }
  .btn.plain { background: transparent; color: var(--text); border: 1.5px solid var(--line); font-weight: 650; margin-top: 10px; }
  .alert { margin: 0 0 18px; padding: 12px 14px; border-radius: var(--radius); border: 1.5px solid #c2410c; color: var(--text); font-size: 15px; }
  .done { margin: 0 0 18px; padding: 14px 16px; border-radius: var(--radius); border: 1.5px solid var(--accent); font-weight: 650; }
  .secure { display: flex; align-items: center; justify-content: center; gap: 6px; margin: 12px 0 0; font-size: 13px; color: var(--muted); }
  .secure svg { width: 15px; height: 15px; }
  h2 { font-size: 19px; letter-spacing: -.01em; margin: 26px 0 10px; }
  .field { display: grid; gap: 6px; margin: 0 0 14px; font-weight: 650; font-size: 15px; }
  .field input { font: 17px/1.3 var(--font); padding: 13px 14px; border: 1.5px solid var(--line); border-radius: var(--radius); background: var(--bg); color: var(--text); }
  .field input:focus-visible { outline: 3px solid var(--accent-text); outline-offset: 1px; }
  .r small { display: block; color: var(--muted); font-size: 13px; font-weight: 400; }
  .r.head small { display: inline; margin-left: 6px; }
  .r.link { color: inherit; text-decoration: none; align-items: center; }
  .r.link:hover b, .r.link:focus-visible b { text-decoration: underline; }
  .pill { align-self: center; padding: 2px 10px; border-radius: 99px; font-size: 13px; font-weight: 700; border: 1.5px solid var(--line); }
  .pill.active, .pill.completed { border-color: var(--accent); }
  .pill.past_due { border-color: #c2410c; }
  .cancel { margin: 14px 0 0; }
  .cancel summary { cursor: pointer; color: var(--muted); font-size: 15px; text-align: center; padding: 8px; }
  .cancel p { font-size: 15px; color: var(--muted); }
  .small { font-size: 14px; margin: -6px 0 16px; }
  .foot { margin: 26px 0 0; text-align: center; font-size: 15px; }
  .foot a { color: var(--accent-text); }
  a.btn + form, a.btn + details { margin-top: 10px; }
</style>
