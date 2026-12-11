// Modal progresivamente mejorado: si JS falla, los enlaces siguen funcionando.
document.addEventListener('DOMContentLoaded', function () {
  'use strict';
  const dialog = document.getElementById('facturaModal');
  if (!dialog || typeof dialog.showModal !== 'function') return;
  const frame = dialog.querySelector('[data-factura-frame]');
  const title = dialog.querySelector('#facturaModalTitulo');
  const external = dialog.querySelector('[data-factura-external]');
  const printBtn = dialog.querySelector('[data-factura-print]');
  let lastTrigger = null;

  function openInvoice(link) {
    if (!link || !link.href) return;
    const full = new URL(link.href, location.href);
    if (full.origin !== location.origin) return;
    const embedded = new URL(full.href);
    embedded.searchParams.set('embed', '1');
    lastTrigger = link;
    const id = link.dataset.facturaId || full.searchParams.get('id_venta') || '';
    title.textContent = id ? 'Comprobante #' + id : 'Detalle de compra';
    external.href = full.href;
    frame.src = embedded.href;
    if (!dialog.open) dialog.showModal();
  }

  document.addEventListener('click', function (e) {
    const link = e.target.closest('a[data-factura-modal]');
    if (!link) return;
    e.preventDefault();
    openInvoice(link);
  });
  dialog.querySelectorAll('[data-factura-close]').forEach(btn => {
    btn.addEventListener('click', () => dialog.close());
  });
  dialog.addEventListener('click', function (e) {
    // Clic fuera del contenido del diálogo cierra el modal.
    if (e.target === dialog) dialog.close();
  });
  dialog.addEventListener('close', function () {
    frame.removeAttribute('src');
    if (lastTrigger && document.contains(lastTrigger)) lastTrigger.focus();
  });
  printBtn.addEventListener('click', function () {
    try {
      if (frame.contentWindow && frame.contentDocument &&
          frame.contentDocument.readyState === 'complete') {
        frame.contentWindow.focus();
        frame.contentWindow.print();
      } else {
        window.open(external.href, '_blank', 'noopener,noreferrer');
      }
    } catch (err) {
      window.open(external.href, '_blank', 'noopener,noreferrer');
    }
  });

  // Al confirmar un pago, volver al historial y abrir allí el comprobante.
  const initialId = new URL(location.href).searchParams.get('factura');
  if (/^[1-9]\d*$/.test(initialId || '')) {
    const link = Array.from(document.querySelectorAll('a[data-factura-modal]'))
      .find(a => a.dataset.facturaId === initialId);
    if (link) {
      openInvoice(link);
      const cleaned = new URL(location.href);
      cleaned.searchParams.delete('factura');
      history.replaceState(history.state, '', cleaned.pathname + cleaned.search + cleaned.hash);
    }
  }
});
