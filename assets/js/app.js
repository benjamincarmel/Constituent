/* =====================================================================
   Constituent — app-wide interactions (progressive enhancement).
   Each block is independent and keyed off data-* attributes so new pages
   get behaviour just by adding the attribute:

     data-copy="text" / data-copy-from="selector"   copy to clipboard
     data-confirm="msg" (on <form>)                 confirm before submit
     data-confirm-click="msg" (on button)           confirm before click
     data-autosubmit (on <form>)                    submit on change
     data-href (on <tr>)                            whole-row link
     data-open-nav / data-close-nav                 mobile sidebar
     data-bulk / data-bulk-all / data-bulkbar       inbox bulk select
     .qr-maker / #share-data                        sharing kit tools
   ===================================================================== */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  /* Mobile navigation */
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-open-nav]')) document.body.classList.add('nav-open');
    if (e.target.closest('[data-close-nav]')) document.body.classList.remove('nav-open');
  });

  /* Dismiss flash */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-dismiss]');
    if (b) b.closest('.flash').remove();
  });

  /* Copy to clipboard */
  async function copy(text, btn) {
    try { await navigator.clipboard.writeText(text); }
    catch (_) { const t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
    if (btn) {
      const old = btn.innerHTML;
      btn.classList.add('is-copied');
      btn.innerHTML = btn.classList.contains('btn--icon') ? '✓' : '✓ Copied';
      setTimeout(() => { btn.innerHTML = old; btn.classList.remove('is-copied'); }, 1400);
    }
  }
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-copy], [data-copy-from]');
    if (!b) return;
    e.preventDefault();
    const text = b.dataset.copy ?? ($(b.dataset.copyFrom)?.value || '');
    copy(text, b);
  });

  /* Confirmations */
  document.addEventListener('submit', (e) => {
    const f = e.target.closest('form[data-confirm]');
    if (f && !confirm(f.dataset.confirm)) e.preventDefault();
  });
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-confirm-click]');
    if (b && !confirm(b.dataset.confirmClick)) e.preventDefault();
  });

  /* Auto-submitting filter forms (text inputs submit on Enter) */
  $$('form[data-autosubmit]').forEach((f) => {
    f.addEventListener('change', (e) => { if (!e.target.matches('[data-noauto]')) f.submit(); });
  });

  /* Clickable table rows */
  document.addEventListener('click', (e) => {
    const tr = e.target.closest('tr[data-href]');
    if (tr && !e.target.closest('a, button, input, select, form, [data-nohref]')) location.href = tr.dataset.href;
  });

  /* Close <details> menus when clicking elsewhere */
  document.addEventListener('click', (e) => {
    $$('details.menu[open], details.usermenu[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });

  /* Inbox bulk selection */
  const bar = $('[data-bulkbar]');
  if (bar) {
    const sync = () => {
      const n = $$('[data-bulk]:checked').length;
      bar.hidden = n === 0;
      $('[data-bulk-count]', bar).textContent = n;
    };
    document.addEventListener('change', (e) => {
      if (e.target.matches('[data-bulk-all]')) $$('[data-bulk]').forEach((c) => { c.checked = e.target.checked; });
      if (e.target.matches('[data-bulk], [data-bulk-all]')) sync();
    });
  }

  /* Sharing kit: QR source tags */
  const qr = $('.qr-maker');
  if (qr) {
    const input = $('[data-qr-src]', qr);
    const withSrc = (base, extra) => {
      const u = new URL(base, location.href);
      const v = input.value.trim().replace(/[^A-Za-z0-9_-]/g, '-').slice(0, 40);
      if (v) u.searchParams.set('src', v); else u.searchParams.delete('src');
      Object.entries(extra || {}).forEach(([k, val]) => u.searchParams.set(k, val));
      return u.toString();
    };
    const update = () => {
      $('[data-qr-img]', qr).src = withSrc(qr.dataset.qrBase);
      $('[data-qr-png]', qr).href = withSrc(qr.dataset.pngBase, { download: 1 });
      $('[data-qr-svg]', qr).href = withSrc(qr.dataset.qrBase, { download: 1 });
      $('[data-qr-sign]', qr).href = withSrc(qr.dataset.signBase);
    };
    let t; input.addEventListener('input', () => { clearTimeout(t); t = setTimeout(update, 250); });
  }

  /* Sharing kit: one-click email snippet */
  const dataEl = $('#share-data');
  if (dataEl) {
    const d = JSON.parse(dataEl.textContent);
    const merge = $('[data-merge]');
    const code = $('[data-email-code]');
    const linkFor = (v, ch) => {
      const extra = (merge.value || '').trim().replace(/^[?&]/, '');
      const base = d.link + (d.link.includes('?') ? '&' : '?') + 'score=' + v + '&ch=' + ch;
      return extra ? base + '&' + extra : base;
    };
    const build = () => {
      const btns = d.scale.map((s) =>
        `<a href="${linkFor(s.v, 'email')}" style="display:inline-block;min-width:40px;padding:10px 8px;margin:3px;border:1px solid #e6e6e9;border-radius:10px;background:#ffffff;color:#111111;font:700 16px -apple-system,Segoe UI,Roboto,Arial,sans-serif;text-decoration:none;text-align:center">${s.label}</a>`
      ).join('');
      code.value = `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;margin:0 auto;background:#f5f5f7;border-radius:16px"><tr><td style="padding:24px;text-align:center;font:600 17px -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#111111">${d.question.replace(/</g, '&lt;')}<div style="margin-top:14px">${btns}</div></td></tr></table>`;
      $$('[data-score-link]').forEach((a) => { a.href = linkFor(a.dataset.scoreLink, 'email'); });
      const sms = $('[data-sms-code]');
      if (sms) {
        const extra = (merge.value || '').trim().replace(/^[?&]/, '');
        sms.value = `Thanks for visiting ${d.business}! How did we do? ${d.link}${d.link.includes('?') ? '&' : '?'}ch=sms${extra ? '&' + extra : ''}`;
      }
    };
    merge.addEventListener('input', build);
    build();
  }

  /* Kiosk countdown */
  const cd = $('[data-countdown]');
  if (cd) { let n = +cd.dataset.countdown; setInterval(() => { if (n > 0) cd.textContent = --n; }, 1000); }
})();
