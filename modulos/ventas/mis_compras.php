<?php
// Historial privado del cliente. Ningún usuario puede filtrar por ID ajeno.
session_start();
if (!isset($_SESSION['user']['id_usuario']) ||
    ($_SESSION['user']['role'] ?? '') !== 'Cliente') {
    header('Location: ../../auth/iniciar_sesion.php');
    exit;
}
require '../../config/conexion.php';

$idUsuario = (int)$_SESSION['user']['id_usuario'];
$compras = [];
$error = false;
try {
    $stmt = $conn->prepare("
        SELECT v.id_venta, v.fecha_venta, v.metodo_pago,
               v.subtotal, v.impuestos, v.total,
               COALESCE(SUM(dv.cantidad), 0) AS unidades
        FROM ventas v
        JOIN clientes c ON c.id_cliente = v.id_cliente
        LEFT JOIN detalle_venta dv ON dv.id_venta = v.id_venta
        WHERE c.id_usuario = ? AND v.id_usuario = ?
        GROUP BY v.id_venta, v.fecha_venta, v.metodo_pago,
                 v.subtotal, v.impuestos, v.total
        ORDER BY v.fecha_venta DESC, v.id_venta DESC
    ");
    $stmt->bind_param('ii', $idUsuario, $idUsuario);
    $stmt->execute();
    $compras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Throwable $e) {
    error_log('No se pudo cargar Mis compras: ' . $e->getMessage());
    $error = true;
}
function escCompra($valor): string {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mis compras - OdontoSmart</title>
    <link rel="icon" type="image/png" href="../../assets/img/odonto1.png">
    <link rel="stylesheet" href="../../assets/css/sidebar.css">
    <style>
        .purchase-head {display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
        .purchase-head p {color:#607585;font-size:14px;margin-top:4px}
        .purchase-table {width:100%;border-collapse:collapse}
        .purchase-table th {text-align:left;font-size:12px;color:#45606a;background:#eaf4f5;padding:12px}
        .purchase-table td {padding:13px 12px;border-bottom:1px solid #e5edf0;font-size:14px}
        .purchase-table tbody tr:hover {background:#f7fbfc}
        .purchase-total {font-weight:700;color:#267d88}
        .purchase-action {display:inline-block;text-decoration:none;background:#327d95;color:#fff;padding:9px 13px;border-radius:7px;font-weight:600}
        .purchase-action:hover {background:#20657b}
        .purchase-summary {color:#536977;font-size:14px;margin:4px 0 16px}
        .purchase-empty {padding:30px;text-align:center;color:#657987}
        .purchase-scroller {overflow-x:auto}
        .purchase-table {min-width:610px}
    </style>
    <link rel="stylesheet" href="../../assets/css/factura-modal.css">
    <script src="../../assets/js/factura-modal.js" defer></script>
</head>
<body>
<?php include '../../views/sidebar.php'; ?>
<main class="content">
    <div class="purchase-head">
        <div>
            <h1>Mis compras</h1>
            <p>Consultá tus compras y facturas de OdontoSmart en cualquier momento.</p>
        </div>
        <a href="productos.php" class="purchase-action">Ir a productos</a>
    </div>
    <section class="seccion">
        <?php if ($error): ?>
            <p role="alert">No se pudo cargar el historial. Intentá actualizar la página.</p>
        <?php elseif (!$compras): ?>
            <div class="purchase-empty">
                <p>Todavía no tenés compras registradas.</p>
                <p><a href="productos.php">Explorar productos</a></p>
            </div>
        <?php else: ?>
            <p class="purchase-summary">
                <?= count($compras) === 1 ? '1 compra registrada' : count($compras) . ' compras registradas' ?>
            </p>
            <div class="purchase-scroller">
                <table class="purchase-table">
                    <thead>
                        <tr>
                            <th>Factura</th><th>Fecha</th><th>Artículos</th>
                            <th>Método de pago</th><th>Total</th><th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($compras as $venta): ?>
                            <tr>
                                <td>#<?= (int)$venta['id_venta'] ?></td>
                                <td><?= escCompra(date('d/m/Y H:i', strtotime($venta['fecha_venta']))) ?></td>
                                <td><?= (int)$venta['unidades'] ?></td>
                                <td><?= escCompra($venta['metodo_pago']) ?></td>
                                <td class="purchase-total">₡<?= number_format((float)$venta['total'], 2) ?></td>
                                <td>
                                    <a class="purchase-action"
                                       href="factura.php?id_venta=<?= (int)$venta['id_venta'] ?>"
                                       data-factura-modal
                                       data-factura-id="<?= (int)$venta['id_venta'] ?>"
                                       aria-label="Ver comprobante #<?= (int)$venta['id_venta'] ?>">
                                        Ver factura
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
<?php include '../../views/factura_modal.php'; ?>
</body>
</html>
