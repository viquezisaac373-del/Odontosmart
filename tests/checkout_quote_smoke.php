<?php
// Protección: estas pruebas no deben poder ejecutarse desde Apache.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado.');
}
// Contrato del importe visible frente al pago real. Base temporal de CI.
declare(strict_types=1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(
    getenv('ODONTOSMART_DB_HOST') ?: '127.0.0.1',
    getenv('ODONTOSMART_DB_USER') ?: 'root',
    getenv('ODONTOSMART_DB_PASSWORD') ?: '',
    getenv('ODONTOSMART_DB_NAME') ?: 'odontosmart_db'
);
$conn->set_charset('utf8mb4');
require __DIR__ . '/../config/checkout_quote.php';
$idCarrito = 0;
try {
    $conn->query('INSERT INTO carrito (id_usuario, fecha_creacion) VALUES (1, NOW())');
    $idCarrito = (int)$conn->insert_id;

    $producto = 16;
    $cantidad = 2;
    $stmt = $conn->prepare(
        'INSERT INTO carrito_detalle (id_carrito, id_producto, cantidad) VALUES (?, ?, ?)'
    );
    $stmt->bind_param('iii', $idCarrito, $producto, $cantidad);
    $stmt->execute();
    $idDetalle = (int)$conn->insert_id;
    $stmt->close();

    $quote = cotizarCarrito($conn, 1);
    if ((int)$quote['id_carrito'] !== $idCarrito ||
        abs((float)$quote['subtotal'] - 15000.00) > 0.01 ||
        abs((float)$quote['impuestos'] - 1950.00) > 0.01 ||
        abs((float)$quote['total'] - 16950.00) > 0.01) {
        throw new RuntimeException('La cotización original no coincide con sus artículos.');
    }

    $cantidad = 999;
    $stmt = $conn->prepare('UPDATE carrito_detalle SET cantidad = ? WHERE id_detalle = ?');
    $stmt->bind_param('ii', $cantidad, $idDetalle);
    $stmt->execute();
    $stmt->close();
    try {
        cotizarCarrito($conn, 1);
        throw new RuntimeException('Se permitió cotizar stock insuficiente.');
    } catch (DomainException $expected) {
        // Correctamente rechaza antes de abrir el pago.
    }

    $cantidad = 2;
    $stmt = $conn->prepare('UPDATE carrito_detalle SET cantidad = ? WHERE id_detalle = ?');
    $stmt->bind_param('ii', $cantidad, $idDetalle);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('UPDATE carrito_detalle SET id_producto = 22 WHERE id_detalle = ?');
    $stmt->bind_param('i', $idDetalle);
    $stmt->execute();
    $stmt->close();
    $quoteService = cotizarCarrito($conn, 1);
    if (abs((float)$quoteService['total'] - 33900.00) > 0.01) {
        throw new RuntimeException('La cotización del servicio es incorrecta.');
    }
    echo "PASS: total de checkout, stock agotado y servicio sin inventario físico.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
    exit(1);
} finally {
    if ($idCarrito) {
        $conn->query('DELETE FROM carrito_detalle WHERE id_carrito = ' . $idCarrito);
        $conn->query('DELETE FROM carrito WHERE id_carrito = ' . $idCarrito);
    }
}
