/* =====================================================================
   Public feedback form behaviour (progressive enhancement — the form
   works without JS as a single page).

   - Steps mode: one question at a time, auto-advance on taps, progress bar
   - Conditional follow-ups: sections with data-show-min / data-show-max
     appear only when the primary score falls in range
   - One-click capture: when the page opens with ?score=, the score is
     POSTed to data-vote-url immediately and the handle stored in [data-rt]
   - Follow-up opt-in reveals contact fields; testimonial ask only for happy scores
   ===================================================================== */
(function () {
  'use strict';
  document.documentElement.classList.add('js');

  document.addEventListener('DOMContentLoaded', () => {
    /* Thank-you page helpers */
    document.addEventListener('click', async (e) => {
      const b = e.target.closest('[data-copy]');
      if (!b) return;
      try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = '✓ Copied — paste it in your review'; } catch (_) {}
    });
    const cd = document.querySelector('[data-countdown]');
    if (cd) { let n = +cd.dataset.countdown; setInterval(() => { if (n > 0) cd.textContent = --n; }, 1000); }

    const form = document.querySelector('form.sform');
    if (!form) return;
    const steps = Array.from(form.querySelectorAll('[data-step]'));
    const mode = form.dataset.mode;
    const primaryId = form.dataset.primary;
    const happyMin = +form.dataset.happyMin;
    const btnBack = form.querySelector('[data-back]');
    const btnNext = form.querySelector('[data-next]');
    const btnSubmit = form.querySelector('[data-submit]');
    const progress = form.querySelector('[data-progress]');
    const countEl = form.querySelector('[data-count]');
    let current = 0;

    const primaryScore = () => {
      const el = form.querySelector(`input[name="q[${primaryId}]"]:checked`);
      return el ? +el.value : null;
    };
    const isVisible = (s) => {
      if (s.dataset.showMin === undefined && s.dataset.showMax === undefined) return true;
      const v = primaryScore();
      if (v === null) return false;
      const min = s.dataset.showMin !== undefined ? +s.dataset.showMin : -Infinity;
      const max = s.dataset.showMax !== undefined ? +s.dataset.showMax : Infinity;
      return v >= min && v <= max;
    };
    const visibleSteps = () => steps.filter(isVisible);
    const answered = (s) => {
      if (!s.hasAttribute('data-required')) return true;
      const inputs = Array.from(s.querySelectorAll('input, textarea'));
      return inputs.some((i) => ((i.type === 'radio' || i.type === 'checkbox') ? i.checked : i.value.trim() !== ''));
    };
    const showError = (s, msg) => {
      let e = s.querySelector('.q__error');
      if (!e) { e = document.createElement('p'); e.className = 'q__error'; s.appendChild(e); }
      e.textContent = msg;
    };

    function syncConditional() {
      steps.forEach((s) => {
        const vis = isVisible(s);
        s.hidden = mode === 'classic' ? !vis : false;
        s.querySelectorAll('input, textarea').forEach((i) => { i.disabled = !vis; });
      });
      const happy = form.querySelector('[data-happy-only]');
      if (happy) {
        const v = primaryScore();
        happy.hidden = !(v === null || v >= happyMin);
      }
    }

    function show() {
      syncConditional();
      if (mode !== 'steps') { btnNext.hidden = true; btnBack.hidden = true; btnSubmit.hidden = false; return; }
      const vis = visibleSteps();
      current = Math.max(0, Math.min(current, vis.length - 1));
      steps.forEach((s) => s.classList.remove('is-current'));
      const cur = vis[current];
      cur.classList.add('is-current');
      form.classList.toggle('is-past-first', current > 0);
      const last = current === vis.length - 1;
      btnBack.hidden = current === 0;
      btnNext.hidden = last;
      btnSubmit.hidden = !last;
      progress.style.width = Math.round(((current + (last ? 1 : 0)) / vis.length) * 100) + '%';
      countEl.textContent = vis.length > 1 ? `${current + 1} of ${vis.length}` : '';
      const focusable = cur.querySelector('textarea, input[type=text], input[type=email]');
      if (focusable && !('ontouchstart' in window)) setTimeout(() => focusable.focus({ preventScroll: true }), 50);
    }

    function next() {
      const vis = visibleSteps();
      const cur = vis[current];
      if (!answered(cur)) { showError(cur, 'Please answer this question.'); return; }
      const err = cur.querySelector('.q__error'); if (err) err.remove();
      current++;
      show();
      form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    btnNext.addEventListener('click', next);
    btnBack.addEventListener('click', () => { current--; show(); });

    form.addEventListener('change', (e) => {
      syncConditional();
      if (e.target.matches('[data-followup]')) toggleContact();
      if (mode === 'steps' && e.target.matches('[data-score], [data-autonext]')) setTimeout(next, 260);
    });
    form.addEventListener('keydown', (e) => {
      if (mode === 'steps' && e.key === 'Enter' && e.target.matches('input[type=text], input:not([type])') && !btnNext.hidden) { e.preventDefault(); next(); }
    });
    form.addEventListener('submit', (e) => {
      const missing = visibleSteps().find((s) => !answered(s));
      if (missing) {
        e.preventDefault();
        showError(missing, 'Please answer this question.');
        if (mode === 'steps') { current = visibleSteps().indexOf(missing); show(); }
        else missing.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      btnSubmit.disabled = true;
      btnSubmit.textContent = 'Sending…';
    });

    /* Follow-up opt-in reveals contact fields */
    const contact = form.querySelector('[data-contact]');
    const follow = form.querySelector('[data-followup]');
    function toggleContact() { if (contact && !contact.hasAttribute('data-always')) contact.hidden = !(follow && follow.checked); }
    toggleContact();

    /* Jump to the first server-side error */
    const firstErr = form.querySelector('.q .q__error');
    if (firstErr && mode === 'steps') { current = Math.max(0, visibleSteps().indexOf(firstErr.closest('[data-step]'))); }

    /* One-click capture from email/SMS (?score=N) */
    const prefill = form.dataset.prefill;
    if (prefill !== '' && primaryScore() !== null) {
      const fd = new FormData();
      fd.append('_t', form.querySelector('[name=_t]').value);
      fd.append('ctx', form.querySelector('[name=ctx]').value);
      fd.append('score', prefill);
      fetch(form.dataset.voteUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then((r) => r.json()).then((j) => { if (j.ok) form.querySelector('[data-rt]').value = j.rt; }).catch(() => {});
      if (mode === 'steps' && visibleSteps().length > 1) current = 1;
    }

    show();
  });
})();
