/* =====================================================================
   Constituent charts — tiny dependency-free SVG charts.

   Any element with data-chart='{"type": …}' is rendered automatically.
   Types: spark, area, combo, donut, heatmap, dist
   Colours may be CSS values incl. var(--accent). Charts redraw on resize.

   ADD A TYPE: write a function (el, cfg) that sets el.innerHTML to an
   <svg>, then register it in RENDERERS at the bottom.
   ===================================================================== */
(function () {
  'use strict';
  const NS = 'http://www.w3.org/2000/svg';
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let gid = 0;

  /** Smooth path through points (monotone-ish cubic). Null values break the line. */
  function smoothPath(pts) {
    let d = '';
    let prev = null;
    pts.forEach((p, i) => {
      if (!p) { prev = null; return; }
      if (!prev) { d += `M${p[0]},${p[1]}`; }
      else {
        const cx = (prev[0] + p[0]) / 2;
        d += `C${cx},${prev[1]} ${cx},${p[1]} ${p[0]},${p[1]}`;
      }
      prev = p;
    });
    return d;
  }

  function niceMax(v) {
    if (v <= 0) return 1;
    const p = Math.pow(10, Math.floor(Math.log10(v)));
    const n = v / p;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
  }

  function tooltip(el) {
    let t = el.querySelector('.chart-tip');
    if (!t) { t = document.createElement('div'); t.className = 'chart-tip'; el.appendChild(t); }
    return t;
  }

  /* ---- spark ---- */
  function spark(el, cfg) {
    const w = 92, h = 28, vals = cfg.values;
    const nums = vals.filter((v) => v !== null);
    if (nums.length < 2) { el.innerHTML = ''; return; }
    const min = Math.min(...nums), max = Math.max(...nums), span = max - min || 1;
    const pts = vals.map((v, i) => v === null ? null : [i / (vals.length - 1) * w, h - 3 - ((v - min) / span) * (h - 6)]);
    el.innerHTML = `<svg viewBox="0 0 ${w} ${h}" preserveAspectRatio="none"><path d="${smoothPath(pts)}" fill="none" style="stroke:var(--accent)" stroke-width="1.75" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>`;
  }

  /* ---- area / multi-line ---- */
  function area(el, cfg) {
    const W = el.clientWidth || 600, H = el.clientHeight || 240;
    const pad = { l: 34, r: 8, t: 10, b: 26 };
    const iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
    const n = cfg.labels.length;
    const all = cfg.series.flatMap((s) => s.values.filter((v) => v !== null));
    const max = niceMax(Math.max(1, ...all));
    const x = (i) => pad.l + (n <= 1 ? iw / 2 : (i / (n - 1)) * iw);
    const y = (v) => pad.t + ih - (v / max) * ih;
    let svg = `<svg viewBox="0 0 ${W} ${H}" xmlns="${NS}"><defs>`;
    cfg.series.forEach((s, k) => {
      svg += `<linearGradient id="g${gid}_${k}" x1="0" x2="0" y1="0" y2="1"><stop offset="0" style="stop-color:${s.color};stop-opacity:.22"/><stop offset="1" style="stop-color:${s.color};stop-opacity:0"/></linearGradient>`;
    });
    svg += '</defs>';
    for (let i = 0; i <= 4; i++) {
      const v = (max / 4) * i, yy = y(v);
      svg += `<line class="gridline" x1="${pad.l}" x2="${W - pad.r}" y1="${yy}" y2="${yy}"/><text class="axis" x="${pad.l - 8}" y="${yy + 4}" text-anchor="end">${Math.round(v)}</text>`;
    }
    const step = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(iw / 70))));
    cfg.labels.forEach((l, i) => { if ((i % step === 0 && n - 1 - i >= step * 0.6) || i === n - 1) svg += `<text class="axis" x="${x(i)}" y="${H - 6}" text-anchor="${i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle'}">${esc(l)}</text>`; });
    cfg.series.forEach((s, k) => {
      const pts = s.values.map((v, i) => (v === null ? null : [x(i), y(v)]));
      const line = smoothPath(pts);
      if (s.fill && line) {
        const valid = pts.filter(Boolean);
        svg += `<path d="${line} L${valid[valid.length - 1][0]},${pad.t + ih} L${valid[0][0]},${pad.t + ih} Z" fill="url(#g${gid}_${k})"/>`;
      }
      svg += `<path d="${line}" fill="none" style="stroke:${s.color}" stroke-width="2.25" stroke-linejoin="round" stroke-linecap="round"/>`;
    });
    svg += `<line class="cursor" x1="0" x2="0" y1="${pad.t}" y2="${pad.t + ih}" stroke="#111" stroke-opacity="0" stroke-width="1"/>`;
    svg += `<rect x="${pad.l}" y="${pad.t}" width="${iw}" height="${ih}" fill="transparent" data-hit/></svg>`;
    el.innerHTML = svg;
    gid++;
    hover(el, cfg, n, x, (i) => cfg.series.map((s) => `${esc(s.name)}: <b>${s.values[i] ?? '–'}</b>`).join('<br>'));
  }

  function hover(el, cfg, n, x, html) {
    const hit = el.querySelector('[data-hit]');
    const cursor = el.querySelector('.cursor');
    const tip = tooltip(el);
    if (!hit) return;
    hit.addEventListener('mousemove', (e) => {
      const r = el.getBoundingClientRect();
      const svgX = ((e.clientX - r.left) / r.width) * (el.querySelector('svg').viewBox.baseVal.width);
      let best = 0, bd = Infinity;
      for (let i = 0; i < n; i++) { const d = Math.abs(x(i) - svgX); if (d < bd) { bd = d; best = i; } }
      cursor.setAttribute('x1', x(best)); cursor.setAttribute('x2', x(best)); cursor.setAttribute('stroke-opacity', '.15');
      tip.innerHTML = `<strong>${esc(cfg.labels[best])}</strong>${html(best)}`;
      tip.style.left = (x(best) / el.querySelector('svg').viewBox.baseVal.width) * r.width + 'px';
      tip.style.top = '10px';
      tip.style.opacity = 1;
    });
    hit.addEventListener('mouseleave', () => { tip.style.opacity = 0; cursor.setAttribute('stroke-opacity', '0'); });
  }

  /* ---- combo: bars (left axis) + line (right axis) ---- */
  function combo(el, cfg) {
    const W = el.clientWidth || 600, H = el.clientHeight || 240;
    const pad = { l: 34, r: 34, t: 10, b: 26 };
    const iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
    const n = cfg.labels.length;
    const bmax = niceMax(Math.max(1, ...cfg.bars.values));
    const lmin = cfg.line.min ?? 0, lmax = cfg.line.max ?? 100;
    const bw = Math.max(2, Math.min(28, (iw / n) * 0.62));
    const x = (i) => pad.l + (i + 0.5) * (iw / n);
    const yb = (v) => pad.t + ih - (v / bmax) * ih;
    const yl = (v) => pad.t + ih - ((v - lmin) / (lmax - lmin)) * ih;
    let svg = `<svg viewBox="0 0 ${W} ${H}">`;
    for (let i = 0; i <= 4; i++) {
      const yy = pad.t + ih - (ih / 4) * i;
      svg += `<line class="gridline" x1="${pad.l}" x2="${W - pad.r}" y1="${yy}" y2="${yy}"/>`;
      svg += `<text class="axis" x="${pad.l - 8}" y="${yy + 4}" text-anchor="end">${Math.round((bmax / 4) * i)}</text>`;
      svg += `<text class="axis" x="${W - pad.r + 8}" y="${yy + 4}">${Math.round(lmin + ((lmax - lmin) / 4) * i)}</text>`;
    }
    cfg.bars.values.forEach((v, i) => { if (v > 0) svg += `<rect x="${x(i) - bw / 2}" y="${yb(v)}" width="${bw}" height="${pad.t + ih - yb(v)}" rx="${Math.min(4, bw / 2)}" fill="#dedee3"/>`; });
    const pts = cfg.line.values.map((v, i) => (v === null ? null : [x(i), yl(v)]));
    svg += `<path d="${smoothPath(pts)}" fill="none" style="stroke:var(--accent)" stroke-width="2.5" stroke-linecap="round"/>`;
    pts.forEach((p) => { if (p && n <= 45) svg += `<circle cx="${p[0]}" cy="${p[1]}" r="2.5" style="fill:var(--accent)"/>`; });
    const step = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(iw / 70))));
    cfg.labels.forEach((l, i) => { if (i % step === 0) svg += `<text class="axis" x="${x(i)}" y="${H - 6}" text-anchor="middle">${esc(l)}</text>`; });
    svg += `<line class="cursor" x1="0" x2="0" y1="${pad.t}" y2="${pad.t + ih}" stroke="#111" stroke-opacity="0"/><rect x="${pad.l}" y="${pad.t}" width="${iw}" height="${ih}" fill="transparent" data-hit/></svg>`;
    el.innerHTML = svg;
    hover(el, cfg, n, x, (i) => `${esc(cfg.bars.name)}: <b>${cfg.bars.values[i]}</b><br>${esc(cfg.line.name)}: <b>${cfg.line.values[i] ?? '–'}</b>`);
  }

  /* ---- donut ---- */
  function donut(el, cfg) {
    const total = cfg.segments.reduce((a, s) => a + s.value, 0);
    const r = 46, c = 2 * Math.PI * r;
    let off = 0, svg = `<svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="${r}" fill="none" stroke="#f0f0f2" stroke-width="14"/>`;
    if (total > 0) {
      cfg.segments.forEach((s) => {
        const len = (s.value / total) * c;
        if (len > 0) svg += `<circle cx="60" cy="60" r="${r}" fill="none" style="stroke:${s.color}" stroke-width="14" stroke-dasharray="${Math.max(0, len - 2)} ${c}" stroke-dashoffset="${-off}" transform="rotate(-90 60 60)"><title>${esc(s.label)}: ${s.value}</title></circle>`;
        off += len;
      });
    }
    svg += `<text x="60" y="60" text-anchor="middle" font-size="22" font-weight="700" fill="#111" letter-spacing="-.5">${esc(total ? cfg.center : '—')}</text>`;
    svg += `<text x="60" y="77" text-anchor="middle" font-size="10" fill="#6e6e73">${esc(cfg.sub || '')}</text></svg>`;
    el.innerHTML = svg;
  }

  /* ---- heatmap (7 × 24) ---- */
  function heatmap(el, cfg) {
    const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    const cell = 18, gap = 3, left = 34, top = 4;
    const max = Math.max(1, ...cfg.grid.flat());
    const W = left + 24 * (cell + gap), H = top + 7 * (cell + gap) + 18;
    let svg = `<svg viewBox="0 0 ${W} ${H}">`;
    cfg.grid.forEach((row, d) => {
      svg += `<text class="axis" x="0" y="${top + d * (cell + gap) + 13}" font-size="10" fill="#a1a1a6">${days[d]}</text>`;
      row.forEach((v, h) => {
        const o = v === 0 ? 0 : 0.15 + (v / max) * 0.85;
        svg += `<rect x="${left + h * (cell + gap)}" y="${top + d * (cell + gap)}" width="${cell}" height="${cell}" rx="4" style="fill:${v ? 'var(--accent)' : '#f0f0f2'};fill-opacity:${v ? o.toFixed(2) : 1}"><title>${days[d]} ${h}:00 — ${v}</title></rect>`;
      });
    });
    [0, 6, 12, 18, 23].forEach((h) => { svg += `<text x="${left + h * (cell + gap)}" y="${H - 2}" font-size="10" fill="#a1a1a6">${h === 0 ? '12a' : h < 12 ? h + 'a' : h === 12 ? '12p' : (h - 12) + 'p'}</text>`; });
    el.innerHTML = svg + '</svg>';
  }

  /* ---- dist: vertical bars with labels (question distributions) ---- */
  function dist(el, cfg) {
    const W = el.clientWidth || 400, H = el.clientHeight || 150;
    const pad = { l: 4, r: 4, t: 16, b: 22 };
    const n = cfg.values.length, iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
    const max = Math.max(1, ...cfg.values);
    const total = cfg.values.reduce((a, b) => a + b, 0) || 1;
    const bw = Math.min(56, (iw / n) * 0.7);
    const metric = ['nps', 'csat', 'rating', 'ces', 'thumbs'].includes(cfg.qtype);
    const color = (i) => {
      if (!metric) return 'var(--accent)';
      const lab = Number(cfg.labels[i]);
      if (cfg.qtype === 'nps') return lab <= 6 ? 'var(--neg)' : lab <= 8 ? '#c9c9ce' : 'var(--accent)';
      if (cfg.qtype === 'thumbs') return lab === 1 ? 'var(--neg)' : 'var(--accent)';
      return lab <= 2 ? 'var(--neg)' : lab === 3 ? '#c9c9ce' : 'var(--accent)';
    };
    let svg = `<svg viewBox="0 0 ${W} ${H}">`;
    cfg.values.forEach((v, i) => {
      const cx = pad.l + (i + 0.5) * (iw / n), h = (v / max) * ih;
      svg += `<rect x="${cx - bw / 2}" y="${pad.t + ih - h}" width="${bw}" height="${Math.max(h, 1)}" rx="5" style="fill:${color(i)}"><title>${esc(cfg.labels[i])}: ${v}</title></rect>`;
      if (v) svg += `<text x="${cx}" y="${pad.t + ih - h - 4}" text-anchor="middle" font-size="10" fill="#6e6e73">${Math.round((v / total) * 100)}%</text>`;
      let lab = cfg.labels[i];
      if (cfg.qtype === 'thumbs') lab = lab === '1' ? '👎' : '👍';
      svg += `<text class="axis" x="${cx}" y="${H - 6}" text-anchor="middle">${esc(String(lab).slice(0, 14))}</text>`;
    });
    el.innerHTML = svg + '</svg>';
  }

  const RENDERERS = { spark, area, combo, donut, heatmap, dist };

  function renderAll() {
    document.querySelectorAll('[data-chart]').forEach((el) => {
      try {
        const cfg = JSON.parse(el.getAttribute('data-chart'));
        (RENDERERS[cfg.type] || (() => {}))(el, cfg);
      } catch (e) { console.warn('chart', e); }
    });
  }
  let t;
  window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(renderAll, 150); });
  if (document.readyState !== 'loading') renderAll(); else document.addEventListener('DOMContentLoaded', renderAll);
  window.ConstituentCharts = { renderAll, RENDERERS };
})();
