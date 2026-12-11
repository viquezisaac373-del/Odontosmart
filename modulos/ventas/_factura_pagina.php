<?php
// Controlador común: cada ruta define sus roles autorizados y su retorno.
declare(strict_types=1);
// Archivo interno: se accede exclusivamente mediante factura.php o admin_factura.php.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

session_start();
if (!isset($_SESSION['user']['id_usuario'])) {
    header('Location: ../../auth/iniciar_sesion.php');
    exit;
}
$rolActual = $_SESSION['user']['role'] ?? '';
if (!in_array($rolActual, $rolesFacturaPermitidos, true)) {
    http_response_code(403);
    exit('No tenés acceso a esta factura.');
}
$idVenta = filter_input(INPUT_GET, 'id_venta', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if (!$idVenta) {
    http_response_code(400);
    exit('Identificador de factura inválido.');
}
require_once __DIR__ . '/../../config/conexion.php';
require_once __DIR__ . '/_factura_data.php';

try {
    $facturaDatos = cargarFacturaDatos(
        $conn,
        (int)$idVenta,
        (int)$_SESSION['user']['id_usuario'],
        $rolActual === 'Administrador' || $rolActual === 'Recepcionista'
    );
} catch (Throwable $e) {
    error_log('No fue posible cargar factura #' . (int)$idVenta . ': ' . $e->getMessage());
    http_response_code(500);
    exit('No se pudo cargar el comprobante. Intentá de nuevo.');
}
if (!$facturaDatos) {
    // No distinguimos ventas inexistentes de las ajenas.
    http_response_code(404);
    exit('No se encontró el comprobante solicitado.');
}
$venta = $facturaDatos['venta'];
$productos = $facturaDatos['productos'];
$promociones = $facturaDatos['promociones'];
$descuento_total = $facturaDatos['descuento_total'];
$vistaIncrustada = ($_GET['embed'] ?? '') === '1';

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

require __DIR__ . '/_factura_ticket.php';
