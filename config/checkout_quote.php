<?php
// Cotización del carrito para impedir confirmaciones silenciosas con precio cambiado.
declare(strict_types=1);

function cotizarCarrito(mysqli $conn, int $idUsuario): array {
    $stmt = $conn->prepare("
        SELECT c.id_carrito, cd.id_producto, cd.cantidad,
               p.precio, p.stock_total, p.estado, p.fecha_caducidad,
               cp.nombre AS categoria,
               vp.id_promocion, vp.precio_con_descuento
        FROM carrito c
        JOIN carrito_detalle cd ON cd.id_carrito = c.id_carrito
        JOIN productos p ON p.id_producto = cd.id_producto
        JOIN categoria_productos cp ON cp.id_categoria = p.id_categoria
        LEFT JOIN v_productos_con_promocion vp
               ON vp.id_producto = p.id_producto
              AND vp.id_promocion = (
                SELECT MAX(vp2.id_promocion) FROM v_productos_con_promocion vp2
                WHERE vp2.id_producto = p.id_producto
              )
        WHERE c.id_usuario = ?
        ORDER BY cd.id_producto
    ");
    $stmt->bind_param('i', $idUsuario);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (!$items) {
        throw new DomainException('Tu carrito está vacío. Agregá artículos antes de pagar.');
    }
    $idCarrito = (int)$items[0]['id_carrito'];
    $subtotal = 0.0;
    foreach ($items as $item) {
        if ((int)$item['id_carrito'] !== $idCarrito) {
            throw new DomainException('Se detectaron carritos duplicados. Revisá el historial antes de pagar.');
        }
        $cantidad = (int)$item['cantidad'];
        $servicio = mb_strtolower((string)$item['categoria'], 'UTF-8') === 'servicios';
        $disponible = $item['estado'] === 'activo' && $cantidad > 0 &&
            ($servicio ? $cantidad <= 99 : (
                (int)$item['stock_total'] >= $cantidad &&
                (empty($item['fecha_caducidad']) || $item['fecha_caducidad'] >= date('Y-m-d'))
            ));
        if (!$disponible) {
            throw new DomainException('Alguno de tus artículos está vencido o sin existencias suficientes.');
        }
        $precio = $item['id_promocion'] !== null
            ? (float)$item['precio_con_descuento']
            : (float)$item['precio'];
        $subtotal += round($precio, 2) * $cantidad;
    }
    $subtotal = round($subtotal, 2);
    $impuestos = round($subtotal * 0.13, 2);
    return [
        'id_carrito' => $idCarrito,
        'subtotal' => $subtotal,
        'impuestos' => $impuestos,
        'total' => round($subtotal + $impuestos, 2),
        'articulos' => count($items),
    ];
}
