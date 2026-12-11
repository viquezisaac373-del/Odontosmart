<?php
// Integración de lectura, privacidad y renderizado de comprobantes.
// Ejecutar únicamente en la base temporal de GitHub Actions, NO en producción.
declare(strict_types=1);
// Protección: estas pruebas no deben poder ejecutarse desde Apache.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso denegado.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(
    getenv('ODONTOSMART_DB_HOST') ?: '127.0.0.1',
    getenv('ODONTOSMART_DB_USER') ?: 'root',
    getenv('ODONTOSMART_DB_PASSWORD') ?: '',
    getenv('ODONTOSMART_DB_NAME') ?: 'odontosmart_db'
);
$conn->set_charset('utf8mb4');
require __DIR__ . '/../modulos/ventas/_factura_data.php';

$propia = cargarFacturaDatos($conn, 1, 2, false);
$ajena = cargarFacturaDatos($conn, 1, 5, false);
$administrador = cargarFacturaDatos($conn, 1, 1, true);
if (!$propia || $ajena !== null || !$administrador ||
    (int)$propia['venta']['id_venta'] !== 1 ||
    abs((float)$propia['venta']['total'] - 8475.00) > 0.001 ||
    count($propia['productos']) !== 1) {
    fwrite(STDERR, "FAIL: acceso de factura, datos o privacidad incorrectos.\n");
    exit(1);
}
// Se renderiza la misma plantilla utilizada en los modales sin abrir el navegador.
$venta = $propia['venta'];
$productos = $propia['productos'];
$promociones = $propia['promociones'];
$descuento_total = $propia['descuento_total'];
$rolActual = 'Cliente';
$vistaIncrustada = true;
ob_start();
require __DIR__ . '/../modulos/ventas/_factura_ticket.php';
$html = ob_get_clean();
if (!str_contains($html, 'COMPROBANTE DE COMPRA') ||
    !str_contains($html, '₡8,475.00') ||
    !str_contains($html, 'Comprobante de demostración')) {
    fwrite(STDERR, "FAIL: la plantilla del ticket no mostró los datos requeridos.\n");
    exit(1);
}
echo "PASS: privacidad, lectura y plantilla del ticket.\n";
