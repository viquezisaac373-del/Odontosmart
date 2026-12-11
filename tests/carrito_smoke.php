<?php
// Integración en la base temporal de CI. No ejecutar sobre datos reales.
declare(strict_types=1);
// Protección: estas pruebas no deben poder ejecutarse desde Apache.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado.');
}
session_start();
$_SESSION['user'] = ['id_usuario' => 1, 'role' => 'Administrador'];
$_SERVER['SCRIPT_NAME'] = '/odontosmart/modulos/ventas/carrito.php';
$db = new mysqli(
    getenv('ODONTOSMART_DB_HOST') ?: '127.0.0.1',
    getenv('ODONTOSMART_DB_USER') ?: 'root',
    getenv('ODONTOSMART_DB_PASSWORD') ?: '',
    getenv('ODONTOSMART_DB_NAME') ?: 'odontosmart_db'
);
$db->set_charset('utf8mb4');
$cartId = 0;
try {
    $db->query("INSERT INTO carrito (id_usuario,fecha_creacion) VALUES (1,NOW())");
    $cartId = (int)$db->insert_id;
    $productoId = 16;
    $cantidad = 1;
    $stmt = $db->prepare('INSERT INTO carrito_detalle(id_carrito,id_producto,cantidad) VALUES(?,?,?)');
    $stmt->bind_param('iii', $cartId, $productoId, $cantidad);
    $stmt->execute();
    $detailId = (int)$db->insert_id;
    $stmt->close();

    // Carga real de la vista que pinta + / - / Eliminar.
    $cwd = getcwd();
    chdir(__DIR__ . '/../modulos/ventas');
    ob_start();
    try {
        require __DIR__ . '/../modulos/ventas/carrito.php';
        $html = ob_get_clean();
    } finally {
        chdir($cwd);
    }
    foreach (["value='sumar'", "value='restar'", "value='eliminar'",
              "data-odonto-confirm", "actualizar_carrito.php"] as $fragmento) {
        if (!str_contains($html, $fragmento)) {
            throw new RuntimeException('No se encuentra el control esperado: ' . $fragmento);
        }
    }
    // El renderizado GET jamás debe mutar cantidades; probar un estado inválido.
    $cantidad = 999;
    $stmt = $db->prepare('UPDATE carrito_detalle SET cantidad = ? WHERE id_detalle = ?');
    $stmt->bind_param('ii', $cantidad, $detailId);
    $stmt->execute();
    $stmt->close();

    $cwd = getcwd();
    chdir(__DIR__ . '/../modulos/ventas');
    ob_start();
    try {
        mostrarCarrito($conn, 1);
        $estadoInvalido = ob_get_clean();
    } finally {
        chdir($cwd);
    }
    if (!str_contains($estadoInvalido, 'No podés continuar al pago') ||
        str_contains($estadoInvalido, "href='pagar.php'")) {
        throw new RuntimeException('El carrito inválido no bloqueó el pago.');
    }
    $fila = $db->query('SELECT cantidad FROM carrito_detalle WHERE id_detalle = ' . $detailId)->fetch_assoc();
    if ((int)$fila['cantidad'] !== 999) {
        throw new RuntimeException('La consulta GET modificó el carrito.');
    }
    echo "PASS: controles de cantidad y GET sin mutaciones, con bloqueo por stock insuficiente.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
    exit(1);
} finally {
    if ($cartId) {
        $db->query('DELETE FROM carrito_detalle WHERE id_carrito = ' . $cartId);
        $db->query('DELETE FROM carrito WHERE id_carrito = ' . $cartId);
    }
}
