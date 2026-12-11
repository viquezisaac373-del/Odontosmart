// El pago se realiza en la ruta real; el diálogo sólo mejora su presentación.
document.addEventListener('DOMContentLoaded', function () {
  'use strict';
  const dlg = document.getElementById('pagoModal');
  if (!dlg || typeof dlg.showModal !== 'function') return;
  const frame = dlg.querySelector('[data-pago-frame]');
  let lastTrigger = null;

  document.addEventListener('click', function (e) {
    const anchor = e.target.closest('a[data-pago-modal]');
    if (!anchor) return;
    const url = new URL(anchor.href, location.href);
    if (url.origin !== location.origin) return;
    e.preventDefault();
    url.searchParams.set('embed', '1');
    lastTrigger = anchor;
    frame.src = url.href;
    if (!dlg.open) dlg.showModal();
    dlg.querySelector('[data-pago-close]').focus();
  });
  dlg.addEventListener('cancel', event => event.preventDefault());
  dlg.querySelector('[data-pago-close]').addEventListener('click', () => dlg.close());
  dlg.addEventListener('close', function () {
    frame.removeAttribute('src');
    if (lastTrigger && document.contains(lastTrigger)) lastTrigger.focus();
    lastTrigger = null;
  });
});
