/* =====================================================================
   Constituent website widget — zero dependencies, ~2 KB, loads async.

   <script src="https://YOUR-INSTANCE/assets/js/widget.js"
           data-survey="https://YOUR-INSTANCE/s/abc123"
           data-label="Feedback" data-color="#5f8f6e"
           data-position="right" async></script>

   Adds a floating button that opens the survey (embed mode) in a panel.
   Extra URL params can be passed with data-params="staff=alex&src=web".
   ===================================================================== */
(function () {
  'use strict';
  var s = document.currentScript || document.querySelector('script[data-survey]');
  if (!s || window.__constituentWidget) return;
  window.__constituentWidget = true;
  var url = s.getAttribute('data-survey');
  if (!url) return;
  var label = s.getAttribute('data-label') || 'Feedback';
  var color = s.getAttribute('data-color') || '#111111';
  var side = s.getAttribute('data-position') === 'left' ? 'left' : 'right';
  var extra = s.getAttribute('data-params') || '';
  var src = url + (url.indexOf('?') > -1 ? '&' : '?') + 'embed=1&ch=embed' + (extra ? '&' + extra : '') + '&page=' + encodeURIComponent(location.pathname).slice(0, 70);

  var css = '.cnw-btn{position:fixed;bottom:20px;' + side + ':20px;z-index:2147483000;display:flex;align-items:center;gap:8px;height:46px;padding:0 18px;border:0;border-radius:999px;background:' + color + ';color:#fff;font:600 15px -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;box-shadow:0 8px 28px rgba(0,0,0,.18);cursor:pointer;transition:transform .15s}' +
    '.cnw-btn:hover{transform:translateY(-2px)}' +
    '.cnw-panel{position:fixed;bottom:78px;' + side + ':20px;z-index:2147483001;width:min(400px,calc(100vw - 32px));height:min(620px,calc(100vh - 110px));border-radius:22px;overflow:hidden;background:#fff;box-shadow:0 20px 60px rgba(0,0,0,.22);opacity:0;transform:translateY(12px) scale(.98);pointer-events:none;transition:opacity .2s,transform .2s}' +
    '.cnw-panel.open{opacity:1;transform:none;pointer-events:auto}' +
    '.cnw-panel iframe{width:100%;height:100%;border:0}' +
    '.cnw-x{position:absolute;top:10px;right:10px;width:30px;height:30px;border-radius:50%;border:0;background:rgba(0,0,0,.06);cursor:pointer;font-size:16px;line-height:30px}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  var btn = document.createElement('button');
  btn.className = 'cnw-btn'; btn.type = 'button'; btn.setAttribute('aria-expanded', 'false');
  btn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1h-9l-5 3.5v-3.5H4a1 1 0 0 1-1-1v-10a1 1 0 0 1 1-1z"/></svg>';
  btn.appendChild(document.createTextNode(label));
  var panel = document.createElement('div'); panel.className = 'cnw-panel'; panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', label);
  var close = document.createElement('button'); close.className = 'cnw-x'; close.type = 'button'; close.setAttribute('aria-label', 'Close'); close.textContent = '×';
  panel.appendChild(close);

  var loaded = false;
  function toggle(open) {
    if (open && !loaded) { var f = document.createElement('iframe'); f.src = src; f.title = label; f.loading = 'lazy'; panel.appendChild(f); loaded = true; }
    panel.classList.toggle('open', open);
    btn.setAttribute('aria-expanded', String(open));
  }
  btn.addEventListener('click', function () { toggle(!panel.classList.contains('open')); });
  close.addEventListener('click', function () { toggle(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') toggle(false); });

  function mount() { document.body.appendChild(panel); document.body.appendChild(btn); }
  if (document.body) mount(); else document.addEventListener('DOMContentLoaded', mount);
})();
