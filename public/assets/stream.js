// The venturi stream: lines of flow that narrow into a throat and widen again. Particles ride the
// lines and speed up in the throat, turning from cool blue to hot coral. Draws on any
// <canvas data-stream>. Still (one frame) when the visitor prefers less motion.
(() => {
  'use strict';
  const lerp = (a, b, t) => a + (b - a) * t;
  const mix = (c1, c2, t) => c1.map((v, i) => Math.round(lerp(v, c2[i], t)));
  const BLUE = [61, 123, 255], CORAL = [255, 90, 54], PALE = [255, 190, 170];

  function start(canvas) {
    const ctx = canvas.getContext('2d');
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const throatAt = parseFloat(canvas.dataset.throat || '0.62');
    const squeeze = parseFloat(canvas.dataset.squeeze || '0.78');
    let W = 0, H = 0, dpr = 1, lines = [], parts = [], raf = 0;

    // half-width of the channel at x (0..1): 1 far away, (1 - squeeze) in the throat
    const width = x => 1 - squeeze * Math.exp(-Math.pow((x - throatAt) / 0.16, 2));
    const yAt = (lane, x) => H / 2 + lane * (H * 0.42) * width(x);

    function resize() {
      const r = canvas.getBoundingClientRect();
      dpr = Math.min(2, window.devicePixelRatio || 1);
      W = Math.max(1, r.width); H = Math.max(1, r.height);
      canvas.width = Math.round(W * dpr); canvas.height = Math.round(H * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      const n = Math.max(9, Math.min(21, Math.round(H / 26)));
      lines = Array.from({ length: n }, (_, i) => (i / (n - 1)) * 2 - 1);
      const count = Math.round(Math.min(220, W * H / 2600));
      parts = Array.from({ length: count }, () => ({ lane: lines[Math.floor(Math.random() * lines.length)] + (Math.random() - .5) * .04, x: Math.random(), s: .6 + Math.random() * .8 }));
      if (still) frame(0);
    }

    function frame(t) {
      ctx.clearRect(0, 0, W, H);
      // the walls
      ctx.lineWidth = 1.4;
      ctx.strokeStyle = 'rgba(242,241,237,.28)';
      [-1.12, 1.12].forEach(lane => {
        ctx.beginPath();
        for (let x = 0; x <= 1.0001; x += 0.01) ctx.lineTo(x * W, yAt(lane, x));
        ctx.stroke();
      });
      // the streamlines
      lines.forEach(lane => {
        const g = ctx.createLinearGradient(0, 0, W, 0);
        g.addColorStop(0, 'rgba(61,123,255,.18)');
        g.addColorStop(Math.max(0, throatAt - .12), 'rgba(61,123,255,.28)');
        g.addColorStop(throatAt, 'rgba(255,90,54,.55)');
        g.addColorStop(Math.min(1, throatAt + .2), 'rgba(255,150,120,.22)');
        g.addColorStop(1, 'rgba(255,190,170,.12)');
        ctx.strokeStyle = g;
        ctx.lineWidth = lane === 0 ? 1.4 : 1;
        ctx.beginPath();
        for (let x = 0; x <= 1.0001; x += 0.01) ctx.lineTo(x * W, yAt(lane, x));
        ctx.stroke();
      });
      // the particles: speed is 1 / width, so they rush through the throat
      parts.forEach(p => {
        const w = width(p.x);
        if (!still) p.x += (0.0009 * p.s) / w;
        if (p.x > 1.02) { p.x = -0.02; p.lane = lines[Math.floor(Math.random() * lines.length)] + (Math.random() - .5) * .04; }
        const speed = Math.min(1, (1 / w - 1) / (1 / (1 - squeeze) - 1));
        const c = p.x < throatAt ? mix(BLUE, CORAL, speed) : mix(PALE, CORAL, speed);
        const x = p.x * W, y = yAt(p.lane, p.x);
        const len = 2 + speed * 16;
        const grad = ctx.createLinearGradient(x - len, y, x, y);
        grad.addColorStop(0, `rgba(${c[0]},${c[1]},${c[2]},0)`);
        grad.addColorStop(1, `rgba(${c[0]},${c[1]},${c[2]},${.55 + speed * .45})`);
        ctx.strokeStyle = grad;
        ctx.lineWidth = 1.6 + speed * .8;
        ctx.lineCap = 'round';
        ctx.beginPath();
        ctx.moveTo(x - len, yAt(p.lane, Math.max(0, p.x - len / W)));
        ctx.lineTo(x, y);
        ctx.stroke();
      });
      if (!still) raf = requestAnimationFrame(frame);
    }

    resize();
    new ResizeObserver(resize).observe(canvas);
    if (!still) raf = requestAnimationFrame(frame);
    document.addEventListener('visibilitychange', () => {
      if (still) return;
      cancelAnimationFrame(raf);
      if (!document.hidden) raf = requestAnimationFrame(frame);
    });
  }

  document.querySelectorAll('canvas[data-stream]').forEach(start);
})();
