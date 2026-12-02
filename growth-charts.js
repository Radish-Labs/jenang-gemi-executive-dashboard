/* Executive Dashboard 4.0 charts for the Growth and Partner pages (affiliates, partner program, partner sales).
   One look everywhere: Geist / Geist Mono, 10.5px ticks in --ed-ink3, grid in --ed-grid, a single metric in
   --ed-ink and categories in the one palette --ed-p1..p6 (then --ed-p0 for Others).
   A chart is drawn once per data, size or theme change. Hover moves a DOM guide line and the shared
   .admin-chart-tooltip with transforms only, so pointer moves never redraw the canvas. */
(() => {
  if (window.GrowthCharts) return;

  const token = (name, fallback = '') => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
  const palette = () => ['--ed-p1', '--ed-p2', '--ed-p3', '--ed-p4', '--ed-p5', '--ed-p6'].map((name) => token(name));
  const MONO = '"Geist Mono", ui-monospace, monospace';
  const SANS = 'Geist, system-ui, sans-serif';
  // Tick text follows the root size, which grows up to 112.5% on wide windows.
  const tickFont = () => `${+(10.5 * Math.min(1.125, Math.max(1, (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16) / 16))).toFixed(2)}px ${MONO}`;

  // The boards' axis: 4% headroom, then a round step (1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8 or 10 × 10^n) times the tick count,
  // so every gridline lands on a round number.
  const niceMax = (value, ticks = 4) => {
    if (!(value > 0)) return ticks;
    const raw = (value * 1.04) / ticks;
    const exponent = 10 ** Math.floor(Math.log10(raw));
    const fraction = raw / exponent;
    const step = ([1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].find((x) => x >= fraction - 1e-9) || 10) * exponent;
    // Below 10 a step is a whole number, so counts read 0, 2, 4 and never 0.3, 0.6.
    return (step < 10 ? Math.ceil(step) : step) * ticks;
  };
  const compact = (value) => {
    const abs = Math.abs(value);
    if (abs >= 1e9) return `${+(value / 1e9).toFixed(1)}B`;
    if (abs >= 1e6) return `${+(value / 1e6).toFixed(1)}M`;
    if (abs >= 1e4) return `${Math.round(value / 1e3)}K`;
    if (abs >= 1e3) return `${+(value / 1e3).toFixed(1)}K`;
    return String(Math.round(value * 10) / 10);
  };

  // Size the canvas to its box at the device pixel ratio and hand back a 2D context in CSS pixels.
  const prepare = (canvas) => {
    const ctx = canvas.getContext('2d');
    const ratio = window.devicePixelRatio || 1;
    const width = Math.max(1, Math.round(canvas.clientWidth));
    const height = Math.max(1, Math.round(canvas.clientHeight));
    if (canvas.width !== Math.round(width * ratio) || canvas.height !== Math.round(height * ratio)) {
      canvas.width = Math.round(width * ratio);
      canvas.height = Math.round(height * ratio);
    }
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, width, height);
    return { ctx, width, height };
  };

  // Axes shared by line and bar charts. Returns the plot box and a y mapper.
  const axes = (ctx, width, height, max, labels, options = {}) => {
    const format = options.format || compact;
    const ticks = options.ticks || 4;
    ctx.font = tickFont();
    const tickLabels = Array.from({ length: ticks + 1 }, (_, i) => format((max / ticks) * i));
    const left = Math.ceil(Math.max(...tickLabels.map((text) => ctx.measureText(text).width))) + 12;
    const box = { left, right: width - 4, top: 8, bottom: height - 24 };
    ctx.strokeStyle = token('--ed-grid');
    ctx.lineWidth = 1;
    ctx.fillStyle = token('--ed-ink3');
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    tickLabels.forEach((text, i) => {
      const y = Math.round(box.bottom - ((box.bottom - box.top) * i) / ticks) + 0.5;
      ctx.beginPath();
      ctx.moveTo(box.left, y);
      ctx.lineTo(box.right, y);
      ctx.stroke();
      ctx.fillText(text, box.left - 8, y);
    });
    return { box, y: (value) => box.bottom - ((box.bottom - box.top) * Math.max(0, value)) / max };
  };

  // Labels every `every` columns; the last column only when `last` asks for it (the board's label-last).
  const xLabels = (ctx, xs, labels, box, every, last = true) => {
    ctx.font = tickFont();
    ctx.fillStyle = token('--ed-ink3');
    ctx.textBaseline = 'alphabetic';
    let lastRight = -Infinity;
    xs.forEach((x, i) => {
      if (i % every !== 0 && !(last && i === xs.length - 1)) return;
      const text = String(labels[i] ?? '');
      const w = ctx.measureText(text).width;
      const left = Math.min(Math.max(x - w / 2, box.left), box.right - w);
      if (left < lastRight + 8) return;
      ctx.textAlign = 'left';
      ctx.fillText(text, left, box.bottom + 17);
      lastRight = left + w;
    });
  };

  /* Lines: { labels, series: [{ label, color, values, width }], format, ticks, labelEvery }.
     Returns the columns and each series' y per column, so hover can put a dot on every line. */
  const lines = (canvas, data) => {
    const { ctx, width, height } = prepare(canvas);
    const series = data.series.filter((s) => s.values?.length);
    // Counts never get fractional gridlines: an empty or tiny series still spans 0 to the tick count.
    const max = Math.max(niceMax(Math.max(0, ...series.flatMap((s) => s.values.map((v) => Number(v) || 0))), data.ticks || 4), data.ticks || 4);
    const { box, y } = axes(ctx, width, height, max, data.labels, data);
    const count = data.labels.length;
    const xs = data.labels.map((_, i) => box.left + 6 + ((box.right - box.left - 12) * i) / Math.max(1, count - 1));
    series.forEach((s) => {
      ctx.strokeStyle = s.color;
      ctx.lineWidth = s.width || 2;
      ctx.lineJoin = 'round';
      ctx.lineCap = 'round';
      ctx.beginPath();
      s.values.forEach((value, i) => (i ? ctx.lineTo(xs[i], y(Number(value) || 0)) : ctx.moveTo(xs[i], y(Number(value) || 0))));
      ctx.stroke();
    });
    xLabels(ctx, xs, data.labels, box, data.labelEvery || Math.max(1, Math.ceil(count / Math.max(2, Math.floor((box.right - box.left) / 70)))), !data.labelEvery);
    return { xs, box, points: series.map((s) => ({ color: s.color, ys: s.values.map((value) => y(Number(value) || 0)) })) };
  };

  /* Bars, stacked when there is more than one stack: { labels, stacks: [{ label, color, values }], format, labelEvery, labelLast }.
     data.active fades every other column to 55%, the board's hover state. */
  const bars = (canvas, data) => {
    const { ctx, width, height } = prepare(canvas);
    const count = data.labels.length;
    // grouped: the series stand side by side in each column (3px apart) instead of stacking.
    const totals = data.labels.map((_, i) => (data.grouped
      ? Math.max(0, ...data.stacks.map((s) => Number(s.values[i]) || 0))
      : data.stacks.reduce((sum, s) => sum + Math.max(0, Number(s.values[i]) || 0), 0)));
    const max = Math.max(niceMax(Math.max(0, ...totals), data.ticks || 4), data.ticks || 4);
    const { box, y } = axes(ctx, width, height, max, data.labels, data);
    const slot = (box.right - box.left) / Math.max(1, count);
    const barWidth = Math.max(2, Math.min(data.maxBar || 34, slot * (data.fill || 0.64)));
    const xs = data.labels.map((_, i) => box.left + slot * i + slot / 2);
    xs.forEach((x, i) => {
      let base = 0;
      ctx.globalAlpha = data.active >= 0 && data.active !== i ? 0.55 : 1;
      if (data.grouped) {
        const n = data.stacks.length;
        const each = Math.max(2, (barWidth - 3 * (n - 1)) / n);
        data.stacks.forEach((s, j) => {
          const value = Math.max(0, Number(s.values[i]) || 0);
          if (!value) return;
          const top = y(value);
          const r = Math.min(3, each / 2, box.bottom - top);
          ctx.fillStyle = s.color;
          ctx.beginPath();
          ctx.roundRect(x - barWidth / 2 + j * (each + 3), top, each, box.bottom - top, [r, r, 0, 0]);
          ctx.fill();
        });
        return;
      }
      const visible = data.stacks.filter((s) => Number(s.values[i]) > 0);
      visible.forEach((s, j) => {
        const value = Number(s.values[i]) || 0;
        const top = y(base + value);
        const bottom = y(base);
        ctx.fillStyle = s.color;
        ctx.beginPath();
        const r = j === visible.length - 1 ? Math.min(4, barWidth / 2, bottom - top) : 0;
        ctx.roundRect(x - barWidth / 2, top, barWidth, Math.max(0, bottom - top - (j === visible.length - 1 ? 0 : 1)), [r, r, 0, 0]);
        ctx.fill();
        base += value;
      });
    });
    ctx.globalAlpha = 1;
    xLabels(ctx, xs, data.labels, box, data.labelEvery || Math.max(1, Math.ceil(count / Math.max(2, Math.floor((box.right - box.left) / 46)))), !data.labelEvery || data.labelLast);
    return { xs, box, highlight: (index) => bars(canvas, { ...data, active: index }) };
  };

  /* Donut for shares: { items: [{ value, color }] } */
  const donut = (canvas, data) => {
    const { ctx, width, height } = prepare(canvas);
    const size = Math.min(width, height);
    const radius = size / 2 - 2;
    const thickness = Math.max(10, Math.min(16, size * 0.12));
    const total = data.items.reduce((sum, item) => sum + Math.max(0, Number(item.value) || 0), 0);
    const cx = width / 2;
    const cy = height / 2;
    ctx.lineWidth = thickness;
    ctx.lineCap = 'butt';
    if (!total) {
      ctx.strokeStyle = token('--ed-card2');
      ctx.beginPath();
      ctx.arc(cx, cy, radius - thickness / 2, 0, Math.PI * 2);
      ctx.stroke();
      return;
    }
    const gap = data.items.filter((item) => item.value > 0).length > 1 ? 0.035 : 0;
    let angle = -Math.PI / 2;
    data.items.forEach((item) => {
      const value = Math.max(0, Number(item.value) || 0);
      if (!value) return;
      const sweep = (value / total) * Math.PI * 2;
      ctx.strokeStyle = item.color;
      ctx.beginPath();
      ctx.arc(cx, cy, radius - thickness / 2, angle + gap / 2, angle + Math.max(gap / 2 + 0.001, sweep - gap / 2));
      ctx.stroke();
      angle += sweep;
    });
  };

  // Keep a chart in step with its box, the theme and the web fonts. render() draws from the last data.
  const mount = (canvas, render) => {
    let frame = 0;
    let lastSize = '';
    const draw = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        if (!canvas.isConnected || !canvas.clientWidth) return;
        lastSize = `${canvas.clientWidth}x${canvas.clientHeight}`;
        render();
      });
    };
    if (window.ResizeObserver) {
      new ResizeObserver(() => {
        if (`${canvas.clientWidth}x${canvas.clientHeight}` !== lastSize) draw();
      }).observe(canvas);
    }
    new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['data-admin-theme'] });
    document.fonts?.ready?.then(draw);
    return { draw };
  };

  /* Hover: a guide line and the tooltip follow the nearest column without redrawing the chart.
     columns() returns { xs, box } from the last draw; tip(index) returns { title, rows: [{ color, label, value, total }] } or null. */
  const hover = (surface, canvas, columns, tip) => {
    surface.style.position = surface.style.position || 'relative';
    const guide = document.createElement('i');
    guide.className = 'g-hover-line';
    guide.setAttribute('aria-hidden', 'true');
    const tooltip = document.createElement('div');
    tooltip.className = 'admin-chart-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    // Line charts: a dot on every series at the hovered column (the board's hover marks).
    const dots = document.createElement('span');
    dots.className = 'g-hover-dots';
    dots.setAttribute('aria-hidden', 'true');
    surface.append(guide, dots, tooltip);
    let active = -1;
    let lit = -1;
    const hide = () => {
      active = -1;
      guide.classList.remove('is-visible');
      tooltip.classList.remove('is-visible');
      dots.classList.remove('is-visible');
      if (lit !== -1) { lit = -1; columns()?.highlight?.(-1); }
    };
    const escape = (value) => String(value ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const move = (event) => {
      const layout = columns();
      if (!layout?.xs?.length) return hide();
      const rect = canvas.getBoundingClientRect();
      const x = event.clientX - rect.left;
      let index = 0;
      layout.xs.forEach((cx, i) => { if (Math.abs(cx - x) < Math.abs(layout.xs[index] - x)) index = i; });
      const offsetX = rect.left - surface.getBoundingClientRect().left;
      const offsetY = rect.top - surface.getBoundingClientRect().top;
      if (index !== active) {
        const content = tip(index);
        if (!content) return hide();
        active = index;
        tooltip.innerHTML = `<strong>${escape(content.title)}</strong><div class="admin-chart-tooltip-body">${content.rows.map((row) => `<div class="admin-chart-tooltip-row${row.total ? ' is-total' : ''}">${row.color ? `<span class="admin-chart-tooltip-dot" style="background:${row.color}"></span>` : ''}<span>${escape(row.label)}</span><strong>${escape(row.value)}</strong></div>`).join('')}</div>`;
        guide.style.height = `${layout.box.bottom - layout.box.top}px`;
        guide.style.transform = `translate3d(${Math.round(offsetX + layout.xs[index])}px, ${Math.round(offsetY + layout.box.top)}px, 0)`;
        dots.innerHTML = (layout.points || []).map((point) => `<i style="background:${point.color};transform:translate3d(${Math.round(offsetX + layout.xs[index])}px, ${Math.round(offsetY + point.ys[index])}px, 0)"></i>`).join('');
        if (layout.highlight && lit !== index) { lit = index; layout.highlight(index); }
      }
      const tipWidth = tooltip.offsetWidth;
      const tipHeight = tooltip.offsetHeight;
      const surfaceWidth = surface.clientWidth;
      let left = offsetX + layout.xs[index] + 14;
      if (left + tipWidth > surfaceWidth) left = offsetX + layout.xs[index] - tipWidth - 14;
      const top = Math.max(0, Math.min(offsetY + (event.clientY - rect.top) - tipHeight / 2, surface.clientHeight - tipHeight));
      tooltip.style.transform = `translate3d(${Math.round(Math.max(0, left))}px, ${Math.round(top)}px, 0)`;
      guide.classList.add('is-visible');
      tooltip.classList.add('is-visible');
      dots.classList.toggle('is-visible', Boolean(layout.points?.length));
    };
    canvas.addEventListener('pointermove', move);
    canvas.addEventListener('pointerleave', hide);
    canvas.addEventListener('pointerdown', move);
    return { hide, reset: () => { active = -1; lit = -1; } };
  };

  window.GrowthCharts = { token, palette, compact, niceMax, lines, bars, donut, mount, hover };
})();
