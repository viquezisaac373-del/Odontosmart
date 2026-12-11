<!-- Modal nativo reutilizable para facturas autorizadas del usuario. -->
<dialog id="facturaModal" class="factura-modal" aria-labelledby="facturaModalTitulo">
    <div class="factura-modal-header">
        <div>
            <span class="factura-modal-eyebrow">OdontoSmart · Comprobante</span>
            <h2 id="facturaModalTitulo">Detalle de compra</h2>
        </div>
        <button type="button" class="factura-modal-close" data-factura-close aria-label="Cerrar comprobante">×</button>
    </div>
    <div class="factura-modal-content">
        <iframe
            title="Vista previa del comprobante"
            class="factura-modal-frame"
            data-factura-frame
            referrerpolicy="same-origin"
        ></iframe>
    </div>
    <div class="factura-modal-footer">
        <button type="button" class="factura-modal-btn factura-modal-btn-muted" data-factura-close>Cerrar</button>
        <a class="factura-modal-btn factura-modal-btn-outline" data-factura-external
           href="#" target="_blank" rel="noopener noreferrer">Vista completa</a>
        <button type="button" class="factura-modal-btn factura-modal-btn-primary" data-factura-print>Imprimir</button>
    </div>
</dialog>
