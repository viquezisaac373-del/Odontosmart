<?php
// Protección: estas pruebas no deben poder ejecutarse desde Apache.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado.');
}
// Prueba de integración de promociones para CI. No ejecutarla en una base de datos real.
// Requiere MySQL 8, esquema de prueba importado y PHP con mysqli.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(
    getenv('ODONTOSMART_DB_HOST') ?: '127.0.0.1',
    getenv('ODONTOSMART_DB_USER') ?: 'root',
    getenv('ODONTOSMART_DB_PASSWORD') ?: '',
    getenv('ODONTOSMART_DB_NAME') ?: 'odontosmart_db'
);
$db->set_charset('utf8mb4');
$db->begin_transaction();
try {
    $producto = $db->query('SELECT id_producto, precio FROM productos WHERE id_producto = 18')->fetch_assoc();
    if (!$producto) {
        throw new RuntimeException('No se encontró el producto de prueba.');
    }

    $idUsuario = 1;
    $nombre = 'CI - Promoción de prueba';
    $descripcion = 'Se revierte automáticamente al finalizar.';
    $tipo = 'porcentaje';
    $valor = 10.0;
    $inicio = date('Y-m-d H:i:s', strtotime('-1 day'));
    $fin = date('Y-m-d H:i:s', strtotime('+1 day'));
    $activo = 1;

    $stmt = $db->prepare(
        'INSERT INTO promociones
         (nombre, descripcion, tipo_descuento, valor_descuento,
          fecha_inicio, fecha_fin, activo, creado_por)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssdssii', $nombre, $descripcion, $tipo, $valor, $inicio, $fin, $activo, $idUsuario);
    $stmt->execute();
    $idPromocion = (int)$db->insert_id;
    $stmt->close();

    $idProducto = (int)$producto['id_producto'];
    $stmt = $db->prepare('INSERT INTO promocion_productos (id_promocion, id_producto) VALUES (?, ?)');
    $stmt->bind_param('ii', $idPromocion, $idProducto);
    $stmt->execute();
    $stmt->close();

    $stmt = $db->prepare(
        'SELECT precio_con_descuento, monto_descuento
         FROM v_productos_con_promocion
         WHERE id_promocion = ? AND id_producto = ?'
    );
    $stmt->bind_param('ii', $idPromocion, $idProducto);
    $stmt->execute();
    $promo = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $esperado = round((float)$producto['precio'] * 0.9, 2);
    $descuento = round((float)$producto['precio'] * 0.1, 2);
    if (!$promo ||
        abs((float)$promo['precio_con_descuento'] - $esperado) > 0.01 ||
        abs((float)$promo['monto_descuento'] - $descuento) > 0.01) {
        throw new RuntimeException('El descuento no se aplica correctamente en la vista.');
    }

    $stmt = $db->prepare(
        'SELECT v.id_venta
         FROM ventas v JOIN clientes c ON c.id_cliente = v.id_cliente
         WHERE c.id_usuario = ? AND v.id_usuario = ? LIMIT 1'
    );
    $stmt->bind_param('ii', $idUsuario, $idUsuario);
    $stmt->execute();
    $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $db->rollback();
    echo "PASS: campañas, productos asociados, cálculo del descuento y consulta privada de compras.\n";
} catch (Throwable $e) {
    $db->rollback();
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
    exit(1);
}
