<?php
// Lectura centralizada de facturas. NO llamar directamente desde rutas públicas.
declare(strict_types=1);
// Archivo interno: se accede exclusivamente mediante factura.php o admin_factura.php.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}


function cargarFacturaDatos(mysqli $conn, int $idVenta, int $idUsuario, bool $privilegioAdministrativo): ?array {
    if ($idVenta < 1 || $idUsuario < 1) {
        return null;
    }
    // Un cliente solamente puede acceder a sus propias ventas.
    $sqlVenta = "
        SELECT v.id_venta, v.fecha_venta, v.subtotal, v.impuestos,
               v.total, v.metodo_pago,
               CONCAT_WS(' ', uc.nombre, uc.apellido1, NULLIF(uc.apellido2, '')) AS cliente_nombre,
               uc.telefono AS cliente_telefono, uc.email AS cliente_correo
        FROM ventas v
        INNER JOIN clientes c ON c.id_cliente = v.id_cliente
        INNER JOIN usuarios uc ON uc.id_usuario = c.id_usuario
        WHERE v.id_venta = ?
          AND (? = 1 OR (v.id_usuario = ? AND c.id_usuario = ?))
        LIMIT 1
    ";
    $esAdmin = $privilegioAdministrativo ? 1 : 0;
    $stmt = $conn->prepare($sqlVenta);
    $stmt->bind_param('iiii', $idVenta, $esAdmin, $idUsuario, $idUsuario);
    $stmt->execute();
    $venta = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$venta) {
        return null;
    }

    $stmt = $conn->prepare("
        SELECT p.nombre, dv.cantidad, dv.precio_unitario,
               dv.total, dv.descuento
        FROM detalle_venta dv
        INNER JOIN productos p ON p.id_producto = dv.id_producto
        WHERE dv.id_venta = ?
        ORDER BY dv.id_producto, dv.id_lote
    ");
    $stmt->bind_param('i', $idVenta);
    $stmt->execute();
    $productos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT p.nombre AS nombre_promocion, vp.descuento_aplicado
        FROM ventas_promociones vp
        INNER JOIN promociones p ON p.id_promocion = vp.id_promocion
        WHERE vp.id_venta = ?
        ORDER BY vp.id_promocion
    ");
    $stmt->bind_param('i', $idVenta);
    $stmt->execute();
    $promociones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $descuento = 0.0;
    foreach ($promociones as $promo) {
        $descuento += (float)$promo['descuento_aplicado'];
    }
    return [
        'venta' => $venta,
        'productos' => $productos,
        'promociones' => $promociones,
        'descuento_total' => round($descuento, 2),
    ];
}
