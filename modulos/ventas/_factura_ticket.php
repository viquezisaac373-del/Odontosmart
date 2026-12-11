<?php
// Archivo interno: se accede exclusivamente mediante factura.php o admin_factura.php.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

// Plantilla compartida, exclusivamente sobre datos autorizados.
function ticketEsc($dato): string {
    return htmlspecialchars((string)($dato ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function ticketMonto($valor): string {
    return '₡' . number_format((float)$valor, 2, '.', ',');
}
$fechaVenta = new DateTimeImmutable((string)$venta['fecha_venta']);
$back = $rolActual === 'Cliente' ? 'mis_compras.php' : 'historial_ventas.php';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Comprobante #<?= (int)$venta['id_venta'] ?> — OdontoSmart</title>
    <link rel="icon" href="../../assets/img/odonto1.png" type="image/png">
    <link rel="stylesheet" href="../../assets/css/factura-ticket.css">
</head>
<body class="<?= $vistaIncrustada ? 'ticket-embed' : 'ticket-standalone' ?>">
    <?php if (!$vistaIncrustada): ?>
    <nav class="ticket-toolbar" aria-label="Acciones de comprobante">
        <a href="<?= ticketEsc($back) ?>">Volver al historial</a>
        <button type="button" onclick="window.print()">Imprimir ticket</button>
    </nav>
    <?php endif; ?>
    <main class="ticket-paper" id="comprobante">
        <header class="ticket-heading">
            <img class="ticket-logo" src="../../assets/img/odonto1.png" alt="OdontoSmart">
            <strong class="ticket-clinic">OdontoSmart</strong>
            <span>Clínica Dental</span>
            <span class="ticket-subtitle">COMPROBANTE DE COMPRA</span>
            <span class="ticket-note">Operación de pago simulado</span>
        </header>
        <div class="ticket-rule"></div>
        <section class="ticket-data" aria-label="Datos de compra">
            <div class="ticket-kv"><span>Número</span><strong>#<?= (int)$venta['id_venta'] ?></strong></div>
            <div class="ticket-kv"><span>Fecha</span><span><?= ticketEsc($fechaVenta->format('d/m/Y H:i')) ?></span></div>
            <div class="ticket-kv"><span>Método</span><span><?= ticketEsc($venta['metodo_pago']) ?></span></div>
        </section>
        <div class="ticket-rule"></div>
        <section class="ticket-data ticket-customer" aria-label="Datos del cliente">
            <strong>CLIENTE</strong>
            <span><?= ticketEsc($venta['cliente_nombre']) ?></span>
            <?php if (!empty($venta['cliente_correo'])): ?>
                <span><?= ticketEsc($venta['cliente_correo']) ?></span>
            <?php endif; ?>
            <?php if (!empty($venta['cliente_telefono'])): ?>
                <span><?= ticketEsc($venta['cliente_telefono']) ?></span>
            <?php endif; ?>
        </section>
        <div class="ticket-rule"></div>
        <section aria-label="Artículos comprados">
            <div class="ticket-products-header"><strong>ARTÍCULO</strong><strong>IMPORTE</strong></div>
            <?php foreach ($productos as $p): ?>
            <article class="ticket-item">
                <div class="ticket-item-name"><?= ticketEsc($p['nombre']) ?></div>
                <div class="ticket-item-line">
                    <span><?= (int)$p['cantidad'] ?> × <?= ticketMonto($p['precio_unitario']) ?></span>
                    <strong><?= ticketMonto($p['total']) ?></strong>
                </div>
                <?php if ((float)$p['descuento'] > 0): ?>
                    <span class="ticket-discount-detail">Descuento incluido: −<?= ticketMonto($p['descuento']) ?></span>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </section>
        <div class="ticket-rule"></div>
        <section class="ticket-totals" aria-label="Totales">
            <?php if ($descuento_total > 0): ?>
                <div class="ticket-kv"><span>Subtotal original</span><strong><?= ticketMonto((float)$venta['subtotal'] + $descuento_total) ?></strong></div>
                <div class="ticket-kv"><span>Descuento aplicado</span><strong>−<?= ticketMonto($descuento_total) ?></strong></div>
                <?php foreach ($promociones as $promocion): ?>
                    <div class="ticket-promo"><?= ticketEsc($promocion['nombre_promocion']) ?></div>
                <?php endforeach; ?>
            <?php endif; ?>
            <div class="ticket-kv"><span>Subtotal</span><strong><?= ticketMonto($venta['subtotal']) ?></strong></div>
            <div class="ticket-kv"><span>Impuestos (simulados)</span><strong><?= ticketMonto($venta['impuestos']) ?></strong></div>
            <div class="ticket-kv ticket-grand-total"><span>TOTAL</span><strong><?= ticketMonto($venta['total']) ?></strong></div>
        </section>
        <div class="ticket-rule"></div>
        <footer class="ticket-footer">
            <strong>¡Gracias por preferirnos!</strong>
            <span>Tu salud dental es nuestra prioridad.</span>
            <span class="ticket-note">Comprobante de demostración.</span>
            <span class="ticket-note">No es una factura electrónica fiscal.</span>
        </footer>
    </main>
    <?php if ($vistaIncrustada): ?>
    <div class="ticket-embed-actions">
        <button type="button" onclick="window.print()">Imprimir ticket</button>
    </div>
    <?php endif; ?>
</body>
</html>
