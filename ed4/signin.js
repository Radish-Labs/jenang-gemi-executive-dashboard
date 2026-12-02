// Sign-in background: two ribbons of fine silk threads, laid out like Strata's sign-in shapes.
// One ribbon flows out of the bottom-left corner, the other out of the top-right; the middle stays
// clear for the form. Each ribbon slowly folds and unfolds (its threads spread apart and gather
// again along its length) and drifts like cloth in still air; a few small points of light glide
// along the threads. Everything moves together and slowly, nothing reacts to the pointer.
// About 30 frames a second, stops while the page is hidden, one still frame for reduced motion.

const canvas = document.querySelector('[data-ed-signin-field]');
if (canvas && canvas.getContext) {
  const ctx = canvas.getContext('2d');
  const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  // A ribbon's centre line, in fractions of the window: from off the left edge, round the
  // bottom-left corner, out past the bottom edge. The second ribbon is the same path turned 180°.
  const PATH = [[-0.10, 0.34], [0.10, 0.84], [0.32, 1.04], [0.76, 1.12]];
  const SAMPLES = 96;
  let W = 0;
  let H = 0;
  let threads = 36;
  let raf = 0;
  let last = 0;
  let t = 18; // seconds into the motion: the first frame already shows the ribbons partly folded
  const beads = [];

  const bezier = (a, b, c, d, s) => {
    const u = 1 - s;
    return u * u * u * a + 3 * u * u * s * b + 3 * u * s * s * c + s * s * s * d;
  };
  const smooth = (edge0, edge1, x) => {
    const k = Math.min(1, Math.max(0, (x - edge0) / (edge1 - edge0)));
    return k * k * (3 - 2 * k);
  };

  // Centre line points and normals of one ribbon for this moment.
  const spine = (flip) => {
    const out = [];
    for (let i = 0; i <= SAMPLES; i += 1) {
      const s = i / SAMPLES;
      let x = bezier(PATH[0][0], PATH[1][0], PATH[2][0], PATH[3][0], s);
      let y = bezier(PATH[0][1], PATH[1][1], PATH[2][1], PATH[3][1], s);
      if (flip) { x = 1 - x; y = 1 - y; }
      out.push([x * W, y * H]);
    }
    return out.map((p, i) => {
      const a = out[Math.max(0, i - 1)];
      const b = out[Math.min(SAMPLES, i + 1)];
      const dx = b[0] - a[0];
      const dy = b[1] - a[1];
      const len = Math.hypot(dx, dy) || 1;
      return { x: p[0], y: p[1], nx: -dy / len, ny: dx / len, s: i / SAMPLES };
    });
  };

  // Where thread u (−0.5 … 0.5 across the ribbon) sits at point s along it: the ribbon is narrow
  // in some places and wide in others, and those places travel slowly, so it folds like silk.
  const offset = (s, u, k) => {
    const m = Math.min(W, H);
    const spread = m * (0.035 + 0.17 * (0.5 + 0.5 * Math.sin(Math.PI * 2 * s * 0.85 + t * 0.32 + k * 1.9)));
    const sway = m * (0.03 * Math.sin(Math.PI * 2 * s * 1.25 - t * 0.27 + u * 1.1 + k)
      + 0.016 * Math.sin(Math.PI * 2 * s * 2.4 + t * 0.19 + k * 2.3));
    return u * spread + sway;
  };

  const paint = () => {
    ctx.clearRect(0, 0, W, H);
    ctx.lineWidth = 0.8;
    ctx.lineCap = 'round';
    for (let k = 0; k < 2; k += 1) {
      const line = spine(k === 1);
      for (let i = 0; i < threads; i += 1) {
        const u = i / (threads - 1) - 0.5;
        const weight = 0.25 + 0.75 * (1 - (2 * u) * (2 * u)); // the middle threads read strongest
        ctx.beginPath();
        for (let j = 0; j <= SAMPLES; j += 1) {
          const p = line[j];
          const o = offset(p.s, u, k);
          const x = p.x + p.nx * o;
          const y = p.y + p.ny * o;
          if (j === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
        }
        // the ends fade, so threads never stop abruptly at the window edge
        const gradient = ctx.createLinearGradient(line[0].x, line[0].y, line[SAMPLES].x, line[SAMPLES].y);
        const alpha = (0.13 * weight).toFixed(3);
        gradient.addColorStop(0, 'rgba(237,237,237,0)');
        gradient.addColorStop(0.18, `rgba(237,237,237,${alpha})`);
        gradient.addColorStop(0.72, `rgba(237,237,237,${alpha})`);
        gradient.addColorStop(1, 'rgba(237,237,237,0)');
        ctx.strokeStyle = gradient;
        ctx.stroke();
      }
      for (const bead of beads) {
        if (bead.k !== k) continue;
        const s = bead.s;
        const p = line[Math.min(SAMPLES, Math.round(s * SAMPLES))];
        const o = offset(p.s, bead.u, k);
        const fade = smooth(0.05, 0.22, s) * (1 - smooth(0.7, 0.92, s));
        ctx.fillStyle = `rgba(237,237,237,${(0.6 * fade).toFixed(3)})`;
        ctx.beginPath();
        ctx.arc(p.x + p.nx * o, p.y + p.ny * o, 1.3, 0, Math.PI * 2);
        ctx.fill();
      }
    }
  };

  const size = () => {
    const r = canvas.getBoundingClientRect();
    if (!r.width || !r.height) return;
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    W = r.width;
    H = r.height;
    threads = Math.round(Math.min(44, Math.max(24, Math.min(W, H) / 22)));
    canvas.width = Math.max(1, Math.round(W * dpr));
    canvas.height = Math.max(1, Math.round(H * dpr));
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    paint();
  };

  let seed = 11;
  const rnd = () => { seed = (seed * 16807) % 2147483647; return (seed - 1) / 2147483646; };
  for (let i = 0; i < 10; i += 1) beads.push({ k: i % 2, u: rnd() - 0.5, s: rnd(), speed: 0.018 + rnd() * 0.02 });

  size();
  window.addEventListener('resize', size);
  if (!reduce && W) {
    const frame = (now) => {
      raf = 0;
      if (!canvas.isConnected || document.hidden) return;
      raf = window.requestAnimationFrame(frame);
      if (last && now - last < 30) return; // about 30 frames a second is plenty for slow motion
      const dt = last ? Math.min(0.1, (now - last) / 1000) : 1 / 30;
      last = now;
      t += dt;
      for (const bead of beads) bead.s = (bead.s + bead.speed * dt) % 1;
      paint();
    };
    raf = window.requestAnimationFrame(frame);
    document.addEventListener('visibilitychange', () => {
      last = 0;
      if (!document.hidden && !raf) raf = window.requestAnimationFrame(frame);
    });
  }
}

// Show or hide the security code without moving the caret.
const eye = document.querySelector('[data-ed-signin-eye]');
const code = document.getElementById('admin_code');
if (eye && code) {
  const open = 'M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z';
  const shut = 'M4 4l16 16M9.9 5.7A9.8 9.8 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16 16 0 0 1-3 3.8M6.3 7.3C3.8 9 2.5 12 2.5 12s3.5 6.5 9.5 6.5a9.5 9.5 0 0 0 4.4-1.1M10 10a2.5 2.5 0 0 0 3.6 3.5';
  eye.addEventListener('click', () => {
    const show = code.type === 'password';
    code.type = show ? 'text' : 'password';
    eye.setAttribute('aria-pressed', String(show));
    eye.setAttribute('aria-label', show ? 'Hide code' : 'Show code');
    eye.querySelector('path')?.setAttribute('d', show ? shut : open);
    code.focus();
  });
}

