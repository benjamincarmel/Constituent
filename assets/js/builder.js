/* =====================================================================
   Survey builder — edits questions client-side and serialises them to
   #questions_json on submit (SurveyController::syncQuestions saves them).

   Question shape: { id?, type, label, help, required, options[], show_min, show_max }
   The first score question is the "primary" — later questions can be shown
   only for certain scores (e.g. "What went wrong?" for 1–3).

   Also runs a coach ("lint") that nudges toward short, neutral micro-surveys.
   ADD A TYPE: add it to App\QuestionTypes (PHP) and, if it needs default
   options or a label, to DEFAULT_LABELS below.
   ===================================================================== */
(function () {
  'use strict';
  const root = document.getElementById('builder');
  if (!root) return;
  const form = document.getElementById('survey-form');
  const out = document.getElementById('questions_json');
  const lint = document.getElementById('lint');
  const TYPES = JSON.parse(root.dataset.types);
  let qs = JSON.parse(root.dataset.questions);

  const DEFAULT_LABELS = {
    csat: 'How satisfied were you with your visit today?',
    rating: 'How would you rate your experience?',
    nps: 'How likely are you to recommend us to a friend?',
    ces: 'How easy was it to get what you needed today?',
    thumbs: 'Did we get it right today?',
    long_text: 'What could we have done better?',
    short_text: 'Anything else?',
    single: 'What did you come in for?',
    multi: 'What did you enjoy? (pick any)',
    yes_no: 'Did you find everything you were looking for?',
    statement: 'Thanks for helping us improve!',
  };
  const ICONS = { up: 'm6 14 6-6 6 6', down: 'm6 10 6 6 6-6', copy: 'M8.5 8.5h12v12h-12zM15.5 8.5V6A2.5 2.5 0 0 0 13 3.5H6A2.5 2.5 0 0 0 3.5 6v7A2.5 2.5 0 0 0 6 15.5h2.5', trash: 'M4 6.5h16M9.5 6.5V4.5h5v2M6 6.5l1 13a1.5 1.5 0 0 0 1.5 1.4h7a1.5 1.5 0 0 0 1.5-1.4l1-13', drag: 'M9 6.5h.01M15 6.5h.01M9 12h.01M15 12h.01M9 17.5h.01M15 17.5h.01' };
  const svg = (p, w = 2) => `<svg class="i i--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round"><path d="${p}"/></svg>`;
  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  const isMetric = (t) => !!(TYPES[t] && TYPES[t].metric);
  const primaryIndex = () => qs.findIndex((q) => isMetric(q.type));

  function render() {
    const pi = primaryIndex();
    const primary = pi >= 0 ? qs[pi] : null;
    root.innerHTML = '';
    if (!qs.length) {
      root.innerHTML = '<div class="card empty"><h3>No questions yet</h3><p class="muted">Start with a score question (satisfaction, stars or NPS), then add an open “why”.</p></div>';
    }
    qs.forEach((q, i) => {
      const t = TYPES[q.type] || { label: q.type };
      const el = document.createElement('div');
      el.className = 'bq';
      el.draggable = true;
      el.dataset.i = i;
      const typeOptions = Object.entries(TYPES).map(([k, v]) => `<option value="${k}" ${k === q.type ? 'selected' : ''}>${esc(v.label)}</option>`).join('');
      let cond = '';
      if (primary && i > pi && q.type !== 'statement') {
        const pt = TYPES[primary.type];
        const on = q.show_min !== null && q.show_min !== undefined || q.show_max !== null && q.show_max !== undefined;
        const bands = pt.bands || {};
        cond = `<div class="bq__cond">
          <span>Show</span>
          <select class="input" data-f="cond"><option value="always" ${!on ? 'selected' : ''}>always</option><option value="range" ${on ? 'selected' : ''}>only when score is</option></select>
          ${on ? `<input class="input" type="number" data-f="show_min" min="${pt.min}" max="${pt.max}" value="${q.show_min ?? pt.min}"> – <input class="input" type="number" data-f="show_max" min="${pt.min}" max="${pt.max}" value="${q.show_max ?? pt.max}">
            ${bands.happy ? `<button type="button" class="chip chip--soft" data-band="happy">Happy</button>` : ''}${bands.unhappy ? `<button type="button" class="chip chip--soft" data-band="unhappy">Unhappy</button>` : ''}` : ''}
        </div>`;
      }
      el.innerHTML = `
        <div class="bq__head">
          <span class="bq__drag" title="Drag to reorder">${svg(ICONS.drag, 2.6)}</span>
          <span class="bq__num">${i + 1}</span>
          <select class="input input--sm" data-f="type" style="width:auto">${typeOptions}</select>
          ${i === pi ? '<span class="bq__badge">Score · drives follow-ups</span>' : ''}
          <div class="bq__tools">
            <button type="button" data-act="up" title="Move up">${svg(ICONS.up)}</button>
            <button type="button" data-act="down" title="Move down">${svg(ICONS.down)}</button>
            <button type="button" data-act="dup" title="Duplicate">${svg(ICONS.copy, 1.75)}</button>
            <button type="button" data-act="del" title="Delete">${svg(ICONS.trash, 1.75)}</button>
          </div>
        </div>
        <input class="input bq__label" data-f="label" value="${esc(q.label)}" placeholder="Question" maxlength="500">
        <input class="input input--sm" data-f="help" value="${esc(q.help)}" placeholder="Helper text (optional)" maxlength="500">
        ${t.choices ? `<textarea class="input" data-f="options" rows="${Math.max(3, (q.options || []).length + 1)}" placeholder="One option per line">${esc((q.options || []).join('\n'))}</textarea>` : ''}
        <div class="bq__row">
          ${q.type !== 'statement' ? `<label class="check"><input type="checkbox" data-f="required" ${q.required ? 'checked' : ''}><span>Required</span></label>` : ''}
          ${cond}
        </div>`;
      root.appendChild(el);
    });
    coach();
    serialise();
  }

  function serialise() { out.value = JSON.stringify(qs); }

  /* Coach: short, neutral, score + why. */
  function coach() {
    const tips = [];
    const answerable = qs.filter((q) => q.type !== 'statement');
    const primary = qs.find((q) => isMetric(q.type));
    // Conditional questions only show to some customers, so count what one customer sees at most.
    const unconditional = answerable.filter((q) => q.show_min == null && q.show_max == null).length;
    const maxSeen = unconditional + (answerable.length - unconditional > 0 ? 1 : 0);
    if (!primary && qs.length) tips.push(['warn', 'Add a score question (satisfaction, stars, NPS or ease) so you can track sentiment over time.']);
    if (maxSeen > 3) tips.push(['warn', `Customers may see ${maxSeen} questions. Micro-surveys with 3 or fewer get far more — and more honest — responses.`]);
    if (primary && !qs.some((q) => q.type === 'long_text')) tips.push(['warn', 'Add an open “why” question. The comment is where sentiment and themes come from.']);
    const leading = /\b(how (great|good|amazing|awesome|fast|quick|wonderful|happy|delicious|friendly)|how much did you (love|enjoy|like)|wouldn'?t you|don'?t you agree|didn'?t you (love|enjoy)|isn'?t it|aren'?t we)\b/i;
    qs.forEach((q, i) => { if (leading.test(q.label)) tips.push(['warn', `Question ${i + 1} may be leading. Try neutral wording like “How would you rate…”.`]); });
    if (!tips.length && primary) tips.push(['ok', 'Looks great — one score, one “why”, short and neutral. That’s the formula.']);
    lint.innerHTML = tips.map(([k, m]) => `<div class="lint__item ${k === 'ok' ? 'lint__item--ok' : ''}"><svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">${k === 'ok' ? '<path d="m5 12.5 4.5 4.5L19 7.5"/>' : '<path d="M12 3.5 13.8 9 19.5 10.5 13.8 12 12 17.5 10.2 12 4.5 10.5 10.2 9z"/>'}</svg><span>${esc(m)}</span></div>`).join('');
  }

  /* Field edits */
  root.addEventListener('input', (e) => {
    const card = e.target.closest('.bq'); if (!card) return;
    const q = qs[+card.dataset.i], f = e.target.dataset.f;
    if (f === 'label' || f === 'help') q[f] = e.target.value;
    if (f === 'options') q.options = e.target.value.split('\n').map((s) => s.trim()).filter(Boolean);
    if (f === 'show_min' || f === 'show_max') q[f] = e.target.value === '' ? null : +e.target.value;
    coach(); serialise();
  });
  root.addEventListener('change', (e) => {
    const card = e.target.closest('.bq'); if (!card) return;
    const q = qs[+card.dataset.i], f = e.target.dataset.f;
    if (f === 'required') { q.required = e.target.checked; serialise(); }
    if (f === 'type') {
      q.type = e.target.value;
      if (TYPES[q.type].choices && !(q.options || []).length) q.options = ['Option 1', 'Option 2'];
      render();
    }
    if (f === 'cond') {
      const pt = TYPES[qs[primaryIndex()].type];
      if (e.target.value === 'always') { q.show_min = null; q.show_max = null; }
      else { const b = (pt.bands && pt.bands.unhappy) || [pt.min, pt.max]; q.show_min = b[0]; q.show_max = b[1]; }
      render();
    }
  });
  root.addEventListener('click', (e) => {
    const card = e.target.closest('.bq'); if (!card) return;
    const i = +card.dataset.i;
    const band = e.target.closest('[data-band]');
    if (band) {
      const pt = TYPES[qs[primaryIndex()].type];
      const b = pt.bands[band.dataset.band];
      qs[i].show_min = b[0]; qs[i].show_max = b[1];
      if (band.dataset.band === 'happy' && /better|wrong|improve/i.test(qs[i].label)) qs[i].label = 'What did you love most about your experience?';
      if (band.dataset.band === 'unhappy' && /love|enjoy/i.test(qs[i].label)) qs[i].label = 'What could we have done better today?';
      return render();
    }
    const act = e.target.closest('[data-act]')?.dataset.act;
    if (!act) return;
    if (act === 'up' && i > 0) [qs[i - 1], qs[i]] = [qs[i], qs[i - 1]];
    if (act === 'down' && i < qs.length - 1) [qs[i + 1], qs[i]] = [qs[i], qs[i + 1]];
    if (act === 'dup') qs.splice(i + 1, 0, { ...qs[i], id: undefined, options: [...(qs[i].options || [])] });
    if (act === 'del' && confirm('Remove this question? Past answers are kept.')) qs.splice(i, 1);
    render();
  });

  /* Drag & drop reordering */
  let dragFrom = null;
  root.addEventListener('dragstart', (e) => {
    const card = e.target.closest('.bq');
    if (!card || e.target.matches('input, textarea, select')) return;
    dragFrom = +card.dataset.i; card.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
  });
  root.addEventListener('dragover', (e) => {
    const card = e.target.closest('.bq'); if (!card || dragFrom === null) return;
    e.preventDefault();
    root.querySelectorAll('.is-over').forEach((c) => c.classList.remove('is-over'));
    card.classList.add('is-over');
  });
  root.addEventListener('drop', (e) => {
    const card = e.target.closest('.bq'); if (!card || dragFrom === null) return;
    e.preventDefault();
    const to = +card.dataset.i;
    const [m] = qs.splice(dragFrom, 1); qs.splice(to, 0, m);
    dragFrom = null; render();
  });
  root.addEventListener('dragend', () => { dragFrom = null; root.querySelectorAll('.is-dragging, .is-over').forEach((c) => c.classList.remove('is-dragging', 'is-over')); });

  /* Palette */
  document.querySelectorAll('[data-add]').forEach((b) => b.addEventListener('click', () => {
    const type = b.dataset.add;
    const q = { type, label: DEFAULT_LABELS[type] || 'New question', help: '', required: isMetric(type) && primaryIndex() < 0, options: TYPES[type].choices ? ['Option 1', 'Option 2', 'Option 3'] : [], show_min: null, show_max: null };
    qs.push(q);
    render();
    root.lastElementChild?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    root.lastElementChild?.querySelector('[data-f=label]')?.select();
  }));

  /* Leave-page guard */
  let dirty = false;
  root.addEventListener('input', () => { dirty = true; });
  form.addEventListener('input', () => { dirty = true; });
  window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  form.addEventListener('submit', () => { serialise(); dirty = false; });

  render();
})();
